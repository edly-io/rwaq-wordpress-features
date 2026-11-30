<?php
/**
 * Programs catalog: helpers, shortcode, search / sort / filters.
 *
 * Renders the published-programs catalog pulled from the LMS public API (see
 * programs-client.php): a filter sidebar (program type, organization,
 * featured, price) with per-option counts, a search box, a sort dropdown,
 * active-filter chips, a grid of program cards and page numbers. Page 1 is
 * rendered server-side (SEO + no-JS baseline); other pages and every search /
 * sort / filter change load via AJAX (see programs-ajax.php and
 * assets/js/programs.js).
 *
 * Usage:
 *   [rwaq_programs]                                   6 per page (default)
 *   [rwaq_programs per_page="9" columns="3"]
 *   [rwaq_programs detail_base="program"]             detail path segment
 *   [rwaq_programs title="البرامج"]                    header title (blank hides)
 *   [rwaq_programs subtitle="…"]                      line under the title (blank hides)
 *
 * Detail links are built from the program `slug` as {site}/{detail_base}/{slug}/
 * e.g. https://site.rwaq-dev.edly.io/program/ai-program/.
 *
 * @package tutor-sso
 */

namespace TutorSSO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the (lazily enqueued) catalog assets.
 */
function programs_register_assets() {
	// The IBM Plex Sans Arabic webfont ('tutor-sso-programs-font') is registered
	// and enqueued globally in tutor-sso.php. It is listed as a dependency here so
	// it is guaranteed to load before the catalog stylesheet that uses it.
	wp_register_style(
		'tutor-sso-programs',
		TUTOR_SSO_URL . 'assets/css/programs.css',
		array( 'tutor-sso-programs-font' ),
		TUTOR_SSO_VERSION
	);

	// No RTL companion stylesheet: programs.css uses direction-agnostic layout
	// (grid / flexbox, logical spacing) and renders correctly in LTR and RTL.

	wp_register_script(
		'tutor-sso-programs',
		TUTOR_SSO_URL . 'assets/js/programs.js',
		array( 'jquery' ),
		TUTOR_SSO_VERSION,
		true
	);
}
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\programs_register_assets' );

/**
 * Enqueue + localize catalog assets. Called lazily by the shortcode so they
 * only load on pages that actually render the catalog.
 */
function programs_enqueue_assets() {
	wp_enqueue_style( 'tutor-sso-programs' );
	wp_enqueue_script( 'tutor-sso-programs' );

	wp_localize_script(
		'tutor-sso-programs',
		'tutorSsoPrograms',
		array(
			'ajaxurl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'tutor_sso_programs' ),
			'icons'   => array(
				// Icon for the active-filter chip remove button (chips are rendered
				// client-side, so the markup is passed through to programs.js).
				'removeChip' => programs_asset_icon( 'chip-remove', 14, 14 ),
			),
			'i18n'    => array(
				'error'        => __( 'حدث خطأ أثناء تحميل البرامج. يرجى المحاولة مرة أخرى.', 'tutor-sso' ),
				'noResults'    => __( 'لا توجد برامج مطابقة.', 'tutor-sso' ),
				/* translators: %s: number of programs found. */
				'countLabel'   => __( 'تم العثور على %s برنامجًا', 'tutor-sso' ),
				'removeFilter' => __( 'إزالة عامل التصفية', 'tutor-sso' ),
				'showLess'     => __( 'عرض أقل', 'tutor-sso' ),
				'clearAll'     => __( 'مسح الكل', 'tutor-sso' ),
			),
		)
	);
}

/**
 * Sort options: option key => visible label. Keys map to ordering expressions in
 * programs_allowed_ordering().
 *
 * @return array<string,string>
 */
function programs_sort_options() {
	return array(
		'name_asc'  => __( 'أ–ي', 'tutor-sso' ),
		'name_desc' => __( 'ي–أ', 'tutor-sso' ),
		'newest'    => __( 'الأحدث أولًا', 'tutor-sso' ),
		'oldest'    => __( 'الأقدم أولًا', 'tutor-sso' ),
	);
}

