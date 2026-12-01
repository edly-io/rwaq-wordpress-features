<?php
/**
 * QR card for WooCommerce coupons.
 *
 * Adds a QR column to Marketing → Coupons (the shop_coupon list). Its button
 * opens a preview of a printable coupon card in the same design as the LMS
 * enrollment-code card, with a button to save it as a PNG.
 *
 * The card shows the coupon code, the discount and the expiry date when one is
 * set. Its QR opens:
 * - the course or program page of the product, for a coupon limited to exactly
 *   one product;
 * - the site's home page for anything else (several products, all products, a
 *   category limit, or a product with no published course or program page).
 *
 * Everything is drawn in the browser (assets/js/coupon-qr.js): the QR by the
 * bundled qrcodegen library, which is the encoder behind the LMS's qrcode.react,
 * and the PNG by the bundled html-to-image. The coupon link is never sent to an
 * outside service.
 *
 * @package tutor-sso
 */

namespace TutorSSO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Script and style handle.
 */
const COUPON_QR_HANDLE = 'tutor-sso-coupon-qr';

/**
 * The coupon list's QR column key.
 */
const COUPON_QR_COLUMN = 'tutor_sso_qr';

/**
 * Add the QR column after the code column.
 *
 * @param array $columns Column key => label.
 * @return array
 */
function coupon_qr_add_column( $columns ) {
	$out = array();

	foreach ( $columns as $key => $label ) {
		$out[ $key ] = $label;

		if ( 'coupon_code' === $key ) {
			$out[ COUPON_QR_COLUMN ] = __( 'QR', 'tutor-sso' );
		}
	}

	// No code column (another plugin changed the list): put it last.
	if ( ! isset( $out[ COUPON_QR_COLUMN ] ) ) {
		$out[ COUPON_QR_COLUMN ] = __( 'QR', 'tutor-sso' );
	}

	return $out;
}
add_filter( 'manage_edit-shop_coupon_columns', __NAMESPACE__ . '\\coupon_qr_add_column', 20 );

/**
 * Render a row's QR button.
 *
 * @param string $column  Column key.
 * @param int    $post_id Coupon id.
 * @return void
 */
function coupon_qr_render_column( $column, $post_id ) {
	if ( COUPON_QR_COLUMN !== $column || ! class_exists( 'WC_Coupon' ) ) {
		return;
	}

	$coupon = new \WC_Coupon( (int) $post_id );
	$code   = $coupon->get_code();

	if ( '' === $code ) {
		return;
	}

	printf(
		'<button type="button" class="button-link tutor-sso-coupon-qr-open" data-coupon="%1$s" aria-haspopup="dialog" aria-label="%2$s" title="%3$s">%4$s</button>',
		esc_attr( wp_json_encode( coupon_qr_card_data( $coupon ) ) ),
		/* translators: %s: coupon code. */
		esc_attr( sprintf( __( 'Show the QR card for coupon %s', 'tutor-sso' ), $code ) ),
		esc_attr__( 'Show QR card', 'tutor-sso' ),
		coupon_qr_icon() // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
	);
}
add_action( 'manage_shop_coupon_posts_custom_column', __NAMESPACE__ . '\\coupon_qr_render_column', 10, 2 );

/**
 * A "QR card" box in the coupon edit screen's sidebar, with the same button as
 * the list.
 *
 * @return void
 */
function coupon_qr_add_meta_box() {
	add_meta_box(
		'tutor-sso-coupon-qr',
		__( 'QR card', 'tutor-sso' ),
		__NAMESPACE__ . '\\coupon_qr_render_meta_box',
		'shop_coupon',
		'side',
		'default'
	);
}
add_action( 'add_meta_boxes_shop_coupon', __NAMESPACE__ . '\\coupon_qr_add_meta_box' );

/**
 * Render the edit screen's QR box.
 *
 * The card is built from the saved coupon, so unsaved edits show after
 * "Update".
 *
 * @param \WP_Post $post Coupon post.
 * @return void
 */
