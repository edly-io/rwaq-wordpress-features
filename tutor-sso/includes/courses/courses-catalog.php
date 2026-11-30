<?php
/**
 * Courses catalog: assets, shortcode, search / sort / organization + category
 * filters.
 *
 * The whole UI follows the programs catalog: a full-width search bar above a
 * two-column layout — a filter sidebar (collapsible organization and category
 * groups: checkboxes with course counts, an in-group search box and a
 * fixed-height scrolling option list) beside the results (active-filter chips,
 * result count + sort, grid). Page 1 is
 * server-rendered; further pages + every search / sort / filter change go via
 * AJAX (see courses-ajax.php and assets/js/courses.js). Data comes from the LMS
 * public courses API via courses-client.php.
 *
 * Usage:
 *   [rwaq_courses]
 *   [rwaq_courses per_page="9" columns="3"]
 *
 * @package tutor-sso
 */

namespace TutorSSO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the (lazily enqueued) courses catalog assets.
 */
function courses_register_assets() {
	wp_register_style(
		'tutor-sso-courses',
		TUTOR_SSO_URL . 'assets/css/courses.css',
		array( 'tutor-sso-programs-font' ),
		TUTOR_SSO_VERSION
	);

	wp_register_script(
		'tutor-sso-courses',
		TUTOR_SSO_URL . 'assets/js/courses.js',
		array( 'jquery' ),
		TUTOR_SSO_VERSION,
		true
	);
}
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\courses_register_assets' );

/**
 * Enqueue + localize catalog assets. Called lazily by the shortcode.
 */
function courses_enqueue_assets() {
	wp_enqueue_style( 'tutor-sso-courses' );
	wp_enqueue_script( 'tutor-sso-courses' );

	wp_localize_script(
		'tutor-sso-courses',
		'tutorSsoCourses',
		array(
			'ajaxurl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'tutor_sso_courses' ),
			'icons'   => array(
				'removeChip' => courses_asset_icon( 'chip-remove', 14, 14 ),
			),
			'i18n'    => array(
				'error'        => __( 'حدث خطأ أثناء تحميل الدورات. يرجى المحاولة مرة أخرى.', 'tutor-sso' ),
				'noResults'    => __( 'لا توجد دورات مطابقة.', 'tutor-sso' ),
				/* translators: %s: number of courses found. */
				'countLabel'   => __( 'تم العثور على %s دورة', 'tutor-sso' ),
				'removeFilter' => __( 'إزالة عامل التصفية', 'tutor-sso' ),
				'clearAll'     => __( 'مسح الكل', 'tutor-sso' ),
			),
		)
	);
}

/**
 * Sort options: key => label (keys map to courses_allowed_ordering()).
 *
 * @return array<string,string>
 */
function courses_sort_options() {
	// Title only: the courses API accepts `ordering=title|-title` and silently
	// ignores date fields, so "newest / oldest first" would be dead options here.
	// courses_allowed_ordering() keeps the date mapping ready for when the API
	// gains it — add the two labels back at that point.
	return array(
		'title_asc'  => __( 'أ–ي', 'tutor-sso' ),
		'title_desc' => __( 'ي–أ', 'tutor-sso' ),
	);
}

/**
 * Default sort key.
 *
 * @return string
 */
function courses_default_sort() {
	// Matches the API's own default ordering (title ascending), so the toolbar
	// label always describes the order actually rendered.
	return 'title_asc';
}

/**
 * Site-wide default "courses per page", from the settings page.
 *
 * Used as the shortcode's per_page default so the page size is managed centrally.
 * Clamped to 1–48 (matching the AJAX handler's ceiling); falls back to 9.
 *
 * @return int
 */
function courses_default_per_page() {
	$value = (int) sso_option( 'courses_per_page', 8 );

	if ( $value < 1 ) {
		$value = 8;
	}

	return min( $value, 48 );
}

