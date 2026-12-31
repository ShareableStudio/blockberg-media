# This file is part of Blockberg Media.
#
# @copyright 2026 Shareable.Studio
# @author    Yang <yang@shareable.studio>
# @link      https://blockberg.dev
# @license   MIT (see LICENSE)

# Another PHP version: make build PHP_VERSION=8.5, then make test PHP_VERSION=8.5
export PHP_VERSION ?= 8.2
export COMPOSE_PROJECT_NAME = blockberg-media
ifneq ($(shell uname), Darwin)
    export UID = $(shell id -u)
    export GID = $(shell id -g)
endif

PHP := docker compose run --rm php
NODE := docker compose run --rm node
# Flags go in ARGS: make test ARGS="--filter Upload"
ARGS ?=

.DEFAULT_GOAL := help
.PHONY: help build install frontend frontend-test browser-test test s3-test adapters example zip cs-fix cs-check shell clear

help: ## List the targets.
	@grep -hE "^[a-z-]+:.*##" $(MAKEFILE_LIST) | sed -E "s/:.*## /\t/" | expand -t 14

build: ## Build the PHP image.
	docker compose build

install: ## Install the Composer and npm dependencies.
	$(PHP) composer update --no-interaction $(ARGS)
	$(NODE) npm ci

frontend: ## Build the screens and the picker into packages/core/dist.
	$(NODE) npm run build

frontend-test: ## Lint and test the TypeScript code.
	$(NODE) npm run lint
	$(NODE) npm test

browser-test: ## Test the built screens in Chromium, Firefox and WebKit (run make frontend first).
	docker compose run --rm browser npx playwright test $(ARGS)
	docker compose rm --stop --force site

test: ## Run PHPUnit.
	$(PHP) vendor/bin/phpunit $(ARGS)

s3-test: ## Install and test the S3 package against a small S3 server in Docker.
	docker compose up --detach s3
	$(PHP) sh -c "cd packages/s3 && composer update --no-interaction --no-progress --quiet && vendor/bin/phpunit $(ARGS)"; \
		result=$$?; docker compose rm --stop --force s3; exit $$result

adapters: ## Install and test the framework packages, each on its own, on PHP 8.5 (they need 8.4).
	PHP_VERSION=8.5 docker compose build php
	for name in laravel symfony yii3; do \
		PHP_VERSION=8.5 docker compose run --rm -w /app/packages/$$name php sh -c \
			"composer update --no-interaction --no-progress --quiet && vendor/bin/phpunit" || exit 1; \
	done

example: ## Run the plain PHP example on http://localhost:8111 (password: example).
	docker compose run --rm -w /app/examples/plain-php php composer update --no-interaction --no-progress --quiet
	docker compose up example

zip: frontend ## Pack the plain PHP example with everything it needs into runtime/blockberg-media.zip.
	$(PHP) sh tools/zip.sh

cs-fix: ## Format the PHP files (PSR-12, strict types, file header).
	$(PHP) vendor/bin/php-cs-fixer fix $(ARGS)

cs-check: ## Report PHP files the formatter would change.
	$(PHP) vendor/bin/php-cs-fixer fix --dry-run --diff

shell: ## Open a shell in the PHP container.
	$(PHP) sh

clear: ## Remove the containers.
	docker compose down --remove-orphans
