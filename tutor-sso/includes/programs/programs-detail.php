<?php

/**
 * Program detail: public detail API client + single-program shortcode.
 *
 * Companion to the catalog (see programs-client.php / programs-shortcode.php).
 * The catalog cards link to a single-program page (the `program` CPT); this
 * shortcode is placed on that page, reads the program key stored on the post
 * (ACF `program_key`, e.g. "program-v1:Rwaq+MASTERS+2026") and fetches that
 * program's full detail from the LMS public API:
 *
 *   GET /rwaq/api/programs/public/{program_key}
 *
 * Usage:
 *   [rwaq_program_detail]                                   key from current post
 *   [rwaq_program_detail program_id="program-v1:Rwaq+MASTERS+2026"]   explicit
 *   [rwaq_program_detail field="program_key"]               custom meta/ACF field
 *
 * The endpoint is public (no auth), reuses the catalog's base-URL setting and
 * transient cache, and — like the catalog — does not forward any edX cookies.
 *
 * @package tutor-sso
 */

namespace TutorSSO;

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Fetch a single published program's detail from the LMS public API.
 *
 * Program keys are opaque edX-style keys (they contain "+" and ":") and are
 * used literally in the URL path, so — unlike query params — we do NOT
 * url-encode them. Reuses the catalog base URL, endpoint and cache TTL from
 * programs-client.php. Response is short-lived-cached in a transient.
 *
 * @param string $program_key Program key, e.g. "program-v1:Rwaq+MASTERS+2026".
 * @return array|\WP_Error Raw program detail object, or WP_Error on failure /
 *                         when the program is not found.
 */
function programs_fetch_detail($program_key)
{
	$base = programs_lms_base_url();

	if (empty($base)) {
		return new \WP_Error('tutor_sso_no_base', __('LMS Base URL is not configured.', 'tutor-sso'));
	}

	$program_key = trim((string) $program_key);

	if ('' === $program_key) {
		return new \WP_Error('tutor_sso_no_program_key', __('No program identifier was provided.', 'tutor-sso'));
	}

	$url = $base . PROGRAMS_PUBLIC_ENDPOINT . $program_key;

	$cache_key = 'tutor_sso_program_' . md5($url);
	$cached    = get_transient($cache_key);

	if (false !== $cached) {
		return $cached;
	}

	$response = wp_remote_get(
		$url,
		array(
			'timeout'   => 20,
			'sslverify' => apply_filters('tutor_sso_ssl_verify', true),
			'headers'   => array(
				'Accept' => 'application/json',
			),
		)
	);

	if (is_wp_error($response)) {
		return $response;
	}

	$status = (int) wp_remote_retrieve_response_code($response);

	if (404 === $status) {
		return new \WP_Error(
			'tutor_sso_program_not_found',
			__('Program not found.', 'tutor-sso')
		);
	}

	$body = json_decode(wp_remote_retrieve_body($response), true);

	if ($status < 200 || $status >= 300 || ! is_array($body)) {
		if (defined('WP_DEBUG') && WP_DEBUG) {
			error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				sprintf('[tutor-sso] program detail %s -> HTTP %d', $url, $status)
			);
		}

		return new \WP_Error(
			'tutor_sso_program_failed',
			__('Could not load the program from the LMS.', 'tutor-sso')
		);
	}

	set_transient($cache_key, $body, apply_filters('tutor_sso_programs_cache_ttl', PROGRAMS_CACHE_TTL));

	return $body;
}

/**
 * Resolve the program key to fetch: an explicit shortcode attribute wins,
 * otherwise the configured field is read from the current post (ACF first,
 * then post meta).
 *
 * @param array $atts Parsed shortcode attributes ({ program_id, field }).
 * @return string Program key, or '' when none can be determined.
 */
function program_detail_resolve_key($atts)
{
	$explicit = isset($atts['program_id']) ? trim((string) $atts['program_id']) : '';
	if ('' !== $explicit) {
		return $explicit;
	}

	$post_id = get_the_ID();
	if (! $post_id) {
		return '';
	}

	$field = ! empty($atts['field']) ? (string) $atts['field'] : 'program_key';

	if (function_exists('get_field')) {
		$value = get_field($field, $post_id);
		if (! empty($value)) {
			return trim((string) $value);
		}
	}

	return trim((string) get_post_meta($post_id, $field, true));
}

