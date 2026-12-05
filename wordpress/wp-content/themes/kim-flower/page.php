<?php
/**
 * Generic page.
 *
 * @package kim_flower
 */

get_header();
while ( have_posts() ) :
	the_post();
	?>
	<article id="post-<?php the_ID(); ?>" <?php post_class( 'mx-auto mt-8 max-w-2xl' ); ?>>
		<h1 class="font-display text-4xl leading-tight"><?php the_title(); ?></h1>
		<div class="kf-entry mt-6 text-lg leading-relaxed">
			<?php the_content(); ?>
		</div>
	</article>
	<?php
endwhile;
get_footer();
