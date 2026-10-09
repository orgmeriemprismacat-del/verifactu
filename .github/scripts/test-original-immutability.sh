#!/usr/bin/env bash
set -euo pipefail

guard="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/check-original-immutability.sh"
passed=0
total=0

test_case() (
  local name="$1" expected="$2"
  local tmp temp_root
  temp_root="$(cd "${TMPDIR:-/tmp}" && pwd -P)"
  tmp="$(mktemp -d "$temp_root/sif-original-guard.XXXXXX")"
  cleanup() {
    local resolved
    resolved="$(cd "$tmp" && pwd -P)" || return 1
    case "$resolved" in
      "$temp_root"/sif-original-guard.*) rm -rf -- "$resolved" ;;
      *) echo "ERROR: carpeta temporal fora del perímetre de proves; no s'esborra." >&2; return 1 ;;
    esac
  }
  trap cleanup EXIT
  git -C "$tmp" init -q
  git -C "$tmp" config user.name "Guard Test"
  git -C "$tmp" config user.email "guard-test@example.invalid"
  git -C "$tmp" config core.autocrlf false
  git -C "$tmp" config commit.gpgsign false
  git -C "$tmp" config core.hooksPath "$tmp/no-hooks"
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
    rename_php) git -C "$tmp" mv original/web/unchanged.php original/web/renamed.php ;;
    mode_change) git -C "$tmp" update-index --chmod=+x original/web/unchanged.php ;;
    no_change|diff_failure|partial_diff_failure|invalid_base|invalid_head|missing_args) ;;
    *) echo "Escenari no definit: $name" >&2; exit 2 ;;
  esac
  # Preserve the staged mode change on filesystems that do not track chmod.
  if [[ "$name" != mode_change ]]; then git -C "$tmp" add -A -f; fi
  git -C "$tmp" commit -q --allow-empty -m change
  head="$(git -C "$tmp" rev-parse HEAD)"

  run_guard() (
    cd "$tmp"
    case "$name" in
      invalid_base) base=0000000000000000000000000000000000000000 ;;
      invalid_head) head=0000000000000000000000000000000000000000 ;;
      missing_args) bash "$guard" "$base"; exit $? ;;
      diff_failure|partial_diff_failure)
        GUARD_TEST_REAL_GIT="$(command -v git)"
        GUARD_TEST_FAILURE="$name"
        export GUARD_TEST_REAL_GIT GUARD_TEST_FAILURE
        git() {
          if [[ "$1" == diff ]]; then
            if [[ "$GUARD_TEST_FAILURE" == partial_diff_failure ]]; then
              printf 'A\0original/web/partial.php\0'
            fi
            return 42
          fi
          "$GUARD_TEST_REAL_GIT" "$@"
        }
        export -f git
        ;;
    esac
    bash "$guard" "$base" "$head"
  )

  local actual=0 output
  output="$(run_guard 2>&1)" || actual=$?
  if [[ "$actual" != "$expected" ]]; then
    printf 'FAIL %s (exit %s; esperat %s)\n%s\n' "$name" "$actual" "$expected" "$output" >&2
    exit 1
  fi
  if [[ "$expected" != 0 && "$output" == *'OK:'* ]]; then
    echo "FAIL $name: un error no pot informar OK" >&2
    exit 1
  fi
  if [[ "$name" == diff_failure || "$name" == partial_diff_failure ]]; then
    if [[ "$output" != *"ERROR: no s'han pogut comparar"* || "$output" == *'NOU ORIGINAL:'* ]]; then
      echo "FAIL $name: el diff fallit no es pot tractar com una comparació vàlida" >&2
      exit 1
    fi
  fi
  echo "PASS $name (exit $actual)"
)

bash -n "$guard"
for entry in \
  add_php:0 modify_php:1 delete_php:1 client_secret:1 credentials:1 private_key:1 env:1 external:0 \
  no_change:0 rename_php:1 mode_change:1 diff_failure:2 partial_diff_failure:2 \
  invalid_base:2 invalid_head:2 missing_args:2; do
  total=$((total + 1))
  test_case "${entry%:*}" "${entry#*:}"
  passed=$((passed + 1))
done
echo "RESULTAT: $passed/$total escenaris correctes"
