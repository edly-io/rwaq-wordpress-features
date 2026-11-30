<?php
/**
 * Homepage template ("Rwaq Home"), Figma "Edly Landing Page"
 * (experience.edly.io 5939:740), header and footer excluded.
 *
 * Sections, top to bottom:
 *   - hero: heading, text, two buttons, check list, learner count, and the
 *     photo with its floating certificate and progress cards;
 *   - skills: heading, text and button beside a slider of image cards;
 *   - trending courses: course posts in the trending course category;
 *   - partner logos;
 *   - featured instructors: instructor posts in the featured instructor type;
 *   - testimonials.
 *
 * Everything is read from WordPress — the course and instructor posts, and the
 * homepage settings (includes/home/home-settings.php) for every text, link and
 * image. Nothing calls the LMS API.
 *
 * Pick the template on a page (Page Attributes → Template → "Rwaq Home"), or
 * drop [rwaq_home] into any page.
 *
 * @package tutor-sso
 */

namespace TutorSSO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Page-template slug stored in the `_wp_page_template` post meta.
 */
const HOME_TEMPLATE = 'tutor-sso-rwaq-home';

/**
 * Asset handle (style and script).
 */
const HOME_ASSET = 'tutor-sso-home';

/**
 * Course category taxonomy (see Courses_REST_Controller::TAX_CATEGORY).
 */
const HOME_COURSE_CATEGORY_TAX = 'course-category';

/**
 * Course partner taxonomy (see Courses_REST_Controller::TAX_PARTNER).
 */
const HOME_COURSE_PARTNER_TAX = 'course-partner';

/**
 * Instructor type taxonomy.
 */
const HOME_INSTRUCTOR_TYPE_TAX = 'instructor-type';

/**
 * Add "Rwaq Home" to the page template list.
 *
 * @param array $templates Existing page templates (slug => label).
 * @return array
 */
function home_register_template( $templates ) {
	$templates[ HOME_TEMPLATE ] = __( 'Rwaq Home', 'tutor-sso' );

	return $templates;
}
add_filter( 'theme_page_templates', __NAMESPACE__ . '\\home_register_template' );

/**
 * Whether the current request is a page on the homepage template.
 *
 * @return bool
 */
function home_is_template_page() {
	return is_singular( 'page' ) && HOME_TEMPLATE === get_page_template_slug( get_queried_object_id() );
}

/**
 * Load the plugin's template file for a page on the homepage template.
 *
 * @param string $template Template path resolved by the theme hierarchy.
 * @return string
 */
function home_load_template( $template ) {
	if ( home_is_template_page() ) {
		$file = TUTOR_SSO_PATH . 'templates/page-rwaq-home.php';

		if ( file_exists( $file ) ) {
			return $file;
		}
	}

	return $template;
}
add_filter( 'template_include', __NAMESPACE__ . '\\home_load_template' );

/**
 * Register the homepage stylesheet and script. On the template page they are
 * enqueued here, so the stylesheet lands in the head.
 */
function home_register_assets() {
	wp_register_style(
		HOME_ASSET,
		TUTOR_SSO_URL . 'assets/css/home.css',
		// The trending section prints the catalog's own course cards.
		array( 'tutor-sso-programs-font', 'tutor-sso-courses' ),
		TUTOR_SSO_VERSION
	);

	// The two sliders' arrows. Vanilla JS.
	wp_register_script(
		HOME_ASSET,
		TUTOR_SSO_URL . 'assets/js/home.js',
		array(),
		TUTOR_SSO_VERSION,
		true
	);

	if ( home_is_template_page() ) {
		home_enqueue_assets();
	}
}
// After the courses catalog registers 'tutor-sso-courses' (default priority).
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\home_register_assets', 20 );

/**
 * Enqueue the homepage assets.
 */
function home_enqueue_assets() {
	wp_enqueue_style( HOME_ASSET );
	wp_enqueue_script( HOME_ASSET );
}

// ── Links ─────────────────────────────────────────────────────────────────────

/**
 * A post type's archive URL, or a fallback path under the site.
 *
 * @param string $post_type Post type.
 * @param string $fallback  Path used when the type has no archive.
 * @return string
 */
