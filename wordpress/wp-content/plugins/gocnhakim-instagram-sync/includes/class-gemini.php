<?php
/**
 * Google Gemini: writes a product URL slug from the product photo and the Instagram caption.
 *
 * Used only for products the sync creates. An existing product keeps its URL, so links to it do not change.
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

	/**
	 * @param array $settings Plugin settings.
	 * @return bool
	 */
	public static function enabled( array $settings ) {
		return ! empty( $settings['gemini_enabled'] ) && '' !== $settings['gemini_api_key'];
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
	 * Slug for a product, for example "hoa-huong-duong-vang-200k". Empty string when the model returns nothing usable.
	 *
	 * @param int    $image_id   Attachment ID of the product photo, or 0.
	 * @param string $caption    Instagram caption.
	 * @param string $title      Product name from the caption.
	 * @param array  $settings   Plugin settings.
	 * @return string|WP_Error
	 */
	public static function product_slug( $image_id, $caption, $title, array $settings ) {
		$model = (string) $settings['gemini_model'];
		if ( '' === $model ) {
			return new WP_Error( 'gocnhakim_gemini_model', __( 'Choose a Gemini model on the Gemini Product URLs page.', 'gocnhakim-instagram-sync' ) );
		}

		$parts = array(
			array(
				'text' => "Write a URL slug for this flower shop product page.\n"
					. "Look at the photo and read the Instagram caption. Use the flowers and colours you see in the photo.\n"
					. "Rules: lowercase ASCII letters, digits and hyphens only; 3 to 6 words; no store name; no price; no accents.\n"
					. "Reply with JSON only, like {\"slug\": \"bo-hong-do-nhung\"}.\n\n"
					. "Product name: " . $title . "\nCaption:\n" . $caption,
			),
		);

		$image = self::inline_image( $image_id );
		if ( null !== $image ) {
			$parts[] = array( 'inline_data' => $image );
		}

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
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || ! is_array( $body ) ) {
			return new WP_Error( 'gocnhakim_gemini_request', self::error_message( $body, __( 'Gemini did not return a slug.', 'gocnhakim-instagram-sync' ) ) );
		}

		return self::slug_from_reply( $body );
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
	 * Reads the slug from the model's reply: JSON with a slug field, or plain text.
	 *
	 * @param array $body Decoded generateContent response.
	 * @return string Slug, or '' when there is none.
	 */
	private static function slug_from_reply( array $body ) {
		$text = '';
		if ( ! empty( $body['candidates'][0]['content']['parts'] ) && is_array( $body['candidates'][0]['content']['parts'] ) ) {
			foreach ( $body['candidates'][0]['content']['parts'] as $part ) {
				if ( isset( $part['text'] ) && is_string( $part['text'] ) ) {
					$text .= $part['text'];
				}
			}
		}

		$decoded = json_decode( $text, true );
		$raw     = is_array( $decoded ) && isset( $decoded['slug'] ) ? (string) $decoded['slug'] : trim( $text );

		$slug = strtolower( trim( preg_replace( '/[^A-Za-z0-9\s-]+/', '', $raw ) ) );
		$slug = trim( preg_replace( '/[\s-]+/', '-', $slug ), '-' );
		return substr( $slug, 0, 60 );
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
