<?php
/**
 * Plugin Name: gocnhakim Security
 * Description: Asks search engines and crawlers not to crawl /wp-admin/, /wp-admin/admin-ajax.php and /wp-login.php (robots.txt).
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
		// WordPress core adds "Allow: /wp-admin/admin-ajax.php". Crawlers would follow that Allow over the Disallow,
		// so it is removed here.
		$output = preg_replace( '#^Allow: /wp-admin/admin-ajax\.php[ \t]*\r?\n?#m', '', $output );
		if ( false === strpos( $output, 'Disallow: /wp-admin/admin-ajax.php' ) ) {
			$output = preg_replace( '#^(Disallow: /wp-admin/)[ \t]*$#m', "$1\nDisallow: /wp-admin/admin-ajax.php", $output, 1, $count );
			if ( 0 === $count ) {
				$output = rtrim( $output ) . "\nDisallow: /wp-admin/admin-ajax.php\n";
			}
		}

		// The login page is not for search engines either.
		if ( false === strpos( $output, 'Disallow: /wp-login.php' ) ) {
			$output = preg_replace( '#^(Disallow: /wp-admin/admin-ajax\.php)[ \t]*$#m', "$1\nDisallow: /wp-login.php", $output, 1, $count );
			if ( 0 === $count ) {
				$output = rtrim( $output ) . "\nDisallow: /wp-login.php\n";
			}
		}

		return $output;
	},
	10,
	2
);
