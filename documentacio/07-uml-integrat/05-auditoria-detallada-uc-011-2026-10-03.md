# Auditoria detallada UC-011 · Importar factura històrica

> **DOCUMENT HISTÒRIC · NO USAR COM A ESTAT D'ENTREGA ACTUAL.** Aquest tall del 03/10/2026 queda superat per la [fitxa UC-011 vigent](../06-fitxes-funcionals/uc-011.md), la [traçabilitat 08/10](uc-011-tracabilitat-implementacio.md), els [UML ACTUAL/FINAL](uc-011-classes-actual-final.md) i els runbooks d'[evidència material](uc-011-evidencia-material-reconciliacio.md) i [canal productiu](uc-011-canal-productiu-gate.md). Es conserva només com a evidència de l'evolució de l'auditoria.


**Data inicial:** 03/10/2026  
**Reconciliació i continuació:** 04/10/2026  
**Repositori:** orgmeriemprismacat-del/verifactu  
**Branca:** `audit/uc-011-2026-10-03`  
**PR:** #132

## 1. Abast revisat

S'han revisat:

- fitxa funcional;
- UML integrat;
- classes, seqüències i activitats ACTUAL/FINAL;
- PHP real;
- scripts CLI;
- proves unitàries/integració;
- esquema MySQL;
- idempotència;
- numeració fiscal;
- traçabilitat;
- frontend/backend llegat relacionat amb consulta, edició, anul·lació i regeneració;
- cut-over via `SifLegacyInvoiceMutationGuard`.

No existeix una UI/JS que executi UC-011. La migració és CLI.

## 2. Troballes corregides

### A-011-01 · Reús idempotent sense comparar contingut

**Abans:** mateixa clau → reuse silenciós.  
**Ara:** hash canònic sobre dades persistides; diferència → 409.

### A-011-02 · Data històrica inventable

**Abans:** podia caure a data actual.  
**Ara:** `issue_date/data_emissio` obligatòria.

### A-011-03 · Components de numeració contradictoris

**Ara:** sèrie/any/seq explícits han de coincidir amb `NUM_VISIBLE`.

### A-011-04 · Estat manipulable

**Ara:** sempre `HISTORICAL/NO_VERIFACTU`.

### A-011-05 · Visibilitat permissiva

**Ara:** `VISIBLE_ALUMNE=0` per defecte.

### A-011-06 · Camps històrics perduts

**Ara:** emissor, descripció d'operació i fiscalitat ampliada es conserven quan venen de la font.

### A-011-07 · Validació estructural insuficient

**Ara:** billing/imports/línies/dates/tipus/relacions/fiscalitat es validen abans de persistir.

### A-011-08 · Col·lisió de número detectada massa tard

**Ara:** `HistoricalInvoiceMigrationPreflight` bloqueja amb 409 un número ja assignat a una altra clau.

### A-011-09 · Risc de futura col·lisió amb fiscal_sequence

**Ara:** si existeix seqüència activa i el número històric és superior a `LAST_NUM`, el preflight bloqueja amb 409. Si no existeix checkpoint de `fiscal_sequence` per a l'any fiscal actual o futur, també bloqueja fail-closed amb 409. No crea ni modifica la seqüència.

### A-011-10 · Sense traça funcional

**Ara:** import/reuse reeixit escriu `operational_event` i `sif_audit_event` dins la mateixa transacció.

## 3. PHP real

Flux FINAL:

`process-historical-invoice-migration.php`
→ `HistoricalInvoiceMigrationService`
→ `HistoricalInvoicePayloadBuilder`
→ `HistoricalInvoiceMigrationPreflight`
→ `HistoricalInvoiceMigrationRepository`
→ `OperationalEventRepository`
→ `SifAuditEventRepository`
→ MySQL.

No intervé `InvoiceService`, ni `PaymentService`, ni cua AEAT.

## 4. JavaScript real

`alumnes-factura-sif.js`:

