<?php
/**
 * Points the site at a new address, for example https://gocnhakim.com. It runs inside the WordPress container, so it
 * needs no docker command.
 *
 *   php /usr/local/bin/update-domain.php --dry-run              asks for the address, shows the rows that would change
 *   php /usr/local/bin/update-domain.php                        asks for the address, backs up the database, then changes it
 *   php /usr/local/bin/update-domain.php https://gocnhakim.com  the address can also be given on the command line
 *
 * The old address is replaced in siteurl, home, posts, meta, options and comments. Serialized data (theme settings,
 * plugin options) is handled. The backup is a full SQL dump in wp-content/uploads/gocnhakim-backups/, which Apache does
 * not serve.
 */

$dry_run = false;
$new     = '';
foreach ( array_slice( $argv, 1 ) as $arg ) {
	if ( '--dry-run' === $arg ) {
		$dry_run = true;
	} elseif ( '-h' === $arg || '--help' === $arg ) {
		echo "Usage: php update-domain.php [--dry-run] [https://new-address]\n";
		exit( 0 );
	} else {
		$new = $arg;
	}
}

if ( '' === $new ) {
	echo 'New site address (for example https://gocnhakim.com): ';
	$line = fgets( STDIN );
	$new  = false === $line ? '' : $line;
}
$new = rtrim( preg_replace( '/\s+/', '', $new ), '/' );

if ( ! preg_match( '#^https://[A-Za-z0-9.-]+$#', $new ) ) {
	fwrite( STDERR, "The address must start with https:// and have no path, for example: https://gocnhakim.com\n" );
	exit( 1 );
}

// No web request here, so give WordPress a host name to avoid a notice when it loads.
$_SERVER['HTTP_HOST'] = (string) parse_url( $new, PHP_URL_HOST );
require '/var/www/html/wp-load.php';

global $wpdb;
ini_set( 'memory_limit', '512M' );
set_time_limit( 0 );

/**
 * The address as it may appear in the data: both schemes, and with slashes escaped the way JSON writes them.
 *
 * @param string $url Address.
 * @return string[]
 */
function gocnhakim_address_forms( $url ) {
	$forms = array();
	$url   = rtrim( (string) $url, '/' );
	if ( '' === $url ) {
		return $forms;
	}
	$bases = array(
		$url,
		preg_replace( '#^https?://#', 'http://', $url ),
		preg_replace( '#^https?://#', 'https://', $url ),
	);
	foreach ( $bases as $base ) {
		$forms[] = $base;
		$forms[] = str_replace( '/', '\/', $base );
	}
	return array_unique( $forms );
}

/**
 * @param string   $haystack Text.
 * @param string[] $needles  Texts to look for.
 * @return bool
 */