/**
 * Read the first non-empty scalar value among a list of candidate keys.
 *
 * @param array    $data Source object.
 * @param string[] $keys Candidate keys, in priority order.
 * @return string First non-empty value found, or ''.
 */
function program_detail_value($data, $keys)
{
	foreach ((array) $keys as $key) {
		if (isset($data[$key]) && ! is_array($data[$key]) && '' !== (string) $data[$key]) {
			return (string) $data[$key];
		}
	}

	return '';
}

/**
 * Absolutize an LMS asset path. Course image URLs come back as edX-relative
 * paths (e.g. "/asset-v1:Rwaq+013+2026+type@asset+block@medium.png"), so we
 * prepend the LMS base URL. Already-absolute URLs are returned unchanged.
 *
 * @param string $path Asset path or URL.
 * @return string Absolute URL, or '' when empty.
 */
function program_detail_asset_url($path)
{
	$path = trim((string) $path);

	if ('' === $path) {
		return '';
	}

	if (preg_match('#^https?://#i', $path)) {
		return $path;
	}

	return programs_lms_base_url() . '/' . ltrim($path, '/');
}

/**
 * Build a course's detail URL. Defaults to the LMS course "about" page derived
 * from the course key; override via the `tutor_sso_program_course_url` filter.
 *
 * @param string $course_key Course key (e.g. "course-v1:Rwaq+013+2026").
 * @return string URL, or '' when no key / base URL.
 */
function program_detail_course_url($course_key)
{
	$course_key = trim((string) $course_key);
	$base       = programs_lms_base_url();

	$url = ('' !== $course_key && '' !== $base) ? $base . '/courses/' . $course_key . '/about' : '';

	/**
	 * Filter the per-course detail URL shown on the program detail page.
	 *
	 * @param string $url        Default URL (LMS about page), or ''.
	 * @param string $course_key The course key.
	 */
	return (string) apply_filters('tutor_sso_program_course_url', $url, $course_key);
}

/**
 * Convert a YouTube watch/share/short URL into a privacy-friendly embed URL.
 *
 * Accepts the common forms — watch?v=ID, youtu.be/ID, /embed/ID, /shorts/ID —
 * and returns an nocookie embed URL. Returns '' when no 11-char video id can be
 * extracted, so callers can treat "no video" and "unrecognized URL" alike.
 *
 * @param string $url Raw video URL from the API (intro_video_url).
 * @return string Embed URL, or '' when not a recognizable YouTube link.
 */
function program_detail_youtube_embed($url)
{
	$url = trim((string) $url);

	if ('' === $url) {
		return '';
	}

	$id = '';
	if (preg_match('#(?:youtu\.be/|youtube\.com/(?:embed/|shorts/|watch\?(?:.*&)?v=))([A-Za-z0-9_-]{11})#', $url, $m)) {
		$id = $m[1];
	}

	return '' !== $id ? 'https://www.youtube-nocookie.com/embed/' . $id : '';
}

/**
 * Render one course as a row in the program's course list.
 *
 * @param array $course One entry from the program's `courses` array.
 * @param int   $number 1-based position, shown in the number circle.
 * @return string HTML, or '' when the course has no display name.
 */
function program_detail_render_course($course, $number)
{
	if (! is_array($course)) {
		return '';
	}

	$title = program_detail_value($course, array('display_name', 'name', 'title'));

	if ('' === $title) {
		return '';
	}

	$sections = isset($course['num_sections']) && '' !== $course['num_sections'] ? (int) $course['num_sections'] : null;
	$url      = program_detail_course_url(program_detail_value($course, array('course_key')));

	ob_start();
?>
	<li class="rwaq-pd__course">
		<span class="rwaq-pd__course-number"><?php echo esc_html(number_format_i18n($number)); ?></span>
		<div class="rwaq-pd__course-info">
			<div class="rwaq-pd__course-title"><?php echo esc_html($title); ?></div>
			<?php if (null !== $sections) : ?>
				<div class="rwaq-pd__course-sub"><?php echo esc_html(sso_arabic_count($sections, 'lesson')); ?></div>
			<?php endif; ?>
		</div>
		<?php if ('' !== $url) : ?>
			<a class="rwaq-pd__course-link" href="<?php echo esc_url($url); ?>"><?php echo esc_html__('عرض التفاصيل', 'tutor-sso'); ?></a>
		<?php endif; ?>
	</li>
<?php
	return ob_get_clean();
}

