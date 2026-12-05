<?php
/**
 * Fallback template. Lists the latest posts.
 *
 * @package kim_flower
 */

get_header();
get_template_part( 'template-parts/profile' );
get_template_part( 'template-parts/tabs', null, array( 'active' => 'blog' ) );
get_template_part( 'template-parts/post-list' );
get_footer();
