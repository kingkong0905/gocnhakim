<?php
/**
 * WooCommerce > Gemini Product URLs: settings page and its actions.
 *
 * @package gocnhakim_instagram_sync
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GOCNHAKIM_IG_Gemini_Admin {

	const PAGE = 'gocnhakim-gemini';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_post_gocnhakim_gemini_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_gocnhakim_gemini_models', array( __CLASS__, 'handle_models' ) );
	}

	public static function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Gemini Product URLs', 'gocnhakim-instagram-sync' ),
			__( 'Gemini Product URLs', 'gocnhakim-instagram-sync' ),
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
		$models   = get_option( GOCNHAKIM_IG_Gemini::MODELS_META, array() );
		if ( ! is_array( $models ) ) {
			$models = array();
		}
		if ( '' !== $settings['gemini_model'] && ! in_array( $settings['gemini_model'], $models, true ) ) {
			array_unshift( $models, $settings['gemini_model'] );
		}
		$has_key = '' !== $settings['gemini_api_key'];
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Gemini Product URLs', 'gocnhakim-instagram-sync' ); ?></h1>
			<p><?php esc_html_e( 'When this is on, each new product gets a URL made from its photo and Instagram caption, for example /product/hoa-huong-duong-vang/. Products that already exist keep their URL, so existing links do not change.', 'gocnhakim-instagram-sync' ); ?></p>
			<p><?php esc_html_e( 'Get an API key from Google AI Studio (aistudio.google.com) and paste it below. Each new product sends its photo and caption to Google.', 'gocnhakim-instagram-sync' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width: 820px;">
				<input type="hidden" name="action" value="gocnhakim_gemini_save">
				<?php wp_nonce_field( 'gocnhakim_gemini_save' ); ?>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><?php esc_html_e( 'Gemini', 'gocnhakim-instagram-sync' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="gemini_enabled" value="1" <?php checked( (int) $settings['gemini_enabled'], 1 ); ?>>
									<?php esc_html_e( 'Write URLs for new products with Gemini', 'gocnhakim-instagram-sync' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gemini_api_key"><?php esc_html_e( 'API key', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<input type="password" id="gemini_api_key" name="gemini_api_key" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( $has_key ? __( 'Leave empty to keep the saved key', 'gocnhakim-instagram-sync' ) : '' ); ?>">
								<p class="description"><?php esc_html_e( 'Saved in the database and never shown again.', 'gocnhakim-instagram-sync' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gemini_model"><?php esc_html_e( 'Model', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<select id="gemini_model" name="gemini_model">
									<option value=""><?php esc_html_e( '— Load models first —', 'gocnhakim-instagram-sync' ); ?></option>
									<?php
									foreach ( $models as $model ) {
										printf( '<option value="%1$s"%2$s>%1$s</option>', esc_attr( $model ), selected( $settings['gemini_model'], $model, false ) );
									}
									?>
								</select>
								<p class="description"><?php esc_html_e( 'Pick a model with image input, such as a Flash model. Use Load models to refresh the list.', 'gocnhakim-instagram-sync' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>
				<?php submit_button( __( 'Save settings', 'gocnhakim-instagram-sync' ) ); ?>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="gocnhakim_gemini_models">
				<?php wp_nonce_field( 'gocnhakim_gemini_models' ); ?>
				<?php submit_button( __( 'Load models', 'gocnhakim-instagram-sync' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	public static function handle_save() {
		self::guard( 'gocnhakim_gemini_save' );

		$settings                    = GOCNHAKIM_IG_Settings::get();
		$settings['gemini_enabled']  = isset( $_POST['gemini_enabled'] ) ? 1 : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		$settings['gemini_model']    = self::post_text( 'gemini_model' );

		$key = self::post_text( 'gemini_api_key' );
		if ( '' !== $key ) {
			$settings['gemini_api_key'] = $key;
		}

		GOCNHAKIM_IG_Settings::update( $settings );
		self::back( 'success', __( 'Gemini settings saved.', 'gocnhakim-instagram-sync' ) );
	}

	public static function handle_models() {
		self::guard( 'gocnhakim_gemini_models' );

		$settings = GOCNHAKIM_IG_Settings::get();
		if ( '' === $settings['gemini_api_key'] ) {
			self::back( 'error', __( 'Save an API key first.', 'gocnhakim-instagram-sync' ) );
		}

		$models = GOCNHAKIM_IG_Gemini::check( $settings['gemini_api_key'] );
		if ( is_wp_error( $models ) ) {
			self::back( 'error', $models->get_error_message() );
		}
		if ( empty( $models ) ) {
			self::back( 'error', __( 'This key has no models that can generate text.', 'gocnhakim-instagram-sync' ) );
		}

		update_option( GOCNHAKIM_IG_Gemini::MODELS_META, $models, false );
		if ( '' === $settings['gemini_model'] ) {
			$settings['gemini_model'] = (string) reset( $models );
			GOCNHAKIM_IG_Settings::update( $settings );
		}

		/* translators: %d: number of models */
		self::back( 'success', sprintf( __( 'Found %d models. Pick one and save.', 'gocnhakim-instagram-sync' ), count( $models ) ) );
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