/**
 * Build the learner "go to program" URL from the program's UUID.
 *
 * The LMS program dashboard is keyed by the program UUID (not the program key),
 * e.g. {base}/dashboard/programs/24cd8022-0a6f-4a55-9308-41027d9bf9b4. Returns
 * '' when the payload carries no UUID.
 *
 * @param array $program Program detail object.
 * @return string URL, or '' when no UUID / base URL.
 */
function program_detail_program_url($program)
{
	$uuid = program_detail_value($program, array('uuid'));
	$base = programs_lms_base_url();

	$url = ('' !== $uuid && '' !== $base) ? $base . '/dashboard/programs/' . rawurlencode($uuid) : '';

	/**
	 * Filter the learner "go to program" URL shown once enrolled.
	 *
	 * @param string $url     Default dashboard URL, or ''.
	 * @param array  $program Program detail object.
	 * @param string $uuid    Program UUID.
	 */
	return (string) apply_filters('tutor_sso_program_url', $url, $program, $uuid);
}

/**
 * The current user's enrollment state for a program, asked once per render.
 *
 * @param string $program_key Program key.
 * @return array{enrolled:bool,has_paid_access:bool,enrollment_code_access:bool,subscription_ends_at:string}
 */
function program_detail_status($program_key)
{
	static $cache = array();

	$none = array(
		'enrolled'               => false,
		'has_paid_access'        => false,
		'enrollment_code_access' => false,
		'subscription_ends_at'   => '',
	);

	if (! is_user_logged_in()) {
		return $none;
	}

	if (! isset($cache[$program_key])) {
		$status = program_enroll_status($program_key);

		// WP_Error (LMS unreachable) counts as neither.
		$cache[$program_key] = is_wp_error($status) ? $none : $status;
	}

	return $cache[$program_key];
}

/**
 * Render the sidebar call to action.
 *
 * Order matters, each step outranking the ones below it:
 *
 *   enrolled    already in the program — send them to it
 *   enrollment_code  enroll once a code covers it (enrollment_code_access);
 *                    otherwise enroll opens the code form
 *   has_paid_access  bought it, or a live subscription covers it, so enrolling
 *                    is free even after unenrolling
 *   paid        sell it
 *   otherwise   free program — enroll
 *
 * @param int    $post_id     Program post ID (0 when unknown).
 * @param string $program_key Program key.
 * @param string $program_url Learner program URL, shown once enrolled.
 * @param bool   $paid        Whether the LMS sells this program.
 * @param bool   $part_of_subscription Whether a subscription plan unlocks it.
 * @param bool   $enrollment_code      Whether joining needs an enrollment code.
 * @return string HTML.
 */
function program_detail_call_to_action($post_id, $program_key, $program_url = '', $paid = false, $part_of_subscription = false, $enrollment_code = false)
{
	$post_id = (int) $post_id;

	// Enrollment-code program: free, but the first join needs a code. Once the
	// learner has used a code that covers it — this program's own, or its
	// organization's — enrollment_code_access is true and enroll is ordinary.
	if ($enrollment_code) {
		// Guests get the usual login button, which brings them back here.
		if (! is_user_logged_in()) {
			return program_detail_enroll_button($program_key, $program_url);
		}

		$status = program_detail_status($program_key);

		return program_detail_enroll_button(
			$program_key,
			$program_url,
			// Paid for, or a code already covers it: an ordinary enroll.
			! $status['enrolled'] && empty($status['has_paid_access']) && empty($status['enrollment_code_access']),
			$status['enrolled']
		);
	}

	// Subscription content: there is no product to buy. A subscriber (or anyone
	// already enrolled) joins as usual; anyone else is pointed at the plans —
	// rather than the nothing a "paid" program with no product would render.
	if ($part_of_subscription) {
		$status = program_detail_status($program_key);

		if ($status['enrolled'] || $status['has_paid_access']) {
			return program_detail_enroll_button($program_key, $program_url);
		}

		return course_render_subscription_notice(
			__('هذا البرنامج ضمن باقة الاشتراك، ويمكنك الوصول إليه عند الاشتراك.', 'tutor-sso')
		);
	}

	// Free program: unchanged behaviour.
	if (! $paid) {
		return program_detail_enroll_button($program_key, $program_url);
	}

	$status = program_detail_status($program_key);

	// Enrolled, or already bought it: enroll rather than sell it twice.
	if ($status['enrolled'] || $status['has_paid_access']) {
		return program_detail_enroll_button($program_key, $program_url);
	}

	// The price has its own panel above the button now.
	$buy = array('price_html' => '');

	$product_id = $post_id ? program_product_buyable($post_id) : 0;

	// Guests log in first: the order's enrollment needs a WordPress user.
	if ($product_id && ! is_user_logged_in()) {
		return course_render_buy_login_button($product_id, $buy);
	}

	if (! $product_id) {
		if (defined('WP_DEBUG') && WP_DEBUG) {
			error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				sprintf('[tutor-sso] program %d is paid but has no buyable product; no call to action rendered', $post_id)
			);
		}

		return '';
	}

	return program_detail_render_buy_button($product_id, $buy);
}

