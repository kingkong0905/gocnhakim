<?php
/**
 * Product photos on the product page: one photo as before, or a slider when the Instagram post had several.
 *
 * @package kim_flower
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Attachment IDs of a product's photos: the main photo first, then the gallery. The sync fills the gallery with the
 * post's other photos.
 *
 * @param WC_Product $product Product.
 * @return int[]
 */
function kf_product_image_ids( $product ) {
	$ids = array_merge( array( (int) $product->get_image_id() ), array_map( 'intval', $product->get_gallery_image_ids() ) );
	return array_values( array_unique( array_filter( $ids ) ) );
}

/**
 * A blurred copy of the photo, drawn behind the photo so the frame has no empty bars.
 *
 * @param int $image_id Attachment ID, or 0.
 */
function kf_photo_backdrop( $image_id ) {
	$url = $image_id ? wp_get_attachment_image_url( (int) $image_id, 'large' ) : '';
	if ( $url ) {
		echo '<img class="kf-photo-backdrop" src="' . esc_url( $url ) . '" alt="" aria-hidden="true" loading="lazy">';
	}
}

/**
 * Photos of a product on its page. One photo is shown as before; several photos get a slider.
 *
 * @param WC_Product $product Product.
 */
function kf_product_gallery( $product ) {
	$ids  = kf_product_image_ids( $product );
	$name = $product->get_name();

	if ( count( $ids ) < 2 ) {
		// The whole photo is shown, with a blurred copy behind it, so a tall photo is not cut off and no bars are left.
		echo '<div class="aspect-square kf-photo-frame">';
		kf_photo_backdrop( $product->get_image_id() );
		kf_product_image( $product->get_id(), 'large', $name, 'kf-photo-main', '(min-width: 640px) 50vw, 100vw' );
		echo '</div>';
		return;
	}
	?>
	<div class="kf-gallery" data-kf-gallery>
		<div class="kf-gallery-track" data-kf-gallery-track>
			<?php foreach ( $ids as $image_id ) : ?>
				<?php
				$alt = (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true );
				?>
				<div class="kf-gallery-slide kf-photo-frame">
					<?php kf_photo_backdrop( $image_id ); ?>
					<?php echo wp_get_attachment_image( $image_id, 'large', false, array( 'class' => 'kf-photo-main', 'alt' => '' !== $alt ? $alt : $name, 'sizes' => '(min-width: 640px) 50vw, 100vw' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core markup. ?>
				</div>
			<?php endforeach; ?>
		</div>
		<button type="button" class="kf-gallery-nav kf-gallery-prev" data-kf-gallery-prev aria-label="<?php echo esc_attr( kf_text( 'kf_label_photo_prev' ) ); ?>">
			<?php echo kf_icon( 'chevron-left', 'size-5' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>
		</button>
		<button type="button" class="kf-gallery-nav kf-gallery-next" data-kf-gallery-next aria-label="<?php echo esc_attr( kf_text( 'kf_label_photo_next' ) ); ?>">
			<?php echo kf_icon( 'chevron-right', 'size-5' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>
		</button>
		<p class="kf-gallery-count"><span data-kf-gallery-current>1</span> / <?php echo esc_html( (string) count( $ids ) ); ?></p>
	</div>
	<?php
}

/**
 * Loads the slider script on product pages only.
 */
function kim_flower_gallery_assets() {
	if ( ! is_singular( 'product' ) ) {
		return;
	}
	wp_enqueue_script(
		'kim-flower-gallery',
		get_theme_file_uri( 'assets/js/kim-flower-gallery.js' ),
		array(),
		kim_flower_asset_version( 'assets/js/kim-flower-gallery.js' ),
		true
	);
}
add_action( 'wp_enqueue_scripts', 'kim_flower_gallery_assets' );
