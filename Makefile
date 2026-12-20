COMPOSE := docker compose
PHP := $(COMPOSE) exec -T php

.DEFAULT_GOAL := help

help: ## Show available targets
	@grep -hE '^[a-zA-Z0-9_.-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN{FS=":.*?## "}{printf "  \033[36m%-10s\033[0m %s\n",$$1,$$2}'

up: ## Start PostgreSQL + PHP (PHP_VERSION=8.2 picks another PHP)
	$(COMPOSE) up -d --build

down: ## Stop and remove containers
	$(COMPOSE) down

install: ## composer install inside the container
	$(PHP) composer install

update: ## composer update inside the container
	$(PHP) composer update

lowest: ## Install the lowest allowed dependencies
	$(PHP) composer update --prefer-lowest --with-all-dependencies

test: ## Run all tests, PostgreSQL included
	$(PHP) composer test

lint: ## Fix code style with Pint
	$(PHP) composer lint

analyse: ## Run PHPStan
	$(PHP) composer analyse

check: ## Gate before a commit or tag: validate, audit, Pint, PHPStan, tests
	$(PHP) composer check

sh: ## Open a shell in the PHP container
	$(COMPOSE) exec php bash

.PHONY: help up down install update lowest test lint analyse check sh
