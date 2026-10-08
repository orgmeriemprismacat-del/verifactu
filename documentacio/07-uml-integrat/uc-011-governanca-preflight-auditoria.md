# UC-011 · Governança, preflight, auditoria i gates

**Tall reconciliat:** 08/10/2026  
**Branca:** `audit/uc-011-close-gaps-2026-10-08`  
**Estat:** implementació tècnica fail-closed; evidència real d'entorn pendent.

## 1. Objectiu

UC-011 ha de permetre importar una factura històrica sense reemetre-la i sense crear efectes VERI*FACTU retrospectius, però només quan:

1. el payload és coherent amb la factura històrica;
2. la numeració no col·lisiona amb el SIF;
3. l'origen llegat és únic;
4. el reintent és materialment idempotent;
5. la política d'emissor és coherent;
6. el lot candidat ha passat el mateix preflight executable que l'import real;
7. en producció existeixen autenticació, rol, evidència `sif_pre` i gate de lot/payload.

## 2. Preflight transaccional de numeració

`HistoricalInvoiceMigrationPreflight::assertSafe()` s'executa dins la mateixa transacció que l'importació.

Comprova:

- `NUM_VISIBLE`;
- `TIPUS_SERIE + ANY_FACT + NUM_SEQ`;
- `fiscal_sequence.LAST_NUM`.

Regles:

- número assignat a una altra clau → 409;
- número d'un altre emissor → 409 explícit;
- mateixa clau → continua cap a la validació idempotent material;
- número superior a `LAST_NUM` d'una seqüència activa → 409;
- any actual/futur sense checkpoint → 409 fail-closed;
- any històric anterior sense checkpoint → permès si la identitat és lliure;
- mai crea ni modifica `fiscal_sequence`.

## 3. Idempotència material compartida

`HistoricalInvoiceMigrationRepository::assertExistingIdempotencyPayloadMatches()` és ara l'única regla compartida entre:

- importació real;
- `HistoricalInvoiceCandidatePreflightService`.

Per tant, un candidat amb la mateixa `IDEMPOTENCY_KEY` però contingut material diferent falla **ja al preflight** amb 409 i no pot obtenir una evidència verda que després falli en processament.

## 4. Identitat única del llegat

Cada importació UC-011 exigeix exactament una relació:

`HISTORIC_WEB_FACTURES + SOURCE_ID=legacy_id`.

La taula `historical_invoice_legacy_coverage` imposa:

`UNIQUE(SOURCE_TYPE, SOURCE_ID)`.

El claim es reconcilia dins la transacció de l'import:

- claim inexistent → es crea;
- mateix UUID/clau → reuse;
- mateix `legacy_id` per una altra factura → 409 + rollback.

La migració de la taula fa backfill des de `fact_rels` i falla si les dades prèvies ja són ambigües.

## 5. Cobertura E_FACT

Quan `E_FACT=1`:

- cal almenys una relació `INSCRIPCIO/ORIGIN`;
- els IDs es dedupliquen;
- `invoice_before_payment_coverage` es comprova/reclama abans del commit;
- un claim d'una altra factura → 409.

## 6. Política d'emissor

UC-011 adopta **single issuer explícit**:

- `SIF_HISTORICAL_ISSUER_MODE=single`;
- `SIF_HISTORICAL_ISSUER_NIF=<NIF>`.

`HistoricalInvoicePayloadBuilderFactory` construeix un builder estricte:

- emissor absent → 422;
- emissor diferent → 409;
- preview, preflight i processament comparteixen la mateixa factory.

Això no converteix el SIF global en multiemissor. Els altres emissors queden fora d'UC-011 fins a un refactor transversal.

## 7. Preflight per candidat

`HistoricalInvoiceCandidatePreflightService` valida cada payload `NOT_IMPORTED` dins una transacció rollback-only.

Executa:

1. Builder real;
2. preflight de numeració real;
3. comparació material de la idempotència existent;
4. claim de `legacy_id`;
5. cobertura `E_FACT`.

`preflight-historical-invoices.php` exigeix un `--payload-file=` per cada candidat del filtre. Si falta un candidat o algun payload falla, `ready_for_controlled_migration=false`.

## 8. Evidència privada de sif_pre

Amb `--evidence-file=`, el preflight pot escriure un JSON privat, no sobreescrivible, fora de l'arbre del release i amb permisos 0600.

Per cada candidat incorpora el `payload_hash=SHA256(bytes exactes del JSON)`.

`HistoricalInvoicePreflightEvidenceVerifier` només accepta per promoció productiva una evidència:

- `environment=preproduction`;
- `read_only=true`;
- `production_authorized=false`;
- `ready_for_controlled_migration=true`;
- checks obligatoris en verd;
- payload exacte present als candidates.

## 9. Reconciliació material

`HistoricalInvoiceInventoryService` diferencia:

- `operationally_reconciled`;
- `materially_reconciled`;
- `fully_reconciled`.