- consulta SIF;
- mostra factures;
- fa fallback al llegat.

No importa factures històriques.

Els endpoints llegats de mutació/regeneració estan protegits per `SifLegacyInvoiceMutationGuard` quan els flags corresponents són actius.

## 5. Documents

`HistoricalInvoiceMigrationRepository::insertDocument()` només persisteix metadata. No:

- llegeix bytes;
- verifica existència física;
- recalcula SHA-256;
- copia a storage immutable.

`descarregaFactura.php` pot regenerar un PDF amb dades vives; això no és prova dels bytes originals.

## 6. Numeració i multiemissor

El preflight millora el comportament però no canvia el model.

Continuen existint:

- `UNIQUE(NUM_VISIBLE)`;
- `UNIQUE(TIPUS_SERIE,ANY_FACT,NUM_SEQ)`.

Per tant, dos emissors diferents amb el mateix número històric no poden coexistir fidelment en `factura` sense una decisió de model.

No s'ha renumerat cap factura ni s'ha avançat `fiscal_sequence`.

## 7. Proves

### Existents/ampliades

- import/reuse;
- no registre fiscal;
- no cua;
- no seqüència;
- hash idempotent;
- aliases;
- camps fiscals;
- visibilitat.

### Noves governança

- events operatius/auditoria;
- número ocupat;
- seqüència activa incompatible;
- seqüència ja avançada;
- retry idempotent després d'activar seqüència.

### Verificació local

`php -l` passa per:

- `HistoricalInvoiceMigrationService.php`;
- `HistoricalInvoiceMigrationPreflight.php`;
- `HistoricalInvoiceMigrationGovernanceTest.php`.

La verificació MySQL completa del head actual depèn dels workflows del PR.

## 7.1. Continuació 04/10 · inventari, custòdia i cut-over

### A-011-11 · Inventari/reconciliació de lot — implementat

S'ha creat `HistoricalInvoiceInventoryService` i el CLI read-only `inventory-historical-invoices.php`. Contrasta `web.factures` amb `fact_rels/factura`, detecta omissions, divergències i ambigüitats, agrega per any/sèrie i pot verificar documents físics sense exposar NIF/CIF ni paths interns.

### A-011-12 · Custòdia d'originals — implementada en no-production

`HistoricalInvoiceDocumentCustodyService` copia PDF/XML a `SIF_DOCUMENT_ROOT`, calcula/verifica SHA-256, usa `STORAGE_REF`, preserva el path llegat i audita l'operació. La descàrrega real prioritza la còpia privada.

### A-011-13 · Cut-over llegat — cobert per proves

S'han afegit proves del `SifLegacyInvoiceMutationGuard`: 409 quan existeix factura SIF, 503 si UC-007/protecció no pot verificar l'estat, i comprovació que el guard s'executa abans de guardar, anul·lar o regenerar.

### A-011-14 · Preflight de migració controlada — implementat

`preflight-historical-invoices.php` comprova la font, imports existents, storage i flags de cut-over sense fer cap mutació.

### A-011-15 · Política fiscal històrica — resolta

El builder només admet sèries `A/R`, exigeix `R1…R5` explícit per rectificatives, valida any de número contra data d'emissió i reconcilia capçalera/línies a cèntims. L'inventari bloqueja discrepàncies `TIPUS`↔`NUM`.

### A-011-16 · Multiemissor — continua estructuralment pendent

El preflight retorna 409 específic quan un número ja està ocupat per un altre `EMISSOR_NIF`, però la BD manté unicitat global i `fiscal_sequence` no està segmentada per emissor. No es presenta com a suport multiemissor.

## 8. Estat documentat / implementat / verificat / pendent

