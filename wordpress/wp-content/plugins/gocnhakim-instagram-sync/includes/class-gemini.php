<?php
/**
 * Google Gemini: writes a product's URL slug, SEO title, meta description and image alt text from its photo and
 * the Instagram caption.
 *
 * Used for products the sync creates, and by the "Update URLs and SEO" button on the Gemini page.
 *
 * @package gocnhakim_instagram_sync
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'GOCNHAKIM_IG_TESTS' ) ) {
	exit;
}

class GOCNHAKIM_IG_Gemini {

	const API         = 'https://generativelanguage.googleapis.com/v1beta';
	const MODELS_META = 'gocnhakim_gemini_models';
	const MAX_IMAGE   = 4000000; // Bytes. Larger photos are sent without the image.
	const MIN_INTERVAL = 4;      // Seconds between two requests. Free-tier quotas limit requests per minute.

	private static $last_request = 0.0;

	/**
	 * @param array $settings Plugin settings.
	 * @return bool
	 */
	public static function enabled( array $settings ) {
		return ! empty( $settings['gemini_enabled'] ) && '' !== $settings['gemini_api_key'] && '' !== $settings['gemini_model'];
	}

	/**
	 * Models the key can use for text generation. Returns their names (for example gemini-2.5-flash), or WP_Error.
	 *
	 * @param string $api_key Gemini API key.
	 * @return string[]|WP_Error
	 */
	public static function list_models( $api_key ) {
		$response = wp_remote_get(
			self::API . '/models?pageSize=200',
			array(
				'timeout' => 30,
				'headers' => array( 'x-goog-api-key' => $api_key ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'gocnhakim_gemini_http', __( 'Could not reach Google Gemini.', 'gocnhakim-instagram-sync' ) );
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || ! is_array( $body ) || ! isset( $body['models'] ) ) {
			return new WP_Error( 'gocnhakim_gemini_key', self::error_message( $body, __( 'Google rejected the API key.', 'gocnhakim-instagram-sync' ) ) );
		}

		$names = array();
		foreach ( $body['models'] as $model ) {
			$methods = isset( $model['supportedGenerationMethods'] ) && is_array( $model['supportedGenerationMethods'] ) ? $model['supportedGenerationMethods'] : array();
			if ( in_array( 'generateContent', $methods, true ) && isset( $model['name'] ) ) {
				$names[] = str_replace( 'models/', '', (string) $model['name'] );
			}
		}

		return $names;
	}

	/**
	 * URL slug, SEO title, meta description and image alt text for one product.
	 *
	 * @param int    $image_id Attachment ID of the product photo, or 0.
	 * @param string $caption  Instagram caption (or the product description).
	 * @param string $title    Product name.
	 * @param array  $settings Plugin settings.
	 * @return array|WP_Error Keys: slug, seo_title, seo_description, alt_text. Empty strings for fields the model left out.
	 */
	public static function product_content( $image_id, $caption, $title, array $settings ) {
		$model = (string) $settings['gemini_model'];
		if ( '' === $model ) {
			return new WP_Error( 'gocnhakim_gemini_model', __( 'Choose a Gemini model on the Gemini Product URLs page.', 'gocnhakim-instagram-sync' ) );
		}

		$parts = array(
			array(
				'text' => "Write search-friendly content for this flower shop product page. The shop sells flowers in Vietnam.\n"
					. "Look at the photo and read the Instagram caption. Describe the flowers and colours you see.\n\n"
					. "Reply with JSON only, with these keys:\n"
					. "- title: product name in Vietnamese with accents, 3 to 8 words, no price, no hashtags, no emoji.\n"
					. "- description: product description in Vietnamese with accents, 5 to 7 sentences (about 80 to 120 words) about the flowers, their colours and shapes, the mood they create, and the occasions they suit, such as gifts, birthdays or a home; no price, no hashtags, no emoji.\n"
					. "- slug: URL slug, lowercase ASCII letters, digits and hyphens only, 3 to 6 words, no accents, no store name, no price.\n"
					. "- seo_title: page title in Vietnamese with accents, at most 60 characters, starting with the product name.\n"
					. "- seo_description: meta description in Vietnamese with accents, at most 155 characters, describing the bouquet and how to order.\n"
					. "- alt_text: short description of the photo in Vietnamese, at most 125 characters.\n\n"
					. "Product name: " . $title . "\nCaption:\n" . $caption,
			),
		);

		$image = self::inline_image( $image_id );
		if ( null !== $image ) {
			$parts[] = array( 'inline_data' => $image );
		}

		self::throttle();

		$response = wp_remote_post(
			self::API . '/models/' . rawurlencode( $model ) . ':generateContent',
			array(
				'timeout' => 60,
				'headers' => array(
					'x-goog-api-key' => $settings['gemini_api_key'],
					'Content-Type'   => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'contents'         => array(
							array( 'parts' => $parts ),
						),
						'generationConfig' => array(
							'responseMimeType' => 'application/json',
						),
					)
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'gocnhakim_gemini_http', __( 'Could not reach Google Gemini.', 'gocnhakim-instagram-sync' ) );
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 429 === $code ) {
			$is_daily = is_array( $body ) && false !== stripos( (string) wp_json_encode( $body ), 'per day' );
			$message  = self::error_message( $body, __( 'Google limit reached (too many requests). Wait a minute, then try again.', 'gocnhakim-instagram-sync' ) );
			if ( $is_daily ) {
				return new WP_Error( 'gocnhakim_gemini_quota', __( 'Daily Gemini quota used up.', 'gocnhakim-instagram-sync' ) . ' ' . $message );
			}
			return new WP_Error( 'gocnhakim_gemini_limit', $message );
		}
		if ( 200 !== $code || ! is_array( $body ) ) {
			return new WP_Error( 'gocnhakim_gemini_request', self::error_message( $body, __( 'Gemini did not return content.', 'gocnhakim-instagram-sync' ) ) );
		}

		return self::content_from_reply( $body );
	}

	/**
	 * Saves Gemini's content on a product: the name, the URL slug, the SEO title and meta description, and the alt text
	 * of the
	 * product photo. Fields that Gemini left empty are not changed.
	 *
	 * @param WC_Product $product Product.
	 * @param array      $content From product_content().
	 */
	public static function store( $product, array $content ) {
		if ( '' !== $content['title'] ) {
			$product->set_name( $content['title'] );
			$product->update_meta_data( '_kf_gemini_title', $content['title'] );
			// The title stays until the Instagram caption changes, so the next sync keeps it.
			$product->update_meta_data( '_kf_gemini_caption_hash', (string) $product->get_meta( '_ig_caption_hash' ) );
		}
		if ( '' !== $content['slug'] ) {
			// Two products must not share a URL, so the slug gets a suffix when another product already uses it.
			$product->set_slug( GOCNHAKIM_IG_Sync::unique_product_slug( $content['slug'], $product->get_id() ) );
			$product->update_meta_data( '_gemini_slug', $content['slug'] );
		}
		if ( '' !== $content['description'] ) {
			$product->set_description( self::description_html( $content['description'], (string) $product->get_meta( '_ig_permalink' ) ) );
			$product->update_meta_data( '_kf_gemini_description', $content['description'] );
			$product->update_meta_data( '_kf_gemini_caption_hash', (string) $product->get_meta( '_ig_caption_hash' ) );
		}
		if ( '' !== $content['seo_title'] ) {
			$product->update_meta_data( '_kf_seo_title', $content['seo_title'] );
		}
		if ( '' !== $content['seo_description'] ) {
			$product->update_meta_data( '_kf_seo_description', $content['seo_description'] );
		}
		$product->save();

		$image_id = $product->get_image_id();
		if ( $image_id && '' !== $content['alt_text'] ) {
			update_post_meta( $image_id, '_wp_attachment_image_alt', $content['alt_text'] );
		}
	}

	/**
	 * Waits so that requests are at least MIN_INTERVAL seconds apart.
	 */
	private static function throttle() {
		$wait = self::MIN_INTERVAL - ( microtime( true ) - self::$last_request );
		if ( $wait > 0 ) {
			usleep( (int) ( $wait * 1000000 ) );
		}
		self::$last_request = microtime( true );
	}

	/**
	 * Gemini's description as HTML, plus the link back to the Instagram post.
	 *
	 * @param string $text      Description text.
	 * @param string $permalink Instagram post link.
	 * @return string
	 */
	public static function description_html( $text, $permalink ) {
		$html = wp_kses_post( wpautop( esc_html( $text ) ) );
		if ( '' !== $permalink ) {
			$html .= '<p><a href="' . esc_url( $permalink ) . '" target="_blank" rel="noopener">' . esc_html__( 'View on Instagram', 'gocnhakim-instagram-sync' ) . '</a></p>';
		}
		return $html;
	}

	/**
	 * Checks the key by listing models. Returns the list, or WP_Error.
	 *
	 * @param string $api_key Gemini API key.
	 * @return string[]|WP_Error
	 */
	public static function check( $api_key ) {
		return self::list_models( $api_key );
	}

	/**
	 * @param int $attachment_id Attachment ID, or 0.
	 * @return array|null Inline image data (mime_type and base64 data), or null.
	 */
	private static function inline_image( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		if ( $attachment_id <= 0 ) {
			return null;
		}

		$path = get_attached_file( $attachment_id );
		if ( ! $path || ! is_readable( $path ) || filesize( $path ) > self::MAX_IMAGE ) {
			return null;
		}

		$type = wp_check_filetype( $path );
		if ( ! in_array( $type['type'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return null;
		}

		$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local media file.
		if ( false === $contents ) {
			return null;
		}

		return array(
			'mime_type' => $type['type'],
			'data'      => base64_encode( $contents ),
		);
	}

	/**
	 * Reads the JSON reply: slug, seo_title, seo_description and alt_text. Each field is cleaned to its limit.
	 *
	 * @param array $body Decoded generateContent response.
	 * @return array
	 */
	private static function content_from_reply( array $body ) {
		$text = '';
		if ( ! empty( $body['candidates'][0]['content']['parts'] ) && is_array( $body['candidates'][0]['content']['parts'] ) ) {
			foreach ( $body['candidates'][0]['content']['parts'] as $part ) {
				if ( isset( $part['text'] ) && is_string( $part['text'] ) ) {
					$text .= $part['text'];
				}
			}
		}

		$decoded = json_decode( $text, true );
		if ( ! is_array( $decoded ) ) {
			$decoded = array( 'slug' => trim( $text ) );
		}

		$slug = strtolower( trim( preg_replace( '/[^A-Za-z0-9\s-]+/', '', (string) ( $decoded['slug'] ?? '' ) ) ) );
		$slug = substr( trim( preg_replace( '/[\s-]+/', '-', $slug ), '-' ), 0, 60 );

		return array(
			'title'           => self::clean_text( $decoded['title'] ?? '', 80 ),
			'description'     => self::clean_text( $decoded['description'] ?? '', 1200 ),
			'slug'            => $slug,
			'seo_title'       => self::clean_text( $decoded['seo_title'] ?? '', 60 ),
			'seo_description' => self::clean_text( $decoded['seo_description'] ?? '', 155 ),
			'alt_text'        => self::clean_text( $decoded['alt_text'] ?? '', 125 ),
		);
	}

	/**
	 * @param mixed $value Text from the model.
	 * @param int   $limit Maximum characters.
	 * @return string
	 */
	private static function clean_text( $value, $limit ) {
		$text = is_string( $value ) ? trim( wp_strip_all_tags( $value ) ) : '';
		return mb_substr( preg_replace( '/\s+/u', ' ', $text ), 0, $limit );
	}

	/**
	 * @param mixed  $body     Decoded response.
	 * @param string $fallback Message when Google gives none.
	 * @return string
	 */
	private static function error_message( $body, $fallback ) {
		if ( is_array( $body ) && ! empty( $body['error']['message'] ) ) {
			return $fallback . ' (' . (string) $body['error']['message'] . ')';
		}
		return $fallback;
	}
}
