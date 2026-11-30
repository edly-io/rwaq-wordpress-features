<?php
/**
 * Instructor detail: single-instructor template loader + detail render / shortcode.
 *
 * Figma "Instructor Profile" (experience.edly.io 5939:3658). The layout is
 * shared with the partner page — see includes/profile-layout.php.
 *
 * Companion to the blog and program patterns (see blog-detail.php /
 * program-single.php). 
 *
 * Only the region between the site header and footer is owned here — the theme
 * still supplies both.
 *
 * Two responsibilities live in this file:
 *
 *   1. A `single_template` filter that serves templates/single-instructor.php
 *      for single `instructor` posts, so the styled detail view is used by
 *      default with no page editing or theme work (a theme may still override
 *      with its own single-instructor.php).
 *   2. The [rwaq_instructor_detail] shortcode (used by that template) which
 *      renders the detail view for the current post.
 *
 * DATA SOURCE
 *
 * Everything on this page comes from the LMS public instructor API, fetched by
 * the numeric id in the post's `instructor_lms_id` custom field (ACF first, post
 * meta fallback) — the only field this page needs. See instructors-client.php
 * for the endpoint and the field-by-field mapping.
 *
 * instructor_detail_data() assembles the view model the renderers below consume:
 * Usage:
 *   [rwaq_instructor_detail]            render the current instructor in the loop
 *   [rwaq_instructor_detail id="123"]   render an explicit instructor by ID
 *
 * @package tutor-sso
 */

namespace TutorSSO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Custom field holding the instructor's numeric id on the LMS. Every value on
 * the page is fetched with it — see instructors-client.php.
 */
const INSTRUCTOR_LMS_ID_FIELD = 'instructor_lms_id';

/**
 * Post type whose single view uses the plugin's instructor template.
 *
 * @return string
 */
function instructor_single_post_type() {
	/**
	 * Filter the post type served by the plugin's single-instructor template.
	 *
	 * @param string $post_type Default 'instructor'.
	 */
	return (string) apply_filters( 'tutor_sso_instructor_post_type', 'instructor' );
}

/**
 * Use the plugin's single-instructor.php for single instructor posts.
 *
 * Runs on the `single_template` filter, which fires with the template the theme
 * hierarchy resolved. We only intervene for the instructor post type, and we
 * defer to a theme-provided single-instructor.php when one exists.
 *
 * @param string $template Path to the template the hierarchy resolved.
 * @return string
 */
function instructor_single_template( $template ) {
	if ( ! is_singular( instructor_single_post_type() ) ) {
		return $template;
	}

	// Respect a theme-provided single-instructor.php if one exists.
	$theme_template = locate_template( array( 'single-instructor.php' ) );
	if ( $theme_template ) {
		return $theme_template;
	}

	$plugin_template = TUTOR_SSO_PATH . 'templates/single-instructor.php';

	return file_exists( $plugin_template ) ? $plugin_template : $template;
}
add_filter( 'single_template', __NAMESPACE__ . '\\instructor_single_template' );

/**
 * Read a custom field: ACF's get_field() first (so return-format handling and
 * field aliases work), then a raw post meta fallback.
 *
 * Mirrors ambassadors_field() — kept local so the two modules stay independent.
 *
 * @param int    $post_id Post ID.
 * @param string $field   Field name.
 * @return mixed Field value (string, array or attachment ID), or ''.
 */
function instructor_field( $post_id, $field ) {
	if ( function_exists( 'get_field' ) ) {
		$value = get_field( $field, $post_id );
		if ( ! empty( $value ) ) {
			return $value;
		}
	}

	return get_post_meta( $post_id, $field, true );
}

/**
 * Build the view model for one instructor.
 *
 * Everything comes from the LMS instructor API, keyed by the post's
 * `instructor_lms_id` custom field — see instructors-client.php for the endpoint
 * and the field-by-field mapping. Nothing on this page is static content.
 *
 * Two things are still sourced locally, both deliberately:
 *
 *   - The name and portrait fall back to the WordPress post's own title and
 *     featured image when the API cannot be reached, so a failed request still
 *     renders a recognisable page instead of an empty hero.
 *   - `error` carries a human-readable message when the fetch failed; the tab
 *     panels show it in place of the card grids.
 *
 * @param int $post_id Instructor post ID.
 * @return array View model.
 */