| Bloc | Documentat | Implementat | Verificat | Pendent |
| --- | --- | --- | --- | --- |
| Builder | sí | sí | tests/lint | — |
| Repository | sí | sí | tests | — |
| Idempotència material | sí | sí | tests | — |
| Preflight número | sí | sí | lint + test escrit | CI |
| Preflight fiscal_sequence | sí | sí | lint + tests escrits | CI |
| operational_event | sí | sí | lint + test escrit | CI |
| sif_audit_event | sí | sí | lint + test escrit | CI |
| JS executor | sí: no existeix | no necessari per CLI | contrastat | — |
| Cut-over llegat | sí | guard existent | codi contrastat | sif_pre |
| Custòdia original | sí | sí no-production | proves/codi | executar sif_pre + evidència |
| Inventari lot | sí | sí read-only | proves/codi | executar lot real |
| Cut-over llegat | sí | sí + tests | cobertura codi | prova entorn sif_pre |
| Multiemissor | sí | no | risc contrastat | decisió model |
| Canal productiu | sí | no | production bloquejada | implementar |

## 9. Criteri de tancament

### Es pot tancar

- auditoria documental;
- coherència PHP/UML;
- importació unitària no-production, subjecte al CI final.

### No es pot tancar encara

- migració massiva productiva;
- multiemissor;
- execució/evidència real d'inventari, custòdia i cut-over a `sif_pre`;
- canal productiu autoritzat;
- decisió final sobre sèrie↔tipus i toleràncies de dades històriques.

## 10. Navegació

[Fitxa](../06-fitxes-funcionals/uc-011.md) · [UML](uc-011-importar-factura-historica.md) · [Classes](uc-011-classes-actual-final.md) · [Seqüències](uc-011-sequencies-actual-final.md) · [Activitats](uc-011-activitats-actual-final.md) · [Traçabilitat](uc-011-tracabilitat-implementacio.md) · [Governança](uc-011-governanca-preflight-auditoria.md)


---

## 11. Continuació 08/10/2026 · tancament de mancances detectades contra main

Aquesta secció preval sobre els estats antics d'aquest document quan hi hagi contradicció. La part 03–04/10 es conserva com a historial d'auditoria.

### A-011-17 · Identitat de l'origen llegat — RESOLTA

S'ha afegit `historical_invoice_legacy_coverage` amb unicitat `SOURCE_TYPE + SOURCE_ID`.

El builder exigeix exactament un `HISTORIC_WEB_FACTURES + legacy_id` positiu. El claim es fa dins la transacció i un segon UUID/número pel mateix origen retorna 409 + rollback.

### A-011-18 · Preflight diferent del processament real — RESOLTA

`HistoricalInvoiceCandidatePreflightService` executa el mateix Builder i `HistoricalInvoiceMigrationPreflight` de l'import real, i ara també comparteix amb el repository la mateixa validació `IDEMPOTENCY_PAYLOAD_HASH`.

Per tant, un reintent amb mateixa clau però payload material divergent ja falla al preflight.

### A-011-19 · Reconciliació massa optimista — RESOLTA TÈCNICAMENT

L'inventari separa:

- `operationally_reconciled`;
- `materially_reconciled`;
- `fully_reconciled`.

La falta d'evidència fiscal/material ja no pot produir `fully_reconciled=true`.

S'ha incorporat `HistoricalInvoiceMaterialEvidenceVerifier`, vinculat a un fingerprint canònic de l'estat SIF i a un original PDF/XML privat verificat.

El fingerprint inclou capçalera, fiscalitat, línies, procedència dels descomptes, relacions i `DS_ORDER`, sense dependre d'IDs autoincrementals.

### A-011-20 · Multiemissor ambigu — DECISIÓ RESOLTA PER UC-011

El model global continua sense multiemissor, però UC-011 adopta explícitament mode single-issuer.

Preview/preflight/process exigeixen NIF emissor configurat i coincidència del payload. Un altre emissor queda bloquejat.

### A-011-21 · Canal productiu inexistent — RESOLT COM A BOUNDARY FAIL-CLOSED

El processador productiu exigeix:

