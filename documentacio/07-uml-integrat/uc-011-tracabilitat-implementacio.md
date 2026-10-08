# UC-011 · Matriu de traçabilitat funcional, codi, UML i proves

**Tall:** 08/10/2026  
**Branca:** `audit/uc-011-close-gaps-2026-10-08`

## 1. Inventari

| Artefacte | Estat |
| --- | --- |
| Fitxa funcional | RECONCILIADA 3.1 |
| UML integrat | RECONCILIAT |
| Classes ACTUAL/FINAL | CREAT/ACTUALITZAT |
| Seqüències ACTUAL/FINAL | CREAT/ACTUALITZAT |
| Activitats ACTUAL/FINAL | CREAT/ACTUALITZAT |
| Governança preflight/auditoria | CREAT |
| Auditoria detallada | ACTUALITZADA |
| Builder | IMPLEMENTAT/REFORÇAT |
| Preflight | IMPLEMENTAT |
| Service | IMPLEMENTAT/REFORÇAT |
| Repository | IMPLEMENTAT/REFORÇAT |
| Legacy identity coverage | IMPLEMENTAT · `historical_invoice_legacy_coverage` |
| E_FACT before-payment coverage | IMPLEMENTAT · `invoice_before_payment_coverage` |
| Candidate preflight | IMPLEMENTAT · rollback-only amb Builder + MigrationPreflight |
| Preflight evidence verifier | IMPLEMENTAT · payload hash + evidència privada `sif_pre` |
| Material evidence verifier | IMPLEMENTAT · original PDF/XML verificat + `legacy_material_hash` + `sif_material_hash` + aprovació + entorn |
| Production gate | IMPLEMENTAT · HMAC/anti-replay/rol/batch/payload/evidence/expiry |
| Tests unit/integration | AMPLIATS |
| JS executor UC-011 | NO EXISTEIX; canal és CLI |

## 2. Traçabilitat funcional

| Requisit | Documentat | Implementat | Evidència | Estat |
| --- | --- | --- | --- | --- |
| Preservar NUM_VISIBLE | sí | sí | builder/integration | implementat |
| Data original obligatòria | sí | sí | unit test | implementat |
| Coherència components número | sí | sí | unit test | implementat |
| HISTORICAL/NO_VERIFACTU | sí | sí | unit/integration | implementat |
| No factura_registres/fiscal_queue | sí | sí | integration | implementat |
| No tocar fiscal_sequence | sí | sí | integration + governance | implementat |
| VISIBLE_ALUMNE=0 per defecte | sí | sí | tests | implementat |
| Hash idempotent material | sí | sí | tests | implementat |
| Mateixa clau + dades diferents → 409 | sí | sí | integration | implementat |
| Número ocupat altra clau → 409 | sí | sí | governance test + PR #132 MySQL | implementat |
| Número davant seqüència activa → 409 | sí | sí | governance test + PR #132 MySQL | implementat |
| Any actual/futur sense checkpoint `fiscal_sequence` → 409 fail-closed | sí | sí | governance test + PR #132 MySQL | implementat |
| Número darrere seqüència → no mutar LAST_NUM | sí | sí | governance test + PR #132 MySQL | implementat |
| Origen `HISTORIC_WEB_FACTURES+legacy_id` obligatori | sí | sí | builder test nou | CI branca 08/10 pendent |
| Mateix `legacy_id` + altra factura → 409 + rollback | sí | sí | governance test nou + UNIQUE BD | CI branca 08/10 pendent |
| Reintent mateixa factura reutilitza claim origen | sí | sí | governance test nou | CI branca 08/10 pendent |
| `E_FACT=1` exigeix `INSCRIPCIO/ORIGIN` i claim | sí | sí | service/candidate tests: conjunt exacte + UUID + idempotency key | implementat |
| operational_event | sí | sí | governance test + PR #132 MySQL | implementat |
| sif_audit_event | sí | sí | governance test + PR #132 MySQL | implementat |
| Emissor/fiscalitat ampliada | sí | sí si font ho aporta | tests | implementat |
| Sèrie ↔ tipus fiscal històric | sí | sí | builder + unit tests | implementat |
| Any NUM_VISIBLE ↔ DATA_EMISSIO | sí | sí | builder + unit test | implementat |
| Totals capçalera ↔ suma línies | sí | sí, a cèntims | builder + unit test | implementat |
| TIPUS llegat ↔ prefix NUM | sí | sí, inventari read-only | inventory test | implementat |
| Metadata document | sí | sí | integration | implementat |
| Verificar bytes originals | sí | sí amb STORAGE_REF/PrivateDocumentStore | custody + access tests | CI/sif_pre pendent |
| Inventari complet lot | sí | sí read-only + tancament material amb evidència | inventory tests + material evidence tests | evidència/execució real del lot pendents |
| Evidència final reconciliació | sí | sí, private append-only + schema + verifier | `HistoricalInvoiceReconciliationEvidenceVerifierTest` + contracte inventory | generar/verificar artefacte real pendent |
| Política emissor UC-011 | sí | sí, `single` fail-closed | factory/config/tests | implementat; altres emissors bloquejats |
| Multiemissor transversal | sí | no | UNIQUE globals sense emissor | fora d'abast d'UC-011; només necessari si es volen múltiples emissors |
| Canal productiu importació | sí | sí, HMAC anti-replay + rol + evidència preproduction + gate privat batch/payload/evidence + límits NIF/rol | gate/verifier tests + E2E CLI import | configuració/gate/execució real pendents |
| Custòdia productiva governada | sí | sí, HMAC sobre bytes + anti-replay + custody gate UUID/type/hash/issuer/role | custody gate test + E2E CLI custody | document root/gate/originals reals pendents |
| Preflight de cada candidat | sí | sí, Builder + MigrationPreflight + **mateixa validació IDEMPOTENCY_PAYLOAD_HASH del repository** + claims en rollback-only | `HistoricalInvoiceCandidatePreflightServiceTest` | CI branca 08/10 pendent |
| Cut-over llegat | sí | sí, guard existent + tests | 409/503 + ordre endpoints | prova sif_pre pendent |

