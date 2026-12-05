<?php
/**
 * WooCommerce > Cloudflare R2: settings page, test connection and resync.
 *
 * @package gocnhakim_instagram_sync
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GOCNHAKIM_IG_R2_Admin {

	const PAGE = 'gocnhakim-r2';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_post_gocnhakim_r2_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_gocnhakim_r2_test', array( __CLASS__, 'handle_test' ) );
		add_action( 'admin_post_gocnhakim_r2_resync', array( __CLASS__, 'handle_resync' ) );
	}

	public static function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Cloudflare R2', 'gocnhakim-instagram-sync' ),
			__( 'Cloudflare R2', 'gocnhakim-instagram-sync' ),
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
					'meta_key'       => GOCNHAKIM_IG_R2::UPLOADED_META,
					'fields'         => 'ids',
					'posts_per_page' => -1,
					'no_found_rows'  => true,
				)
			)
		);
		$status   = GOCNHAKIM_IG_R2::status();
		$has_key  = '' !== $settings['r2_secret_access_key'];
		$busy     = $status['waiting'] > 0;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Cloudflare R2', 'gocnhakim-instagram-sync' ); ?></h1>
			<p><?php esc_html_e( 'When this is on, each product photo is uploaded to an R2 bucket during the Instagram sync, and the shop serves it from the bucket\'s public domain. Photos that are not uploaded yet keep showing from this site.', 'gocnhakim-instagram-sync' ); ?></p>
			<p><?php esc_html_e( 'You need an R2 bucket with a public custom domain, and an R2 API token with Object Read & Write permission for that bucket.', 'gocnhakim-instagram-sync' ); ?></p>

			<table class="widefat striped" style="max-width: 820px; margin-bottom: 24px;">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Photos on R2', 'gocnhakim-instagram-sync' ); ?></th>
						<td><?php echo esc_html( (string) $uploaded ); ?></td>
					</tr>
					<?php if ( $status['total'] > 0 ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Resync', 'gocnhakim-instagram-sync' ); ?></th>
							<td>
								<?php
								printf(
									/* translators: 1: photos done, 2: photos in the resync, 3: photos waiting, 4: photos failed */
									esc_html__( '%1$d of %2$d done, %3$d waiting, %4$d failed.', 'gocnhakim-instagram-sync' ),
									(int) $status['done'],
									(int) $status['total'],
									(int) $status['waiting'],
									(int) $status['failed']
								);
								if ( $busy ) {
									echo ' ' . esc_html__( 'Background uploads run 10 photos at a time. Refresh this page to see progress.', 'gocnhakim-instagram-sync' );
								}
								if ( ! empty( $status['errors'] ) ) {
									echo '<ul style="margin: 8px 0 0 16px; list-style: disc;">';
									foreach ( $status['errors'] as $error ) {
										echo '<li>' . esc_html( $error ) . '</li>';
									}
									echo '</ul>';
								}
								?>
							</td>
						</tr>
					<?php endif; ?>
					<?php $kf_last_error = GOCNHAKIM_IG_R2::last_error(); ?>
					<?php if ( ! empty( $kf_last_error['message'] ) ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Last upload error', 'gocnhakim-instagram-sync' ); ?></th>
							<td style="color: #b32d2e;"><?php echo esc_html( $kf_last_error['message'] ); ?></td>
						</tr>
					<?php endif; ?>
				</tbody>
			</table>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width: 820px;">
				<input type="hidden" name="action" value="gocnhakim_r2_save">
				<?php wp_nonce_field( 'gocnhakim_r2_save' ); ?>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Cloudflare R2', 'gocnhakim-instagram-sync' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="r2_enabled" value="1" <?php checked( (int) $settings['r2_enabled'], 1 ); ?>>
									<?php esc_html_e( 'Upload product photos to R2 during the sync and serve them from there', 'gocnhakim-instagram-sync' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="r2_account_id"><?php esc_html_e( 'Account ID', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<input type="text" id="r2_account_id" name="r2_account_id" class="regular-text" value="<?php echo esc_attr( $settings['r2_account_id'] ); ?>" autocomplete="off">
								<p class="description"><?php esc_html_e( 'Shown on the right side of the Cloudflare dashboard home page.', 'gocnhakim-instagram-sync' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="r2_bucket"><?php esc_html_e( 'Bucket name', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<input type="text" id="r2_bucket" name="r2_bucket" class="regular-text" value="<?php echo esc_attr( $settings['r2_bucket'] ); ?>" autocomplete="off">
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="r2_public_url"><?php esc_html_e( 'Public URL', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<input type="url" id="r2_public_url" name="r2_public_url" class="regular-text" value="<?php echo esc_attr( $settings['r2_public_url'] ); ?>" placeholder="https://images.gocnhakim.com">
								<p class="description"><?php esc_html_e( 'The custom domain connected to the bucket (R2 > bucket > Settings > Public access). No slash at the end.', 'gocnhakim-instagram-sync' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="r2_access_key_id"><?php esc_html_e( 'Access key ID', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<input type="text" id="r2_access_key_id" name="r2_access_key_id" class="regular-text" value="<?php echo esc_attr( $settings['r2_access_key_id'] ); ?>" autocomplete="off">
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="r2_secret_access_key"><?php esc_html_e( 'Secret access key', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<input type="password" id="r2_secret_access_key" name="r2_secret_access_key" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( $has_key ? __( 'Leave empty to keep the saved key', 'gocnhakim-instagram-sync' ) : '' ); ?>">
								<p class="description"><?php esc_html_e( 'Shown once when the R2 API token is created. Saved in the database and never shown again.', 'gocnhakim-instagram-sync' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>
				<?php submit_button( __( 'Save settings', 'gocnhakim-instagram-sync' ) ); ?>
			</form>

			<div style="display: flex; gap: 8px; max-width: 820px;">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="gocnhakim_r2_test">
					<?php wp_nonce_field( 'gocnhakim_r2_test' ); ?>
					<?php submit_button( __( 'Test connection', 'gocnhakim-instagram-sync' ), 'secondary', 'submit', false ); ?>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Upload every product photo to R2 again? Photos are replaced in the bucket.', 'gocnhakim-instagram-sync' ) ); ?>');">
					<input type="hidden" name="action" value="gocnhakim_r2_resync">
					<?php wp_nonce_field( 'gocnhakim_r2_resync' ); ?>
					<?php submit_button( __( 'Resync all product photos', 'gocnhakim-instagram-sync' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	public static function handle_save() {
		self::guard( 'gocnhakim_r2_save' );

		$settings                       = GOCNHAKIM_IG_Settings::get();
		$settings['r2_enabled']         = isset( $_POST['r2_enabled'] ) ? 1 : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		$settings['r2_account_id']      = self::post_text( 'r2_account_id' );
		$settings['r2_bucket']          = self::post_text( 'r2_bucket' );
		$settings['r2_access_key_id']   = self::post_text( 'r2_access_key_id' );
		$settings['r2_public_url']      = untrailingslashit( esc_url_raw( self::post_text( 'r2_public_url' ) ) );

		$secret = self::post_text( 'r2_secret_access_key' );
		if ( '' !== $secret ) {
			$settings['r2_secret_access_key'] = $secret;
		}

		GOCNHAKIM_IG_Settings::update( $settings );
		self::back( 'success', __( 'Cloudflare R2 settings saved.', 'gocnhakim-instagram-sync' ) );
	}

	public static function handle_test() {
		self::guard( 'gocnhakim_r2_test' );

		$settings = GOCNHAKIM_IG_Settings::get();
		if ( '' === $settings['r2_account_id'] || '' === $settings['r2_access_key_id'] || '' === $settings['r2_secret_access_key'] || '' === $settings['r2_bucket'] ) {
			self::back( 'error', __( 'Save the account ID, bucket, access key and secret first.', 'gocnhakim-instagram-sync' ) );
		}

		$result = GOCNHAKIM_IG_R2::check( $settings );
		if ( is_wp_error( $result ) ) {
			self::back( 'error', $result->get_error_message() );
		}

		self::back( 'success', __( 'Connected to the R2 bucket.', 'gocnhakim-instagram-sync' ) );
	}

	public static function handle_resync() {
		self::guard( 'gocnhakim_r2_resync' );

		$settings = GOCNHAKIM_IG_Settings::get();
		if ( ! GOCNHAKIM_IG_R2::enabled( $settings ) ) {
			self::back( 'error', __( 'Turn on R2 and save the settings first.', 'gocnhakim-instagram-sync' ) );
		}

		$queued = GOCNHAKIM_IG_R2::start_resync();
		/* translators: %d: number of product photos queued */
		self::back( 'success', sprintf( __( 'Queued %d product photos. They upload in the background, 10 at a time.', 'gocnhakim-instagram-sync' ), $queued ) );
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
