<?php
/**
 * 404 page.
 *
 * @package kim_flower
 */

get_header();
?>
<section class="py-16 text-center">
	<h1 class="font-display text-5xl"><?php echo esc_html( kf_text( 'kf_label_404_title' ) ); ?></h1>
	<p class="mt-4 text-muted-foreground"><?php echo esc_html( kf_text( 'kf_label_404_text' ) ); ?></p>
	<a class="<?php echo esc_attr( KF_BTN_SECONDARY . ' mt-6' ); ?>" href="<?php echo esc_url( kf_shop_url() ); ?>"><?php echo esc_html( kf_text( 'kf_label_back_shop' ) ); ?></a>
</section>
<?php
get_footer();
