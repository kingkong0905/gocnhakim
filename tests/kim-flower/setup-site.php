<?php
/**
 * Local test helper. Prepares a fresh WordPress install for the Kim Flower theme:
 * activates WooCommerce, the Instagram sync plugin and the theme, sets the store currency to VND,
 * removes WordPress's default posts, creates the shop and blog pages, sets pretty permalinks
 * and turns search engine visibility on.
 *
 * On the live site, do the same in wp-admin (Plugins, Appearance > Themes, WooCommerce > Settings,
 * Settings > Reading, Settings > Permalinks, and delete "Hello world!" and "Sample Page").
 *
 * Run inside the WordPress container after the installer:
 *   docker compose -f deploy/docker-compose.yml -p gocnhakim-test cp tests/kim-flower/setup-site.php wordpress:/tmp/setup-site.php
 *   docker compose -f deploy/docker-compose.yml -p gocnhakim-test exec -T -u www-data wordpress php /tmp/setup-site.php
 */

$_SERVER['HTTP_HOST']      = 'localhost';
$_SERVER['SERVER_NAME']    = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'GET';
define( 'WP_USE_THEMES', false );
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

$failed = false;
$step   = function ( $label, $result ) use ( &$failed ) {
	$ok = ! is_wp_error( $result );
	if ( ! $ok ) {
		$failed = true;
	}
	echo ( $ok ? 'OK    ' : 'ERROR ' ) . $label . ( $ok ? '' : ': ' . $result->get_error_message() ) . PHP_EOL;
};

$step( 'activate woocommerce', activate_plugin( 'woocommerce/woocommerce.php' ) );
$step( 'activate gocnhakim-instagram-sync', activate_plugin( 'gocnhakim-instagram-sync/gocnhakim-instagram-sync.php' ) );

switch_theme( 'kim-flower' );
echo ( 'kim-flower' === get_stylesheet() ? 'OK    ' : 'ERROR ' ) . 'theme is kim-flower' . PHP_EOL;

// The captions use VND, so the shop shows VND without decimals.
update_option( 'woocommerce_currency', 'VND' );
update_option( 'woocommerce_price_num_decimals', 0 );
update_option( 'date_format', 'd/m/Y' );
update_option( 'blog_public', 1 );
update_option( 'permalink_structure', '/%postname%/' );

// Remove the posts that a fresh WordPress install creates.
foreach ( array( 'hello-world', 'sample-page' ) as $slug ) {
	$default = get_page_by_path( $slug, OBJECT, array( 'post', 'page' ) );
	if ( $default ) {
		wp_delete_post( $default->ID, true );
		echo 'OK    removed default content: ' . $slug . PHP_EOL;
	}
}

// Shop = front page, Blog = posts page.
$pages = array(
	'shop' => array( 'Cửa hàng', 'cua-hang' ),
	'blog' => array( 'Blog', 'blog' ),
);
$ids   = array();
foreach ( $pages as $key => $info ) {
	$existing    = get_page_by_path( $info[1] );
	$ids[ $key ] = $existing
		? $existing->ID
		: wp_insert_post(
			array(
				'post_title'  => $info[0],
				'post_name'   => $info[1],
				'post_status' => 'publish',
				'post_type'   => 'page',
			)
		);
}
update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $ids['shop'] );
update_option( 'page_for_posts', $ids['blog'] );
echo 'OK    pages: shop=' . $ids['shop'] . ' blog=' . $ids['blog'] . PHP_EOL;

flush_rewrite_rules();

// Demo blog posts from the design's text. Not part of the theme.
$demo_posts = array(
	array( 'Bó hoa signature của Kim', 'Bó hoa signature của Kim: mẫu đơn, hồng vườn và lá xanh. Gói tay từng bó tại studio ✨' ),
	array( 'Mẹo giữ hoa lâu tàn', 'Mẹo nhỏ: cắt chéo cuống và thay nước mỗi ngày để hoa lâu tàn hơn.' ),
	array( 'Sáng ở studio', 'Hoa được xếp lên bàn gỗ trong ánh sáng buổi sáng.' ),
	array( 'Hồng đỏ và đậu thơm', 'Hồng đỏ nhung và đậu thơm hồng phấn trong bình thủy tinh.' ),
);
foreach ( $demo_posts as $post ) {
	if ( get_page_by_title( $post[0], OBJECT, 'post' ) ) {
		continue;
	}
	$id = wp_insert_post(
		array(
			'post_title'   => $post[0],
			'post_content' => '<p>' . $post[1] . '</p>',
			'post_status'  => 'publish',
			'post_type'    => 'post',
		)
	);
	echo ( is_wp_error( $id ) ? 'ERROR ' : 'OK    ' ) . 'demo post: ' . $post[0] . PHP_EOL;
}

echo PHP_EOL . ( $failed ? 'Setup finished with errors' : 'Setup finished' ) . PHP_EOL;
exit( $failed ? 1 : 0 );
