# UC-055/19 — Contractes tècnics verificats: API, CLI, cues i dades

**Tall de codi:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (29/10/2026). **Estat:** documentació en PR #1413, no desplegament. La capa documental és compartida amb UC-004, UC-036, UC-078 i UC-080. No substituir els contractes compartits ni el codi: aquest fitxer fixa com es comporta la frontera **al SHA auditat**. [Fitxa i UML](17-fitxa-vigent-i-uml-2026-10-29.md) · [Matriu de traçabilitat](18-matriu-tracabilitat-i-compliment-2026-10-29.md).

## 1. Inventari d'interfícies i disponibilitat

| Interfície | Propietari lògic | Disponibilitat al codi | Font |
| --- | --- | --- | --- |
| `InvoiceService::issueInvoice` → `withPdfJob` | SIF / UC-001 i productors de factura | Implementat, crea/reutilitza job dins transacció fiscal | `sif/src/Service/InvoiceService.php` |
| `InvoiceBeforePaymentDocumentQueueService::ensurePdf` | UC-004 / UC-055 | Implementat; encolat addicional idempotent | `sif/src/Service/InvoiceBeforePaymentDocumentQueueService.php` |
| Worker `run-document-worker.php` | UC-055 / UC-078 | **CLI únicament**, consumeix PDF; execució al hosting no acreditada | `sif/scripts/run-document-worker.php` |
| `POST /api/documents/download.php` | UC-080 / UC-078, consumidor de bytes UC-055 | Codi PHP implementat; HTTP real i activació dels canals pendents | `sif/public/api/documents/download.php` |
| `intranet/ajax/alumnes/sifDocument.php` | INTRANET / UC-080 | `503` mentre `SIF_UC080_DOCUMENT_ENABLED != 1` | `intranet/ajax/alumnes/sifDocument.php` |
| `POST /api/factures/before-payment-document.php` | UC-004 | **SEMPRE `503 UNAVAILABLE` en aquest SHA**: `return` abans de l'autenticador i del codi posterior; la signatura proposada no és operativa | `sif/public/api/factures/before-payment-document.php` |
| `recover-missing-pdf-jobs.php` | UC-055 operació | CLI dry-run per defecte; `--apply` exigeix confirmació d'entorn; no executat aquí | `sif/scripts/recover-missing-pdf-jobs.php` |
| `verify-custodied-pdf-qr.php manifest.json` | QA documental compartida | CLI local, només lectura dels PDF descarregats | `sif/scripts/verify-custodied-pdf-qr.php` |

**No interpretar el simple fitxer PHP com a API pública habilitada.** El document només especifica les rutes i el comportament del codi, no l'enrutament, credencials, gates ni permisos del servidor.

## 2. Descàrrega interna SIF: contracte real

**Endpoint:** `POST /api/documents/download.php`. **Cos JSON mínim** (identificador inventat per a exemple sintàctic, no factura real):

```json
{"document_id": 123}
```

- `document_id`: nombre enter positiu en JSON o cadena decimal canònica; rang de **1 a 2.147.483.647**, màxim 10 dígits, sense zeros inicials. Rebuig independent a `DocumentDownloadId::fromJson`.
- Mètode únic `POST`; cos màxim **131072 bytes**; rebutjar petició més gran abans de connectar amb SQL, validar HMAC o llegir fitxers.
- Autenticador `InternalApiAuthenticator` amb `X-SIF-Key-Id`, `X-SIF-Timestamp`, `X-SIF-Request-Id` UUIDv4, `X-SIF-Actor-Id`, `X-SIF-Actor-Roles`, `X-SIF-Signature`.
- HMAC SHA-256 sobre la concatenació amb salts de línia de **mètode majúscules, path signat configurat, timestamp, request ID minúscules, actor ID, roles normalitzats i SHA-256 hex del cos original**. El path ha de coincidir amb `internal_api.document_signed_path`; verificar anti-replay a `InternalApiRequestRepository`. No documentar ni publicar cap secret real.
- **Ordre de controls:** preflight POST/mida → configuració/BD → HMAC + anti-replay → JSON → ID → scope d'actor/factura → ACL/format PDF → estat `READY|ARCHIVED` → path privat, mida, hash dels bytes i signatura bàsica `%PDF-`/ `%%EOF` → auditoria durable → bytes.
- `InvoiceDocumentAccessService::download` exigeix PDO `ERRMODE_EXCEPTION` i que no hi hagi transacció de l'usuari oberta. Sense registre d'auditoria durable no lliura bytes. Els intents sense document resolt registren `sif_audit_event` quan correspon; amb document resolt, `fiscal_document_access`.
- Política d'entrega actual: **només PDF** per al destinatari. Tot i que el `match` de MIME conté branques XML/QR, la política `canDownload` i la frontera de lectura rebutgen aquests formats. No presentar XML de remissió AEAT com a factura PDF/Facturae lliurable.
- Capçalera de resposta correcta: `Content-Type: application/pdf`, `Content-Length`, `X-SIF-Document-Id`, `X-SIF-Document-Type`, `X-SIF-Invoice-UUID`, `Content-Disposition`. `Cache-Control: private, no-store`, `Pragma: no-cache`, `X-Content-Type-Options: nosniff` per als casos controlats.

