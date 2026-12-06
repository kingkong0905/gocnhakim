# WordPress image with the gocnhakim theme, the Instagram sync plugin and WooCommerce.
# The build context is the wordpress/ folder. WordPress core comes from the official image.
#
# Built and pushed to GHCR by .github/workflows/deploy-hostinger.yml on every merge to main.
# Local builds use this same file. See README.md.
FROM wordpress:7-apache

# WooCommerce is pinned by version and checksum. The zip is unpacked into /usr/src, so the entrypoint copies it
# into wp-content on each start. To upgrade, change both values and check the new zip's checksum.
ARG WOOCOMMERCE_VERSION=11.3.1
ARG WOOCOMMERCE_SHA256=1502600c738840f7f9ebfa2f11e1aaff087221a5fc5a2006c51be2d874ae2a09

# WordPress (www-data) must be able to write to wp-content, for example for uploads and cache.
# --chown sets the owner in the same layer. A separate "RUN chown -R" would copy the whole folder again.
COPY --chown=www-data:www-data wp-content/ /usr/src/gocnhakim/wp-content/

# Files for the site root, such as Google's HTML verification file. The entrypoint copies them to /var/www/html.
COPY --chown=www-data:www-data googleaa99c686573c7e04.html /usr/src/gocnhakim/site/googleaa99c686573c7e04.html
COPY --chown=www-data:www-data tiktok45JGukGvmLlm0uncIQheFAKG1BSl3usj.txt /usr/src/gocnhakim/site/tiktok45JGukGvmLlm0uncIQheFAKG1BSl3usj.txt

ADD https://downloads.wordpress.org/plugin/woocommerce.${WOOCOMMERCE_VERSION}.zip /tmp/woocommerce.zip
RUN echo "${WOOCOMMERCE_SHA256}  /tmp/woocommerce.zip" | sha256sum -c - \
    && php -r '$z = new ZipArchive(); if ($z->open("/tmp/woocommerce.zip") !== true) { exit(1); } $z->extractTo("/usr/src/gocnhakim/wp-content/plugins"); $z->close();' \
    && rm /tmp/woocommerce.zip

# The code goes outside /var/www/html. The official image declares that path as a volume, and Docker
# keeps the first copy of a volume. gocnhakim-entrypoint.sh copies the code into place on each start.
COPY gocnhakim-entrypoint.sh /usr/local/bin/gocnhakim-entrypoint.sh
RUN chmod +x /usr/local/bin/gocnhakim-entrypoint.sh

# Apache cache lifetimes and compression for the theme and the uploads (see gocnhakim-cache.conf).
COPY gocnhakim-cache.conf /etc/apache2/conf-enabled/gocnhakim-cache.conf

# Changes the site address from inside the container: php /usr/local/bin/update-domain.php --dry-run
COPY tools/update-domain.php /usr/local/bin/update-domain.php

# Setting ENTRYPOINT clears the base image's CMD, so CMD is set again here.
ENTRYPOINT ["gocnhakim-entrypoint.sh"]
CMD ["apache2-foreground"]