function home_archive_url( $post_type, $fallback ) {
	$url = post_type_exists( $post_type ) ? get_post_type_archive_link( $post_type ) : false;

	return $url ? (string) $url : home_url( $fallback );
}

/**
 * A button's link: the saved URL, or its default.
 *
 * @param string $key     Setting key holding the URL.
 * @param string $default Default URL.
 * @return string
 */
function home_link( $key, $default ) {
	$url = home_setting( $key );

	return '' !== $url ? $url : $default;
}

// ── Lookups ───────────────────────────────────────────────────────────────────

/**
 * Resolve a term from a setting that may hold its slug or its name.
 *
 * @param string $value    Slug or name.
 * @param string $taxonomy Taxonomy.
 * @return \WP_Term|null
 */
function home_resolve_term( $value, $taxonomy ) {
	$value = trim( (string) $value );

	if ( '' === $value || ! taxonomy_exists( $taxonomy ) ) {
		return null;
	}

	foreach ( array( 'slug', 'name' ) as $field ) {
		$term = get_term_by( $field, 'slug' === $field ? sanitize_title( $value ) : $value, $taxonomy );

		if ( $term instanceof \WP_Term ) {
			return $term;
		}
	}

	return null;
}

/**
 * URL of an image field, whatever the field returns: an attachment ID, an ACF
 * image array, or a URL.
 *
 * @param mixed  $value Field value.
 * @param string $size  Attachment size.
 * @return string
 */
function home_image_url( $value, $size = 'thumbnail' ) {
	if ( is_array( $value ) ) {
		if ( ! empty( $value['ID'] ) ) {
			$value = (int) $value['ID'];
		} elseif ( ! empty( $value['url'] ) ) {
			return (string) $value['url'];
		} else {
			return '';
		}
	}

	if ( is_numeric( $value ) && (int) $value > 0 ) {
		$url = wp_get_attachment_image_url( (int) $value, $size );
		return $url ? (string) $url : '';
	}

	return is_string( $value ) && '' !== trim( $value ) ? trim( $value ) : '';
}

/**
 * A course's start date as a timestamp. ACF date fields may hand back "Ymd",
 * "d/m/Y" or an ISO date depending on their return format.
 *
 * @param mixed $value Field value.
 * @return string ISO-8601 date, or '' when unparsable.
 */
function home_course_start( $value ) {
	$value = trim( (string) $value );

	if ( '' === $value ) {
		return '';
	}

	foreach ( array( 'd/m/Y', 'Ymd', 'Y-m-d', 'Y-m-d H:i:s' ) as $format ) {
		$date = \DateTime::createFromFormat( '!' . $format, $value );

		if ( $date && $date->format( $format ) === $value ) {
			return $date->format( 'Y-m-d' );
		}
	}

	$timestamp = strtotime( $value );

	return $timestamp ? gmdate( 'Y-m-d', $timestamp ) : '';
}

/**
 * Discount percentage from a regular and a sale price.
 *
 * @param mixed $regular Regular price.
 * @param mixed $sale    Sale price.
 * @return int 0 when there is no discount.
 */
function home_course_discount( $regular, $sale ) {
	$regular = (float) preg_replace( '/[^0-9.]/', '', str_replace( ',', '.', (string) $regular ) );
	$sale    = (float) preg_replace( '/[^0-9.]/', '', str_replace( ',', '.', (string) $sale ) );

	if ( $regular <= 0 || $sale <= 0 || $sale >= $regular ) {
		return 0;
	}

	return (int) round( ( 1 - $sale / $regular ) * 100 );
}

// ── Data ──────────────────────────────────────────────────────────────────────

/**
 * Map a course post onto the card shape courses_render_card() renders.
 *
 * @param int $post_id Course post ID.
 * @return array
 */
