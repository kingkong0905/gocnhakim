<?php
/**
 * Shop / Blog tabs. Pass active => 'shop' or 'blog'.
 *
 * @package kim_flower
 */

$active  = isset( $args['active'] ) ? $args['active'] : 'shop';
$is_shop = 'shop' === $active;

$active_class   = '-mt-px border-t border-foreground text-foreground';
$inactive_class = 'text-muted-foreground';
$base_class     = 'flex items-center gap-1.5 py-4 text-xs font-semibold uppercase tracking-widest ';
?>
<nav class="flex justify-center gap-12 border-t border-border" aria-label="<?php esc_attr_e( 'Shop sections', 'kim-flower' ); ?>">
	<a class="<?php echo esc_attr( $base_class . ( $is_shop ? $active_class : $inactive_class ) ); ?>" href="<?php echo esc_url( kf_shop_url() ); ?>"<?php echo $is_shop ? ' aria-current="page"' : ''; ?>>
		<?php echo kf_icon( 'shopping-bag', 'size-3.5' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>
		<?php echo esc_html( kf_text( 'kf_label_shop_tab' ) ); ?>
	</a>
	<a class="<?php echo esc_attr( $base_class . ( ! $is_shop ? $active_class : $inactive_class ) ); ?>" href="<?php echo esc_url( kf_blog_url() ); ?>"<?php echo ! $is_shop ? ' aria-current="page"' : ''; ?>>
		<?php echo kf_icon( 'book-open', 'size-3.5' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>
		<?php echo esc_html( kf_text( 'kf_label_blog_tab' ) ); ?>
	</a>
</nav>
