<?php
/**
 * Shop page: profile, tabs and the product grid. Products come from WooCommerce, imported from Instagram,
 * newest Instagram post first.
 *
 * @package kim_flower
 */

get_header();
get_template_part( 'template-parts/profile' );
get_template_part( 'template-parts/tabs', null, array( 'active' => 'shop' ) );
?>

<div class="grid grid-cols-2 gap-1 pb-16 sm:grid-cols-3 sm:gap-4">
	<?php
	$products = kf_shop_query( array( 'posts_per_page' => 24 ) );

	if ( $products->have_posts() ) {
		while ( $products->have_posts() ) {
			$products->the_post();
			$product = wc_get_product( get_the_ID() );
			if ( $product ) {
				kf_product_card( $product );
			}
		}
		wp_reset_postdata();
	} else {
		echo '<p class="col-span-full py-12 text-center text-muted-foreground">' . esc_html( kf_text( 'kf_label_no_products' ) ) . '</p>';
	}
	?>
</div>

<?php
get_footer();
