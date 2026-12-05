<?php
/**
 * 404 template.
 *
 * @package gocnhakim
 */

get_header();
?>

<section class="not-found">
	<h1><?php esc_html_e( 'Page not found', 'gocnhakim' ); ?></h1>
	<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Back to the home page', 'gocnhakim' ); ?></a></p>
</section>

<?php
get_footer();