- HMAC;
- anti-replay;
- actor/rol;
- batch;
- evidència exacta de preflight `sif_pre`;
- production gate privat que vincula release/batch/emissor/rol/payload/evidència;
- vigència i aprovació.

El canal està deshabilitat per defecte i la seva existència no equival a autorització productiva real.

### A-011-22 · Evidència sif_pre no vinculada al payload — RESOLTA

El preflight conserva SHA-256 dels bytes exactes de cada payload candidat. La promoció productiva només accepta el mateix hash present a l'evidència privada.

### A-011-23 · Go/no-go incomplet — RESOLTA

El preflight global exigeix ara el circuit UC-011 reforçat i les taules:

- `historical_invoice_legacy_coverage`;
- `invoice_before_payment_coverage`.

### Estat actual 08/10

| Bloc | Documentat | Implementat | Proves/codi | Evidència entorn |
| --- | --- | --- | --- | --- |
| Builder i fiscalitat històrica | sí | sí | sí | lot real pendent |
| Idempotència material | sí | sí | sí | CI runner pendent |
| Claim únic legacy_id | sí | sí | sí | desplegament sif_pre pendent |
| Preflight numeració/seqüència | sí | sí | sí | sif_pre pendent |
| Preflight per candidat | sí | sí | sí | lot real pendent |
| Cobertura E_FACT | sí | sí | sí | lot real pendent |
| Inventari operatiu | sí | sí | sí | executar lot |
| Reconciliació material | sí | sí | sí | revisió/evidència real pendent |
| Custòdia originals | sí | sí | sí | originals reals pendents |
| Single issuer UC-011 | sí | sí | sí | configurar NIF real |
| Canal productiu gated | sí | sí | sí | secrets/gate/prova real pendents |
| Cut-over llegat | sí | sí | sí | prova sif_pre pendent |
| Multiemissor transversal | sí | no | limitació explícita | fora d'abast |

### Dictamen actualitzat

UC-011 ja no té com a bloquejos de codi els punts principals detectats a l'auditoria.

L'estat correcte és:

> **IMPLEMENTAT TÈCNICAMENT AMB GOVERNANÇA FAIL-CLOSED · PENDENT D'EXECUCIÓ I EVIDÈNCIA REAL A SIF_PRE/PRODUCCIÓ · MULTIEMISSOR TRANSVERSAL FORA D'ABAST.**

No s'ha d'etiquetar com a productiu/tancat fins que existeixin les evidències reals del lot, custòdia, cut-over, gate i reconciliació final.


### A-011-24 · Custòdia productiva inexistent — RESOLTA COM A BOUNDARY FAIL-CLOSED

El CLI de custòdia ja no queda limitat tècnicament a no-production. En producció exigeix HMAC sobre els bytes originals, anti-replay, rol, batch i `HistoricalInvoiceCustodyProductionGate` lligat a UUID/tipus/hash/emissor. La feature continua desactivada per defecte fins que existeixin gate i configuració reals.

### A-011-25 · Evidència material reutilitzable entre entorns — RESOLTA

`HistoricalInvoiceMaterialEvidenceVerifier` rep l'entorn esperat. Una evidència `preproduction` no pot tancar una factura productiva ni a l'inrevés. La promoció del payload continua acreditada per preflight evidence `preproduction`; la reconciliació final de factures productives exigeix evidència material `production` vinculada al UUID/hash productiu i a l'original custodiat.

### A-011-26 · Fingerprint material incomplet — RESOLTA

El `sif_material_hash` inclou ara procedència completa de descomptes i `DS_ORDER`, ordena línies per `ORDRE` i relacions pel contingut projectat i no depèn d'IDs autoincrementals.

### A-011-27 · Preflight reuse podia diferir del processament — RESOLTA

Candidate preflight i importació comparteixen `HistoricalInvoiceMigrationRepository::assertExistingIdempotencyPayloadMatches()`. També es comprova que els claims `E_FACT` pertanyen al mateix UUID/clau i coincideixen exactament amb les inscripcions d'origen.
