<?php
/**
 * Helpers for the Kim Flower templates: text from Appearance > Customize, URLs, shop data and the product card.
 *
 * @package kim_flower
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Button classes from the design. */
const KF_BTN_PRIMARY   = 'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium cursor-pointer transition-colors focus-visible:outline-hidden focus-visible:ring-1 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50 disabled:cursor-not-allowed [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0 bg-primary text-primary-foreground shadow hover:bg-primary/90 h-9 px-4 py-2';
const KF_BTN_SECONDARY = 'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium cursor-pointer transition-colors focus-visible:outline-hidden focus-visible:ring-1 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50 disabled:cursor-not-allowed [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0 border border-input bg-background shadow-sm hover:bg-accent hover:text-accent-foreground h-9 px-4 py-2';

/**
 * Every piece of visible text the owner can change in Appearance > Customize.
 * The values here are the defaults, used until the owner saves something else.
 *
 * @return array<string,string> Setting ID => default text.
 */
function kf_text_defaults() {
	return array(
		'kf_instagram_handle'  => '',
		'kf_instagram_url'     => '',
		'kf_tagline'           => '',
		'kf_tagline_secondary' => 'Chọn bó hoa · Đặt qua tin nhắn',
		'kf_home_description'  => 'Hoa tươi giao hỏa tốc nội thành TP.HCM. Chọn bó hoa trong cửa hàng, mua ngay, gọi hoặc đặt qua Zalo để đặt hoa nhanh chóng.',
		'kf_followers'         => '',
		'kf_phone'             => '',
		'kf_ga_id'             => '',
		'kf_gtm_id'            => '',
		'kf_ads_id'            => '',
		'kf_ads_label'         => '',
		'kf_fb_app_id'         => '',
		'kf_label_shop_tab'    => 'Cửa hàng',
		'kf_label_blog_tab'    => 'Blog',
		'kf_label_message'     => 'Nhắn tin',
		'kf_label_products'    => 'sản phẩm',
		'kf_label_followers'   => 'người theo dõi',
		'kf_label_buy'         => 'Mua ngay',
		'kf_label_call'        => 'Gọi',
		'kf_label_zalo'        => 'Đặt qua Zalo',
		'kf_label_order_hint'  => 'Chọn Mua ngay hoặc Gọi để đặt hoa',
		'kf_label_contact'     => 'Liên hệ',
		'kf_label_description' => 'Mô tả',
		'kf_label_view'        => 'Xem bó hoa này',
		'kf_label_other'       => 'Những bó hoa khác',
		'kf_label_related'     => 'Bài viết khác',
		'kf_label_product_posts' => 'Bài viết về bó hoa này',
		'kf_label_back_shop'   => 'Về cửa hàng',
		'kf_label_back_blog'   => 'Về blog',
		'kf_label_photo_prev' => 'Ảnh trước',
		'kf_label_photo_next' => 'Ảnh sau',
		'kf_label_no_products' => 'Chưa có sản phẩm.',
		'kf_label_no_posts'    => 'Chưa có bài viết.',
		'kf_label_404_title'   => 'Không tìm thấy trang',
		'kf_label_404_text'    => 'Trang này không tồn tại hoặc đã được chuyển đi.',
	);
}

/**
 * Text from the Customizer. An empty value falls back to the default, so a button never loses its label.
 *
 * @param string $key Setting ID from kf_text_defaults().
 * @return string
 */
function kf_text( $key ) {
	$defaults = kf_text_defaults();
	$default  = isset( $defaults[ $key ] ) ? $defaults[ $key ] : '';
	$value    = trim( (string) get_theme_mod( $key, $default ) );
	return '' !== $value ? $value : $default;
}

/**
 * Instagram profile URL.
 */
function kf_profile_url() {
	$url = kf_text( 'kf_instagram_url' );
	if ( '' !== $url ) {
		return $url;
	}
	$handle = kf_handle();
	return '' !== $handle ? 'https://www.instagram.com/' . rawurlencode( $handle ) . '/' : 'https://www.instagram.com/';
}