function home_course_card_data( $post_id ) {
	$post_id = (int) $post_id;

	$org     = '';
	$partners = get_the_terms( $post_id, HOME_COURSE_PARTNER_TAX );
	if ( is_array( $partners ) && ! empty( $partners ) ) {
		$org = $partners[0]->name;
	}

	// Same readers and rules as [rwaq_price] and the WooCommerce sync.
	$price = price_shortcode_values( $post_id );
	$price = is_array( $price ) ? $price : array(
		'subscription' => false,
		'program_only' => false,
		'paid'         => false,
		'regular'      => '',
		'sale'         => '',
	);

	$image = get_the_post_thumbnail_url( $post_id, 'medium_large' );

	$course = array(
		'id'               => $post_id,
		'title'            => get_the_title( $post_id ),
		'image'            => $image ? (string) $image : '',
		'url'              => (string) get_permalink( $post_id ),
		'org_name'         => $org,
		'instructor'       => trim( (string) course_product_field( 'instructor', $post_id ) ),
		'instructor_image' => home_image_url( course_product_field( 'instructor_image', $post_id ) ),
		'paid'             => $price['paid'],
		'subscription'     => $price['subscription'],
		'program_only'     => $price['program_only'],
		'enrollment_code'  => (bool) filter_var( course_product_field( 'is_enrollment_code', $post_id ), FILTER_VALIDATE_BOOLEAN ),
		'regular'          => is_scalar( $price['regular'] ) ? trim( (string) $price['regular'] ) : '',
		'sale'             => is_scalar( $price['sale'] ) ? trim( (string) $price['sale'] ) : '',
		'discount'         => $price['paid'] ? home_course_discount( $price['regular'], $price['sale'] ) : 0,
		// The homepage card carries no category chip.
		'category'         => '',
		'start'            => home_course_start( course_product_field( 'course_start_date', $post_id ) ),
	);

	/**
	 * Filter a trending course card's data.
	 *
	 * @param array $course  Card data.
	 * @param int   $post_id Course post ID.
	 */
	return (array) apply_filters( 'tutor_sso_home_course_card', $course, $post_id );
}

/**
 * The trending courses: published course posts in the configured category,
 * newest first.
 *
 * @return array[] Card rows.
 */
function home_trending_courses() {
	$term = home_resolve_term( home_setting( 'trending_term' ), HOME_COURSE_CATEGORY_TAX );

	if ( ! $term ) {
		return array();
	}

	$ids = get_posts(
		array(
			'post_type'      => Courses\Courses_REST_Controller::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => max( 1, (int) home_setting( 'trending_count' ) ),
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => HOME_COURSE_CATEGORY_TAX,
					'field'    => 'term_id',
					'terms'    => (int) $term->term_id,
				),
			),
		)
	);

	$courses = array();

	foreach ( $ids as $id ) {
		$courses[] = home_course_card_data( $id );
	}

	return $courses;
}

/**
 * The featured instructors: published instructor posts in the configured
 * instructor type, newest first.
 *
 * @return array[] Rows of name, url, image, courses (int|null).
 */
function home_featured_instructors() {
	$term = home_resolve_term( home_setting( 'instructors_term' ), HOME_INSTRUCTOR_TYPE_TAX );

	if ( ! $term ) {
		return array();
	}

	$ids = get_posts(
		array(
			'post_type'      => instructor_single_post_type(),
			'post_status'    => 'publish',
			'posts_per_page' => max( 1, (int) home_setting( 'instructors_count' ) ),
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => HOME_INSTRUCTOR_TYPE_TAX,
					'field'    => 'term_id',
					'terms'    => (int) $term->term_id,
				),
			),
		)
	);

	$people = array();

	foreach ( $ids as $id ) {
		$count = instructor_field( $id, 'course_count' );
		$image = get_the_post_thumbnail_url( $id, 'medium_large' );

		$people[] = array(
			'name'    => get_the_title( $id ),
			'url'     => (string) get_permalink( $id ),
			'image'   => $image ? (string) $image : '',
			'courses' => is_numeric( $count ) ? (int) $count : null,
		);
	}

	return $people;
}

// ── Rendering ─────────────────────────────────────────────────────────────────

/**
 * A red pill button.
 *
 * @param string $label Label; '' renders nothing.
 * @param string $url   Link.
 * @param string $extra Extra class.
 * @return string HTML.
 */
function home_render_button( $label, $url, $extra = '' ) {
	if ( '' === $label ) {
		return '';
	}

	return '<a class="rwaq-home__btn' . ( '' !== $extra ? ' ' . esc_attr( $extra ) : '' ) . '" href="' . esc_url( $url ) . '">'
		. esc_html( $label ) . '</a>';
}