/**
 * Render the buy button for a paid program. Reuses the course buy button's
 * classes and price block so both cards look the same.
 *
 * @param int $product_id Product to add to the cart.
 * @return string HTML, or '' when there is nowhere to send the buyer.
 */
function program_detail_render_buy_button($product_id, $args = array())
{
	$url = program_product_add_to_cart_url($product_id);

	if ('' === $url) {
		return '';
	}

	return sprintf(
		'<div class="tutor-sso-enroll-wrap tutor-sso-enroll-wrap--buy">%3$s<a class="tutor-sso-enroll-btn tutor-sso-enroll-btn--buy" href="%1$s" data-product-id="%4$d">%2$s</a></div>',
		esc_url($url),
		esc_html__('اشترِ الآن', 'tutor-sso'),
		isset($args['price_html']) ? (string) $args['price_html'] : course_product_price_html($product_id),
		(int) $product_id
	);
}

/**
 * Render the sidebar enrollment button for a program.
 *
 * Follows the course enroll button (render_enroll_button()): a logged-out
 * variant routes through the SSO login; once enrolled it shows a "go to
 * program" link alongside the unenroll button. State is toggled client-side via
 * assets/js/program-enroll.js (see program-enrollment-ajax.php). Reuses the
 * design's `.rwaq-pd__enroll` styling.
 *
 * @param string $program_key Program key (program-v1:Org+Program+Run).
 * @param string $program_url   Learner program URL, shown once enrolled (optional).
 * @param bool   $code_required Enroll opens the enrollment-code form instead
 *                              (enrollment-code.php).
 * @param bool   $enrolled      Known enrollment state, to skip a status call;
 *                              null asks the LMS.
 * @return string HTML, or '' when no key is available.
 */
