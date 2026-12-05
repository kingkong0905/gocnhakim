#!/bin/sh
# Starts the WordPress container. It runs on every start, before the official WordPress entrypoint.
#
# 1. Copies the themes, plugins and must-use plugins from the image into wp-content. The official image
#    declares /var/www/html as a volume. Docker keeps the first copy of a volume, so without this step a new
#    image would not update the theme or plugins on the site.
# 2. Copies the files in /usr/src/gocnhakim/site (such as Google's verification file) into the site root.
# 3. Makes sure WordPress can write to uploads. The uploads volume starts owned by root.
#
# Then it hands over to the official entrypoint, which sets up WordPress and starts Apache.
set -eu

SRC=/usr/src/gocnhakim/wp-content
DEST=/var/www/html/wp-content

mkdir -p "$DEST"

if [ -d "$SRC" ]; then
	for item in "$SRC"/themes/* "$SRC"/plugins/* "$SRC"/mu-plugins/*; do
		[ -e "$item" ] || continue
		rel=${item#"$SRC"/}
		rm -rf "${DEST:?}/$rel"
		mkdir -p "$(dirname "$DEST/$rel")"
		cp -a "$item" "$DEST/$rel"
		chown -R www-data:www-data "$DEST/$rel"
	done
fi

SITE_SRC=/usr/src/gocnhakim/site
if [ -d "$SITE_SRC" ]; then
	for item in "$SITE_SRC"/*; do
		[ -e "$item" ] || continue
		cp -a "$item" /var/www/html/
		chown www-data:www-data "/var/www/html/$(basename "$item")"
	done
fi

mkdir -p "$DEST/uploads"
chown www-data:www-data "$DEST/uploads"

exec docker-entrypoint.sh "$@"