function instructor_detail_data( $post_id ) {
	$lms_id = (int) instructor_field( $post_id, INSTRUCTOR_LMS_ID_FIELD );

	$remote = instructors_fetch( $lms_id );

	// Fall back to the WordPress post for the two fields it can supply itself,
	// so an API failure still shows who the page is about.
	$name = isset( $remote['name'] ) ? trim( (string) $remote['name'] ) : '';
	if ( '' === $name ) {
		$name = (string) get_the_title( $post_id );
	}

	$avatar = isset( $remote['avatar'] ) ? trim( (string) $remote['avatar'] ) : '';
	if ( '' === $avatar ) {
		$avatar = (string) get_the_post_thumbnail_url( $post_id, 'medium_large' );
	}

	$data = array(
		'name'     => $name,
		'avatar'   => $avatar,
		'bio'      => isset( $remote['bio'] ) ? (string) $remote['bio'] : '',
		'bio_html' => isset( $remote['bio_html'] ) ? (string) $remote['bio_html'] : '',
		'partners' => isset( $remote['partners'] ) ? (array) $remote['partners'] : array(),
		'stats'    => isset( $remote['stats'] ) ? (array) $remote['stats'] : array(),
		'courses'  => isset( $remote['courses'] ) ? (array) $remote['courses'] : array(),
		'programs' => isset( $remote['programs'] ) ? (array) $remote['programs'] : array(),
		'error'    => isset( $remote['error'] ) ? (string) $remote['error'] : '',
	);

	/**
	 * Filter the instructor detail view model, after the API response has been
	 * mapped and the WordPress fallbacks applied.
	 *
	 * @param array $data    View model.
	 * @param int   $post_id Instructor post ID.
	 * @param int   $lms_id  Instructor id on the LMS.
	 */
	return (array) apply_filters( 'tutor_sso_instructor_detail_data', $data, $post_id, $lms_id );
}

/**
 * Render the profile card's top half: name, affiliated partner logos and the
 * biography beside the ringed photo, then the stats row.
 *
 * @param array $data View model (see instructor_detail_data()).
 * @return string HTML.
 */
