# UC-011 · Preflight de migració controlada

**Data:** 08/10/2026

`preflight-historical-invoices.php` és una porta **read-only** per preparar una execució a `sif_pre`.

## Comprova

- connexió SIF;
- connexió legacy;
- files llegades mínimament vàlides;
- imports ja existents sense ambigüitats;
- imports ja existents sense divergències materials;
- `SIF_DOCUMENT_ROOT` disponible;
- `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1`;
- `SIF_UC007_QUERY_ENABLED=1`;
- cobertura de totes les files `NOT_IMPORTED` amb un `--payload-file=` preparat;
- cada payload candidat passa pel **mateix** `HistoricalInvoicePayloadBuilder` i `HistoricalInvoiceMigrationPreflight` de la importació real, dins una transacció rollback-only;
- claim `legacy_id` i cobertura `E_FACT` compatibles abans d'autoritzar el lot.

## Dos resultats diferents

### ready_for_controlled_migration

Pot haver-hi files `NOT_IMPORTED`, però **ja no n'hi pot haver cap sense payload candidat validat**. Per cada candidata cal passar `--payload-file=...`; el preflight valida el payload real sense escriure, comprova numeració/seqüència, identitat llegada i cobertura `E_FACT`, i exigeix que totes les candidates del filtre estiguin cobertes.

### ready_to_close_reconciliation

Només és `true` quan `inventory.fully_reconciled=true`, és a dir, quan coincideixen tant la capa operativa com la material. La manca d'evidència fiscal completa o camps de font encara no reconciliats manté aquest gate en `false`.

## Seguretat

- no escriu BD;
- el preflight de cada candidat utilitza `SELECT ... FOR UPDATE` dins una transacció que sempre acaba en rollback;
- no importa factures;
- no crea documents;
- refusa production;
- retorna `production_authorized=false`.


## Ús amb candidates

~~~bash
php sif/scripts/preflight-historical-invoices.php \
  --payload-file=payload-9123.json \
  --payload-file=payload-9124.json
~~~

Amb `--legacy-id=9123`, només s'exigeix el payload de la factura filtrada si encara és `NOT_IMPORTED`.
