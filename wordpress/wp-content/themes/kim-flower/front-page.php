<?php
/**
 * Shop page: profile, tabs and the product grid. Products come from WooCommerce, imported from Instagram,
 * newest Instagram post first. 12 products are shown first. More load when the visitor scrolls down.
 *
 * @package kim_flower
 */

get_header();
get_template_part( 'template-parts/profile' );
get_template_part( 'template-parts/tabs', null, array( 'active' => 'shop' ) );

$kf_paged    = kf_current_page();
$kf_products = kf_shop_query(
	array(
		'posts_per_page' => 12,
		'paged'          => $kf_paged,
		'no_found_rows'  => false,
	)
);
?>

<div class="grid grid-cols-2 gap-1 sm:grid-cols-3 sm:gap-4" data-kf-grid>
	<?php
	if ( $kf_products->have_posts() ) {
		while ( $kf_products->have_posts() ) {
			$kf_products->the_post();
			$kf_product = wc_get_product( get_the_ID() );
			if ( $kf_product ) {
				// The first four photos of the first page load at once; the rest load as the visitor scrolls.
				kf_product_card( $kf_product, false, $kf_products->current_post < 4 && 1 === $kf_paged ? 'eager' : 'lazy' );
			}
		}
		wp_reset_postdata();
	} else {
		echo '<p class="col-span-full py-12 text-center text-muted-foreground">' . esc_html( kf_text( 'kf_label_no_products' ) ) . '</p>';
	}
	?>
</div>

<?php
kf_load_more_sentinel( $kf_products->max_num_pages, $kf_paged );
get_footer();
