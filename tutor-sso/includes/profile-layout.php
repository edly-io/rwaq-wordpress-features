<?php
/**
 * Shared profile layout for the partner and instructor detail pages (Figma
 * "Partner Profile" 5939:3242 and "Instructor Profile" 5939:3658).
 *
 * Both pages are the same shape: a breadcrumb on a light-blue band, then one
 * white card holding the profile (text beside a ringed logo / photo, and a row
 * of stats), with the card's lower half a light-blue panel of card sections
 * (heading + count pill, a four-column grid, an optional "show all" button).
 *
 * The pages keep their own data and wording; this file only renders the shared
 * pieces, and assets/css/profile.css + assets/js/profile.js style and drive them.
 *
 * @package tutor-sso
 */

namespace TutorSSO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the shared profile stylesheet and script; the pages enqueue them.
 */
function profile_register_assets() {
	wp_register_style(
		'tutor-sso-profile',
		TUTOR_SSO_URL . 'assets/css/profile.css',
		array( 'tutor-sso-programs-font' ),
		TUTOR_SSO_VERSION
	);

	// "Show all" reveals and the biography's "read more". Vanilla JS.
	wp_register_script(
		'tutor-sso-profile',
		TUTOR_SSO_URL . 'assets/js/profile.js',
		array(),
		TUTOR_SSO_VERSION,
		true
	);
}
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\profile_register_assets' );

/**
 * Enqueue the profile assets, plus both catalog stylesheets: the sections render
 * the catalogs' own course and program cards.
 */
function profile_enqueue_assets() {
	wp_enqueue_style( 'tutor-sso-profile' );
	wp_enqueue_script( 'tutor-sso-profile' );
	wp_enqueue_style( 'tutor-sso-courses' );
	wp_enqueue_style( 'tutor-sso-programs' );
}

/**
 * URL of a bundled profile asset.
 *
 * @param string $file File name inside assets/images/profile/.
 * @return string
 */
function profile_asset( $file ) {
	return TUTOR_SSO_URL . 'assets/images/profile/' . $file;
}

/**
 * Render the breadcrumb: the listing, then the current name.
 *
 * @param string $archive_url   Listing URL, or '' to print the label unlinked.
 * @param string $archive_label Listing label.
 * @param string $current       Current page name.
 * @return string HTML.
 */
function profile_render_breadcrumb( $archive_url, $archive_label, $current ) {
	$chevron = '<img src="' . esc_url( TUTOR_SSO_URL . 'assets/images/course/crumb-chevron.svg' ) . '" width="16" height="16" alt="" />';

	ob_start();
	?>
	<nav class="rwaq-profile__breadcrumb" aria-label="<?php echo esc_attr__( 'مسار التنقل', 'tutor-sso' ); ?>">
		<?php if ( '' !== $archive_url ) : ?>
			<a class="rwaq-profile__crumb" href="<?php echo esc_url( $archive_url ); ?>"><?php echo esc_html( $archive_label ); ?></a>
		<?php else : ?>
			<span class="rwaq-profile__crumb"><?php echo esc_html( $archive_label ); ?></span>
		<?php endif; ?>

		<?php if ( '' !== $current ) : ?>
			<span class="rwaq-profile__crumb-sep" aria-hidden="true"><?php echo $chevron; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			<span class="rwaq-profile__crumb rwaq-profile__crumb--current" aria-current="page"><?php echo esc_html( $current ); ?></span>
		<?php endif; ?>
	</nav>
	<?php
	return ob_get_clean();
}

/**
 * Render the stats row: each cell a number over its noun, beside an icon tile,
 * with thin dividers between cells.
 *
 * @param array[] $stats Rows of key (courses|programs|users|joined), value, caption.
 * @return string HTML, or '' when there is nothing to show.
 */
