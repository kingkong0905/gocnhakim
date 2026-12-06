<?php
/**
 * One product in a list. Uses the same card as the shop, with the Instagram buy button.
 *
 * @package kim_flower
 */

defined( 'ABSPATH' ) || exit;

global $product;
if ( empty( $product ) || ! $product->is_visible() ) {
	return;
}
?>
<li <?php wc_product_class( '', $product ); ?>>
	<?php kf_product_card( $product, false, 'lazy', 'post_products' ); ?>
</li>
