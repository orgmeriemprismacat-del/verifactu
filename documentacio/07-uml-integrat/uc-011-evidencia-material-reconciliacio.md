# UC-011 · Evidència material i tancament de reconciliació

**Tall:** 08/10/2026  
**Objectiu:** permetre tancar `fully_reconciled=true` sense inventar fiscalitat que no existeix a `web.factures`.

## 1. Problema de font

La taula llegada `web.factures` permet contrastar identitat, receptor, imports globals, dates i alguns indicadors, però no acredita de forma completa:

- règim d'IVA;
- base i quota fiscal detallades;
- causa d'exempció/no-subjecció;
- recàrrec d'equivalència;
- totes les línies/conceptes amb semàntica fiscal;
- alguns camps comercials/històrics.

Per això l'inventari no pot declarar reconciliació material completa només per coincidència de `NUM_VISIBLE`, data, NIF i total.

## 2. Fingerprint material SIF

`HistoricalInvoiceInventoryService` calcula `sif_material_hash` sobre una projecció canònica de capçalera, línies i relacions.

### Capçalera

- numeració i tipus;
- dates;
- emissor;
- receptor;
- descripció d'operació;
- imports/descompte;
- procedència del descompte (`DESC_ORIGEN`, mode, id/codi, percentatge/import, text visible i motiu intern);
- base, règim IVA, percentatge i quota;
- inversió del subjecte passiu;
- exempció/no-subjecció;
- recàrrec d'equivalència;
- total;
- `E_FACT` / emissió abans de cobrament;
- estats i canal.

### Línies

- concepte/detall;
- quantitat/preu;
- imports/descompte;
- base i fiscalitat;
- recàrrec;
- total;
- origen.

### Relacions

- `SOURCE_TYPE`, `SOURCE_ID`, `RELATION_TYPE`, factura relacionada, `IDPAG`, `DS_ORDER` i visibilitat.

Les línies es canonicitzen per `ORDRE` i les relacions pel seu contingut projectat; els IDs autoincrementals no formen part del fingerprint. Qualsevol canvi material posterior al SIF modifica `sif_material_hash`; qualsevol canvi a la fila llegada revisada modifica `legacy_material_hash`. En ambdós casos l'evidència anterior queda invalidada.

## 3. Evidència requerida

~~~json
{
  "schema": "sif-historical-invoice-material-evidence/v1",
  "approved": true,
  "environment": "preproduction | production",
  "approved_by": "<REVISOR>",
  "approved_at": "2026-10-08T10:00:00+02:00",
  "items": [
    {
      "legacy_id": 9123,
      "num_visible": "A2024/000123",
      "uuid_factura": "<UUID_FACTURA>",
      "source_document_hash": "<SHA256_ORIGINAL_VERIFICAT>",
      "legacy_material_hash": "<SHA256_FILA_LEGADA_REVISADA>",
      "sif_material_hash": "<SHA256_SNAPSHOT_SIF>",
      "fiscal_review": "MATCH",
      "source_material_review": "MATCH",
      "review_reference": "<REFERENCIA_EXPEDIENT/REVISION>"
    }
  ]
}
~~~

## 4. Condicions fail-closed

`HistoricalInvoiceMaterialEvidenceVerifier` exigeix:

- fitxer existent, llegible i privat;
- fora de l'arbre/release SIF;
- no symlink;
- `schema` correcte;
- `approved=true`;
- `environment` ha de coincidir amb l'entorn de la factura que es reconcilia (`preproduction` o `production`);
- aprovador present;
- `approved_at` vàlid i no futur;
- un únic item per `legacy_id`;
- UUID i hashes ben formats;
- `fiscal_review=MATCH`;
- `source_material_review=MATCH`;
- referència de revisió present.

No exposa en la sortida el nom de l'aprovador ni la referència en clar: en conserva fingerprints SHA-256.

## 5. Validació contra l'estat real

L'inventari només accepta l'evidència com a materialment vàlida si coincideixen:

1. `legacy_id`;
2. `NUM_VISIBLE`;
3. `UUID_FACTURA`;
4. `legacy_material_hash` recalculat sobre la fila `web.factures` revisada;
5. `sif_material_hash` recalculat en el moment de l'inventari;
6. `source_document_hash` d'un PDF/XML `ARCHIVED`, amb `STORAGE_REF` privat, que `PrivateDocumentStore` acaba de verificar físicament;
7. revisions fiscal i source-material marcades `MATCH`.

