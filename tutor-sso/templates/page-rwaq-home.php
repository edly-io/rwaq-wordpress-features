<?php
/**
 * "Rwaq Home" page template.
 *
 * Loaded for the page using the homepage template (see
 * includes/home/home-page.php). Renders the homepage sections inside the
 * theme's header and footer; the page's own content is not printed, since every
 * text on the page is edited in the Customizer.
 *
 * @package tutor-sso
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<main id="primary" class="site-main rwaq-home-page">
	<?php echo \TutorSSO\home_render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</main>
<?php
get_footer();
