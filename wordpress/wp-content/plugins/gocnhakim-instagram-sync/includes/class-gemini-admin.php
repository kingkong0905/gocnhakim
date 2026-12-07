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

	const PAGE          = 'gocnhakim-gemini';
	const ERRORS_OPTION = 'gocnhakim_gemini_last_errors';
	const QUEUE_OPTION  = 'gocnhakim_gemini_refresh_queue'; // Product IDs still waiting for the background update.
	const RESULT_OPTION = 'gocnhakim_gemini_refresh_result';
	const BATCH_HOOK    = 'gocnhakim_gemini_refresh_batch';
	const BATCH_SIZE    = 5;  // Products per background run. Each one is a Gemini request, so this stays under the per-minute limit.
	const BATCH_DELAY   = 30; // Seconds between two background runs.
	const ERRORS_KEEP   = 50; // Failures kept for the page.

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_post_gocnhakim_gemini_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_gocnhakim_gemini_models', array( __CLASS__, 'handle_models' ) );
		add_action( 'admin_post_gocnhakim_gemini_refresh', array( __CLASS__, 'handle_refresh' ) );
		add_action( self::BATCH_HOOK, array( __CLASS__, 'run_refresh_batch' ) );
		add_action( 'admin_post_gocnhakim_gemini_product', array( __CLASS__, 'handle_product' ) );
		// Products list: an "Update with Gemini" link under each product's name. wp-admin only.
		add_filter( 'post_row_actions', array( __CLASS__, 'add_row_action' ), 10, 2 );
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
			<p><?php esc_html_e( 'When this is on, each new product gets a URL made from its photo and Instagram caption, for example /product/hoa-huong-duong-vang/. The sync keeps the URL of existing products, so links do not change, unless you use the update button below.', 'gocnhakim-instagram-sync' ); ?></p>
			<p><?php esc_html_e( 'Get an API key from Google AI Studio (aistudio.google.com) and paste it below, then click Save settings. The model list loads from the key you paste. Each product sends its photo and caption to Google.', 'gocnhakim-instagram-sync' ); ?></p>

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

			<div style="display: flex; gap: 8px; max-width: 820px;">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="gocnhakim_gemini_models">
					<?php wp_nonce_field( 'gocnhakim_gemini_models' ); ?>
					<?php submit_button( __( 'Load models', 'gocnhakim-instagram-sync' ), 'secondary', 'submit', false ); ?>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Rewrite the URL and SEO fields of every existing Instagram product with Gemini? Old product links will change.', 'gocnhakim-instagram-sync' ) ); ?>');">
					<input type="hidden" name="action" value="gocnhakim_gemini_refresh">
					<?php wp_nonce_field( 'gocnhakim_gemini_refresh' ); ?>
					<?php submit_button( __( 'Update URLs and SEO of existing products', 'gocnhakim-instagram-sync' ), 'primary', 'submit', false ); ?>
				</form>
			</div>
			<p class="description" style="max-width: 820px;"><?php esc_html_e( 'This rewrites the URL, SEO title, meta description and photo alt text of every product that came from Instagram, using its photo and caption. The product name is not changed: the sync copies the name from the caption. Old product links stop working unless WordPress redirects them.', 'gocnhakim-instagram-sync' ); ?></p>
			<?php
			$status = self::refresh_status();
			if ( $status['total'] > 0 ) :
				?>
				<p class="description" style="max-width: 820px;">
					<?php
					printf(
						/* translators: 1: products updated, 2: products in the update, 3: products failed, 4: products waiting */
						esc_html__( 'Last update: %1$d of %2$d products updated, %3$d failed, %4$d waiting.', 'gocnhakim-instagram-sync' ),
						(int) $status['updated'],
						(int) $status['total'],
						(int) $status['failed'],
						(int) $status['waiting']
					);
					if ( $status['waiting'] > 0 ) {
						/* translators: %d: products per background run */
						echo ' ' . esc_html( sprintf( __( 'Updates run in the background, %d products at a time. Refresh this page to see progress.', 'gocnhakim-instagram-sync' ), self::BATCH_SIZE ) );
					}
					if ( $status['stopped'] ) {
						echo ' ' . esc_html( $status['reason'] );
					}
					?>
				</p>
			<?php endif; ?>
			<?php
			$last_errors = get_option( self::ERRORS_OPTION, array() );
			if ( ! empty( $last_errors ) ) :
				?>
				<h2><?php esc_html_e( 'Last URL update errors', 'gocnhakim-instagram-sync' ); ?></h2>
				<p class="description"><?php echo esc_html( sprintf( /* translators: %d: number of errors */ __( '%d failures. Each one is also written to the server log (docker logs).', 'gocnhakim-instagram-sync' ), count( $last_errors ) ) ); ?></p>
				<table class="widefat striped" style="max-width: 820px;">
					<thead><tr><th><?php esc_html_e( 'Time', 'gocnhakim-instagram-sync' ); ?></th><th><?php esc_html_e( 'Product', 'gocnhakim-instagram-sync' ); ?></th><th><?php esc_html_e( 'Reason', 'gocnhakim-instagram-sync' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $last_errors as $row ) : ?>
						<tr>
							<td><?php echo esc_html( wp_date( 'Y-m-d H:i:s', (int) $row['time'] ) ); ?></td>
							<td><a href="<?php echo esc_url( (string) get_edit_post_link( (int) $row['product'] ) ); ?>"><?php echo esc_html( $row['name'] ); ?></a></td>
							<td><?php echo esc_html( $row['message'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function handle_save() {
		self::guard( 'gocnhakim_gemini_save' );

		$settings                   = GOCNHAKIM_IG_Settings::get();
		$settings['gemini_enabled'] = isset( $_POST['gemini_enabled'] ) ? 1 : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		$settings['gemini_model']   = self::post_text( 'gemini_model' );

		$typed  = self::post_text( 'gemini_api_key' );
		$result = self::apply_key( $typed, $settings );
		if ( is_wp_error( $result ) ) {
			self::back( 'error', __( 'The API key was not saved.', 'gocnhakim-instagram-sync' ) . ' ' . $result->get_error_message() );
		}

		GOCNHAKIM_IG_Settings::update( $result );

		if ( '' !== $typed ) {
			$count = count( (array) get_option( GOCNHAKIM_IG_Gemini::MODELS_META, array() ) );
			/* translators: %d: number of models */
			self::back( 'success', sprintf( __( 'API key saved. Found %d models. Pick one and save again if needed.', 'gocnhakim-instagram-sync' ), $count ) );
		}

		self::back( 'success', __( 'Gemini settings saved.', 'gocnhakim-instagram-sync' ) );
	}

	/**
	 * Checks a typed API key and loads its models. Returns the settings to save. An empty key keeps the saved key.
	 * A key that Google rejects is not saved, and the error is returned.
	 *
	 * @param string $typed    Key typed in the form, or '' to keep the saved key.
	 * @param array  $settings Settings as they are now.
	 * @return array|WP_Error
	 */
	public static function apply_key( $typed, array $settings ) {
		if ( '' === $typed ) {
			return $settings;
		}

		$models = GOCNHAKIM_IG_Gemini::check( $typed );
		if ( is_wp_error( $models ) ) {
			return $models;
		}
		if ( empty( $models ) ) {
			return new WP_Error( 'gocnhakim_gemini_nomodels', __( 'This key has no models that can generate text.', 'gocnhakim-instagram-sync' ) );
		}

		update_option( GOCNHAKIM_IG_Gemini::MODELS_META, $models, false );
		$settings['gemini_api_key'] = $typed;
		if ( '' === $settings['gemini_model'] || ! in_array( $settings['gemini_model'], $models, true ) ) {
			$settings['gemini_model'] = (string) reset( $models );
		}

		return $settings;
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
	 * Products list: an "Update with Gemini" link in the row actions of each product. It rewrites that one product.
	 *
	 * @param array   $actions Row actions of the product.
	 * @param WP_Post $post    The product.
	 * @return array
	 */
	public static function add_row_action( $actions, $post ) {
		if ( ! $post instanceof WP_Post || 'product' !== $post->post_type || 'trash' === $post->post_status || ! current_user_can( 'manage_woocommerce' ) ) {
			return $actions;
		}

		$url     = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'gocnhakim_gemini_product',
					'product' => (int) $post->ID,
				),
				admin_url( 'admin-post.php' )
			),
			self::product_nonce( $post->ID )
		);
		$confirm = __( "Rewrite this product's name, URL, description and SEO fields with Gemini? Its old link will stop working unless WordPress redirects it.", 'gocnhakim-instagram-sync' );
		$link    = '<a href="' . esc_url( $url ) . '" onclick="return confirm(\'' . esc_js( $confirm ) . '\');">' . esc_html__( 'Update with Gemini', 'gocnhakim-instagram-sync' ) . '</a>';

		// Placed after "Edit", so the link sits with the other product actions.
		$new = array();
		foreach ( $actions as $key => $action ) {
			$new[ $key ] = $action;
			if ( 'edit' === $key ) {
				$new['gocnhakim_gemini'] = $link;
			}
		}
		if ( ! isset( $new['gocnhakim_gemini'] ) ) {
			$new['gocnhakim_gemini'] = $link;
		}
		return $new;
	}

	/**
	 * Row action: writes Gemini's name, URL, description and SEO fields on one product, then returns to the products list.
	 * The call runs now, not in the background, because one product takes a few seconds.
	 */
	public static function handle_product() {
		$product_id = isset( $_GET['product'] ) ? absint( wp_unslash( $_GET['product'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked by check_admin_referer() below.
		check_admin_referer( self::product_nonce( $product_id ) );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'gocnhakim-instagram-sync' ) );
		}

		// Back to the list the link was clicked on, so its filters and page stay as they were.
		$list = wp_get_referer();
		if ( ! $list ) {
			$list = admin_url( 'edit.php?post_type=product' );
		}

		// The "for new products" switch does not matter here: a button press always asks Gemini, as long as a key and model are saved.
		$settings = GOCNHAKIM_IG_Settings::get();
		if ( '' === $settings['gemini_api_key'] || '' === $settings['gemini_model'] ) {
			self::back( 'error', __( 'Save a Gemini API key and model on the Gemini Product URLs page first.', 'gocnhakim-instagram-sync' ), $list );
		}

		$product = $product_id ? wc_get_product( $product_id ) : false;
		if ( ! $product || 'product' !== get_post_type( $product_id ) || 'trash' === $product->get_status() ) {
			self::back( 'error', __( 'That product was not found, or it is in the trash.', 'gocnhakim-instagram-sync' ), $list );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 120 ); // One Gemini call can take up to a minute.
		}

		$outcome = self::refresh_product( $product, $settings );
		if ( is_wp_error( $outcome ) ) {
			/* translators: 1: product name, 2: reason */
			self::back( 'error', sprintf( __( 'Gemini did not update "%1$s": %2$s', 'gocnhakim-instagram-sync' ), $product->get_name(), $outcome->get_error_message() ), $list );
		}

		/* translators: %s: product name */
		self::back( 'success', sprintf( __( 'Gemini updated "%s".', 'gocnhakim-instagram-sync' ), $product->get_name() ), $list );
	}

	/**
	 * Nonce action of the row link for one product. The ID is part of it, so a link cannot be reused for another product.
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	private static function product_nonce( $product_id ) {
		return 'gocnhakim_gemini_product_' . (int) $product_id;
	}

	/**
	 * Button: queues a new Gemini URL for every existing product that came from Instagram. The updates run in the
	 * background, so the page does not wait for them.
	 */
	public static function handle_refresh() {
		self::guard( 'gocnhakim_gemini_refresh' );

		$settings = GOCNHAKIM_IG_Settings::get();
		if ( ! GOCNHAKIM_IG_Gemini::enabled( $settings ) ) {
			self::back( 'error', __( 'Turn on Gemini and save the API key and model first.', 'gocnhakim-instagram-sync' ) );
		}

		$queued = self::start_refresh();
		if ( is_wp_error( $queued ) ) {
			self::back( 'error', $queued->get_error_message() );
		}
		if ( 0 === $queued ) {
			self::back( 'error', __( 'No products came from Instagram, so there is nothing to update.', 'gocnhakim-instagram-sync' ) );
		}

		/* translators: 1: products queued, 2: products per background run */
		self::back( 'success', sprintf( __( 'Queued %1$d products. They update in the background, %2$d at a time. Refresh this page to see progress.', 'gocnhakim-instagram-sync' ), $queued, self::BATCH_SIZE ) );
	}

	/**
	 * Queues every live product that has an Instagram post ID, for the background runs. Trashed products are skipped.
	 * Returns the number queued, or WP_Error while an earlier update still has products waiting.
	 *
	 * @return int|WP_Error
	 */
	public static function start_refresh() {
		$waiting = count( self::queue() );
		if ( $waiting > 0 && wp_next_scheduled( self::BATCH_HOOK ) ) {
			/* translators: %d: products still waiting for the earlier update */
			return new WP_Error( 'gocnhakim_gemini_running', sprintf( __( 'An update is already running: %d products are still waiting.', 'gocnhakim-instagram-sync' ), $waiting ) );
		}

		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'meta_key'       => '_ig_media_id',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);

		update_option( self::QUEUE_OPTION, $ids, false );
		update_option( self::RESULT_OPTION, self::empty_result( count( $ids ) ), false );
		delete_option( self::ERRORS_OPTION );
		if ( $ids ) {
			self::schedule( 0 );
		}
		return count( $ids );
	}

	/**
	 * Background run, started by WP-Cron: updates the next products in the queue, then schedules the next run while
	 * products are still waiting.
	 */
	public static function run_refresh_batch() {
		if ( empty( self::queue() ) ) {
			return;
		}

		$settings = GOCNHAKIM_IG_Settings::get();
		if ( ! GOCNHAKIM_IG_Gemini::enabled( $settings ) ) {
			// Gemini was turned off, or its key or model removed. The rest of the queue is dropped, and the page says so.
			$result            = self::result();
			$result['skipped'] += count( self::queue() );
			$result['stopped'] = true;
			$result['reason']  = __( 'Gemini is off, so the products still waiting were not updated.', 'gocnhakim-instagram-sync' );
			update_option( self::RESULT_OPTION, $result, false );
			delete_option( self::QUEUE_OPTION );
			return;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 600 );
		}

		$result = self::result();
		for ( $run = 0; $run < self::BATCH_SIZE; $run++ ) {
			$queue = self::queue();
			if ( empty( $queue ) ) {
				break;
			}

			// The product leaves the queue before it is tried. If it crashes PHP, it cannot hold up the rest of the queue.
			$id = (int) array_shift( $queue );
			update_option( self::QUEUE_OPTION, $queue, false );

			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}

			$outcome = self::refresh_product( $product, $settings );
			if ( is_wp_error( $outcome ) ) {
				++$result['failed'];
				self::record_error( $product, $outcome->get_error_message() );
				if ( 'gocnhakim_gemini_quota' === $outcome->get_error_code() ) {
					// The daily quota is gone for today. Every other product would fail too, so the rest of the queue is dropped.
					$result['skipped'] = count( $queue );
					$result['stopped'] = true;
					/* translators: %d: products not tried because the quota ran out */
					$result['reason'] = sprintf( __( 'Stopped at the daily Gemini quota; %d products were not tried. Try again after the reset time in the reason below, or enable billing in Google AI Studio.', 'gocnhakim-instagram-sync' ), $result['skipped'] );
					update_option( self::RESULT_OPTION, $result, false );
					update_option( self::QUEUE_OPTION, array(), false );
					return;
				}
			} else {
				++$result['updated'];
			}
			update_option( self::RESULT_OPTION, $result, false );
		}

		if ( ! empty( self::queue() ) ) {
			self::schedule( self::BATCH_DELAY );
		}
	}

	/**
	 * Progress of the update, for the Gemini page.
	 *
	 * @return array{total:int,updated:int,failed:int,skipped:int,stopped:bool,reason:string,waiting:int}
	 */
	public static function refresh_status() {
		return array_merge( self::result(), array( 'waiting' => count( self::queue() ) ) );
	}

	/**
	 * Writes Gemini's URL and SEO fields on one product. Returns true, or WP_Error with the reason.
	 *
	 * @param WC_Product $product  Product.
	 * @param array      $settings Plugin settings.
	 * @return true|WP_Error
	 */
	private static function refresh_product( $product, array $settings ) {
		$caption = wp_strip_all_tags( (string) $product->get_description() );
		$content = GOCNHAKIM_IG_Gemini::product_content( $product->get_image_id(), $caption, $product->get_name(), $settings );
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		if ( '' === $content['slug'] ) {
			return new WP_Error( 'gocnhakim_gemini_noslug', __( 'Gemini returned no URL for this product.', 'gocnhakim-instagram-sync' ) );
		}

		GOCNHAKIM_IG_Gemini::store( $product, $content );
		return true;
	}

	/**
	 * @param int $total Products in the update.
	 * @return array
	 */
	private static function empty_result( $total ) {
		return array(
			'total'   => (int) $total,
			'updated' => 0,
			'failed'  => 0,
			'skipped' => 0,
			'stopped' => false,
			'reason'  => '',
		);
	}

	/**
	 * @return array The stored progress, with every key present.
	 */
	private static function result() {
		$stored = get_option( self::RESULT_OPTION, array() );
		return array_merge( self::empty_result( 0 ), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * @return int[] Product IDs still waiting for the background update.
	 */
	private static function queue() {
		$queue = get_option( self::QUEUE_OPTION, array() );
		return is_array( $queue ) ? array_values( $queue ) : array();
	}

	/**
	 * Keeps a failure for the Gemini page. Only the newest ERRORS_KEEP are kept.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $message Reason.
	 */
	private static function record_error( $product, $message ) {
		$errors   = get_option( self::ERRORS_OPTION, array() );
		$errors   = is_array( $errors ) ? $errors : array();
		$errors[] = self::error_row( $product, $message );
		update_option( self::ERRORS_OPTION, array_slice( $errors, -self::ERRORS_KEEP ), false );
	}

	/**
	 * @param int $delay Seconds from now.
	 */
	private static function schedule( $delay ) {
		if ( ! wp_next_scheduled( self::BATCH_HOOK ) ) {
			wp_schedule_single_event( time() + (int) $delay, self::BATCH_HOOK );
		}
	}

	/**
	 * One failure: written to the server log and kept for the Gemini page.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $message Reason.
	 * @return array
	 */
	private static function error_row( $product, $message ) {
		$row = array(
			'time'    => time(),
			'product' => $product->get_id(),
			'name'    => $product->get_name(),
			'message' => $message,
		);
		error_log( 'gocnhakim Gemini: product ' . $row['product'] . ' (' . $row['name'] . '): ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- server log for the admin.
		return $row;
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
	 * @param string $type     success or error.
	 * @param string $text     Message.
	 * @param string $location Page to go back to. Empty for the Gemini page.
	 */
	private static function back( $type, $text, $location = '' ) {
		set_transient(
			'gocnhakim_ig_notice_' . get_current_user_id(),
			array(
				'type' => $type,
				'text' => $text,
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( '' !== $location ? $location : admin_url( 'admin.php?page=' . self::PAGE ) );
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
