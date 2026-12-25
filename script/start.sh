#!/bin/sh
# Starts the worker and the web server. Used by the production image.
set -eu

: "${APP_SECRET:?Set APP_SECRET to a long random value}"
: "${DATABASE_URL:?Set DATABASE_URL}"
# With no real authority configured, use the fake one inside this container,
# behind a key that nobody outside knows.
if [ -z "${AUTHORITY_URL:-}" ]; then
    export AUTHORITY_URL="http://127.0.0.1:$PORT/fake-authority"
    AUTHORITY_KEY="$(php -r 'echo bin2hex(random_bytes(24));')"
    export AUTHORITY_KEY
fi
: "${AUTHORITY_KEY:?Set AUTHORITY_KEY for the authority at AUTHORITY_URL}"

case "$DATABASE_URL" in
    # SQLite is for the throwaway demo only: the migrations are written for PostgreSQL.
    sqlite:*) php bin/console doctrine:schema:update --force --quiet ;;
    *) php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration ;;
esac

# The worker restarts regularly to keep memory low. It may be killed at any moment:
# whatever it was doing is recovered by the next status check.
(while true; do
    php bin/console messenger:consume async scheduler_default --time-limit=900 --memory-limit=128M || true
    sleep 1
done) &

export SERVER_NAME=":$PORT"
exec frankenphp run --config /etc/frankenphp/Caddyfile