Si falla qualsevol punt, `materially_reconciled=false` i `fully_reconciled=false`, encara que la capa operativa sigui correcta.

## 6. Flux de revisió

1. Importar/custodiar la factura i original.
2. Executar inventari sense evidència material.
3. Recollir `uuid_factura`, `legacy_material_hash`, `sif_material_hash` i hash de l'original verificat.
4. Revisar l'original/font acreditada contra l'estat SIF.
5. Crear i aprovar el JSON d'evidència.
6. Desar-lo privat i immutable.
7. Reexecutar:

~~~bash
php sif/scripts/inventory-historical-invoices.php \
  --legacy-id=9123 \
  --material-evidence-file=/storage/privat/uc011-material-9123.json
~~~

8. Només si totes les dimensions són `MATCH` i els documents estan verificats, `fully_reconciled=true`.

### Regla d'entorn

`HistoricalInvoiceMaterialEvidenceVerifier::load()` rep l'entorn esperat i **no permet reutilitzar evidència entre entorns**:

- a `sif_pre`, l'evidència material ha de declarar `preproduction`;
- a producció, l'evidència material final ha de declarar `production` i referenciar el UUID/hash material de la factura productiva.

Això evita utilitzar el UUID o el fingerprint d'una còpia de preproducció com a prova d'una factura diferent de producció.

## 7. Ús al preflight

~~~bash
php sif/scripts/preflight-historical-invoices.php \
  --material-evidence-file=/storage/privat/uc011-material-lot.json \
  --evidence-file=/storage/privat/uc011-preflight-lot.json
~~~

Això permet que `ready_to_close_reconciliation` reflecteixi reconciliació material acreditada a **preproducció**, no una inferència a partir de camps insuficients. La preflight evidence usada per autoritzar la promoció continua sent preproduction-only; no substitueix la reconciliació material final de producció.

## 8. Regla d'auditoria

**L'evidència no substitueix l'original.**

L'evidència material només és vàlida mentre l'original segueixi custodiat (`ARCHIVED` + `STORAGE_REF`), passi SHA-256, el `legacy_material_hash` actual continuï sent el revisat i el `sif_material_hash` actual sigui el mateix. Un canvi posterior a la font llegada, fiscalitat, línies o relacions exigeix una nova revisió i un nou artefacte.

## Evidència final de reconciliació

`inventory-historical-invoices.php` admet `--evidence-file=<path>` i publica un artefacte privat, no sobreescrivible i fora de l'arbre SIF amb schema `sif-historical-invoice-reconciliation-evidence/v1`.

L'artefacte incorpora `checked_at`, entorn, resum, grups, items, `material_evidence_hash` i els tres estats `operationally_reconciled`, `materially_reconciled` i `fully_reconciled`.

`HistoricalInvoiceReconciliationEvidenceVerifier` **no confia només en el hash declarat al report**. Requereix també el fitxer d'evidència material exacte i el carrega amb `HistoricalInvoiceMaterialEvidenceVerifier` per al mateix entorn. Només accepta el tancament si:

- l'entorn coincideix;
- és read-only i no autoritza producció;
- `fully_reconciled=true`;
- hi ha material evidence vàlida i el SHA-256 físic coincideix amb `material_evidence_hash` del report;
- no hi ha blocking, omissions, mismatches, ambigüitats ni legacy invàlid;
- no queden documents sense verificar;
- tots els items són `IMPORTED_MATCH` i materialment reconciliats;
- cada item queda lligat a l'evidència material aprovada per `legacy_id`, `NUM_VISIBLE`, `UUID_FACTURA`, `legacy_material_hash`, `sif_material_hash` i `source_document_hash`;
- `material_evidence.matches_current_sif=true` i `source_document_verified=true`;
- totes les dimensions exigides són `MATCH` (o `COVERED` quan aplica).

El verificador retorna també `evidence_hash=SHA256(bytes_artefacte)` per poder conservar la petjada de la prova final.


### Verificació final reproduïble

~~~bash
php sif/scripts/verify-historical-invoice-reconciliation-evidence.php \
  --evidence-file=/storage/privat/uc011-reconciliation-final.json \
  --material-evidence-file=/storage/privat/uc011-material-final.json
~~~

El script pren l'entorn de `SIF_ENV`, només admet `preproduction` o `production`, no escriu a BD i sempre retorna `production_authorized=false`. El resultat inclou el SHA-256 de l'artefacte final i el SHA-256 de l'evidència material verificada.