function profile_render_stats( $stats ) {
	$icons = array(
		'courses'  => 'stat-courses.svg',
		'programs' => 'stat-programs.svg',
		'users'    => 'stat-users.svg',
		'joined'   => 'stat-joined.svg',
	);

	$cells = array();

	foreach ( (array) $stats as $stat ) {
		$value   = isset( $stat['value'] ) ? (string) $stat['value'] : '';
		$caption = isset( $stat['caption'] ) ? (string) $stat['caption'] : '';

		// A filter may still hand back the older one-line shape.
		if ( '' === $value && isset( $stat['label'] ) ) {
			$caption = (string) $stat['label'];
		}

		if ( '' === $value && '' === $caption ) {
			continue;
		}

		$key  = isset( $stat['key'] ) ? (string) $stat['key'] : '';
		$icon = isset( $icons[ $key ] ) ? $icons[ $key ] : '';

		ob_start();
		?>
		<div class="rwaq-profile__stat">
			<?php if ( '' !== $icon ) : ?>
				<span class="rwaq-profile__stat-icon" aria-hidden="true">
					<img src="<?php echo esc_url( profile_asset( $icon ) ); ?>" width="22" height="22" alt="" />
				</span>
			<?php endif; ?>
			<span class="rwaq-profile__stat-text">
				<?php if ( '' !== $value ) : ?>
					<span class="rwaq-profile__stat-value"><?php echo esc_html( $value ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $caption ) : ?>
					<span class="rwaq-profile__stat-caption"><?php echo esc_html( $caption ); ?></span>
				<?php endif; ?>
			</span>
		</div>
		<?php
		$cells[] = ob_get_clean();
	}

	if ( empty( $cells ) ) {
		return '';
	}

	$divider = '<span class="rwaq-profile__stats-divider" aria-hidden="true"></span>';

	return '<hr class="rwaq-profile__divider" />'
		. '<div class="rwaq-profile__stats">' . implode( $divider, $cells ) . '</div>';
}

/**
 * Render one card for a section grid.
 *
 * @param array  $item Row.
 * @param string $kind 'courses' | 'programs' | 'instructors'.
 * @return string HTML.
 */
function profile_render_card( $item, $kind ) {
	if ( 'programs' === $kind ) {
		// 'program' is the programs module's own default detail base (see
		// program_detail_url()).
		return programs_render_card( $item, 'program' );
	}

	if ( 'courses' === $kind ) {
		return courses_render_card( $item );
	}

	return profile_render_person_card( $item );
}

/**
 * Render one instructor card: a full-width photo above the name and a
 * "N مساق · N طالب" line.
 *
 * @param array $person Row with name, image, url, counts{courses,learners}.
 * @return string HTML.
 */
function profile_render_person_card( $person ) {
	if ( ! is_array( $person ) ) {
		return '';
	}

	$name   = isset( $person['name'] ) ? (string) $person['name'] : '';
	$image  = isset( $person['image'] ) ? (string) $person['image'] : '';
	$url    = isset( $person['url'] ) ? (string) $person['url'] : '';
	$counts = isset( $person['counts'] ) ? (array) $person['counts'] : array();

	$meta = array(
		sso_arabic_count( isset( $counts['courses'] ) ? (int) $counts['courses'] : 0, 'masaq' ),
		sso_arabic_count( isset( $counts['learners'] ) ? (int) $counts['learners'] : 0, 'learner' ),
	);

	// `image` is often null on the LMS, and present ones are presigned links
	// that expire — the shared author avatar stands in for both.
	$fallback = TUTOR_SSO_URL . 'assets/images/avatar-fallback-author.svg';
	$src      = '' !== $image ? $image : $fallback;

	$tag   = '' !== $url ? 'a' : 'div';
	$attrs = '' !== $url ? ' href="' . esc_url( $url ) . '"' : '';

	ob_start();
	?>
	<<?php echo $tag . $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> class="rwaq-profile-person">
		<span class="rwaq-profile-person__media">
			<img
				class="rwaq-profile-person__image<?php echo '' !== $image ? '' : ' rwaq-profile-person__image--fallback'; ?>"
				src="<?php echo esc_url( $src ); ?>"
				alt="<?php echo esc_attr( $name ); ?>"
				loading="lazy"
				decoding="async"
				onerror="this.onerror=null;this.src='<?php echo esc_url( $fallback ); ?>';this.classList.add('rwaq-profile-person__image--fallback');"
			/>
		</span>
		<span class="rwaq-profile-person__body">
			<?php if ( '' !== $name ) : ?>
				<span class="rwaq-profile-person__name"><?php echo esc_html( $name ); ?></span>
			<?php endif; ?>
			<span class="rwaq-profile-person__meta"><?php echo esc_html( implode( '  ·  ', $meta ) ); ?></span>
		</span>
	</<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php
	return ob_get_clean();
}

