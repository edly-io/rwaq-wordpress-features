<?php
/**
 * Partner detail: single-partner template loader + detail render / shortcode.
 *
 * Figma "Partner Profile" (experience.edly.io 5939:3242). The layout is shared
 * with the instructor page — see includes/profile-layout.php.
 * Usage:
 *   [rwaq_partner_detail]            render the current partner in the loop
 *   [rwaq_partner_detail id="123"]   render an explicit partner post by ID
 *
 * @package tutor-sso
 */

namespace TutorSSO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Custom field holding the partner's numeric id on the LMS. Every value on the
 * page is fetched with it.
 */
const PARTNER_LMS_ID_FIELD = 'partner_id';

/**
 * How many cards each section shows before its "show all" button.
 *
 * @return int
 */
function partner_section_step() {
	$step = (int) apply_filters( 'tutor_sso_partner_section_step', 4 );

	return max( 1, $step );
}

/**
 * Use the plugin's single-partner.php for single partner posts.
 *
 * Runs on the `single_template` filter, which fires with the template the theme
 * hierarchy resolved. We only intervene for the partner post type, and we defer
 * to a theme-provided single-partner.php when one exists.
 *
 * @param string $template Path to the template the hierarchy resolved.
 * @return string
 */
function partner_single_template( $template ) {
	if ( ! is_singular( partners_archive_post_type() ) ) {
		return $template;
	}

	$theme_template = locate_template( array( 'single-partner.php' ) );
	if ( $theme_template ) {
		return $theme_template;
	}

	$plugin_template = TUTOR_SSO_PATH . 'templates/single-partner.php';

	return file_exists( $plugin_template ) ? $plugin_template : $template;
}
add_filter( 'single_template', __NAMESPACE__ . '\\partner_single_template' );

/**
 * Read a custom field: ACF's get_field() first, then a raw post meta fallback.
 *
 * @param int    $post_id Post ID.
 * @param string $field   Field name.
 * @return mixed
 */
function partner_field( $post_id, $field ) {
	if ( function_exists( 'get_field' ) ) {
		$value = get_field( $field, $post_id );
		if ( ! empty( $value ) ) {
			return $value;
		}
	}

	return get_post_meta( $post_id, $field, true );
}

/**
 * Build the view model for one partner post.
 *
 * @param int $post_id Partner post ID.
 * @return array View model.
 */
function partner_detail_data( $post_id ) {
	$lms_id = (int) partner_field( $post_id, PARTNER_LMS_ID_FIELD );

	// The enrollment-code QR link (?type=enrollment_code): the API then lists
	// only the organization's enrollment-code programs and courses (hidden ones
	// included), shown in the usual sections.
	$remote = partner_fetch( $lms_id, partner_request_type() );

	// Fall back to the WordPress post for the two fields it can supply itself, so
	// a failed request still renders a recognisable page.
	$name = isset( $remote['name'] ) ? trim( (string) $remote['name'] ) : '';
	if ( '' === $name ) {
		$name = (string) get_the_title( $post_id );
	}

	$logo = isset( $remote['logo'] ) ? trim( (string) $remote['logo'] ) : '';
	if ( '' === $logo ) {
		$logo = (string) get_the_post_thumbnail_url( $post_id, 'medium' );
	}

	$data = array(
		'name'        => $name,
		'logo'        => $logo,
		'bio'         => isset( $remote['bio'] ) ? (string) $remote['bio'] : '',
		'bio_html'    => isset( $remote['bio_html'] ) ? (string) $remote['bio_html'] : '',
		'stats'       => isset( $remote['stats'] ) ? (array) $remote['stats'] : array(),
		'totals'      => isset( $remote['totals'] ) ? (array) $remote['totals'] : array(),
		'programs'    => isset( $remote['programs'] ) ? (array) $remote['programs'] : array(),
		'courses'     => isset( $remote['courses'] ) ? (array) $remote['courses'] : array(),
		'instructors' => isset( $remote['instructors'] ) ? (array) $remote['instructors'] : array(),
		'error'       => isset( $remote['error'] ) ? (string) $remote['error'] : '',
	);

	/**
	 * Filter the partner detail view model, after the API response has been
	 * mapped and the WordPress fallbacks applied.
	 *
	 * @param array $data    View model.
	 * @param int   $post_id Partner post ID.
	 * @param int   $lms_id  Organization id on the LMS.
	 */
	return (array) apply_filters( 'tutor_sso_partner_view_model', $data, $post_id, $lms_id );
}

