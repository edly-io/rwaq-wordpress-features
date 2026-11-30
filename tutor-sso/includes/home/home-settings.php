<?php
/**
 * Homepage settings: every piece of text, every link and every image on the
 * homepage template, editable under Appearance → Customize → "Homepage".
 *
 * Stored as one option, `rwaq_home` (an array keyed by field), not as theme
 * mods, so the content survives a theme switch.
 *
 * Each field has a default taken from the Figma design ("Edly Landing Page",
 * experience.edly.io 5939:740). A field that was saved empty stays empty, which
 * is how an item is hidden: clear a check item, a card's title or a
 * testimonial's quote and it is left out.
 *
 * The Customizer's own labels are English source strings translated through
 * languages/tutor-sso-*.po, so they follow the admin user's language. The
 * defaults are the page's Arabic content and are not translated.
 *
 * @package tutor-sso
 */

namespace TutorSSO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option name holding the homepage settings.
 */
const HOME_OPTION = 'rwaq_home';

/**
 * Card slots in the skills slider.
 */
const HOME_SKILL_SLOTS = 6;

/**
 * Logo slots in the partners row.
 */
const HOME_LOGO_SLOTS = 8;

/**
 * Testimonial slots.
 */
const HOME_TESTIMONIAL_SLOTS = 6;

/**
 * URL of a bundled homepage image.
 *
 * @param string $file File name inside assets/images/home/.
 * @return string
 */
function home_asset( $file ) {
	return TUTOR_SSO_URL . 'assets/images/home/' . $file;
}

/**
 * Customizer sections, in panel order: id => title.
 *
 * @return array<string,string>
 */
function home_settings_sections() {
	return array(
		'hero'         => __( 'Hero', 'tutor-sso' ),
		'skills'       => __( 'Core skills', 'tutor-sso' ),
		'trending'     => __( 'Trending courses', 'tutor-sso' ),
		'partners'     => __( 'Partner logos', 'tutor-sso' ),
		'instructors'  => __( 'Expert instructors', 'tutor-sso' ),
		'testimonials' => __( 'Testimonials', 'tutor-sso' ),
	);
}

/**
 * Every homepage field: key => { section, type, label, default, description,
 * taxonomy? }.
 *
 * Types: text, textarea, url, number, image, term (a term of `taxonomy`,
 * picked from a searchable list and saved as its slug).
 *
 * @return array<string,array<string,mixed>>
 */