**Errors de l'endpoint SIF**, segons fase i causa efectiva (codis possibles, no promesa que totes les rutes els retornin en cada entorn):

| HTTP | Exemples de causa | Resultat segur |
| --- | --- | --- |
| 400 | JSON invàlid / lectura de cos fallida | Sense bytes |
| 401 | HMAC/clau, timestamp, request ID o replay invàlids | Sense bytes; auditoria de denegació no vinculada a una factura si escau |
| 403 | Sense rol/scope autoritzat, format no aprovat, path insegur | Sense bytes; no filtrar informació sensible |
| 404 | ID/document no existeix | Sense bytes |
| 405 | No és POST | `Allow: POST`, sense SQL |
| 409 | Hash/custòdia o signatura de PDF inconsistent | Sense bytes, auditoria de fallada si hi ha document |
| 413 | Cos supera límit | Sense SQL, sense bytes |
| 422 | ID invàlid | Sense bytes |
| 500/503 | SQL, auditoria, permisos de storage o servei indisponible | Resposta 5xx sanejada, sense path ni secret |

El proxy `intranet/ajax/alumnes/sifDocument.php` té un **contracte propi**: requereix gate, sessió i mateix origen; valida ID i forma dels bytes retornats. Mapeja determinats errors SIF a 403/404/409/503 o 502 i no transmet necessàriament literalment el codi SIF. **No** exigir que el proxy i el servei central tinguin taules d'errors idèntiques.

## 3. Ruta de factura prèvia UC-004: contracte INACTIU

En el SHA auditat els primers renglons de `sif/public/api/factures/before-payment-document.php` estableixen `503` i executen `return`. **Aquest és l'únic resultat efectiu.** El codi següent (accions `status` i `download`, camps `uuid_factura`, `document_status`, `download_available`, `job`, etc.) és **codi inabastable** per a peticions actuals.

No registrar l'acció `status` com a funcional al servidor ni provar HMAC/ACL en aquesta ruta com si superés el guard inicial. La solució funcional d'aquesta ruta pertany a UC-004/cutover: qualsevol activació futura requereix revisió de dependències i autorització pròpia, fora de la PR documental #1413.

## 4. Contractes de cua, lease i transaccions

| Operació | Font | Garantia efectiva al codi |
| --- | --- | --- |
| `ensurePending` | `DocumentJobRepository` | Clau única derivada de factura/tipus/versió; valida correlació i identitat immutable, protegeix contra duplicat SQLSTATE `23000`; no rearma `ERROR` |
| `claimNext` | `DocumentJobRepository` | `PENDING` o `RETRY`; `ATTEMPTS < MAX_ATTEMPTS`, `NEXT_ATTEMPT_AT <= ara`; `FOR UPDATE SKIP LOCKED`, passa a `PROCESSING` i incrementa ATTEMPTS |
| `recoverStaleProcessing` | `DocumentJobRepository` | `PROCESSING` amb lease expirada → `RETRY` o `ERROR` segons intents; terminal no es rearma automàticament |
| `processNext` | `FiscalDocumentJobProcessor` | Prioritza reconciliació d'últim intent amb bytes originals publicats; sinó claim, snapshot congelat, read-before-render, publicació privada i commit SQL |
| `complete` | `DocumentJobRepository` | `PROCESSING` de l'ATTEMPT esperat → `COMPLETED` amb `FACTURA_DOCUMENT_ID`, `STORAGE_KEY` i `OUTPUT_HASH`; pèrdua de lease → conflicte |
| `fail` | `DocumentJobRepository` | `PROCESSING` de l'intent esperat → `RETRY` (backoff) o `ERROR`; incidents terminals idempotents |
| Backfill d'outbox | `InvoicePdfJobRecoveryService` | Selecciona factures SIF amb ALTA immutable i sense job/PDF READY; lock sobre factura, revalida, `ensurePending` només en `--apply` |