/**
 * Small inline icon set used across the catalog UI.
 *
 * @param string $name Icon name.
 * @return string SVG markup.
 */
function courses_icon( $name ) {
	$icons = array(
		'thumb'    => '<svg width="46" height="46" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="9" cy="9" r="2"/><path d="m21 15-4.5-4.5L6 21"/></svg>',
		'search'   => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M9.16667 15.8333C12.8486 15.8333 15.8333 12.8486 15.8333 9.16667C15.8333 5.48477 12.8486 2.5 9.16667 2.5C5.48477 2.5 2.5 5.48477 2.5 9.16667C2.5 12.8486 5.48477 15.8333 9.16667 15.8333Z" stroke="#666666" stroke-width="1.66667" stroke-linecap="round" stroke-linejoin="round"/><path d="M17.5001 17.5L13.9167 13.9167" stroke="#666666" stroke-width="1.66667" stroke-linecap="round" stroke-linejoin="round"/></svg>',
		'caret'    => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>',
		// Header count badge (shared with the programs header).
		'bookmark' => '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M2.66675 13V3C2.66675 2.55797 2.84234 2.13405 3.1549 1.82149C3.46746 1.50893 3.89139 1.33333 4.33341 1.33333H13.3334V14.6667H4.33341C3.89139 14.6667 3.46746 14.4911 3.1549 14.1785C2.84234 13.866 2.66675 13.442 2.66675 13ZM2.66675 13C2.66675 12.558 2.84234 12.134 3.1549 11.8215C3.46746 11.5089 3.89139 11.3333 4.33341 11.3333H13.3334" stroke="#0258ed" stroke-width="1.33333" stroke-linecap="round" stroke-linejoin="round"/></svg>',
		// Sidebar head + collapsible group chevron (shared with the programs sidebar).
		'filter'   => '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M14.6666 2H1.33325L6.66659 8.30667V12.6667L9.33325 14V8.30667L14.6666 2Z" stroke="#252525" stroke-width="1.33333" stroke-linecap="round" stroke-linejoin="round"/></svg>',
		'chevron'  => '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 14 14" fill="none" aria-hidden="true"><path d="M10.5 8.75L7 5.25L3.5 8.75" stroke="#252525" stroke-width="1.16667" stroke-linecap="round" stroke-linejoin="round"/></svg>',
		'check'    => '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4 10-10"/></svg>',
		'close'    => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M4.08859 4.21569L4.14645 4.14645C4.32001 3.97288 4.58944 3.9536 4.78431 4.08859L4.85355 4.14645L10 9.293L15.1464 4.14645C15.32 3.97288 15.5894 3.9536 15.7843 4.08859L15.8536 4.14645C16.0271 4.32001 16.0464 4.58944 15.9114 4.78431L15.8536 4.85355L10.707 10L15.8536 15.1464C16.0271 15.32 16.0464 15.5894 15.9114 15.7843L15.8536 15.8536C15.68 16.0271 15.4106 16.0464 15.2157 15.9114L15.1464 15.8536L10 10.707L4.85355 15.8536C4.67999 16.0271 4.41056 16.0464 4.21569 15.9114L4.14645 15.8536C3.97288 15.68 3.9536 15.4106 4.08859 15.2157L4.14645 15.1464L9.293 10L4.14645 4.85355C3.97288 4.67999 3.9536 4.41056 4.08859 4.21569L4.14645 4.14645L4.08859 4.21569Z" fill="#666666"/></svg>',
		// Card meta.
		'user'     => '<svg class="rwaq-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><circle cx="8" cy="5.5" r="2.5" stroke="#666666" stroke-width="1.2"/><path d="M3 13c0-2.2 2.2-3.5 5-3.5s5 1.3 5 3.5" stroke="#666666" stroke-width="1.2" stroke-linecap="round"/></svg>',
	);

	return isset( $icons[ $name ] ) ? $icons[ $name ] : '';
}

