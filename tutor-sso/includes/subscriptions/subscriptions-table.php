<?php
/**
 * The subscriptions table.
 *
 * A table rather than a custom post type: the only query that has to be fast is
 * "which subscriptions are due now", which is one indexed lookup here and a
 * meta_query against postmeta otherwise.
 *
 * Created from a stored schema version rather than an activation hook — the
 * plugin registers none, and one would not fire for an install that is already
 * active, so the table would silently never appear.
 *
 * `external_id` is the identifier the LMS keys a subscription on. It is stored
 * rather than derived from the row id so it survives anything that renumbers
 * the table — a migration, a re-import, a rebuild — and so two installs can
 * never mint the same value. The LMS holds it permanently, so a row whose
 * identifier changed would silently stop extending its subscription and start
 * creating duplicates instead.
 *
 * @package tutor-sso
 */

namespace TutorSSO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bump when the schema below changes, so dbDelta runs again.
 */
const SUBSCRIPTIONS_DB_VERSION = '6';

/**
 * Option holding the installed schema version.
 */
const SUBSCRIPTIONS_DB_VERSION_OPTION = 'tutor_sso_subscriptions_db_version';

/**
 * Full table name, prefix included.
 *
 * @return string
 */
function subscriptions_table() {
	global $wpdb;

	return $wpdb->prefix . 'tutor_sso_subscriptions';
}

/**
 * Create or update the table when the schema version has moved.
 *
 * @return void
 */
