#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../../.." && pwd)"
src="$root/documentacio/04-casos-us/UC-023/uml"
out="${1:-$root/documentacio/05-proves-i-evidencies/UC-023/plantuml-render-local}"
mkdir -p "$out"
if command -v plantuml >/dev/null 2>&1; then
  cmd=(plantuml)
elif [[ -n "${PLANTUML_JAR:-}" && -f "$PLANTUML_JAR" ]] && command -v java >/dev/null 2>&1; then
  cmd=(java -Djava.awt.headless=true -jar "$PLANTUML_JAR")
else
  echo "BLOQUEJAT: motor PlantUML local no disponible; no enviar UML privat a servidors publics" >&2
  exit 127
fi
{ echo "UC-023 - PlantUML local, cap xarxa/BD/Redsys"; date -u +%FT%TZ; "${cmd[@]}" -version | head -1; git -C "$root" rev-parse HEAD; } >"$out/manifest.txt"
n=0
while IFS= read -r -d '' source; do
  relative="${source#"$src"/}"
  dest="$out/$(dirname "$relative")"
  mkdir -p "$dest"
  "${cmd[@]}" -checkonly "$source"
  "${cmd[@]}" -tsvg -o "$dest" "$source"
  svg="$dest/$(basename "${source%.puml}").svg"
  test -s "$svg" || { echo "FAIL: manca SVG $relative" >&2; exit 1; }
  sha256sum "$source" "$svg" >> "$out/manifest.txt"
  echo "PASS: $relative" >> "$out/manifest.txt"
  n=$((n+1))
done < <(find "$src" -type f -name '*.puml' -print0 | sort -z)
echo "RENDER COMPLET: $n SVG; cal revisio visual" | tee -a "$out/manifest.txt"
