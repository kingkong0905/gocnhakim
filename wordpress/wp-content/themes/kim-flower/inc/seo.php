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

	return kim_flower_seo_product_title( get_queried_object_id() ) . ' | ' . get_bloginfo( 'name' );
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

	return kim_flower_seo_trim( $text );
}

/**
 * A text as a meta description: plain text, at most 160 characters, cut at a word.
 *
 * @param string $text Text, may contain HTML.
 * @return string
 */
function kim_flower_seo_trim( $text ) {
	// Links go (the "view on Instagram" link is not part of the description). Other tags become spaces, so words
	// from different lines do not run together.
	$text = (string) preg_replace( '#<a\b[^>]*>.*?</a>#is', ' ', (string) $text );
	$text = strip_shortcodes( $text );
	$text = html_entity_decode( (string) preg_replace( '/<[^>]*>/', ' ', $text ), ENT_QUOTES, 'UTF-8' );
	$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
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
 * SEO title of a product: the title Gemini wrote, or the product name.
 *
 * @param int $product_id Product ID.
 * @return string
 */
function kim_flower_seo_product_title( $product_id ) {
	$seo = trim( (string) get_post_meta( $product_id, '_kf_seo_title', true ) );
	return '' !== $seo ? $seo : get_the_title( $product_id );
}

/**
 * Meta description of a product, at most 160 characters: the description Gemini wrote, else the short description,
 * else the start of the description, else the name with the tagline.
 *
 * @param int $product_id Product ID.
 * @return string
 */
function kim_flower_seo_product_description( $product_id ) {
	$text    = trim( (string) get_post_meta( $product_id, '_kf_seo_description', true ) );
	$product = '' === $text && function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
	if ( $product ) {
		$text = $product->get_short_description() ? $product->get_short_description() : $product->get_description();
	}

	$text = kim_flower_seo_trim( $text );
	if ( '' === $text ) {
		$text = get_the_title( $product_id ) . ' – ' . get_bloginfo( 'name' ) . '. ' . kf_text( 'kf_tagline_secondary' ) . '.';
	}
	return $text;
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
		$tags = array_merge( $tags, kim_flower_image_size_tags( $image_id ) );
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
 * Return policy sent to Google with each product's offer. The value comes from Appearance > Customize > Shop profile.
 * Empty = not stated, so nothing is sent. A number = the days a customer has to return an item (0 = same day).
 *
 * @return array|null MerchantReturnPolicy node, or null when the owner has not set a value.
 */
function kim_flower_seo_return_policy() {
	$days = kf_text( 'kf_return_days' );
	if ( ! preg_match( '/^\d{1,3}$/', $days ) ) {
		return null;
	}
	// The policy page holds the details (for example, a 2-hour window for damaged or wrong items).
	return array(
		'@type'                => 'MerchantReturnPolicy',
		'applicableCountry'    => 'VN',
		'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
		'merchantReturnDays'   => (int) $days,
		'merchantReturnLink'   => home_url( '/chinh-sach-doi-tra-bao-hanh-san-pham-goc-nha-kim/' ),
	);
}

/**
 * Shipping sent to Google with each product's offer: the delivery promise shown on the product page, 1 to 2 hours
 * within the inner city of Ho Chi Minh City. No fee is sent, because the delivery service calculates the fee per order.
 *
 * @return array OfferShippingDetails node.
 */
function kim_flower_seo_shipping_details() {
	return array(
		'@type'               => 'OfferShippingDetails',
		'shippingDestination' => array(
			'@type'          => 'DefinedRegion',
			'addressCountry' => 'VN',
			'addressRegion'  => 'SG', // Thành phố Hồ Chí Minh, ISO 3166-2:VN. A region code cannot express inner districts only.
		),
		'deliveryTime'        => array(
			'@type'       => 'ShippingDeliveryTime',
			'transitTime' => array(
				'@type'    => 'QuantitativeValue',
				'minValue' => 1,
				'maxValue' => 2,
				'unitCode' => 'HUR',
			),
		),
	);
}

/**
 * Meta description, Open Graph, Twitter tags and structured data (JSON-LD) for a product.
 *
 * @param int $id Product ID.
 */
function kim_flower_seo_product_head( $id ) {
	$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
	if ( ! $product ) {
		return;
	}

	$url         = get_permalink( $id );
	$title       = kim_flower_seo_product_title( $id );
	$name        = $product->get_name();
	$description = kim_flower_seo_product_description( $id );
	$site        = get_bloginfo( 'name' );
	$price       = (string) $product->get_price();

	$image_ids = array_slice( kf_product_image_ids( $product ), 0, 5 );
	$images    = array();
	foreach ( $image_ids as $image_id ) {
		$image_url = (string) wp_get_attachment_image_url( $image_id, 'large' );
		if ( '' !== $image_url ) {
			$images[] = $image_url;
		}
	}
	$image = $images ? $images[0] : '';
	$alt   = $image_ids ? (string) get_post_meta( $image_ids[0], '_wp_attachment_image_alt', true ) : '';
	if ( '' === $alt ) {
		$alt = $name;
	}

	$tags = array(
		'<meta name="description" content="' . esc_attr( $description ) . '">',
		'<meta property="og:type" content="product">',
		'<meta property="og:title" content="' . esc_attr( $title ) . '">',
		'<meta property="og:description" content="' . esc_attr( $description ) . '">',
		'<meta property="og:url" content="' . esc_url( $url ) . '">',
		'<meta property="og:site_name" content="' . esc_attr( $site ) . '">',
		'<meta property="og:locale" content="vi_VN">',
		'<meta property="product:availability" content="instock">',
	);
	if ( '' !== $price ) {
		$tags[] = '<meta property="product:price:amount" content="' . esc_attr( $price ) . '">';
		$tags[] = '<meta property="product:price:currency" content="VND">';
	}
	if ( '' !== $image ) {
		$tags[] = '<meta property="og:image" content="' . esc_url( $image ) . '">';
		$tags[] = '<meta property="og:image:alt" content="' . esc_attr( $alt ) . '">';
		$tags = array_merge( $tags, kim_flower_image_size_tags( $image_ids[0] ) );
	}
	$tags[] = '<meta name="twitter:card" content="' . ( '' !== $image ? 'summary_large_image' : 'summary' ) . '">';
	$tags[] = '<meta name="twitter:title" content="' . esc_attr( $title ) . '">';
	$tags[] = '<meta name="twitter:description" content="' . esc_attr( $description ) . '">';
	if ( '' !== $image ) {
		$tags[] = '<meta name="twitter:image" content="' . esc_url( $image ) . '">';
	}
	foreach ( $tags as $tag ) {
		echo $tag . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each value is escaped above.
	}

	// Structured data: the product with its photos and price, and the breadcrumb trail.
	$organization = array(
		'@type' => 'Organization',
		'name'  => $site,
		'url'   => home_url( '/' ),
	);
	$node = array(
		'@type'       => 'Product',
		'@id'         => $url . '#product',
		'name'        => $name,
		'description' => $description,
		'url'         => $url,
		'brand'       => array(
			'@type' => 'Brand',
			'name'  => $site,
		),
	);
	if ( $images ) {
		$node['image'] = $images;
	}
	if ( '' !== $price ) {
		$amount         = (float) $price;
		$node['offers'] = array(
			'@type'         => 'Offer',
			'url'           => $url,
			'priceCurrency' => 'VND',
			'price'         => floor( $amount ) === $amount ? (int) $amount : $amount,
			'availability'  => 'https://schema.org/InStock',
			'itemCondition' => 'https://schema.org/NewCondition',
			'seller'        => $organization,
		);
		$return_policy = kim_flower_seo_return_policy();
		if ( $return_policy ) {
			$node['offers']['hasMerchantReturnPolicy'] = $return_policy;
		}
		$node['offers']['shippingDetails'] = kim_flower_seo_shipping_details();
	}

	// Google needs an offer with a price for a Product. A product without a price ("Liên hệ") gets only the
	// breadcrumb, not a Product entry that Search Console would report as invalid.
	$graph_items = '' !== $price ? array( $node ) : array();
	$graph_items[] = array(
		'@type'           => 'BreadcrumbList',
		'itemListElement' => array(
			array(
				'@type'    => 'ListItem',
				'position' => 1,
				'name'     => $site,
				'item'     => home_url( '/' ),
			),
			array(
				'@type'    => 'ListItem',
				'position' => 2,
				'name'     => $name,
				'item'     => $url,
			),
		),
	);

	$graph = array(
		'@context' => 'https://schema.org',
		'@graph'   => $graph_items,
	);
	$json = wp_json_encode( $graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	echo '<script type="application/ld+json">' . str_replace( '</', '<\/', (string) $json ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON, with "</" escaped.
}

/**
 * Meta description, Open Graph and structured data for product and post pages.
 */
function kim_flower_seo_head() {
	$fb_app_id = preg_replace( '/\D/', '', kf_text( 'kf_fb_app_id' ) );
	if ( '' !== $fb_app_id ) {
		echo '<meta property="fb:app_id" content="' . esc_attr( $fb_app_id ) . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	if ( is_front_page() ) {
		kim_flower_seo_home_head();
		return;
	}
	if ( is_singular( 'post' ) ) {
		kim_flower_seo_post_head( get_queried_object_id() );
		return;
	}
	if ( is_singular( 'product' ) ) {
		kim_flower_seo_product_head( get_queried_object_id() );
	}
}
add_action( 'wp_head', 'kim_flower_seo_head', 5 );

/**
 * Meta description of the home page: the owner's text from Appearance > Customize > Shop profile.
 */
function kim_flower_seo_home_head() {
	$description = kim_flower_seo_trim( kf_text( 'kf_home_description' ) );
	if ( '' !== $description ) {
		echo '<meta name="description" content="' . esc_attr( $description ) . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
}

/**
 * Post editor: SEO title and meta description for search results.
 */
function kim_flower_post_seo_box() {
	foreach ( array( 'post', 'product' ) as $kf_type ) {
		add_meta_box(
			'kf_post_seo',
			__( 'SEO for search results', 'kim-flower' ),
			'kim_flower_post_seo_html',
			$kf_type,
			'normal'
		);
	}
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
	echo '<p class="description">' . esc_html__( 'About 60 characters or fewer. Leave empty to use the title.', 'kim-flower' ) . '</p>';

	echo '<p><label for="kf_seo_description"><strong>' . esc_html__( 'Meta description', 'kim-flower' ) . '</strong></label><br>';
	echo '<textarea id="kf_seo_description" name="kf_seo_description" class="widefat" rows="3" maxlength="160">' . esc_textarea( $desc ) . '</textarea></p>';
	echo '<p class="description">' . esc_html__( '160 characters or fewer. Leave empty to use the excerpt or the start of the text.', 'kim-flower' ) . '</p>';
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
add_action( 'save_post_product', 'kim_flower_save_post_seo' );

/**
 * Width and height of the large size, for og:image:width and og:image:height (link previews use them).
 *
 * @param int $attachment_id Attachment ID, or 0.
 * @return string[]
 */
function kim_flower_image_size_tags( $attachment_id ) {
	$size = $attachment_id ? wp_get_attachment_image_src( (int) $attachment_id, 'large' ) : false;
	if ( ! $size ) {
		return array();
	}
	return array(
		'<meta property="og:image:width" content="' . (int) $size[1] . '">',
		'<meta property="og:image:height" content="' . (int) $size[2] . '">',
	);
}

/**
 * Alt text for a featured image: the alt text in the media library, or the title of the post the image belongs to.
 *
 * @param int $thumbnail_id Attachment ID of the featured image.
 * @return string
 */
function kim_flower_thumb_alt( $thumbnail_id ) {
	$alt = $thumbnail_id ? (string) get_post_meta( (int) $thumbnail_id, '_wp_attachment_image_alt', true ) : '';
	return '' !== $alt ? $alt : get_the_title();
}

/**
 * Every image WordPress outputs for an attachment gets alt text when the media library has none: the title of the
 * post the image is attached to. Decorative images that set their own alt text are not changed.
 *
 * @param array   $attr       Attributes of the image tag.
 * @param WP_Post $attachment Attachment.
 * @return array
 */
function kim_flower_image_attr_alt( $attr, $attachment ) {
	if ( ! empty( $attr['alt'] ) || ! $attachment instanceof WP_Post || 0 === (int) $attachment->post_parent ) {
		return $attr;
	}
	$attr['alt'] = get_the_title( (int) $attachment->post_parent );
	return $attr;
}
add_filter( 'wp_get_attachment_image_attributes', 'kim_flower_image_attr_alt', 10, 2 );

/**
 * Images in a blog post's text that have no alt text (the editor left it empty) get the post's title.
 * An image with its own alt text is not changed.
 *
 * @param string $content Post content.
 * @return string
 */
function kim_flower_content_image_alt( $content ) {
	if ( false === strpos( (string) $content, '<img' ) || ! in_the_loop() ) {
		return $content;
	}
	return preg_replace_callback(
		'/<img\b[^>]*>/i',
		static function ( $match ) {
			$tag = $match[0];
			if ( preg_match( '/\salt="[^"]+"/i', $tag ) ) {
				return $tag;
			}

			$alt = '';
			if ( preg_match( '/wp-image-(\d+)/', $tag, $id ) ) {
				$alt = (string) get_post_meta( (int) $id[1], '_wp_attachment_image_alt', true );
			}
			if ( '' === $alt ) {
				$alt = get_the_title();
			}
			$alt = ' alt="' . esc_attr( $alt ) . '"';

			if ( preg_match( '/\salt=""/i', $tag ) ) {
				return preg_replace( '/\salt=""/i', $alt, $tag, 1 );
			}
			return preg_replace( '/<img\b/i', '<img' . $alt, $tag, 1 );
		},
		(string) $content
	);
}
add_filter( 'the_content', 'kim_flower_content_image_alt', 20 );


/**
 * Shop and blog pages after the first (?kf_page=2, 3, ...) are thin listing pages. They are not indexed (noindex,
 * follow), so Google follows their links to the products and posts without spending crawl budget on the listings.
 * Each of them points at itself as its canonical address.
 *
 * @return string|null Address of the listing, or null when this is not a paginated listing.
 */
function kim_flower_paged_listing_base() {
	if ( kf_current_page() < 2 ) {
		return null;
	}
	if ( is_front_page() ) {
		return kf_shop_url();
	}
	if ( is_home() ) {
		return kf_blog_url();
	}
	return null;
}

/**
 * @param array $robots Robots directives WordPress would print.
 * @return array
 */
function kim_flower_paged_robots( $robots ) {
	if ( null === kim_flower_paged_listing_base() ) {
		return $robots;
	}
	unset( $robots['index'] );
	$robots['noindex'] = true;
	$robots['follow']  = true;
	return $robots;
}
add_filter( 'wp_robots', 'kim_flower_paged_robots' );

// On paginated listings the canonical points at the listing page itself, not at the first page.
remove_action( 'wp_head', 'rel_canonical' );

function kim_flower_canonical() {
	$base = kim_flower_paged_listing_base();
	if ( null === $base ) {
		rel_canonical();
		return;
	}
	echo '<link rel="canonical" href="' . esc_url( add_query_arg( 'kf_page', kf_current_page(), $base ) ) . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
}
add_action( 'wp_head', 'kim_flower_canonical' );
