<?php
/**
 * Cloudflare Images: uploads product photos and serves them from Cloudflare when enabled.
 *
 * Each photo is uploaded once. The delivery URL (imagedelivery.net) is saved on the attachment as _cf_url.
 * The WordPress copy stays in the media library and is used when Cloudflare is off or the upload failed.
 *
 * @package gocnhakim_instagram_sync
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'GOCNHAKIM_IG_TESTS' ) ) {
	exit;
}

class GOCNHAKIM_IG_Cloudflare {

	const API         = 'https://api.cloudflare.com/client/v4';
	const URL_META    = '_cf_url';
	const ID_META     = '_cf_image_id';

	/**
	 * Hooks that serve the Cloudflare URL when Cloudflare is enabled.
	 */
	public static function init() {
		add_filter( 'wp_get_attachment_url', array( __CLASS__, 'filter_url' ), 10, 2 );
		add_filter( 'wp_get_attachment_image_src', array( __CLASS__, 'filter_image_src' ), 10, 2 );
		add_filter( 'wp_calculate_image_srcset', array( __CLASS__, 'filter_srcset' ), 10, 5 );
	}

	/**
	 * @param array $settings Plugin settings.
	 * @return bool True when uploads should happen and the Cloudflare URL should be used.
	 */
	public static function enabled( array $settings ) {
		return ! empty( $settings['cf_enabled'] ) && '' !== $settings['cf_account_id'] && '' !== $settings['cf_api_token'];
	}

	/**
	 * Uploads the attachment's file once and stores its delivery URL.
	 *
	 * @param int   $attachment_id Attachment ID.
	 * @param array $settings      Plugin settings.
	 * @return string|WP_Error|null Delivery URL, '' when already uploaded, null when Cloudflare is off.
	 */
	public static function ensure_uploaded( $attachment_id, array $settings ) {
		if ( ! self::enabled( $settings ) ) {
			return null;
		}
		if ( '' !== (string) get_post_meta( $attachment_id, self::URL_META, true ) ) {
			return '';
		}

		$path = get_attached_file( $attachment_id );
		if ( ! $path || ! is_readable( $path ) ) {
			return new WP_Error( 'gocnhakim_cf_file', __( 'The image file is missing from the media library.', 'gocnhakim-instagram-sync' ) );
		}

		$result = self::upload( $settings['cf_account_id'], $settings['cf_api_token'], $path );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		update_post_meta( $attachment_id, self::URL_META, $result['url'] );
		update_post_meta( $attachment_id, self::ID_META, $result['id'] );

		return $result['url'];
	}

	/**
	 * Checks the account ID and token. Returns true, or WP_Error.
	 *
	 * @param string $account_id Cloudflare account ID.
	 * @param string $token      API token with Cloudflare Images permission.
	 * @return true|WP_Error
	 */
	public static function check( $account_id, $token ) {
		$response = wp_remote_get(
			self::API . '/accounts/' . rawurlencode( $account_id ) . '/images/v1?per_page=1',
			array(
				'timeout' => 30,
				'headers' => array( 'Authorization' => 'Bearer ' . $token ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'gocnhakim_cf_http', __( 'Could not reach Cloudflare.', 'gocnhakim-instagram-sync' ) );
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || empty( $body['success'] ) ) {
			return new WP_Error( 'gocnhakim_cf_token', self::error_message( $body, __( 'Cloudflare rejected the account ID or token.', 'gocnhakim-instagram-sync' ) ) );
		}

		return true;
	}

	/**
	 * @param string $account_id Cloudflare account ID.
	 * @param string $token      API token.
	 * @param string $path       Local file path.
	 * @return array|WP_Error Array with id and url.
	 */
	private static function upload( $account_id, $token, $path ) {
		$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local media file.
		if ( false === $contents ) {
			return new WP_Error( 'gocnhakim_cf_file', __( 'Could not read the image file.', 'gocnhakim-instagram-sync' ) );
		}

		$filename = sanitize_file_name( basename( $path ) );
		$type     = wp_check_filetype( $filename );
		$boundary = 'kfcf' . wp_generate_password( 24, false, false );

		$response = wp_remote_post(
			self::API . '/accounts/' . rawurlencode( $account_id ) . '/images/v1',
			array(
				'timeout' => 60,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
				),
				'body'    => self::multipart( $boundary, $filename, $type['type'] ? $type['type'] : 'application/octet-stream', $contents ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'gocnhakim_cf_http', __( 'Could not upload the image to Cloudflare.', 'gocnhakim-instagram-sync' ) );
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || empty( $body['success'] ) || empty( $body['result']['id'] ) ) {
			return new WP_Error( 'gocnhakim_cf_upload', self::error_message( $body, __( 'Cloudflare did not accept the image.', 'gocnhakim-instagram-sync' ) ) );
		}

		return array(
			'id'  => (string) $body['result']['id'],
			'url' => self::delivery_url_from( $body['result']['variants'] ?? array() ),
		);
	}

	/**
	 * The public variant if there is one, otherwise the first variant.
	 *
	 * @param array $variants Variant URLs from the upload response.
	 * @return string
	 */
	private static function delivery_url_from( $variants ) {
		if ( ! is_array( $variants ) || empty( $variants ) ) {
			return '';
		}
		foreach ( $variants as $variant ) {
			if ( is_string( $variant ) && '/public' === substr( $variant, -7 ) ) {
				return $variant;
			}
		}
		return (string) reset( $variants );
	}

	/**
	 * @param string $boundary Multipart boundary.
	 * @param string $filename File name sent to Cloudflare.
	 * @param string $mime     MIME type.
	 * @param string $contents File bytes.
	 * @return string
	 */
	private static function multipart( $boundary, $filename, $mime, $contents ) {
		$eol = "\r\n";
		return '--' . $boundary . $eol
			. 'Content-Disposition: form-data; name="file"; filename="' . $filename . '"' . $eol
			. 'Content-Type: ' . $mime . $eol . $eol
			. $contents . $eol
			. '--' . $boundary . '--' . $eol;
	}

	/**
	 * @param mixed  $body     Decoded Cloudflare response.
	 * @param string $fallback Message when Cloudflare gives none.
	 * @return string
	 */
	private static function error_message( $body, $fallback ) {
		if ( is_array( $body ) && ! empty( $body['errors'][0]['message'] ) ) {
			return $fallback . ' (' . (string) $body['errors'][0]['message'] . ')';
		}
		return $fallback;
	}

	/**
	 * Cloudflare URL for an attachment, when Cloudflare is enabled and the photo was uploaded.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	private static function delivery_url( $attachment_id ) {
		if ( ! self::enabled( GOCNHAKIM_IG_Settings::get() ) ) {
			return '';
		}
		return (string) get_post_meta( $attachment_id, self::URL_META, true );
	}

	/**
	 * @param string $url           Local URL.
	 * @param int    $attachment_id Attachment ID.
	 * @return string
	 */
	public static function filter_url( $url, $attachment_id ) {
		$cloud = self::delivery_url( (int) $attachment_id );
		return '' !== $cloud ? $cloud : $url;
	}

	/**
	 * @param array|false $image         Image data: URL, width, height, resized.
	 * @param int         $attachment_id Attachment ID.
	 * @return array|false
	 */
	public static function filter_image_src( $image, $attachment_id ) {
		if ( ! is_array( $image ) || empty( $image ) ) {
			return $image;
		}
		$cloud = self::delivery_url( (int) $attachment_id );
		if ( '' !== $cloud ) {
			$image[0] = $cloud;
		}
		return $image;
	}

	/**
	 * Cloudflare serves one size, so WordPress' srcset (local sizes) is turned off for these images.
	 *
	 * @param array|mixed $sources       Sources for the srcset.
	 * @param array       $size_array    Requested width and height.
	 * @param string      $image_src     Default source.
	 * @param array       $image_meta    Attachment metadata.
	 * @param int         $attachment_id Attachment ID.
	 * @return array|false
	 */
	public static function filter_srcset( $sources, $size_array, $image_src, $image_meta, $attachment_id ) {
		return '' !== self::delivery_url( (int) $attachment_id ) ? false : $sources;
	}
}