function coupon_qr_render_meta_box( $post ) {
	$coupon = class_exists( 'WC_Coupon' ) ? new \WC_Coupon( (int) $post->ID ) : null;

	if ( ! $coupon || ! $coupon->get_id() || '' === $coupon->get_code() || 'auto-draft' === $post->post_status ) {
		echo '<p>' . esc_html__( 'Save the coupon to create its QR card.', 'tutor-sso' ) . '</p>';
		return;
	}

	printf(
		'<p><button type="button" class="button tutor-sso-coupon-qr-open tutor-sso-coupon-qr-open--box" data-coupon="%1$s" aria-haspopup="dialog">%2$s<span>%3$s</span></button></p><p class="description">%4$s</p>',
		esc_attr( wp_json_encode( coupon_qr_card_data( $coupon ) ) ),
		coupon_qr_icon(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
		esc_html__( 'Show QR card', 'tutor-sso' ),
		esc_html__( 'Uses the saved coupon. Update the coupon first to include unsaved changes.', 'tutor-sso' )
	);
}

/**
 * What the card shows for one coupon.
 *
 * @param \WC_Coupon $coupon Coupon.
 * @return array {code, discount, expires, url}
 */
function coupon_qr_card_data( $coupon ) {
	$expires = $coupon->get_date_expires();

	return array(
		'code'     => strtoupper( $coupon->get_code() ),
		'discount' => coupon_qr_discount_label( $coupon ),
		'expires'  => $expires ? $expires->date_i18n( 'Y-m-d' ) : '',
		'url'      => coupon_qr_url( $coupon ),
	);
}

/**
 * The discount line, in Arabic like the rest of the card: «خصم 20%» or
 * «خصم 50 ر.س».
 *
 * @param \WC_Coupon $coupon Coupon.
 * @return string Empty when the coupon has no amount.
 */
function coupon_qr_discount_label( $coupon ) {
	$amount = (float) $coupon->get_amount();

	if ( $amount <= 0 ) {
		return '';
	}

	$number = wc_format_decimal( $amount, wc_get_price_decimals(), true );

	// Percent types, including those added by subscription plugins
	// (e.g. recurring_percent), end in "percent".
	if ( false !== strpos( (string) $coupon->get_discount_type(), 'percent' ) ) {
		$value = $number . '%';
	} else {
		$symbol = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
		$value  = $number . ' ' . $symbol;
	}

	return 'خصم ' . $value;
}

/**
 * Where the QR goes.
 *
 * @param \WC_Coupon $coupon Coupon.
 * @return string URL.
 */
function coupon_qr_url( $coupon ) {
	$url = home_url( '/' );
	$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $coupon->get_product_ids() ) ) ) );

	if ( 1 === count( $ids ) ) {
		$page = coupon_qr_product_page_url( $ids[0] );

		if ( '' !== $page ) {
			$url = $page;
		}
	}

	/**
	 * Filter the URL a coupon card's QR opens.
	 *
	 * @param string     $url    URL.
	 * @param \WC_Coupon $coupon Coupon.
	 */
	return (string) apply_filters( 'tutor_sso_coupon_qr_url', $url, $coupon );
}

/**
 * The course or program page a product was synced from.
 *
 * @param int $product_id Product or variation id.
 * @return string Permalink, or '' when the product has no published page.
 */
function coupon_qr_product_page_url( $product_id ) {
	$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;

	if ( ! $product ) {
		return '';
	}

	if ( $product->is_type( 'variation' ) ) {
		$product_id = $product->get_parent_id();
	}

	foreach ( array( '_tutor_sso_course_post_id', '_tutor_sso_program_post_id' ) as $meta ) {
		$post_id = (int) get_post_meta( $product_id, $meta, true );

		if ( $post_id && 'publish' === get_post_status( $post_id ) ) {
			return (string) get_permalink( $post_id );
		}
	}

	return '';
}

/**
 * The card's fixed identity block: logo, slogan and contacts, as on the LMS
 * card.
 *
 * @return array
 */
