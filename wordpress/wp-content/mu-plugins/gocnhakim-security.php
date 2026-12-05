<?php
/**
 * Plugin Name: gocnhakim Security
 * Description: Asks search engines and crawlers not to crawl /wp-admin/ (robots.txt).
 *
 * robots.txt is advisory. Crawlers that ignore it still reach /wp-admin/. For real protection, add an IP
 * allow-list, HTTP basic auth on /wp-admin/, a firewall or a login-attempt limit.
 *
 * @package gocnhakim
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'robots_txt',
	static function ( $output, $public ) {
		if ( ! $public ) {
			// Search engine visibility is off in Settings > Reading. Everything stays blocked.
			return "User-agent: *\nDisallow: /\n";
		}

		if ( false === strpos( $output, 'Disallow: /wp-admin/' ) ) {
			$output = rtrim( $output ) . "\nDisallow: /wp-admin/\n";
		}
		if ( false === strpos( $output, 'Allow: /wp-admin/admin-ajax.php' ) ) {
			$output = rtrim( $output ) . "\nAllow: /wp-admin/admin-ajax.php\n";
		}

		return $output;
	},
	10,
	2
);
