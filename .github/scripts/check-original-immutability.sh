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

# Una substitució de procés no propaga l'error de git diff al bucle lector.
# Primer cal obtenir el diff complet i comprovar-ne la sortida: un error Git
# no equival a un diff buit ni pot autoritzar el canvi.
if ! diff_file="$(mktemp)"; then
  echo "ERROR: no s'ha pogut preparar la comparació d'original/." >&2
  exit 2
fi
trap 'rm -f -- "$diff_file"' EXIT
if ! git diff --no-ext-diff --name-status -z --no-renames "$base" "$head" -- 'original/' > "$diff_file"; then
  echo "ERROR: no s'han pogut comparar els originals; resultat no verificat." >&2
  exit 2
fi

blocked=0
added=0
while IFS= read -r -d '' status && IFS= read -r -d '' path; do
  case "$status" in
    A)
      # Control només per nom/ruta, no és un escaneig del contingut ni de l'historial.
      # Evita que un git add -f ignori els patrons .gitignore per a secrets evidents.
      case "${path,,}" in
        */client_secret*.json|*/credentials*.json|*/service-account*.json|*/service_account*.json|*/oauth*secret*.json|*/.env|*/.env.*|*.p12|*.pfx|*.pem|*.key)
          echo "BLOQUEJAT: alta de fitxer amb nom potencialment sensible a original/ (no mostrar contingut)" >&2
          blocked=$((blocked + 1))
          ;;
        *)
          echo "NOU ORIGINAL: $path (requereix revisió de procedència i secrets)"
          added=$((added + 1))
          ;;
      esac
      ;;
    *)
      echo "BLOQUEJAT ($status): $path" >&2
      blocked=$((blocked + 1))
      ;;
  esac
done < "$diff_file"

if (( blocked > 0 )); then
  echo "ERROR: $blocked canvi(s) prohibits a original/ (modificació, eliminació o alta amb nom sensible)." >&2
  exit 1
fi

echo "OK: cap original preexistent alterat; $added fitxer(s) nous."
