# This file is part of Blockberg Media.
#
# @copyright 2026 Shareable.Studio
# @author    Yang <yang@shareable.studio>
# @link      https://blockberg.dev
# @license   MIT (see LICENSE)

# PHP CLI for developing and testing the package. Not a runtime image.
# The version comes from PHP_VERSION (compose.yaml), so the tests can run on any supported one.
ARG PHP_VERSION=8.2
FROM php:${PHP_VERSION}-cli-alpine

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN apk add --no-cache git unzip && install-php-extensions exif gd imagick zip

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

ENV COMPOSER_HOME=/tmp/composer

WORKDIR /app