function program_detail_enroll_button($program_key, $program_url = '', $code_required = false, $enrolled = null)
{
	$program_key = trim((string) $program_key);

	if ('' === $program_key) {
		return '';
	}

	$enroll_label   = __('سجّل الآن', 'tutor-sso');
	$unenroll_label = __('إلغاء التسجيل', 'tutor-sso');
	$goto_label     = __('اذهب إلى البرنامج', 'tutor-sso');
	$program_url    = trim((string) $program_url);

	// Logged-out: route through the SSO login flow, returning to this page.
	if (! is_user_logged_in()) {
		$login_url = function_exists('tutor_sso_get_login_url')
			? tutor_sso_get_login_url()
			: wp_login_url(get_permalink() ? get_permalink() : home_url());

		return sprintf(
			'<div class="rwaq-pd__enroll-wrap"><a class="rwaq-pd__enroll rwaq-pd__enroll--login" href="%1$s">%2$s</a></div>',
			esc_url($login_url),
			esc_html($enroll_label)
		);
	}

	// Load enroll assets only when a real (logged-in) button is rendered.
	if (function_exists('tutor_sso_program_enroll_enqueue_assets')) {
		tutor_sso_program_enroll_enqueue_assets();
	}

	if (null !== $enrolled) {
		$is_enrolled = (bool) $enrolled;
	} else {
		$status      = program_is_enrolled($program_key);
		$is_enrolled = (true === $status); // WP_Error → treat as not enrolled.
	}

	ob_start();
?>
	<div
		class="rwaq-pd__enroll-wrap"
		data-program-id="<?php echo esc_attr($program_key); ?>"
		data-program-url="<?php echo esc_url($program_url); ?>"
		data-enroll-label="<?php echo esc_attr($enroll_label); ?>"
		data-unenroll-label="<?php echo esc_attr($unenroll_label); ?>"
		data-goto-label="<?php echo esc_attr($goto_label); ?>">
		<?php if ($is_enrolled) : ?>
			<?php if ('' !== $program_url) : ?>
				<a class="rwaq-pd__enroll rwaq-pd__enroll--goto" href="<?php echo esc_url($program_url); ?>"><?php echo esc_html($goto_label); ?></a>
			<?php endif; ?>
			<button type="button" class="rwaq-pd__enroll rwaq-pd__enroll--unenroll rwaq-program-unenroll"><?php echo esc_html($unenroll_label); ?></button>
		<?php elseif ($code_required) : ?>
			<?php echo enrollment_code_button('program', $program_key, 'rwaq-pd__enroll', $enroll_label); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped within. ?>
		<?php else : ?>
			<button type="button" class="rwaq-pd__enroll rwaq-program-enroll"><?php echo esc_html($enroll_label); ?></button>
		<?php endif; ?>
		<div class="rwaq-pd__enroll-message" role="status" aria-live="polite"></div>
	</div>
<?php
	return ob_get_clean();
}

/**
 * URL of a bundled program-detail asset.
 *
 * @param string $file File name inside assets/images/program/.
 * @return string
 */
function program_detail_asset($file)
{
	return TUTOR_SSO_URL . 'assets/images/program/' . $file;
}

/**
 * Render the program detail view (Figma "Program Detail", experience.edly.io
 * 5939:2627): breadcrumb, then a main column (video, tags, title, provider,
 * panels, certificate) beside the enroll card.
 *
 * Every field is optional and omitted when the API does not provide it; design
 * elements the API has no data for (duration, effort, language, learning
 * outcomes, requirements, instructors, learner count) are left out.
 *
 * @param array  $program     Program detail object from programs_fetch_detail().
 * @param string $program_key Program key, used to wire the enroll button.
 * @return string HTML.
 */