**Ordre real de `FiscalDocumentJobProcessor::processNext()`:** (1) abans del claim, `recoverPublishedExhaustedJob` intenta completar l'últim intent `PROCESSING` caducat **si els bytes originals ja existeixen i són vàlids**; no consumeix una nova temptativa ni invoca el renderer; (2) en cas contrari, `recoverStaleProcessing` porta les leases expirades a `RETRY` o `ERROR`; (3) reconcilia incidències terminals i reclama el següent job `PENDING/RETRY`; (4) verifica ALTA/snapshot i reutilitza bytes o renderitza; (5) commit `READY/COMPLETED` sota lock. **Lease perduda:** `fail` pot retornar conflicte 409 i el processador respon `status=STALE`, `error_code=DOCUMENT_JOB_LEASE_LOST`; `STALE` és un **resultat del worker, no un valor de `document_job.STATUS`**. Si la recuperació final no té bytes vàlids, el sweeper pot marcar el job `ERROR` sense generar document nou. [Diagrama d'activitat](17-fitxa-vigent-i-uml-2026-10-29.md).

**Límits transaccionals:** (a) factura + outbox PDF en una transacció SQL del productor, quan passa per `InvoiceService`; (b) claim/recovery de job en una altra transacció; (c) escriptura a filesystem privat **fora** d'una transacció SQL; (d) `factura_documents READY` + `document_job COMPLETED` en la mateixa transacció SQL final. **No existeix commit atòmic entre filesystem i MySQL.** La reconstrucció després de caiguda reutilitza bytes verificats en lloc de recrear una factura.

**Límit d'intents:** la migració `2026_09_15_000003_add_functional_audit_control.sql` defineix `document_job.MAX_ATTEMPTS INT NOT NULL DEFAULT 5`; l'algoritme compara `ATTEMPTS >= MAX_ATTEMPTS` amb **el valor persistent del job**, sense imposar un nombre 5 per codi en cada fila. `FiscalDocumentJobProcessor` calcula backoff des de 60 segons amb màxim 3600 segons per defecte (paràmetres configurables al constructor); la disponibilitat real de polls/cron continua no verificada.

**Estats:** `document_job`: PENDING, PROCESSING, RETRY, COMPLETED, ERROR. `factura_documents`: CREATED, READY, ARCHIVED, distingits dels estats del job. `CREATED` no és disponibilitat de bytes; `ARCHIVED` pot permetre lectura històrica sota els mateixos controls de seguretat. Veure diagrama d'estats a UC-055/17.

### 4.1. Identitat versionada del job i representació vigent

**Clau idempotent real:** `DocumentJobRepository::idempotencyKey` calcula `DOCUMENT|<TIPUS>|sha256(uuid_factura + '|' + generator_version)` (conservant el separador literal al material resumit). En conseqüència, la unicitat efectiva és **per factura + tipus de document + versió de generador**, no una promesa global de «un únic PDF per factura per sempre». Repetir exactament la mateixa identitat reutilitza el job existent, fins i tot si el seu estat és `ERROR` terminal; no el rearma. En canvi, una versió nova pot crear un **nou job** per a la mateixa factura quan el productor autoritzat invoca `ensurePending` amb aquella versió.

**Clau de custòdia:** `FiscalDocumentJobProcessor::storageKey` incorpora UUID de factura, tipus, **els primers 16 hex del SHA-256 de GENERATOR_VERSION** i UUID del job. Així dues versions/jobs diferents no comparteixen obligatòriament un path físic; això **no** permet reescriure bytes de la versió antiga ni emetre una factura de nou.

**Quin PDF és l'actual per UC-004?** `InvoiceReadRepository::findDocumentMetadata` i `findDocumentJobs` proporcionen les files ordenades ascendentment per data i ID. `InvoiceBeforePaymentDocumentProjectionService` pren **el darrer PDF/job** d'aquestes llistes, no «qualsevol PDF anterior disponible»:

| Escenari | `project()` (contracte UC-004) | Conseqüència |
| --- | --- | --- |
| Últim job `COMPLETED` vinculat a PDF `READY` o `ARCHIVED` | `document_status=READY`, `download_available=true`, ID vinculat al job | L'estat `ARCHIVED` s'**homogeneïtza a READY** en aquesta projecció, però el fitxer continua `ARCHIVED` a SQL |
| Últim job `PENDING` o `RETRY`, tot i existir un PDF `READY` anterior | Torna l'estat del job i `download_available=false`, sense ID descarregable | No promociona una representació antiga com si fos l'actual |
| Sense cap job, amb últim PDF `READY` o `ARCHIVED` | Fallback `READY`, amb ID i disponibilitat | Excepció de compatibilitat només si **no hi ha job** |
| Sense cap job, últim PDF `CREATED` i anterior `READY` | `CREATED`, sense descàrrega; el document més nou substitueix l'antic en la projecció | No es busca cap PDF antic per fer-lo passar per actual |
| Últim job `COMPLETED` però enllaç nul, absent, amb TIPUS no PDF o ESTAT no READY/ARCHIVED | `ERROR`, sense descàrrega | No declarar complet un document únicament per l'estat del job |

`assertCurrentDownload()` exigeix que l'ID sol·licitat coincideixi amb aquest **ID actual** i, si no, falla amb conflicte 409. **IMPORTANT:** aquesta restricció és part del camí intern de la **ruta UC-004 actualment inabastable per `503+return`**. No atribuir-la a `POST /api/documents/download.php` (UC-080), que autoritza el `document_id` aportat segons **scope de factura, tipus PDF, `READY|ARCHIVED`, hash i auditoria**, sense executar `assertCurrentDownload`. Per tant, la política de representació vigent **no equival** a una prohibició global de llegir un PDF històric autoritzat.

**Dos read models amb fallback no idèntic:** `InvoiceReadRepository::latestPdfStatus()` retorna l'últim `document_job.STATUS` i, **si no hi ha job**, només fa fallback SQL amb `factura_documents.ESTAT='READY'`; en canvi `InvoiceBeforePaymentDocumentProjectionService::project()` accepta també el fallback **`ARCHIVED`**. Aquesta asimetria és de **codi constatat**, no d'HTTP verificat ni defecte automàtic. Documentar quin lector usa cada pantalla i acceptar explícitament la diferència o corregir-la en una tasca funcional separada.

**Backfill conservador:** `InvoicePdfJobRecoveryService` exclou de l'alta de jobs de recuperació les factures que ja tenen **qualsevol job PDF, independentment de `GENERATOR_VERSION`**. L'actualització de versió documental, si s'autoritza, s'ha de governar a nivell de productor/versió i **no** inferir-la d'un `recover-missing-pdf-jobs.php --apply` que només repara l'absència total del job.

**Proves de referència:** `sif/tests/run-uc055-document-availability-no-db.php` ja comprova `PENDING` nou davant `READY` vell, `CREATED` nou davant `READY` vell i `ARCHIVED` sense job; aquests són casos **no-DB** de la projecció, no d'un endpoint HTTP habilitat. Completar la matriu UC-055/18 amb la política transversal i la diferència amb UC-080.

## 5. Model de dades i migracions

