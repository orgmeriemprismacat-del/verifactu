#!/usr/bin/env bash
set -euo pipefail

guard="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/check-original-immutability.sh"
passed=0
total=0

test_case() (
  local name="$1" expected="$2"
  local tmp
  tmp="$(mktemp -d)"
  trap 'rm -rf "$tmp"' EXIT
  git -C "$tmp" init -q
  git -C "$tmp" config user.name "Guard Test"
  git -C "$tmp" config user.email "guard-test@example.invalid"
  mkdir -p "$tmp/original/web"
  printf '<?php // original\n' > "$tmp/original/web/unchanged.php"
  git -C "$tmp" add -A
  git -C "$tmp" commit -q -m baseline
  local base head
  base="$(git -C "$tmp" rev-parse HEAD)"
  case "$name" in
    add_php) printf '<?php // nou\n' > "$tmp/original/web/new.php" ;;
    modify_php) printf '<?php // modificat\n' > "$tmp/original/web/unchanged.php" ;;
    delete_php) rm "$tmp/original/web/unchanged.php" ;;
    client_secret) printf '{}\n' > "$tmp/original/web/client_secret_fake.json" ;;
    credentials) printf '{}\n' > "$tmp/original/web/CREDENTIALS.json" ;;
    private_key) printf 'dummy\n' > "$tmp/original/web/fake.pem" ;;
    env) printf 'dummy\n' > "$tmp/original/web/.env" ;;
    external) printf 'cap canvi d original\n' > "$tmp/README.md" ;;
    *) echo "Escenari no definit: $name" >&2; exit 2 ;;
  esac
  git -C "$tmp" add -A -f
  git -C "$tmp" commit -q -m change
  head="$(git -C "$tmp" rev-parse HEAD)"
  if (cd "$tmp" && bash "$guard" "$base" "$head" >/dev/null 2>&1); then
    actual="allow"
  else
    actual="deny"
  fi
  if [[ "$actual" == "$expected" ]]; then
    echo "PASS $name ($actual)"
  else
    echo "FAIL $name ($actual; esperat $expected)" >&2
    exit 1
  fi
)

bash -n "$guard"
for entry in   add_php:allow   modify_php:deny   delete_php:deny   client_secret:deny   credentials:deny   private_key:deny   env:deny   external:allow; do
  total=$((total + 1))
  test_case "${entry%:*}" "${entry#*:}"
  passed=$((passed + 1))
done
echo "RESULTAT: $passed/$total escenaris correctes"
