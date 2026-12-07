<?php
/**
 * WooCommerce > Instagram Sync: settings page and its actions.
 *
 * The page has one shared section (the Apify token, the schedule and the removal policy) and one tab per platform,
 * each with its own on/off switch. All tabs post to one form. A save changes the shared fields and the fields of the
 * tab that was saved; the other tab keeps its settings.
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
		add_action( 'admin_head', array( __CLASS__, 'print_list_styles' ) );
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
	 * Products list: gives the Source column room for its label. WordPress sizes the column from its content and
	 * squeezes it to a sliver, so the header and the label wrap one letter per line.
	 */
	public static function print_list_styles() {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-product' !== $screen->id ) {
			return;
		}
		echo '<style>.wp-list-table .column-gocnhakim_source { width: 100px; white-space: nowrap; }</style>' . PHP_EOL;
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

		$settings = GOCNHAKIM_IG_Settings::get();
		$report   = get_option( GOCNHAKIM_IG_Sync::REPORT_OPTION, array() );
		$next     = wp_next_scheduled( GOCNHAKIM_IG_Sync::CRON_HOOK );
		$date_fmt = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$tab      = self::current_tab();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Instagram Sync', 'gocnhakim-instagram-sync' ); ?></h1>
			<p><?php esc_html_e( 'Each Instagram post, and each Threads post with a photo, becomes a product. The product name comes from the first line of the caption, and the price from the caption too. Put the price in the caption as "Giá 350k", "Giá: 350.000đ" or "$12.50". Posts without a price are imported too, and show a contact label instead of a price.', 'gocnhakim-instagram-sync' ); ?></p>

			<div style="display: flex; gap: 8px; margin-bottom: 16px;">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="gocnhakim_ig_test">
					<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
					<?php wp_nonce_field( 'gocnhakim_ig_test' ); ?>
					<?php submit_button( __( 'Test connection', 'gocnhakim-instagram-sync' ), 'secondary', 'submit', false ); ?>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="gocnhakim_ig_sync_now">
					<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
					<?php wp_nonce_field( 'gocnhakim_ig_sync_now' ); ?>
					<?php submit_button( __( 'Sync now', 'gocnhakim-instagram-sync' ), 'primary', 'submit', false ); ?>
				</form>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="gocnhakim_ig_save">
				<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
				<?php wp_nonce_field( 'gocnhakim_ig_save' ); ?>

				<h2><?php esc_html_e( 'Apify connection', 'gocnhakim-instagram-sync' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Instagram and Threads are both read through this Apify account. Each tab below has its own on/off switch and username.', 'gocnhakim-instagram-sync' ); ?></p>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="apify_token"><?php esc_html_e( 'Apify API token', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<input type="password" id="apify_token" name="apify_token" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( '' !== $settings['apify_token'] ? __( 'Leave empty to keep the saved token', 'gocnhakim-instagram-sync' ) : '' ); ?>">
								<p class="description"><?php esc_html_e( 'From Apify > Settings > API & Integrations. Saved in the database and never shown again.', 'gocnhakim-instagram-sync' ); ?></p>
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
							<th scope="row"><label for="on_removed"><?php esc_html_e( 'When a post is deleted on Instagram or Threads', 'gocnhakim-instagram-sync' ); ?></label></th>
							<td>
								<select id="on_removed" name="on_removed">
									<option value="draft" <?php selected( $settings['on_removed'], 'draft' ); ?>><?php esc_html_e( 'Move the product to drafts (recommended)', 'gocnhakim-instagram-sync' ); ?></option>
									<option value="keep" <?php selected( $settings['on_removed'], 'keep' ); ?>><?php esc_html_e( 'Leave the product as it is', 'gocnhakim-instagram-sync' ); ?></option>
								</select>
							</td>
						</tr>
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
					</tbody>
				</table>

				<h2 class="nav-tab-wrapper">
					<a href="<?php echo esc_url( self::tab_url( 'instagram' ) ); ?>" class="nav-tab<?php echo 'instagram' === $tab ? ' nav-tab-active' : ''; ?>">
						Instagram<?php self::render_tab_state( $settings['instagram_enabled'] ); ?>
					</a>
					<a href="<?php echo esc_url( self::tab_url( 'threads' ) ); ?>" class="nav-tab<?php echo 'threads' === $tab ? ' nav-tab-active' : ''; ?>">
						Threads<?php self::render_tab_state( $settings['threads_enabled'] ); ?>
					</a>
				</h2>

				<?php
				if ( 'threads' === $tab ) {
					self::render_threads_tab( $settings, $date_fmt );
				} else {
					self::render_instagram_tab( $settings, $date_fmt );
				}
				submit_button( __( 'Save settings', 'gocnhakim-instagram-sync' ) );
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * The Instagram tab: its switch, where its posts come from, and the fields of that source.
	 *
	 * @param array  $settings Settings.
	 * @param string $date_fmt Date and time format of the site.
	 */
	private static function render_instagram_tab( array $settings, $date_fmt ) {
		$is_apify = 'apify' === $settings['provider'];
		?>
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row"><?php esc_html_e( 'Instagram sync', 'gocnhakim-instagram-sync' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="instagram_enabled" value="1" <?php checked( ! empty( $settings['instagram_enabled'] ) ); ?>>
							<?php esc_html_e( 'Read Instagram posts and make products from them', 'gocnhakim-instagram-sync' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Turn this off to stop reading Instagram. Products already made are kept.', 'gocnhakim-instagram-sync' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="provider"><?php esc_html_e( 'Where posts come from', 'gocnhakim-instagram-sync' ); ?></label></th>
					<td>
						<select id="provider" name="provider">
							<option value="apify" <?php selected( $settings['provider'], 'apify' ); ?>><?php esc_html_e( 'Apify scraper (no Meta app needed)', 'gocnhakim-instagram-sync' ); ?></option>
							<option value="instagram" <?php selected( $settings['provider'], 'instagram' ); ?>><?php esc_html_e( 'Official Instagram API (needs a Meta app and token)', 'gocnhakim-instagram-sync' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Save to show the fields for the option you pick.', 'gocnhakim-instagram-sync' ); ?></p>
					</td>
				</tr>
				<?php if ( $is_apify ) : ?>
					<tr>
						<th scope="row"><label for="apify_username"><?php esc_html_e( 'Instagram username to read', 'gocnhakim-instagram-sync' ); ?></label></th>
						<td>
							<input type="text" id="apify_username" name="apify_username" class="regular-text" value="<?php echo esc_attr( $settings['apify_username'] ); ?>" placeholder="kim.officialforwork">
							<p class="description"><?php esc_html_e( 'The account must be public.', 'gocnhakim-instagram-sync' ); ?></p>
							<?php self::render_token_note( $settings ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="apify_limit"><?php esc_html_e( 'Posts per sync', 'gocnhakim-instagram-sync' ); ?></label></th>
						<td>
							<input type="number" id="apify_limit" name="apify_limit" min="1" max="200" step="1" value="<?php echo esc_attr( (string) $settings['apify_limit'] ); ?>">
							<p class="description"><?php esc_html_e( 'Apify bills each returned post, about $0.0023 per post (check the actor page for the current price). Every sync reads these posts again, so a daily schedule costs less than an hourly one.', 'gocnhakim-instagram-sync' ); ?></p>
						</td>
					</tr>
					<?php self::render_status_row( 'instagram', $date_fmt ); ?>
				<?php else : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Account', 'gocnhakim-instagram-sync' ); ?></th>
						<td>
							<?php
							if ( '' !== $settings['ig_username'] ) {
								echo esc_html( '@' . $settings['ig_username'] );
							} else {
								esc_html_e( 'Not checked yet. Use Test connection to check the token.', 'gocnhakim-instagram-sync' );
							}
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="access_token"><?php esc_html_e( 'Access token', 'gocnhakim-instagram-sync' ); ?></label></th>
						<td>
							<input type="password" id="access_token" name="access_token" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( '' !== $settings['access_token'] ? __( 'Leave empty to keep the saved token', 'gocnhakim-instagram-sync' ) : '' ); ?>">
							<p class="description"><?php esc_html_e( 'Long-lived Instagram user token from the Meta app. Saved in the database and never shown again.', 'gocnhakim-instagram-sync' ); ?></p>
							<?php
							$issued = (int) $settings['token_issued_at'];
							if ( $issued ) {
								/* translators: %s: date */
								echo '<p class="description">' . esc_html( sprintf( __( 'Last renewed %s. It is renewed automatically every 30 days.', 'gocnhakim-instagram-sync' ), wp_date( $date_fmt, $issued ) ) ) . '</p>';
							}
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="app_secret"><?php esc_html_e( 'App secret (optional)', 'gocnhakim-instagram-sync' ); ?></label></th>
						<td>
							<input type="password" id="app_secret" name="app_secret" class="regular-text" autocomplete="off">
							<p class="description"><?php esc_html_e( 'Only needed if the token you paste is short-lived (about 1 hour). It converts the token to a 60-day token and is not stored.', 'gocnhakim-instagram-sync' ); ?></p>
						</td>
					</tr>
				<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * The Threads tab: its switch, its username and its post count.
	 *
	 * @param array  $settings Settings.
	 * @param string $date_fmt Date and time format of the site.
	 */
	private static function render_threads_tab( array $settings, $date_fmt ) {
		?>
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row"><?php esc_html_e( 'Threads sync', 'gocnhakim-instagram-sync' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="threads_enabled" value="1" <?php checked( ! empty( $settings['threads_enabled'] ) ); ?>>
							<?php esc_html_e( 'Read Threads posts and make products from them', 'gocnhakim-instagram-sync' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Turn this off to stop reading Threads. Products already made are kept.', 'gocnhakim-instagram-sync' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="threads_username"><?php esc_html_e( 'Threads username to read', 'gocnhakim-instagram-sync' ); ?></label></th>
					<td>
						<input type="text" id="threads_username" name="threads_username" class="regular-text" value="<?php echo esc_attr( $settings['threads_username'] ); ?>" placeholder="nasa">
						<p class="description"><?php esc_html_e( 'Enter the username, @username or a threads.net profile link. The account must be public.', 'gocnhakim-instagram-sync' ); ?></p>
						<?php self::render_token_note( $settings ); ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="threads_limit"><?php esc_html_e( 'Threads posts per sync', 'gocnhakim-instagram-sync' ); ?></label></th>
					<td>
						<input type="number" id="threads_limit" name="threads_limit" min="10" max="200" step="1" value="<?php echo esc_attr( (string) $settings['threads_limit'] ); ?>">
						<p class="description"><?php esc_html_e( 'Between 10 and 200. Apify bills each Threads post it returns, from $2.50 per 1,000 posts (check the actor page for the current price). Text-only posts are not imported, because a product needs a photo.', 'gocnhakim-instagram-sync' ); ?></p>
					</td>
				</tr>
				<?php self::render_status_row( 'threads', $date_fmt ); ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * A warning under a username field when the Apify token is not saved yet. Both platforms need it.
	 *
	 * @param array $settings Settings.
	 */
	private static function render_token_note( array $settings ) {
		if ( '' === $settings['apify_token'] ) {
			echo '<p class="description" style="color: #b32d2e;">' . esc_html__( 'Save the Apify token in the section above first. It is needed to read posts this way.', 'gocnhakim-instagram-sync' ) . '</p>';
		}
	}

	/**
	 * The On or Off label shown next to a tab's name.
	 *
	 * @param mixed $enabled Saved switch value.
	 */
	private static function render_tab_state( $enabled ) {
		$label = empty( $enabled ) ? __( 'Off', 'gocnhakim-instagram-sync' ) : __( 'On', 'gocnhakim-instagram-sync' );
		echo '<span style="font-size: 12px; color: #646970; margin-left: 6px;">' . esc_html( $label ) . '</span>';
	}

	/**
	 * The last run of one source read through an Apify webhook: the run waiting for Apify, and the result of the last run
	 * that Apify reported.
	 *
	 * @param string $source   threads or instagram.
	 * @param string $date_fmt Date and time format of the site.
	 */
	private static function render_status_row( $source, $date_fmt ) {
		$pending = GOCNHAKIM_APIFY_Webhook::pending_run( $source );
		$report  = get_option( GOCNHAKIM_IG_Sync::report_option( $source ), array() );
		$waiting = ! empty( $pending['run_id'] );
		?>
		<tr>
			<th scope="row"><?php esc_html_e( 'Last run', 'gocnhakim-instagram-sync' ); ?></th>
			<td>
				<?php
				if ( $waiting ) {
					/* translators: %s: Apify run ID */
					echo esc_html( sprintf( __( 'Apify run %s is running. The products are made when it reports back.', 'gocnhakim-instagram-sync' ), $pending['run_id'] ) );
					echo '<br>';
				}
				if ( ! empty( $report ) ) {
					echo esc_html( wp_date( $date_fmt, (int) $report['finished'] ) . ' (' . $report['trigger'] . '): ' . strtoupper( $report['status'] ) );
					echo '<br>' . esc_html( $report['message'] );
					if ( ! empty( $report['errors'] ) ) {
						echo '<ul style="margin: 6px 0 0 18px; list-style: disc;">';
						foreach ( $report['errors'] as $error ) {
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
		<?php
	}

	public static function handle_save() {
		self::guard( 'gocnhakim_ig_save' );

		$tab      = self::post_tab();
		$settings = GOCNHAKIM_IG_Settings::get();

		// Shared by both tabs. Every tab's form posts these fields.
		$apify_token = self::post_text( 'apify_token' );
		if ( '' !== $apify_token ) {
			$settings['apify_token'] = $apify_token;
		}
		$frequency             = sanitize_key( self::post_text( 'frequency' ) );
		$settings['frequency'] = in_array( $frequency, GOCNHAKIM_IG_Settings::FREQUENCIES, true ) ? $frequency : 'daily';
		$removed                = sanitize_key( self::post_text( 'on_removed' ) );
		$settings['on_removed'] = in_array( $removed, GOCNHAKIM_IG_Settings::REMOVED_POLICIES, true ) ? $removed : 'draft';

		// Only the tab that was saved changes. The other tab keeps its settings.
		if ( 'threads' === $tab ) {
			self::save_threads( $settings );
		} else {
			self::save_instagram( $settings );
		}

		GOCNHAKIM_IG_Settings::update( $settings );
		GOCNHAKIM_IG_Sync::reschedule( $settings['frequency'] );

		self::back( 'success', __( 'Settings saved.', 'gocnhakim-instagram-sync' ), $tab );
	}

	/**
	 * The Instagram tab's fields. A field that is not on the page (the other provider's fields) is left as it is.
	 *
	 * @param array $settings Settings, changed in place.
	 */
	private static function save_instagram( array &$settings ) {
		$settings['instagram_enabled'] = self::post_flag( 'instagram_enabled' );

		if ( self::post_has( 'provider' ) ) {
			$provider                 = sanitize_key( self::post_text( 'provider' ) );
			$settings['provider']     = in_array( $provider, GOCNHAKIM_IG_Settings::PROVIDERS, true ) ? $provider : 'apify';
		}
		if ( self::post_has( 'apify_username' ) ) {
			$settings['apify_username'] = ltrim( preg_replace( '/\s+/', '', self::post_text( 'apify_username' ) ), '@' );
		}
		if ( self::post_has( 'apify_limit' ) ) {
			$settings['apify_limit'] = GOCNHAKIM_IG_Apify::effective_limit( (int) self::post_text( 'apify_limit' ) );
		}

		// Official Instagram API only.
		$token  = self::post_text( 'access_token' );
		$secret = self::post_text( 'app_secret' );
		if ( '' !== $token ) {
			if ( '' !== $secret ) {
				$exchanged = GOCNHAKIM_IG_Api::exchange_token( $token, $secret );
				if ( is_wp_error( $exchanged ) || empty( $exchanged['access_token'] ) ) {
					$detail = is_wp_error( $exchanged ) ? ' ' . $exchanged->get_error_message() : '';
					self::back( 'error', __( 'Could not convert the token to a long-lived one. Nothing was saved.', 'gocnhakim-instagram-sync' ) . $detail, 'instagram' );
				}
				$token = (string) $exchanged['access_token'];
			}
			$settings['access_token']    = $token;
			$settings['token_issued_at'] = time();
			$settings['ig_username']     = '';
		}
	}

	/**
	 * The Threads tab's fields.
	 *
	 * @param array $settings Settings, changed in place.
	 */
	private static function save_threads( array &$settings ) {
		$settings['threads_enabled'] = self::post_flag( 'threads_enabled' );

		$raw      = self::post_text( 'threads_username' );
		$username = GOCNHAKIM_THREADS_Apify::parse_username( $raw );
		if ( '' === $username && '' !== trim( $raw ) ) {
			self::back( 'error', __( 'The Threads username is not valid. Enter a username such as @nasa, or a threads.net profile link. Nothing was saved.', 'gocnhakim-instagram-sync' ), 'threads' );
		}
		$settings['threads_username'] = $username;

		if ( self::post_has( 'threads_limit' ) ) {
			$settings['threads_limit'] = GOCNHAKIM_THREADS_Apify::effective_limit( (int) self::post_text( 'threads_limit' ) );
		}
	}

	public static function handle_test() {
		self::guard( 'gocnhakim_ig_test' );

		$tab      = self::post_tab();
		$settings = GOCNHAKIM_IG_Settings::get();
		$notes    = array();

		// The Apify token is shared, so it is checked whichever tab was used.
		if ( '' !== $settings['apify_token'] ) {
			$account = GOCNHAKIM_IG_Apify::check_token( $settings['apify_token'] );
			if ( is_wp_error( $account ) ) {
				self::back( 'error', $account->get_error_message(), $tab );
			}
			/* translators: %s: Apify account name */
			$notes[] = sprintf( __( 'Apify token works (account %s).', 'gocnhakim-instagram-sync' ), $account );
			if ( ! empty( $settings['instagram_enabled'] ) && 'apify' === $settings['provider'] && '' !== $settings['apify_username'] ) {
				/* translators: %s: Instagram username */
				$notes[] = sprintf( __( 'Instagram posts will be read from @%s.', 'gocnhakim-instagram-sync' ), $settings['apify_username'] );
			}
			if ( ! empty( $settings['threads_enabled'] ) && '' !== $settings['threads_username'] ) {
				/* translators: %s: Threads username */
				$notes[] = sprintf( __( 'Threads posts will be read from @%s.', 'gocnhakim-instagram-sync' ), $settings['threads_username'] );
			}
		}

		if ( 'instagram' === $settings['provider'] && ! empty( $settings['instagram_enabled'] ) ) {
			if ( '' === $settings['access_token'] ) {
				self::back( 'error', __( 'Save an access token first.', 'gocnhakim-instagram-sync' ), $tab );
			}
			$me = ( new GOCNHAKIM_IG_Api( $settings['access_token'] ) )->me();
			if ( is_wp_error( $me ) ) {
				self::back( 'error', __( 'Instagram said:', 'gocnhakim-instagram-sync' ) . ' ' . $me->get_error_message(), $tab );
			}

			$settings['ig_username'] = isset( $me['username'] ) ? (string) $me['username'] : '';
			GOCNHAKIM_IG_Settings::update( $settings );
			/* translators: %s: Instagram username */
			$notes[] = sprintf( __( 'Connected to Instagram as @%s.', 'gocnhakim-instagram-sync' ), $settings['ig_username'] );
		}

		if ( empty( $notes ) ) {
			self::back( 'error', __( 'Save an Apify token first, or turn on a tab and enter its username.', 'gocnhakim-instagram-sync' ), $tab );
		}
		self::back( 'success', implode( ' ', $notes ), $tab );
	}

	public static function handle_sync_now() {
		self::guard( 'gocnhakim_ig_sync_now' );

		$tab    = self::post_tab();
		$report = ( new GOCNHAKIM_IG_Sync() )->run( 'manual' );
		self::back( 'error' === $report['status'] ? 'error' : 'success', $report['message'], $tab );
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
	 * Saves a message for the next page view and goes back to the tab the request came from.
	 *
	 * @param string $type success or error.
	 * @param string $text Message.
	 * @param string $tab  instagram or threads.
	 */
	private static function back( $type, $text, $tab = 'instagram' ) {
		set_transient(
			'gocnhakim_ig_notice_' . get_current_user_id(),
			array(
				'type' => $type,
				'text' => $text,
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( self::tab_url( $tab ) );
		exit;
	}

	/**
	 * @param string $tab instagram or threads.
	 * @return string URL of the settings page with that tab open.
	 */
	private static function tab_url( $tab ) {
		return add_query_arg( 'tab', $tab, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	/**
	 * The tab shown on the settings page. Only instagram and threads are allowed.
	 *
	 * @return string
	 */
	private static function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses the tab shown.
		return 'threads' === $tab ? 'threads' : 'instagram';
	}

	/**
	 * The tab a form was sent from. Only instagram and threads are allowed.
	 *
	 * @return string
	 */
	private static function post_tab() {
		return 'threads' === self::post_text( 'tab' ) ? 'threads' : 'instagram';
	}

	/**
	 * @param string $key POST field name.
	 * @return string
	 */
	private static function post_text( $key ) {
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
	}

	/**
	 * @param string $key POST field name.
	 * @return bool True when the field is on the form (used for checkboxes, which are absent when unchecked).
	 */
	private static function post_has( $key ) {
		return isset( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
	}

	/**
	 * @param string $key POST field name of a checkbox.
	 * @return int 1 when checked, 0 when not.
	 */
	private static function post_flag( $key ) {
		return self::post_has( $key ) ? 1 : 0;
	}
}