function subscriptions_install_table() {
	// Deliberately not gated on the feature switch. An empty table costs
	// nothing and nothing queries it, whereas creating it only once the switch
	// is flipped would make its existence depend on an admin page load
	// happening afterwards — a fragile ordering dependency for something that
	// has to be there the moment a plan is sold.
	if ( (string) get_option( SUBSCRIPTIONS_DB_VERSION_OPTION ) === SUBSCRIPTIONS_DB_VERSION ) {
		return;
	}

	// A failed upgrade is retried, but not on every page load.
	if ( get_transient( 'tutor_sso_subscriptions_upgrade_failed' ) ) {
		return;
	}

	global $wpdb;

	$table   = subscriptions_table();
	$collate = $wpdb->get_charset_collate();

	// dbDelta is picky: two spaces after PRIMARY KEY, one field per line, and
	// KEY names it can match against SHOW INDEX.
	//
	// No comments inside the SQL. On an existing table dbDelta reads each line's
	// first word as a column name, so a "-- note" line becomes an attempt to
	// ADD COLUMN "--", which fails on every upgrade.
	//
	// external_id is nullable rather than NOT NULL DEFAULT '': MySQL allows any
	// number of NULLs in a unique index but only one '', so a row that somehow
	// arrived without an identifier would otherwise block every later one.
	//
	// lms_status is the status the LMS last confirmed for a status change, and
	// lms_sync_error why the last attempt failed; see subscriptions-lms.php.
	//
	// paid_until is the end of the last period actually paid for — what the
	// customer keeps after cancelling, and where the next period starts.
	// next_payment_at is only when the next charge is attempted: a day before
	// paid_until normally (subscription_charge_at()), the retry date while a
	// payment is failing, and cleared on cancel.
	//
	// amount is the sign-up total, tax included, as shown to the customer.
	// net_amount is the plan price before tax that renewals charge (plus tax at
	// the current rate); NULL on rows from before it was stored.
	//
	// source is 'purchase' for a paid subscription and 'admin' for one granted
	// through the grants API (subscriptions-grants.php). grant_id is the LMS's
	// own identifier for a grant — NULL for purchases, unique for grants, so a
	// repeated grant request cannot create a second row.
	$sql = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		external_id varchar(64) DEFAULT NULL,
		user_id bigint(20) unsigned NOT NULL,
		product_id bigint(20) unsigned NOT NULL,
		parent_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
		status varchar(20) NOT NULL DEFAULT 'active',
		period varchar(20) NOT NULL DEFAULT 'monthly',
		amount decimal(19,4) NOT NULL DEFAULT 0.0000,
		net_amount decimal(19,4) DEFAULT NULL,
		currency char(3) NOT NULL DEFAULT '',
		gateway_id varchar(100) NOT NULL DEFAULT '',
		token_id bigint(20) unsigned NOT NULL DEFAULT 0,
		next_payment_at datetime DEFAULT NULL,
		failure_count smallint(5) unsigned NOT NULL DEFAULT 0,
		created_at datetime NOT NULL,
		cancelled_at datetime DEFAULT NULL,
		paid_until datetime DEFAULT NULL,
		lms_status varchar(20) DEFAULT NULL,
		lms_sync_error varchar(255) DEFAULT NULL,
		source varchar(20) NOT NULL DEFAULT 'purchase',
		grant_id varchar(64) DEFAULT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY external_id (external_id),
		UNIQUE KEY grant_id (grant_id),
		KEY user_id (user_id),
		KEY parent_order_id (parent_order_id),
		KEY due (status, next_payment_at)
	) {$collate};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );

	// Only record the version once the columns are really there. dbDelta reports
	// nothing useful on failure, and a version stored over a failed upgrade would
	// never be retried — while every query naming the new columns kept failing.
	$columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table}", 0 ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$missing = array_diff( array( 'source', 'grant_id' ), (array) $columns );

	if ( ! empty( $missing ) ) {
		error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			sprintf( '[tutor-sso] subscriptions table upgrade incomplete, missing: %s. Will retry.', implode( ', ', $missing ) )
		);

		set_transient( 'tutor_sso_subscriptions_upgrade_failed', 1, 5 * MINUTE_IN_SECONDS );

		return;
	}

	// The UNIQUE index on grant_id is what makes a repeated grant request safe
	// across learners, so it is confirmed the same way.
	$index = $wpdb->get_var( "SHOW INDEX FROM {$table} WHERE Key_name = 'grant_id' AND Non_unique = 0" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	if ( null === $index ) {
		error_log( '[tutor-sso] subscriptions table upgrade incomplete, missing: UNIQUE index grant_id. Will retry.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log

		set_transient( 'tutor_sso_subscriptions_upgrade_failed', 1, 5 * MINUTE_IN_SECONDS );

		return;
	}

	// Autoloaded: this is now checked on every request (see below).
	update_option( SUBSCRIPTIONS_DB_VERSION_OPTION, SUBSCRIPTIONS_DB_VERSION, true );
}
// On init as well as admin_init: after a deploy nobody may open wp-admin for
// hours, and checkout and the grants API query the new columns before then.
add_action( 'admin_init', __NAMESPACE__ . '\\subscriptions_install_table' );
add_action( 'init', __NAMESPACE__ . '\\subscriptions_install_table', 5 );

/**
 * Whether the table has the current schema, grant columns included.
 *
 * The version is stored only after the columns were confirmed (see
 * subscriptions_install_table()), so this needs no query of its own.
 *
 * @return bool
 */
function subscriptions_schema_ready() {
	return (string) get_option( SUBSCRIPTIONS_DB_VERSION_OPTION ) === SUBSCRIPTIONS_DB_VERSION;
}

/**
 * Whether a subscription row is an admin grant rather than a purchase.
 *
 * Read from the row in PHP rather than filtered in SQL, so it is safe on a
 * table that has not been upgraded yet (no `source` column: a purchase).
 *
 * @param array|null $row Subscription row.
 * @return bool
 */
function subscription_is_grant( $row ) {
	return is_array( $row ) && 'admin' === ( $row['source'] ?? 'purchase' );
}

/**
 * Whether a grant still gives access: active and before its end date.
 *
 * Nothing moves a grant to "expired" when its date passes, so the date is what
 * decides — never the status alone.
 *
 * @param array|null $row Subscription row.
 * @return bool
 */
function subscription_grant_is_live( $row ) {
	return subscription_is_grant( $row )
		&& 'active' === ( $row['status'] ?? '' )
		&& subscription_paid_until( $row ) > time();
}

/**
 * SQL to leave out grants whose end date has passed, for a WHERE clause.
 *
 * Nothing moves an ended grant out of "active", so without this old grants
 * fill a query's LIMIT and push out the rows that matter. Only a stored date in
 * the past counts: a row without one is left for PHP to decide. Empty on a
 * table that has no source column yet.
 *
 * @return string Starts with " AND ", or ''.
 */
function subscription_sql_skip_ended_grants() {
	global $wpdb;

	if ( ! subscriptions_schema_ready() ) {
		return '';
	}

	return $wpdb->prepare(
		" AND NOT ( source = 'admin' AND paid_until IS NOT NULL AND paid_until <= %s )",
		gmdate( 'Y-m-d H:i:s' )
	);
}

/**
 * How many admin grants are still running.
 *
 * Switching subscriptions off hides the learner's subscription page, so it is
 * refused while any grant is live, as it is while anyone is still billed.
 *
 * @return int
 */
function subscriptions_live_grant_count() {
	global $wpdb;

	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! subscriptions_schema_ready() ) {
		return 0;
	}

	$table = subscriptions_table();

	$count = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE source = 'admin' AND status = 'active' AND paid_until > %s",
			gmdate( 'Y-m-d H:i:s' )
		)
	);

	return null === $count ? 0 : (int) $count;
}

