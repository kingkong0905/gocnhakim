<?php
/**
 * Appearance > Customize: shop profile, photo and all visible text.
 *
 * @package kim_flower
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings shown in the profile section and in the labels section.
 *
 * @return array<string,array<string,string>> Section => setting ID => label shown to the owner.
 */
function kim_flower_customizer_fields() {
	return array(
		'kim_flower_profile' => array(
			'kf_instagram_handle'  => __( 'Instagram handle (empty = username from WooCommerce > Instagram Sync)', 'kim-flower' ),
			'kf_instagram_url'     => __( 'Instagram profile URL (used by the message and buy buttons)', 'kim-flower' ),
			'kf_tagline'           => __( 'Tagline, first line (set it here: Appearance > Customize > Shop profile)', 'kim-flower' ),
			'kf_tagline_secondary' => __( 'Tagline, second line', 'kim-flower' ),
			'kf_home_description'  => __( 'Home page description for Google (meta description, 120 to 160 characters)', 'kim-flower' ),
			'kf_followers'         => __( 'Follower count (leave empty to use the count from Instagram)', 'kim-flower' ),
			'kf_phone'             => __( 'Call button phone number (for example 0901 234 567)', 'kim-flower' ),
			'kf_fb_app_id'         => __( 'Facebook App ID (optional, from developers.facebook.com)', 'kim-flower' ),
			'kf_return_days'       => __( 'Return window in days, sent to Google (0 = same day, for example 2 hours; empty = not stated)', 'kim-flower' ),
		),
		'kim_flower_analytics' => array(
			'kf_gtm_id' => __( 'Google Tag Manager container ID (GTM-XXXXXXX). Empty = no Tag Manager.', 'kim-flower' ),
			'kf_ga_id' => __( 'Google Analytics measurement ID (G-XXXXXXX). Empty = no tracking.', 'kim-flower' ),
			'kf_ads_id' => __( 'Google Ads ID (AW-XXXXXXXXX). Empty = no Google Ads tag.', 'kim-flower' ),
			'kf_ads_label' => __( 'Google Ads conversion label, for example AbC-D_eFgHi. Empty = no conversions.', 'kim-flower' ),
		),
		'kim_flower_labels'  => array(
			'kf_label_shop_tab'    => __( 'Shop tab', 'kim-flower' ),
			'kf_label_blog_tab'    => __( 'Blog tab', 'kim-flower' ),
			'kf_label_message'     => __( 'Message button (under the handle)', 'kim-flower' ),
			'kf_label_products'    => __( 'Product count, text after the number', 'kim-flower' ),
			'kf_label_followers'   => __( 'Follower count, text after the number', 'kim-flower' ),
			'kf_label_buy'         => __( 'Buy button', 'kim-flower' ),
			'kf_label_call'        => __( 'Call button', 'kim-flower' ),
			'kf_label_zalo'        => __( 'Zalo button', 'kim-flower' ),
			'kf_label_order_hint'  => __( 'Text under the buy button on the product page', 'kim-flower' ),
			'kf_label_contact'     => __( 'Price text when a product has no price', 'kim-flower' ),
			'kf_label_description' => __( 'Heading above the product description', 'kim-flower' ),
			'kf_label_view'        => __( 'View product button (on blog posts that link a product)', 'kim-flower' ),
			'kf_label_other'       => __( 'Heading: other products', 'kim-flower' ),
			'kf_label_related'     => __( 'Heading: other blog posts', 'kim-flower' ),
			'kf_label_product_posts' => __( 'Heading: blog posts about this product', 'kim-flower' ),
			'kf_label_back_shop'   => __( 'Link: back to the shop', 'kim-flower' ),
			'kf_label_back_blog'   => __( 'Link: back to the blog', 'kim-flower' ),
			'kf_label_photo_prev' => __( 'Product page: previous photo button (screen readers)', 'kim-flower' ),
			'kf_label_photo_next' => __( 'Product page: next photo button (screen readers)', 'kim-flower' ),
			'kf_label_no_products' => __( 'Message when the shop has no products', 'kim-flower' ),
			'kf_label_no_posts'    => __( 'Message when the blog has no posts', 'kim-flower' ),
			'kf_label_404_title'   => __( 'Page not found: heading', 'kim-flower' ),
			'kf_label_404_text'    => __( 'Page not found: text', 'kim-flower' ),
		),
	);
}

/**
 * @param WP_Customize_Manager $wp_customize Customizer.
 */
function kim_flower_customize_register( $wp_customize ) {
	$defaults = kf_text_defaults();

	$wp_customize->add_section(
		'kim_flower_profile',
		array(
			'title'    => __( 'Shop profile', 'kim-flower' ),
			'priority' => 30,
		)
	);
	$wp_customize->add_section(
		'kim_flower_analytics',
		array(
			'title'    => __( 'Analytics', 'kim-flower' ),
			'priority' => 32,
		)
	);
	$wp_customize->add_section(
		'kim_flower_labels',
		array(
			'title'       => __( 'Shop text and labels', 'kim-flower' ),
			'description' => __( 'Change the words used on the shop, blog and product pages. Leave a field empty to use the default.', 'kim-flower' ),
			'priority'    => 31,
		)
	);

	foreach ( kim_flower_customizer_fields() as $section => $fields ) {
		foreach ( $fields as $id => $label ) {
			$wp_customize->add_setting(
				$id,
				array(
					'default'           => isset( $defaults[ $id ] ) ? $defaults[ $id ] : '',
					'sanitize_callback' => 'kf_instagram_url' === $id ? 'esc_url_raw' : 'sanitize_text_field',
				)
			);
			$wp_customize->add_control(
				$id,
				array(
					'label'   => $label,
					'section' => $section,
					'type'    => 'text',
				)
			);
		}
	}

	$wp_customize->add_setting(
		'kf_avatar',
		array(
			'default'           => '',
			'sanitize_callback' => 'esc_url_raw',
		)
	);
	$wp_customize->add_control(
		new WP_Customize_Image_Control(
			$wp_customize,
			'kf_avatar',
			array(
				'label'   => __( 'Profile photo', 'kim-flower' ),
				'section' => 'kim_flower_profile',
			)
		)
	);
}
add_action( 'customize_register', 'kim_flower_customize_register' );
