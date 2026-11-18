# SPDX-FileCopyrightText: 2026 Interspace contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Composer image with the pcov coverage driver, so strict coverage metadata is checked locally:
#   docker build -t interspace-php-tools -f dev/php-tools.Dockerfile dev
#   COMPOSER_IMAGE=interspace-php-tools scripts/composer-docker.sh test:unit -- --coverage-text
FROM composer:2
RUN apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
	&& pecl install pcov \
	&& docker-php-ext-enable pcov \
	&& apk del .build-deps \
	&& echo 'pcov.directory=/app' > "$PHP_INI_DIR/conf.d/zz-pcov.ini"