function instructor_render_profile( $data ) {
	$name     = isset( $data['name'] ) ? (string) $data['name'] : '';
	$avatar   = isset( $data['avatar'] ) ? (string) $data['avatar'] : '';
	$partners = isset( $data['partners'] ) ? (array) $data['partners'] : array();
	$bio      = isset( $data['bio_html'] ) ? (string) $data['bio_html'] : '';

	// Only partners with a logo are shown — the row is a row of logos.
	$logos = array_values(
		array_filter(
			$partners,
			function ( $partner ) {
				return is_array( $partner ) && ! empty( $partner['logo'] );
			}
		)
	);

	$fallback = TUTOR_SSO_URL . 'assets/images/avatar-fallback-author.svg';
	$src      = '' !== $avatar ? $avatar : $fallback;

	ob_start();
	?>
	<div class="rwaq-profile__info">
		<div class="rwaq-profile__top">
			<div class="rwaq-profile__text">
				<?php if ( '' !== $name ) : ?>
					<h1 class="rwaq-profile__name"><?php echo esc_html( $name ); ?></h1>
				<?php endif; ?>

				<?php if ( ! empty( $logos ) ) : ?>
					<div class="rwaq-profile__partners">
						<span class="rwaq-profile__partners-label"><?php echo esc_html__( 'مرتبط بـ:', 'tutor-sso' ); ?></span>
						<?php foreach ( $logos as $index => $partner ) : ?>
							<?php if ( $index > 0 ) : ?>
								<img class="rwaq-profile__partners-dot" src="<?php echo esc_url( profile_asset( 'dot.svg' ) ); ?>" width="6" height="6" alt="" aria-hidden="true" />
							<?php endif; ?>
							<img class="rwaq-profile__partner-logo" src="<?php echo esc_url( (string) $partner['logo'] ); ?>" alt="<?php echo esc_attr( isset( $partner['name'] ) ? (string) $partner['name'] : '' ); ?>" loading="lazy" decoding="async" />
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<?php if ( '' !== trim( wp_strip_all_tags( $bio ) ) ) : ?>
					<div class="rwaq-profile__bio rwaq-profile__bio--clamp" id="rwaq-ins-bio" data-profile-clamp>
						<?php
						// Sanitised in instructors_fetch() via wp_kses_post().
						echo $bio; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						?>
					</div>
					<?php // Shown by profile.js only when the biography is actually cut off. ?>
					<button type="button" class="rwaq-profile__read-more" aria-controls="rwaq-ins-bio" aria-expanded="false" data-profile-read-more data-less="<?php echo esc_attr__( 'عرض أقل', 'tutor-sso' ); ?>" hidden><?php echo esc_html__( 'اقرأ المزيد', 'tutor-sso' ); ?></button>
				<?php endif; ?>
			</div>

			<div class="rwaq-profile__ring">
				<span class="rwaq-profile__disc">
					<img
						class="rwaq-profile__photo<?php echo '' !== $avatar ? '' : ' rwaq-profile__photo--fallback'; ?>"
						src="<?php echo esc_url( $src ); ?>"
						width="197"
						height="197"
						alt="<?php echo esc_attr( $name ); ?>"
						onerror="this.onerror=null;this.src='<?php echo esc_url( $fallback ); ?>';this.classList.add('rwaq-profile__photo--fallback');"
					/>
				</span>
			</div>
		</div>

		<?php echo profile_render_stats( isset( $data['stats'] ) ? $data['stats'] : array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Render the whole instructor detail view for a post.
 *
 * @param int $post_id Instructor post ID.
 * @return string HTML.
 */
function instructor_render_detail( $post_id ) {
	$post_id = (int) $post_id;

	if ( $post_id <= 0 ) {
		return '';
	}

	profile_enqueue_assets();

	$data  = instructor_detail_data( $post_id );
	$name  = isset( $data['name'] ) ? (string) $data['name'] : '';
	$error = isset( $data['error'] ) ? (string) $data['error'] : '';

	if ( '' !== $error ) {
		$panel = '<p class="rwaq-profile__empty rwaq-profile__empty--error">' . esc_html( $error ) . '</p>';
	} else {
		// Every row is shown, as on the design: an instructor's list is short.
		// The section pill counts the rows, so it always agrees with the grid.
		$panel  = profile_render_section( __( 'دورات', 'tutor-sso' ), isset( $data['courses'] ) ? $data['courses'] : array(), 'courses' );
		$panel .= profile_render_section( __( 'البرامج', 'tutor-sso' ), isset( $data['programs'] ) ? $data['programs'] : array(), 'programs' );

		if ( '' === $panel ) {
			$panel = profile_render_empty();
		}
	}

	$archive = get_post_type_archive_link( instructor_single_post_type() );

	ob_start();
	?>
	<div class="rwaq-profile rwaq-ins" dir="rtl">
		<div class="rwaq-profile__band" aria-hidden="true"></div>
		<div class="rwaq-profile__inner">
			<?php echo profile_render_breadcrumb( $archive ? (string) $archive : '', __( 'مدرّب', 'tutor-sso' ), $name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

			<div class="rwaq-profile__card">
				<?php echo instructor_render_profile( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<div class="rwaq-profile__panel">
					<?php echo $panel; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</div>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Shortcode: [rwaq_instructor_detail id="123"].
 *
 * With no id, renders the current post — which is how
 * templates/single-instructor.php uses it.
 *
 * @param array $atts Shortcode attributes.
 * @return string HTML.
 */
function instructor_detail_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'id' => 0,
		),
		$atts,
		'rwaq_instructor_detail'
	);

	$post_id = (int) $atts['id'];

	if ( $post_id <= 0 ) {
		$post_id = get_the_ID();
	}

	return instructor_render_detail( $post_id );
}
add_shortcode( 'rwaq_instructor_detail', __NAMESPACE__ . '\\instructor_detail_shortcode' );