function gocnhakim_contains_any( $haystack, array $needles ) {
	foreach ( $needles as $needle ) {
		if ( '' !== $needle && false !== strpos( $haystack, $needle ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Replaces the old address in a value. Serialized data is unserialized first, so the string lengths stay correct.
 *
 * @param mixed    $value Value from the database.
 * @param string[] $froms Old address forms.
 * @param string   $to    New address.
 * @return mixed
 */
function gocnhakim_domain_replace( $value, array $froms, $to ) {
	if ( is_array( $value ) ) {
		foreach ( $value as $key => $item ) {
			$value[ $key ] = gocnhakim_domain_replace( $item, $froms, $to );
		}
		return $value;
	}
	if ( is_object( $value ) ) {
		foreach ( get_object_vars( $value ) as $key => $item ) {
			$value->$key = gocnhakim_domain_replace( $item, $froms, $to );
		}
		return $value;
	}
	if ( ! is_string( $value ) || ! gocnhakim_contains_any( $value, $froms ) ) {
		return $value;
	}
	if ( is_serialized( $value ) ) {
		$data = @unserialize( $value, array( 'allowed_classes' => false ) );
		if ( false !== $data || 'b:0;' === $value ) {
			return serialize( gocnhakim_domain_replace( $data, $froms, $to ) );
		}
	}
	return str_replace( $froms, $to, $value );
}

/**
 * Writes a full SQL dump of the database to $path, so it can be restored with the mariadb client.
 *
 * @param string $path File to write.
 * @return int|false Number of rows written, or false when the file cannot be created.
 */
function gocnhakim_dump_database( $path ) {
	global $wpdb;

	$handle = fopen( $path, 'w' );
	if ( ! $handle ) {
		return false;
	}
	fwrite( $handle, '-- Backup made by update-domain.php on ' . gmdate( 'Y-m-d H:i:s' ) . " UTC\n" );
	fwrite( $handle, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n" );

	$rows_written = 0;
	foreach ( (array) $wpdb->get_col( 'SHOW TABLES' ) as $table ) {
		$create = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N );
		fwrite( $handle, "DROP TABLE IF EXISTS `{$table}`;\n" . $create[1] . ";\n\n" );

		$offset = 0;
		do {
			$rows = (array) $wpdb->get_results( "SELECT * FROM `{$table}` LIMIT 500 OFFSET {$offset}", ARRAY_N );
			if ( empty( $rows ) ) {
				break;
			}
			$values = array();
			foreach ( $rows as $row ) {
				$cells = array();
				foreach ( $row as $cell ) {
					$cells[] = null === $cell ? 'NULL' : "'" . $wpdb->_real_escape( $cell ) . "'";
				}
				$values[] = '(' . implode( ',', $cells ) . ')';
			}
			fwrite( $handle, "INSERT INTO `{$table}` VALUES\n" . implode( ",\n", $values ) . ";\n" );
			$rows_written += count( $rows );
			$offset       += count( $rows );
		} while ( 500 === count( $rows ) );
		fwrite( $handle, "\n" );
	}

	fwrite( $handle, "SET FOREIGN_KEY_CHECKS=1;\n" );
	fclose( $handle );
	return $rows_written;
}

$home    = rtrim( (string) get_option( 'home' ), '/' );
$siteurl = rtrim( (string) get_option( 'siteurl' ), '/' );

// Hosts (with port) of the current address. Every row that contains one of them is checked.
$hosts = array();
foreach ( array( $home, $siteurl ) as $url ) {
	$parts = parse_url( $url );
	if ( is_array( $parts ) && ! empty( $parts['host'] ) ) {
		$hosts[] = $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	}
}
$hosts = array_values( array_unique( $hosts ) );

if ( empty( $hosts ) ) {
	fwrite( STDERR, "Could not read the current site address from the database.\n" );
	exit( 1 );
}

$froms = array_unique( array_merge( gocnhakim_address_forms( $home ), gocnhakim_address_forms( $siteurl ) ) );
// Longest first, so a longer address is never cut in half by a shorter one.
usort(
	$froms,
	function ( $a, $b ) {
		return strlen( $b ) - strlen( $a );
	}
);
$froms = array_values(
	array_filter(
		$froms,
		function ( $from ) use ( $new ) {
			return '' !== $from && $from !== $new;
		}
	)
);

echo "Old address: {$home}\n";
echo "New address: {$new}\n";
echo $dry_run ? "Dry run: nothing will be changed.\n" : "Changing the address.\n";

$backup = '';
if ( ! $dry_run ) {
	$backup_dir = WP_CONTENT_DIR . '/uploads/gocnhakim-backups';
	wp_mkdir_p( $backup_dir );
	file_put_contents( $backup_dir . '/.htaccess', "Require all denied\n" );

	$backup = $backup_dir . '/wordpress-' . gmdate( 'Ymd-His' ) . '.sql';
	echo "Backing up the database to {$backup} ...\n";
	$dumped = gocnhakim_dump_database( $backup );
	if ( false === $dumped || ! is_file( $backup ) || 0 === filesize( $backup ) ) {
		fwrite( STDERR, "The backup failed. Nothing was changed.\n" );
		exit( 1 );
	}
	@chown( $backup_dir, 'www-data' );
	@chown( $backup, 'www-data' );
	echo "Backup saved: {$dumped} rows, " . filesize( $backup ) . " bytes.\n";
}

// Every text column that can hold a link.
$targets = array(
	array( $wpdb->posts, 'ID', array( 'post_content', 'post_excerpt', 'guid' ) ),
	array( $wpdb->postmeta, 'meta_id', array( 'meta_value' ) ),
	array( $wpdb->options, 'option_id', array( 'option_value' ) ),
	array( $wpdb->comments, 'comment_ID', array( 'comment_content', 'comment_author_url' ) ),
	array( $wpdb->commentmeta, 'meta_id', array( 'meta_value' ) ),
	array( $wpdb->termmeta, 'meta_id', array( 'meta_value' ) ),
	array( $wpdb->term_taxonomy, 'term_taxonomy_id', array( 'description' ) ),
);

$changed = array();
$errors  = 0;
$seen    = array();

foreach ( $targets as $target ) {
	list( $table, $key, $columns ) = $target;
	foreach ( $columns as $column ) {
		foreach ( $hosts as $host ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT `{$key}` AS id, `{$column}` AS value FROM `{$table}` WHERE `{$column}` LIKE %s",
					'%' . $wpdb->esc_like( $host ) . '%'
				)
			);
			foreach ( (array) $rows as $row ) {
				$seen_key = $table . '.' . $column . '.' . $row->id;
				if ( isset( $seen[ $seen_key ] ) ) {
					continue;
				}
				$seen[ $seen_key ] = true;

				$updated = gocnhakim_domain_replace( $row->value, $froms, $new );
				if ( $updated === $row->value ) {
					continue;
				}

				$label             = $table . '.' . $column;
				$changed[ $label ] = ( isset( $changed[ $label ] ) ? $changed[ $label ] : 0 ) + 1;

				if ( ! $dry_run && false === $wpdb->update( $table, array( $column => $updated ), array( $key => $row->id ) ) ) {
					$errors++;
				}
			}
		}
	}
}

if ( empty( $changed ) ) {
	echo "No rows contain the old address.\n";
} else {
	foreach ( $changed as $label => $count ) {
		echo str_pad( $label, 34 ) . $count . " row(s)\n";
	}
}
echo ( $dry_run ? 'Rows that would change: ' : 'Rows changed: ' ) . array_sum( $changed ) . "\n";

if ( $errors ) {
	fwrite( STDERR, "Rows that could not be saved: {$errors}. If the site looks wrong, restore the backup: {$backup}\n" );
	exit( 1 );
}

if ( $dry_run ) {
	echo "Dry run finished. Run again without --dry-run to change the address.\n";
	exit( 0 );
}

$now_home = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'home'" );
$now_site = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'siteurl'" );
echo "home is now:    {$now_home}\n";
echo "siteurl is now: {$now_site}\n";

echo "Checking {$new}/ ...\n";
$response = wp_remote_get( $new . '/', array( 'timeout' => 20 ) );
if ( is_wp_error( $response ) ) {
	echo 'Request failed: ' . $response->get_error_message() . "\n";
	echo "Check that the domain points to this server and that Traefik has its certificate.\n";
} else {
	$code = (int) wp_remote_retrieve_response_code( $response );
	echo "{$new}/ answered with HTTP {$code}\n";
	if ( 200 !== $code ) {
		echo "Not 200 yet. Check the domain and Traefik.\n";
	}
}

echo "\nTo undo, copy the backup out of the container on the host, then restore it into the database container:\n";
echo "  docker cp <wordpress-container>:{$backup} .\n";
echo "  docker exec -i <db-container> sh -c 'mariadb -uroot -p\"\$MARIADB_ROOT_PASSWORD\" wordpress' < <backup file>\n";
