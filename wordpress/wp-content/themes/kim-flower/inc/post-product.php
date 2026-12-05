<?php
/**
 * Post editor: choose the product a blog post is about. The post then shows that product's buttons at its end
 * (single.php reads the _kf_product_id meta key).
 *
 * @package kim_flower
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the box to the side of the post editor.
 */
function kim_flower_related_product_box() {
	add_meta_box(
		'kf_related_product',
		__( 'Related product', 'kim-flower' ),
		'kim_flower_related_product_html',
		'post',
		'side'
	);
}
add_action( 'add_meta_boxes', 'kim_flower_related_product_box' );

/**
 * @param WP_Post $post Post being edited.
 */
function kim_flower_related_product_html( $post ) {
	wp_nonce_field( 'kf_related_product', 'kf_related_product_nonce' );

	$current  = (int) get_post_meta( $post->ID, '_kf_product_id', true );
	$products = class_exists( 'WooCommerce' ) ? get_posts(
		array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'draft' ),
			'numberposts'    => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		)
	) : array();

	echo '<select name="kf_related_product" class="widefat">';
	echo '<option value="0">' . esc_html__( '— None —', 'kim-flower' ) . '</option>';
	foreach ( $products as $product ) {
		printf(
			'<option value="%1$d"%2$s>%3$s</option>',
			(int) $product->ID,
			selected( $current, (int) $product->ID, false ),
			esc_html( $product->post_title )
		);
	}
	echo '</select>';
	echo '<p class="description">' . esc_html__( 'Shown with its buy buttons at the end of this post.', 'kim-flower' ) . '</p>';
}

/**
 * Saves the choice. Choosing "None" removes the link.
 *
 * @param int $post_id Post ID.
 */
function kim_flower_save_related_product( $post_id ) {
	if ( ! isset( $_POST['kf_related_product_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kf_related_product_nonce'] ) ), 'kf_related_product' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$product_id = isset( $_POST['kf_related_product'] ) ? absint( $_POST['kf_related_product'] ) : 0;
	if ( $product_id && 'product' === get_post_type( $product_id ) ) {
		update_post_meta( $post_id, '_kf_product_id', $product_id );
	} else {
		delete_post_meta( $post_id, '_kf_product_id' );
	}
}
add_action( 'save_post_post', 'kim_flower_save_related_product' );
