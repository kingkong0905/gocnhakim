<?php
/**
 * Single page template. Also used for the static front page.
 *
 * @package gocnhakim
 */

get_header();

while ( have_posts() ) :
	the_post();
	?>
	<article id="post-<?php the_ID(); ?>" <?php post_class( 'page' ); ?>>
		<h1 class="page__title"><?php the_title(); ?></h1>
		<div class="page__content">
			<?php the_content(); ?>
		</div>
	</article>
	<?php
endwhile;

get_footer();
