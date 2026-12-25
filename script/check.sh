#!/bin/sh
# Runs every check at once: tests, static analysis and code style.
# Usage: docker compose exec app script/check.sh
export APP_ENV=test
php bin/console doctrine:database:create --if-not-exists --quiet
php bin/console doctrine:migrations:migrate --no-interaction --quiet || exit 1
APP_ENV=dev php bin/console cache:warmup --quiet || exit 1

vendor/bin/phpunit --no-progress > var/test.log 2>&1 & tests=$!
vendor/bin/phpstan analyse --no-progress --memory-limit=768M > var/analyse.log 2>&1 & analyse=$!
vendor/bin/php-cs-fixer fix --dry-run --diff > var/style.log 2>&1 & style=$!

failed=0
wait $tests || { failed=1; cat var/test.log; }
wait $analyse || { failed=1; cat var/analyse.log; }
wait $style || { failed=1; cat var/style.log; }
[ $failed -eq 0 ] && tail -n 3 var/test.log && echo "Tests, analysis and style passed."
exit $failed
