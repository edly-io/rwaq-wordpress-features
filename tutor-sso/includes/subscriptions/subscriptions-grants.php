<?php
/**
 * Admin subscription grants: an API the LMS calls to subscribe learners without
 * payment.
 *
 *   GET  /wp-json/rwaq/v1/subscription-packages                     list packages
 *   POST /wp-json/rwaq/v1/subscription-grants                       grant to 1–50 learners
 *   POST /wp-json/rwaq/v1/subscription-grants/{grant_id}/revoke     end a grant
 *
 * A grant goes through the normal purchase path: a 0-price WooCommerce order for
 * the plan, completed at once, which subscription_capture_order() turns into a
 * subscription row. The order carries SUBSCRIPTION_GRANT_ID_META, and that is
 * what makes the row a grant (source 'admin', the LMS grant_id, no renewal
 * date) and keeps the order away from the renewal code, the LMS orders API and
 * WooCommerce's own emails. The LMS records the grant from this API's answer.
 *
 * Rules:
 *   - A learner who already has a subscription is skipped, not extended.
 *   - A grant ends on its end date and never renews.
 *   - WordPress never calls the LMS about a grant.
 *
 * @package tutor-sso
 */

namespace TutorSSO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Most learners in one grant call.
 */
const SUBSCRIPTION_GRANTS_MAX_USERS = 50;

/**
 * Shape of an LMS grant_id.
 */
const SUBSCRIPTION_GRANT_ID_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

/**
 * Seconds before a per-learner grant lock left by a dead request is released.
 * Just above the 300-second PHP time limit, since a fatal error skips `finally`.
 */
const SUBSCRIPTION_GRANT_LOCK_TTL = 360;

/**
 * Action Scheduler hook that sends the email for a new grant.
 */
const SUBSCRIPTION_GRANT_EMAIL_HOOK = 'tutor_sso_subscription_grant_email';

/**
 * Order meta: the grant email has been sent, so it never goes twice.
 */
const SUBSCRIPTION_GRANT_EMAIL_SENT_META = '_rwaq_grant_email_sent';

/**
 * Action Scheduler hook that sends the email for a revoked grant.
 */
const SUBSCRIPTION_GRANT_REVOKE_EMAIL_HOOK = 'tutor_sso_subscription_grant_revoke_email';

/**
 * Order meta: the revoke email has been sent, so it never goes twice.
 */
const SUBSCRIPTION_GRANT_REVOKE_EMAIL_SENT_META = '_rwaq_grant_revoke_email_sent';

// ── Lookups ──────────────────────────────────────────────────────────────────

/**
 * The subscription row made for an LMS grant, if any.
 *
 * @param string $grant_id LMS grant identifier.
 * @return array|null
 */
function subscription_grant_find( $grant_id ) {
	global $wpdb;

	$table = subscriptions_table();

	$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->prepare( "SELECT * FROM {$table} WHERE grant_id = %s", (string) $grant_id ),
		ARRAY_A
	);

	return is_array( $row ) ? $row : null;
}

/**
 * A subscription row by the identifier the LMS knows it by.
 *
 * @param string $external_id wordpress_subscription_id.
 * @return array|null
 */
function subscription_find_by_external_id( $external_id ) {
	global $wpdb;

	$table = subscriptions_table();

	$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->prepare( "SELECT * FROM {$table} WHERE external_id = %s", (string) $external_id ),
		ARRAY_A
	);

	return is_array( $row ) ? $row : null;
}

/**
 * Take the grant lock for one learner, so two requests cannot subscribe them at
 * the same moment. Same INSERT IGNORE pattern as subscription_renew_lock().
 *
 * @param int $user_id WordPress user ID.
 * @return bool Whether this request now holds the lock.
 */
function subscription_grant_lock( $user_id ) {
	global $wpdb;

	$name = 'tutor_sso_grant_lock_' . (int) $user_id;
	$now  = time();

	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value < %d",
			$name,
			$now - SUBSCRIPTION_GRANT_LOCK_TTL
		)
	);

	return 1 === (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare(
			"INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )",
			$name,
			(string) $now
		)
	);
}

/**
 * Release the grant lock for one learner.
 *
 * @param int $user_id WordPress user ID.
 * @return void
 */
