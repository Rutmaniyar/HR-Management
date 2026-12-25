#!/usr/bin/env bash
# Run on an ARM64 builder or a disposable Docker host with ARM64 emulation.
# Usage: bash tests/container.sh openhr:local
set -euo pipefail

image=${1:?Supply a locally built OpenHR runtime image}
platform=linux/arm64
root=/var/www/html
container=
network=
config=
storage=

fail() {
    echo "Container check failed: $*" >&2
    exit 1
}

# Only use IDs issued to this invocation. Never touch Compose or host volumes.
cleanup() {
    if [[ -n "$container" ]]; then docker rm -fv "$container" >/dev/null || true; fi
    if [[ -n "$network" ]]; then docker network rm "$network" >/dev/null || true; fi
    if [[ -n "$config" ]]; then docker volume rm "$config" >/dev/null || true; fi
    if [[ -n "$storage" ]]; then docker volume rm "$storage" >/dev/null || true; fi
}
trap cleanup EXIT

[[ $(docker image inspect --format '{{.Os}}/{{.Architecture}}' "$image") == "$platform" ]] ||
    fail "expected $platform"
docker image inspect --format 'Image {{.Id}} ({{.Size}} bytes)' "$image"
network=$(docker network create --internal "openhr-test-$$-$RANDOM")
config=$(docker volume create)
storage=$(docker volume create)

start() {
    container=$(docker run --pull=never --platform "$platform" --detach \
        --network "$network" --network-alias app --cap-drop ALL \
        --security-opt no-new-privileges --mount "type=volume,src=$config,dst=$root/config" \
        --mount "type=volume,src=$storage,dst=$root/storage" "$image")
}

wait_healthy() {
    local state
    for ((i=0; i<120; i++)); do
        state=$(docker inspect --format '{{.State.Status}}:{{if .State.Health}}{{.State.Health.Status}}{{end}}' "$container")
        case "$state" in
            running:healthy) return ;;
            running:starting) sleep 1 ;;
            *) fail "unexpected process or health state $state" ;;
        esac
    done
    fail "timed out waiting for Docker health check"
}

start
wait_healthy
[[ -z $(docker port "$container") ]] || fail 'unexpected published port'
[[ $(docker exec "$container" id -u) == 33 ]] || fail 'expected web UID 33'
docker exec --workdir "$root" "$container" sh -ec '
    for tool in composer node npm gcc g++ make git; do
        if command -v "$tool" >/dev/null; then echo "Unexpected runtime tool: $tool"; exit 1; fi
    done
    for path in .git .env tests .github dev-router.php config/database.php config/app.key.php storage/installed.lock; do
        if test -e "$path"; then echo "Unexpected runtime path: $path"; exit 1; fi
    done
    test -f vendor/autoload.php
    test -f public/index.php
    test ! -w public/index.php
    test ! -w public
    test ! -w app
    test ! -w vendor
    printf config > config/container-probe.txt
    printf storage > storage/container-probe.txt
'

# A second container exercises proxy reachability without opening a host port.
docker run --rm -i --pull=never --platform "$platform" --network "$network" \
    --cap-drop ALL --security-opt no-new-privileges --entrypoint php "$image" <<'PHP'
<?php
foreach (['pdo_mysql', 'mbstring', 'fileinfo', 'openssl', 'curl', 'zip'] as $extension) {
    if (!extension_loaded($extension)) {
        throw new RuntimeException("Missing PHP extension $extension");
    }
}
$blocked = [403, 404];
foreach ([
    '/healthz' => [200],
    '/readyz' => [503],
    '/public/assets/css/app.css' => [200],
    '/install/' => [401, 403, 404],
    '/storage/container-probe.txt' => $blocked,
    '/config/container-probe.txt' => $blocked,
    '/vendor/autoload.php' => $blocked,
    '/database/schema.sql' => $blocked,
] as $path => $allowed) {
    $request = curl_init('http://app:8080' . $path);
    curl_setopt_array($request, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HEADER => true]);
    $response = curl_exec($request);
    $status = curl_getinfo($request, CURLINFO_HTTP_CODE);
    if ($response === false || !in_array($status, $allowed, true)) {
        throw new RuntimeException("Unexpected response to $path ($status)");
    }
    if (in_array($path, ['/healthz', '/readyz'], true) && preg_match('/^Set-Cookie:/im', $response)) {
        throw new RuntimeException("Health probe started a session on $path");
    }
}
PHP

docker stop --timeout 15 "$container" >/dev/null
[[ $(docker inspect --format '{{.State.ExitCode}}' "$container") != 137 ]] || fail 'forced shutdown'
docker rm -v "$container" >/dev/null
container=
start
wait_healthy
docker exec --workdir "$root" "$container" sh -ec '
    test "$(cat config/container-probe.txt)" = config
    test "$(cat storage/container-probe.txt)" = storage
'
echo 'ARM64 startup, runtime isolation, HTTP probes, shutdown and replacement persistence passed.'
