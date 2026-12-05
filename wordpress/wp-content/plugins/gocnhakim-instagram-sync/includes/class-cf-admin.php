<?php
/**
 * WooCommerce > Cloudflare Images: settings page and its actions.
 *
 * @package gocnhakim_instagram_sync
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GOCNHAKIM_IG_Cloudflare_Admin {

	const PAGE = 'gocnhakim-cloudflare';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_post_gocnhakim_cf_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_gocnhakim_cf_test', array( __CLASS__, 'handle_test' ) );
	}

	public static function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Cloudflare Images', 'gocnhakim-instagram-sync' ),
			__( 'Cloudflare Images', 'gocnhakim-instagram-sync' ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'gocnhakim-instagram-sync' ) );
		}

		$settings = GOCNHAKIM_IG_Settings::get();
		$uploaded = count(
			get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'any',
					'meta_key'       => GOCNHAKIM_IG_Cloudflare::URL_META,
					'fields'         => 'ids',
					'posts_per_page' => -1,
					'no_found_rows'  => true,
				)
			)
		);
		$has_token = '' !== $settings['cf_api_token'];
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Cloudflare Images', 'gocnhakim-instagram-sync' ); ?></h1>
			<p><?php esc_html_e( 'When this is on, each product photo is uploaded to Cloudflare Images once, during the Instagram sync. The shop then shows the Cloudflare copy. Photos that are not uploaded yet keep showing from this site.', 'gocnhakim-instagram-sync' ); ?></p>
			<p><?php esc_html_e( 'You need a Cloudflare account with Images enabled, and an API token with the Cloudflare Images edit permission for that account.', 'gocnhakim-instagram-sync' ); ?></p>

			<table class="widefat striped" style="max-width: 820px; margin-bottom: 24px;">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Photos on Cloudflare', 'gocnhakim-instagram-sync' ); ?></th>
						<td><?php echo esc_html( (string) $uploaded ); ?></td>
					</tr>
				</tbody>
			</table>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width: 820px;">
				<input type="hidden" name="action" value="gocnhakim_cf_save">
				<?php wp_nonce_field( 'gocnhakim_cf_save' ); ?>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Cloudflare Images', 'gocnhakim-instagram-sync' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="cf_enabled" value="1" <?php checked( (int) $settings['cf_enabled'], 1 ); ?>>
									<?php esc_html_e( 'Upload product photos to Cloudflare during the sync and serve them from there', 'gocnhakim-instagram-sync' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="cf_account_id"><?php esc_html_e( 'Account ID', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<input type="text" id="cf_account_id" name="cf_account_id" class="regular-text" value="<?php echo esc_attr( $settings['cf_account_id'] ); ?>" autocomplete="off">
								<p class="description"><?php esc_html_e( 'Shown on the right side of the Cloudflare dashboard home page.', 'gocnhakim-instagram-sync' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="cf_api_token"><?php esc_html_e( 'API token', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<input type="password" id="cf_api_token" name="cf_api_token" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( $has_token ? __( 'Leave empty to keep the saved token', 'gocnhakim-instagram-sync' ) : '' ); ?>">
								<p class="description"><?php esc_html_e( 'Create it in Cloudflare under My Profile > API Tokens, with the Cloudflare Images edit permission. Saved in the database and never shown again.', 'gocnhakim-instagram-sync' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>
				<?php submit_button( __( 'Save settings', 'gocnhakim-instagram-sync' ) ); ?>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="gocnhakim_cf_test">
				<?php wp_nonce_field( 'gocnhakim_cf_test' ); ?>
				<?php submit_button( __( 'Test connection', 'gocnhakim-instagram-sync' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	public static function handle_save() {
		self::guard( 'gocnhakim_cf_save' );

		$settings                 = GOCNHAKIM_IG_Settings::get();
		$settings['cf_enabled']   = isset( $_POST['cf_enabled'] ) ? 1 : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		$settings['cf_account_id'] = self::post_text( 'cf_account_id' );

		$token = self::post_text( 'cf_api_token' );
		if ( '' !== $token ) {
			$settings['cf_api_token'] = $token;
		}

		GOCNHAKIM_IG_Settings::update( $settings );
		self::back( 'success', __( 'Cloudflare settings saved.', 'gocnhakim-instagram-sync' ) );
	}

	public static function handle_test() {
		self::guard( 'gocnhakim_cf_test' );

		$settings = GOCNHAKIM_IG_Settings::get();
		if ( '' === $settings['cf_account_id'] || '' === $settings['cf_api_token'] ) {
			self::back( 'error', __( 'Save the account ID and the API token first.', 'gocnhakim-instagram-sync' ) );
		}

		$result = GOCNHAKIM_IG_Cloudflare::check( $settings['cf_account_id'], $settings['cf_api_token'] );
		if ( is_wp_error( $result ) ) {
			self::back( 'error', $result->get_error_message() );
		}

		self::back( 'success', __( 'Connected to Cloudflare Images.', 'gocnhakim-instagram-sync' ) );
	}

	/**
	 * @param string $nonce_action Nonce action name.
	 */
	private static function guard( $nonce_action ) {
		check_admin_referer( $nonce_action );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'gocnhakim-instagram-sync' ) );
		}
	}

	/**
	 * Shows the message on the next page view. The notice is shown by GOCNHAKIM_IG_Admin::show_notice().
	 *
	 * @param string $type success or error.
	 * @param string $text Message.
	 */
	private static function back( $type, $text ) {
		set_transient(
			'gocnhakim_ig_notice_' . get_current_user_id(),
			array(
				'type' => $type,
				'text' => $text,
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * @param string $key POST field name.
	 * @return string
	 */
	private static function post_text( $key ) {
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
	}
}