function subscription_grant_unlock( $user_id ) {
	global $wpdb;

	$wpdb->delete( $wpdb->options, array( 'option_name' => 'tutor_sso_grant_lock_' . (int) $user_id ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
}

/**
 * A plan product an admin may grant: published, purchasable, a subscription.
 *
 * @param int $package_id Product ID.
 * @return \WC_Product|null
 */
function subscription_grant_package( $package_id ) {
	if ( ! function_exists( 'wc_get_product' ) ) {
		return null;
	}

	$product = wc_get_product( (int) $package_id );

	if ( ! $product
		|| SUBSCRIPTION_PRODUCT_TYPE !== $product->get_type()
		|| 'publish' !== $product->get_status()
		|| ! $product->is_purchasable() ) {
		return null;
	}

	return $product;
}

/**
 * The packages an admin can grant, for the LMS admin panel.
 *
 * @return array[]
 */
function subscription_grant_packages() {
	$packages = array();

	foreach ( subscription_plans_by_period() as $period => $products ) {
		foreach ( (array) $products as $product ) {
			$packages[] = array(
				'package_id' => (int) $product->get_id(),
				'name'       => wp_strip_all_tags( (string) $product->get_name() ),
				'plan'       => (string) $period,
				'price'      => number_format( (float) $product->get_price(), 2, '.', '' ),
				'currency'   => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			);
		}
	}

	return $packages;
}

// ── Results ──────────────────────────────────────────────────────────────────

/**
 * Format a stored UTC datetime as ISO 8601 with the site's offset, or null.
 *
 * @param string|null $value MySQL datetime, UTC.
 * @return string|null
 */
function subscription_grant_iso( $value ) {
	$timestamp = ! empty( $value ) ? strtotime( $value . ' UTC' ) : 0;
	$iso       = $timestamp ? subscription_order_iso8601( (int) $timestamp ) : '';

	return '' !== $iso ? $iso : null;
}

/**
 * One learner's result, in the shape the LMS reads.
 *
 * With a row, the fields describe that row: the new grant for `created`, the
 * existing subscription for `skipped`.
 *
 * @param string     $grant_id The grant_id sent for this learner.
 * @param string     $result   created, skipped or failed.
 * @param string     $reason   Null for created.
 * @param array|null $row      Subscription row.
 * @return array
 */
function subscription_grant_result( $grant_id, $result, $reason = null, $row = null ) {
	$out = array(
		'grant_id'                  => (string) $grant_id,
		'result'                    => $result,
		'reason'                    => $reason,
		'existing_grant_id'         => null,
		'wordpress_subscription_id' => null,
		'wordpress_order_id'        => null,
		'source'                    => null,
		'plan'                      => null,
		'starts_at'                 => null,
		'ends_at'                   => null,
	);

	if ( ! is_array( $row ) ) {
		return $out;
	}

	$until = subscription_paid_until( $row );

	$out['wordpress_subscription_id'] = '' !== (string) $row['external_id'] ? (string) $row['external_id'] : null;
	$out['wordpress_order_id']        = (int) $row['parent_order_id'] > 0 ? (int) $row['parent_order_id'] : null;
	$out['source']                    = subscription_is_grant( $row ) ? 'admin' : 'purchase';
	$out['plan']                      = (string) $row['period'];
	$out['starts_at']                 = subscription_grant_iso( $row['created_at'] );
	$out['ends_at']                   = $until > 0 ? subscription_order_iso8601( $until ) : null;

	// Which earlier grant stopped this one — lets the LMS link a skipped result
	// to a grant whose own answer it never received.
	if ( 'skipped' === $result && subscription_is_grant( $row ) && ! empty( $row['grant_id'] ) ) {
		$out['existing_grant_id'] = (string) $row['grant_id'];
	}

	return $out;
}

/**
 * Answer for a grant_id that already has a row: the same answer as the first
 * time when it is the same learner and package and still live.
 *
 * @param string   $grant_id   grant_id sent.
 * @param array    $row        The row already stored for it.
 * @param int      $user_id    The learner's WordPress user ID, 0 when unknown.
 * @param int      $package_id package_id sent.
 * @return array
 */
function subscription_grant_answer_existing( $grant_id, $row, $user_id, $package_id ) {
	$same = subscription_is_grant( $row )
		&& (int) $user_id > 0
		&& (int) $row['user_id'] === (int) $user_id
		&& (int) $row['product_id'] === (int) $package_id;

	if ( ! $same ) {
		return subscription_grant_result( $grant_id, 'failed', 'grant_id_conflict' );
	}

	if ( ! subscription_grant_is_live( $row ) ) {
		return subscription_grant_result( $grant_id, 'failed', 'grant_ended' );
	}

	return subscription_grant_result( $grant_id, 'created', null, $row );
}

/**
 * The subscription that stops a grant, if the learner has one, and why.
 *
 * A live grant, an active paid plan (also one whose end date is unknown, or one
 * still retrying a renewal after its date), or a cancelled paid plan with days
 * left. With several, the one ending last.
 *
 * @param int $user_id WordPress user ID.
 * @return array{row:array,reason:string}|null
 */
function subscription_grant_blocking( $user_id ) {
	global $wpdb;

	$table = subscriptions_table();

	$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->prepare(
			"SELECT * FROM {$table} WHERE user_id = %d AND status IN ( 'active', 'cancelled' )" . subscription_sql_skip_ended_grants() . ' ORDER BY id DESC LIMIT 20',
			(int) $user_id
		),
		ARRAY_A
	);

	$now   = time();
	$best  = null;
	$score = -1;

	foreach ( (array) $rows as $row ) {
		// Read through subscription_paid_until(): old rows have no stored date and
		// it works theirs out from their orders.
		$until  = subscription_paid_until( $row );
		$reason = '';

		if ( subscription_is_grant( $row ) ) {
			if ( subscription_grant_is_live( $row ) ) {
				$reason = 'active';
			}
		} elseif ( 'active' === $row['status'] ) {
			$reason = ( $until <= 0 || $until > $now ) ? 'active' : 'payment_retry';
		} elseif ( $until > $now ) {
			$reason = 'cancelled_with_days_left';
		}

		if ( '' === $reason ) {
			continue;
		}

		// An unknown end date ranks last-ending: it may run indefinitely.
		$rank = $until > 0 ? $until : PHP_INT_MAX;

		if ( $rank > $score ) {
			$score = $rank;
			$best  = array(
				'row'    => $row,
				'reason' => $reason,
			);
		}
	}

	return $best;
}

// ── Granting ─────────────────────────────────────────────────────────────────

/**
 * Find the learner's WordPress account, or create it the way SSO login would.
 *
 * Matched like SSO (email first, then username), so their first login lands on
 * this same account. Refused when the email matches nobody but the username
 * belongs to an account with another email: linking them could join two
 * different people.
 *
 * @param string $username  LMS username.
 * @param string $email     LMS email, unchanged.
 * @param string $full_name LMS profile name, may be empty.
 * @return int|\WP_Error User ID, or an error whose code is the result reason.
 */
function subscription_grant_user( $username, $email, $full_name ) {
	if ( ! get_user_by( 'email', $email ) ) {
		$by_name = sso_find_existing_user( $username, '' );

		if ( $by_name && 0 !== strcasecmp( (string) $by_name->user_email, $email ) ) {
			return new \WP_Error( 'user_conflict' );
		}
	}

	$profile = '' !== $full_name ? sso_profile_from_claims( array( 'name' => $full_name ) ) : array();
	$blog_id = get_current_blog_id();
	$user_id = create_or_update_user( $username, $email, 'subscriber', $blog_id, $profile );

	// Another request may have created the account a moment ago.
	if ( is_wp_error( $user_id ) || ! $user_id ) {
		$user    = sso_find_existing_user( $username, $email );
		$user_id = $user ? (int) $user->ID : 0;
	}

	if ( ! $user_id ) {
		return new \WP_Error( 'user_creation_failed' );
	}

	link_user_to_blog( (int) $user_id, $blog_id );

	return (int) $user_id;
}

/**
 * Create and complete the 0-price order that makes the grant.
 *
 * Completing it runs subscription_capture_order(), which writes the row.
 *
 * @param int            $user_id  Learner.
 * @param \WC_Product    $product  Plan.
 * @param string         $grant_id LMS grant identifier.
 * @param \WC_Order|null $created  Set to the order as soon as it exists, so a
 *                                 caller that catches an error later on still
 *                                 knows which order to look at.
 * @return \WC_Order|\WP_Error
 */
function subscription_grant_create_order( $user_id, $product, $grant_id, &$created = null ) {
	$order = wc_create_order(
		array(
			'customer_id' => (int) $user_id,
			'created_via' => 'rwaq_grant',
		)
	);

	if ( is_wp_error( $order ) || ! $order ) {
		return is_wp_error( $order ) ? $order : new \WP_Error( 'save_failed' );
	}

	$created = $order;

	// Saved before the status changes: capture, the renewal guard, the orders
	// API skip and the email filters all read it on completion.
	$order->update_meta_data( SUBSCRIPTION_GRANT_ID_META, (string) $grant_id );

	$order->add_product(
		$product,
		1,
		array(
			'subtotal' => 0,
			'total'    => 0,
		)
	);

	$user = get_userdata( (int) $user_id );

	if ( $user ) {
		$first = (string) $user->first_name;
		$last  = (string) $user->last_name;

		$order->set_billing_email( (string) $user->user_email );
		$order->set_billing_first_name( '' !== $first ? $first : (string) $user->display_name );
		$order->set_billing_last_name( $last );
	}

	$order->set_payment_method( '' );
	$order->set_payment_method_title( __( 'Admin grant', 'tutor-sso' ) );
	$order->calculate_totals( false );
	$order->save();

	$order->update_status(
		'completed',
		sprintf(
			/* translators: %s: LMS grant identifier. */
			__( 'Subscription granted by an admin from the LMS (grant %s). Nothing was charged and it does not renew.', 'tutor-sso' ),
			$grant_id
		)
	);

	return $order;
}

/**
 * Whether a grant's email is sent or already waiting to be sent.
 *
 * @param array $row Grant row.
 * @return bool
 */
function subscription_grant_email_handled( $row ) {
	$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $row['parent_order_id'] ) : null;

	if ( $order && 'yes' === $order->get_meta( SUBSCRIPTION_GRANT_EMAIL_SENT_META ) ) {
		return true;
	}

	return function_exists( 'as_has_scheduled_action' )
		&& as_has_scheduled_action( SUBSCRIPTION_GRANT_EMAIL_HOOK, array( (int) $row['id'] ), SUBSCRIPTION_AS_GROUP );
}