/**
 * The slider's previous / next arrows. Previous points right, next points left
 * (reading right to left), and both start hidden until home.js finds there is
 * something to scroll.
 *
 * @return string HTML.
 */
function home_render_arrows() {
	$icon = '<img src="' . esc_url( home_asset( 'arrow.svg' ) ) . '" width="22" height="22" alt="" />';

	return '<div class="rwaq-home__arrows" data-home-arrows hidden>'
		. '<button type="button" class="rwaq-home__arrow rwaq-home__arrow--prev" data-home-prev aria-label="' . esc_attr__( 'السابق', 'tutor-sso' ) . '">' . $icon . '</button>'
		. '<button type="button" class="rwaq-home__arrow rwaq-home__arrow--next" data-home-next aria-label="' . esc_attr__( 'التالي', 'tutor-sso' ) . '">' . $icon . '</button>'
		. '</div>';
}

/**
 * Hero section.
 *
 * @return string HTML.
 */
function home_render_hero() {
	$checks = array_filter(
		array(
			home_setting( 'hero_check_1' ),
			home_setting( 'hero_check_2' ),
			home_setting( 'hero_check_3' ),
		),
		'strlen'
	);

	$avatars = array_filter(
		array(
			home_setting( 'hero_proof_avatar_1' ),
			home_setting( 'hero_proof_avatar_2' ),
			home_setting( 'hero_proof_avatar_3' ),
		),
		'strlen'
	);

	$primary_label   = home_setting( 'hero_primary_label' );
	$primary_url     = home_link( 'hero_primary_url', home_archive_url( Courses\Courses_REST_Controller::POST_TYPE, '/courses/' ) );
	$secondary_label = is_user_logged_in() ? '' : home_setting( 'hero_secondary_label' );
	$secondary_url   = home_link( 'hero_secondary_url', get_lms_login_url() );

	$image    = home_setting( 'hero_image' );
	$proof    = home_setting( 'hero_proof_text' );
	$percent  = min( 100, max( 0, (int) home_setting( 'hero_progress_percent' ) ) );
	$cert     = array( home_setting( 'hero_cert_title' ), home_setting( 'hero_cert_text' ) );
	$progress = array( home_setting( 'hero_progress_label' ), home_setting( 'hero_progress_course' ), home_setting( 'hero_progress_done' ) );

	ob_start();
	?>
	<section class="rwaq-home__hero">
		<span class="rwaq-home__hero-art rwaq-home__hero-art--arc" aria-hidden="true"></span>
		<span class="rwaq-home__hero-art rwaq-home__hero-art--arc2" aria-hidden="true"></span>
		<span class="rwaq-home__hero-art rwaq-home__hero-art--glow" aria-hidden="true"></span>

		<div class="rwaq-home__inner rwaq-home__hero-inner">
			<div class="rwaq-home__hero-copy">
				<?php if ( '' !== home_setting( 'hero_title' ) ) : ?>
					<h1 class="rwaq-home__hero-title"><?php echo esc_html( home_setting( 'hero_title' ) ); ?></h1>
				<?php endif; ?>

				<?php if ( '' !== home_setting( 'hero_text' ) ) : ?>
					<p class="rwaq-home__hero-text"><?php echo nl2br( esc_html( home_setting( 'hero_text' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
				<?php endif; ?>

				<?php if ( '' !== $primary_label || '' !== $secondary_label ) : ?>
					<div class="rwaq-home__hero-buttons">
						<?php echo home_render_button( $primary_label, $primary_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php echo home_render_button( $secondary_label, $secondary_url, 'rwaq-home__btn--outline' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $checks ) ) : ?>
					<ul class="rwaq-home__checks">
						<?php foreach ( $checks as $check ) : ?>
							<li>
								<img src="<?php echo esc_url( home_asset( 'check.svg' ) ); ?>" width="20" height="20" alt="" />
								<span><?php echo esc_html( $check ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<?php if ( '' !== $proof ) : ?>
					<p class="rwaq-home__proof">
						<?php if ( ! empty( $avatars ) ) : ?>
							<span class="rwaq-home__proof-avatars" aria-hidden="true">
								<?php foreach ( $avatars as $avatar ) : ?>
									<img src="<?php echo esc_url( $avatar ); ?>" width="29" height="29" alt="" />
								<?php endforeach; ?>
							</span>
						<?php endif; ?>
						<span><?php echo esc_html( $proof ); ?></span>
					</p>
				<?php endif; ?>
			</div>

			<div class="rwaq-home__hero-media" aria-hidden="true">
				<span class="rwaq-home__hero-blob"></span>
				<img class="rwaq-home__hero-quarter" src="<?php echo esc_url( home_asset( 'accent-quarter.svg' ) ); ?>" width="44" height="44" alt="" />
				<?php if ( '' !== $image ) : ?>
					<span class="rwaq-home__hero-photo">
						<img src="<?php echo esc_url( $image ); ?>" alt="" />
					</span>
				<?php endif; ?>
				<img class="rwaq-home__hero-sparkle" src="<?php echo esc_url( home_asset( 'accent-sparkle.svg' ) ); ?>" width="48" height="48" alt="" />

				<?php if ( '' !== $cert[0] || '' !== $cert[1] ) : ?>
					<span class="rwaq-home__float rwaq-home__float--cert">
						<span class="rwaq-home__float-icon">
							<img src="<?php echo esc_url( home_asset( 'certificate.svg' ) ); ?>" width="20" height="20" alt="" />
						</span>
						<span class="rwaq-home__float-text">
							<strong><?php echo esc_html( $cert[0] ); ?></strong>
							<small><?php echo esc_html( $cert[1] ); ?></small>
						</span>
					</span>
				<?php endif; ?>

				<?php if ( '' !== $progress[1] ) : ?>
					<span class="rwaq-home__float rwaq-home__float--progress">
						<small><?php echo esc_html( $progress[0] ); ?></small>
						<strong><?php echo esc_html( $progress[1] ); ?></strong>
						<span class="rwaq-home__progress-row">
							<small><?php echo esc_html( $progress[2] ); ?></small>
							<b><?php echo esc_html( number_format_i18n( $percent ) . '%' ); ?></b>
						</span>
						<span class="rwaq-home__progress-track"><span style="width: <?php echo (int) $percent; ?>%"></span></span>
					</span>
				<?php endif; ?>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}

/**
 * Skills section: text beside a slider of image cards.
 *
 * @return string HTML, or '' with no cards and no heading.
 */
function home_render_skills() {
	$cards = array();

	for ( $i = 1; $i <= HOME_SKILL_SLOTS; $i++ ) {
		$title = home_setting( "skills_card_{$i}_title" );

		if ( '' === $title ) {
			continue;
		}

		$cards[] = array(
			'title' => $title,
			'image' => home_setting( "skills_card_{$i}_image" ),
			'url'   => home_setting( "skills_card_{$i}_url" ),
		);
	}

	$title = home_setting( 'skills_title' );

	if ( empty( $cards ) && '' === $title ) {
		return '';
	}

	$button = home_render_button(
		home_setting( 'skills_button_label' ),
		home_link( 'skills_button_url', home_archive_url( programs_archive_post_type(), '/programs/' ) )
	);

	ob_start();
	?>
	<section class="rwaq-home__section rwaq-home__skills" data-home-slider>
		<div class="rwaq-home__inner rwaq-home__skills-row">
			<div class="rwaq-home__skills-text">
				<?php if ( '' !== $title ) : ?>
					<h2 class="rwaq-home__title"><?php echo esc_html( $title ); ?></h2>
				<?php endif; ?>
				<?php if ( '' !== home_setting( 'skills_text' ) ) : ?>
					<p class="rwaq-home__lead"><?php echo nl2br( esc_html( home_setting( 'skills_text' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
				<?php endif; ?>
				<div class="rwaq-home__actions rwaq-home__actions--spread">
					<?php echo $button; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php echo home_render_arrows(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</div>

			<?php if ( ! empty( $cards ) ) : ?>
				<div class="rwaq-home__track rwaq-home__skills-track" data-home-track>
					<?php foreach ( $cards as $card ) : ?>
						<?php
						$tag   = '' !== $card['url'] ? 'a' : 'div';
						$attrs = '' !== $card['url'] ? ' href="' . esc_url( $card['url'] ) . '"' : '';
						?>
						<<?php echo $tag . $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> class="rwaq-home-skill">
							<?php if ( '' !== $card['image'] ) : ?>
								<img class="rwaq-home-skill__image" src="<?php echo esc_url( $card['image'] ); ?>" alt="" loading="lazy" />
							<?php endif; ?>
							<span class="rwaq-home-skill__title"><?php echo esc_html( $card['title'] ); ?></span>
						</<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
	</section>
	<?php
	return ob_get_clean();
}

/**
 * Trending courses section.
 *
 * @return string HTML, or '' when no course is in the category.
 */
function home_render_trending() {
	$courses = home_trending_courses();

	if ( empty( $courses ) ) {
		return '';
	}

	$button = home_render_button(
		home_setting( 'trending_button_label' ),
		home_link( 'trending_button_url', home_archive_url( Courses\Courses_REST_Controller::POST_TYPE, '/courses/' ) )
	);

	ob_start();
	?>
	<section class="rwaq-home__section rwaq-home__trending" data-home-slider>
		<div class="rwaq-home__inner">
			<div class="rwaq-home__head">
				<h2 class="rwaq-home__title"><?php echo esc_html( home_setting( 'trending_title' ) ); ?></h2>
				<div class="rwaq-home__actions">
					<?php echo $button; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php echo home_render_arrows(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</div>

			<?php // .rwaq-courses carries the course card's colour tokens. ?>
			<div class="rwaq-courses rwaq-home__track rwaq-home__courses-track" data-home-track>
				<?php echo courses_render_cards( $courses ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}

/**
 * Partner logos section.
 *
 * @return string HTML, or '' with no logos.
 */
function home_render_partners() {
	$logos = array();

	for ( $i = 1; $i <= HOME_LOGO_SLOTS; $i++ ) {
		$image = home_setting( "partner_{$i}_image" );

		if ( '' === $image ) {
			continue;
		}

		$logos[] = array(
			'image' => $image,
			'name'  => home_setting( "partner_{$i}_name" ),
			'url'   => home_setting( "partner_{$i}_url" ),
		);
	}

	if ( empty( $logos ) ) {
		return '';
	}

	ob_start();
	?>
	<section class="rwaq-home__section rwaq-home__partners">
		<img class="rwaq-home__dots rwaq-home__dots--start" src="<?php echo esc_url( home_asset( 'dots-right.svg' ) ); ?>" width="128" height="104" alt="" aria-hidden="true" />
		<img class="rwaq-home__dots rwaq-home__dots--end" src="<?php echo esc_url( home_asset( 'dots-left.svg' ) ); ?>" width="128" height="104" alt="" aria-hidden="true" />

		<div class="rwaq-home__inner">
			<?php if ( '' !== home_setting( 'partners_title' ) ) : ?>
				<h2 class="rwaq-home__title rwaq-home__title--center"><?php echo esc_html( home_setting( 'partners_title' ) ); ?></h2>
			<?php endif; ?>

			<ul class="rwaq-home__logos">
				<?php foreach ( $logos as $logo ) : ?>
					<li>
						<?php if ( '' !== $logo['url'] ) : ?>
							<a class="rwaq-home__logo" href="<?php echo esc_url( $logo['url'] ); ?>">
						<?php else : ?>
							<span class="rwaq-home__logo">
						<?php endif; ?>
							<img src="<?php echo esc_url( $logo['image'] ); ?>" alt="<?php echo esc_attr( $logo['name'] ); ?>" loading="lazy" />
						<?php echo '' !== $logo['url'] ? '</a>' : '</span>'; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	</section>
	<?php
	return ob_get_clean();
}

/**
 * Featured instructors section.
 *
 * @return string HTML, or '' when no instructor is featured.
 */
function home_render_instructors() {
	$people = home_featured_instructors();

	if ( empty( $people ) ) {
		return '';
	}

	$button = home_render_button(
		home_setting( 'instructors_button_label' ),
		home_link( 'instructors_button_url', home_archive_url( instructor_single_post_type(), '/instructors/' ) )
	);

	$fallback = TUTOR_SSO_URL . 'assets/images/avatar-fallback-author.svg';

	ob_start();
	?>
	<section class="rwaq-home__section rwaq-home__instructors">
		<div class="rwaq-home__inner">
			<div class="rwaq-home__head">
				<h2 class="rwaq-home__title"><?php echo esc_html( home_setting( 'instructors_title' ) ); ?></h2>
				<div class="rwaq-home__actions">
					<?php echo $button; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</div>

			<div class="rwaq-home__grid">
				<?php foreach ( $people as $person ) : ?>
					<a class="rwaq-home-instructor" href="<?php echo esc_url( $person['url'] ); ?>">
						<span class="rwaq-home-instructor__media">
							<img
								class="rwaq-home-instructor__image<?php echo '' !== $person['image'] ? '' : ' is-fallback'; ?>"
								src="<?php echo esc_url( '' !== $person['image'] ? $person['image'] : $fallback ); ?>"
								alt=""
								loading="lazy"
							/>
						</span>
						<span class="rwaq-home-instructor__name"><?php echo esc_html( $person['name'] ); ?></span>
						<?php if ( null !== $person['courses'] ) : ?>
							<span class="rwaq-home-instructor__meta">
								<img src="<?php echo esc_url( home_asset( 'file-text.svg' ) ); ?>" width="14" height="14" alt="" />
								<?php echo esc_html( sso_arabic_count( $person['courses'], 'masaq' ) ); ?>
							</span>
						<?php endif; ?>
					</a>
				<?php endforeach; ?>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}

/**
 * Testimonials section.
 *
 * @return string HTML, or '' with no testimonials.
 */
function home_render_testimonials() {
	$items = array();

	for ( $i = 1; $i <= HOME_TESTIMONIAL_SLOTS; $i++ ) {
		$quote = home_setting( "testimonial_{$i}_quote" );

		if ( '' === $quote ) {
			continue;
		}

		$items[] = array(
			'quote'  => $quote,
			'name'   => home_setting( "testimonial_{$i}_name" ),
			'role'   => home_setting( "testimonial_{$i}_role" ),
			'avatar' => home_setting( "testimonial_{$i}_avatar" ),
		);
	}

	if ( empty( $items ) ) {
		return '';
	}

	ob_start();
	?>
	<section class="rwaq-home__section rwaq-home__testimonials">
		<div class="rwaq-home__inner">
			<?php if ( '' !== home_setting( 'testimonials_title' ) ) : ?>
				<h2 class="rwaq-home__title"><?php echo esc_html( home_setting( 'testimonials_title' ) ); ?></h2>
			<?php endif; ?>

			<div class="rwaq-home__quotes">
				<?php foreach ( $items as $item ) : ?>
					<figure class="rwaq-home-quote">
						<div class="rwaq-home-quote__head">
							<span class="rwaq-home-quote__person">
								<?php if ( '' !== $item['avatar'] ) : ?>
									<img class="rwaq-home-quote__avatar" src="<?php echo esc_url( $item['avatar'] ); ?>" width="40" height="40" alt="" loading="lazy" />
								<?php endif; ?>
								<?php if ( '' !== $item['role'] ) : ?>
									<span class="rwaq-home-quote__role"><?php echo esc_html( $item['role'] ); ?></span>
								<?php endif; ?>
							</span>
							<img class="rwaq-home-quote__mark" src="<?php echo esc_url( home_asset( 'quote.svg' ) ); ?>" width="24" height="24" alt="" aria-hidden="true" />
						</div>
						<blockquote class="rwaq-home-quote__text"><?php echo nl2br( esc_html( $item['quote'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></blockquote>
						<?php if ( '' !== $item['name'] ) : ?>
							<figcaption class="rwaq-home-quote__name"><?php echo esc_html( $item['name'] ); ?></figcaption>
						<?php endif; ?>
					</figure>
				<?php endforeach; ?>
			</div>
		</div>
	</section>
	<?php
	return ob_get_clean();
}

/**
 * The whole homepage.
 *
 * @return string HTML.
 */
function home_render() {
	home_enqueue_assets();

	return '<div class="rwaq-home" dir="rtl">'
		. home_render_hero()
		. home_render_skills()
		. home_render_trending()
		. home_render_partners()
		. home_render_instructors()
		. home_render_testimonials()
		. '</div>';
}

/**
 * Shortcode: [rwaq_home].
 *
 * @return string HTML.
 */
function home_shortcode() {
	return home_render();
}
add_shortcode( 'rwaq_home', __NAMESPACE__ . '\\home_shortcode' );
