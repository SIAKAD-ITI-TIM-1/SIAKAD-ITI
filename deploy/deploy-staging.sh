#!/usr/bin/env bash
set -euo pipefail

ENVIRONMENT_DIR="${ENVIRONMENT_DIR:-/srv/siakad-staging}"
IMAGE="${IMAGE:-ghcr.io/siakad-iti-tim-1/siakad-iti}"
PORT="${PORT:-30001}"
TIMEOUT="${TIMEOUT:-120}"
ENVIRONMENT_NAME="${ENVIRONMENT_NAME:-staging}"

BASE_URL="http://127.0.0.1:${PORT}"

die() { echo "$*" >&2; exit 1; }

usage() {
  cat >&2 <<'TEXT'
usage: deploy-staging.sh <commit-sha>
       deploy-staging.sh --check
TEXT
  exit 2
}

[ "$#" -eq 1 ] || usage
TARGET="$1"

cd "$ENVIRONMENT_DIR" 2>/dev/null || die "no such directory: $ENVIRONMENT_DIR"
[ -f compose.yaml ] || die "compose.yaml not found in $ENVIRONMENT_DIR"
[ -f .env ] || die ".env not found in $ENVIRONMENT_DIR"

current_tag() { sed -n 's/^IMAGE_TAG=//p' .env | tail -n 1; }

set_tag() {
  if grep -q '^IMAGE_TAG=' .env; then
    sed -i "s|^IMAGE_TAG=.*|IMAGE_TAG=$1|" .env
  else
    printf '\nIMAGE_TAG=%s\n' "$1" >> .env
  fi
}

wait_for_up() {
  local deadline=$(( $(date +%s) + TIMEOUT ))

  while [ "$(date +%s)" -lt "$deadline" ]; do
    if curl -fsS --max-time 3 "$BASE_URL/up" > /dev/null 2>&1; then
      return 0
    fi
    sleep 2
  done

  return 1
}

verify() {
  local expected="$1" failed=0 reported code path

  if ! curl -fsS --max-time 5 "$BASE_URL/up" > /dev/null; then
    echo "  /up did not answer 200"
    failed=1
  fi

  reported="$(curl -fsS --max-time 5 "$BASE_URL/version" | jq -r '.data.commit // "null"')"
  if [ "$reported" != "$expected" ]; then
    echo "  /version reports $reported, expected $expected"
    failed=1
  fi

  for path in /api/v1/krs /api/v1/students; do
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 5 "$BASE_URL$path")"
    if [ "$code" != "401" ]; then
      echo "  $path answered $code, expected 401"
      failed=1
    fi
  done

  return "$failed"
}

if [ "$TARGET" = "--check" ]; then
  echo "directory     : $ENVIRONMENT_DIR"
  echo "image tag now : $(current_tag)"
  echo "port          : $PORT"
  docker compose config > /dev/null && echo "compose       : valid"
  if curl -fsS --max-time 5 "$BASE_URL/up" > /dev/null; then
    echo "live          : up"
    echo "live commit   : $(curl -fsS --max-time 5 "$BASE_URL/version" | jq -r '.data.commit // "null"')"
  else
    echo "live          : down"
  fi
  exit 0
fi

[[ "$TARGET" =~ ^[0-9a-f]{40}$ ]] || die "not a full commit sha: $TARGET"

previous="$(current_tag)"
next="${ENVIRONMENT_NAME}-${TARGET}"

if [ "$previous" = "$next" ]; then
  echo "$next is already the configured tag, nothing to do"
  exit 0
fi

echo "== deploy $next (previous $previous) =="

IMAGE_TAG="$next" docker compose pull --quiet \
  || die "cannot pull $IMAGE:$next, nothing was changed"

set_tag "$next"
docker compose up -d

if wait_for_up \
  && docker compose exec -T app php artisan migrate --force \
  && docker compose exec -T app php artisan optimize \
  && verify "$TARGET"; then
  echo "== deployed $next =="
  exit 0
fi

echo "== $next did not pass, returning to $previous =="
echo "   migrations already applied are not undone by this rollback"
set_tag "$previous"
docker compose pull --quiet || true
docker compose up -d || true

if wait_for_up; then
  echo "$previous answers again"
else
  echo "$previous does not answer either, staging needs a hand"
fi

exit 1