/**
 * The answer for a grant_id already on file, queueing its email if a first
 * request saved the grant but never got as far as queueing it.
 *
 * Call only under the learner's lock, so it cannot race the first request.
 *
 * @param string $grant_id   LMS grant identifier.
 * @param array  $row        The row on file.
 * @param int    $user_id    Learner.
 * @param int    $package_id Requested plan.
 * @return array
 */
function subscription_grant_answer_and_notify( $grant_id, $row, $user_id, $package_id ) {
	$answer = subscription_grant_answer_existing( $grant_id, $row, $user_id, $package_id );

	if ( 'created' === $answer['result'] && ! subscription_grant_email_handled( $row ) ) {
		subscription_grant_queue_email( (int) $row['id'] );
	}

	return $answer;
}

/**
 * Subscribe one learner.
 *
 * @param array       $entry   One validated entry of `users`.
 * @param \WC_Product $product Plan.
 * @return array The learner's result.
 */
function subscription_grant_one( $entry, $product ) {
	$grant_id   = (string) $entry['grant_id'];
	$package_id = (int) $product->get_id();
	$email      = isset( $entry['email'] ) && is_string( $entry['email'] ) ? sanitize_email( trim( $entry['email'] ) ) : '';
	$username   = isset( $entry['username'] ) && is_string( $entry['username'] ) ? trim( $entry['username'] ) : '';
	$full_name  = isset( $entry['full_name'] ) && is_string( $entry['full_name'] ) ? trim( $entry['full_name'] ) : '';

	if ( '' === $email || ! is_email( $email ) || '' === $username || '' === sanitize_user( $username, true ) ) {
		return subscription_grant_result( $grant_id, 'failed', 'invalid_user' );
	}

	// Seen before: the same answer, and no second email.
	$existing = subscription_grant_find( $grant_id );

	if ( $existing ) {
		$known  = sso_find_existing_user( $username, $email );
		$answer = subscription_grant_answer_existing( $grant_id, $existing, $known ? (int) $known->ID : 0, $package_id );

		// Answered here unless the email may still be owed; that is settled
		// below, under the lock.
		if ( 'created' !== $answer['result'] || subscription_grant_email_handled( $existing ) ) {
			return $answer;
		}
	}

	$user_id = subscription_grant_user( $username, $email, $full_name );

	if ( is_wp_error( $user_id ) ) {
		return subscription_grant_result( $grant_id, 'failed', $user_id->get_error_code() );
	}

	if ( ! subscription_grant_lock( $user_id ) ) {
		return subscription_grant_result( $grant_id, 'failed', 'busy' );
	}

	try {
		// Again under the lock: a first request with this grant_id may have just
		// finished.
		$existing = subscription_grant_find( $grant_id );

		if ( $existing ) {
			return subscription_grant_answer_and_notify( $grant_id, $existing, $user_id, $package_id );
		}

		$blocking = subscription_grant_blocking( $user_id );

		if ( $blocking ) {
			return subscription_grant_result( $grant_id, 'skipped', $blocking['reason'], $blocking['row'] );
		}

		$created = null;

		try {
			$order = subscription_grant_create_order( $user_id, $product, $grant_id, $created );
		} catch ( \Throwable $e ) {
			// Often another plugin's hook on order completion, after capture has
			// already saved the grant: then the grant stands and is reported.
			error_log( sprintf( '[tutor-sso] grant %s: error while creating its order: %s', $grant_id, $e->getMessage() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log

			$row = subscription_grant_find( $grant_id );

			if ( $row && $created && (int) $row['parent_order_id'] === (int) $created->get_id() ) {
				subscription_grant_queue_email( (int) $row['id'] );

				return subscription_grant_result( $grant_id, 'created', null, $row );
			}

			// No grant came of it: the half-made order must not stand.
			if ( $created ) {
				try {
					$created->update_status( 'cancelled', __( 'Grant not recorded; this order gave no subscription.', 'tutor-sso' ) );
				} catch ( \Throwable $ignored ) {
					unset( $ignored );
				}
			}

			return $row
				? subscription_grant_answer_and_notify( $grant_id, $row, $user_id, $package_id )
				: subscription_grant_result( $grant_id, 'failed', 'save_failed' );
		}

		if ( is_wp_error( $order ) ) {
			return subscription_grant_result( $grant_id, 'failed', 'save_failed' );
		}

		$row = subscription_grant_find( $grant_id );

		if ( $row && (int) $row['parent_order_id'] === (int) $order->get_id() ) {
			subscription_grant_queue_email( (int) $row['id'] );

			return subscription_grant_result( $grant_id, 'created', null, $row );
		}

		// Capture wrote no row for this order: refused by the unique grant_id
		// (another request won the race) or failed outright. Nothing was given,
		// so the order must not stand as if it had been.
		$order->update_status( 'cancelled', __( 'Grant not recorded; this order gave no subscription.', 'tutor-sso' ) );

		return $row
			? subscription_grant_answer_and_notify( $grant_id, $row, $user_id, $package_id )
			: subscription_grant_result( $grant_id, 'failed', 'save_failed' );
	} finally {
		subscription_grant_unlock( $user_id );
	}
}

// ── Revoking ─────────────────────────────────────────────────────────────────

/**
 * The W3 answer for a grant row.
 *
 * @param array  $row    The grant.
 * @param string $result revoked, already_revoked or already_ended.
 * @return array
 */
function subscription_grant_revoke_answer( $row, $result ) {
	$until = subscription_paid_until( $row );

	return array(
		'grant_id'                  => (string) $row['grant_id'],
		'wordpress_subscription_id' => (string) $row['external_id'],
		'result'                    => $result,
		'ends_at'                   => $until > 0 ? subscription_order_iso8601( $until ) : null,
	);
}

/**
 * End a grant now. Repeating it is safe.
 *
 * @param string $grant_id LMS grant identifier (a wordpress_subscription_id is
 *                         accepted too, so a paid one is refused explicitly).
 * @return array|\WP_Error
 */
function subscription_grant_revoke( $grant_id ) {
	$row = subscription_grant_find( $grant_id );

	if ( ! $row ) {
		$row = subscription_find_by_external_id( $grant_id );
	}

	if ( ! $row ) {
		// Exactly this code: WordPress answers rest_no_route when the endpoint
		// itself is missing, and the LMS must tell the two apart.
		return new \WP_Error( 'grant_not_found', __( 'No grant with this identifier.', 'tutor-sso' ), array( 'status' => 404 ) );
	}

	if ( ! subscription_is_grant( $row ) ) {
		return new \WP_Error( 'not_a_grant', __( 'This is a paid subscription and cannot be revoked here.', 'tutor-sso' ), array( 'status' => 409 ) );
	}

	if ( 'revoked' === $row['status'] ) {
		return subscription_grant_revoke_answer( $row, 'already_revoked' );
	}

	if ( ! subscription_grant_is_live( $row ) ) {
		return subscription_grant_revoke_answer( $row, 'already_ended' );
	}

	global $wpdb;

	$table = subscriptions_table();
	$now   = gmdate( 'Y-m-d H:i:s' );

	// One conditional UPDATE, so two revokes at once cannot both apply it.
	$changed = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->prepare(
			"UPDATE {$table} SET status = 'revoked', cancelled_at = %s, paid_until = %s WHERE id = %d AND status = 'active' AND paid_until > %s",
			$now,
			$now,
			(int) $row['id'],
			$now
		)
	);

	$fresh = subscription_get( (int) $row['id'] );

	if ( 1 !== (int) $changed || ! $fresh ) {
		// Someone else changed it first: answer from what is there now.
		$fresh = $fresh ? $fresh : $row;

		return subscription_grant_revoke_answer( $fresh, 'revoked' === $fresh['status'] ? 'already_revoked' : 'already_ended' );
	}

	$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $fresh['parent_order_id'] ) : null;

	if ( $order ) {
		$order->add_order_note( __( 'Grant revoked from the LMS. Access ended now.', 'tutor-sso' ) );
	}

	/**
	 * Fires when an admin grant is revoked.
	 *
	 * @param int $subscription_id Row id.
	 */
	do_action( 'tutor_sso_subscription_grant_revoked', (int) $fresh['id'] );

	subscription_grant_queue_revoke_email( (int) $fresh['id'] );

	return subscription_grant_revoke_answer( $fresh, 'revoked' );
}