function home_settings_fields() {
	static $fields = null;

	if ( null !== $fields ) {
		return $fields;
	}

	$fields = array();

	$add = static function ( $key, $section, $type, $label, $default = '', $description = '' ) use ( &$fields ) {
		$fields[ $key ] = array(
			'section'     => $section,
			'type'        => $type,
			'label'       => $label,
			'default'     => $default,
			'description' => $description,
		);
	};

	$heading     = __( 'Heading', 'tutor-sso' );
	$text        = __( 'Description', 'tutor-sso' );
	$button_text = __( 'Button text', 'tutor-sso' );
	$button_link = __( 'Button link', 'tutor-sso' );

	// ---- Hero ----
	$add( 'hero_title', 'hero', 'text', $heading, 'تعلّم من أهل الخبرة، بالعربية' );
	$add( 'hero_text', 'hero', 'textarea', $text, 'دورات وبرامج وشهادات معتمدة من أكاديميين وخبراء تساعدك على بناء مهاراتك ورفع مستواك في أي وقت ومن أي مكان.' );
	$add( 'hero_primary_label', 'hero', 'text', __( 'Primary button text', 'tutor-sso' ), 'ابدأ التعلم' );
	$add( 'hero_primary_url', 'hero', 'url', __( 'Primary button link', 'tutor-sso' ), '', __( 'Default: the courses page.', 'tutor-sso' ) );
	$add( 'hero_secondary_label', 'hero', 'text', __( 'Secondary button text', 'tutor-sso' ), 'تسجيل الدخول', __( 'Hidden for logged-in users.', 'tutor-sso' ) );
	$add( 'hero_secondary_url', 'hero', 'url', __( 'Secondary button link', 'tutor-sso' ), '', __( 'Default: log in.', 'tutor-sso' ) );
	$add( 'hero_check_1', 'hero', 'text', sprintf( /* translators: %d: item number. */ __( 'Feature %d', 'tutor-sso' ), 1 ), 'شهادات معتمدة تصدر إلكترونيا', __( 'Leave a feature empty to hide it.', 'tutor-sso' ) );
	$add( 'hero_check_2', 'hero', 'text', sprintf( /* translators: %d: item number. */ __( 'Feature %d', 'tutor-sso' ), 2 ), 'محتوى متنوع ومحدث في أفضل الجامعات' );
	$add( 'hero_check_3', 'hero', 'text', sprintf( /* translators: %d: item number. */ __( 'Feature %d', 'tutor-sso' ), 3 ), 'تعلم بطريقة مرنة وبالسرعة التي تناسبك' );
	$add( 'hero_proof_text', 'hero', 'text', __( 'Learner count text', 'tutor-sso' ), 'انضم إلى أكثر من 180 ألف متعلم' );
	for ( $i = 1; $i <= 3; $i++ ) {
		/* translators: %d: photo number. */
		$add( "hero_proof_avatar_{$i}", 'hero', 'image', sprintf( __( 'Learner photo %d', 'tutor-sso' ), $i ), home_asset( "proof-avatar-{$i}.png" ) );
	}
	$add( 'hero_image', 'hero', 'image', __( 'Main image', 'tutor-sso' ), home_asset( 'hero.jpg' ) );
	$add( 'hero_cert_title', 'hero', 'text', __( 'Certificate card: title', 'tutor-sso' ), 'شهادة معتمدة' );
	$add( 'hero_cert_text', 'hero', 'text', __( 'Certificate card: text', 'tutor-sso' ), 'بعد إتمام كل برنامج' );
	$add( 'hero_progress_label', 'hero', 'text', __( 'Progress card: title', 'tutor-sso' ), 'دورتي الحالية' );
	$add( 'hero_progress_course', 'hero', 'text', __( 'Progress card: course name', 'tutor-sso' ), 'مدخل إلى تاريخ الأندلس' );
	$add( 'hero_progress_percent', 'hero', 'number', __( 'Progress card: percentage', 'tutor-sso' ), 62 );
	$add( 'hero_progress_done', 'hero', 'text', __( 'Progress card: completed text', 'tutor-sso' ), 'تم إكماله' );

	// ---- Skills ----
	$add( 'skills_title', 'skills', 'text', $heading, 'تعلّم المهارات الأساسية للحياة والمسيرة المهنية' );
	$add( 'skills_text', 'skills', 'textarea', $text, 'يساعدك Edly على بناء المهارات المطلوبة بسرعة والتقدم في مسيرتك المهنية في سوق عمل متغير.' );
	$add( 'skills_button_label', 'skills', 'text', $button_text, 'عرض جميع البرامج' );
	$add( 'skills_button_url', 'skills', 'url', $button_link, '', __( 'Default: the programs page.', 'tutor-sso' ) );

	// Cards in reading order: the first sits at the right.
	$skill_defaults = array(
		1 => array( 'الذكاء الاصطناعي', 'skill-3.jpg' ),
		2 => array( 'الشهادات التقنية', 'skill-2.jpg' ),
		3 => array( 'علم البيانات', 'skill-1.jpg' ),
	);
	for ( $i = 1; $i <= HOME_SKILL_SLOTS; $i++ ) {
		$title = isset( $skill_defaults[ $i ] ) ? $skill_defaults[ $i ][0] : '';
		$image = isset( $skill_defaults[ $i ] ) ? home_asset( $skill_defaults[ $i ][1] ) : '';
		/* translators: %d: card number. */
		$add( "skills_card_{$i}_title", 'skills', 'text', sprintf( __( 'Card %d: title', 'tutor-sso' ), $i ), $title, 1 === $i ? __( 'Leave the title empty to hide the card.', 'tutor-sso' ) : '' );
		/* translators: %d: card number. */
		$add( "skills_card_{$i}_image", 'skills', 'image', sprintf( __( 'Card %d: image', 'tutor-sso' ), $i ), $image );
		/* translators: %d: card number. */
		$add( "skills_card_{$i}_url", 'skills', 'url', sprintf( __( 'Card %d: link', 'tutor-sso' ), $i ), '' );
	}

	// ---- Trending courses ----
	$add( 'trending_title', 'trending', 'text', $heading, 'الدورات الرائجة' );
	$add( 'trending_term', 'trending', 'term', __( 'Course category', 'tutor-sso' ), 'trending', __( 'Courses in this category are shown.', 'tutor-sso' ) );
	$fields['trending_term']['taxonomy'] = 'course-category';
	$add( 'trending_count', 'trending', 'number', __( 'Number of courses', 'tutor-sso' ), 8 );
	$add( 'trending_button_label', 'trending', 'text', $button_text, 'عرض جميع الدورات' );
	$add( 'trending_button_url', 'trending', 'url', $button_link, '', __( 'Default: the courses page.', 'tutor-sso' ) );

	// ---- Partner logos ----
	$add( 'partners_title', 'partners', 'text', $heading, 'تثق بنا شركات ومؤسسات رائدة' );

	// Logos in reading order: the first sits at the right.
	$logo_defaults = array(
		1 => array( 'الموارد البشرية والتنمية الاجتماعية', 'logo-6.png' ),
		2 => array( 'إدراك', 'logo-5.png' ),
		3 => array( 'قبس', 'logo-4.png' ),
		4 => array( 'جمعية ريادة الأعمال', 'logo-3.png' ),
		5 => array( 'Microsoft', 'logo-2.svg' ),
		6 => array( 'منشآت', 'logo-1.png' ),
	);
	for ( $i = 1; $i <= HOME_LOGO_SLOTS; $i++ ) {
		$name  = isset( $logo_defaults[ $i ] ) ? $logo_defaults[ $i ][0] : '';
		$image = isset( $logo_defaults[ $i ] ) ? home_asset( $logo_defaults[ $i ][1] ) : '';
		/* translators: %d: logo number. */
		$add( "partner_{$i}_image", 'partners', 'image', sprintf( __( 'Logo %d', 'tutor-sso' ), $i ), $image, 1 === $i ? __( 'Remove the image to hide the logo.', 'tutor-sso' ) : '' );
		/* translators: %d: logo number. */
		$add( "partner_{$i}_name", 'partners', 'text', sprintf( __( 'Logo %d: name', 'tutor-sso' ), $i ), $name );
		/* translators: %d: logo number. */
		$add( "partner_{$i}_url", 'partners', 'url', sprintf( __( 'Logo %d: link', 'tutor-sso' ), $i ), '' );
	}

	// ---- Featured instructors ----
	$add( 'instructors_title', 'instructors', 'text', $heading, 'تعلم من خبراء المدربين' );
	$add( 'instructors_term', 'instructors', 'term', __( 'Instructor type', 'tutor-sso' ), 'featured', __( 'Instructors of this type are shown.', 'tutor-sso' ) );
	$fields['instructors_term']['taxonomy'] = 'instructor-type';
	$add( 'instructors_count', 'instructors', 'number', __( 'Number of instructors', 'tutor-sso' ), 4 );
	$add( 'instructors_button_label', 'instructors', 'text', $button_text, 'عرض جميع المدربين' );
	$add( 'instructors_button_url', 'instructors', 'url', $button_link, '', __( 'Default: the instructors page.', 'tutor-sso' ) );

	// ---- Testimonials ----
	$add( 'testimonials_title', 'testimonials', 'text', $heading, 'أكثر من 3 ملايين متعلم.. قصص حقيقية' );

	// In reading order: the first sits at the right.
	$testimonial_defaults = array(
		1 => array( 'أحمد العتيبي', 'متعلم في علوم البيانات', 'منصة رائعة ومحتوى عالي الجودة. استفدت كثيرا من الدورات وطبقت ما تعلمته في عملي.', 'testimonial-3.jpg' ),
		2 => array( 'سارة محمد', 'متعلمة في تطوير الويب', 'سهولة في التعلم وتجربة ممتازة. أنصح بها لكل من يريد تطوير مهاراته.', 'testimonial-2.jpg' ),
		3 => array( 'خالد المطيري', 'متعلم في إدارة الأعمال', 'دورات متنوعة ومدربين متميزين. شكرا على هذه المنصة الرائعة.', 'testimonial-1.jpg' ),
	);
	for ( $i = 1; $i <= HOME_TESTIMONIAL_SLOTS; $i++ ) {
		$row = isset( $testimonial_defaults[ $i ] ) ? $testimonial_defaults[ $i ] : array( '', '', '', '' );
		/* translators: %d: testimonial number. */
		$add( "testimonial_{$i}_quote", 'testimonials', 'textarea', sprintf( __( 'Testimonial %d: text', 'tutor-sso' ), $i ), $row[2], 1 === $i ? __( 'Leave the text empty to hide the testimonial.', 'tutor-sso' ) : '' );
		/* translators: %d: testimonial number. */
		$add( "testimonial_{$i}_name", 'testimonials', 'text', sprintf( __( 'Testimonial %d: name', 'tutor-sso' ), $i ), $row[0] );
		/* translators: %d: testimonial number. */
		$add( "testimonial_{$i}_role", 'testimonials', 'text', sprintf( __( 'Testimonial %d: description', 'tutor-sso' ), $i ), $row[1] );
		/* translators: %d: testimonial number. */
		$add( "testimonial_{$i}_avatar", 'testimonials', 'image', sprintf( __( 'Testimonial %d: photo', 'tutor-sso' ), $i ), '' !== $row[3] ? home_asset( $row[3] ) : '' );
	}

	/**
	 * Filter the homepage fields (key => definition).
	 *
	 * @param array $fields Field definitions.
	 */
	$fields = (array) apply_filters( 'tutor_sso_home_fields', $fields );

	return $fields;
}