function coupon_qr_identity() {
	$identity = array(
		'logo'     => coupon_qr_logo_url(),
		'siteName' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		'slogan'   => 'رواق .. المنصة العربية للتعليم المفتوح',
		'about'    => 'إحدى مبادرات جمعية أروقة المعرفة',
		'contacts' => array(
			array( 'icon' => 'web', 'text' => 'rwaq.org' ),
			array( 'icon' => 'x', 'text' => '@rwaq' ),
			array( 'icon' => 'facebook', 'text' => '@RwaqOrg' ),
			array( 'icon' => 'instagram', 'text' => '@rwaq_' ),
			array( 'icon' => 'youtube', 'text' => '@rwaqorg' ),
		),
	);

	/**
	 * Filter the coupon card's logo, slogan and contacts — for a site that is
	 * not Rwaq's own.
	 *
	 * @param array $identity {logo, siteName, slogan, about, contacts[{icon, text}]}.
	 *                        Icons: web, x, facebook, instagram, youtube.
	 */
	return apply_filters( 'tutor_sso_coupon_card_identity', $identity );
}

/**
 * The card's logo: the Site Icon (Settings → General), else the theme's
 * custom logo.
 *
 * Returned as a data: URI read on the server, so the browser never has to
 * fetch it. A fetch from the browser fails when the media library is served
 * from another domain (MediaCloud) without CORS, which left the card showing
 * the site name instead of the logo.
 *
 * @return string data: URI or URL, or '' to fall back to the site name.
 */
function coupon_qr_logo_url() {
	$url = (string) get_site_icon_url( 256 );

	if ( '' === $url ) {
		$logo_id = (int) get_theme_mod( 'custom_logo' );
		$src     = $logo_id ? wp_get_attachment_image_src( $logo_id, 'medium' ) : false;
		$url     = $src ? (string) $src[0] : '';
	}

	if ( '' === $url ) {
		return '';
	}

	$data = coupon_qr_image_data_uri( $url );

	// Inlining failed: the plain URL still works in the preview, and the
	// script falls back to the site name in a download if it cannot read it.
	return '' !== $data ? $data : $url;
}

/**
 * An image as a data: URI, read from the uploads folder when the file is
 * there, otherwise downloaded by the server. Cached for a day per URL.
 *
 * @param string $url Image URL.
 * @return string data: URI, or '' when it cannot be read.
 */
function coupon_qr_image_data_uri( $url ) {
	$key    = 'tutor_sso_cqr_logo_' . md5( $url );
	$cached = get_transient( $key );

	if ( is_string( $cached ) && '' !== $cached ) {
		return $cached;
	}

	$max   = 1024 * 1024; // 1 MB is far more than a logo needs.
	$bytes = '';

	// A file in this site's uploads folder.
	$uploads = wp_get_upload_dir();
	$path    = wp_parse_url( $url, PHP_URL_PATH );
	$base    = wp_parse_url( $uploads['baseurl'], PHP_URL_PATH );

	if ( $path && $base && 0 === strpos( $path, trailingslashit( $base ) ) ) {
		$file = $uploads['basedir'] . '/' . rawurldecode( substr( $path, strlen( trailingslashit( $base ) ) ) );

		if ( is_readable( $file ) && filesize( $file ) <= $max && false === strpos( $file, '..' ) ) {
			$bytes = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local upload.
		}
	}

	// Offloaded media: download it.
	if ( '' === $bytes ) {
		$response = wp_safe_remote_get( $url, array( 'timeout' => 5, 'limit_response_size' => $max ) );

		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$bytes = (string) wp_remote_retrieve_body( $response );
		}
	}

	if ( '' === $bytes ) {
		return '';
	}

	$type = wp_check_filetype( (string) $path );
	$mime = (string) $type['type'];

	if ( 0 !== strpos( $mime, 'image/' ) ) {
		return '';
	}

	$data = 'data:' . $mime . ';base64,' . base64_encode( $bytes ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- data: URI.
	set_transient( $key, $data, DAY_IN_SECONDS );

	return $data;
}

/**
 * A QR glyph for the row button.
 *
 * @return string SVG.
 */
