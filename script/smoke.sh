#!/bin/sh
# Runs the production image on PostgreSQL and on SQLite, and files invoices in both.
# Usage: script/smoke.sh   (needs Docker and an image tagged clearance:local)
set -eu
run=smoke-$$
cleanup() {
    docker rm -f "$run-pg" "$run-on-pg" "$run-on-sqlite" > /dev/null 2>&1 || true
    docker network rm "$run" > /dev/null 2>&1 || true
}
trap cleanup EXIT

if docker run --rm clearance:local > /dev/null 2>&1; then
    echo "FAIL the image started without its settings"; exit 1
fi

# Render starts containers without extra privileges, so the image has to run without them.
unprivileged="--cap-drop ALL --security-opt no-new-privileges"

docker network create "$run" > /dev/null
docker run -d --name "$run-pg" --network "$run" -e POSTGRES_PASSWORD=smoke postgres:18.6-bookworm > /dev/null
for _ in $(seq 40); do docker exec "$run-pg" pg_isready -h 127.0.0.1 -U postgres > /dev/null 2>&1 && break; sleep 1; done

docker run -d --name "$run-on-pg" $unprivileged --network "$run" -e APP_SECRET=smoke -e API_TOKEN=smoke-token \
    -e "DATABASE_URL=postgresql://postgres:smoke@$run-pg:5432/postgres?serverVersion=18&charset=utf8" clearance:local > /dev/null
docker run -d --name "$run-on-sqlite" $unprivileged --memory 512m -e APP_SECRET=smoke -e API_TOKEN=smoke-token -e PUBLIC_DEMO=1 \
    -e DATABASE_URL=sqlite:////app/var/data/demo.db clearance:local > /dev/null

failed=0
for name in on-pg on-sqlite; do
    echo "== $name"
    docker exec "$run-$name" php script/smoke.php http://127.0.0.1:8080 smoke-token || { failed=1; docker logs "$run-$name" 2>&1 | tail -n 40; }
done
exit $failed
