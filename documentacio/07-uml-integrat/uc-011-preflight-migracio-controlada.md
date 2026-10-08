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
- retorna `production_authorized=false`;
- cada candidat inclou `payload_hash=SHA256(bytes exactes del JSON)`;
- amb `--evidence-file`, escriu l'evidència atòmicament amb permisos 0600, fora de l'arbre SIF i sense sobreescriure un artefacte anterior.


## Ús amb candidates

~~~bash
php sif/scripts/preflight-historical-invoices.php \
  --payload-file=payload-9123.json \
  --payload-file=payload-9124.json \
  --evidence-file=/ruta/privada/uc011-preflight-20261008.json
~~~

Amb `--legacy-id=9123`, només s'exigeix el payload de la factura filtrada si encara és `NOT_IMPORTED`.


## Vinculació amb producció

`HistoricalInvoicePreflightEvidenceVerifier` només accepta com a prova productiva un artefacte privat que acrediti:

- `environment=preproduction`;
- `ok=true` i `read_only=true`;
- `production_authorized=false`;
- `ready_for_controlled_migration=true`;
- tots els checks de font/candidates/single-issuer/storage/cut-over verds;
- un candidat `ok=true` amb el mateix `payload_hash` que els bytes que es volen executar en producció.

El SHA-256 de **tot el fitxer d'evidència** també ha de constar al production gate del lot. Canviar el payload o canviar l'evidència invalida l'autorització.


## Evidència material opcional per tancament

`--material-evidence-file=<path>` carrega una evidència aprovada amb `HistoricalInvoiceMaterialEvidenceVerifier`. No és necessària per validar candidates noves, però sí per fer que `ready_to_close_reconciliation` pugui arribar a `true` quan `web.factures` no conté prou informació fiscal. L'evidència només és vàlida si coincideix amb el `sif_material_hash` actual i amb un PDF/XML original verificat físicament.