/**
 * A homepage setting: the saved value, or the field's default when it was
 * never saved. A value saved empty stays empty.
 *
 * @param string $key Field key.
 * @return string
 */
function home_setting( $key ) {
	static $saved = null;

	if ( null === $saved || is_customize_preview() ) {
		$saved = get_option( HOME_OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
	}

	if ( array_key_exists( $key, $saved ) ) {
		return trim( (string) $saved[ $key ] );
	}

	$fields = home_settings_fields();

	return isset( $fields[ $key ] ) ? trim( (string) $fields[ $key ]['default'] ) : '';
}

/**
 * Sanitize callback for a field type.
 *
 * @param string $type Field type.
 * @return callable
 */
function home_settings_sanitizer( $type ) {
	switch ( $type ) {
		case 'textarea':
			return 'sanitize_textarea_field';
		case 'url':
		case 'image':
			return 'esc_url_raw';
		case 'number':
			return 'absint';
		default:
			// Text, and a term's slug (which may hold encoded Arabic).
			return 'sanitize_text_field';
	}
}

/**
 * Choices for a term field: slug => "Name (count)", by name.
 *
 * @param string $taxonomy Taxonomy.
 * @param string $current  The saved value, kept as a choice even when no term
 *                         matches it any more, so the list does not silently
 *                         show another term.
 * @return array<string,string>|null Null when the taxonomy is not registered.
 */
function home_term_choices( $taxonomy, $current ) {
	if ( ! taxonomy_exists( $taxonomy ) ) {
		return null;
	}

	$terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'orderby'    => 'name',
		)
	);

	$choices = array( '' => __( '— Select —', 'tutor-sso' ) );

	if ( is_array( $terms ) ) {
		foreach ( $terms as $term ) {
			$choices[ $term->slug ] = sprintf( '%s (%s)', $term->name, number_format_i18n( $term->count ) );
		}
	}

	if ( '' !== $current && ! isset( $choices[ $current ] ) ) {
		$term = home_resolve_term( $current, $taxonomy );

		if ( $term ) {
			// Saved by name, or as an older slug spelling: offer the term itself.
			$choices[ $term->slug ] = sprintf( '%s (%s)', $term->name, number_format_i18n( $term->count ) );
		} else {
			/* translators: %s: the saved category value. */
			$choices[ $current ] = sprintf( __( '%s (not found)', 'tutor-sso' ), $current );
		}
	}

	return $choices;
}