// ── Email ────────────────────────────────────────────────────────────────────

/**
 * A date as the program certificate shows it: "١٤ نوفمبر ٢٠٢٦".
 *
 * Fixed day-month-year order whatever the site's date setting, and Arabic-Indic
 * digits, which WordPress does not produce on its own.
 *
 * @param int $timestamp Unix timestamp.
 * @return string
 */
function subscription_grant_email_date( $timestamp ) {
	$timestamp = (int) $timestamp;

	if ( $timestamp <= 0 ) {
		return '—';
	}

	return strtr(
		(string) wp_date( 'j F Y', $timestamp ),
		array(
			'0' => '٠',
			'1' => '١',
			'2' => '٢',
			'3' => '٣',
			'4' => '٤',
			'5' => '٥',
			'6' => '٦',
			'7' => '٧',
			'8' => '٨',
			'9' => '٩',
		)
	);
}

/**
 * Queue one grant email on Action Scheduler, so a slow mail server never holds
 * up the API. Without Action Scheduler it is sent at once.
 *
 * @param string $hook            Action hook.
 * @param int    $subscription_id Row id.
 * @return void
 */
function subscription_grant_queue_mail( $hook, $subscription_id ) {
	if ( function_exists( 'as_enqueue_async_action' ) ) {
		as_enqueue_async_action( $hook, array( (int) $subscription_id ), SUBSCRIPTION_AS_GROUP );
		return;
	}

	do_action( $hook, (int) $subscription_id );
}