function kf_handle() {
	$handle = kf_text( 'kf_instagram_handle' );
	if ( '' !== $handle ) {
		return $handle;
	}
	// No handle in the Customize settings: use the account username from WooCommerce > Instagram Sync.
	$settings = get_option( 'gocnhakim_ig_settings', array() );
	if ( is_array( $settings ) ) {
		foreach ( array( 'apify_username', 'ig_username' ) as $key ) {
			if ( ! empty( $settings[ $key ] ) ) {
				return (string) $settings[ $key ];
			}
		}
	}
	return '';
}

function kf_tagline() {
	return kf_text( 'kf_tagline' );
}

/**
 * Follower count for the shop: the text from Appearance > Customize when one is typed, otherwise the count
 * synced from Instagram.
 *
 * @return string Empty when neither is set.
 */
function kf_followers() {
	$text = kf_text( 'kf_followers' );
	if ( '' !== $text ) {
		return $text;
	}
	$count = (int) get_option( 'gocnhakim_ig_followers', 0 );
	return $count > 0 ? kf_format_count( $count ) : '';
}

/**
 * 2437 becomes 2.4k, 1000000 becomes 1M.
 *
 * @param int $count Number.
 * @return string
 */
function kf_format_count( $count ) {
	if ( $count >= 1000000 ) {
		return rtrim( rtrim( number_format( $count / 1000000, 1, '.', '' ), '0' ), '.' ) . 'M';
	}
	if ( $count >= 1000 ) {
		return rtrim( rtrim( number_format( $count / 1000, 1, '.', '' ), '0' ), '.' ) . 'k';
	}
	return (string) $count;
}

/**
 * Link for the Call button: tel: with the digits of the number from Appearance > Customize.
 *
 * @return string Empty when no number is set.
 */
function kf_phone_link() {
	$digits = preg_replace( '/[^0-9+]/', '', kf_text( 'kf_phone' ) );
	return preg_match( '/[0-9]/', $digits ) ? 'tel:' . $digits : '';
}

/**
 * Link for the Zalo button: zalo.me with the digits of the same phone number (Appearance > Customize).
 *
 * @return string Empty when no number is set.
 */
function kf_zalo_link() {
	$digits = preg_replace( '/[^0-9]/', '', kf_text( 'kf_phone' ) );
	return '' !== $digits ? 'https://zalo.me/' . $digits : '';
}

/**
 * URL of the shop page: the static front page, or the home page as a fallback. get_permalink() returns false when the
 * page was deleted, and an empty link would reload the current page, so the fallback is used then too.
 */
function kf_shop_url() {
	$front = (int) get_option( 'page_on_front' );
	$url   = $front ? get_permalink( $front ) : '';
	return $url ? $url : home_url( '/' );
}

/**
 * URL of the blog page: the posts page. When it is missing (not set, or deleted), the home page is used if it lists
 * the posts, otherwise /posts/.
 */
function kf_blog_url() {
	$posts_page = (int) get_option( 'page_for_posts' );
	$url        = $posts_page ? get_permalink( $posts_page ) : '';
	if ( $url ) {
		return $url;
	}
	return 'posts' === get_option( 'show_on_front' ) ? home_url( '/' ) : home_url( '/posts/' );
}

/**
 * Link of a product card: its product page.
 *
 * @param WC_Product $product Product.
 * @return string
 */
function kf_card_url( $product ) {
	return get_permalink( $product->get_id() );
}

/**
 * Where "buy now" goes: the Instagram post the product was imported from.
 *
 * @param int $product_id Product ID.
 * @return string
 */
function kf_order_url( $product_id ) {
	$permalink = (string) get_post_meta( $product_id, '_ig_permalink', true );
	return '' !== $permalink ? $permalink : kf_profile_url();
}

/**
 * Two letters for the avatar when no photo is set.
 */
function kf_initials() {
	$words = preg_split( '/\s+/u', trim( get_bloginfo( 'name' ) ) );
	$text  = '';
	foreach ( (array) $words as $word ) {
		if ( '' !== $word ) {
			$text .= mb_strtoupper( mb_substr( $word, 0, 1 ) );
		}
	}
	return mb_substr( $text, 0, 2 );
}

