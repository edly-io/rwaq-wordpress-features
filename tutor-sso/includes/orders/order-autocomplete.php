<?php
/**
 * Complete a paid order once everything it bought has been delivered.
 *
 * WooCommerce leaves a paid order of virtual products in "processing". Here it
 * moves to "completed" when, and only when:
 *
 *   - every item is a course, a program or a subscription;
 *   - every course is enrolled (Open edX Commerce request in status success);
 *   - every program is enrolled (Program Enrollments record in status success);
 *   - a subscription order has its subscription recorded;
 *   - the order reached the LMS orders API (when that sync is on).
 *
 * Anything else, a failed API call included, leaves the order in processing
 * for an admin to look at, with a note saying what is missing.
 *
 * Why not straight away: Open edX Commerce enrolls courses on
 * `woocommerce_order_status_changed` only while the order reads "processing",
 * so an order completed during that transition would never be enrolled. The
 * check therefore runs at the end of the request, after every handler — the
 * enrollments, the orders API, the gateway's `woocommerce_payment_complete` —
 * has had its turn. A request that dies before its end (a fatal error, a
 * killed process) leaves the order in processing, as before this existed.
 *
 * Only orders that move to processing from now on are considered; old orders
 * are never touched, so their customers get no emails.
 *
 * @package tutor-sso
 */

namespace TutorSSO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seconds after which a completion lock is treated as left over from a request
 * that died, and may be taken over.
 */
const ORDER_AUTOCOMPLETE_LOCK_TTL = 300;

/**
 * Order meta remembering the last "not completed" note, so repeated checks do
 * not repeat it.
 */
const ORDER_AUTOCOMPLETE_NOTE_META = '_tutor_sso_autocomplete_note';

/**
 * Orders waiting for the end-of-request check.
 *
 * @param int|null $order_id Order to add; null to read and clear the list.
 * @return int[] The list, when reading.
 */
function order_autocomplete_queue( $order_id = null ) {
	static $queue = array();

	if ( null === $order_id ) {
		$ids   = array_keys( $queue );
		$queue = array();

		return $ids;
	}

	$order_id = (int) $order_id;

	if ( $order_id <= 0 ) {
		return array();
	}

	if ( empty( $queue ) ) {
		add_action( 'shutdown', __NAMESPACE__ . '\\order_autocomplete_run_queue', 100 );
	}

	$queue[ $order_id ] = true;

	return array();
}

/**
 * Pick up orders as they become paid.
 *
 * @param int    $order_id Order ID.
 * @param string $from     Old status.
 * @param string $to       New status.
 */
function order_autocomplete_on_status_changed( $order_id, $from, $to ) {
	if ( 'processing' === $to ) {
		order_autocomplete_queue( $order_id );
	}
}
add_action( 'woocommerce_order_status_changed', __NAMESPACE__ . '\\order_autocomplete_on_status_changed', 100, 3 );

/**
 * Run the end-of-request checks.
 */
function order_autocomplete_run_queue() {
	foreach ( order_autocomplete_queue() as $order_id ) {
		order_autocomplete_maybe_complete( $order_id );
	}
}

/**
 * After an admin retries a failed course enrollment and it succeeds.
 *
 * @param string   $new_status New post status.
 * @param string   $old_status Old post status.
 * @param \WP_Post $post       Open edX Commerce enrollment request.
 */
function order_autocomplete_on_course_enrolled( $new_status, $old_status, $post ) {
	if ( 'success' !== $new_status || 'success' === $old_status || ! $post || OEC_ENROLLMENT_POST_TYPE !== $post->post_type ) {
		return;
	}

	$order_id = (int) get_post_meta( $post->ID, 'order_id', true );

	if ( $order_id ) {
		order_autocomplete_queue( $order_id );
	}
}
add_action( 'transition_post_status', __NAMESPACE__ . '\\order_autocomplete_on_course_enrolled', 10, 3 );

/**
 * After an admin retries a failed program enrollment and it succeeds.
 *
 * @param int $record_id Program Enrollments record.
 * @param int $order_id  Order ID.
 */
function order_autocomplete_on_program_enrolled( $record_id, $order_id ) {
	if ( $order_id ) {
		order_autocomplete_queue( $order_id );
	}
}
add_action( 'tutor_sso_program_enrolled', __NAMESPACE__ . '\\order_autocomplete_on_program_enrolled', 10, 2 );

/**
 * Whether a course item has been enrolled by Open edX Commerce.
 *
 * Open edX Commerce stores the request it made for each item on the order as
 * `enrollment_id{item_id}`, and the request's outcome as its post status.
 *
 * @param int $order_id Order ID.
 * @param int $item_id  Order item ID.
 * @return bool
 */
function order_autocomplete_course_enrolled( $order_id, $item_id ) {
	$request_id = (int) get_post_meta( (int) $order_id, 'enrollment_id' . (int) $item_id, true );

	if ( ! $request_id ) {
		return false;
	}

	$request = get_post( $request_id );

	return $request
		&& OEC_ENROLLMENT_POST_TYPE === $request->post_type
		&& 'success' === $request->post_status;
}

/**
 * What still stands between an order and "completed".
 *
 * @param \WC_Order $order Order.
 * @return array{eligible:bool,missing:string[]} Not eligible when the order sells
 *         anything other than courses, programs and subscriptions; `missing`
 *         lists what has not succeeded yet.
 */