/**
 * Queue the email for a new grant.
 *
 * @param int $subscription_id Row id.
 * @return void
 */
function subscription_grant_queue_email( $subscription_id ) {
	subscription_grant_queue_mail( SUBSCRIPTION_GRANT_EMAIL_HOOK, $subscription_id );
}

/**
 * Queue the email for a revoked grant.
 *
 * @param int $subscription_id Row id.
 * @return void
 */
function subscription_grant_queue_revoke_email( $subscription_id ) {
	subscription_grant_queue_mail( SUBSCRIPTION_GRANT_REVOKE_EMAIL_HOOK, $subscription_id );
}

/**
 * What both grant emails need about the learner and the package.
 *
 * @param array $row Subscription row.
 * @return array|null { user, name, package }, or null when there is no one to write to.
 */
function subscription_grant_mail_context( $row ) {
	$user = get_userdata( (int) $row['user_id'] );

	if ( ! $user || ! is_email( $user->user_email ) ) {
		return null;
	}

	$product = function_exists( 'wc_get_product' ) ? wc_get_product( (int) $row['product_id'] ) : null;

	return array(
		'user'    => $user,
		'name'    => '' !== trim( (string) $user->first_name ) ? $user->first_name : $user->display_name,
		'package' => $product ? wp_strip_all_tags( (string) $product->get_name() ) : subscription_account_period_label( (string) $row['period'] ),
	);
}

/**
 * Send one grant email in the WooCommerce layout, or plain HTML without it.
 *
 * A mail error never changes the grant; it is only logged.
 *
 * @param array  $row     Subscription row.
 * @param string $to      Address.
 * @param string $subject Subject.
 * @param string $heading Heading inside the layout.
 * @param string $body    HTML body.
 * @return bool Whether it was handed to the mail server.
 */