/**
 * Default sort key (matches the design's initial "الأحدث أولًا").
 *
 * @return string
 */
function programs_default_sort() {
	return 'newest';
}

/**
 * Site-wide default "programs per page", from the settings page.
 *
 * Used as the shortcode's per_page default (and thus by the /programs/ archive)
 * so the page size is managed centrally. Clamped to 1–48 (matching the AJAX
 * handler's ceiling); falls back to 6.
 *
 * @return int
 */
function programs_default_per_page() {
	$value = (int) sso_option( 'programs_per_page', 6 );

	if ( $value < 1 ) {
		$value = 6;
	}

	return min( $value, 48 );
}

/**
 * Static featured filter options: filter value => { label, api_label }.
 *
 * The API `featured` filter takes true/false; the filters endpoint reports
 * counts keyed by the labels "Featured" / "Not Featured".
 *
 * @return array<string,array{label:string,api_label:string}>
 */
function programs_featured_options() {
	return array(
		'true'  => array(
			'label'     => __( 'مميز', 'tutor-sso' ),
			'api_label' => 'Featured',
		),
		'false' => array(
			'label'     => __( 'غير مميز', 'tutor-sso' ),
			'api_label' => 'Not Featured',
		),
	);
}

/**
 * Pricing filter options ('free' | 'paid'), from the catalog filters API.
 * Labels come from sso_pricing_label() (in sso-functions.php) — the same
 * wording the courses catalog's pricing filter uses — not the API's own
 * `label`, which here is plain English ("Free" / "Paid").
 *
 * @param array $pricing_counts The filters payload's `pricing` rows.
 * @return array<int,array{value:string,label:string,count:int|null}>
 */
function programs_pricing_options( $pricing_counts ) {
	$options = array();

	foreach ( (array) $pricing_counts as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}

		$value = isset( $row['value'] ) ? trim( (string) $row['value'] ) : '';

		if ( '' === $value ) {
			continue;
		}

		$fallback = isset( $row['label'] ) ? trim( (string) $row['label'] ) : $value;

		$options[] = array(
			'value' => $value,
			'label' => sso_pricing_label( $value, $fallback ),
			'count' => isset( $row['total_programs'] ) ? (int) $row['total_programs'] : null,
		);
	}

	return $options;
}

/**
 * Look up a `total_programs` count in a filters list by matching a field.
 *
 * @param array  $list  List of filter option objects.
 * @param string $key   Field to match on (e.g. 'slug', 'label').
 * @param string $value Value to match (case-insensitive).
 * @return int|null Count, or null when not found.
 */
function programs_lookup_count( $list, $key, $value ) {
	foreach ( (array) $list as $row ) {
		if ( is_array( $row ) && isset( $row[ $key ] ) && 0 === strcasecmp( (string) $row[ $key ], (string) $value ) ) {
			return isset( $row['total_programs'] ) ? (int) $row['total_programs'] : null;
		}
	}

	return null;
}

/**
 * Display label for an organization filter entry (prefers the Arabic name).
 *
 * @param array $org Organization object from the filters API.
 * @return string
 */
function programs_org_label( $org ) {
	if ( ! is_array( $org ) ) {
		return (string) $org;
	}

	foreach ( array( 'organization_arabic_name', 'name', 'short_name' ) as $key ) {
		if ( ! empty( $org[ $key ] ) ) {
			return (string) $org[ $key ];
		}
	}

	return '';
}

/**
 * The API filter value for an organization entry (the `org` query param matches
 * on organization name).
 *
 * @param array $org Organization object from the filters API.
 * @return string
 */
function programs_org_value( $org ) {
	if ( ! is_array( $org ) ) {
		return (string) $org;
	}

	// `org` matches a program's `organization`, i.e. the short name.
	$short = isset( $org['short_name'] ) ? trim( (string) $org['short_name'] ) : '';
	$name  = isset( $org['name'] ) ? trim( (string) $org['name'] ) : '';

	return '' !== $short ? $short : $name;
}