function coupon_qr_icon() {
	return '<svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true" focusable="false"><path d="M3 3h8v8H3V3zm2 2v4h4V5H5zm8-2h8v8h-8V3zm2 2v4h4V5h-4zM3 13h8v8H3v-8zm2 2v4h4v-4H5zm8-2h2v2h-2v-2zm2 2h2v2h-2v-2zm2-2h2v2h-2v-2zm2 2h2v2h-2v-2zm-6 2h2v2h-2v-2zm2 2h2v2h-2v-2zm2-2h2v2h-2v-2zm2 2h2v2h-2v-2zM6 6h2v2H6V6zm10 0h2v2h-2V6zM6 16h2v2H6v-2z"/></svg>';
}

/**
 * Load the card's script and style on the coupon list and the coupon edit
 * screen only.
 *
 * @param string $hook Admin page hook.
 * @return void
 */
function coupon_qr_enqueue_assets( $hook ) {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( ! in_array( $hook, array( 'edit.php', 'post.php', 'post-new.php' ), true ) || ! $screen || 'shop_coupon' !== $screen->post_type ) {
		return;
	}

	wp_register_script( 'tutor-sso-qrcodegen', TUTOR_SSO_URL . 'assets/js/vendor/qrcodegen.js', array(), '1.8.0', true );
	wp_register_script( 'tutor-sso-html-to-image', TUTOR_SSO_URL . 'assets/js/vendor/html-to-image.js', array(), '1.11.11', true );

	wp_enqueue_style( COUPON_QR_HANDLE, TUTOR_SSO_URL . 'assets/css/coupon-qr.css', array(), TUTOR_SSO_VERSION );
	wp_enqueue_script(
		COUPON_QR_HANDLE,
		TUTOR_SSO_URL . 'assets/js/coupon-qr.js',
		array( 'tutor-sso-qrcodegen', 'tutor-sso-html-to-image' ),
		TUTOR_SSO_VERSION,
		true
	);

	// The bundled Cairo (Fontsource 5.2.6), Arabic and Latin subsets. The
	// script declares these itself, and embeds them in the PNG so the saved
	// card is not drawn in a fallback font.
	$ranges = array(
		'arabic' => 'U+0600-06FF,U+0750-077F,U+0870-088E,U+0890-0891,U+0897-08E1,U+08E3-08FF,U+200C-200E,U+2010-2011,U+204F,U+2E41,U+FB50-FDFF,U+FE70-FE74,U+FE76-FEFC',
		'latin'  => 'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD',
	);
	$fonts  = array();

	foreach ( $ranges as $subset => $range ) {
		foreach ( array( 400, 600, 700, 800 ) as $weight ) {
			$fonts[] = array(
				'weight' => $weight,
				'range'  => $range,
				'url'    => TUTOR_SSO_URL . 'assets/fonts/cairo/cairo-' . $subset . '-' . $weight . '-normal.woff2',
			);
		}
	}

	wp_localize_script(
		COUPON_QR_HANDLE,
		'tutorSsoCouponQr',
		array(
			'identity' => coupon_qr_identity(),
			'fonts'    => $fonts,
			// The card's styles, read again for the downloadable HTML file.
			'cssUrl'   => add_query_arg( 'ver', TUTOR_SSO_VERSION, TUTOR_SSO_URL . 'assets/css/coupon-qr.css' ),
			'i18n'     => array(
				'title'        => __( 'Coupon card', 'tutor-sso' ),
				'opens'        => __( 'The QR code opens:', 'tutor-sso' ),
				'downloadPng'  => __( 'Download Image', 'tutor-sso' ),
				'downloadHtml' => __( 'Download HTML', 'tutor-sso' ),
				'copy'         => __( 'Copy Code', 'tutor-sso' ),
				'copied'       => __( 'Copied', 'tutor-sso' ),
				'saving'       => __( 'Preparing…', 'tutor-sso' ),
				'close'        => __( 'Close', 'tutor-sso' ),
				'error'        => __( 'The file could not be created. Please try again.', 'tutor-sso' ),
				'copyError'    => __( 'The code could not be copied.', 'tutor-sso' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\coupon_qr_enqueue_assets' );
