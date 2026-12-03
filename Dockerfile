# ProcessWire (headless) – production image
# PHP 8.4 + Apache (mod_rewrite for ProcessWire's .htaccess). See DEPLOY.md.

FROM php:8.4-apache

# PHP extensions (installer handles the system libraries for each one)
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions gd pdo_mysql mysqli zip exif intl opcache imagick \
	&& apt-get update \
	&& apt-get install -y --no-install-recommends mariadb-client curl \
	&& rm -rf /var/lib/apt/lists/*

# Apache + PHP config
RUN a2enmod rewrite headers remoteip expires \
	&& mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/apache.conf /etc/apache2/conf-enabled/zz-processwire.conf
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-processwire.ini"
COPY docker/entrypoint.sh /usr/local/bin/pw-entrypoint
COPY docker/seed/ /opt/pw/seed/
RUN chmod +x /usr/local/bin/pw-entrypoint

# Application code (.dockerignore keeps .env, .ddev, caches, etc. out)
WORKDIR /var/www/html
COPY --chown=www-data:www-data . /var/www/html/

# site/assets is a volume: keep the image's copy as a seed for the first start,
# and remove deployment files from the web root.
RUN mkdir -p /opt/pw \
	&& mv /var/www/html/site/assets /opt/pw/assets-seed \
	&& mkdir -p /var/www/html/site/assets \
	&& rm -rf /var/www/html/docker /var/www/html/Dockerfile /var/www/html/docker-compose.yml \
	&& chown -R www-data:www-data /var/www/html/site/assets /opt/pw/assets-seed

VOLUME /var/www/html/site/assets
EXPOSE 80

# Healthy when Apache + PHP answer without a server error (the headless site has no home page)
HEALTHCHECK --interval=30s --timeout=5s --start-period=120s --retries=3 \
	CMD code=$(curl -s -o /dev/null -w '%{http_code}' http://localhost/) && [ "$code" -gt 0 ] && [ "$code" -lt 500 ]

ENTRYPOINT ["pw-entrypoint"]
CMD ["apache2-foreground"]
