.DEFAULT_GOAL := help

PHP ?= php
DOCKER ?= 0
DOCKER_SERVICE ?= currency
DOCKER_COMPOSE ?= $(shell command -v docker-compose >/dev/null 2>&1 && echo docker-compose || echo "docker compose")
MIGRATE_SCRIPT := bin/migrate.php

ifeq ($(DOCKER),1)
RUN_PHP := $(DOCKER_COMPOSE) exec -T $(DOCKER_SERVICE) $(PHP)
RUN_COMPOSER := $(DOCKER_COMPOSE) exec -T $(DOCKER_SERVICE) composer
else
RUN_PHP := $(PHP)
RUN_COMPOSER := composer
endif

STEPS ?= 1
ALL ?= 0
MIGRATION_NAME := $(or $(NAME),$(name))

ifeq ($(ALL),1)
ROLLBACK_FLAGS := --all
else
ROLLBACK_FLAGS := --steps=$(STEPS)
endif

.PHONY: help install migrate migrate-up migrate-down rollback migrate-status migrate-fresh migrate-create \
	docker-install docker-migrate docker-migrate-up docker-migrate-down docker-rollback docker-migrate-status docker-migrate-fresh docker-migrate-create

help: ## Show available migration commands
	@echo "Usage: make <target> [DOCKER=1]"
	@echo ""
	@echo "Local / generic targets (pass DOCKER=1 to run inside '$(DOCKER_SERVICE)' container):"
	@grep -E '^[a-zA-Z0-9_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  %-22s %s\n", $$1, $$2}'

install: ## Install PHP dependencies via Composer
	$(RUN_COMPOSER) install

migrate: ## Run all pending database migrations
	$(RUN_PHP) $(MIGRATE_SCRIPT) migrate

migrate-up: migrate ## Alias for migrate

migrate-down: ## Roll back migrations (use STEPS=N or ALL=1)
	$(RUN_PHP) $(MIGRATE_SCRIPT) rollback $(ROLLBACK_FLAGS)

rollback: migrate-down ## Alias for migrate-down

migrate-status: ## Show status of all migrations
	$(RUN_PHP) $(MIGRATE_SCRIPT) status

migrate-fresh: ## Roll back all migrations and re-run them
	$(RUN_PHP) $(MIGRATE_SCRIPT) fresh

migrate-create: ## Create a new migration file (usage: make migrate-create NAME=migration_name)
	@if [ -z "$(MIGRATION_NAME)" ]; then \
		echo "Error: migration name is required. Example: make migrate-create NAME=add_users_index"; \
		exit 1; \
	fi
	$(RUN_PHP) $(MIGRATE_SCRIPT) create "$(MIGRATION_NAME)"

docker-install: ## Install Composer dependencies inside Docker container
	$(MAKE) DOCKER=1 install

docker-migrate: ## Run all pending migrations inside Docker container
	$(MAKE) DOCKER=1 migrate

docker-migrate-up: docker-migrate ## Alias for docker-migrate

docker-migrate-down: ## Roll back migrations inside Docker container (STEPS=N or ALL=1)
	$(MAKE) DOCKER=1 migrate-down STEPS=$(STEPS) ALL=$(ALL)

docker-rollback: docker-migrate-down ## Alias for docker-migrate-down

docker-migrate-status: ## Show migration status inside Docker container
	$(MAKE) DOCKER=1 migrate-status

docker-migrate-fresh: ## Roll back all migrations and re-run inside Docker container
	$(MAKE) DOCKER=1 migrate-fresh

docker-migrate-create: ## Create a new migration file inside Docker container (NAME=...)
	$(MAKE) DOCKER=1 migrate-create NAME="$(MIGRATION_NAME)"
