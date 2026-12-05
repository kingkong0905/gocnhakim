<?php
/**
 * SEO for product and blog post pages.
 *
 * Products: Gemini stores the SEO title and meta description on each product (_kf_seo_title and _kf_seo_description).
 * Blog posts: the same two fields, set in the post editor. When they are empty, the post's title and excerpt are used.
 * Both kinds of page get the page title, a meta description, Open Graph and Twitter tags, and structured data.
 *
 * @package kim_flower
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Page language: the site's text is Vietnamese, so the page says lang="vi" even when WordPress is installed in English.
 *
 * @param string $output Attributes WordPress would print on the <html> tag.
 * @return string
 */
function kim_flower_html_lang( $output ) {
	if ( is_admin() ) {
		return $output;
	}
	return preg_replace( '/lang="[^"]*"/', 'lang="vi"', $output, 1 );
}
add_filter( 'language_attributes', 'kim_flower_html_lang' );

/**
 * Page title: the SEO title, followed by the site name. Other pages keep the normal title.
 *
 * @param string $title Title WordPress would use.
 * @return string
 */
function kim_flower_seo_title( $title ) {
	if ( is_singular( 'post' ) ) {
		return kim_flower_seo_post_title( get_queried_object_id() ) . ' | ' . get_bloginfo( 'name' );
	}
	if ( ! is_singular( 'product' ) ) {
		return $title;
	}

	$seo = (string) get_post_meta( get_queried_object_id(), '_kf_seo_title', true );
	if ( '' === $seo ) {
		return $title;
	}

	return $seo . ' | ' . get_bloginfo( 'name' );
}
add_filter( 'pre_get_document_title', 'kim_flower_seo_title' );

/**
 * SEO title of a blog post: its own, or its title.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function kim_flower_seo_post_title( $post_id ) {
	$seo = trim( (string) get_post_meta( $post_id, '_kf_seo_title', true ) );
	return '' !== $seo ? $seo : get_the_title( $post_id );
}

/**
 * Meta description of a blog post, at most 160 characters: its own SEO description, else its excerpt, else the start
 * of its text. Cut at a word.
 *
 * @param int $post_id Post ID.
 * @return string Empty when the post has no text.
 */
function kim_flower_seo_post_description( $post_id ) {
	$text = trim( (string) get_post_meta( $post_id, '_kf_seo_description', true ) );
	if ( '' === $text ) {
		$text = has_excerpt( $post_id ) ? get_the_excerpt( $post_id ) : get_post_field( 'post_content', $post_id );
	}

	$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( (string) $text ) ) ) );
	if ( mb_strlen( $text ) <= 160 ) {
		return $text;
	}

	$cut   = mb_substr( $text, 0, 157 );
	$space = mb_strrpos( $cut, ' ' );
	if ( false !== $space && $space > 100 ) {
		$cut = mb_substr( $cut, 0, $space );
	}
	return rtrim( $cut, " ,.;:-" ) . '…';
}

/**
 * Meta description, Open Graph, Twitter tags and structured data (JSON-LD) for a blog post.
 *
 * @param int $id Post ID.
 */
