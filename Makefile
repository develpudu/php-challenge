# Urbano Express API - Docker Management

.PHONY: help build up down restart logs shell test clean

# Default target
help: ## Show this help message
	@echo "Urbano Express API - Docker Commands"
	@echo "===================================="
	@awk 'BEGIN {FS = ":.*?## "} /^[a-zA-Z_-]+:.*?## / {printf "\033[36m%-15s\033[0m %s\n", $$1, $$2}' $(MAKEFILE_LIST)

# Basic Docker operations
build: ## Build the Docker images
	docker-compose build --no-cache

up: ## Start all services
	docker-compose up -d

up-mysql: ## Start services with MySQL
	docker-compose --profile mysql up -d

up-full: ## Start all services including optional ones
	docker-compose --profile mysql --profile redis --profile nginx up -d

down: ## Stop all services
	docker-compose down

restart: ## Restart all services
	docker-compose restart

# Development operations
dev: ## Start development environment
	docker-compose --profile dev up -d

logs: ## Show logs from all services
	docker-compose logs -f

logs-app: ## Show logs from app service only
	docker-compose logs -f app

shell: ## Access app container shell
	docker-compose exec app bash

shell-root: ## Access app container shell as root
	docker-compose exec --user root app bash

# Database operations
migrate: ## Run database migrations
	docker-compose exec app php migrate.php

mysql-shell: ## Access MySQL shell
	docker-compose exec mysql mysql -u root -p urbano_express

# Testing
test: ## Run tests in container
	docker-compose --profile test run --rm test

test-unit: ## Run unit tests only
	docker-compose --profile test run --rm test ./vendor/bin/phpunit tests/Unit --verbose

test-property: ## Run property tests only
	docker-compose --profile test run --rm test ./vendor/bin/phpunit tests/Property --verbose

test-integration: ## Run integration tests only
	docker-compose --profile test run --rm test ./vendor/bin/phpunit tests/Integration --verbose

# Composer operations
composer-install: ## Install PHP dependencies
	docker-compose --profile dev run --rm composer install

composer-update: ## Update PHP dependencies
	docker-compose --profile dev run --rm composer update

composer-dump: ## Dump autoload
	docker-compose --profile dev run --rm composer dump-autoload

# Maintenance
clean: ## Clean up Docker resources
	docker-compose down -v
	docker system prune -f
	docker volume prune -f

clean-all: ## Clean up everything including images
	docker-compose down -v --rmi all
	docker system prune -af
	docker volume prune -f

# Status and monitoring
status: ## Show status of all services
	docker-compose ps

health: ## Check health of services
	docker-compose exec app curl -f http://localhost/health || echo "App health check failed"

# Production operations
prod-up: ## Start production environment
	docker-compose -f docker-compose.yml -f docker-compose.prod.yml up -d

prod-build: ## Build production images
	docker-compose -f docker-compose.yml -f docker-compose.prod.yml build --no-cache

# Backup operations
backup-db: ## Backup SQLite database
	docker-compose exec app cp /var/www/html/data/database.sqlite /var/www/html/data/database.backup.sqlite

backup-mysql: ## Backup MySQL database
	docker-compose exec mysql mysqldump -u root -p urbano_express > backup_$(shell date +%Y%m%d_%H%M%S).sql

# Quick setup
setup: build up migrate ## Quick setup: build, start, and migrate
	@echo "Setup complete! API available at http://localhost:8080"

setup-mysql: build up-mysql migrate ## Quick setup with MySQL
	@echo "Setup with MySQL complete! API available at http://localhost:8080"