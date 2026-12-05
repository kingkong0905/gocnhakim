<?php
/**
 * WooCommerce pages. The product page uses the design's layout. Other WooCommerce pages show their content.
 *
 * @package kim_flower
 */

get_header();

if ( is_singular( 'product' ) ) {
	while ( have_posts() ) {
		the_post();
		get_template_part( 'template-parts/product-detail' );
	}
} else {
	while ( have_posts() ) {
		the_post();
		echo '<div class="mx-auto max-w-2xl py-8 pb-16">';
		the_content();
		echo '</div>';
	}
}

get_footer();