/**
 * Product photo, or a flower icon when the product has no image yet.
 *
 * @param int    $product_id Product ID.
 * @param string $size       Image size.
 * @param string $alt        Alt text.
 * @param string $class      Image classes.
 */
function kf_product_image( $product_id, $size, $alt, $class, $sizes = '', $loading = '' ) {
	if ( has_post_thumbnail( $product_id ) ) {
		$kf_attr = array(
				'class' => $class,
				'alt'   => $alt,
			);
			if ( '' !== $sizes ) {
				$kf_attr['sizes'] = $sizes;
			}
			if ( '' !== $loading ) {
				$kf_attr['loading'] = $loading; // 'lazy' below the fold, 'eager' for the first photos.
			}
			echo get_the_post_thumbnail( $product_id, $size, $kf_attr ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core markup.
		return;
	}
	echo '<div class="flex size-full items-center justify-center bg-muted text-primary/40">' . kf_icon( 'flower2', 'size-12' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup.
}

/**
 * Price HTML, or '' when the caption had no price.
 *
 * @param WC_Product $product Product.
 * @return string
 */
function kf_price_html( $product ) {
	if ( ! $product || '' === (string) $product->get_price() ) {
		return esc_html( kf_text( 'kf_label_contact' ) );
	}
	return wc_price( (float) $product->get_price() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wc_price escapes.
}

/**
 * Short description as plain text.
 *
 * @param WC_Product $product Product.
 * @return string
 */
function kf_subtitle( $product ) {
	return trim( wp_strip_all_tags( (string) $product->get_short_description() ) );
}

/**
 * One product in a grid. The full card matches the design's shop grid. The compact card (name and photo)
 * matches "Những bó hoa khác".
 *
 * @param WC_Product $product Product.
 * @param bool       $compact Show only the photo and name.
 */
function kf_product_card( $product, $compact = false, $loading = 'lazy', $list = 'shop' ) {
	$id    = $product->get_id();
	$name  = $product->get_name();
	$price = kf_price_html( $product );
	$subtitle = kf_subtitle( $product );
	?>
	<article class="flex min-w-0 flex-col">
		<a class="group block aspect-square w-full overflow-hidden bg-muted" href="<?php echo esc_url( kf_card_url( $product ) ); ?>"<?php echo kf_track_attrs( 'select_item', 'view_product', $id, $name, $list ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?>>
			<?php kf_product_image( $id, 'medium_large', $name, 'size-full object-cover transition-transform duration-500 group-hover:scale-105', '(min-width: 640px) 33vw, 50vw', $loading ); ?>
		</a>
		<div class="flex flex-1 flex-col p-2">
			<p class="truncate text-sm font-semibold"><?php echo esc_html( $name ); ?></p>
			<?php if ( ! $compact ) : ?>
				<?php if ( '' !== $subtitle ) : ?>
					<p class="truncate text-xs text-muted-foreground"><?php echo esc_html( $subtitle ); ?></p>
				<?php endif; ?>
				<?php if ( $price ) : ?>
					<p class="text-sm font-semibold"><?php echo $price; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wc_price escapes. ?></p>
				<?php endif; ?>
				<div class="mt-auto pt-2">
					<a aria-label="<?php echo esc_attr( kf_text( 'kf_label_buy' ) . ' ' . $name ); ?>" href="<?php echo esc_url( kf_order_url( $id ) ); ?>" rel="noopener noreferrer" target="_blank"<?php echo kf_track_attrs( 'cta_click', 'buy', $id, $name, $list, (float) $product->get_price() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?> class="<?php echo esc_attr( KF_BTN_PRIMARY . ' kf-cta w-full' ); ?>">
						<?php echo kf_icon( 'send' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>
						<?php echo esc_html( kf_text( 'kf_label_buy' ) ); ?>
					</a>
				</div>
			<?php endif; ?>
		</div>
	</article>
	<?php
}