## 3. Persistència

### Escriu

`factura`, `factura_linia`, `fact_rels`, `factura_documents` opcional, `historical_invoice_legacy_coverage`, `invoice_before_payment_coverage` quan `E_FACT=1`, `operational_event`, `sif_audit_event`.

### No escriu

`factura_registres`, `factura_registre_control`, `fiscal_queue`, `payment_transaction`, `payment_allocation`.

### No modifica

`fiscal_sequence`, `fiscal_chain_state`.

## 4. Proves

### HistoricalInvoicePayloadBuilderTest

Valida número, data, estructura, tipus, fiscalitat, relacions, visibilitat i aliases.

### HistoricalInvoiceMigrationServiceTest

Valida import/reuse, hash idempotent, persistència fiscal històrica, no registre/cua/seqüència.

### HistoricalInvoiceMigrationGovernanceTest

Valida:

1. operational_event + sif_audit_event create/reuse;
2. col·lisió de número amb altra clau;
3. risc contra seqüència activa;
4. import segur darrere LAST_NUM sense alterar-lo;
5. retry idempotent després d'activar seqüència;
6. bloqueig d'un segon UUID/número per al mateix `legacy_id`;
7. persistència/reutilització del claim d'origen llegat.

El paquet del PR #132 va superar `SIF PHP MySQL tests` i `SIF checks`. Els canvis de claim d'identitat del tall 08/10/2026 resten subjectes als checks de la branca de continuació.

## 5. PHP/JS

### PHP d'UC-011

Implementació específica completa per import unitari no-production i boundary productiu d'importació/custòdia fail-closed.

### JavaScript

No hi ha JS executor. La consulta/cut-over UC-007 està integrada a `alumnes-factura.js`; `alumnes-factura-sif.js` ja no existeix al `main` actual.

## 6. Pendents reals d'entorn / fora d'abast

1. **Multiemissor transversal — fora d'abast d'UC-011:** el model global conserva `UNIQUE(NUM_VISIBLE)` i `UNIQUE(TIPUS_SERIE,ANY_FACT,NUM_SEQ)` sense emissor; UC-011 ja adopta single-issuer fail-closed.
2. **Reconciliació material:** mecanisme implementat. `web.factures` sola no és suficient; el tancament exigeix evidència privada/aprovada vinculada a un original PDF/XML verificat, al `legacy_material_hash` i al `sif_material_hash` actual. El pendent és generar aquesta evidència amb el lot real.
3. **Evidència real:** inventari, custòdia i cut-over estan implementats però encara s'han d'executar i conservar com a evidència a `sif_pre`.
4. **Producció:** els canals governats d'importació i custòdia estan implementats però deshabilitats per defecte; cal configurar HMAC/rol/release/import gate/custody gate, aportar evidència `sif_pre`, originals reals i conservar les proves abans d'activar-los.
5. **Preflight de candidats:** IMPLEMENTAT; cada `NOT_IMPORTED` necessita payload validat amb Builder + MigrationPreflight en rollback-only.
6. **Política fiscal històrica:** RESOLTA fail-closed; veure `uc-011-politica-fiscal-historica-i-multiemissor.md`.

## 7. Estat global

- **Documentació:** COMPLETA per l'abast auditat.
- **Import unitari no-production:** IMPLEMENTAT.
- **Preflight/auditoria:** IMPLEMENTATS; PR #132 MySQL verd, claim d'identitat nou pendent de CI de la branca.
- **Inventari/reconciliació:** IMPLEMENTAT read-only, inclosa la via segura per assolir `fully_reconciled`; evidència de lot real pendent.
- **Custòdia privada:** IMPLEMENTADA no-production + production gated; execució/evidència amb originals reals pendent.
- **Cut-over:** COBERT PER TESTS, prova d'entorn pendent.
- **Canal productiu:** IMPLEMENTAT FAIL-CLOSED i lligat criptogràficament a preflight `sif_pre`; activació/evidència real pendents.
- **Migració massiva productiva:** NO TANCADA fins que el lot real assoleixi els gates de reconciliació/evidència.
