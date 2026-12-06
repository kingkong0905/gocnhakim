<?php
/**
 * Blog post, following the design's article page.
 *
 * A post can link to a product with the meta key _kf_product_id. The post then shows the "view" and "buy now"
 * buttons from the design.
 *
 * @package kim_flower
 */

get_header();
get_template_part( 'template-parts/profile' );
get_template_part( 'template-parts/tabs', null, array( 'active' => 'blog' ) );

while ( have_posts() ) :
	the_post();
	$product_id = (int) get_post_meta( get_the_ID(), '_kf_product_id', true );
	$product    = $product_id && class_exists( 'WooCommerce' ) ? wc_get_product( $product_id ) : null;
	?>
	<a class="mt-6 inline-flex items-center gap-2 text-sm text-muted-foreground transition-colors hover:text-primary" href="<?php echo esc_url( kf_blog_url() ); ?>">
		<?php echo kf_icon( 'arrow-left', 'size-4' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>
		<?php echo esc_html( kf_text( 'kf_label_back_blog' ) ); ?>
	</a>

	<article id="post-<?php the_ID(); ?>" <?php post_class( 'mt-8' ); ?>>
		<header class="mb-6 max-w-2xl">
			<time class="text-sm text-muted-foreground" datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time>
			<h1 class="mt-3 font-display text-4xl leading-tight sm:text-5xl"><?php the_title(); ?></h1>
			<p class="mt-4 text-sm text-muted-foreground"><?php bloginfo( 'name' ); ?></p>
		</header>

		<?php if ( has_post_thumbnail() ) : ?>
			<?php
			$kf_thumb_id  = get_post_thumbnail_id();
			$kf_thumb_alt = $kf_thumb_id ? (string) get_post_meta( $kf_thumb_id, '_wp_attachment_image_alt', true ) : '';
			the_post_thumbnail(
				'large',
				array(
					'class'         => 'aspect-[4/3] w-full object-cover sm:aspect-[3/2]',
					'sizes'         => '(min-width: 768px) 768px, 100vw',
					'alt'           => '' !== $kf_thumb_alt ? $kf_thumb_alt : get_the_title(),
					'loading'       => 'eager',
					'fetchpriority' => 'high',
				)
			);
			?>
		<?php endif; ?>

		<div class="max-w-2xl pb-8 pt-6">
			<div class="kf-entry text-lg leading-relaxed">
				<?php the_content(); ?>
			</div>

			<?php if ( $product ) : ?>
				<aside class="mt-10 flex gap-4 rounded-md border border-border bg-card p-4 sm:gap-5 sm:p-5">
					<div class="size-24 shrink-0 overflow-hidden rounded-md bg-muted sm:size-28">
						<?php kf_product_image( $product->get_id(), 'medium', $product->get_name(), 'size-full object-cover', '112px' ); ?>
					</div>
					<div class="flex min-w-0 flex-1 flex-col">
						<a class="font-display text-xl leading-snug transition-colors hover:text-primary" href="<?php echo esc_url( get_permalink( $product->get_id() ) ); ?>"<?php echo kf_track_attrs( 'select_item', 'view_product', $product->get_id(), $product->get_name(), 'post_page' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?>><?php echo esc_html( $product->get_name() ); ?></a>
						<p class="mt-1 text-sm font-semibold"><?php echo kf_price_html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wc_price escapes. ?></p>
						<div class="mt-auto flex flex-wrap gap-2 pt-3">
							<a class="<?php echo esc_attr( KF_BTN_SECONDARY . ' h-9 px-4' ); ?>" href="<?php echo esc_url( get_permalink( $product->get_id() ) ); ?>"<?php echo kf_track_attrs( 'cta_click', 'view_product', $product->get_id(), $product->get_name(), 'post_page' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?>><?php echo esc_html( kf_text( 'kf_label_view' ) ); ?></a>
							<a aria-label="<?php echo esc_attr( kf_text( 'kf_label_buy' ) . ' ' . $product->get_name() ); ?>" href="<?php echo esc_url( kf_order_url( $product->get_id() ) ); ?>" rel="noopener noreferrer" target="_blank"<?php echo kf_track_attrs( 'cta_click', 'buy', $product->get_id(), $product->get_name(), 'post_page', (float) $product->get_price() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?> class="<?php echo esc_attr( KF_BTN_PRIMARY . ' kf-cta h-9 px-4' ); ?>">
								<?php echo kf_icon( 'send' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>
								<?php echo esc_html( kf_text( 'kf_label_buy' ) ); ?>
							</a>
						</div>
					</div>
				</aside>
			<?php endif; ?>
		</div>
	</article>
	<?php
endwhile;

$related = new WP_Query(
	array(
		'post__not_in'        => array( get_the_ID() ),
		'posts_per_page'      => 3,
		'no_found_rows'       => true,
		'ignore_sticky_posts' => true,
	)
);
if ( $related->have_posts() ) :
	?>
	<section class="mt-10 pb-16">
		<h2 class="font-display text-2xl"><?php echo esc_html( kf_text( 'kf_label_related' ) ); ?></h2>
		<div class="mt-4 grid grid-cols-1 gap-6 sm:grid-cols-3">
			<?php
			while ( $related->have_posts() ) :
				$related->the_post();
				?>
				<a class="group block min-w-0" href="<?php the_permalink(); ?>"<?php echo kf_track_post_attrs( get_the_ID(), get_the_title(), 'post_related' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?>>
					<div class="aspect-[4/3] overflow-hidden bg-muted">
						<?php if ( has_post_thumbnail() ) : ?>
							<?php the_post_thumbnail( 'large', array( 'class' => 'size-full object-cover transition-transform duration-500 group-hover:scale-105' ) ); ?>
						<?php else : ?>
							<div class="flex size-full items-center justify-center text-primary/40"><?php echo kf_icon( 'flower2', 'size-12' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?></div>
						<?php endif; ?>
					</div>
					<h3 class="mt-3 font-display text-xl transition-colors group-hover:text-primary"><?php the_title(); ?></h3>
				</a>
			<?php endwhile; ?>
		</div>
	</section>
	<?php
endif;
wp_reset_postdata();

get_footer();