El fingerprint `sif_material_hash` és canònic i cobreix la informació material de capçalera, línies i relacions, inclosos:

- fiscalitat;
- descomptes i procedència del descompte;
- `DS_ORDER`;
- origen/relacions;
- estats governats.

No depèn dels IDs autoincrementals.

En paral·lel, `legacy_material_hash` canònic cobreix la fila `web.factures` revisada i invalida l'evidència si la font cambia després de l'aprovació.

Quan `web.factures` no permet demostrar tota la fiscalitat o semàntica històrica, cal un artefacte privat `sif-historical-invoice-material-evidence/v1` aprovat. L'evidència només és vàlida si:

- coincideix el `legacy_material_hash` recalculat sobre la fila llegada revisada;
- coincideix el `sif_material_hash` recalculat;
- coincideix UUID/número/legacy_id;
- l'original PDF/XML custodiat passa SHA-256;
- fiscal review i source-material review són `MATCH`.

Qualsevol canvi material posterior invalida l'evidència.

## 10. Canal productiu

`process-historical-invoice-migration.php` està tancat per defecte.

En `production` exigeix:

1. `SIF_HISTORICAL_PRODUCTION_ENABLED=1`;
2. HMAC amb `InternalApiAuthenticator`;
3. timestamp, UUID de request, actor i rols;
4. claim anti-replay a `internal_api_request`;
5. rol inclòs a `SIF_HISTORICAL_PRODUCTION_ROLES`;
6. `--batch-id`;
7. `--preflight-evidence-file` vàlid;
8. `HistoricalInvoiceProductionGate` privat i vigent.

El gate vincula exactament:

- release;
- batch;
- NIF emissor;
- rol;
- SHA-256 del payload;
- SHA-256 de l'evidència de preflight;
- aprovador i vigència.

En producció, actor/request/correlation/created_by no es confien al payload: es projecten des del context autenticat.

## 10.1. Custòdia productiva governada

La importació productiva no és el final del cicle. Després de conèixer el UUID productiu, la custòdia dels bytes originals utilitza un boundary separat:

- `HistoricalInvoiceCustodyProductionGate`;
- HMAC sobre els bytes exactes del PDF/XML;
- request UUID + anti-replay a `internal_api_request`;
- rol de custòdia autoritzat;
- gate privat que vincula release, batch, UUID, tipus, SHA-256, emissor i rol;
- verificació de `EMISSOR_NIF` sobre la factura bloquejada;
- `SIF_HISTORICAL_CUSTODY_PRODUCTION_ENABLED=0` per defecte.

La reconciliació material posterior utilitza evidència del **mateix entorn** que la factura. La preflight evidence de promoció continua obligatòriament `preproduction`; l'evidència material final d'una factura productiva ha de ser `production`.

## 11. Auditoria

Cada import/reuse reeixit escriu dins la transacció:

### operational_event

- `OPERATION_TYPE=HISTORICAL_INVOICE_IMPORT`;
- `FISCAL_IMPACT=HISTORICAL_NO_VERIFACTU`;
- `ECONOMIC_IMPACT=NONE`;
- `REASON_CODE=HISTORICAL_INVOICE_IMPORTED|HISTORICAL_INVOICE_REUSED`.

### sif_audit_event

- `ACTION=IMPORT_HISTORICAL_INVOICE`;
- `RESULT=SUCCEEDED|REUSED`;
- recurs `FACTURA`;
- request/correlation/actor/rol.

UC-011 no crea `factura_registres`, `fiscal_queue`, `payment_transaction` ni avança la cadena fiscal.

## 12. Go/no-go de preproducció

El `go-no-go-preproduction.php` comprova també:

- circuit complet UC-011;
- mode single-issuer configurat;
- taula `historical_invoice_legacy_coverage`;
- taula `invoice_before_payment_coverage`;
- verificadors d'evidència;
- production gate.

No autoritza producció: continua retornant `production_authorized=false`.

## 13. Què continua pendent

No queden com a mancances de disseny/codi d'UC-011:

- idempotència material;
- claim únic del llegat;
- preflight per candidat;
- decisió single-issuer;
- reconciliació material basada en evidència;
- boundary productiu autenticat/gated.

Continuen pendents **d'execució/evidència real**:

1. desplegar la migració i comprovar les taules a `sif_pre`;
2. configurar el NIF single-issuer real;
3. preparar payloads reals;
4. executar preflight i conservar evidència privada;
5. custodiar originals reals;
6. completar revisió fiscal/material del lot;
7. provar cut-over real del llegat;
8. generar/aprovar gate real;
9. provar el canal productiu d'importació amb secrets/rol/release reals;
10. aprovar/provar custody gates i custodiar els originals de producció;
11. generar evidència material `production` i executar l'inventari final amb `--evidence-file`;
12. validar l'artefacte amb `HistoricalInvoiceReconciliationEvidenceVerifier` fins a `fully_reconciled=true`;
13. conservar totes les evidències i hashes.

El suport multiemissor transversal continua fora de l'abast d'UC-011.
