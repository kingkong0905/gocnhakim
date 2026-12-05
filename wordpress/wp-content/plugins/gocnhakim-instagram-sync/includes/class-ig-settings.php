<?php
/**
 * Plugin settings, stored in one option.
 *
 * @package gocnhakim_instagram_sync
 */

if ( ! defined( 'ABSPATH' ) ) {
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
			'provider'        => 'apify',   // apify (scraper, no Meta app) or instagram (official API).
			'apify_token'     => '',
			'apify_username'  => '',
			'apify_limit'     => 50,        // Posts per run. Apify bills each returned post.
			'access_token'    => '',        // Official API only.
			'token_issued_at' => 0,         // Official API only.
			'ig_username'     => '',
			'frequency'       => 'hourly',  // Each run reads every post again, so hourly costs about 24 times daily.
			'auto_publish'    => 1,
			'on_removed'      => 'draft',
			'cf_enabled'      => 0,         // Upload product photos to Cloudflare Images and serve them from there.
			'cf_account_id'   => '',
			'cf_api_token'    => '',
			'gemini_enabled'  => 0,         // Write a product URL slug from the photo and caption for new products.
			'gemini_api_key'  => '',
			'gemini_model'    => '',
		);
	}

	/**
	 * @return array
	 */
	public static function get() {
		return wp_parse_args( get_option( self::OPTION, array() ), self::defaults() );
	}

	/**
	 * @param array $values Full settings array.
	 */
	public static function update( array $values ) {
		update_option( self::OPTION, $values, false );
	}
}