function program_detail_render($program, $program_key = '')
{
	// Fall back to a key embedded in the detail payload when none was passed.
	if ('' === trim((string) $program_key)) {
		$program_key = program_detail_value($program, array('program_key'));
	}

	$name     = program_detail_value($program, array('name'));
	$image    = program_detail_value($program, array('card_image'));
	$featured = ! empty($program['is_featured']);

	$org_name = program_detail_value($program, array('organization_arabic_name', 'organization'));
	$org_logo = program_detail_value($program, array('organization_logo'));

	$lead     = program_detail_value($program, array('description'));
	$overview = program_detail_value($program, array('long_description'));

	$intro_video = program_detail_youtube_embed(program_detail_value($program, array('intro_video_url')));

	$total_courses = null;
	if (isset($program['total_courses']) && '' !== $program['total_courses']) {
		$total_courses = (int) $program['total_courses'];
	}

	$courses = (isset($program['courses']) && is_array($program['courses'])) ? $program['courses'] : array();

	$chevron = '<img src="' . esc_url(course_asset('crumb-chevron.svg')) . '" width="16" height="16" alt="" />';

	ob_start();
?>
	<div class="rwaq-pd" dir="rtl">
		<div class="rwaq-pd__inner">

			<nav class="rwaq-pd__breadcrumb" aria-label="<?php echo esc_attr__('مسار التنقل', 'tutor-sso'); ?>">
				<a class="rwaq-pd__crumb" href="<?php echo esc_url(home_url('/')); ?>"><?php echo esc_html__('الرئيسية', 'tutor-sso'); ?></a>
				<span class="rwaq-pd__crumb-sep" aria-hidden="true"><?php echo $chevron; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<a class="rwaq-pd__crumb" href="<?php echo esc_url(home_url('/programs')); ?>"><?php echo esc_html__('البرامج', 'tutor-sso'); ?></a>
				<?php if ($name) : ?>
					<span class="rwaq-pd__crumb-sep" aria-hidden="true"><?php echo $chevron; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span class="rwaq-pd__crumb rwaq-pd__crumb--current" aria-current="page"><?php echo esc_html($name); ?></span>
				<?php endif; ?>
			</nav>

			<div class="rwaq-pd__layout">

				<main class="rwaq-pd__main">

					<?php if ('' !== $intro_video) : ?>
						<div class="rwaq-pd__video">
							<iframe
								src="<?php echo esc_url($intro_video); ?>"
								title="<?php echo esc_attr($name); ?>"
								frameborder="0"
								allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
								allowfullscreen></iframe>
						</div>
					<?php endif; ?>

					<div class="rwaq-pd__header">
						<?php // The program-type tag stays off (removed on purpose); "مميز" is the only tag. ?>
						<?php if ($featured) : ?>
							<div class="rwaq-pd__tags">
								<span class="rwaq-pd__tag rwaq-pd__tag--featured"><?php echo esc_html__('مميز', 'tutor-sso'); ?></span>
							</div>
						<?php endif; ?>

						<?php if ($name || '' !== $lead) : ?>
							<div class="rwaq-pd__intro">
								<?php if ($name) : ?>
									<h1 class="rwaq-pd__title"><?php echo esc_html($name); ?></h1>
								<?php endif; ?>
								<?php if ('' !== $lead) : ?>
									<p class="rwaq-pd__lead"><?php echo esc_html($lead); ?></p>
								<?php endif; ?>
							</div>
						<?php endif; ?>

						<?php if ($org_name || $org_logo) : ?>
							<div class="rwaq-pd__provider">
								<?php if ($org_logo) : ?>
									<div class="rwaq-pd__provider-logo">
										<img src="<?php echo esc_url($org_logo); ?>" alt="<?php echo esc_attr($org_name); ?>" loading="lazy" />
									</div>
								<?php endif; ?>
								<?php if ($org_name) : ?>
									<div class="rwaq-pd__provider-text">
										<span class="rwaq-pd__provider-label"><?php echo esc_html__('مُقدَّم من', 'tutor-sso'); ?></span>
										<span class="rwaq-pd__provider-name"><?php echo esc_html($org_name); ?></span>
									</div>
								<?php endif; ?>
							</div>
						<?php endif; ?>
					</div>

					<?php if ('' !== $overview) : ?>
						<section class="rwaq-pd__panel">
							<h2 class="rwaq-pd__section-title"><?php echo esc_html__('عن البرنامج', 'tutor-sso'); ?></h2>
							<div class="rwaq-pd__prose"><?php echo wp_kses_post(wpautop($overview)); ?></div>
						</section>
					<?php endif; ?>

					<?php if (! empty($courses)) : ?>
						<section class="rwaq-pd__panel" id="rwaq-pd-courses">
							<h2 class="rwaq-pd__section-title">
								<?php
								if (null !== $total_courses) {
									/* translators: %s: the number of courses in the program, e.g. "1 دورة", "5 دورات". */
									echo esc_html(sprintf(__('سلسلة مكوّنة من %s', 'tutor-sso'), sso_arabic_count($total_courses, 'course')));
								} else {
									echo esc_html__('الدورات', 'tutor-sso');
								}
								?>
							</h2>
							<ol class="rwaq-pd__courses">
								<?php
								$number = 1;
								foreach ($courses as $course) {
									echo program_detail_render_course($course, $number); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									$number++;
								}
								?>
							</ol>
						</section>

						<section class="rwaq-pd__cert">
							<div class="rwaq-pd__cert-text">
								<h2 class="rwaq-pd__cert-title">
									<?php
									if ('' !== $org_name) {
										/* translators: 1: organization/partner name, 2: program name. */
										echo esc_html(sprintf(__('شهادة %1$s في %2$s', 'tutor-sso'), $org_name, $name));
									} else {
										/* translators: %s: program name. */
										echo esc_html(sprintf(__('شهادة إتمام %s', 'tutor-sso'), $name));
									}
									?>
								</h2>
								<p class="rwaq-pd__cert-desc"><?php echo esc_html__('بعد إتمام البرنامج، أضف شهادتك إلى سيرتك الذاتية وملفك المهني لإبراز مهاراتك وخبراتك المهنية.', 'tutor-sso'); ?></p>
							</div>
							<span class="rwaq-pd__cert-icon" aria-hidden="true">
								<img src="<?php echo esc_url(program_detail_asset('award.svg')); ?>" width="32" height="32" alt="" />
							</span>
						</section>
					<?php endif; ?>

				</main>

				<aside class="rwaq-pd__rail">
					<div class="rwaq-pd__enroll-card">
						<div class="rwaq-pd__media">
							<?php if ($image) : ?>
								<img src="<?php echo esc_url($image); ?>" alt="" loading="lazy" />
							<?php endif; ?>
						</div>

						<dl class="rwaq-pd__facts">
							<?php if (null !== $total_courses) : ?>
								<div class="rwaq-pd__fact">
									<dt class="rwaq-pd__fact-label"><?php echo esc_html__('الدورات', 'tutor-sso'); ?></dt>
									<dd class="rwaq-pd__fact-value"><?php echo esc_html(sso_arabic_count($total_courses, 'course')); ?></dd>
								</div>
							<?php endif; ?>

							<?php // Certificate is a static placeholder — no API field yet. ?>
							<div class="rwaq-pd__fact">
								<dt class="rwaq-pd__fact-label"><?php echo esc_html__('الشهادة', 'tutor-sso'); ?></dt>
								<dd class="rwaq-pd__fact-value"><?php echo esc_html__('مشمولة', 'tutor-sso'); ?></dd>
							</div>
						</dl>

						<?php
						// Enroll for a free program, buy for a paid one. Renders
						// nothing when no program key is resolvable.
						$program_paid = course_pricing_is_paid(isset($program['pricing_category']) ? $program['pricing_category'] : '');

						echo course_render_price_panel( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							$program_paid,
							isset($program['regular_price']) ? (string) $program['regular_price'] : '',
							isset($program['sale_price']) ? (string) $program['sale_price'] : '',
							isset($program['discount_percentage']) ? (string) $program['discount_percentage'] : ''
						);

						echo program_detail_call_to_action( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							get_the_ID(),
							$program_key,
							program_detail_program_url($program),
							$program_paid,
							sso_is_part_of_subscription($program),
							sso_is_enrollment_code($program)
						);
						?>
					</div>
				</aside>

			</div>
		</div>
	</div>
<?php
	return ob_get_clean();
}

