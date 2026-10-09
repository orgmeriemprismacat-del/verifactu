#!/usr/bin/env bash
set -euo pipefail

# Permet afegir nous fitxers mentre es completa original/.
# Prohibeix canviar, esborrar o substituir qualsevol fitxer que ja existia al commit base.
if [[ $# -ne 2 ]]; then
  echo "Ús: $0 <base-commit> <head-commit>" >&2
  exit 2
fi

base="$1"
head="$2"
for commit in "$base" "$head"; do
  if ! git cat-file -e "${commit}^{commit}" 2>/dev/null; then
    echo "ERROR: commit no disponible: $commit" >&2
    exit 2
  fi
done

blocked=0
added=0
while IFS= read -r -d '' status && IFS= read -r -d '' path; do
  case "$status" in
    A)
      echo "NOU ORIGINAL: $path (requereix revisió de procedència i secrets)"
      added=$((added + 1))
      ;;
    *)
      echo "BLOQUEJAT ($status): $path" >&2
      blocked=$((blocked + 1))
      ;;
  esac
done < <(git diff --name-status -z --no-renames "$base" "$head" -- 'original/')

if (( blocked > 0 )); then
  echo "ERROR: $blocked fitxer(s) d'original/ modificats, eliminats o substituïts." >&2
  exit 1
fi

echo "OK: cap original preexistent alterat; $added fitxer(s) nous."
