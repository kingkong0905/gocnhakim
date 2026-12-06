<?php
/**
 * Blog list: post cards in the design's grid. 6 posts are shown first. More load when the visitor scrolls down.
 * Used by home.php and index.php.
 *
 * @package kim_flower
 */

$kf_paged = kf_current_page();
$kf_posts = new WP_Query(
	array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'posts_per_page'      => 6,
		'paged'               => $kf_paged,
		'ignore_sticky_posts' => true,
	)
);
?>
<?php if ( $kf_posts->have_posts() ) : ?>
	<div class="mt-8 grid grid-cols-1 gap-6 sm:grid-cols-3" data-kf-grid>
		<?php
		while ( $kf_posts->have_posts() ) :
			$kf_posts->the_post();
			?>
			<a class="group block min-w-0" href="<?php the_permalink(); ?>"<?php echo kf_track_post_attrs( get_the_ID(), get_the_title(), 'blog_list' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?>>
				<div class="aspect-[4/3] overflow-hidden bg-muted">
					<?php if ( has_post_thumbnail() ) : ?>
						<?php the_post_thumbnail( 'large', array( 'class' => 'size-full object-cover transition-transform duration-500 group-hover:scale-105', 'sizes' => '(min-width: 640px) 33vw, 100vw', 'alt' => kim_flower_thumb_alt( get_post_thumbnail_id() ), 'loading' => $kf_posts->current_post < 3 && 1 === $kf_paged ? 'eager' : 'lazy' ) ); ?>
					<?php else : ?>
						<div class="flex size-full items-center justify-center text-primary/40"><?php echo kf_icon( 'flower2', 'size-12' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?></div>
					<?php endif; ?>
				</div>
				<h2 class="mt-3 font-display text-xl transition-colors group-hover:text-primary"><?php the_title(); ?></h2>
				<time class="mt-1 block text-xs text-muted-foreground" datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time>
			</a>
		<?php endwhile; ?>
	</div>
	<?php
	wp_reset_postdata();
	kf_load_more_sentinel( $kf_posts->max_num_pages, $kf_paged );
	?>
<?php else : ?>
	<p class="py-12 text-center text-muted-foreground"><?php echo esc_html( kf_text( 'kf_label_no_posts' ) ); ?></p>
<?php endif; ?>