/**
 * Render a filter-option count badge (Arabic-Indic digits), or '' when unknown.
 *
 * @param int|null $count Count.
 * @return string
 */
function programs_count_badge( $count ) {
	if ( null === $count ) {
		return '';
	}

	return '<span class="rwaq-programs__filter-count">' . esc_html( number_format_i18n( $count ) ) . '</span>';
}

/**
 * Small inline icon set used across the catalog UI.
 *
 * @param string $name Icon name.
 * @return string SVG markup.
 */
function programs_icon( $name ) {
	$icons = array(
		// Card thumbnail placeholder (when no card image).
		'thumb'    => '<svg width="46" height="46" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="9" cy="9" r="2"/><path d="m21 15-4.5-4.5L6 21"/></svg>',
		// Search bar.
		'search'   => '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M9.16667 15.8333C12.8486 15.8333 15.8333 12.8486 15.8333 9.16667C15.8333 5.48477 12.8486 2.5 9.16667 2.5C5.48477 2.5 2.5 5.48477 2.5 9.16667C2.5 12.8486 5.48477 15.8333 9.16667 15.8333Z" stroke="#666666" stroke-width="1.66667" stroke-linecap="round" stroke-linejoin="round"/><path d="M17.5001 17.5L13.9167 13.9167" stroke="#666666" stroke-width="1.66667" stroke-linecap="round" stroke-linejoin="round"/></svg>',
	);

	return isset( $icons[ $name ] ) ? $icons[ $name ] : '';
}

/**
 * An icon from assets/images/catalog/ (the Figma exports shared with the
 * courses catalog), as an <img>.
 *
 * @param string $name   File name without extension.
 * @param int    $width  Width in px.
 * @param int    $height Height in px.
 * @return string HTML.
 */
function programs_asset_icon( $name, $width, $height ) {
	return sprintf(
		'<img class="rwaq-programs__icon" src="%s" width="%d" height="%d" alt="" aria-hidden="true" />',
		esc_url( TUTOR_SSO_URL . 'assets/images/catalog/' . $name . '.svg' ),
		(int) $width,
		(int) $height
	);
}

/**
 * Render the numbered pagination bar. Shared by the shortcode and the AJAX
 * handler; programs.js reads each button's data-page. Which page numbers show
 * is the courses catalog's rule (courses_pagination_items()).
 *
 * @param int $page      Current page.
 * @param int $num_pages Total pages.
 * @return string HTML, or '' when there is a single page.
 */
