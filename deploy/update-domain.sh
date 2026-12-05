#!/usr/bin/env bash
#
# Points the WordPress site at a new address, for example https://gocnhakim.com.
#
# What it does:
#   1. Backs up the database to BACKUP_DIR (skipped with --dry-run).
#   2. Replaces the current site address in the database: siteurl, home, post content, meta, options and
#      comments. Serialized data (theme settings, plugin options) is handled, so it keeps working.
#   3. Requests the new address and prints the HTTP status.
#
# Run it on the VPS, as a user that can run docker:
#   ./update-domain.sh --dry-run    # asks for the new address, shows how many rows would change, changes nothing
#   ./update-domain.sh              # asks for the new address, then changes it
#   ./update-domain.sh https://gocnhakim.com   # the address can also be given on the command line
#
# To undo, restore the backup with the command the script prints at the end.
#
# Optional environment variables:
#   WP_CONTAINER  name or ID of the WordPress container (default: the running gocnhakim-wordpress container)
#   BACKUP_DIR    where the database backup goes (default: $HOME/gocnhakim-backups)
set -euo pipefail

usage() {
	# Prints the comment block at the top of this file.
	awk 'NR > 1 && /^#/ { sub(/^# ?/, ""); print; next } NR > 1 { exit }' "$0"
}

DRY_RUN=0
NEW_URL=""
for arg in "$@"; do
	case "$arg" in
		--dry-run) DRY_RUN=1 ;;
		-h | --help) usage; exit 0 ;;
		*) NEW_URL="$arg" ;;
	esac
done

# No address on the command line: ask for it.
if [ -z "$NEW_URL" ]; then
	read -r -p "New site address (for example https://gocnhakim.com): " NEW_URL || true
fi
# Remove spaces and a trailing slash.
NEW_URL="$(printf '%s' "$NEW_URL" | tr -d '[:space:]')"
NEW_URL="${NEW_URL%/}"

if [[ ! "$NEW_URL" =~ ^https://[A-Za-z0-9.-]+$ ]]; then
	echo "The address must start with https:// and have no path, for example: https://gocnhakim.com" >&2
	exit 1
fi

# First running container whose image name contains $1.
find_container() {
	docker ps --format '{{.ID}} {{.Image}}' | awk -v pat="$1" 'index($2, pat) { print $1; exit }'
}

WP="${WP_CONTAINER:-$(find_container gocnhakim-wordpress)}"
if [ -z "$WP" ]; then
	echo "No running WordPress container found. Set WP_CONTAINER to its name." >&2
	exit 1
fi
echo "WordPress container: $WP"

DB=""
BACKUP=""
if [ "$DRY_RUN" -eq 0 ]; then
	DB="$(find_container mariadb)"
	if [ -z "$DB" ]; then
		echo "No running database container found." >&2
		exit 1
	fi
	BACKUP_DIR="${BACKUP_DIR:-$HOME/gocnhakim-backups}"
	mkdir -p "$BACKUP_DIR"
	BACKUP="$BACKUP_DIR/wordpress-$(date +%Y%m%d-%H%M%S).sql"
	echo "Backing up the database to $BACKUP ..."
	docker exec "$DB" sh -c 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction wordpress' > "$BACKUP"
	if [ ! -s "$BACKUP" ]; then
		echo "The backup is empty. Nothing was changed." >&2
		exit 1
	fi
	echo "Backup saved ($(wc -c < "$BACKUP" | tr -d ' ') bytes)."
fi

echo "Updating the site address ..."
docker exec -i -u www-data -e NEW_URL="$NEW_URL" -e DRY_RUN="$DRY_RUN" "$WP" php <<'PHP'
<?php
// Runs inside the WordPress container. Reads NEW_URL and DRY_RUN from the environment.
// No web request here, so give WordPress a host name to avoid a notice when it loads.
$_SERVER['HTTP_HOST'] = (string) parse_url( (string) getenv( 'NEW_URL' ), PHP_URL_HOST );
require '/var/www/html/wp-load.php';

global $wpdb;

$new     = rtrim( (string) getenv( 'NEW_URL' ), '/' );
$dry_run = '1' === (string) getenv( 'DRY_RUN' );

$home    = rtrim( (string) get_option( 'home' ), '/' );
$siteurl = rtrim( (string) get_option( 'siteurl' ), '/' );

/**
 * The address as it may appear in the data: both schemes, and with slashes escaped the way JSON writes them.
 *
 * @param string $url Address.
 * @return string[]
 */
function kf_address_forms( $url ) {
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
function kf_contains_any( $haystack, array $needles ) {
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
function kf_domain_replace( $value, array $froms, $to ) {
	if ( is_array( $value ) ) {
		foreach ( $value as $key => $item ) {
			$value[ $key ] = kf_domain_replace( $item, $froms, $to );
		}
		return $value;
	}
	if ( is_object( $value ) ) {
		foreach ( get_object_vars( $value ) as $key => $item ) {
			$value->$key = kf_domain_replace( $item, $froms, $to );
		}
		return $value;
	}
	if ( ! is_string( $value ) || ! kf_contains_any( $value, $froms ) ) {
		return $value;
	}
	if ( is_serialized( $value ) ) {
		$data = @unserialize( $value, array( 'allowed_classes' => false ) );
		if ( false !== $data || 'b:0;' === $value ) {
			return serialize( kf_domain_replace( $data, $froms, $to ) );
		}
	}
	return str_replace( $froms, $to, $value );
}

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
	echo "Could not read the current site address from the database.\n";
	exit( 1 );
}

$froms = array_unique( array_merge( kf_address_forms( $home ), kf_address_forms( $siteurl ) ) );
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

echo 'Old address: ' . $home . "\n";
echo 'New address: ' . $new . "\n";
echo $dry_run ? "Dry run: nothing will be changed.\n" : "Changing the address.\n";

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

				$updated = kf_domain_replace( $row->value, $froms, $new );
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
	echo "Rows that could not be saved: {$errors}. The backup is still there.\n";
	exit( 1 );
}

if ( ! $dry_run ) {
	$now_home = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'home'" );
	$now_site = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'siteurl'" );
	echo 'home is now:    ' . $now_home . "\n";
	echo 'siteurl is now: ' . $now_site . "\n";
}
PHP

if [ "$DRY_RUN" -eq 1 ]; then
	echo "Dry run finished. Run again without --dry-run to change the address."
	exit 0
fi

echo "Checking $NEW_URL/ ..."
code="$(curl -s -o /dev/null -m 20 -w '%{http_code}' "$NEW_URL/" || true)"
echo "$NEW_URL/ answered with HTTP $code"
if [ "$code" != "200" ]; then
	echo "Not 200 yet. Check that the domain points to this VPS and that Traefik has its certificate."
fi

echo
echo "To undo, restore the backup:"
echo "  docker exec -i $DB sh -c 'mariadb -uroot -p\"\$MARIADB_ROOT_PASSWORD\" wordpress' < \"$BACKUP\""
