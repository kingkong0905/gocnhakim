<?php
/**
 * Product list opening tag: the [products] shortcode, shown in the post and similar lists. Styled as the shop grid.
 *
 * @package kim_flower
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$kf_columns = (int) wc_get_loop_prop( 'columns' );
?>
<ul class="kf-product-list kf-product-list--cols-<?php echo esc_attr( (string) $kf_columns ); ?>">