/**
 * Register the "Homepage" Customizer panel.
 *
 * @param \WP_Customize_Manager $wp_customize Customizer.
 */
function home_customize_register( $wp_customize ) {
	$wp_customize->add_panel(
		'rwaq_home',
		array(
			'title'       => __( 'Homepage', 'tutor-sso' ),
			'description' => __( 'Text and images of the homepage template (Rwaq Home).', 'tutor-sso' ),
			'priority'    => 30,
		)
	);

	foreach ( home_settings_sections() as $id => $title ) {
		$wp_customize->add_section(
			'rwaq_home_' . $id,
			array(
				'title' => $title,
				'panel' => 'rwaq_home',
			)
		);
	}

	foreach ( home_settings_fields() as $key => $field ) {
		$setting_id = HOME_OPTION . '[' . $key . ']';

		$wp_customize->add_setting(
			$setting_id,
			array(
				'type'              => 'option',
				'capability'        => 'edit_theme_options',
				'default'           => $field['default'],
				'sanitize_callback' => home_settings_sanitizer( $field['type'] ),
			)
		);

		$args = array(
			'label'       => $field['label'],
			'description' => $field['description'],
			'section'     => 'rwaq_home_' . $field['section'],
			'settings'    => $setting_id,
		);

		if ( 'image' === $field['type'] ) {
			$wp_customize->add_control( new \WP_Customize_Image_Control( $wp_customize, $setting_id, $args ) );
			continue;
		}

		if ( 'term' === $field['type'] ) {
			$choices = home_term_choices( isset( $field['taxonomy'] ) ? $field['taxonomy'] : '', home_setting( $key ) );

			// A taxonomy that is not registered (yet) leaves a plain text box.
			if ( null !== $choices ) {
				$args['type']    = 'select';
				$args['choices'] = $choices;
			} else {
				$args['type'] = 'text';
			}

			$wp_customize->add_control( $setting_id, $args );
			continue;
		}

		$args['type'] = $field['type'];

		if ( 'number' === $field['type'] ) {
			$args['input_attrs'] = array(
				'min'  => 0,
				'step' => 1,
			);
		}

		$wp_customize->add_control( $setting_id, $args );
	}
}
add_action( 'customize_register', __NAMESPACE__ . '\\home_customize_register' );