/**
 * A catalog icon from the design, as an <img> of assets/images/catalog/{name}.svg.
 *
 * @param string $name   File name without extension.
 * @param int    $width  Width in px.
 * @param int    $height Height in px.
 * @return string HTML.
 */
function courses_asset_icon( $name, $width, $height ) {
	return sprintf(
		'<img class="rwaq-courses__icon" src="%s" width="%d" height="%d" alt="" aria-hidden="true" />',
		esc_url( TUTOR_SSO_URL . 'assets/images/catalog/' . $name . '.svg' ),
		(int) $width,
		(int) $height
	);
}

/**
 * Format a course's start date for the card, e.g. "1 يناير 2023".
 *
 * @param string $start ISO-8601 date from the API.
 * @return string Empty when missing or unparsable.
 */
function courses_card_date( $start ) {
	$timestamp = '' !== (string) $start ? strtotime( (string) $start ) : false;

	return $timestamp ? date_i18n( 'j F Y', $timestamp ) : '';
}

/**
 * Page numbers to show in the pagination bar: the first and last page, the
 * current page and its neighbours, with null marking a gap ("…").
 *
 * @param int $page      Current page.
 * @param int $num_pages Total pages.
 * @return array<int,int|null>
 */
function courses_pagination_items( $page, $num_pages ) {
	$pages = array();

	for ( $i = 1; $i <= $num_pages; $i++ ) {
		if ( 1 === $i || $num_pages === $i || abs( $i - $page ) <= 1 || ( $page <= 3 && $i <= 3 ) || ( $page >= $num_pages - 2 && $i >= $num_pages - 2 ) ) {
			$pages[] = $i;
		}
	}

	$items = array();
	$prev  = 0;

	foreach ( $pages as $number ) {
		if ( $number - $prev > 1 ) {
			$items[] = null;
		}
		$items[] = $number;
		$prev    = $number;
	}

	return $items;
}

/**
 * Render the numbered pagination bar. Shared by the shortcode and the AJAX
 * handler; courses.js reads each button's data-page.
 *
 * @param int $page      Current page.
 * @param int $num_pages Total pages.
 * @return string HTML, or '' when there is a single page.
 */