/**
 * Render the profile card's top half: name and description beside the ringed
 * logo, then the stats row.
 *
 * @param array $data View model.
 * @return string HTML.
 */
function partner_render_profile( $data ) {
	$name = isset( $data['name'] ) ? (string) $data['name'] : '';
	$logo = isset( $data['logo'] ) ? (string) $data['logo'] : '';
	$bio  = isset( $data['bio_html'] ) ? (string) $data['bio_html'] : '';

	ob_start();
	?>
	<div class="rwaq-profile__info">
		<div class="rwaq-profile__top">
			<div class="rwaq-profile__text">
				<?php if ( '' !== $name ) : ?>
					<h1 class="rwaq-profile__name"><?php echo esc_html( $name ); ?></h1>
				<?php endif; ?>

				<?php if ( '' !== trim( wp_strip_all_tags( $bio ) ) ) : ?>
					<div class="rwaq-profile__bio">
						<?php
						// Sanitised in partner_fetch() via wp_kses_post().
						echo $bio; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						?>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( '' !== $logo ) : ?>
				<div class="rwaq-profile__ring">
					<span class="rwaq-profile__disc rwaq-profile__disc--logo">
						<img class="rwaq-profile__logo" src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( $name ); ?>" />
					</span>
				</div>
			<?php endif; ?>
		</div>

		<?php echo profile_render_stats( isset( $data['stats'] ) ? $data['stats'] : array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Render the whole partner detail view for a post.
 *
 * @param int $post_id Partner post ID.
 * @return string HTML.
 */
function partner_render_detail( $post_id ) {
	$post_id = (int) $post_id;

	if ( $post_id <= 0 ) {
		return '';
	}

	profile_enqueue_assets();

	$data   = partner_detail_data( $post_id );
	$name   = isset( $data['name'] ) ? (string) $data['name'] : '';
	$error  = isset( $data['error'] ) ? (string) $data['error'] : '';
	$totals = isset( $data['totals'] ) ? (array) $data['totals'] : array();
	$step   = partner_section_step();

	if ( '' !== $error ) {
		$panel = '<p class="rwaq-profile__empty rwaq-profile__empty--error">' . esc_html( $error ) . '</p>';
	} else {
		$panel = profile_render_section(
			__( 'البرامج', 'tutor-sso' ),
			$data['programs'],
			'programs',
			isset( $totals['programs'] ) ? (int) $totals['programs'] : 0,
			$step,
			__( 'عرض جميع البرامج', 'tutor-sso' )
		);

		$panel .= profile_render_section(
			__( 'دورات', 'tutor-sso' ),
			$data['courses'],
			'courses',
			isset( $totals['courses'] ) ? (int) $totals['courses'] : 0,
			$step,
			__( 'عرض جميع الدورات', 'tutor-sso' )
		);

		$panel .= profile_render_section(
			__( 'المدرّبون', 'tutor-sso' ),
			$data['instructors'],
			'instructors',
			isset( $totals['instructors'] ) ? (int) $totals['instructors'] : 0,
			$step,
			__( 'عرض جميع المدرّبين', 'tutor-sso' )
		);

		// Every section empty: one "coming soon" card stands in for all three.
		if ( '' === $panel ) {
			$panel = profile_render_empty();
		}
	}

	$archive = get_post_type_archive_link( partners_archive_post_type() );

	ob_start();
	?>
	<div class="rwaq-profile rwaq-pt" dir="rtl">
		<div class="rwaq-profile__band" aria-hidden="true"></div>
		<div class="rwaq-profile__inner">
			<?php echo profile_render_breadcrumb( $archive ? (string) $archive : '', __( 'الشركاء', 'tutor-sso' ), $name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

			<div class="rwaq-profile__card">
				<?php echo partner_render_profile( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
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
 * Shortcode: [rwaq_partner_detail id="123"].
 *
 * With no id, renders the current post — which is how
 * templates/single-partner.php uses it.
 *
 * @param array $atts Shortcode attributes.
 * @return string HTML.
 */
function partner_detail_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'rwaq_partner_detail' );

	$post_id = (int) $atts['id'];

	if ( $post_id <= 0 ) {
		$post_id = get_the_ID();
	}

	return partner_render_detail( $post_id );
}
add_shortcode( 'rwaq_partner_detail', __NAMESPACE__ . '\\partner_detail_shortcode' );
