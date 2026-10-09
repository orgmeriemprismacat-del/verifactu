# Política de preservació del codi original — 2026-10-09

**Estat:** control preventiu en PR; no equival a protecció obligatòria de branca fins que els checks funcionin i s'imposi una regla efectiva de fusió.

## Decisió

- `original/` conté les fonts històriques proporcionades per la responsable: `web/`, `intranet/`, `intranet-alumne/` i `intranet-tutor/`.
- Els fitxers **ja presents** a `original/` no es poden modificar, reanomenar, substituir ni esborrar. La seva ruta i el seu blob SHA són referències històriques.
- Com que la responsable encara està completant `original/`, **de manera provisional només es permeten fitxers nous**. No s'han de barrejar originals amb codi desenvolupat.
- Tota incorporació nova requereix identificar procedència, data, aplicació, comprovar secrets/dades personals i enregistrar la referència del commit. Que el control admeti una alta nova **no acredita** que el contingut sigui segur o immutable en la seva versió definitiva.
- Un cop rebuda la confirmació de finalització de la càrrega, cal **bloquejar també les altes**, fixar un manifest exhaustiu de blobs i SHA de l'arbre i aplicar protecció efectiva a `main`.
- Cap fitxer `original/**` s'ha de copiar a `web/`, `intranet/` o portals sense comparar-lo funcionalment amb `codi-drive/` i acreditar totes les dependències.
- `sif/` no es duplica, no es reconstrueix ni es reubica.

## Implementació inicial

- Script: `/.github/scripts/check-original-immutability.sh <base-commit> <head-commit>`.
- Workflow: `/.github/workflows/original-immutability.yml` per PR i push a `main` que afectin `original/` o el control.
- Es comparen els canvis Git confirmats entre dos commits. Les altes `A` són provisionals; `M`, `D`, `T` i altres canvis sobre fitxers preexistents provoquen fallada.
- `--no-renames` impedeix que un canvi de nom s'oculti com a alta: la ruta antiga apareix com a eliminació i es rebutja.
- La validació és preventiva, no pot impedir un push directe a una branca sense protecció, ni escaneja secrets, ni certifica l'origen dels fitxers.

## Bloquejos i verificació

A 2026-10-09 `main` indica `protected=false`. La consulta de rulesets retorna una limitació de pla i l'endpoint de branch protection no és accessible per la integració. Les GitHub Actions no es consideren operatives; **no atribuir enforcement efectiu al workflow** fins a una execució verificable i una política de fusió.

La prova local sintètica del script cobreix: alta nova (permesa), modificació d'un original (rebutjada) i canvi aliè a `original/` (permès). També s'ha validat sintàcticament el YAML. No substitueix proves reals de GitHub, escaneig de secrets ni revisió de PR.

## Referències

- Pla canònic: [pla de reorganització](../02-planificacio/pla-reorganitzacio-repositori-2026-10-08.md).
- [Inventari de la fase i riscos](../03-inventaris/baseline-proteccio-original-2026-10-09.md).
