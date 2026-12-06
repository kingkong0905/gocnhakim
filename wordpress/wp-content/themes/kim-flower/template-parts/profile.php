<?php
/**
 * Shop profile: avatar, handle, message button and counts. Texts come from Appearance > Customize.
 *
 * @package kim_flower
 */

$avatar = get_theme_mod( 'kf_avatar' );
$count  = class_exists( 'WooCommerce' ) ? (int) wp_count_posts( 'product' )->publish : 0;
?>
<section class="flex items-center gap-6 py-8 sm:gap-16 sm:px-10">
	<div class="shrink-0 rounded-full bg-linear-to-tr from-primary to-accent p-[3px]">
		<?php if ( $avatar ) : ?>
			<?php echo kf_avatar_img( 'size-20 rounded-full border-4 border-background object-cover sm:size-36', '(min-width: 640px) 144px, 80px', get_bloginfo( 'name' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?>
		<?php else : ?>
			<span class="flex size-20 items-center justify-center rounded-full border-4 border-background bg-muted font-display text-3xl text-primary sm:size-36"><?php echo esc_html( kf_initials() ); ?></span>
		<?php endif; ?>
	</div>

	<div class="min-w-0">
		<div class="flex flex-wrap items-center gap-3">
			<?php $kf_handle_tag = is_front_page() || is_home() ? 'h1' : 'p'; ?>
			<<?php echo esc_attr( $kf_handle_tag ); ?> class="text-xl"><?php echo esc_html( kf_handle() ); ?></<?php echo esc_attr( $kf_handle_tag ); ?>>
			<a class="inline-flex items-center justify-center rounded-md bg-secondary px-3 py-1.5 text-sm font-medium text-secondary-foreground transition-colors hover:bg-secondary/80" href="<?php echo esc_url( kf_profile_url() ); ?>" rel="noopener noreferrer" target="_blank"><?php echo esc_html( kf_text( 'kf_label_message' ) ); ?></a>
			<?php $call = kf_phone_link(); ?>
			<?php if ( $call ) : ?>
				<a class="kf-cta inline-flex items-center justify-center gap-2 rounded-md bg-secondary px-3 py-1.5 text-sm font-medium text-secondary-foreground transition-colors hover:bg-secondary/80" href="<?php echo esc_url( $call ); ?>"<?php echo kf_track_attrs( 'cta_click', 'call', 0, '', 'profile' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?>><?php echo kf_icon( 'phone', 'size-4' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?><?php echo esc_html( kf_text( 'kf_label_call' ) ); ?></a>
			<?php endif; ?>
		</div>
		<ul class="mt-4 flex gap-6 text-sm">
			<li><strong><?php echo esc_html( $count ); ?></strong> <?php echo esc_html( kf_text( 'kf_label_products' ) ); ?></li>
			<?php if ( kf_followers() ) : ?>
			<li><strong><?php echo esc_html( kf_followers() ); ?></strong> <?php echo esc_html( kf_text( 'kf_label_followers' ) ); ?></li>
			<?php endif; ?>
		</ul>
		<p class="mt-3 text-sm font-semibold"><?php bloginfo( 'name' ); ?></p>
		<p class="text-sm text-muted-foreground">
			<?php echo esc_html( kf_tagline() ); ?><br>
			<?php echo esc_html( kf_text( 'kf_tagline_secondary' ) ); ?>
		</p>
	</div>
</section>
