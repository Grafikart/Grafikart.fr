.PHONY: help deploy sync install dev debug dump dumpimport dbupgrade seed format typescript twitch provision lint
.DEFAULT_GOAL := help

domain := "grafikart.fr"
server := "grafikart"

help: ## Affiche cette aide
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-30s\033[0m %s\n", $$1, $$2}'

deploy: ## Déploie une nouvelle version du site
	ssh -A $(server) 'cd $(domain) && git pull origin main && php artisan down --retry=60 --refresh=15 && make install && php artisan up'

sync: ## Récupère les données depuis le serveur
	rsync -avz --ignore-existing --progress --exclude=avatars grafikart:/home/grafikart/grafikart.fr/public/uploads/ ./public/uploads/

install: vendor/autoload.php public/build/manifest.json ## Installe les différentes dépendances
	php artisan migrate --force
	php artisan cache:clear
	php artisan config:cache
	php artisan optimize
	sudo systemctl reload frankenphp.service
	systemctl --user restart queue.service

dev: node_modules/time ## Lance le serveur de développement
	tmux kill-session -t dev 2>/dev/null || true
	tmux new-session -d -s dev
	tmux send-keys -t dev 'docker compose up' Enter
	tmux split-window -h -t dev
	tmux send-keys -t dev 'bun run dev' Enter
	tmux split-window -v -t dev
	tmux send-keys -t dev 'frankenphp run' Enter
	tmux attach -t dev

debug:
	php -dxdebug.mode=debug -dxdebug.client_port=9003 -dxdebug.client_host=127.0.0.1 artisan serve

dump: var/dump ## Génère un dump SQL
	docker compose exec db sh -c 'PGPASSWORD="grafikart" pg_dump grafikart -U grafikart > /var/www/var/dump/dump.sql'

dumpimport: ## Import un dump SQL
	docker compose exec db sh -c 'pg_restore -c -d grafikart -U grafikart /var/dump'
	php artisan app:anonymize

dbupgrade: ## Migrate the database from the old site to the new
	php artisan migrate
	php artisan db:seed --class=DatabaseImporterSeeder

seed: vendor/autoload.php ## Génère des données dans la base de données (docker compose up doit être lancé)
	php artisan migrate:fresh --seed

format: ## Analyse le code
	bun run check
	bun run format
	./vendor/bin/pint

lint: ## Lint le code
	./vendor/bin/phpstan analyse --memory-limit=2G

typescript: ## Génère les types TypeScript
	php artisan typescript:transform
	sed -i 's/ | Array<any>//g' resources/js/types/generated.d.ts

twitch:
	twitch event trigger stream.online -F http://localhost:8000/twitch/webhook -s testsecret

# -----------------------------------
# Déploiement
# -----------------------------------
provision: ## Configure la machine distante
	ansible-playbook --vault-password-file ../.vault_pass -i tools/ansible/hosts.yml tools/ansible/install.yml

# -----------------------------------
# Dépendances
# -----------------------------------
vendor/autoload.php: composer.lock
	composer install --optimize-autoloader
	touch vendor/autoload.php

node_modules/time: bun.lock
	bun install
	touch node_modules/time

bun.lock:
	bun install

public/build: node_modules/time
	php artisan route:clear
	php artisan wayfinder:generate --with-form
	bun run build

public/build/manifest.json: package.json
	bun install
	php artisan wayfinder:generate --with-form
	bun run build
