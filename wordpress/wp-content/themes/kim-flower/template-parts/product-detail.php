<?php
/**
 * Product page, following the design: photo, name, price and the buy button.
 *
 * @package kim_flower
 */

$product = wc_get_product( get_the_ID() );
if ( ! $product ) {
	return;
}

$id     = $product->get_id();
$name   = $product->get_name();
$price  = kf_price_html( $product );
$others = kf_shop_query(
	array(
		'post__not_in'   => array( $id ),
		'posts_per_page' => 3,
	)
);
$avatar = get_theme_mod( 'kf_avatar' );
?>
<div class="pb-16">
	<a class="mt-6 inline-flex items-center gap-2 text-sm text-muted-foreground transition-colors hover:text-primary" href="<?php echo esc_url( kf_shop_url() ); ?>">
		<?php echo kf_icon( 'arrow-left', 'size-4' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>
		<?php echo esc_html( kf_text( 'kf_label_back_shop' ) ); ?>
	</a>

	<div class="mt-4 grid overflow-hidden rounded-md border border-border bg-card sm:grid-cols-[1.2fr_1fr]">
		<?php kf_product_gallery( $product ); ?>

		<div class="flex flex-col p-5">
			<div class="flex items-center gap-3 border-b border-border pb-3">
				<?php if ( $avatar ) : ?>
					<?php echo kf_avatar_img( 'size-8 rounded-full object-cover', '32px', '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?>
				<?php else : ?>
					<span class="flex size-8 items-center justify-center rounded-full bg-muted text-xs font-semibold text-primary"><?php echo esc_html( kf_initials() ); ?></span>
				<?php endif; ?>
				<span class="text-sm font-semibold"><?php echo esc_html( kf_handle() ); ?></span>
			</div>

			<h1 class="mt-4 font-display text-3xl"><?php echo esc_html( $name ); ?></h1>
			<?php if ( $price ) : ?>
				<p class="mt-3 text-lg font-semibold"><?php echo $price; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wc_price escapes. ?></p>
			<?php endif; ?>

			<div class="mt-auto pt-6">
				<a aria-label="<?php echo esc_attr( kf_text( 'kf_label_buy' ) . ' ' . $name ); ?>" href="<?php echo esc_url( kf_order_url( $id ) ); ?>" rel="noopener noreferrer" target="_blank"<?php echo kf_track_attrs( 'cta_click', 'buy', $id, $name, 'product_page', (float) $product->get_price() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?> class="<?php echo esc_attr( KF_BTN_PRIMARY . ' kf-cta w-full' ); ?>">
					<?php echo kf_icon( 'send' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>
					<?php echo esc_html( kf_text( 'kf_label_buy' ) ); ?>
				</a>
				<?php $call = kf_phone_link(); ?>
				<?php if ( $call ) : ?>
					<a href="<?php echo esc_url( $call ); ?>"<?php echo kf_track_attrs( 'cta_click', 'call', $id, $name, 'product_page', (float) $product->get_price() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?> class="<?php echo esc_attr( KF_BTN_SECONDARY . ' kf-cta mt-2 w-full' ); ?>">
						<?php echo kf_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>
						<?php echo esc_html( kf_text( 'kf_label_call' ) ); ?>
					</a>
				<?php endif; ?>
				<?php $zalo = kf_zalo_link(); ?>
				<?php if ( $zalo ) : ?>
					<a href="<?php echo esc_url( $zalo ); ?>" target="_blank" rel="noopener noreferrer"<?php echo kf_track_attrs( 'cta_click', 'zalo', $id, $name, 'product_page', (float) $product->get_price() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?> class="<?php echo esc_attr( KF_BTN_SECONDARY . ' mt-2 w-full' ); ?>">
						<?php echo kf_icon( 'message-circle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>
						<?php echo esc_html( kf_text( 'kf_label_zalo' ) ); ?>
					</a>
				<?php endif; ?>
				<p class="mt-2 text-center text-xs text-muted-foreground"><?php echo esc_html( kf_text( 'kf_label_order_hint' ) ); ?></p>
			</div>
		</div>
	</div>

	<?php if ( '' !== trim( wp_strip_all_tags( (string) $product->get_description() ) ) ) : ?>
		<section class="mt-8 max-w-2xl">
			<h2 class="font-display text-2xl"><?php echo esc_html( kf_text( 'kf_label_description' ) ); ?></h2>
			<div class="kf-entry mt-3 text-base leading-relaxed"><?php echo wp_kses_post( $product->get_description() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kses-filtered HTML. ?></div>
		</section>
	<?php endif; ?>

	<?php
	// Blog posts that were linked to this product (the post editor's Related product box).
	$kf_product_posts = new WP_Query(
		array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'posts_per_page'      => 3,
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
			'meta_key'            => '_kf_product_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one small query per product page.
			'meta_value'          => (string) $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
		)
	);
	if ( $kf_product_posts->have_posts() ) :
		?>
		<section class="mt-10">
			<h2 class="font-display text-2xl"><?php echo esc_html( kf_text( 'kf_label_product_posts' ) ); ?></h2>
			<div class="mt-4 grid grid-cols-1 gap-6 sm:grid-cols-3">
				<?php
				while ( $kf_product_posts->have_posts() ) :
					$kf_product_posts->the_post();
					?>
					<a class="group block min-w-0" href="<?php the_permalink(); ?>"<?php echo kf_track_post_attrs( get_the_ID(), get_the_title(), 'product_posts' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?>>
						<div class="aspect-[4/3] overflow-hidden bg-muted">
							<?php if ( has_post_thumbnail() ) : ?>
								<?php the_post_thumbnail( 'medium_large', array( 'class' => 'size-full object-cover transition-transform duration-500 group-hover:scale-105', 'sizes' => '(min-width: 640px) 33vw, 100vw', 'alt' => kim_flower_thumb_alt( get_post_thumbnail_id() ) ) ); ?>
							<?php else : ?>
								<div class="flex size-full items-center justify-center text-primary/40"><?php echo kf_icon( 'flower2', 'size-12' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?></div>
							<?php endif; ?>
						</div>
						<h3 class="mt-3 font-display text-xl transition-colors group-hover:text-primary"><?php the_title(); ?></h3>
						<time class="mt-1 block text-xs text-muted-foreground" datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time>
					</a>
				<?php endwhile; ?>
			</div>
		</section>
	<?php
	endif;
	wp_reset_postdata();
	?>

	<?php if ( $others->have_posts() ) : ?>
		<section class="mt-10">
			<h2 class="font-display text-2xl"><?php echo esc_html( kf_text( 'kf_label_other' ) ); ?></h2>
			<div class="mt-4 grid grid-cols-2 gap-1 sm:grid-cols-3 sm:gap-4">
				<?php
				while ( $others->have_posts() ) :
					$others->the_post();
					$other = wc_get_product( get_the_ID() );
					if ( $other ) {
						kf_product_card( $other, true, 'lazy', 'related_products' );
					}
				endwhile;
				wp_reset_postdata();
				?>
			</div>
		</section>
	<?php endif; ?>
</div>