/**
 * Render one card section: heading + count pill, the grid, and a "show all"
 * button when rows are held back.
 *
 * Every row is printed; those past $step carry `is-hidden` and profile.js
 * reveals them, so the whole list is in the HTML with no request.
 *
 * @param string  $heading    Section heading.
 * @param array[] $items      Rows. An empty set renders nothing.
 * @param string  $kind       'courses' | 'programs' | 'instructors'.
 * @param int     $total      Count for the pill; defaults to the row count.
 * @param int     $step       Rows shown before "show all"; 0 shows every row.
 * @param string  $more_label "Show all" button label.
 * @return string HTML.
 */
function profile_render_section( $heading, $items, $kind, $total = 0, $step = 0, $more_label = '' ) {
	$items = array_values( array_filter( (array) $items, 'is_array' ) );
	$count = count( $items );

	if ( 0 === $count ) {
		return '';
	}

	$total = (int) $total > 0 ? (int) $total : $count;
	$step  = (int) $step > 0 ? (int) $step : $count;

	// The catalog cards read their --rwaq-* colours from their catalog's root
	// class, so the grid carries it.
	$grid_class = 'rwaq-profile__grid';
	if ( 'courses' === $kind ) {
		$grid_class .= ' rwaq-courses';
	} elseif ( 'programs' === $kind ) {
		$grid_class .= ' rwaq-programs';
	}

	ob_start();
	?>
	<section class="rwaq-profile__section" data-profile-section>
		<div class="rwaq-profile__section-head">
			<h2 class="rwaq-profile__section-title"><?php echo esc_html( $heading ); ?></h2>
			<span class="rwaq-profile__count-pill"><?php echo esc_html( number_format_i18n( $total ) ); ?></span>
		</div>

		<div class="<?php echo esc_attr( $grid_class ); ?>">
			<?php foreach ( $items as $index => $item ) : ?>
				<div class="rwaq-profile__cell<?php echo $index >= $step ? ' is-hidden' : ''; ?>">
					<?php echo profile_render_card( $item, $kind ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			<?php endforeach; ?>
		</div>

		<?php if ( $count > $step && '' !== $more_label ) : ?>
			<div class="rwaq-profile__section-foot">
				<button type="button" class="rwaq-profile__more" data-profile-more><?php echo esc_html( $more_label ); ?></button>
			</div>
		<?php endif; ?>
	</section>
	<?php
	return ob_get_clean();
}

/**
 * Render the "more information soon" card, for a profile with no sections.
 *
 * @return string HTML.
 */
function profile_render_empty() {
	ob_start();
	?>
	<div class="rwaq-profile__blank">
		<p class="rwaq-profile__blank-title"><?php echo esc_html__( 'مزيد من المعلومات قريبًا', 'tutor-sso' ); ?></p>
		<p class="rwaq-profile__blank-note"><?php echo esc_html__( 'سيتم تحديث هذا القسم بالتفاصيل ذات الصلة قريبًا', 'tutor-sso' ); ?></p>
	</div>
	<?php
	return ob_get_clean();
}
