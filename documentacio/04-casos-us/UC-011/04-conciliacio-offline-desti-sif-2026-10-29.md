# UC-011 — Conciliació offline GESTIO ↔ SIF (29/10/2026)

## Objectiu

Afegir un **segon filtre read-only** després de l'inventari de gestio.factures / gestio.facts_rels del cas UC-011. El filtre compara la identitat del document llegat amb el destí físic SIF, el claim històric i la relació d'origen. Aquesta comparació **no habilita mai importar** i no substitueix el motor canònic `HistoricalInvoiceMigrationService`.

**Baseline funcional:** main `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`; candidata de seguretat UC-011 [#870](https://github.com/orgmeriemprismacat-del/verifactu/pull/870). La preparació de les quatre bases és [#1405](https://github.com/orgmeriemprismacat-del/verifactu/pull/1405) i [#1410](https://github.com/orgmeriemprismacat-del/verifactu/pull/1410). No es pressuposa que un dump del dia 13/10 ni un informe del 29/10 representi l'estat viu del servidor. Cap SQL de dades reals inclòs.

## Entrada protegida

CLI només per a ús privat, amb un fitxer JSON d'objecte que conté exactament les quatre **col·leccions** següents (poden ser buides, però no omeses):

- `legacy`: files de `gestio.factures` amb `id,num,tipus,any,ordre` (i altres camps ignorats).
- `sif`: files de `sif.factura` amb `UUID_FACTURA,IDEMPOTENCY_KEY,NUM_VISIBLE,TIPUS_SERIE,ANY_FACT,NUM_SEQ,ESTAT_FACTURA,ESTAT_AEAT,SOURCE_CHANNEL`.
- `claims`: `historical_invoice_legacy_coverage` (`SOURCE_TYPE,SOURCE_ID,UUID_FACTURA,IDEMPOTENCY_KEY`).
- `relations`: `sif.fact_rels` (`SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,UUID_FACTURA`).

No crear un vincle fictici per les factures amb número coincident. **Usar el mateix tall coherent/consistent de dades en les quatre extraccions**, amb control de procedència. Sense claim o sense relació canònica, `REVIEW_ONLY`. L'anterior inventari `HistoricalInvoiceLegacyBatchIndex` continua fent control de factures i de `gestio.facts_rels` i s'ha d'executar també. `E_FACT` no és la data de cobrament.

Exemple de comanda, amb JSON **fora de qualsevol DocumentRoot i fora de GitHub**:

```sh
php sif/scripts/preview-uc011-target-reconciliation.php /private/uc011-target.json
php sif/tests/run-uc011-target-reconciliation-no-db.php
```

La sortida conté només IDs tècnics i codis de classificació; no retorna noms, NIF, imports, UUID ni documents. `ready_for_import=false`, `fully_reconciled=false` i `eligible_for_import=false` per totes les files, fins i tot si claim i origen coincideixen.

## Semàfor i flux de l'històric

```mermaid
flowchart TD
  A[Gestio.factures i gestio.facts_rels] --> B[BatchIndex: estat, identitat, grup i origen]
  B --> C{Línia font revisable?}
  C -->|No| D[REVIEW_ONLY: corregir font o evidència]
  C -->|Sí| E[TargetReconciliationIndex: SIF, claim, relació]
  E --> F{Coincidència tècnica?}
  F -->|No o discrepància| D
  F -->|Sí| G[LINKED_REQUIRES_MATERIAL_REVIEW]
  G --> H[Comprovació fiscal i documental privada]
  H --> I{Autorització expressa i preflight MySQL?}
  I -->|No| D
  I -->|Sí| J[Importació UC-011 canònica, no retroactiva AEAT]
```

**Els estats no són fiscalment equivalents.** Especialment: `NOT_PRESENT_IN_SIF_DOCUMENT_REVIEW` no significa que es pugui emetre una factura nova; `LINKED_REQUIRES_MATERIAL_REVIEW` no acredita que la factura original sigui idèntica; `SIF_NONHISTORICAL_NUMBER_COLLISION` bloqueja reutilitzacions. Les sèries R continuen requerint procedència/rectificació revisada i no s'autoritzen amb aquest filtre.

## Criteris de comprovació i límits

- Límits de `num_seq` `1..2147483647` abans de qualsevol conversió numèrica, comparació de sèrie/any/número amb les columnes de cada costat.
- Detecció de duplicats en origen i destí, de claim divergent, relació `HISTORIC_WEB_FACTURES/HISTORIC_LINK` absent o d'UUID diferent.
- Nombres SIF sense origen al lot: recomptes `sif_only_rows`, no backfill o esborrat.
- Proves **locals sintètiques**, no MySQL real ni proves de concurrència/ledger. No contrast de bytes PDF, dades fiscals, imports, pagaments o permisos.
- PR #737 encara conté gates/custòdia/reconciliació material pendents. Els resultats de #1410 (499/18/13 al seu snapshot) són antecedent, no mètrica recomputada amb aquesta eina.
- Cap schema nou, flag, SQL aplicat, AEAT, Redsys, HTTP, importació real, merge ni desplegament.

**Estat:** DOCUMENTAT i IMPLEMENTAT en branca; PROVAT localment amb 19 casos sintètics per al reconciliador i un preview CLI; **NO VALIDAT** en MySQL/entorn ni integrat a main. Sense nova decisió fiscal ni aprovació d'importació.

## Adaptador operatiu d'exports CSV (additiu, sense SQL d'escriptura)

S'han afegit quatre consultes de diagnòstic **SELECT-only**, una per cada CSV, a `gestio/database/diagnostics/2026_10_29_uc011_legacy_csv_readonly.sql` i als tres `sif/database/diagnostics/2026_10_29_uc011_sif_*_csv_readonly.sql`. Només exporten els camps tècnics imprescindibles. La taula de claims ha d'existir i tenir ledger compatible; si no, la consulta fallarà i **no s'ha de simular un CSV buit**.

Exemple de construcció d'un lot privat (CSV UTF-8 amb capçalera, extrets d'un tall coherent; fora del repositori i de qualsevol servidor web):

```sh
python3 scripts/migration/build_uc011_target_review_bundle.py \
  --legacy-csv=/private/legacy.csv --sif-csv=/private/sif.csv \
  --claims-csv=/private/claims.csv --relations-csv=/private/relations.csv \
  --out-private=/private/uc011-target.json --confirm-private-output

php sif/scripts/preview-uc011-target-reconciliation.php /private/uc011-target.json
```

La preparació utilitza `csv.DictReader` (capçaleres verificades, cometes CSV i UTF-8), límit de 120.000 files per entrada i 100 MiB per CSV, i escriu amb permís 0600 i sense overwrite. Refusa fonts/destins dins del repositori, no captura camps personals addicionals, i retorna SHA-256 dels quatre CSV i del bundle. `--delimiter=';'` és opcional per CSV amb punt i coma. No pujar aquests CSV o JSON a GitHub.

Proves locals de l'adaptador: **7/7 Python unittest PASS**, execució de punt a punt amb CSV sintètics (incloent camp personal extra que s'exclou), fitxer privat 0600, i lectura final PHP que retorna `LINKED_REQUIRES_MATERIAL_REVIEW`. **No prova de l'entorn real**; cap importació, cap DDL, cap prova amb 64.000 registres ni MySQL.