/**
 * How many subscriptions are currently billing.
 *
 * Used to refuse switching the feature off while people are still being
 * charged. A missing or unreadable table counts as none: the renewal engine
 * could not be running either, so there is nothing to protect — and reporting
 * a phantom count would trap the administrator with a switch they can never
 * turn off.
 *
 * @return int
 */
function subscriptions_active_count() {
	global $wpdb;

	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return 0;
	}

	$table = subscriptions_table();

	// Grants are never charged, so they do not hold the switch on.
	$not_grant = subscriptions_schema_ready() ? " AND source <> 'admin'" : '';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$count = $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'active'{$not_grant}" );

	return null === $count ? 0 : (int) $count;
}

/**
 * The plan a customer is actively subscribed to, if any.
 *
 * Any plan, not a particular one: every plan unlocks the same subscription
 * courses, so a second one would charge twice for the same access. Active only,
 * so someone who has cancelled or expired can subscribe again.
 *
 * @param int $user_id Customer.
 * @return int Plan product ID, or 0.
 */
function subscription_user_active_product( $user_id ) {
	global $wpdb;

	$user_id = (int) $user_id;

	if ( ! $user_id || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return 0;
	}

	$table = subscriptions_table();

	// Whole rows, checked in PHP: a grant blocks buying only while it is live,
	// and an active grant past its end date must not (nothing expires it).
	$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->prepare(
			"SELECT * FROM {$table} WHERE user_id = %d AND status = 'active'" . subscription_sql_skip_ended_grants() . ' ORDER BY id DESC LIMIT 10',
			$user_id
		),
		ARRAY_A
	);

	foreach ( (array) $rows as $row ) {
		if ( ! subscription_is_grant( $row ) || subscription_grant_is_live( $row ) ) {
			return (int) $row['product_id'];
		}
	}

	return 0;
}

/**
 * Move a subscription's paid-until date forward.
 *
 * Only ever forward: a payment processed out of order, or replayed, must not
 * shorten what has already been paid for.
 *
 * @param int $subscription_id Row id.
 * @param int $until           End of the paid period, Unix timestamp.
 * @return void
 */
function subscription_extend_paid_until( $subscription_id, $until ) {
	global $wpdb;

	$until = (int) $until;

	if ( $until <= 0 ) {
		return;
	}

	$table = subscriptions_table();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table} SET paid_until = %s WHERE id = %d AND ( paid_until IS NULL OR paid_until < %s )",
			gmdate( 'Y-m-d H:i:s', $until ),
			(int) $subscription_id,
			gmdate( 'Y-m-d H:i:s', $until )
		)
	);
}

/**
 * When a subscription's paid period ends, as a Unix timestamp.
 *
 * Read from the row. A row from before the column existed is worked out once
 * from its last paid order and written back, so this costs a query only the
 * first time.
 *
 * @param array $row Subscription row.
 * @return int 0 when it cannot be known.
 */
function subscription_paid_until( $row ) {
	if ( ! is_array( $row ) ) {
		return 0;
	}

	if ( ! empty( $row['paid_until'] ) ) {
		$stored = strtotime( $row['paid_until'] . ' UTC' );

		if ( $stored ) {
			return (int) $stored;
		}
	}

	if ( empty( $row['external_id'] ) || ! function_exists( 'wc_get_orders' ) ) {
		return 0;
	}

	$orders = subscription_get_orders(
		array(
			'limit'  => -1,
			'status' => array( 'processing', 'completed' ),
		),
		array(
			array(
				'key'   => SUBSCRIPTION_ORDER_ID_META,
				'value' => (string) $row['external_id'],
			),
		)
	);

	$until = 0;

	foreach ( (array) $orders as $order ) {
		if ( is_object( $order ) && method_exists( $order, 'get_meta' ) ) {
			$until = max( $until, (int) $order->get_meta( SUBSCRIPTION_ORDER_ENDS_META ) );
		}
	}

	if ( $until > 0 && ! empty( $row['id'] ) ) {
		subscription_extend_paid_until( (int) $row['id'], $until );
	}

	return $until;
}