| Taula | Camps rellevants / restricció | Migració canònica inicial |
| --- | --- | --- |
| `factura` | `UUID_FACTURA` i identificació fiscal | `sif/database/migrations/2026_06_02_000001_create_sif_core.sql` |
| `factura_registres` | `ALTA`, `PAYLOAD_JSON`, `HASH_FACT`, `HASH_FACT_ANT` per verificar snapshot | mateixa migració inicial, més migracions evolutives compartides |
| `factura_documents` | Base: `ID`, `UUID_FACTURA` FK, `TIPUS`, `PATH_FITXER`, `HASH_FITXER`, `ESTAT`; extensió: `STORAGE_REF`, `DOCUMENT_VERSION`, `QR_URL`, `QR_DATA_HASH`, `VERIFACTU_TEXT` (nullables) | `2026_06_02_000001_create_sif_core.sql` **i** `2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql` |
| `document_job` | `UUID_JOB` UNIQUE; `IDEMPOTENCY_KEY` UNIQUE; `GENERATOR_VERSION`, lease, intents, metadata document i hash | `2026_09_15_000003_add_functional_audit_control.sql` |
| `fiscal_document_access` | `FACTURA_DOCUMENT_ID`, `UUID_FACTURA`, resultat, rol/actor, request/correlació | `2026_09_15_000003_add_functional_audit_control.sql` |
| `sif_audit_event` | Audit d'intents sense document resolt | `2026_09_15_000003_add_functional_audit_control.sql` |
| `errors_verifactu` | Incidents terminals documentals; el lookup per `IDEMPOTENCY_KEY` necessita la columna i l'índex UNIQUE evolutius | Base: `2026_06_02_000001_create_sif_core.sql`; ampliació **obligatòria**: `2026_09_29_000010_add_incident_lifecycle.sql` |

**Distinció entre esquema i escriptura real:** `GENERATOR_VERSION` viu a `document_job`, i la migració evolutiva **sí incorpora** `factura_documents.DOCUMENT_VERSION` nullable. Però `DocumentRepository::registerDocument()` al SHA auditat fa `INSERT` exclusivament de `UUID_FACTURA,TIPUS,PATH_FITXER,HASH_FITXER,ESTAT`; no escriu `STORAGE_REF`, `DOCUMENT_VERSION`, `QR_URL`, `QR_DATA_HASH` ni `VERIFACTU_TEXT` en aquest camí. `DocumentAccessRepository` llegeix `STORAGE_REF` i, si és buit, empra `PATH_FITXER`. El job conserva la versió i referència documental, però la **completesa de metadata estesa per a cada productor** no està verificada. Sense prova d'aplicació de la migració `2026_09_16...` al servidor, fins i tot el SELECT que exigeix `STORAGE_REF` pot fallar. **Acció pendent:** comprovar DDL real per entorn i decidir/validar la política d'emplenament de camps opcionals abans d'afirmar-ne cobertura.

**Dependència per iniciar el worker:** `FiscalDocumentJobProcessor::processNext()` consulta els incidents terminals encara no registrats mitjançant `DocumentJobRepository::findTerminalErrorsWithoutIncident()`. Aquesta consulta fa un `LEFT JOIN errors_verifactu` utilitzant `e.IDEMPOTENCY_KEY = CONCAT('DOCUMENT_JOB_ERROR|', j.UUID_JOB)`. La columna **no existeix** en la taula inicial `errors_verifactu`; la crea la migració d'incidències de **29/09/2026** juntament amb la restricció UNIQUE. Si no està aplicada al servidor, la consulta pot fallar fins i tot sense errors terminals nous. **NO-GO** fins a comprovar la columna i l'índex reals. Això és un prerequisit DDL de la UC-055, no autorització per executar la migració.

La presència de DDL a Git no acredita que s'hagi aplicat a `sif_dev`, `sif_test`, `sif_pre` ni `factures`. Verificar la BD real amb consultes de només lectura abans de cap execució del worker.

## 6. CLI, diagnòstic i límits

- **`php sif/scripts/run-document-worker.php`**: CLI únicament, consumeix un job PDF per invocació; retorna JSON amb resultat o IDLE i codi de sortida. La periodicitat real/cron no consta validada; **no executar contra cap BD no autoritzada**.
- **`php sif/scripts/recover-missing-pdf-jobs.php --limit=N`**: dry-run per defecte (límit 1–500, per defecte 100); `--apply --confirm-env=ENV` és una **mutació SQL**, només amb entorn confirmat, autorització i preflight.
- **`php sif/scripts/verify-custodied-pdf-qr.php manifest.json`**: només lectura local dels bytes descarregats; el manifest exigeix 1–20 documents, fitxer local, `sha256`, `bytes`, `expected_url`, `qr_size_mm`. **No autentica la procedència de la metadata aportada**; cal conservar extracció SIF autoritzada de hash/URL/mida.
- **`verify-verifactu-document-runtime.php`**: crea/esborra sonda a la custòdia; no és preflight read-only.
- **`verify-pdf-qr-matrix.php`**: genera directori de resultats sintètics; `--render-only` no acredita lectura òptica.
- **`probe-pdf-readback-tools.php`**: comprova presència d'eines; **no figura al manifest PAY**, no publicar-lo com a endpoint permanent.

