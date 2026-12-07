<?php
/**
 * Plugin settings, stored in one option.
 *
 * @package gocnhakim_instagram_sync
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'GOCNHAKIM_IG_TESTS' ) ) {
	exit;
}

class GOCNHAKIM_IG_Settings {

	const OPTION           = 'gocnhakim_ig_settings';
	const FREQUENCIES      = array( 'hourly', 'twicedaily', 'daily' );
	const REMOVED_POLICIES = array( 'draft', 'keep' );
	const PROVIDERS        = array( 'apify', 'instagram' );

	/**
	 * @return array
	 */
	public static function defaults() {
		return array(
			'provider'          => 'apify',   // apify (scraper, no Meta app) or instagram (official API).
			'apify_token'       => '',        // Shared by Instagram and Threads.
			'apify_username'    => '',
			'apify_limit'       => 50,        // Posts per run. Apify bills each returned post.
			'instagram_enabled' => 1,         // 0 = Instagram is not read at all. Products already made are kept.
			'threads_username'  => '',        // Threads account read with Apify, using the same token.
			'threads_limit'     => 20,        // Threads posts per run.
			'threads_enabled'   => 0,         // 0 = Threads is not read at all. Products already made are kept.
			'access_token'      => '',        // Official API only.
			'token_issued_at'   => 0,         // Official API only.
			'ig_username'       => '',
			'frequency'         => 'hourly',  // Each run reads every post again, so hourly costs about 24 times daily.
			'on_removed'        => 'draft',
			'r2_enabled'           => 0,      // Upload product photos to a Cloudflare R2 bucket and serve them from there.
			'r2_account_id'        => '',
			'r2_access_key_id'     => '',
			'r2_secret_access_key' => '',
			'r2_bucket'            => '',
			'r2_public_url'        => '',     // Public domain of the bucket, for example https://images.gocnhakim.com.
			'gemini_enabled'    => 0,         // Write a product URL slug from the photo and caption for new products.
			'gemini_api_key'    => '',
			'gemini_model'      => '',
		);
	}

	/**
	 * @return array
	 */
	public static function get() {
		return self::resolve( get_option( self::OPTION, array() ) );
	}

	/**
	 * Adds the defaults to the saved settings. Settings saved before the on/off switches existed get the switch from what
	 * they already had: Threads is on when a Threads username is set. Instagram stays on, as it was.
	 *
	 * @param mixed $stored The saved option.
	 * @return array
	 */
	public static function resolve( $stored ) {
		$stored   = is_array( $stored ) ? $stored : array();
		$settings = array_merge( self::defaults(), $stored );
		if ( ! array_key_exists( 'threads_enabled', $stored ) ) {
			$settings['threads_enabled'] = '' !== (string) $settings['threads_username'] ? 1 : 0;
		}
		return $settings;
	}

	/**
	 * @param array $values Full settings array.
	 */
	public static function update( array $values ) {
		update_option( self::OPTION, $values, false );
	}
}
