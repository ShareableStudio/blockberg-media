# This file is part of Blockberg Media.
#
# @copyright 2026 Shareable.Studio
# @author    Yang <yang@shareable.studio>
# @license   MIT (see LICENSE)

# Another PHP version: make build PHP_VERSION=8.5, then make test PHP_VERSION=8.5
export PHP_VERSION ?= 8.2
export COMPOSE_PROJECT_NAME = blockberg-media
ifneq ($(shell uname), Darwin)
    export UID = $(shell id -u)
    export GID = $(shell id -g)
endif

PHP := docker compose run --rm php
# Flags go in ARGS: make test ARGS="--filter Upload"
ARGS ?=

.DEFAULT_GOAL := help
.PHONY: help build install test cs-fix cs-check shell clear

help: ## List the targets.
	@grep -hE "^[a-z-]+:.*##" $(MAKEFILE_LIST) | sed -E "s/:.*## /\t/" | expand -t 14

build: ## Build the PHP image.
	docker compose build

install: ## Install the Composer dependencies.
	$(PHP) composer update --no-interaction $(ARGS)

test: ## Run PHPUnit.
	$(PHP) vendor/bin/phpunit $(ARGS)

cs-fix: ## Format the PHP files (PSR-12, strict types, file header).
	$(PHP) vendor/bin/php-cs-fixer fix $(ARGS)

cs-check: ## Report PHP files the formatter would change.
	$(PHP) vendor/bin/php-cs-fixer fix --dry-run --diff

shell: ## Open a shell in the PHP container.
	$(PHP) sh

clear: ## Remove the containers.
	docker compose down --remove-orphans
