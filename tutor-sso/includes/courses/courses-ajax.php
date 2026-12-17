<?php
/**
 * AJAX handler for the courses catalog (infinite scroll + search + sort +
 * organization / category filters). Registered for logged-in and logged-out
 * visitors; verifies a nonce.
 * Returns rendered card HTML for the requested page plus a `has_more` flag.
 *
 * @package tutor-sso
 */

namespace TutorSSO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sanitize a possibly-array request value into a clean list of text values.
 *
 * @param mixed $value Raw request value.
 * @return string[]
 */
function courses_ajax_sanitize_list( $value ) {
	$value = is_array( $value ) ? $value : array( $value );
	$out   = array();

	foreach ( $value as $item ) {
		$item = sanitize_text_field( (string) $item );
		if ( '' !== $item ) {
			$out[] = $item;
		}
	}

	return $out;
}

/**
 * Read a possibly-array request value of LMS names (organizations, categories)
 * without altering them.
 *
 * sanitize_text_field() is wrong for these: it deletes "%" plus two hex digits,
 * strips anything tag-like and collapses inner whitespace, so a name such as
 * "Data%20Science" or "x < y" reaches the API changed and matches nothing. These
 * values are never printed; they only go to the API URL-encoded
 * (courses_build_query()) and are then checked against the API's own lists
 * (courses_restrict_org_args(), courses_ajax_category_list()). So only invalid
 * UTF-8 and control characters are removed, plus surrounding whitespace.
 *
 * @param mixed $value Raw (unslashed) request value.
 * @return string[]
 */
function courses_ajax_name_list( $value ) {
	$value = is_array( $value ) ? $value : array( $value );
	$out   = array();

	foreach ( $value as $item ) {
		if ( ! is_scalar( $item ) ) {
			continue;
		}

		$item = trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', wp_check_invalid_utf8( (string) $item ) ) );

		if ( '' !== $item && ! in_array( $item, $out, true ) ) {
			$out[] = $item;
		}
	}

	return $out;
}

/**
 * The requested categories, matched against the categories the filters API
 * lists: each match is sent with the API's exact spelling (case-insensitive
 * match), anything unknown is dropped.
 *
 * Two fallbacks keep the result honest rather than silently widening it: when
 * the category list cannot be read, the values are sent as they are; when none
 * of them is known, they are also sent as they are, so the API answers "no
 * courses" instead of the filter being dropped and every course shown.
 *
 * @param mixed $value Raw (unslashed) request value.
 * @return string[]
 */
function courses_ajax_category_list( $value ) {
	$requested = courses_ajax_name_list( $value );

	if ( empty( $requested ) ) {
		return $requested;
	}

	$lookup = array();
	foreach ( courses_categories() as $category ) {
		$lookup[ mb_strtolower( $category['slug'] ) ] = $category['slug'];
	}

	if ( empty( $lookup ) ) {
		return $requested;
	}

	$keep = array();
	foreach ( $requested as $item ) {
		$key = mb_strtolower( $item );

		if ( isset( $lookup[ $key ] ) && ! in_array( $lookup[ $key ], $keep, true ) ) {
			$keep[] = $lookup[ $key ];
		}
	}

	return empty( $keep ) ? $requested : $keep;
}

/**
 * AJAX: return a page of course cards, optionally searched / sorted / filtered.
 */
function ajax_load_courses() {
	if ( ! check_ajax_referer( 'tutor_sso_courses', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid security token. Please refresh and try again.', 'tutor-sso' ) ), 403 );
	}

	$page     = isset( $_GET['page'] ) ? max( 1, (int) $_GET['page'] ) : 1;
	$per_page = isset( $_GET['per_page'] ) ? max( 1, (int) $_GET['per_page'] ) : 9;
	$search   = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '';
	$ordering = isset( $_GET['ordering'] ) ? sanitize_key( wp_unslash( $_GET['ordering'] ) ) : '';
	$org      = courses_ajax_name_list( isset( $_GET['org'] ) ? wp_unslash( $_GET['org'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- names, allowlisted in courses_restrict_org_args().
	$category = courses_ajax_category_list( isset( $_GET['category'] ) ? wp_unslash( $_GET['category'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- names, allowlisted in courses_ajax_category_list().
	$pricing  = courses_ajax_sanitize_list( isset( $_GET['pricing'] ) ? wp_unslash( $_GET['pricing'] ) : array() );

	$per_page = min( $per_page, 48 );

	$data = courses_fetch(
		$page,
		$per_page,
		array(
			'search'   => $search,
			'ordering' => $ordering,
			'org'      => $org,
			'category' => $category,
			'pricing'  => $pricing,
		)
	);

	if ( ! empty( $data['error'] ) ) {
		wp_send_json_error(
			array( 'message' => __( 'حدث خطأ أثناء تحميل الدورات. يرجى المحاولة مرة أخرى.', 'tutor-sso' ) ),
			502
		);
	}

	$courses   = $data['results'];
	$total     = $data['total'];
	$num_pages = $data['num_pages'];

	$switched = switch_to_locale( get_locale() );
	$html     = courses_render_cards( $courses );
	if ( $switched ) {
		restore_previous_locale();
	}

	wp_send_json_success(
		array(
			'html'      => $html,
			'page'      => $page,
			'has_more'  => $page < $num_pages,
			'count'     => $total,
			'num_pages' => $num_pages,
		)
	);
}
add_action( 'wp_ajax_tutor_sso_load_courses', __NAMESPACE__ . '\\ajax_load_courses' );
add_action( 'wp_ajax_nopriv_tutor_sso_load_courses', __NAMESPACE__ . '\\ajax_load_courses' );
