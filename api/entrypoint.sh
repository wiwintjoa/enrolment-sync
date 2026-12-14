#!/bin/sh
# Container entrypoint: install PHP dependencies on first run, create the schema
# (idempotent) once the database is reachable, then exec the service command.
set -e

if [ ! -d vendor ]; then
    composer install --no-interaction --prefer-dist
fi

# Wait briefly for Postgres, then ensure the schema exists so `docker compose up`
# is sufficient to run the whole application.
i=0
until php -r 'new PDO("pgsql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT").";dbname=".getenv("DB_NAME"), getenv("DB_USER"), getenv("DB_PASSWORD"));' 2>/dev/null; do
    i=$((i + 1))
    if [ "$i" -gt 30 ]; then
        echo "database not reachable; starting anyway" >&2
        break
    fi
    sleep 1
done

php bin/sync create-schema || true

exec "$@"