/**
 * Shortcode: [rwaq_program_detail program_id="" field="program_key"].
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function program_detail_shortcode($atts)
{
	$atts = shortcode_atts(
		array(
			'program_id' => '',
			'field'      => 'program_key',
		),
		$atts,
		'rwaq_program_detail'
	);

	// Reuse the catalog stylesheet (registered on wp_enqueue_scripts).
	wp_enqueue_style('tutor-sso-programs');

	// Shared with the course enroll card (see assets/css/price-panel.css).
	wp_enqueue_style('tutor-sso-price-panel');

	// The paid-program buy button (program_detail_render_buy_button()) reuses
	// the course buy button's .tutor-sso-enroll-btn* classes, but that styling
	// lives in assets/css/enroll.css, not in tutor-sso-programs — without this,
	// the button rendered as a bare unstyled link. tutor_sso_program_enroll_
	// enqueue_assets()'s own comment assumed tutor-sso-programs already
	// covered it; it doesn't, only program_detail_enroll_button()'s separate
	// .rwaq-pd__enroll* classes are in there.
	wp_enqueue_style('tutor-sso-enroll');

	$program_key = program_detail_resolve_key($atts);

	if ('' === $program_key) {
		return '<div class="rwaq-program-detail rwaq-program-detail--error">'
			. esc_html__('لم يتم تحديد البرنامج.', 'tutor-sso')
			. '</div>';
	}

	$program = programs_fetch_detail($program_key);

	if (is_wp_error($program)) {
		return '<div class="rwaq-program-detail rwaq-program-detail--error">'
			. esc_html($program->get_error_message())
			. '</div>';
	}

	return program_detail_render($program, $program_key);
}
add_shortcode('rwaq_program_detail', __NAMESPACE__ . '\\program_detail_shortcode');