function kim_flower_seo_post_head( $id ) {
	$url         = get_permalink( $id );
	$title       = kim_flower_seo_post_title( $id );
	$description = kim_flower_seo_post_description( $id );
	$site        = get_bloginfo( 'name' );
	$published   = get_post_time( 'c', true, $id );
	$modified    = get_post_modified_time( 'c', true, $id );

	$image_id = (int) get_post_thumbnail_id( $id );
	$image    = $image_id ? (string) wp_get_attachment_image_url( $image_id, 'large' ) : '';
	$alt      = $image_id ? (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ) : '';
	if ( '' === $alt ) {
		$alt = get_the_title( $id );
	}

	$tags = array();
	if ( '' !== $description ) {
		$tags[] = '<meta name="description" content="' . esc_attr( $description ) . '">';
	}
	$tags[] = '<meta property="og:type" content="article">';
	$tags[] = '<meta property="og:title" content="' . esc_attr( $title ) . '">';
	$tags[] = '<meta property="og:description" content="' . esc_attr( $description ) . '">';
	$tags[] = '<meta property="og:url" content="' . esc_url( $url ) . '">';
	$tags[] = '<meta property="og:site_name" content="' . esc_attr( $site ) . '">';
	$tags[] = '<meta property="og:locale" content="vi_VN">';
	$tags[] = '<meta property="article:published_time" content="' . esc_attr( $published ) . '">';
	$tags[] = '<meta property="article:modified_time" content="' . esc_attr( $modified ) . '">';
	if ( '' !== $image ) {
		$tags[] = '<meta property="og:image" content="' . esc_url( $image ) . '">';
		$tags[] = '<meta property="og:image:alt" content="' . esc_attr( $alt ) . '">';
	}
	$tags[] = '<meta name="twitter:card" content="' . ( '' !== $image ? 'summary_large_image' : 'summary' ) . '">';
	$tags[] = '<meta name="twitter:title" content="' . esc_attr( $title ) . '">';
	$tags[] = '<meta name="twitter:description" content="' . esc_attr( $description ) . '">';
	if ( '' !== $image ) {
		$tags[] = '<meta name="twitter:image" content="' . esc_url( $image ) . '">';
		$tags[] = '<meta name="twitter:image:alt" content="' . esc_attr( $alt ) . '">';
	}
	foreach ( $tags as $tag ) {
		echo $tag . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each value is escaped above.
	}

	// Structured data: the article, its publisher, the product it is about (if any), and the breadcrumb trail.
	$organization = array(
		'@type' => 'Organization',
		'name'  => $site,
		'url'   => home_url( '/' ),
	);
	$article = array(
		'@type'            => 'BlogPosting',
		'@id'              => $url . '#post',
		'headline'         => $title,
		'url'              => $url,
		'mainEntityOfPage' => $url,
		'datePublished'    => $published,
		'dateModified'     => $modified,
		'inLanguage'       => 'vi',
		'author'           => $organization,
		'publisher'        => $organization,
	);
	if ( '' !== $description ) {
		$article['description'] = $description;
	}
	if ( '' !== $image ) {
		$article['image'] = $image;
	}
	$product_id = (int) get_post_meta( $id, '_kf_product_id', true );
	$product    = $product_id && class_exists( 'WooCommerce' ) ? wc_get_product( $product_id ) : null;
	if ( $product ) {
		$article['about'] = array(
			'@type' => 'Product',
			'name'  => $product->get_name(),
			'url'   => get_permalink( $product->get_id() ),
		);
	}

	$breadcrumbs = array(
		array(
			'@type'    => 'ListItem',
			'position' => 1,
			'name'     => $site,
			'item'     => home_url( '/' ),
		),
		array(
			'@type'    => 'ListItem',
			'position' => 2,
			'name'     => kf_text( 'kf_label_blog_tab' ),
			'item'     => kf_blog_url(),
		),
		array(
			'@type'    => 'ListItem',
			'position' => 3,
			'name'     => $title,
			'item'     => $url,
		),
	);

	$graph = array(
		'@context' => 'https://schema.org',
		'@graph'   => array(
			$article,
			array(
				'@type'           => 'BreadcrumbList',
				'itemListElement' => $breadcrumbs,
			),
		),
	);
	$json = wp_json_encode( $graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	echo '<script type="application/ld+json">' . str_replace( '</', '<\/', (string) $json ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON, with "</" escaped.
}

/**
 * Meta description and Open Graph tags for product and post pages.
 */
function kim_flower_seo_head() {
	if ( is_singular( 'post' ) ) {
		kim_flower_seo_post_head( get_queried_object_id() );
		return;
	}
	if ( ! is_singular( 'product' ) ) {
		return;
	}

	$id          = get_queried_object_id();
	$description = (string) get_post_meta( $id, '_kf_seo_description', true );
	if ( '' === $description ) {
		return;
	}

	$title = (string) get_post_meta( $id, '_kf_seo_title', true );
	if ( '' === $title ) {
		$title = get_the_title( $id );
	}
	$image = get_the_post_thumbnail_url( $id, 'large' );

	echo '<meta name="description" content="' . esc_attr( $description ) . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	echo '<meta property="og:type" content="product">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup.
	echo '<meta property="og:title" content="' . esc_attr( $title ) . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	echo '<meta property="og:description" content="' . esc_attr( $description ) . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	echo '<meta property="og:url" content="' . esc_url( get_permalink( $id ) ) . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	if ( $image ) {
		echo '<meta property="og:image" content="' . esc_url( $image ) . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
}
add_action( 'wp_head', 'kim_flower_seo_head', 5 );

/**
 * Post editor: SEO title and meta description for search results.
 */
function kim_flower_post_seo_box() {
	add_meta_box(
		'kf_post_seo',
		__( 'SEO for search results', 'kim-flower' ),
		'kim_flower_post_seo_html',
		'post',
		'normal'
	);
}
add_action( 'add_meta_boxes', 'kim_flower_post_seo_box' );

/**
 * @param WP_Post $post Post being edited.
 */
function kim_flower_post_seo_html( $post ) {
	wp_nonce_field( 'kf_post_seo', 'kf_post_seo_nonce' );

	$title = (string) get_post_meta( $post->ID, '_kf_seo_title', true );
	$desc  = (string) get_post_meta( $post->ID, '_kf_seo_description', true );

	echo '<p><label for="kf_seo_title"><strong>' . esc_html__( 'SEO title', 'kim-flower' ) . '</strong></label><br>';
	echo '<input type="text" id="kf_seo_title" name="kf_seo_title" class="widefat" maxlength="70" value="' . esc_attr( $title ) . '"></p>';
	echo '<p class="description">' . esc_html__( 'About 60 characters or fewer. Leave empty to use the post title.', 'kim-flower' ) . '</p>';

	echo '<p><label for="kf_seo_description"><strong>' . esc_html__( 'Meta description', 'kim-flower' ) . '</strong></label><br>';
	echo '<textarea id="kf_seo_description" name="kf_seo_description" class="widefat" rows="3" maxlength="160">' . esc_textarea( $desc ) . '</textarea></p>';
	echo '<p class="description">' . esc_html__( '160 characters or fewer. Leave empty to use the excerpt, or the start of the post.', 'kim-flower' ) . '</p>';
}

/**
 * @param int $post_id Post ID.
 */
function kim_flower_save_post_seo( $post_id ) {
	if ( ! isset( $_POST['kf_post_seo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kf_post_seo_nonce'] ) ), 'kf_post_seo' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$title = isset( $_POST['kf_seo_title'] ) ? sanitize_text_field( wp_unslash( $_POST['kf_seo_title'] ) ) : '';
	$desc  = isset( $_POST['kf_seo_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['kf_seo_description'] ) ) : '';

	if ( '' !== $title ) {
		update_post_meta( $post_id, '_kf_seo_title', $title );
	} else {
		delete_post_meta( $post_id, '_kf_seo_title' );
	}
	if ( '' !== $desc ) {
		update_post_meta( $post_id, '_kf_seo_description', $desc );
	} else {
		delete_post_meta( $post_id, '_kf_seo_description' );
	}
}
add_action( 'save_post_post', 'kim_flower_save_post_seo' );