function programs_render_pagination( $page, $num_pages ) {
	$page      = max( 1, (int) $page );
	$num_pages = (int) $num_pages;

	if ( $num_pages < 2 ) {
		return '';
	}

	ob_start();
	?>
	<nav class="rwaq-programs__pagination" aria-label="<?php echo esc_attr__( 'صفحات البرامج', 'tutor-sso' ); ?>">
		<button type="button" class="rwaq-programs__page rwaq-programs__page--arrow" data-page="<?php echo esc_attr( $page - 1 ); ?>" aria-label="<?php echo esc_attr__( 'الصفحة السابقة', 'tutor-sso' ); ?>" <?php disabled( $page <= 1 ); ?>>
			<?php echo programs_asset_icon( 'page-prev', 20, 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</button>

		<?php foreach ( courses_pagination_items( $page, $num_pages ) as $item ) : ?>
			<?php if ( null === $item ) : ?>
				<span class="rwaq-programs__page rwaq-programs__page--gap" aria-hidden="true">…</span>
			<?php elseif ( $item === $page ) : ?>
				<span class="rwaq-programs__page is-current" aria-current="page"><?php echo esc_html( number_format_i18n( $item ) ); ?></span>
			<?php else : ?>
				<button type="button" class="rwaq-programs__page" data-page="<?php echo esc_attr( $item ); ?>"><?php echo esc_html( number_format_i18n( $item ) ); ?></button>
			<?php endif; ?>
		<?php endforeach; ?>

		<button type="button" class="rwaq-programs__page rwaq-programs__page--arrow" data-page="<?php echo esc_attr( $page + 1 ); ?>" aria-label="<?php echo esc_attr__( 'الصفحة التالية', 'tutor-sso' ); ?>" <?php disabled( $page >= $num_pages ); ?>>
			<?php echo programs_asset_icon( 'page-next', 20, 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</button>
	</nav>
	<?php
	return ob_get_clean();
}

/**
 * Build a detail-page URL for a program from its slug.
 *
 * @param array  $program     Raw program object from the API.
 * @param string $detail_base Path segment before the slug (default "program").
 * @return string URL, or '' when the program has no slug/key.
 */
function program_detail_url( $program, $detail_base = 'program' ) {
	$slug = isset( $program['slug'] ) ? trim( (string) $program['slug'] ) : '';

	if ( '' === $slug ) {
		// Fallback to the program key if a slug is not (yet) available.
		$slug = isset( $program['program_key'] ) ? trim( (string) $program['program_key'] ) : '';
	}

	if ( '' === $slug ) {
		return '';
	}

	// Normalize the slug to lowercase so detail URLs are consistent
	// (e.g. "Test-Program-Cert-1" -> "test-program-cert-1").
	$slug = strtolower( $slug );

	$detail_base = trim( (string) $detail_base, '/' );
	$path        = '/' . ( '' !== $detail_base ? $detail_base . '/' : '' ) . rawurlencode( $slug ) . '/';

	return home_url( $path );
}

/**
 * Format a program's start date for the card, e.g. "1 يناير 2023" (Arabic
 * month names on RTL sites).
 *
 * @param array $program Raw program object.
 * @return string Localized date, or '' when no start date.
 */
function programs_start_date_text( $program ) {
	$start = isset( $program['start_date'] ) ? trim( (string) $program['start_date'] ) : '';

	if ( '' === $start ) {
		return '';
	}

	$ts = strtotime( $start );
	if ( ! $ts ) {
		return '';
	}

	return date_i18n( 'j F Y', $ts );
}

/**
 * Render a single program card.
 *
 * Consumes organization_logo / total_courses when present (added on the LMS
 * side) and degrades gracefully when they are absent.
 *
 * @param array  $program     Raw program object.
 * @param string $detail_base Detail path segment forwarded to program_detail_url().
 * @return string HTML.
 */
function programs_render_card( $program, $detail_base ) {
	$name     = isset( $program['name'] ) ? (string) $program['name'] : '';
	$image    = isset( $program['card_image'] ) ? (string) $program['card_image'] : '';
	$featured = ! empty( $program['is_featured'] );
	$url        = program_detail_url( $program, $detail_base );
	$start_date = programs_start_date_text( $program );

	// Organization: prefer an Arabic name if the API provides one on the list.
	$org_name = '';
	foreach ( array( 'arabic_name', 'org_arabic_name', 'organization' ) as $key ) {
		if ( ! empty( $program[ $key ] ) ) {
			$org_name = (string) $program[ $key ];
			break;
		}
	}

	// Number of courses (field may be absent until added on the LMS side).
	$total_courses = null;
	if ( isset( $program['total_courses'] ) && '' !== $program['total_courses'] ) {
		$total_courses = (int) $program['total_courses'];
	}

	ob_start();
	?>
	<article class="rwaq-program-card">
		<a class="rwaq-program-card__media" href="<?php echo esc_url( $url ); ?>" tabindex="-1" aria-hidden="true">
			<?php if ( $image ) : ?>
				<img class="rwaq-program-card__image" src="<?php echo esc_url( $image ); ?>" alt="" loading="lazy" />
			<?php else : ?>
				<span class="rwaq-program-card__placeholder"><?php echo programs_icon( 'thumb' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<?php endif; ?>

			<?php echo sso_render_discount_badge( 'rwaq-program-card__discount', isset( $program['discount_percentage'] ) ? $program['discount_percentage'] : null ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</a>

		<div class="rwaq-program-card__body">
			<h3 class="rwaq-program-card__title">
				<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $name ); ?></a>
			</h3>

			<?php // The program-type badge stays off the cards (removed on purpose); the badges are the organization and "مميز". ?>
			<?php if ( '' !== $org_name || $featured ) : ?>
				<div class="rwaq-program-card__badges">
					<?php if ( '' !== $org_name ) : ?>
						<span class="rwaq-program-card__org"><?php echo esc_html( $org_name ); ?></span>
					<?php endif; ?>
					<?php if ( $featured ) : ?>
						<span class="rwaq-program-card__featured"><?php echo esc_html__( 'مميز', 'tutor-sso' ); ?></span>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php echo programs_render_card_price( $program ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>

		<?php if ( null !== $total_courses || '' !== $start_date ) : ?>
			<div class="rwaq-program-card__footer">
				<?php if ( null !== $total_courses ) : ?>
					<span class="rwaq-program-card__meta-item">
						<?php echo programs_asset_icon( 'book', 16, 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span class="rwaq-program-card__meta-text">
							<?php
							/* translators: %s: number of courses in the program. */
							echo esc_html( sprintf( __( 'يشمل %s دورات', 'tutor-sso' ), number_format_i18n( $total_courses ) ) );
							?>
						</span>
					</span>
				<?php endif; ?>

				<?php if ( '' !== $start_date ) : ?>
					<span class="rwaq-program-card__meta-item rwaq-program-card__date">
						<?php echo programs_asset_icon( 'calendar', 16, 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span class="rwaq-program-card__meta-text"><?php echo esc_html( $start_date ); ?></span>
					</span>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</article>
	<?php
	return ob_get_clean();
}

/**
 * Render the card's price line — same rule as the courses catalog (see
 * sso_render_price_html() in sso-functions.php): "مجاني" for free, otherwise
 * the WooCommerce-formatted price, sale struck-through-regular when there's a
 * genuine discount.
 *
 * @param array $program Raw program object (list endpoint; same pricing_category
 *                        / regular_price / sale_price shape as courses).
 * @return string HTML, or '' when there's no usable price to show.
 */
function programs_render_card_price( $program ) {
	if ( sso_is_enrollment_code( $program ) ) {
		return sso_render_enrollment_code_price_html( 'rwaq-program-card__price' );
	}

	if ( sso_is_part_of_subscription( $program ) ) {
		return sso_render_subscription_price_html( 'rwaq-program-card__price' );
	}

	$category = isset( $program['pricing_category'] ) ? $program['pricing_category'] : '';

	return sso_render_price_html(
		'rwaq-program-card__price',
		course_pricing_is_paid( $category ),
		isset( $program['regular_price'] ) ? $program['regular_price'] : 0,
		isset( $program['sale_price'] ) ? $program['sale_price'] : 0
	);
}

/**
 * Render a list of program cards.
 *
 * Shared by the shortcode's server-side render and the AJAX handler.
 *
 * @param array[] $programs    Program objects.
 * @param string  $detail_base Detail path segment.
 * @return string Concatenated card HTML.
 */
function programs_render_cards( $programs, $detail_base ) {
	$html = '';

	foreach ( (array) $programs as $program ) {
		$html .= programs_render_card( $program, $detail_base );
	}

	return $html;
}

/**
 * The Font Awesome "spinner" SVG used as the AJAX loader.
 *
 * @return string
 */
function programs_loader_svg() {
	return '<svg aria-hidden="true" class="e-font-icon-svg e-fas-spinner rwaq-programs__spinner" viewBox="0 0 512 512" xmlns="http://www.w3.org/2000/svg"><path d="M304 48c0 26.51-21.49 48-48 48s-48-21.49-48-48 21.49-48 48-48 48 21.49 48 48zm-48 368c-26.51 0-48 21.49-48 48s21.49 48 48 48 48-21.49 48-48-21.49-48-48-48zm208-208c-26.51 0-48 21.49-48 48s21.49 48 48 48 48-21.49 48-48-21.49-48-48-48zM96 256c0-26.51-21.49-48-48-48S0 229.49 0 256s21.49 48 48 48 48-21.49 48-48zm12.922 99.078c-26.51 0-48 21.49-48 48s21.49 48 48 48 48-21.49 48-48c0-26.509-21.491-48-48-48zm294.156 0c-26.51 0-48 21.49-48 48s21.49 48 48 48 48-21.49 48-48c0-26.509-21.49-48-48-48zM108.922 60.922c-26.51 0-48 21.49-48 48s21.49 48 48 48 48-21.49 48-48-21.491-48-48-48z"></path></svg>';
}

/**
 * Render the filter sidebar (program type, organization, featured) with counts.
 *
 * @param array  $filters Filters payload from programs_fetch_filters() (may be WP_Error).
 * @param string $uid     Unique id prefix for grouping radio inputs.
 * @return string HTML.
 */
function programs_render_sidebar( $filters, $uid ) {
	$organizations = ( is_array( $filters ) && ! empty( $filters['organizations'] ) ) ? $filters['organizations'] : array();
	// Internal organizations never appear as a filter option (see
	// sso_is_hidden_org()); their programs are excluded from the results too.
	$organizations = array_values( array_filter( $organizations, __NAMESPACE__ . '\\sso_is_not_hidden_org' ) );
	$feat_counts   = ( is_array( $filters ) && ! empty( $filters['featured'] ) ) ? $filters['featured'] : array();
	$pricing_opts  = programs_pricing_options( ( is_array( $filters ) && ! empty( $filters['pricing'] ) ) ? $filters['pricing'] : array() );
	$org_limit     = 4; // Show this many orgs before the "show more" toggle.

	ob_start();
	?>
	<aside class="rwaq-programs__sidebar">
		<div class="rwaq-programs__sidebar-head">
			<span class="rwaq-programs__sidebar-title">
				<?php echo programs_asset_icon( 'filter', 18, 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo esc_html__( 'التصفية', 'tutor-sso' ); ?>
			</span>
			<button type="button" class="rwaq-programs__clear"><?php echo esc_html__( 'مسح الكل', 'tutor-sso' ); ?></button>
		</div>

		<?php if ( ! empty( $organizations ) ) : ?>
			<div class="rwaq-programs__filter-group" data-filter="org">
				<h3 class="rwaq-programs__filter-title" role="button" tabindex="0" aria-expanded="true">
					<span><?php echo esc_html__( 'الجهة', 'tutor-sso' ); ?></span>
					<span class="rwaq-programs__filter-chevron" aria-hidden="true"><?php echo programs_asset_icon( 'group-chevron', 16, 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				</h3>
				<div class="rwaq-programs__filter-options">
					<?php
					$index = 0;
					foreach ( $organizations as $org ) :
						$value = programs_org_value( $org );
						$label = programs_org_label( $org );
						if ( '' === $value || '' === $label ) {
							continue;
						}
						$overflow = $index >= $org_limit;
						?>
						<label class="rwaq-programs__filter-option<?php echo $overflow ? ' rwaq-programs__filter-option--overflow' : ''; ?>"<?php echo $overflow ? ' hidden' : ''; ?>>
							<input type="checkbox" class="rwaq-programs__filter-input" value="<?php echo esc_attr( $value ); ?>" />
							<span class="rwaq-programs__filter-box" aria-hidden="true"><?php echo programs_asset_icon( 'check', 14, 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span class="rwaq-programs__filter-label"><?php echo esc_html( $label ); ?></span>
							<?php echo programs_count_badge( isset( $org['total_programs'] ) ? (int) $org['total_programs'] : null ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</label>
						<?php
						$index++;
					endforeach;

					$hidden = count( $organizations ) - $org_limit;
					?>
				</div>
				<?php if ( $hidden > 0 ) : ?>
					<button type="button" class="rwaq-programs__show-more" aria-expanded="false" data-more-text="<?php echo esc_attr( sprintf( /* translators: %s: number of hidden organizations. */ __( 'عرض %s المزيد', 'tutor-sso' ), number_format_i18n( $hidden ) ) ); ?>">
						<?php
						/* translators: %s: number of hidden organizations. */
						echo esc_html( sprintf( __( 'عرض %s المزيد', 'tutor-sso' ), number_format_i18n( $hidden ) ) );
						?>
					</button>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div class="rwaq-programs__filter-group" data-filter="featured">
			<h3 class="rwaq-programs__filter-title" role="button" tabindex="0" aria-expanded="true">
				<span><?php echo esc_html__( 'مميز', 'tutor-sso' ); ?></span>
				<span class="rwaq-programs__filter-chevron" aria-hidden="true"><?php echo programs_asset_icon( 'group-chevron', 16, 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			</h3>
			<div class="rwaq-programs__filter-options">
				<?php foreach ( programs_featured_options() as $value => $opt ) : ?>
					<label class="rwaq-programs__filter-option">
						<input type="radio" class="rwaq-programs__filter-input" name="<?php echo esc_attr( $uid ); ?>-featured" value="<?php echo esc_attr( $value ); ?>" />
						<span class="rwaq-programs__filter-box" aria-hidden="true"><?php echo programs_asset_icon( 'check', 14, 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="rwaq-programs__filter-label"><?php echo esc_html( $opt['label'] ); ?></span>
						<?php echo programs_count_badge( programs_lookup_count( $feat_counts, 'label', $opt['api_label'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</label>
				<?php endforeach; ?>
			</div>
		</div>

		<?php if ( ! empty( $pricing_opts ) ) : ?>
			<div class="rwaq-programs__filter-group" data-filter="pricing">
				<h3 class="rwaq-programs__filter-title" role="button" tabindex="0" aria-expanded="true">
					<span><?php echo esc_html__( 'السعر', 'tutor-sso' ); ?></span>
					<span class="rwaq-programs__filter-chevron" aria-hidden="true"><?php echo programs_asset_icon( 'group-chevron', 16, 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				</h3>
				<div class="rwaq-programs__filter-options">
					<?php foreach ( $pricing_opts as $opt ) : ?>
						<label class="rwaq-programs__filter-option">
							<input type="checkbox" class="rwaq-programs__filter-input" value="<?php echo esc_attr( $opt['value'] ); ?>" />
							<span class="rwaq-programs__filter-box" aria-hidden="true"><?php echo programs_asset_icon( 'check', 14, 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<span class="rwaq-programs__filter-label"><?php echo esc_html( $opt['label'] ); ?></span>
							<?php echo programs_count_badge( $opt['count'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</label>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>
	</aside>
	<?php
	return ob_get_clean();
}

/**
 * Shortcode: [rwaq_programs per_page="6" columns="3" detail_base="program" title="" subtitle=""].
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function programs_catalog_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			// Default to the site-wide "Programs per page" setting; an explicit
			// per_page="…" attribute still overrides it per instance.
			'per_page'    => programs_default_per_page(),
			'columns'     => 3,
			'detail_base' => 'program',
			'title'       => __( 'البرامج', 'tutor-sso' ),
			'subtitle'    => __( 'استكشف برامج الشهادات والتخصصات والدورات الاحترافية من أفضل الجهات التعليمية', 'tutor-sso' ),
		),
		$atts,
		'rwaq_programs'
	);

	$per_page    = max( 1, (int) $atts['per_page'] );
	$columns     = max( 1, (int) $atts['columns'] );
	$detail_base = (string) $atts['detail_base'];
	$title       = (string) $atts['title'];
	$subtitle    = (string) $atts['subtitle'];
	$uid         = wp_unique_id( 'rwaq-programs-' );

	programs_enqueue_assets();

	// Server-render the first page with the default sort (SEO + no-JS baseline).
	$data    = programs_fetch_public( 1, $per_page, array( 'ordering' => programs_default_sort() ) );
	$filters = programs_fetch_filters();

	if ( is_wp_error( $data ) ) {
		return '<div class="rwaq-programs rwaq-programs--error">' . esc_html( $data->get_error_message() ) . '</div>';
	}

	$programs  = $data['results'];
	$total     = isset( $data['pagination']['count'] ) ? (int) $data['pagination']['count'] : count( $programs );
	$num_pages = $total > 0 ? (int) ceil( $total / $per_page ) : 0;

	ob_start();
	?>
	<div
		class="rwaq-programs rwaq-programs--catalog"
		data-per-page="<?php echo esc_attr( $per_page ); ?>"
		data-columns="<?php echo esc_attr( $columns ); ?>"
		data-detail-base="<?php echo esc_attr( $detail_base ); ?>"
		data-default-sort="<?php echo esc_attr( programs_default_sort() ); ?>"
		data-page="1"
	>
		<div class="rwaq-programs__overlay" hidden>
			<?php echo programs_loader_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>

		<div class="rwaq-programs__header">
			<?php if ( '' !== $title || '' !== $subtitle ) : ?>
				<div class="rwaq-programs__heading">
					<?php if ( '' !== $title ) : ?>
						<h2 class="rwaq-programs__title"><?php echo esc_html( $title ); ?></h2>
					<?php endif; ?>
					<?php if ( '' !== $subtitle ) : ?>
						<p class="rwaq-programs__subtitle"><?php echo esc_html( $subtitle ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="rwaq-programs__searchbar" role="search">
				<span class="rwaq-programs__search-icon" aria-hidden="true"><?php echo programs_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<label class="screen-reader-text" for="<?php echo esc_attr( $uid ); ?>-search"><?php echo esc_html__( 'ابحث في البرامج', 'tutor-sso' ); ?></label>
				<input
					type="search"
					id="<?php echo esc_attr( $uid ); ?>-search"
					class="rwaq-programs__search-input"
					placeholder="<?php echo esc_attr__( 'ابحث عن برنامج…', 'tutor-sso' ); ?>"
					autocomplete="off"
				/>
			</div>
		</div>

		<div class="rwaq-programs__layout">
			<?php echo programs_render_sidebar( $filters, $uid ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

			<div class="rwaq-programs__main">
				<div class="rwaq-programs__chips" aria-live="polite"></div>

				<div class="rwaq-programs__controls">
					<div class="rwaq-programs__result-count" data-result-count>
						<?php
						/* translators: %s: number of programs found. */
						echo esc_html( sprintf( __( 'تم العثور على %s برنامجًا', 'tutor-sso' ), number_format_i18n( $total ) ) );
						?>
					</div>

					<?php
					$sort_options  = programs_sort_options();
					$default_sort  = programs_default_sort();
					$default_label = isset( $sort_options[ $default_sort ] ) ? $sort_options[ $default_sort ] : '';
					?>
					<div class="rwaq-programs__sort">
						<label class="screen-reader-text" for="<?php echo esc_attr( $uid ); ?>-sort"><?php echo esc_html__( 'ترتيب البرامج', 'tutor-sso' ); ?></label>
						<select id="<?php echo esc_attr( $uid ); ?>-sort" class="rwaq-programs__sort-select">
							<?php foreach ( $sort_options as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $default_sort ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<button type="button" class="rwaq-programs__sort-trigger" aria-haspopup="listbox" aria-expanded="false">
							<span class="rwaq-programs__sort-caption"><?php echo esc_html__( 'الترتيب حسب', 'tutor-sso' ); ?></span>
							<span class="rwaq-programs__sort-value"><?php echo esc_html( $default_label ); ?></span>
							<span class="rwaq-programs__sort-chevron" aria-hidden="true"><?php echo programs_asset_icon( 'sort-chevron', 16, 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</button>
						<div class="rwaq-programs__sort-menu" role="listbox"></div>
					</div>
				</div>

				<div class="rwaq-programs__grid" style="--rwaq-programs-columns: <?php echo esc_attr( $columns ); ?>;" aria-live="polite" aria-busy="false">
					<?php echo programs_render_cards( $programs, $detail_base ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>

				<div class="rwaq-programs__status" role="status"><?php echo empty( $programs ) ? esc_html__( 'لا توجد برامج مطابقة.', 'tutor-sso' ) : ''; ?></div>

				<div class="rwaq-programs__pagination-wrap">
					<?php echo programs_render_pagination( 1, $num_pages ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</div>
		</div>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'rwaq_programs', __NAMESPACE__ . '\\programs_catalog_shortcode' );