Seguir [UC-055/20 runbook i evidències](20-pla-proves-i-operacio-2026-10-29.md) i [UC-055/21 — vinculació al SIF global i schema real](21-vinculacio-sif-declaracio-i-preflight-schema-2026-10-29.md) i [issue #1087](https://github.com/orgmeriemprismacat-del/verifactu/issues/1087). No assumir accés SSH al hosting: el pla de desplegament real és FTP i autorització separada.

## 6.1. Frontera amb UC-011: documents originals de factures històriques

**Dos circuits diferents, tots dos amb emmagatzematge privat, que no s'han de confondre:**

| Cas | Servei i elegibilitat | Metadata creada / reutilitzada | Efecte fiscal |
| --- | --- | --- | --- |
| PDF ordinari nou després d'ALTA SIF | `InvoiceService` → `document_job` → `FiscalDocumentJobProcessor` (PDF) | `factura_documents.ESTAT=READY`; el job conserva `GENERATOR_VERSION`, `STORAGE_KEY` i `OUTPUT_HASH` | Emissió fiscal ja feta pel productor; retry PDF **no** genera nou RF |
| Recuperació d'outbox PDF absent | `InvoicePdfJobRecoveryService`; exclou `ESTAT_FACTURA=HISTORICAL`, `ESTAT_AEAT=NO_VERIFACTU` i `SOURCE_CHANNEL=MIGRACIO/MIGRATION`; exigeix ALTA i absència de job/PDF READY | `ensurePending` només en apply governat; no substitueix un PDF ja READY | No reemet, no crea ALTA nova |
| Custòdia d'un document històric original | `HistoricalInvoiceDocumentCustodyService` via `sif/scripts/custody-historical-invoice-document.php`; exigeix `HISTORICAL + NO_VERIFACTU` i valida bytes de l'original d'origen | `factura_documents.ESTAT=ARCHIVED` amb `STORAGE_REF`; suporta PDF o XML històric, detecta hash contradit i evita duplicació | **No** crea factura fiscal actual, ni PDF sintètic nou, ni registre VeriFactu |

El **service històric sí escriu `STORAGE_REF`** en el seu camí, mentre `DocumentRepository::registerDocument` ordinari no emplena els cinc camps evolucionats. Això **no** prova que qualsevol consumidor pugui descarregar l'XML històric: `InvoiceDocumentAccessService` aplica la política PDF-only i ACL pròpies de la consulta actual. No confondre el fet de **custodiar** un XML anterior amb haver-lo aprovat com a **format de lliurament** general.

**Evidència de codi (SHA auditat):** `sif/src/Service/InvoicePdfJobRecoveryService.php` (predicats del SELECT), `sif/src/Service/HistoricalInvoiceDocumentCustodyService.php` (guard de factura, INSERT/UPDATE `ARCHIVED/STORAGE_REF`) i `sif/scripts/custody-historical-invoice-document.php` (CLI de custòdia, bloqueja producció). **No s'ha executat cap migració ni custòdia històrica real.** La definició exacta i les proves de la importació històrica corresponen a **UC-011**, fora d'aquesta PR.

## 7. Propietat i dependències

- UC-055: job, productor/worker, retries, custòdia i relació de metadata; no regula el pagament ni emet ALTA nou.
- UC-001/004/005/014/023 i altres productors: origen de l'emissió SIF i snapshots; document no resol inconsistències d'emissió.
- UC-036/078: representació PDF, format, QR i versió; reutilitzar decisions [DEC-UC078-FORMATS](../../../00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md) i [DEC-PDF-QR-FINAL](../../../00-control/01-governanca/DEC-PDF-QR-FINAL-2026-10-12.md).
- UC-007/080: consulta, permisos d'accés i auditories; no convertir un job completat en dret de descàrrega.
- UC-049/058: notificacions; no inferir enviament ni adjunt des de `READY`.
- UC-008/060: incidències i observabilitat transversal; no deduplicar logs amb un «nou» event fiscal de factura.

**Veredicte:** contractes documentats sobre fonts de GitHub, **NO VERIFICATS en HTTP/hosting**. Aquesta peça és interna d'enginyeria i no una declaració responsable independent.