function subscription_grant_mail( $row, $to, $subject, $heading, $body ) {
	if ( function_exists( 'WC' ) && WC()->mailer() ) {
		$mailer = WC()->mailer();
		$sent   = (bool) $mailer->send( $to, $subject, $mailer->wrap_message( $heading, $body ) );
	} else {
		$sent = (bool) wp_mail( $to, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	if ( ! $sent ) {
		error_log( sprintf( '[tutor-sso] grant email "%s" to user #%d failed (subscription #%d)', $subject, (int) $row['user_id'], (int) $row['id'] ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	return $sent;
}

/**
 * Send the email for a new grant: once, and only while it is still live.
 *
 * The text is a draft awaiting the owner's approval.
 *
 * @param int $subscription_id Row id.
 * @return void
 */
function subscription_grant_send_email( $subscription_id ) {
	$row = subscription_get( (int) $subscription_id );

	if ( ! subscription_grant_is_live( $row ) ) {
		return;
	}

	$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $row['parent_order_id'] ) : null;

	if ( $order && 'yes' === $order->get_meta( SUBSCRIPTION_GRANT_EMAIL_SENT_META ) ) {
		return;
	}

	$context = subscription_grant_mail_context( $row );

	if ( ! $context ) {
		return;
	}

	$start = strtotime( $row['created_at'] . ' UTC' );
	$end   = subscription_paid_until( $row );
	$link  = function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( SUBSCRIPTION_ACCOUNT_ENDPOINT ) : home_url( '/' );

	$subject = __( 'تم تفعيل اشتراكك في رواق', 'tutor-sso' );
	$heading = __( 'اشتراكك في رواق مُفعَّل', 'tutor-sso' );

	$body  = '<p>' . esc_html( sprintf( /* translators: %s: learner name. */ __( 'مرحبًا %s،', 'tutor-sso' ), $context['name'] ) ) . '</p>';
	$body .= '<p>' . esc_html__( 'فعّلت إدارة رواق لك اشتراكًا في المنصة:', 'tutor-sso' ) . ' <strong>' . esc_html( $context['package'] ) . '</strong></p>';
	$body .= '<ul>';
	$body .= '<li>' . esc_html( sprintf( /* translators: %s: date. */ __( 'تاريخ البدء: %s', 'tutor-sso' ), subscription_grant_email_date( $start ) ) ) . '</li>';
	$body .= '<li>' . esc_html( sprintf( /* translators: %s: date. */ __( 'تاريخ الانتهاء: %s', 'tutor-sso' ), subscription_grant_email_date( $end ) ) ) . '</li>';
	$body .= '</ul>';
	$body .= '<p>' . esc_html__( 'لم يُحصَّل منك أي مبلغ، ولا يتجدد هذا الاشتراك تلقائيًا.', 'tutor-sso' ) . '</p>';
	$body .= '<p><a href="' . esc_url( $link ) . '">' . esc_html__( 'الانتقال إلى صفحة الاشتراك في حسابك', 'tutor-sso' ) . '</a></p>';

	if ( ! subscription_grant_mail( $row, $context['user']->user_email, $subject, $heading, $body ) ) {
		return;
	}

	if ( $order ) {
		$order->update_meta_data( SUBSCRIPTION_GRANT_EMAIL_SENT_META, 'yes' );
		$order->save();
	}
}
add_action( SUBSCRIPTION_GRANT_EMAIL_HOOK, __NAMESPACE__ . '\\subscription_grant_send_email' );

/**
 * Send the email for a revoked grant: once, and only to a learner who was told
 * about the grant. A grant revoked before its own email went out ends silently,
 * so nobody hears "it ended" about something they never heard began.
 *
 * The text is a draft awaiting the owner's approval. It gives no reason: the
 * LMS does not send one, and some reasons do not belong in an automatic email.
 *
 * @param int $subscription_id Row id.
 * @return void
 */
function subscription_grant_send_revoke_email( $subscription_id ) {
	$row = subscription_get( (int) $subscription_id );

	if ( ! $row || ! subscription_is_grant( $row ) || 'revoked' !== $row['status'] ) {
		return;
	}

	$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $row['parent_order_id'] ) : null;

	if ( ! $order
		|| 'yes' !== $order->get_meta( SUBSCRIPTION_GRANT_EMAIL_SENT_META )
		|| 'yes' === $order->get_meta( SUBSCRIPTION_GRANT_REVOKE_EMAIL_SENT_META ) ) {
		return;
	}

	$context = subscription_grant_mail_context( $row );

	if ( ! $context ) {
		return;
	}

	$ended = subscription_paid_until( $row );
	$link  = subscription_account_resubscribe_url( $row );
	$link  = '' !== $link ? $link : home_url( '/' );

	$subject = __( 'انتهى اشتراكك في رواق', 'tutor-sso' );
	$heading = __( 'انتهى اشتراكك في رواق', 'tutor-sso' );

	$body  = '<p>' . esc_html( sprintf( /* translators: %s: learner name. */ __( 'مرحبًا %s،', 'tutor-sso' ), $context['name'] ) ) . '</p>';
	$body .= '<p>' . esc_html( sprintf( /* translators: 1: package name, 2: date. */ __( 'انتهى الاشتراك «%1$s» الذي فعّلته لك إدارة رواق، اعتبارًا من %2$s.', 'tutor-sso' ), $context['package'], subscription_grant_email_date( $ended ) ) ) . '</p>';
	$body .= '<p>' . esc_html__( 'يمكنك الاشتراك من جديد في أي وقت من صفحة الخطط.', 'tutor-sso' ) . '</p>';
	$body .= '<p><a href="' . esc_url( $link ) . '">' . esc_html__( 'الانتقال إلى صفحة الخطط', 'tutor-sso' ) . '</a></p>';

	if ( ! subscription_grant_mail( $row, $context['user']->user_email, $subject, $heading, $body ) ) {
		return;
	}

	$order->update_meta_data( SUBSCRIPTION_GRANT_REVOKE_EMAIL_SENT_META, 'yes' );
	$order->save();
}
add_action( SUBSCRIPTION_GRANT_REVOKE_EMAIL_HOOK, __NAMESPACE__ . '\\subscription_grant_send_revoke_email' );

/**
 * Keep WooCommerce's own order emails away from grant orders: the learner gets
 * the grant email instead, and the store does not get 50 "new order" emails for
 * one admin action.
 *
 * @param bool  $enabled Whether the email is enabled.
 * @param mixed $object  The email's object, an order for these emails.
 * @return bool
 */
function subscription_grant_no_wc_email( $enabled, $object = null ) {
	if ( is_object( $object ) && is_a( $object, 'WC_Order' ) && subscription_is_grant_order( $object ) ) {
		return false;
	}

	return $enabled;
}

foreach ( array( 'new_order', 'customer_processing_order', 'customer_completed_order', 'customer_on_hold_order', 'customer_invoice' ) as $tutor_sso_grant_email_id ) {
	add_filter( 'woocommerce_email_enabled_' . $tutor_sso_grant_email_id, __NAMESPACE__ . '\\subscription_grant_no_wc_email', 10, 2 );
}
unset( $tutor_sso_grant_email_id );

// ── REST API ─────────────────────────────────────────────────────────────────

/**
 * Permission for all three endpoints: a logged-in (JWT) account with
 * manage_options. Errors match the other rwaq/v1 controllers.
 *
 * @param \WP_REST_Request $request Request.
 * @return true|\WP_Error
 */
function subscription_grants_permission( $request ) {
	if ( ! is_user_logged_in() ) {
		return new \WP_Error(
			'tutor_sso_rest_unauthorized',
			__( 'Authentication required. Send a valid JWT as an Authorization: Bearer header.', 'tutor-sso' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * Filter the capability required to list packages, grant and revoke.
	 *
	 * @param string           $capability Default 'manage_options'.
	 * @param \WP_REST_Request $request    The current request.
	 */
	$capability = apply_filters( 'tutor_sso_subscription_grants_capability', 'manage_options', $request );

	if ( ! current_user_can( $capability ) ) {
		return new \WP_Error(
			'tutor_sso_rest_forbidden',
			__( 'You do not have permission to manage subscription grants.', 'tutor-sso' ),
			array( 'status' => 403 )
		);
	}

	return true;
}

/**
 * 409 when the table is not ready for grants, after trying the upgrade once.
 *
 * @return true|\WP_Error
 */
function subscription_grants_require_schema() {
	subscriptions_install_table();

	if ( subscriptions_schema_ready() ) {
		return true;
	}

	// 409, not 5xx: the LMS reads any 5xx as "some learners may be subscribed".
	return new \WP_Error( 'subscriptions_unavailable', __( 'The subscriptions table is not ready.', 'tutor-sso' ), array( 'status' => 409 ) );
}

/**
 * A 400 naming the first problem found.
 *
 * @param string $field   Path of the failing field, e.g. users[3].grant_id.
 * @param string $problem missing, invalid, empty, too_many or duplicate.
 * @param string $message For logs.
 * @return \WP_Error
 */
function subscription_grants_invalid( $field, $problem, $message ) {
	return new \WP_Error(
		'invalid_request',
		$message,
		array(
			'status'  => 400,
			'field'   => $field,
			'problem' => $problem,
		)
	);
}

/**
 * Validate a grant body. Email and username are not checked here: a bad one
 * fails only that learner (invalid_user), not the whole call.
 *
 * @param mixed $body Decoded JSON body.
 * @return array{package_id:int,users:array}|\WP_Error
 */
function subscription_grants_validate( $body ) {
	if ( ! is_array( $body ) ) {
		return subscription_grants_invalid( 'body', 'invalid', 'The body must be a JSON object.' );
	}

	if ( ! array_key_exists( 'package_id', $body ) || null === $body['package_id'] || '' === $body['package_id'] ) {
		return subscription_grants_invalid( 'package_id', 'missing', 'package_id is required.' );
	}

	// A number, or a string of digits.
	$package = $body['package_id'];

	if ( ! ( is_int( $package ) || ( is_string( $package ) && ctype_digit( $package ) ) ) || (int) $package <= 0 ) {
		return subscription_grants_invalid( 'package_id', 'invalid', 'package_id must be a positive integer.' );
	}

	if ( ! array_key_exists( 'users', $body ) || null === $body['users'] ) {
		return subscription_grants_invalid( 'users', 'missing', 'users is required.' );
	}

	$users = $body['users'];

	if ( ! is_array( $users ) || ( ! empty( $users ) && array_keys( $users ) !== range( 0, count( $users ) - 1 ) ) ) {
		return subscription_grants_invalid( 'users', 'invalid', 'users must be a list.' );
	}

	if ( empty( $users ) ) {
		return subscription_grants_invalid( 'users', 'empty', 'users must not be empty.' );
	}

	if ( count( $users ) > SUBSCRIPTION_GRANTS_MAX_USERS ) {
		return subscription_grants_invalid( 'users', 'too_many', sprintf( 'users holds more than %d entries.', SUBSCRIPTION_GRANTS_MAX_USERS ) );
	}

	$seen = array();

	foreach ( $users as $index => $entry ) {
		$path = 'users[' . $index . ']';

		if ( ! is_array( $entry ) ) {
			return subscription_grants_invalid( $path, 'invalid', $path . ' must be an object.' );
		}

		if ( ! isset( $entry['grant_id'] ) || '' === $entry['grant_id'] ) {
			return subscription_grants_invalid( $path . '.grant_id', 'missing', $path . '.grant_id is required.' );
		}

		if ( ! is_string( $entry['grant_id'] ) || ! preg_match( SUBSCRIPTION_GRANT_ID_PATTERN, $entry['grant_id'] ) ) {
			return subscription_grants_invalid( $path . '.grant_id', 'invalid', $path . '.grant_id must match ^[A-Za-z0-9_-]{1,64}$.' );
		}

		if ( isset( $seen[ $entry['grant_id'] ] ) ) {
			return subscription_grants_invalid( $path . '.grant_id', 'duplicate', $path . '.grant_id is repeated in this request.' );
		}

		$seen[ $entry['grant_id'] ] = true;
	}

	return array(
		'package_id' => (int) $package,
		'users'      => $users,
	);
}

/**
 * W1: the packages an admin can grant.
 *
 * @return \WP_REST_Response|\WP_Error
 */
function subscription_grants_rest_packages() {
	if ( ! subscriptions_enabled() ) {
		return new \WP_Error( 'subscriptions_disabled', __( 'Subscriptions are switched off.', 'tutor-sso' ), array( 'status' => 409 ) );
	}

	return new \WP_REST_Response( array( 'packages' => subscription_grant_packages() ), 200 );
}

/**
 * W2: subscribe a list of learners. 200 whenever the list was processed, with
 * exactly one result per entry; an error status only when nobody was touched.
 *
 * @param \WP_REST_Request $request Request.
 * @return \WP_REST_Response|\WP_Error
 */
function subscription_grants_rest_grant( $request ) {
	if ( ! subscriptions_enabled() ) {
		return new \WP_Error( 'subscriptions_disabled', __( 'Subscriptions are switched off.', 'tutor-sso' ), array( 'status' => 409 ) );
	}

	$ready = subscription_grants_require_schema();

	if ( is_wp_error( $ready ) ) {
		return $ready;
	}

	$valid = subscription_grants_validate( $request->get_json_params() );

	if ( is_wp_error( $valid ) ) {
		return $valid;
	}

	$product = subscription_grant_package( $valid['package_id'] );

	if ( ! $product ) {
		return new \WP_Error( 'package_not_available', __( 'This package cannot be granted.', 'tutor-sso' ), array( 'status' => 409 ) );
	}

	$results = array();

	foreach ( $valid['users'] as $entry ) {
		// One learner's failure never stops the rest.
		try {
			$results[] = subscription_grant_one( $entry, $product );
		} catch ( \Throwable $e ) {
			error_log( sprintf( '[tutor-sso] grant %s crashed: %s', (string) $entry['grant_id'], $e->getMessage() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			$results[] = subscription_grant_result( (string) $entry['grant_id'], 'failed', 'save_failed' );
		}
	}

	return new \WP_REST_Response( array( 'results' => $results ), 200 );
}

/**
 * W3: revoke a grant. Works with the feature switched off, so a grant can still
 * be ended after the switch was turned off while grants were live.
 *
 * @param \WP_REST_Request $request Request.
 * @return \WP_REST_Response|\WP_Error
 */
function subscription_grants_rest_revoke( $request ) {
	$ready = subscription_grants_require_schema();

	if ( is_wp_error( $ready ) ) {
		return $ready;
	}

	$result = subscription_grant_revoke( (string) $request['grant_id'] );

	return is_wp_error( $result ) ? $result : new \WP_REST_Response( $result, 200 );
}

/**
 * Register the three routes.
 *
 * @return void
 */
function subscription_grants_register_routes() {
	register_rest_route(
		'rwaq/v1',
		'/subscription-packages',
		array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => __NAMESPACE__ . '\\subscription_grants_rest_packages',
			'permission_callback' => __NAMESPACE__ . '\\subscription_grants_permission',
		)
	);

	register_rest_route(
		'rwaq/v1',
		'/subscription-grants',
		array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => __NAMESPACE__ . '\\subscription_grants_rest_grant',
			'permission_callback' => __NAMESPACE__ . '\\subscription_grants_permission',
		)
	);

	register_rest_route(
		'rwaq/v1',
		'/subscription-grants/(?P<grant_id>[A-Za-z0-9_-]{1,64})/revoke',
		array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => __NAMESPACE__ . '\\subscription_grants_rest_revoke',
			'permission_callback' => __NAMESPACE__ . '\\subscription_grants_permission',
		)
	);
}
add_action( 'rest_api_init', __NAMESPACE__ . '\\subscription_grants_register_routes' );
