#!/usr/bin/env bash
# Simple preview deploy of the current checkout (including uncommitted files)
# to /opt/hcds on the shared PNB host. Usage: scripts/production/deploy.sh
set -euo pipefail
cd "$(dirname "$0")/../.."

ssh_opts=(-o BatchMode=yes -o StrictHostKeyChecking=yes -o ConnectTimeout=10)
host=pnb-production
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

git ls-files -co --exclude-standard -z \
  | grep -zv -E '^(docs/|archive/|tests/|node_modules/|vendor/|\.env)' > "$work/files"
COPYFILE_DISABLE=1 tar --no-mac-metadata --no-xattrs --null -T "$work/files" -czf "$work/hcds.tgz"
id=$(shasum -a 256 "$work/hcds.tgz" | cut -c1-16)
echo "Release $id"

scp "${ssh_opts[@]}" -q "$work/hcds.tgz" "$host:/tmp/hcds-$id.tgz"
ssh "${ssh_opts[@]}" "$host" bash -s -- "$id" <<'REMOTE'
set -euo pipefail
id=$1
root=/opt/hcds
exec 9>"$root/.deploy.lock"; flock 9
mkdir -p "$root/releases/$id"
tar -xzf "/tmp/hcds-$id.tgz" -C "$root/releases/$id"
rm -f "/tmp/hcds-$id.tgz"
docker build -q -f "$root/releases/$id/docker/frankenphp/Dockerfile.production" \
  -t "hcds-frankenphp:$id" "$root/releases/$id" >/dev/null
export HCDS_APP_IMAGE="hcds-frankenphp:$id"
compose() {
  docker compose --project-name hcds-production --env-file "$root/.env.production" \
    -f "$root/releases/$id/docker-compose.production.yml" "$@"
}
compose up -d --wait app
compose up -d tunnel
curl --fail --silent --show-error --max-time 10 -o /dev/null http://127.0.0.1:18090/
[ -f "$root/current-release" ] && cp "$root/current-release" "$root/previous-release"
echo "$id" > "$root/current-release"
for _ in $(seq 1 30); do
  url=$(compose logs tunnel 2>&1 | grep -oE 'https://[a-z0-9-]+\.trycloudflare\.com' | tail -1 || true)
  [ -n "$url" ] && break; sleep 2
done
echo "Public URL: ${url:-not found, check: docker logs hcds-production-tunnel-1}"
REMOTE