/**
 * Put a search box above each term list in the Customizer: typing narrows the
 * list to the matching terms, shown as an open list to pick from.
 */
function home_customize_controls_script() {
	$controls = array();

	foreach ( home_settings_fields() as $key => $field ) {
		if ( 'term' === $field['type'] ) {
			$controls[ HOME_OPTION . '[' . $key . ']' ] = 'rwaq_home_' . $field['section'];
		}
	}

	$config = wp_json_encode(
		array(
			'controls'    => $controls,
			'placeholder' => __( 'Search…', 'tutor-sso' ),
			'noResults'   => __( 'No matching terms.', 'tutor-sso' ),
		)
	);

	$script = <<<JS
(function (config) {
	function enhance(select) {
		if (!select || select.getAttribute('data-rwaq-search-ready')) {
			return;
		}
		select.setAttribute('data-rwaq-search-ready', '1');

		// Every choice, kept aside: the list is rebuilt from it as you type
		// (hiding <option>s is not honoured by every browser).
		var all = Array.prototype.map.call(select.options, function (option) {
			return { value: option.value, text: option.text };
		});

		var search = document.createElement('input');
		search.type = 'search';
		search.placeholder = config.placeholder;
		search.setAttribute('aria-label', config.placeholder);
		search.style.cssText = 'display:block;width:100%;margin:0 0 6px;';

		var empty = document.createElement('p');
		empty.className = 'description';
		empty.textContent = config.noResults;
		empty.hidden = true;

		select.parentNode.insertBefore(search, select);
		select.parentNode.insertBefore(empty, select.nextSibling);

		function render() {
			var query = search.value.trim().toLowerCase();
			var current = select.value;
			var matches = 0;

			select.innerHTML = '';

			all.forEach(function (choice) {
				var hit = query && choice.value && choice.text.toLowerCase().indexOf(query) !== -1;
				// The empty choice and the current one always stay.
				if (!query || hit || !choice.value || choice.value === current) {
					var option = new Option(choice.text, choice.value, false, choice.value === current);
					select.add(option);
					if (hit) {
						matches++;
					}
				}
			});

			empty.hidden = !query || matches > 0;
			// While searching, show the matches as an open list.
			select.size = query ? Math.min(8, select.options.length) : 0;
		}

		search.addEventListener('input', render);

		select.addEventListener('change', function () {
			if (search.value) {
				search.value = '';
				render();
			}
		});
	}

	wp.customize.bind('ready', function () {
		Object.keys(config.controls).forEach(function (id) {
			function attach() {
				var control = wp.customize.control(id);
				if (control && control.container && control.container[0]) {
					enhance(control.container[0].querySelector('select'));
				}
			}

			// Controls are rendered once their section is first opened.
			wp.customize.control(id, function (control) {
				control.deferred.embedded.done(attach);
			});
			wp.customize.section(config.controls[id], function (section) {
				section.expanded.bind(function (open) {
					if (open) {
						attach();
					}
				});
			});
		});
	});
})({$config});
JS;

	wp_add_inline_script( 'customize-controls', $script );
}
add_action( 'customize_controls_enqueue_scripts', __NAMESPACE__ . '\\home_customize_controls_script' );
