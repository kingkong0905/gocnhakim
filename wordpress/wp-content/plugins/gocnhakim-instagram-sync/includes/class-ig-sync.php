<?php
/**
 * Creates and updates WooCommerce products from Instagram posts.
 *
 * Rules:
 *  - Each product stores its Instagram post ID (_ig_media_id). A re-sync updates that product and never duplicates it.
 *  - Every new product is published, with or without a price. A product without a price shows the contact label.
 *  - A price that the shop owner typed in is kept, unless the caption's price changes.
 *  - Products the owner moved to the trash are not recreated.
 *  - When a post disappears, its product becomes a draft (setting: on_removed). This happens only after a
 *    complete read of the account, so a failed or partial read never drafts products by mistake.
 *  - A product that is a draft stays a draft. A sync never publishes an existing product; the shop owner decides
 *    when it goes live. This also holds when the post comes back after it was removed.
 *
 * Instagram posts come from Apify (default) or from the official Instagram API. Both produce the same post shape.
 * Threads posts come from Apify (futurizerush/meta-threads-scraper). Their IDs are stored with a "threads:" prefix, so the
 * two sources never share a product. Both sources can run in the same sync.
 *
 * @package gocnhakim_instagram_sync
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GOCNHAKIM_IG_Sync {

	const CRON_HOOK     = 'gocnhakim_ig_sync_cron';
	const LOCK_KEY      = 'gocnhakim_ig_sync_lock';
	const REPORT_OPTION = 'gocnhakim_ig_last_report';
	const THREADS_REPORT_OPTION = 'gocnhakim_threads_last_report'; // The last Threads run, written when its Apify webhook is handled.
	const INSTAGRAM_REPORT_OPTION = 'gocnhakim_instagram_last_report'; // The last Instagram run, written when its Apify webhook is handled.
	const AVATAR_ID_OPTION   = 'gocnhakim_ig_avatar_id';   // Attachment ID of the synced profile photo.
	const AVATAR_HASH_OPTION = 'gocnhakim_ig_avatar_hash'; // MD5 of that photo, to detect a change.
	const PROFILE_SYNCED_OPTION = 'gocnhakim_ig_profile_synced_at'; // When the profile was last read (Unix time).
	const MAX_PAGES     = 5;  // Official API: 5 pages of 50 posts. A longer feed skips removals.
	const REFRESH_DAYS  = 30; // Official API: refresh the token once it is this old. A token lasts 60 days.

	/** @var array */
	private $report = array();

	/** @var array */
	private $settings = array();

	/** @var bool True once Gemini's daily quota is used up during this run. */
	private $gemini_stopped = false;

	/** @var string[] Messages for the sources that could not be read in this run. */
	private $source_failures = array();

	/** @var int Number of sources (Instagram, Threads) read successfully in this run. */
	private $sources_ok = 0;

	/** @var int Products that matched a post and had nothing to change, in this run. */
	private $unchanged = 0;

	/** @var int Posts skipped because the shop owner moved their product to the trash. It is not brought back. */
	private $trashed_skipped = 0;

	/**
	 * Entry point for WP-Cron.
	 */
	public static function run_from_cron() {
		$sync = new self();
		$sync->run( 'cron' );
	}

	/**
	 * Makes the cron event match the frequency in the settings. Creates it when missing, and changes it when the
	 * setting differs (for example after an update changed the default).
	 */
	public static function ensure_scheduled() {
		$settings  = GOCNHAKIM_IG_Settings::get();
		$scheduled = wp_get_schedule( self::CRON_HOOK );
		if ( false === $scheduled || $scheduled !== $settings['frequency'] ) {
			self::reschedule( $settings['frequency'] );
		}
	}

	/**
	 * @param string $frequency hourly, twicedaily or daily.
	 */
	public static function reschedule( $frequency ) {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_schedule_event( time() + MINUTE_IN_SECONDS, $frequency, self::CRON_HOOK );
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Runs one sync. Only one sync runs at a time.
	 *
	 * @param string $trigger cron or manual.
	 * @return array The report, also saved as the last report.
	 */
	public function run( $trigger = 'manual' ) {
		$this->reset( $trigger );

		if ( get_transient( self::LOCK_KEY ) ) {
			$this->set_error( __( 'Another sync is already running.', 'gocnhakim-instagram-sync' ) );
			return $this->finish();
		}

		// A scrape can take a minute or two. The web default (30 seconds) would stop a manual sync partway.
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 );
		}

		set_transient( self::LOCK_KEY, time(), 15 * MINUTE_IN_SECONDS );
		try {
			$this->sync();
		} finally {
			delete_transient( self::LOCK_KEY );
		}

		return $this->finish();
	}

	/**
	 * Clears the state of the previous run and starts a new report.
	 *
	 * @param string $trigger What started the run: manual, cron or apify-webhook.
	 * @return void
	 */
	private function reset( $trigger ) {
		$this->gemini_stopped  = false;
		$this->source_failures = array();
		$this->sources_ok      = 0;
		$this->unchanged       = 0;
		$this->trashed_skipped = 0;
		$this->report          = array(
			'trigger' => $trigger,
			'started' => time(),
			'status'  => 'ok',
			'message' => '',
			'created' => 0,
			'updated' => 0,
			'removed' => 0,
			'images'  => 0,
			'errors'  => array(),
		);
	}

	/**
	 * @return void
	 */
	private function sync() {
		$this->settings = GOCNHAKIM_IG_Settings::get();

		$has_instagram = ! empty( $this->settings['instagram_enabled'] ) && $this->instagram_set_up();
		$has_threads   = ! empty( $this->settings['threads_enabled'] ) && '' !== $this->settings['threads_username'];
		if ( ! $has_instagram && ! $has_threads ) {
			$this->set_error( __( 'Add an Instagram account or a Threads username under WooCommerce > Instagram Sync.', 'gocnhakim-instagram-sync' ) );
			return;
		}

		// Instagram and Threads are read in the same run. A failure in one does not stop the other.
		if ( $has_instagram ) {
			if ( 'apify' === $this->settings['provider'] ) {
				$this->sync_from_apify();
			} else {
				$this->sync_from_instagram_api();
			}
		}
		if ( $has_threads ) {
			$this->sync_from_threads();
		}

		if ( 0 === $this->sources_ok ) {
			$this->set_error( implode( ' ', $this->source_failures ) );
		} else {
			// One source worked, so the other source's failure is a warning in the report.
			$this->report['errors'] = array_merge( $this->report['errors'], $this->source_failures );
		}
	}

	/**
	 * @return bool True when the Instagram account is set up for the chosen provider.
	 */
	private function instagram_set_up() {
		if ( 'apify' === $this->settings['provider'] ) {
			return '' !== $this->settings['apify_username'];
		}
		return '' !== $this->settings['access_token'];
	}

	/**
	 * Official Instagram API: reads every page of the account's posts.
	 *
	 * @return void
	 */
	private function sync_from_instagram_api() {
		if ( '' === $this->settings['access_token'] ) {
			$this->source_failed( 'instagram', __( 'No Instagram access token is saved yet. Add one under WooCommerce > Instagram Sync.', 'gocnhakim-instagram-sync' ) );
			return;
		}

		$this->refresh_token_if_due();

		$api      = new GOCNHAKIM_IG_Api( $this->settings['access_token'] );
		$items    = array();
		$after    = null;
		$complete = false;

		for ( $page = 0; $page < self::MAX_PAGES; $page++ ) {
			$result = $api->media_page( $after );
			if ( is_wp_error( $result ) ) {
				$this->set_api_error( $result );
				return;
			}
			$items = array_merge( $items, $result['items'] );
			if ( null === $result['next'] ) {
				$complete = true;
				break;
			}
			$after = $result['next'];
		}

		$this->process_items( $items, $complete && count( $items ) > 0, 'instagram' );
		$this->sources_ok++;
	}

	/**
	 * Threads, read through Apify with the same token. Posts are stored with a "threads:" prefix on their ID, so they
	 * never match an Instagram post. Removals are skipped after an empty list or a full one, as for Instagram.
	 *
	 * @return void
	 */
	private function sync_from_threads() {
		if ( '' === $this->settings['apify_token'] ) {
			$this->source_failed( 'threads', __( 'Add the Apify token under WooCommerce > Instagram Sync to read Threads.', 'gocnhakim-instagram-sync' ) );
			return;
		}

		$username = GOCNHAKIM_THREADS_Apify::parse_username( $this->settings['threads_username'] );
		if ( '' === $username ) {
			$this->source_failed( 'threads', __( 'The Threads username is not valid.', 'gocnhakim-instagram-sync' ) );
			return;
		}

		// Apify runs asynchronously. The products are made when its webhook reports that the run has finished.
		$limit = GOCNHAKIM_THREADS_Apify::effective_limit( $this->settings['threads_limit'] );
		$run   = GOCNHAKIM_APIFY_Webhook::start( 'threads', $this->settings['apify_token'], GOCNHAKIM_THREADS_Apify::ACTOR, GOCNHAKIM_THREADS_Apify::request_input( $username, $limit ), $username, $limit );
		if ( is_wp_error( $run ) ) {
			$this->source_failed( 'threads', $run->get_error_message() );
			return;
		}

		$this->sources_ok++;
		/* translators: %s: Apify run ID */
		$message                 = sprintf( __( 'Apify run %s started. The Threads products are made when it finishes.', 'gocnhakim-instagram-sync' ), $run['run_id'] );
		$this->report['message'] = trim( $this->report['message'] . ' Threads: ' . $message );
	}

	/**
	 * Makes or updates the products of a run that Apify has finished. The webhook queues this in WP-Cron. The result
	 * goes to the source's own report, so the last sync report is kept.
	 *
	 * @param string $source instagram or threads.
	 * @param string $run_id Run ID the webhook named.
	 * @return void
	 */
	public static function process_run( $source, $run_id ) {
		$run_id  = (string) $run_id;
		$pending = GOCNHAKIM_APIFY_Webhook::pending_run( $source );
		if ( empty( $pending['run_id'] ) || (string) $pending['run_id'] !== $run_id ) {
			GOCNHAKIM_APIFY_Webhook::log( $source, 'cron skipped: not the pending run', array( 'run_id' => $run_id ) );
			return;
		}
		// A source turned off after its run started: the run is dropped, so no products are made from it.
		$settings = GOCNHAKIM_IG_Settings::get();
		if ( empty( $settings[ $source . '_enabled' ] ) ) {
			GOCNHAKIM_APIFY_Webhook::clear_pending( $source );
			GOCNHAKIM_APIFY_Webhook::log( $source, 'run dropped: source is turned off', array( 'run_id' => $run_id ) );
			return;
		}
		if ( get_transient( self::LOCK_KEY ) ) {
			// Another sync is running. Try again in a minute.
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, GOCNHAKIM_APIFY_Webhook::cron_hook( $source ), array( $run_id ) );
			return;
		}

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // Each new product can call Gemini and download its photos.
		}
		set_transient( self::LOCK_KEY, time(), 15 * MINUTE_IN_SECONDS );
		try {
			( new self() )->finish_run( $source, $pending );
		} finally {
			delete_transient( self::LOCK_KEY );
		}
	}

	/**
	 * The option that holds the last report of a source's Apify run.
	 *
	 * @param string $source instagram or threads.
	 * @return string
	 */
	public static function report_option( $source ) {
		return 'threads' === $source ? self::THREADS_REPORT_OPTION : self::INSTAGRAM_REPORT_OPTION;
	}

	/**
	 * Reads a finished run from Apify and makes or updates its products. Saves the source's report at the end.
	 *
	 * @param string $source  instagram or threads.
	 * @param array  $pending The pending run saved by GOCNHAKIM_APIFY_Webhook::start().
	 * @return void
	 */
	private function finish_run( $source, array $pending ) {
		$this->reset( 'apify-webhook' );
		$this->settings = GOCNHAKIM_IG_Settings::get();
		$token          = $this->settings['apify_token'];
		$run_id         = (string) $pending['run_id'];

		$run = GOCNHAKIM_IG_Apify::get_run( $token, $run_id );
		if ( is_wp_error( $run ) ) {
			$this->run_failed( $source, $run->get_error_message() );
			return;
		}
		$status = isset( $run['status'] ) ? (string) $run['status'] : '';
		GOCNHAKIM_APIFY_Webhook::log(
			$source,
			'run read from Apify',
			array_intersect_key( $run, array_flip( array( 'id', 'status', 'statusMessage', 'startedAt', 'finishedAt', 'defaultDatasetId', 'defaultKeyValueStoreId' ) ) )
		);

		// The input the actor received, logged next to the input this site sent. The two show what the actor ran with.
		$store = isset( $run['defaultKeyValueStoreId'] ) ? (string) $run['defaultKeyValueStoreId'] : '';
		$input = GOCNHAKIM_IG_Apify::get_input( $token, $store );
		GOCNHAKIM_APIFY_Webhook::log( $source, 'input the actor received', is_wp_error( $input ) ? array( 'error' => $input->get_error_message() ) : $input );
		GOCNHAKIM_APIFY_Webhook::log( $source, 'input this site sent', isset( $pending['input'] ) && is_array( $pending['input'] ) ? $pending['input'] : array() );

		if ( 'SUCCEEDED' !== $status ) {
			/* translators: 1: Apify run ID, 2: run status */
			$this->run_failed( $source, sprintf( __( 'Apify run %1$s ended with status %2$s.', 'gocnhakim-instagram-sync' ), $run_id, '' !== $status ? $status : __( 'unknown', 'gocnhakim-instagram-sync' ) ) );
			return;
		}

		$dataset = isset( $run['defaultDatasetId'] ) ? (string) $run['defaultDatasetId'] : '';
		$items   = GOCNHAKIM_IG_Apify::get_dataset_items( $token, $dataset );
		if ( is_wp_error( $items ) ) {
			$this->run_failed( $source, $items->get_error_message() );
			return;
		}

		if ( 'threads' === $source ) {
			$this->finish_threads_items( $items, $pending );
		} else {
			$this->finish_instagram_items( $items, $pending );
		}

		GOCNHAKIM_APIFY_Webhook::clear_pending( $source );
		$this->finish( self::report_option( $source ) );
	}

	/**
	 * Threads: the dataset's post rows become products. The report says how many rows were read and why any were left out.
	 *
	 * @param array $items   Dataset items of the run.
	 * @param array $pending The pending run.
	 * @return void
	 */
	private function finish_threads_items( array $items, array $pending ) {
		$result = GOCNHAKIM_THREADS_Apify::collect_posts( $items, $pending['username'], (int) $pending['limit'] );
		GOCNHAKIM_APIFY_Webhook::log(
			'threads',
			'dataset read',
			array(
				'items'     => count( $items ),
				'post_rows' => $result['read'],
				'usable'    => count( $result['posts'] ),
				'left_out'  => $result['dropped'],
			)
		);

		// Compare with the number asked for, which can be higher than the setting (the actor's minimum). Removals also
		// need at least one usable post: if the mapper drops every row, an empty list must not draft the shop's products.
		$complete = count( $result['posts'] ) > 0 && $result['read'] < $result['limit'];
		if ( empty( $result['posts'] ) ) {
			$this->report['errors'][] = $result['read'] > 0
				? __( 'Threads: the account has posts, but none could be made into products. Products need a photo and must be the account\'s own posts.', 'gocnhakim-instagram-sync' )
				: __( 'Threads: the account returned no posts. Check the username and that the account is public.', 'gocnhakim-instagram-sync' );
		}
		$this->process_items( $result['posts'], $complete, 'threads' );

		// Says how many post rows the actor returned and why any were left out, so a short sync can be explained from the report.
		$left_out = array_sum( $result['dropped'] );
		$note     = sprintf(
			/* translators: 1: post rows read from Threads, 2: rows made into products, 3: rows left out */
			__( 'Threads read %1$d post rows: %2$d usable, %3$d left out.', 'gocnhakim-instagram-sync' ),
			$result['read'],
			count( $result['posts'] ),
			$left_out
		);
		if ( $left_out > 0 ) {
			$parts = array();
			foreach ( $result['dropped'] as $type => $count ) {
				$parts[] = $type . ' ' . $count;
			}
			$note .= ' ' . sprintf(
				/* translators: %s: media types and their counts, such as "carousel 12, text 2" */
				__( 'Left out by media type: %s.', 'gocnhakim-instagram-sync' ),
				implode( ', ', $parts )
			);
		}
		$this->report['message'] = trim( $this->report['message'] . ' ' . $note );
	}

	/**
	 * Instagram: the dataset's posts become products. A full list (as many posts as the limit) may be only part of the
	 * account, so removals are skipped then.
	 *
	 * @param array $items   Dataset items of the run.
	 * @param array $pending The pending run.
	 * @return void
	 */
	private function finish_instagram_items( array $items, array $pending ) {
		$posts = GOCNHAKIM_IG_Apify::map_items( $items );
		GOCNHAKIM_APIFY_Webhook::log( 'instagram', 'dataset read', array( 'items' => count( $items ), 'usable' => count( $posts ) ) );

		$complete = count( $posts ) > 0 && count( $posts ) < (int) $pending['limit'];
		$this->process_items( $posts, $complete, 'instagram' );
	}

	/**
	 * Ends a run that could not be read. Its pending run is dropped, so the next sync can start a new one.
	 *
	 * @param string $source  instagram or threads.
	 * @param string $message Reason.
	 * @return void
	 */
	private function run_failed( $source, $message ) {
		$this->report['status']  = 'error';
		$this->report['message'] = GOCNHAKIM_APIFY_Webhook::label( $source ) . ': ' . $message;
		GOCNHAKIM_APIFY_Webhook::clear_pending( $source );
		$this->finish( self::report_option( $source ) );
	}

	/**
	 * Records that one source could not be read. The message starts with the source's name.
	 *
	 * @param string $source  instagram or threads.
	 * @param string $message Error text.
	 * @return void
	 */
	private function source_failed( $source, $message ) {
		$this->source_failures[] = ( 'threads' === $source ? 'Threads: ' : 'Instagram: ' ) . $message;
	}

	/**
	 * Instagram through Apify. Starts the post scraper and returns at once: its webhook makes the products when the run
	 * finishes. Apify returns the newest posts in one run, so a full list (as many posts as the limit) may be only part
	 * of the account. Removals are skipped then.
	 *
	 * The profile photo is a separate run, read once a day, and is read here.
	 *
	 * @return void
	 */
	private function sync_from_apify() {
		if ( '' === $this->settings['apify_token'] || '' === $this->settings['apify_username'] ) {
			$this->source_failed( 'instagram', __( 'Add the Apify token and the Instagram username under WooCommerce > Instagram Sync.', 'gocnhakim-instagram-sync' ) );
			return;
		}

		$limit = GOCNHAKIM_IG_Apify::effective_limit( $this->settings['apify_limit'] );
		$run   = GOCNHAKIM_APIFY_Webhook::start(
			'instagram',
			$this->settings['apify_token'],
			GOCNHAKIM_IG_Apify::POST_ACTOR,
			GOCNHAKIM_IG_Apify::request_input( $this->settings['apify_username'], $limit ),
			$this->settings['apify_username'],
			$limit
		);
		if ( is_wp_error( $run ) ) {
			$this->source_failed( 'instagram', $run->get_error_message() );
			return;
		}

		$this->sources_ok++;
		/* translators: %s: Apify run ID */
		$message                 = sprintf( __( 'Apify run %s started. The Instagram products are made when it finishes.', 'gocnhakim-instagram-sync' ), $run['run_id'] );
		$this->report['message'] = trim( $this->report['message'] . ' Instagram: ' . $message );

		$this->sync_avatar();
	}

	/**
	 * Copies the account's profile photo into the media library. The copy is replaced only when the photo changes.
	 * The theme shows it through the option gocnhakim_ig_avatar_id. A failure here is a warning, not an error.
	 *
	 * @return void
	 */
	private function sync_avatar() {
		// The profile (photo and follower count) is read once a day. Product syncs can run more often than that.
		$last_read = (int) get_option( self::PROFILE_SYNCED_OPTION, 0 );
		if ( $last_read > 0 && time() - $last_read < 23 * HOUR_IN_SECONDS ) {
			return;
		}

		$profile = GOCNHAKIM_IG_Apify::fetch_profile( $this->settings['apify_token'], $this->settings['apify_username'] );
		if ( is_wp_error( $profile ) ) {
			$this->report['errors'][] = __( 'Could not read the profile photo.', 'gocnhakim-instagram-sync' ) . ' ' . $profile->get_error_message();
			return;
		}
		update_option( self::PROFILE_SYNCED_OPTION, time(), false );
		// The follower count is kept for the shop page. It is updated with the profile, once a day.
		if ( null !== $profile['followers'] ) {
			update_option( 'gocnhakim_ig_followers', (int) $profile['followers'], false );
		}

		if ( '' === $profile['avatar_url'] ) {
			return;
		}

		$response = wp_safe_remote_get( $profile['avatar_url'], array( 'timeout' => 30 ) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			$this->report['errors'][] = __( 'Could not download the profile photo.', 'gocnhakim-instagram-sync' );
			return;
		}

		$type = wp_remote_retrieve_header( $response, 'content-type' );
		if ( is_array( $type ) ) {
			$type = reset( $type );
		}
		$ext  = self::extension_for( (string) $type );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( '' === $ext || '' === $body ) {
			$this->report['errors'][] = __( 'The profile photo is not a JPEG, PNG or WebP image.', 'gocnhakim-instagram-sync' );
			return;
		}

		$hash = md5( $body );
		if ( $hash === (string) get_option( self::AVATAR_HASH_OPTION, '' ) && (int) get_option( self::AVATAR_ID_OPTION, 0 ) > 0 ) {
			return; // Same photo as last time.
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = wp_tempnam( 'ig-avatar' );
		if ( ! $tmp || false === file_put_contents( $tmp, $body ) ) {
			$this->report['errors'][] = __( 'Could not save the profile photo.', 'gocnhakim-instagram-sync' );
			return;
		}

		$name          = '' !== $profile['full_name'] ? $profile['full_name'] : __( 'Instagram profile photo', 'gocnhakim-instagram-sync' );
		$attachment_id = media_handle_sideload(
			array(
				'name'     => 'ig-avatar-' . substr( $hash, 0, 8 ) . '.' . $ext,
				'tmp_name' => $tmp,
			),
			0,
			$name
		);
		if ( is_wp_error( $attachment_id ) ) {
			if ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			$this->report['errors'][] = __( 'Could not add the profile photo to the media library.', 'gocnhakim-instagram-sync' );
			return;
		}

		$old = (int) get_option( self::AVATAR_ID_OPTION, 0 );
		update_option( self::AVATAR_ID_OPTION, (int) $attachment_id, false );
		update_option( self::AVATAR_HASH_OPTION, $hash, false );
		if ( $old && $old !== (int) $attachment_id ) {
			wp_delete_attachment( $old, true );
		}

		$this->report['message'] .= ' ' . __( 'Profile photo updated.', 'gocnhakim-instagram-sync' );
	}

	/**
	 * Creates or updates a product for each post, then drafts removed products when the list is complete.
	 *
	 * @param array $items    Posts in the Graph-style shape.
	 * @param bool  $complete True when the list covers the whole account.
	 * @param string $source  instagram or threads. Each source's products are kept apart.
	 * @return void
	 */
	private function process_items( array $items, $complete, $source = 'instagram' ) {
		$before           = array( $this->report['created'], $this->report['updated'], $this->report['images'] );
		$unchanged_before = $this->unchanged;
		$trashed_before   = $this->trashed_skipped;

		$seen = array();
		foreach ( $items as $item ) {
			if ( empty( $item['id'] ) ) {
				continue;
			}
			$item['id']          = self::media_key( $source, $item['id'] );
			$seen[ $item['id'] ] = true;
			$this->sync_item( $item );
		}

		$removed = 0;
		if ( $complete ) {
			$removed = $this->handle_removed( $seen, $source );
		}
		$this->report['removed'] += $removed;

		$message = sprintf(
			/* translators: 1: new products, 2: updated products, 3: removed products, 4: images imported */
			__( 'Synced: %1$d new, %2$d updated, %3$d removed, %4$d images imported.', 'gocnhakim-instagram-sync' ),
			$this->report['created'] - $before[0],
			$this->report['updated'] - $before[1],
			$removed,
			$this->report['images'] - $before[2]
		);
		$unchanged = $this->unchanged - $unchanged_before;
		if ( $unchanged > 0 ) {
			/* translators: %d: products that already matched their post and had nothing to change */
			$message .= ' ' . sprintf( __( '%d unchanged.', 'gocnhakim-instagram-sync' ), $unchanged );
		}
		$trashed = $this->trashed_skipped - $trashed_before;
		if ( $trashed > 0 ) {
			/* translators: %d: posts skipped because their product is in the trash */
			$message .= ' ' . sprintf( __( '%d skipped: their product is in the trash. Restore it there to sync it again.', 'gocnhakim-instagram-sync' ), $trashed );
		}

		$message = ( 'threads' === $source ? 'Threads: ' : 'Instagram: ' ) . $message;

		if ( ! $complete ) {
			$message .= ' ' . ( empty( $items )
				? __( 'No posts were found, so removals were skipped.', 'gocnhakim-instagram-sync' )
				: __( 'The account has at least as many posts as the limit, so removals were skipped. Raise the limit to include all posts.', 'gocnhakim-instagram-sync' ) );
		}

		$this->report['message'] = trim( $this->report['message'] . ' ' . $message );
	}

	/**
	 * The key a post is stored under: Instagram IDs as they are, Threads IDs with a "threads:" prefix.
	 *
	 * @param string $source instagram or threads.
	 * @param string $id     The post's own ID.
	 * @return string
	 */
	public static function media_key( $source, $id ) {
		return 'threads' === $source ? 'threads:' . (string) $id : (string) $id;
	}

	/**
	 * Which source a stored post key belongs to.
	 *
	 * @param string $media_id Key from media_key().
	 * @return string instagram or threads.
	 */
	public static function source_of( $media_id ) {
		return 0 === strpos( (string) $media_id, 'threads:' ) ? 'threads' : 'instagram';
	}

	/**
	 * Refreshes the token once it is old enough. A failed refresh is a warning, not an error: the current token
	 * still works until it is 60 days old. Official API only.
	 */
	private function refresh_token_if_due() {
		$issued = (int) $this->settings['token_issued_at'];

		if ( 0 === $issued ) {
			$this->settings['token_issued_at'] = time();
			GOCNHAKIM_IG_Settings::update( $this->settings );
			return;
		}

		if ( time() - $issued < self::REFRESH_DAYS * DAY_IN_SECONDS ) {
			return;
		}

		$result = GOCNHAKIM_IG_Api::refresh_token( $this->settings['access_token'] );
		if ( is_wp_error( $result ) || empty( $result['access_token'] ) ) {
			$detail = is_wp_error( $result ) ? $result->get_error_message() : '';
			$this->report['errors'][] = trim( __( 'Could not refresh the Instagram token.', 'gocnhakim-instagram-sync' ) . ' ' . $detail );
			return;
		}

		$this->settings['access_token']    = (string) $result['access_token'];
		$this->settings['token_issued_at'] = time();
		GOCNHAKIM_IG_Settings::update( $this->settings );
	}

	/**
	 * @param array $item One post in the Graph-style shape.
	 */
	private function sync_item( array $item ) {
		$media_id  = (string) $item['id'];
		$caption   = isset( $item['caption'] ) ? (string) $item['caption'] : '';
		$permalink = isset( $item['permalink'] ) ? (string) $item['permalink'] : '';
		$price     = GOCNHAKIM_IG_Parser::price( $caption );
		$price_key = null === $price ? '' : $price;
		$fallback_title = 'threads' === self::source_of( $media_id )
			/* translators: %s: last characters of the Threads post ID */
			? sprintf( __( 'Threads post %s', 'gocnhakim-instagram-sync' ), substr( $media_id, -6 ) )
			/* translators: %s: last characters of the Instagram post ID */
			: sprintf( __( 'Instagram post %s', 'gocnhakim-instagram-sync' ), substr( $media_id, -6 ) );
		$title          = GOCNHAKIM_IG_Parser::title( $caption, $fallback_title );
		$hash = md5( $caption );

		$product_id = $this->resolve_product_id( $media_id );
		if ( -1 === $product_id ) {
			++$this->trashed_skipped; // The shop owner moved this product to the trash on purpose.
			return;
		}

		$is_new  = ! $product_id;
		$product = $is_new ? new WC_Product_Simple() : wc_get_product( $product_id );
		if ( ! $product ) {
			$this->report['errors'][] = sprintf( __( 'Could not load product %d.', 'gocnhakim-instagram-sync' ), $product_id );
			return;
		}

		$changed      = $is_new;
		$tags_changed = false;

		if ( $is_new ) {
			$product->set_stock_status( 'instock' );
			$product->set_catalog_visibility( 'visible' );
			$product->update_meta_data( '_ig_media_id', $media_id );
			// Every imported post is published, with or without a price. A product without a price shows the contact label.
			$product->set_status( 'publish' );
		} elseif ( $product->get_meta( '_ig_removed_at' ) ) {
			// The post is back. The product keeps its current status: a draft stays a draft.
			$product->delete_meta_data( '_ig_removed_at' );
			$changed = true;
		}

		// Always copy the post's text to the product. It counts as a change only when the caption changed.
		if ( $is_new || $product->get_meta( '_ig_caption_hash' ) !== $hash ) {
			$changed = true;
		}
		// Gemini's name and description stay while the caption is unchanged. A changed caption brings back the caption's text.
		$kept = ! $is_new && $product->get_meta( '_kf_gemini_caption_hash' ) === $hash;
		$name = $title;
		if ( $kept && '' !== (string) $product->get_meta( '_kf_gemini_title' ) ) {
			$name = (string) $product->get_meta( '_kf_gemini_title' );
		}
		$description = $this->description_html( $caption, $permalink );
		if ( $kept && '' !== (string) $product->get_meta( '_kf_gemini_description' ) ) {
			// Products described before the details list existed have no stored details, and get_meta() returns ''.
			// (array) '' would become array( '' ), so only a real array is used.
			$details     = $product->get_meta( '_kf_gemini_details' );
			$description = $this->gemini_description_html( (string) $product->get_meta( '_kf_gemini_description' ), $permalink, is_array( $details ) ? $details : array() );
		}
		if ( ! $is_new && ! $kept ) {
			$product->delete_meta_data( '_kf_gemini_title' );
			$product->delete_meta_data( '_kf_gemini_description' );
			$product->delete_meta_data( '_kf_gemini_details' );
		}
		$product->set_name( $name );
		$product->set_description( $description );
		$product->set_short_description( $this->short_text( $caption ) );
		$product->update_meta_data( '_ig_caption_hash', $hash );
		$tags_changed = true;

		// The caption's price always wins when the caption has one. Without a price, the current price is kept.
		if ( null !== $price ) {
			if ( $is_new || (string) $product->get_meta( '_ig_parsed_price' ) !== $price_key || $product->get_regular_price() !== $price ) {
				$changed = true;
			}
			$product->set_regular_price( $price );
		}
		$product->update_meta_data( '_ig_parsed_price', $price_key );

		$product->update_meta_data( '_ig_permalink', $permalink );
		// Unix time of the post. The shop sorts by it, so the newest post is shown first.
		$posted_at = isset( $item['timestamp'] ) ? (int) strtotime( (string) $item['timestamp'] ) : 0;
		$product->update_meta_data( '_ig_timestamp', $posted_at );
		// The product's date is the post's publish date (Instagram or Threads). Every sync sets it again, so products
		// made before this change are corrected on the next sync.
		$publish_at = self::publish_time( $posted_at, time() );
		if ( $publish_at > 0 ) {
			$current = $product->get_date_created();
			if ( ! $current || $current->getTimestamp() !== $publish_at ) {
				$changed = true;
			}
			$product->set_date_created( $publish_at );
		}
		$product->update_meta_data( '_ig_media_type', isset( $item['media_type'] ) ? (string) $item['media_type'] : '' );
		$product->save();
		$product_id = $product->get_id();

		// Drafts get no URL slug from WordPress. Give a new product one from its name, so its page has a real address.
		if ( '' === (string) $product->get_slug() ) {
			$product->set_slug( self::unique_product_slug( sanitize_title( $title ), $product_id ) );
			$product->save();
		}

		if ( $tags_changed ) {
			wp_set_object_terms( $product_id, GOCNHAKIM_IG_Parser::hashtags( $caption ), 'product_tag' );
		}

		$added = $this->import_images( $item, $product_id, $title );
		if ( $added ) {
			if ( ! $product->get_image_id() ) {
				$product->set_image_id( array_shift( $added ) );
			}
			$product->set_gallery_image_ids(
				array_values( array_unique( array_merge( $product->get_gallery_image_ids(), $added ) ) )
			);
			$product->save();
		}

		if ( $is_new ) {
			$this->apply_gemini_content( $product, $caption, $title );
		}

		$this->sync_r2( $product );

		if ( $is_new ) {
			$this->report['created']++;
		} elseif ( $changed ) {
			$this->report['updated']++;
		} else {
			++$this->unchanged;
		}
	}

	/**
	 * The post's publish time, for the product's date. 0 when there is none, or when it is in the future: WordPress would
	 * hold a future-dated product back as scheduled.
	 *
	 * @param int $posted_at Unix time of the post, or 0.
	 * @param int $now       Current Unix time.
	 * @return int
	 */
	public static function publish_time( $posted_at, $now ) {
		$posted_at = (int) $posted_at;
		return ( $posted_at > 0 && $posted_at <= (int) $now ) ? $posted_at : 0;
	}

	/**
	 * Writes the URL, SEO title, meta description and image alt text with Gemini for a product the sync just created.
	 * Existing products keep their URL. If Gemini fails, the product keeps its defaults and the sync goes on.
	 *
	 * @param WC_Product $product Product just created.
	 * @param string     $caption Instagram caption.
	 * @param string     $title   Product name.
	 */
	private function apply_gemini_content( $product, $caption, $title ) {
		// Only products the sync creates. After the daily quota is used up, the other new products in this run are skipped.
		if ( $this->gemini_stopped || ! GOCNHAKIM_IG_Gemini::enabled( $this->settings ) ) {
			return;
		}

		$content = GOCNHAKIM_IG_Gemini::product_content( $product->get_image_id(), $caption, $title, $this->settings );
		if ( is_wp_error( $content ) ) {
			if ( 'gocnhakim_gemini_quota' === $content->get_error_code() ) {
				$this->gemini_stopped = true;
			}
			$this->report['errors'][] = sprintf(
				/* translators: 1: product name, 2: error message */
				__( 'Gemini could not write the content for %1$s: %2$s', 'gocnhakim-instagram-sync' ),
				$title,
				$content->get_error_message()
			);
			return;
		}

		GOCNHAKIM_IG_Gemini::store( $product, $content );
	}

	/**
	 * Uploads the product's photos that are not on R2 yet. Photos already uploaded are skipped, so an
	 * hourly sync uploads only new photos. A failure is reported and the sync goes on.
	 *
	 * @param WC_Product $product Product whose photos to upload.
	 */
	private function sync_r2( $product ) {
		if ( ! GOCNHAKIM_IG_R2::enabled( $this->settings ) ) {
			return;
		}

		$ids = array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() );
		foreach ( array_unique( array_filter( array_map( 'intval', $ids ) ) ) as $attachment_id ) {
			$result = GOCNHAKIM_IG_R2::ensure_uploaded( $attachment_id, $this->settings );
			if ( is_wp_error( $result ) ) {
				$this->report['errors'][] = sprintf(
					/* translators: 1: product name, 2: error message */
					__( 'R2 upload failed for %1$s: %2$s', 'gocnhakim-instagram-sync' ),
					$product->get_name(),
					$result->get_error_message()
				);
				return;
			}
		}
	}

	/**
	 * Products the sync no longer sees are drafted, unless the setting says keep.
	 *
	 * @param array  $seen   Post keys that the list returned, as keys.
	 * @param string $source instagram or threads. Only products of this source are drafted.
	 * @return int Number of products changed.
	 */
	private function handle_removed( array $seen, $source = 'instagram' ) {
		if ( 'keep' === $this->settings['on_removed'] ) {
			return 0;
		}

		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'meta_key'       => '_ig_media_id',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
			)
		);

		$count = 0;
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			$media_id = (string) $product->get_meta( '_ig_media_id' );
			// A product of the other source is not in this list, so it is never drafted here.
			if ( '' === $media_id || self::source_of( $media_id ) !== $source || isset( $seen[ $media_id ] ) || $product->get_meta( '_ig_removed_at' ) ) {
				continue;
			}

			$product->update_meta_data( '_ig_removed_at', time() );
			$product->set_status( 'draft' );
			$product->save();
			$count++;
		}

		return $count;
	}

	/**
	 * Imports images that are not in the media library yet. Returns the new attachment IDs.
	 *
	 * @param array  $item       Post.
	 * @param int    $product_id Product to attach the images to.
	 * @param string $title      Product name, used as alt text.
	 * @return int[]
	 */
	private function import_images( array $item, $product_id, $title ) {
		$added = array();

		foreach ( $this->image_sources( $item ) as $source ) {
			if ( $this->find_attachment( $source['key'] ) ) {
				continue;
			}

			$attachment_id = $this->sideload( $source['url'], $source['key'], $product_id, $title );
			if ( $attachment_id ) {
				$added[] = $attachment_id;
				$this->report['images']++;
			} else {
				$this->report['errors'][] = sprintf( __( 'Could not import image %s.', 'gocnhakim-instagram-sync' ), $source['key'] );
			}
		}

		return $added;
	}

	/**
	 * Images of a post. A carousel gives one image per slide. Videos use their thumbnail.
	 *
	 * @param array $item Post.
	 * @return array[] Each entry has key (stable per image) and url.
	 */
	private function image_sources( array $item ) {
		$media_id = (string) $item['id'];
		$children = isset( $item['children']['data'] ) && is_array( $item['children']['data'] ) ? $item['children']['data'] : array();
		$sources  = array();

		if ( isset( $item['media_type'] ) && 'CAROUSEL_ALBUM' === $item['media_type'] && $children ) {
			foreach ( $children as $child ) {
				$url = self::image_url( $child );
				if ( '' !== $url && ! empty( $child['id'] ) ) {
					$sources[] = array(
						'key' => $media_id . ':' . $child['id'],
						'url' => $url,
					);
				}
			}
		} else {
			$url = self::image_url( $item );
			if ( '' !== $url ) {
				$sources[] = array(
					'key' => $media_id . ':main',
					'url' => $url,
				);
			}
		}

		return $sources;
	}

	/**
	 * @param array $node Post or carousel child.
	 * @return string
	 */
	private static function image_url( array $node ) {
		$type = isset( $node['media_type'] ) ? $node['media_type'] : '';
		if ( 'VIDEO' === $type ) {
			$url = isset( $node['thumbnail_url'] ) ? $node['thumbnail_url'] : '';
		} else {
			$url = isset( $node['media_url'] ) && '' !== $node['media_url'] ? $node['media_url'] : ( isset( $node['thumbnail_url'] ) ? $node['thumbnail_url'] : '' );
		}
		return is_string( $url ) ? $url : '';
	}

	/**
	 * Downloads one image into the media library. Instagram image URLs expire, so the file is saved here.
	 *
	 * @return int Attachment ID, or 0 on failure.
	 */
	private function sideload( $url, $key, $product_id, $title ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$response = wp_safe_remote_get( $url, array( 'timeout' => 30 ) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return 0;
		}

		$type = wp_remote_retrieve_header( $response, 'content-type' );
		if ( is_array( $type ) ) {
			$type = reset( $type );
		}
		$ext  = self::extension_for( (string) $type );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( '' === $ext || '' === $body ) {
			return 0;
		}

		$tmp = wp_tempnam( 'ig-image' );
		if ( ! $tmp || false === file_put_contents( $tmp, $body ) ) {
			return 0;
		}

		$file = array(
			'name'     => 'ig-' . sanitize_file_name( str_replace( ':', '-', $key ) ) . '.' . $ext,
			'tmp_name' => $tmp,
		);

		$attachment_id = media_handle_sideload( $file, $product_id, $title );
		if ( is_wp_error( $attachment_id ) ) {
			if ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			return 0;
		}

		update_post_meta( $attachment_id, '_ig_media_key', $key );
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $title );

		return (int) $attachment_id;
	}

	/**
	 * @param string $content_type HTTP content type.
	 * @return string File extension, or '' for types that are not allowed.
	 */
	private static function extension_for( $content_type ) {
		$map = array(
			'image/jpeg' => 'jpg',
			'image/jpg'  => 'jpg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
		);
		$type = strtolower( trim( explode( ';', $content_type )[0] ) );
		return isset( $map[ $type ] ) ? $map[ $type ] : '';
	}

	/**
	 * The one product for an Instagram post. If more than one exists (from an earlier bug), the oldest stays and
	 * the others go to the trash, so a post never shows twice. Returns 0 when the post has no product yet, and -1
	 * when the shop owner trashed its product.
	 *
	 * @param string $media_id Instagram post ID.
	 * @return int
	 */
	private function resolve_product_id( $media_id ) {
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array_keys( get_post_stati() ),
				'meta_key'       => '_ig_media_id',
				'meta_value'     => $media_id,
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		if ( ! $ids ) {
			return 0;
		}

		// MySQL compares meta values without regard to letter case, so each stored key is checked again exactly.
		$matches = array();
		foreach ( $ids as $id ) {
			if ( (string) get_post_meta( $id, '_ig_media_id', true ) === (string) $media_id ) {
				$matches[] = (int) $id;
			}
		}
		if ( ! $matches ) {
			return 0;
		}

		$live = array();
		foreach ( $matches as $id ) {
			if ( 'trash' !== get_post_status( $id ) ) {
				$live[] = (int) $id;
			}
		}
		if ( ! $live ) {
			return -1;
		}

		foreach ( array_slice( $live, 1 ) as $duplicate ) {
			wp_trash_post( $duplicate );
			$this->report['errors'][] = sprintf(
				/* translators: 1: duplicate product ID, 2: Instagram post ID */
				__( 'Duplicate product %1$d for Instagram post %2$s was moved to the trash.', 'gocnhakim-instagram-sync' ),
				$duplicate,
				$media_id
			);
		}

		return $live[0];
	}

	/**
	 * @param string $key Image key, such as 1001:main.
	 * @return int Attachment ID, or 0.
	 */
	private function find_attachment( $key ) {
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'any',
				'meta_key'       => '_ig_media_key',
				'meta_value'     => $key,
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Gemini's description as HTML, plus the link back to the post.
	 *
	 * @param string $text      Description text.
	 * @param string $permalink Instagram post link.
	 * @return string
	 */
	private function gemini_description_html( $text, $permalink, $details = array() ) {
		return GOCNHAKIM_IG_Gemini::description_html( $text, $permalink, $details );
	}

	/**
	 * Full caption as HTML, plus a link back to the post.
	 *
	 * @return string
	 */
	private function description_html( $caption, $permalink ) {
		$html = wp_kses_post( nl2br( esc_html( trim( $caption ) ) ) );
		if ( '' !== $permalink ) {
			$html .= '<p><a href="' . esc_url( $permalink ) . '" target="_blank" rel="noopener">'
				. esc_html__( 'View on Instagram', 'gocnhakim-instagram-sync' ) . '</a></p>';
		}
		return $html;
	}

	/**
	 * The shop's short description: the caption's description line, without price or hashtags.
	 *
	 * @return string
	 */
	private function short_text( $caption ) {
		return GOCNHAKIM_IG_Parser::subtitle( wp_strip_all_tags( $caption ) );
	}

	/**
	 * @param WP_Error $error Error from the official API.
	 */
	private function set_api_error( $error ) {
		$data    = $error->get_error_data();
		$ig_code = is_array( $data ) && isset( $data['ig_code'] ) ? (int) $data['ig_code'] : 0;

		if ( 190 === $ig_code ) {
			$this->source_failed( 'instagram', __( 'Instagram rejected the access token. It may have expired. Connect again under WooCommerce > Instagram Sync.', 'gocnhakim-instagram-sync' ) );
		} else {
			$this->source_failed( 'instagram', $error->get_error_message() );
		}
	}

	/**
	 * @param string $message Error text shown to the shop owner.
	 */
	private function set_error( $message ) {
		$this->report['status']  = 'error';
		$this->report['message'] = $message;
	}

	/**
	 * A URL slug that no other product uses. WordPress does not make draft slugs unique, so it is done here.
	 *
	 * @param string $slug       Wanted slug.
	 * @param int    $product_id Product that gets the slug.
	 * @return string
	 */
	public static function unique_product_slug( $slug, $product_id ) {
		global $wpdb;
		$base      = sanitize_title( $slug );
		$candidate = $base;
		$n         = 2;
		while ( $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_name = %s AND ID <> %d LIMIT 1", $candidate, (int) $product_id ) ) ) {
			$candidate = $base . '-' . $n;
			++$n;
		}
		return $candidate;
	}

	/**
	 * Saves the report as the last sync result.
	 *
	 * @return array
	 */
	private function finish( $option = self::REPORT_OPTION ) {
		if ( 'ok' === $this->report['status'] && ! empty( $this->report['errors'] ) ) {
			$this->report['status'] = 'warning';
		}
		$this->report['errors']   = array_slice( $this->report['errors'], 0, 20 );
		$this->report['finished'] = time();
		update_option( $option, $this->report, false );

		return $this->report;
	}
}
