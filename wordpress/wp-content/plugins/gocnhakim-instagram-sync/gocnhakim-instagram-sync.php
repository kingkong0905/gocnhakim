<?php
/**
 * Plugin Name: gocnhakim Instagram Sync
 * Description: Imports Instagram posts as WooCommerce products. The name and price come from the caption. Optional: stores product photos in Cloudflare R2, and writes product URLs with Google Gemini.
 * Version: 1.3.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Text Domain: gocnhakim-instagram-sync
 * License: GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GOCNHAKIM_IG_VERSION', '1.3.0' );
define( 'GOCNHAKIM_IG_DIR', plugin_dir_path( __FILE__ ) );

require_once GOCNHAKIM_IG_DIR . 'includes/class-ig-parser.php';
require_once GOCNHAKIM_IG_DIR . 'includes/class-ig-settings.php';
require_once GOCNHAKIM_IG_DIR . 'includes/class-ig-api.php';
require_once GOCNHAKIM_IG_DIR . 'includes/class-ig-apify.php';
require_once GOCNHAKIM_IG_DIR . 'includes/class-threads-apify.php';
require_once GOCNHAKIM_IG_DIR . 'includes/class-threads-webhook.php';
require_once GOCNHAKIM_IG_DIR . 'includes/class-r2-images.php';
require_once GOCNHAKIM_IG_DIR . 'includes/class-gemini.php';
require_once GOCNHAKIM_IG_DIR . 'includes/class-ig-sync.php';
require_once GOCNHAKIM_IG_DIR . 'includes/class-ig-admin.php';
require_once GOCNHAKIM_IG_DIR . 'includes/class-r2-admin.php';
require_once GOCNHAKIM_IG_DIR . 'includes/class-gemini-admin.php';

/**
 * Hooks are added after all plugins load, so WooCommerce is available.
 */
function gocnhakim_ig_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'gocnhakim_ig_missing_woocommerce_notice' );
		return;
	}

	add_action( GOCNHAKIM_IG_Sync::CRON_HOOK, array( 'GOCNHAKIM_IG_Sync', 'run_from_cron' ) );
	add_action( 'init', array( 'GOCNHAKIM_IG_Sync', 'ensure_scheduled' ) );
	GOCNHAKIM_THREADS_Webhook::init();
	GOCNHAKIM_IG_Admin::init();
	GOCNHAKIM_IG_R2_Admin::init();
	GOCNHAKIM_IG_Gemini_Admin::init();
	GOCNHAKIM_IG_R2::init();
}
add_action( 'plugins_loaded', 'gocnhakim_ig_boot' );

function gocnhakim_ig_missing_woocommerce_notice() {
	echo '<div class="notice notice-error"><p>'
		. esc_html__( 'gocnhakim Instagram Sync needs WooCommerce. Install and activate WooCommerce first.', 'gocnhakim-instagram-sync' )
		. '</p></div>';
}

register_deactivation_hook( __FILE__, array( 'GOCNHAKIM_IG_Sync', 'unschedule' ) );
