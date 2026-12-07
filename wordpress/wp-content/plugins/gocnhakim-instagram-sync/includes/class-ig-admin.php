<?php
/**
 * WooCommerce > Instagram Sync: settings page and its actions.
 *
 * @package gocnhakim_instagram_sync
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GOCNHAKIM_IG_Admin {

	const PAGE = 'gocnhakim-instagram-sync';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_post_gocnhakim_ig_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_gocnhakim_ig_test', array( __CLASS__, 'handle_test' ) );
		add_action( 'admin_post_gocnhakim_ig_sync_now', array( __CLASS__, 'handle_sync_now' ) );
		add_action( 'admin_notices', array( __CLASS__, 'show_notice' ) );
		// wp-admin only: these hooks fire on the WooCommerce products list. The storefront does not use them.
		// Priority 100 runs after WooCommerce has built its own column list.
		add_filter( 'manage_edit-product_columns', array( __CLASS__, 'add_source_column' ), 100 );
		add_action( 'manage_product_posts_custom_column', array( __CLASS__, 'render_source_column' ), 10, 2 );
	}

	/**
	 * Products list: a Source column after the product name.
	 *
	 * @param array $columns Columns of the list.
	 * @return array
	 */
	public static function add_source_column( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'name' === $key ) {
				$new['gocnhakim_source'] = __( 'Source', 'gocnhakim-instagram-sync' );
			}
		}
		if ( ! isset( $new['gocnhakim_source'] ) ) {
			$new['gocnhakim_source'] = __( 'Source', 'gocnhakim-instagram-sync' );
		}
		return $new;
	}

	/**
	 * Source column: "Instagram" or "Threads", linked to the post. "Manual" for a product made by hand.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Product ID.
	 */
	public static function render_source_column( $column, $post_id ) {
		if ( 'gocnhakim_source' !== $column ) {
			return;
		}

		$media_id = (string) get_post_meta( $post_id, '_ig_media_id', true );
		if ( '' === $media_id ) {
			echo '<span class="description">' . esc_html__( 'Manual', 'gocnhakim-instagram-sync' ) . '</span>';
			return;
		}

		// Brand names: not translated.
		$label     = 'threads' === GOCNHAKIM_IG_Sync::source_of( $media_id ) ? 'Threads' : 'Instagram';
		$permalink = (string) get_post_meta( $post_id, '_ig_permalink', true );
		if ( '' === $permalink ) {
			echo esc_html( $label );
			return;
		}
		echo '<a href="' . esc_url( $permalink ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . '</a>';
	}

	public static function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Instagram Sync', 'gocnhakim-instagram-sync' ),
			__( 'Instagram Sync', 'gocnhakim-instagram-sync' ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'gocnhakim-instagram-sync' ) );
		}

		$settings   = GOCNHAKIM_IG_Settings::get();
		$report     = get_option( GOCNHAKIM_IG_Sync::REPORT_OPTION, array() );
		$next       = wp_next_scheduled( GOCNHAKIM_IG_Sync::CRON_HOOK );
		$issued     = (int) $settings['token_issued_at'];
		$date_fmt   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$is_apify   = 'apify' === $settings['provider'];
		$connected  = $is_apify ? '' !== $settings['apify_token'] : '' !== $settings['access_token'];
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Instagram Sync', 'gocnhakim-instagram-sync' ); ?></h1>
			<p><?php esc_html_e( 'Each Instagram post, and each Threads post with a photo, becomes a product. The product name comes from the first line of the caption, and the price from the caption too. Put the price in the caption as "Giá 350k", "Giá: 350.000đ" or "$12.50". Posts without a price are imported too, and show a contact label instead of a price.', 'gocnhakim-instagram-sync' ); ?></p>

			<table class="widefat striped" style="max-width: 820px; margin-bottom: 24px;">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Source', 'gocnhakim-instagram-sync' ); ?></th>
						<td>
							<?php
							echo $is_apify
								? esc_html__( 'Apify scraper', 'gocnhakim-instagram-sync' )
								: esc_html__( 'Official Instagram API', 'gocnhakim-instagram-sync' );
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Account', 'gocnhakim-instagram-sync' ); ?></th>
						<td>
							<?php
							if ( ! $connected ) {
								esc_html_e( 'Not connected', 'gocnhakim-instagram-sync' );
							} elseif ( '' !== $settings['ig_username'] ) {
								echo esc_html( '@' . $settings['ig_username'] );
							} elseif ( $is_apify && '' !== $settings['apify_username'] ) {
								echo esc_html( '@' . $settings['apify_username'] );
							} else {
								esc_html_e( 'Saved. Use Test connection to check it.', 'gocnhakim-instagram-sync' );
							}
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Threads', 'gocnhakim-instagram-sync' ); ?></th>
						<td>
							<?php
							if ( '' !== $settings['threads_username'] ) {
								echo esc_html( '@' . $settings['threads_username'] );
							} else {
								esc_html_e( 'Off. Enter a username below to read Threads.', 'gocnhakim-instagram-sync' );
							}
							?>
						</td>
					</tr>
					<?php if ( ! $is_apify ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Token', 'gocnhakim-instagram-sync' ); ?></th>
							<td>
								<?php
								if ( $issued ) {
									/* translators: %s: date */
									printf( esc_html__( 'Last renewed %s. It is renewed automatically every 30 days.', 'gocnhakim-instagram-sync' ), esc_html( wp_date( $date_fmt, $issued ) ) );
								}
								?>
							</td>
						</tr>
					<?php endif; ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Next automatic sync', 'gocnhakim-instagram-sync' ); ?></th>
						<td><?php echo $next ? esc_html( wp_date( $date_fmt, $next ) ) : esc_html__( 'Not scheduled', 'gocnhakim-instagram-sync' ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Last sync', 'gocnhakim-instagram-sync' ); ?></th>
						<td>
							<?php
							if ( empty( $report ) ) {
								esc_html_e( 'Never run.', 'gocnhakim-instagram-sync' );
							} else {
								echo esc_html(
									wp_date( $date_fmt, (int) $report['finished'] ) . ' (' . $report['trigger'] . '): ' . strtoupper( $report['status'] )
								);
								echo '<br>' . esc_html( $report['message'] );
								if ( ! empty( $report['errors'] ) ) {
									echo '<ul style="margin: 6px 0 0 18px; list-style: disc;">';
									foreach ( $report['errors'] as $error ) {
										echo '<li>' . esc_html( $error ) . '</li>';
									}
									echo '</ul>';
								}
							}
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Threads sync', 'gocnhakim-instagram-sync' ); ?></th>
						<td>
							<?php
							$threads_pending = get_option( GOCNHAKIM_THREADS_Webhook::PENDING_OPTION, array() );
							$threads_report  = get_option( GOCNHAKIM_IG_Sync::THREADS_REPORT_OPTION, array() );
							$waiting         = is_array( $threads_pending ) && ! empty( $threads_pending['run_id'] );
							if ( $waiting ) {
								/* translators: %s: Apify run ID */
								echo esc_html( sprintf( __( 'Apify run %s is running. The products are made when it reports back.', 'gocnhakim-instagram-sync' ), $threads_pending['run_id'] ) );
								echo '<br>';
							}
							if ( ! empty( $threads_report ) ) {
								echo esc_html( wp_date( $date_fmt, (int) $threads_report['finished'] ) . ' (' . $threads_report['trigger'] . '): ' . strtoupper( $threads_report['status'] ) );
								echo '<br>' . esc_html( $threads_report['message'] );
								if ( ! empty( $threads_report['errors'] ) ) {
									echo '<ul style="margin: 6px 0 0 18px; list-style: disc;">';
									foreach ( $threads_report['errors'] as $error ) {
										echo '<li>' . esc_html( $error ) . '</li>';
									}
									echo '</ul>';
								}
							} elseif ( ! $waiting ) {
								esc_html_e( 'Never run.', 'gocnhakim-instagram-sync' );
							}
							?>
						</td>
					</tr>
				</tbody>
			</table>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width: 820px;">
				<input type="hidden" name="action" value="gocnhakim_ig_save">
				<?php wp_nonce_field( 'gocnhakim_ig_save' ); ?>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="provider"><?php esc_html_e( 'Where posts come from', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<select id="provider" name="provider">
									<option value="apify" <?php selected( $settings['provider'], 'apify' ); ?>><?php esc_html_e( 'Apify scraper (no Meta app needed)', 'gocnhakim-instagram-sync' ); ?></option>
									<option value="instagram" <?php selected( $settings['provider'], 'instagram' ); ?>><?php esc_html_e( 'Official Instagram API (needs a Meta app and token)', 'gocnhakim-instagram-sync' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="apify_token"><?php esc_html_e( 'Apify API token', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<input type="password" id="apify_token" name="apify_token" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( '' !== $settings['apify_token'] ? __( 'Leave empty to keep the saved token', 'gocnhakim-instagram-sync' ) : '' ); ?>">
								<p class="description"><?php esc_html_e( 'From Apify > Settings > API & Integrations. Saved in the database and never shown again.', 'gocnhakim-instagram-sync' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="apify_username"><?php esc_html_e( 'Instagram username to read', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<input type="text" id="apify_username" name="apify_username" class="regular-text" value="<?php echo esc_attr( $settings['apify_username'] ); ?>" placeholder="kim.officialforwork">
								<p class="description"><?php esc_html_e( 'The account must be public.', 'gocnhakim-instagram-sync' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="apify_limit"><?php esc_html_e( 'Posts per sync', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<input type="number" id="apify_limit" name="apify_limit" min="1" max="200" step="1" value="<?php echo esc_attr( (string) $settings['apify_limit'] ); ?>">
								<p class="description"><?php esc_html_e( 'Apify bills each returned post, about $0.0023 per post (check the actor page for the current price). Every sync reads these posts again, so a daily schedule costs less than an hourly one.', 'gocnhakim-instagram-sync' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="threads_username"><?php esc_html_e( 'Threads username to read', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<input type="text" id="threads_username" name="threads_username" class="regular-text" value="<?php echo esc_attr( $settings['threads_username'] ); ?>" placeholder="nasa">
								<p class="description"><?php esc_html_e( 'Read with the same Apify token. Enter the username, @username or a threads.net profile link. The account must be public. Leave empty to skip Threads.', 'gocnhakim-instagram-sync' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="threads_limit"><?php esc_html_e( 'Threads posts per sync', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<input type="number" id="threads_limit" name="threads_limit" min="10" max="200" step="1" value="<?php echo esc_attr( (string) $settings['threads_limit'] ); ?>">
								<p class="description"><?php esc_html_e( 'Between 10 and 200. Apify bills each Threads post it returns, from $2.50 per 1,000 posts (check the actor page for the current price). Text-only posts are not imported, because a product needs a photo.', 'gocnhakim-instagram-sync' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row" colspan="2" style="padding-top: 24px;"><strong><?php esc_html_e( 'Official Instagram API only', 'gocnhakim-instagram-sync' ); ?></strong></th>
						</tr>
						<tr>
							<th scope="row"><label for="access_token"><?php esc_html_e( 'Access token', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<input type="password" id="access_token" name="access_token" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( '' !== $settings['access_token'] ? __( 'Leave empty to keep the saved token', 'gocnhakim-instagram-sync' ) : '' ); ?>">
								<p class="description"><?php esc_html_e( 'Long-lived Instagram user token from the Meta app. Saved in the database and never shown again.', 'gocnhakim-instagram-sync' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="app_secret"><?php esc_html_e( 'App secret (optional)', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<input type="password" id="app_secret" name="app_secret" class="regular-text" autocomplete="off">
								<p class="description"><?php esc_html_e( 'Only needed if the token you paste is short-lived (about 1 hour). It converts the token to a 60-day token and is not stored.', 'gocnhakim-instagram-sync' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="frequency"><?php esc_html_e( 'Sync how often', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<select id="frequency" name="frequency">
									<?php
									$labels = array(
										'hourly'     => __( 'Every hour', 'gocnhakim-instagram-sync' ),
										'twicedaily' => __( 'Twice a day', 'gocnhakim-instagram-sync' ),
										'daily'      => __( 'Once a day', 'gocnhakim-instagram-sync' ),
									);
									foreach ( $labels as $value => $label ) {
										printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( $settings['frequency'], $value, false ), esc_html( $label ) );
									}
									?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="on_removed"><?php esc_html_e( 'When a post is deleted on Instagram', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<select id="on_removed" name="on_removed">
									<option value="draft" <?php selected( $settings['on_removed'], 'draft' ); ?>><?php esc_html_e( 'Move the product to drafts (recommended)', 'gocnhakim-instagram-sync' ); ?></option>
									<option value="keep" <?php selected( $settings['on_removed'], 'keep' ); ?>><?php esc_html_e( 'Leave the product as it is', 'gocnhakim-instagram-sync' ); ?></option>
								</select>
							</td>
						</tr>
					</tbody>
				</table>
				<?php submit_button( __( 'Save settings', 'gocnhakim-instagram-sync' ) ); ?>
			</form>

			<div style="display: flex; gap: 8px;">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="gocnhakim_ig_test">
					<?php wp_nonce_field( 'gocnhakim_ig_test' ); ?>
					<?php submit_button( __( 'Test connection', 'gocnhakim-instagram-sync' ), 'secondary', 'submit', false ); ?>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="gocnhakim_ig_sync_now">
					<?php wp_nonce_field( 'gocnhakim_ig_sync_now' ); ?>
					<?php submit_button( __( 'Sync now', 'gocnhakim-instagram-sync' ), 'primary', 'submit', false ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	public static function handle_save() {
		self::guard( 'gocnhakim_ig_save' );

		$settings = GOCNHAKIM_IG_Settings::get();

		$provider                 = sanitize_key( self::post_text( 'provider' ) );
		$settings['provider']     = in_array( $provider, GOCNHAKIM_IG_Settings::PROVIDERS, true ) ? $provider : 'apify';

		$apify_token = self::post_text( 'apify_token' );
		if ( '' !== $apify_token ) {
			$settings['apify_token'] = $apify_token;
		}
		$settings['apify_username'] = ltrim( preg_replace( '/\s+/', '', self::post_text( 'apify_username' ) ), '@' );
		$limit                      = isset( $_POST['apify_limit'] ) ? (int) $_POST['apify_limit'] : 50; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		$settings['apify_limit']    = max( 1, min( GOCNHAKIM_IG_Apify::MAX_LIMIT, $limit ) );
		$threads_raw      = self::post_text( 'threads_username' );
		$threads_username = GOCNHAKIM_THREADS_Apify::parse_username( $threads_raw );
		if ( '' === $threads_username && '' !== trim( $threads_raw ) ) {
			self::back( 'error', __( 'The Threads username is not valid. Enter a username such as @nasa, or a threads.net profile link. Nothing was saved.', 'gocnhakim-instagram-sync' ) );
		}
		$settings['threads_username'] = $threads_username;
		$threads_limit                = isset( $_POST['threads_limit'] ) ? (int) $_POST['threads_limit'] : 20; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		$settings['threads_limit']    = GOCNHAKIM_THREADS_Apify::effective_limit( $threads_limit );

		$token  = self::post_text( 'access_token' );
		$secret = self::post_text( 'app_secret' );
		if ( '' !== $token ) {
			if ( '' !== $secret ) {
				$exchanged = GOCNHAKIM_IG_Api::exchange_token( $token, $secret );
				if ( is_wp_error( $exchanged ) || empty( $exchanged['access_token'] ) ) {
					$detail = is_wp_error( $exchanged ) ? ' ' . $exchanged->get_error_message() : '';
					self::back( 'error', __( 'Could not convert the token to a long-lived one. Nothing was saved.', 'gocnhakim-instagram-sync' ) . $detail );
				}
				$token = (string) $exchanged['access_token'];
			}
			$settings['access_token']    = $token;
			$settings['token_issued_at'] = time();
			$settings['ig_username']     = '';
		}

		$frequency                = sanitize_key( self::post_text( 'frequency' ) );
		$settings['frequency']    = in_array( $frequency, GOCNHAKIM_IG_Settings::FREQUENCIES, true ) ? $frequency : 'daily';

		$removed                = sanitize_key( self::post_text( 'on_removed' ) );
		$settings['on_removed'] = in_array( $removed, GOCNHAKIM_IG_Settings::REMOVED_POLICIES, true ) ? $removed : 'draft';

		GOCNHAKIM_IG_Settings::update( $settings );
		GOCNHAKIM_IG_Sync::reschedule( $settings['frequency'] );

		self::back( 'success', __( 'Settings saved.', 'gocnhakim-instagram-sync' ) );
	}

	public static function handle_test() {
		self::guard( 'gocnhakim_ig_test' );

		$settings = GOCNHAKIM_IG_Settings::get();

		if ( 'apify' === $settings['provider'] ) {
			if ( '' === $settings['apify_token'] ) {
				self::back( 'error', __( 'Save an Apify token first.', 'gocnhakim-instagram-sync' ) );
			}
			$account = GOCNHAKIM_IG_Apify::check_token( $settings['apify_token'] );
			if ( is_wp_error( $account ) ) {
				self::back( 'error', $account->get_error_message() );
			}
			if ( '' === $settings['apify_username'] && '' === $settings['threads_username'] ) {
				self::back( 'error', __( 'Enter an Instagram username or a Threads username, then save.', 'gocnhakim-instagram-sync' ) );
			}
			$notes = array( sprintf( __( 'Apify token works (account %s).', 'gocnhakim-instagram-sync' ), $account ) );
			if ( '' !== $settings['apify_username'] ) {
				/* translators: %s: Instagram username */
				$notes[] = sprintf( __( 'Instagram posts will be read from @%s.', 'gocnhakim-instagram-sync' ), $settings['apify_username'] );
			}
			if ( '' !== $settings['threads_username'] ) {
				/* translators: %s: Threads username */
				$notes[] = sprintf( __( 'Threads posts will be read from @%s.', 'gocnhakim-instagram-sync' ), $settings['threads_username'] );
			}
			self::back( 'success', implode( ' ', $notes ) );
		}

		if ( '' === $settings['access_token'] ) {
			self::back( 'error', __( 'Save an access token first.', 'gocnhakim-instagram-sync' ) );
		}

		$me = ( new GOCNHAKIM_IG_Api( $settings['access_token'] ) )->me();
		if ( is_wp_error( $me ) ) {
			self::back( 'error', __( 'Instagram said:', 'gocnhakim-instagram-sync' ) . ' ' . $me->get_error_message() );
		}

		$settings['ig_username'] = isset( $me['username'] ) ? (string) $me['username'] : '';
		GOCNHAKIM_IG_Settings::update( $settings );

		/* translators: %s: Instagram username */
		self::back( 'success', sprintf( __( 'Connected to Instagram as @%s.', 'gocnhakim-instagram-sync' ), $settings['ig_username'] ) );
	}

	public static function handle_sync_now() {
		self::guard( 'gocnhakim_ig_sync_now' );

		$report = ( new GOCNHAKIM_IG_Sync() )->run( 'manual' );
		self::back( 'error' === $report['status'] ? 'error' : 'success', $report['message'] );
	}

	public static function show_notice() {
		$key    = 'gocnhakim_ig_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) ) {
			return;
		}
		delete_transient( $key );

		$class = 'success' === $notice['type'] ? 'notice-success' : 'notice-error';
		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $notice['text'] ) . '</p></div>';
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
	 * Saves a message for the next page view and goes back to the settings page.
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