function courses_render_pagination( $page, $num_pages ) {
	$page      = max( 1, (int) $page );
	$num_pages = (int) $num_pages;

	if ( $num_pages < 2 ) {
		return '';
	}

	ob_start();
	?>
	<nav class="rwaq-courses__pagination" aria-label="<?php echo esc_attr__( 'صفحات الدورات', 'tutor-sso' ); ?>">
		<button type="button" class="rwaq-courses__page rwaq-courses__page--arrow" data-page="<?php echo esc_attr( $page - 1 ); ?>" aria-label="<?php echo esc_attr__( 'الصفحة السابقة', 'tutor-sso' ); ?>" <?php disabled( $page <= 1 ); ?>>
			<?php echo courses_asset_icon( 'page-prev', 20, 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</button>

		<?php foreach ( courses_pagination_items( $page, $num_pages ) as $item ) : ?>
			<?php if ( null === $item ) : ?>
				<span class="rwaq-courses__page rwaq-courses__page--gap" aria-hidden="true">…</span>
			<?php elseif ( $item === $page ) : ?>
				<span class="rwaq-courses__page is-current" aria-current="page"><?php echo esc_html( number_format_i18n( $item ) ); ?></span>
			<?php else : ?>
				<button type="button" class="rwaq-courses__page" data-page="<?php echo esc_attr( $item ); ?>"><?php echo esc_html( number_format_i18n( $item ) ); ?></button>
			<?php endif; ?>
		<?php endforeach; ?>

		<button type="button" class="rwaq-courses__page rwaq-courses__page--arrow" data-page="<?php echo esc_attr( $page + 1 ); ?>" aria-label="<?php echo esc_attr__( 'الصفحة التالية', 'tutor-sso' ); ?>" <?php disabled( $page >= $num_pages ); ?>>
			<?php echo courses_asset_icon( 'page-next', 20, 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</button>
	</nav>
	<?php
	return ob_get_clean();
}

/**
 * The Font Awesome "spinner" SVG used as the AJAX loader.
 *
 * @return string
 */
function courses_loader_svg() {
	return '<svg aria-hidden="true" class="e-font-icon-svg e-fas-spinner rwaq-courses__spinner" viewBox="0 0 512 512" xmlns="http://www.w3.org/2000/svg"><path d="M304 48c0 26.51-21.49 48-48 48s-48-21.49-48-48 21.49-48 48-48 48 21.49 48 48zm-48 368c-26.51 0-48 21.49-48 48s21.49 48 48 48 48-21.49 48-48-21.49-48-48-48zm208-208c-26.51 0-48 21.49-48 48s21.49 48 48 48 48-21.49 48-48-21.49-48-48-48zM96 256c0-26.51-21.49-48-48-48S0 229.49 0 256s21.49 48 48 48 48-21.49 48-48zm12.922 99.078c-26.51 0-48 21.49-48 48s21.49 48 48 48 48-21.49 48-48c0-26.509-21.491-48-48-48zm294.156 0c-26.51 0-48 21.49-48 48s21.49 48 48 48 48-21.49 48-48c0-26.509-21.49-48-48-48zM108.922 60.922c-26.51 0-48 21.49-48 48s21.49 48 48 48 48-21.49 48-48-21.491-48-48-48z"></path></svg>';
}

/**
 * Render a single course card.
 *
 * @param array $course Course row (see courses-client.php shape).
 * @return string HTML.
 */
function courses_render_card( $course ) {
	if ( ! is_array( $course ) ) {
		return '';
	}

	$title      = isset( $course['title'] ) ? (string) $course['title'] : '';
	$image      = isset( $course['image'] ) ? (string) $course['image'] : '';
	$url        = ! empty( $course['url'] ) ? (string) $course['url'] : '#';
	$org_name   = isset( $course['org_name'] ) ? (string) $course['org_name'] : '';
	$instructor = isset( $course['instructor'] ) ? (string) $course['instructor'] : '';
	$discount   = isset( $course['discount'] ) ? $course['discount'] : null;
	$category   = isset( $course['category'] ) ? (string) $course['category'] : '';
	$date       = courses_card_date( isset( $course['start'] ) ? $course['start'] : '' );
	$avatar     = ! empty( $course['instructor_image'] ) ? (string) $course['instructor_image'] : TUTOR_SSO_URL . 'assets/images/avatar-fallback-author.svg';

	ob_start();
	?>
	<article class="rwaq-course-card">
		<a class="rwaq-course-card__media" href="<?php echo esc_url( $url ); ?>" tabindex="-1" aria-hidden="true">
			<?php if ( $image ) : ?>
				<img class="rwaq-course-card__image" src="<?php echo esc_url( $image ); ?>" alt="" loading="lazy" />
			<?php else : ?>
				<span class="rwaq-course-card__placeholder"><?php echo courses_icon( 'thumb' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<?php endif; ?>

			<?php if ( '' !== $category ) : ?>
				<span class="rwaq-course-card__category"><?php echo esc_html( $category ); ?></span>
			<?php endif; ?>

			<?php echo sso_render_discount_badge( 'rwaq-course-card__discount', $discount ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</a>

		<div class="rwaq-course-card__body">
			<h3 class="rwaq-course-card__title">
				<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $title ); ?></a>
			</h3>

			<?php if ( '' !== $org_name ) : ?>
				<div class="rwaq-course-card__badges">
					<span class="rwaq-course-card__org"><?php echo esc_html( $org_name ); ?></span>
				</div>
			<?php endif; ?>

			<?php echo courses_render_card_price( $course ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>

		<?php if ( '' !== $instructor || '' !== $date ) : ?>
			<div class="rwaq-course-card__footer">
				<?php if ( '' !== $instructor ) : ?>
					<span class="rwaq-course-card__meta-item rwaq-course-card__instructor">
						<img class="rwaq-course-card__avatar" src="<?php echo esc_url( $avatar ); ?>" width="24" height="24" alt="" loading="lazy" />
						<span class="rwaq-course-card__meta-text"><?php echo esc_html( $instructor ); ?></span>
					</span>
				<?php endif; ?>

				<?php if ( '' !== $date ) : ?>
					<span class="rwaq-course-card__meta-item rwaq-course-card__date">
						<?php echo courses_asset_icon( 'calendar', 16, 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span class="rwaq-course-card__meta-text"><?php echo esc_html( $date ); ?></span>
					</span>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</article>
	<?php
	return ob_get_clean();
}

/**
 * Render the card's price line (Figma 10400:11180's "PriceDisplay" slot).
 * See sso_render_price_html() in sso-functions.php for the shared rule.
 *
 * @param array $course Course row (see courses_normalize_course()).
 * @return string HTML, or '' when there's no usable price to show.
 */
function courses_render_card_price( $course ) {
	if ( ! empty( $course['enrollment_code'] ) ) {
		return sso_render_enrollment_code_price_html( 'rwaq-course-card__price' );
	}

	if ( ! empty( $course['subscription'] ) ) {
		return sso_render_subscription_price_html( 'rwaq-course-card__price' );
	}

	// Taken only through its program: no price of its own, and not free.
	if ( ! empty( $course['program_only'] ) ) {
		return sso_render_program_only_price_html( 'rwaq-course-card__price' );
	}

	return sso_render_price_html(
		'rwaq-course-card__price',
		! empty( $course['paid'] ),
		isset( $course['regular'] ) ? $course['regular'] : 0,
		isset( $course['sale'] ) ? $course['sale'] : 0
	);
}

/**
 * Render a list of course cards. Shared by the shortcode and the AJAX handler.
 *
 * @param array[] $courses Course rows.
 * @return string
 */
function courses_render_cards( $courses ) {
	$html = '';

	foreach ( (array) $courses as $course ) {
		$html .= courses_render_card( $course );
	}

	return $html;
}

/**
 * Filter group definitions for the sidebar, in render order.
 *
 * Each group is { key, title, options, search? } where `key` is the
 * request/AJAX param the group's values are sent as, `options` are
 * { slug, name, count } rows, and `search` (when present) adds the in-group
 * search box that narrows the group's scrolling list.
 *
 * @return array<int,array<string,mixed>> Group definitions (options may be empty).
 */
function courses_filter_groups() {
	$groups = array(
		array(
			'key'     => 'org',
			'title'   => __( 'الجهة', 'tutor-sso' ),
			'options' => courses_organizations(),
			// Organizations are searchable inside a fixed-height scroll area, so
			// the sidebar keeps its height however many the API returns.
			'search'  => array(
				'placeholder' => __( 'ابحث عن جهة…', 'tutor-sso' ),
				'label'       => __( 'ابحث عن جهة', 'tutor-sso' ),
				'empty'       => __( 'لا توجد جهات مطابقة', 'tutor-sso' ),
			),
		),
		array(
			'key'     => 'category',
			'title'   => __( 'الفئات', 'tutor-sso' ),
			'options' => courses_categories(),
			'search'  => array(
				'placeholder' => __( 'ابحث عن فئة…', 'tutor-sso' ),
				'label'       => __( 'ابحث عن فئة', 'tutor-sso' ),
				'empty'       => __( 'لا توجد فئات مطابقة', 'tutor-sso' ),
			),
		),
		array(
			'key'     => 'pricing',
			'title'   => __( 'السعر', 'tutor-sso' ),
			'options' => courses_pricing_options(),
			// Only 3 possible values — no search box needed, unlike org/category.
		),
	);

	/**
	 * Filter the courses sidebar filter groups.
	 *
	 * @param array $groups Group definitions.
	 */
	return apply_filters( 'tutor_sso_courses_filter_groups', $groups );
}

/**
 * Render one filter group: a collapsible panel of checkboxes with course counts,
 * optionally preceded by an in-group search box that narrows the list.
 *
 * @param array $group Group definition (see courses_filter_groups()).
 * @return string HTML, or '' when the group has no options.
 */
function courses_render_filter_group( $group ) {
	$key     = isset( $group['key'] ) ? (string) $group['key'] : '';
	$title   = isset( $group['title'] ) ? (string) $group['title'] : '';
	$options = isset( $group['options'] ) && is_array( $group['options'] ) ? $group['options'] : array();
	$search  = isset( $group['search'] ) && is_array( $group['search'] ) ? $group['search'] : array();

	// Drop unusable rows up front.
	$options = array_values(
		array_filter(
			$options,
			function ( $option ) {
				return is_array( $option )
					&& ! empty( $option['slug'] )
					&& ! empty( $option['name'] );
			}
		)
	);

	if ( '' === $key || empty( $options ) ) {
		return '';
	}

	ob_start();
	?>
	<div class="rwaq-courses__filter-group" data-filter="<?php echo esc_attr( $key ); ?>">
		<h3 class="rwaq-courses__filter-title" role="button" tabindex="0" aria-expanded="true">
			<span><?php echo esc_html( $title ); ?></span>
			<span class="rwaq-courses__filter-chevron" aria-hidden="true"><?php echo courses_asset_icon( 'group-chevron', 16, 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		</h3>

		<?php if ( ! empty( $search ) ) : ?>
			<div class="rwaq-courses__filter-search">
				<span class="rwaq-courses__filter-search-icon" aria-hidden="true"><?php echo courses_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<input type="search" class="rwaq-courses__filter-search-input" placeholder="<?php echo esc_attr( isset( $search['placeholder'] ) ? $search['placeholder'] : '' ); ?>" autocomplete="off" aria-label="<?php echo esc_attr( isset( $search['label'] ) ? $search['label'] : '' ); ?>" />
			</div>
		<?php endif; ?>

		<div class="rwaq-courses__filter-options" tabindex="0">
			<?php
			foreach ( $options as $option ) :
				$slug  = (string) $option['slug'];
				$name  = (string) $option['name'];
				$count = isset( $option['count'] ) ? (int) $option['count'] : 0;
				?>
				<label class="rwaq-courses__filter-option" data-label="<?php echo esc_attr( $name ); ?>">
					<input type="checkbox" class="rwaq-courses__filter-input" value="<?php echo esc_attr( $slug ); ?>" />
					<span class="rwaq-courses__filter-box" aria-hidden="true"><?php echo courses_asset_icon( 'check', 14, 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span class="rwaq-courses__filter-label"><?php echo esc_html( $name ); ?></span>
					<?php if ( $count > 0 ) : ?>
						<span class="rwaq-courses__filter-count"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
					<?php endif; ?>
				</label>
				<?php
			endforeach;
			?>

			<?php if ( ! empty( $search ) ) : ?>
				<div class="rwaq-courses__filter-empty" hidden><?php echo esc_html( isset( $search['empty'] ) ? $search['empty'] : '' ); ?></div>
			<?php endif; ?>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Render the filter sidebar: one collapsible panel per filter group —
 * organizations and categories — each a set of checkboxes with course counts in
 * a searchable, fixed-height scrolling list. Groups the API returned nothing for
 * are skipped. Behaviour (collapse, search, apply-on-change, chips) lives in
 * courses.js.
 *
 * @return string HTML, or '' when there is nothing to filter by.
 */
function courses_render_sidebar() {
	$groups = '';

	foreach ( courses_filter_groups() as $group ) {
		$groups .= courses_render_filter_group( $group );
	}

	// Nothing to filter by (empty catalog / API unreachable): skip the sidebar.
	if ( '' === $groups ) {
		return '';
	}

	ob_start();
	?>
	<aside class="rwaq-courses__sidebar">
		<div class="rwaq-courses__sidebar-head">
			<span class="rwaq-courses__sidebar-title">
				<?php echo courses_asset_icon( 'filter', 18, 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo esc_html__( 'التصفية', 'tutor-sso' ); ?>
			</span>
			<button type="button" class="rwaq-courses__clear"><?php echo esc_html__( 'مسح الكل', 'tutor-sso' ); ?></button>
		</div>

		<?php echo $groups; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</aside>
	<?php
	return ob_get_clean();
}

/**
 * Shortcode: [rwaq_courses per_page="9" columns="3"].
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function courses_catalog_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			// Default to the site-wide "Courses per page" setting; an explicit
			// per_page="…" attribute still overrides it per instance.
			'per_page' => courses_default_per_page(),
			'columns'  => 3,
			// Shown by default (like the programs catalog); title="" hides the
			// heading, subtitle="" hides the line under it.
			'title'    => __( 'الدورات', 'tutor-sso' ),
			'subtitle' => __( 'اكتشف دورات في البرمجة والتصميم والأعمال من خبراء متخصصين', 'tutor-sso' ),
		),
		$atts,
		'rwaq_courses'
	);

	$per_page = max( 1, (int) $atts['per_page'] );
	$columns  = max( 1, (int) $atts['columns'] );
	$title    = (string) $atts['title'];
	$subtitle = (string) $atts['subtitle'];
	$uid      = wp_unique_id( 'rwaq-courses-' );

	courses_enqueue_assets();

	$data = courses_fetch(
		1,
		$per_page,
		array( 'ordering' => courses_default_sort() )
	);

	$courses   = $data['results'];
	$total     = $data['total'];
	$num_pages = $data['num_pages'];
	$error     = isset( $data['error'] ) ? (string) $data['error'] : '';

	// An API failure shows the generic AJAX error copy (already translated) rather
	// than the raw WP_Error text, and never advertises more pages.
	if ( '' !== $error ) {
		$num_pages = 0;
	}

	$sort_options  = courses_sort_options();
	$default_sort  = courses_default_sort();
	$default_label = isset( $sort_options[ $default_sort ] ) ? $sort_options[ $default_sort ] : '';

	ob_start();
	?>
	<div
		class="rwaq-courses rwaq-courses--catalog"
		data-per-page="<?php echo esc_attr( $per_page ); ?>"
		data-columns="<?php echo esc_attr( $columns ); ?>"
		data-default-sort="<?php echo esc_attr( $default_sort ); ?>"
		data-page="1"
	>
		<div class="rwaq-courses__overlay" hidden>
			<?php echo courses_loader_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>

		<div class="rwaq-courses__header">
			<?php if ( '' !== $title || '' !== $subtitle ) : ?>
				<div class="rwaq-courses__heading">
					<?php if ( '' !== $title ) : ?>
						<h2 class="rwaq-courses__title"><?php echo esc_html( $title ); ?></h2>
					<?php endif; ?>
					<?php if ( '' !== $subtitle ) : ?>
						<p class="rwaq-courses__subtitle"><?php echo esc_html( $subtitle ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="rwaq-courses__searchbar" role="search">
				<span class="rwaq-courses__search-icon" aria-hidden="true"><?php echo courses_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<label class="screen-reader-text" for="<?php echo esc_attr( $uid ); ?>-search"><?php echo esc_html__( 'ابحث في الدورات', 'tutor-sso' ); ?></label>
				<input
					type="search"
					id="<?php echo esc_attr( $uid ); ?>-search"
					class="rwaq-courses__search-input"
					placeholder="<?php echo esc_attr__( 'ابحث عن دورة…', 'tutor-sso' ); ?>"
					autocomplete="off"
				/>
			</div>
		</div>

		<div class="rwaq-courses__layout">
			<?php echo courses_render_sidebar(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

			<div class="rwaq-courses__main">
				<div class="rwaq-courses__chips" aria-live="polite"></div>

				<div class="rwaq-courses__controls">
					<div class="rwaq-courses__result-count" data-result-count>
						<?php
						/* translators: %s: number of courses found. */
						echo esc_html( sprintf( __( 'تم العثور على %s دورة', 'tutor-sso' ), number_format_i18n( $total ) ) );
						?>
					</div>

					<div class="rwaq-courses__sort">
						<label class="screen-reader-text" for="<?php echo esc_attr( $uid ); ?>-sort"><?php echo esc_html__( 'ترتيب الدورات', 'tutor-sso' ); ?></label>
						<select id="<?php echo esc_attr( $uid ); ?>-sort" class="rwaq-courses__sort-select">
							<?php foreach ( $sort_options as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $default_sort ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<button type="button" class="rwaq-courses__sort-trigger" aria-haspopup="listbox" aria-expanded="false">
							<span class="rwaq-courses__sort-caption"><?php echo esc_html__( 'الترتيب حسب', 'tutor-sso' ); ?></span>
							<span class="rwaq-courses__sort-value"><?php echo esc_html( $default_label ); ?></span>
							<span class="rwaq-courses__sort-chevron" aria-hidden="true"><?php echo courses_asset_icon( 'sort-chevron', 16, 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</button>
						<div class="rwaq-courses__sort-menu" role="listbox"></div>
					</div>
				</div>

				<div class="rwaq-courses__grid" style="--rwaq-courses-columns: <?php echo esc_attr( $columns ); ?>;" aria-live="polite" aria-busy="false">
					<?php echo courses_render_cards( $courses ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>

				<div class="rwaq-courses__status" role="status">
					<?php
					if ( '' !== $error ) {
						echo esc_html__( 'حدث خطأ أثناء تحميل الدورات. يرجى المحاولة مرة أخرى.', 'tutor-sso' );
					} elseif ( empty( $courses ) ) {
						echo esc_html__( 'لا توجد دورات مطابقة.', 'tutor-sso' );
					}
					?>
				</div>

				<div class="rwaq-courses__pagination-wrap">
					<?php echo courses_render_pagination( 1, $num_pages ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</div>
		</div>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'rwaq_courses', __NAMESPACE__ . '\\courses_catalog_shortcode' );

/**
 * Document the [rwaq_courses] shortcode in the admin "Available Shortcodes"
 * reference (Settings → Tutor LMS SSO).
 *
 * @param array $shortcodes Existing shortcode definitions.
 * @return array
 */
function courses_register_admin_shortcode( $shortcodes ) {
	$shortcodes[] = array(
		'tag'         => 'rwaq_courses',
		'title'       => __( 'Courses Catalog', 'tutor-sso' ),
		'example'     => '[rwaq_courses per_page="9" columns="3"]',
		'description' => __( 'Courses catalog pulled from the LMS public courses API, with a filter sidebar (searchable, scrollable organization and category lists with course counts), search, sorting, active-filter chips, and AJAX page-number pagination.', 'tutor-sso' ),
		'attributes'  => array(
			'per_page' => __( 'Courses per page. Defaults to the "Courses per page" setting (8 if unset).', 'tutor-sso' ),
			'columns'  => __( 'Grid column count. Default: 3 (the filter sidebar takes the rest of the row).', 'tutor-sso' ),
			'title'    => __( 'Heading shown above the catalog. Defaults to "الدورات"; pass title="" to hide it.', 'tutor-sso' ),
			'subtitle' => __( 'Line shown under the heading; pass subtitle="" to hide it.', 'tutor-sso' ),
		),
	);

	return $shortcodes;
}
add_filter( 'tutor_sso_admin_shortcodes', __NAMESPACE__ . '\\courses_register_admin_shortcode' );
