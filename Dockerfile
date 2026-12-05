# Dealroot's MCP server in a throwaway WordPress, over stdio.
#
# WordPress runs on SQLite with the Dealroot plugin from plugin/ in this repository; the server
# answers through WP-CLI as the site's administrator. For a real site, run docker/stdio.php there instead:
#   ssh example.com wp --path=/var/www/html eval-file stdio.php --user=admin
FROM php:8.3-cli-bookworm

RUN apt-get update \
	&& apt-get install -y --no-install-recommends ca-certificates curl unzip \
	&& rm -rf /var/lib/apt/lists/* \
	&& curl -fsSL https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar -o /usr/local/bin/wp \
	&& chmod +x /usr/local/bin/wp

WORKDIR /srv/wordpress

RUN wp --allow-root core download --skip-content \
	&& mkdir -p wp-content/plugins wp-content/themes \
	&& curl -fsSL https://downloads.wordpress.org/plugin/sqlite-database-integration.latest-stable.zip -o /tmp/sqlite.zip \
	&& unzip -q /tmp/sqlite.zip -d wp-content/plugins \
	&& sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#/srv/wordpress/wp-content/plugins/sqlite-database-integration#" \
		-e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
		wp-content/plugins/sqlite-database-integration/db.copy > wp-content/db.php \
	&& wp --allow-root config create --dbname=wordpress --dbuser=wordpress --dbpass=wordpress --skip-check \
	&& wp --allow-root core install --url=http://localhost --title="Dealroot demo" --admin_user=admin \
		--admin_email=admin@example.com --admin_password="$(head -c 18 /dev/urandom | base64)" --skip-email \
	&& rm -f /tmp/sqlite.zip

COPY plugin /srv/wordpress/wp-content/plugins/dealroot
COPY docker/stdio.php /opt/dealroot/stdio.php

RUN wp --allow-root plugin activate dealroot

ENTRYPOINT ["wp", "--allow-root", "--path=/srv/wordpress", "eval-file", "/opt/dealroot/stdio.php", "--user=admin"]