function order_autocomplete_check( $order ) {
	$order_id = (int) $order->get_id();
	$items    = $order->get_items();
	$missing  = array();

	if ( empty( $items ) ) {
		return array(
			'eligible' => false,
			'missing'  => array(),
		);
	}

	foreach ( $items as $item_id => $item ) {
		$product_id = method_exists( $item, 'get_product_id' ) ? (int) $item->get_product_id() : 0;
		$name       = (string) $item->get_name();

		if ( ! $product_id ) {
			return array(
				'eligible' => false,
				'missing'  => array(),
			);
		}

		if ( function_exists( __NAMESPACE__ . '\\subscription_product_is_subscription' ) && subscription_product_is_subscription( $product_id ) ) {
			if ( '' === trim( (string) $order->get_meta( SUBSCRIPTION_ORDER_ID_META ) ) ) {
				/* translators: %s: product name. */
				$missing[] = sprintf( __( 'Subscription "%s" was not recorded.', 'tutor-sso' ), $name );
			}
			continue;
		}

		$is_course = 'yes' === trim( (string) get_post_meta( $product_id, 'is_openedx_course', true ) )
			&& '' !== trim( (string) get_post_meta( $product_id, '_course_id', true ) );

		if ( $is_course ) {
			if ( ! order_autocomplete_course_enrolled( $order_id, $item_id ) ) {
				/* translators: %s: product name. */
				$missing[] = sprintf( __( 'Course enrollment for "%s" has not succeeded.', 'tutor-sso' ), $name );
			}
			continue;
		}

		if ( function_exists( __NAMESPACE__ . '\\program_product_is_program' ) && program_product_is_program( $product_id ) ) {
			$program_key = trim( (string) get_post_meta( $product_id, PROGRAM_PRODUCT_KEY_META, true ) );
			$record_id   = '' !== $program_key ? program_enrollment_find( $order_id, $program_key ) : 0;

			if ( ! $record_id || 'success' !== program_enrollment_status( $record_id ) ) {
				/* translators: %s: product name. */
				$missing[] = sprintf( __( 'Program enrollment for "%s" has not succeeded.', 'tutor-sso' ), $name );
			}
			continue;
		}

		// Anything else is not ours to deliver.
		return array(
			'eligible' => false,
			'missing'  => array(),
		);
	}

	if ( orders_api_enabled() && 'sent' !== get_post_meta( $order_id, ORDERS_API_SENT_META, true ) ) {
		$missing[] = __( 'The order has not reached the LMS orders API.', 'tutor-sso' );
	}

	return array(
		'eligible' => true,
		'missing'  => $missing,
	);
}

/**
 * Complete the order if everything it bought has been delivered.
 *
 * Safe to call any number of times: only an order still in processing is
 * touched, and a short lock stops two requests (Moyasar's redirect and its
 * webhook, say) completing it — and emailing the customer — twice.
 *
 * @param int $order_id Order ID.
 * @return bool Whether the order was completed by this call.
 */
function order_autocomplete_maybe_complete( $order_id ) {
	$order_id = (int) $order_id;

	if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
		return false;
	}

	$lock = 'tutor_sso_autocomplete_lock_' . $order_id;

	try {
		$order = wc_get_order( $order_id );

		if ( ! $order || ! $order->has_status( 'processing' ) ) {
			// Clear a lock left by a request that died mid-completion.
			if ( false !== get_option( $lock ) ) {
				delete_option( $lock );
			}

			return false;
		}

		$check = order_autocomplete_check( $order );

		/**
		 * Filter whether a paid order is completed automatically.
		 *
		 * @param bool      $complete Whether every item was delivered.
		 * @param \WC_Order $order    Order.
		 * @param array     $check    { eligible: bool, missing: string[] }.
		 */
		$complete = (bool) apply_filters(
			'tutor_sso_autocomplete_order',
			$check['eligible'] && empty( $check['missing'] ),
			$order,
			$check
		);

		if ( ! $complete ) {
			if ( $check['eligible'] && ! empty( $check['missing'] ) ) {
				order_autocomplete_note_missing( $order, $check['missing'] );
			}

			return false;
		}

		// add_option() is atomic: it fails if another request holds the lock.
		// A lock older than the TTL is left over from a request that died.
		if ( ! add_option( $lock, time(), '', 'no' ) ) {
			if ( (int) get_option( $lock ) > time() - ORDER_AUTOCOMPLETE_LOCK_TTL ) {
				return false;
			}

			update_option( $lock, time(), false );
		}

		// Read again under the lock: another request may have completed it.
		$order = wc_get_order( $order_id );

		if ( ! $order || ! $order->has_status( 'processing' ) ) {
			delete_option( $lock );
			return false;
		}

		// The "left in processing" bookkeeping is no longer needed; it goes out
		// in the same save as the status.
		$order->delete_meta_data( ORDER_AUTOCOMPLETE_NOTE_META );

		$order->update_status(
			'completed',
			__( 'Completed automatically: every enrollment succeeded and the order reached the LMS.', 'tutor-sso' )
		);

		delete_option( $lock );

		return true;
	} catch ( \Throwable $e ) {
		delete_option( $lock );

		error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			sprintf( '[tutor-sso] completing order %d crashed: %s', $order_id, $e->getMessage() )
		);

		return false;
	}
}

/**
 * Say on the order why it was not completed, once per distinct reason.
 *
 * @param \WC_Order $order   Order.
 * @param string[]  $missing What has not succeeded.
 */
function order_autocomplete_note_missing( $order, $missing ) {
	$note = __( 'Left in processing:', 'tutor-sso' ) . ' ' . implode( ' ', $missing );
	$hash = md5( $note );

	if ( $hash === (string) $order->get_meta( ORDER_AUTOCOMPLETE_NOTE_META ) ) {
		return;
	}

	$order->update_meta_data( ORDER_AUTOCOMPLETE_NOTE_META, $hash );
	$order->save_meta_data();
	$order->add_order_note( $note );
}
