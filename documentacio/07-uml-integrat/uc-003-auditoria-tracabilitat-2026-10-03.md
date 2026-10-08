# UC-003 — Auditoria exhaustiva i matriu de traçabilitat

**Data:** 08/10/2026  
**Branca de treball:** `audit/uc-003-2026-10-07-delivery`  
**Abast:** fitxa funcional, PHP/JS real, classes, seqüències, activitats per superfície, persistència, proves, runtime i mancances del processament asíncron Redsys.

## 1. Resultat executiu

A l'inici de l'auditoria, UC-003 tenia:
- fitxa funcional genèrica v1.1;
- fitxa/UML integrat;
- codi SIF asíncron real;
- proves reals;
- **però no** tenia fitxers separats de classes ACTUAL/FINAL, seqüències ACTUAL/FINAL, activitats per superfície ni auditoria de traçabilitat pròpia.

Aquesta passada crea el paquet separat, reconcilia la fitxa amb el codi actual i endureix dues condicions de consistència del worker.

### Estat per bloc

| Bloc | Documentat | Implementat | Verificat | Pendent |
| --- | --- | --- | --- | --- |
| Fitxa funcional específica | sí, actualitzada en aquesta branca | n/a | contrastada amb codi | revisió funcional final |
| UML integrat | sí | n/a | contrastat | actualitzar quan canviï runtime |
| Classes ACTUAL/FINAL | sí, nou | n/a | contrast estàtic | render/evidència si es requereix |
| Seqüències ACTUAL/FINAL | sí, nou | n/a | contrast estàtic | runtime real |
| Activitats per superfície | sí, 8 superfícies | n/a | contrast estàtic | JS candidat/runtime |
| Callback SIF | sí | sí | proves existents | preproducció Redsys |
| Dedupe callback/job | sí | sí | proves existents | evidència preprod |
| Worker/cua | sí | sí | evidència històrica PR #156; revalidació del SHA actual pendent perquè Actions no executa steps | runtime/preproducció |
| Resultat terminal complet | sí | sí | evidència històrica + prova present al SHA actual | CI/preproducció |
| Fencing `LOCKED_BY` | sí | sí | evidència històrica + prova present al SHA actual | CI/preproducció |
| Handlers CURS/PACK/GRUP/REGAL/USOC | sí | sí | suites existents per diferents nivells | preprod per canal |
| Fund allocation CURS/PACK | sí | sí | proves prèvies del projecte | evidència Redsys real |
| JS web ACTUAL | sí | sí | lectura estàtica | n/a per callback |
| JS pay candidat | sí | **asset versionat 08/10** | contract-test afegit | desplegament real pendent d'evidència |
| Callback llegat | sí | sí | lectura estàtica | retirar després cutover |
| Factura preexistent | sí com a risc | **no acreditat de forma general** | no | P0 abans de casos "factura abans de pagar" |
| Worker operatiu | scripts/preflight sí | codi sí | lectura estàtica | cron/supervisor/config/alertes reals |

## 2. Traçabilitat de la documentació

| Peça | Abans 03/10 | Després 03/10 |
| --- | --- | --- |
| `documentacio/06-fitxes-funcionals/uc-003.md` | genèrica / draft | específica i reconciliada |
| `uc-003-processar-cobrament-redsys-asincron.md` | existent | reconciliat amb troballes actuals |
| `uc-003-classes-actual-final.md` | no existia | creat |
| `uc-003-sequencies-actual-final.md` | no existia | creat |
| `uc-003-activitats-actual-final.md` | no existia | creat |
| `uc-003-inventari-codi-php-js-actual-final-2026-10-03.md` | no existia | creat |
| `uc-003-auditoria-tracabilitat-2026-10-03.md` | no existia | creat |

## 3. Traçabilitat executable

### 3.1 Recepció

| Responsabilitat | Codi | Estat |
| --- | --- | --- |
| endpoint | `sif/public/api/redsys/callback.php` | IMPLEMENTAT |
| HMAC/envelope | `RedsysSignatureValidator` | IMPLEMENTAT |
| correlació intenció | `RedsysCallbackService` + `RedsysPaymentIntentRepository` | IMPLEMENTAT |
| notificació/dedupe | `RedsysNotificationRepository` | IMPLEMENTAT |
| job asíncron | `RedsysCallbackQueueRepository::enqueue` | IMPLEMENTAT |

### 3.2 Processament asíncron

| Responsabilitat | Codi | Estat |
| --- | --- | --- |
| claim | `RedsysCallbackQueueRepository::claimNext` | IMPLEMENTAT |
| stale recovery | `recoverStaleLocks` | IMPLEMENTAT |
| dispatch | `RedsysCallbackDispatcher` | IMPLEMENTAT |
| CURS | `RedsysCourseInvoiceService` | IMPLEMENTAT |
| PACK | `RedsysPackInvoiceService` | IMPLEMENTAT |
| GRUP | `RedsysGroupInvoiceService` | IMPLEMENTAT |
| REGAL | `RedsysGiftInvoiceService` | IMPLEMENTAT |
| USOC alumne | `RedsysUsocInvoiceService` | IMPLEMENTAT |
| sync posterior | `RedsysLegacySyncingProcessor` | IMPLEMENTAT/PARCIAL segons variant |
| retry/incident | `RedsysCallbackWorker` | IMPLEMENTAT |
| worker ownership terminal | repository + worker | **IMPLEMENTAT 03/10** |
| completed result contract | worker | **IMPLEMENTAT 03/10** |

## 4. Traçabilitat PHP/JS

### PHP llegat/candidat

- `codi-drive/web-actual/pagina_efectuar_pagament_automatic.php`
- `codi-drive/web-actual/realitzaPagamentAutomatic.php`
- `codi-drive/web-actual/PagamentCursAutomatic.php`
- `codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php`
- `codi-drive/pay-prisma-cat-canvis-verifactu/SifRedsysCourseIntentClient.php`
- `codi-drive/pay-prisma-cat-canvis-verifactu/doit.php`

### JavaScript

- localitzat: `codi-drive/web-actual/js1619773569/mostrarEfectuarPagamentAutomatic.js`;
- versionat: `codi-drive/pay-prisma-cat-canvis-verifactu/js/mostrarEfectuarPagament.js`; contract-test de referència i absència d'autoritat de servidor.

**Conclusió:** no hi ha JS necessari al callback SIF. La mancança JS és del pont de frontend candidat, no del processador asíncron servidor.

## 5. Correccions de codi aplicades

### UC03-FIX-01 — no marcar `PROCESSED` un resultat incomplet

**Problema observat:** `RedsysCallbackWorker::runOne()` acceptava qualsevol `array` retornat pel processador i `markProcessed()` permetia persistir `UUID_FACTURA`/`UUID_PAYMENT` nuls.

**Risc:** cua terminal aparentment correcta sense prova de factura+cobrament, fet que trenca la reconstrucció i podria provocar falsos positius de confirmació.

**Correcció:** `assertCompletedResult()` exigeix:
- `ok === true`;
- `uuid_factura` string no buit;
- `uuid_payment` string no buit.

Si falla, el cas es tracta com conflicte funcional i deriva a `INCIDENT`.

### UC03-FIX-02 — fencing del propietari del job

**Problema observat:** `markProcessed`, `markRetry` i `markIncident` comprovaven només `STATUS='PROCESSING'`. Un worker A caducat podia acabar després que B hagués recuperat i reclamat el mateix job.

**Risc:** A podia modificar l'estat d'un job propietat de B.

**Correcció:** les transicions terminals accepten `workerId` i el worker real executa l'UPDATE amb `LOCKED_BY = workerId`. Un conflicte de pèrdua de propietat es propaga sense convertir el job del worker nou a retry/incident.

**Compatibilitat:** `workerId` és obligatori al claim i a totes les transicions terminals; no existeix bypass nullable del fencing.

### UC03-FIX-03 — factura UC-004 prèvia + cobrament Redsys

**Problema:** una clau idempotent Redsys no reutilitza una factura UC-004 emesa amb una altra clau.  
**Correcció:** nou `RedsysCoveredInvoicePaymentService`, precondició transaccional de `PaymentService`, guard específic de `InvoiceService` i mutex persistent compartit `invoice_origin_guard` per `(SOURCE_TYPE,SOURCE_ID)`. `fact_rels` continua aportant la relació fiscal/origen, però la mutual exclusion ja no depèn de gap locks ni del nivell d'aïllament de MySQL. Els orígens es deduplicen i ordenen abans de bloquejar-se. El ledger CURS accepta ara pagaments parcials contra una factura completa existent, mantenint una sola factura fiscal. L'estat de factura parcial canònic és `PARTIAL`; `PARTIALLY_PAID` queda restringit a la projecció de sincronització llegada. El resolver, a més, exigeix `CHARGE/REDSYS/REDSYS`, `PAYMENT|REDSYS|ORDER:<DS_ORDER>`, `provider_ref=DS_ORDER`, IDPAG/import coincidents amb snapshot i `movement_date` determinista.

### UC03-FIX-04 — IDPAG de CURS ambigu al snapshot llegat

**Problema observat:** `LegacyCourseSnapshotRepository` feia `fetch()` de la primera inscripció elegible per `IDPAG`, mentre el flux llegat `PagamentCursAutomatic` només accepta el cas quan `num_rows() == 1`. A més, UC-25a documenta que `IDPAG` **no és una clau globalment única** i pot aparèixer en operacions compartides o repetides legítimes.

**Risc:** si dues files de CURS elegibles comparteixen accidentalment el mateix `IDPAG`, el port SIF podia congelar arbitràriament la primera inscripció i projectar factura/cobrament sobre l'origen equivocat.

**Correcció:** la consulta CURS incorpora un guard correlacionat `COUNT(*) = 1` sobre les files elegibles `INSC CURS ∈ {0,1,M}` i `LIMIT 1`. Zero o més d'una fila fallen tancat amb conflicte “not found or ambiguous”. Aquesta regla és **específica del handler CURS** i no converteix `IDPAG` en clau única global per PACK/GRUP/altres variants.

**Prova:** `testLegacyCourseSnapshotRejectsAmbiguousEligibleIdpag` crea dues files MySQL elegibles amb el mateix IDPAG i exigeix 409 abans de carregar el curs o emetre cap factura.

### UC03-FIX-05 — processador directe de preproducció sense resolver UC-004

**Problema observat:** `verify-redsys-course-preproduction.php --execute` delega a `process-redsys-course.php`. Aquest script instanciava `InvoiceService` sense `InvoiceBeforePaymentCoverageRepository` i `RedsysCourseInvoiceService` sense `RedsysCoveredInvoicePaymentService`, tot i que el worker de cua principal sí estava cablejat correctament.

**Risc:** una verificació/execució directa en test o preproducció podia saltar-se la resolució de factura UC-004 prèvia i emetre una factura Redsys nova per la mateixa inscripció, precisament en l'entorn destinat a validar el rollout.

**Correcció:** el processador directe comparteix ara `InvoiceBeforePaymentCoverageRepository`, crea `PaymentService`, injecta el repositori a `InvoiceService` i injecta `RedsysCoveredInvoicePaymentService` al handler CURS. `preflight-redsys-course.php` exigeix `invoice_before_payment_coverage` i `invoice_origin_guard`. Els tests de script/preflight/boundary comproven explícitament aquest wiring.

### UC03-FIX-06 — preview/processador CURS rellegien la BD llegada després del TPV

**Problema observat:** tot i que el worker real usa `redsys_payment_intent.SNAPSHOT_JSON`, `preview-redsys-course.php` i `process-redsys-course.php` reconstruïen l'operació amb `LegacyCourseSnapshotRepository::loadByIdpag()` sobre la BD llegada viva. PACK ja seguia el patró correcte de snapshot congelat.

**Risc:** una dada llegada modificada després de crear la intenció podia fer que la prova de preproducció facturés/previsualitzés un estat diferent del que el worker productiu processaria. A més, el processador directe exigia connexió legacy fins i tot sense `--sync-legacy`.

**Correcció:** preview i processador CURS carreguen ara `RedsysPaymentIntentRepository::findByDsOrder()`, exigeixen `SOURCE_TYPE=CURS`, decodifiquen `SNAPSHOT_JSON` i el processador crida `issueFromIntentSnapshot()`. La connexió legacy només s'obre quan es demana `--sync-legacy`; l'outbox de notificació parteix també del snapshot congelat. Els contract tests impedeixen tornar a `issueFromValidatedNotification()`/lectura legacy per a l'emissió de preproducció.

### UC03-FIX-07 — artefactes operatius del worker

**Problema:** hi havia worker CLI i preflight, però no una forma versionada d'acreditar health, periodicitat o configuració de servei.

**Correcció 08/10:** afegits `verify-redsys-callback-queue-health.php`, plantilles `systemd` service/timer, variables de runtime d'exemple i runbook de preproducció/cutover. El health és read-only i comprova stale processing, PROCESSING sense propietari i PROCESSED sense factura/payment.

### UC03-FIX-08 — solapament UC-004 a variants no CURS

**Problema:** PACK, GRUP i USOC_ALUMNE també contenen relacions `INSCRIPCIO`; una factura UC-004 prèvia podia existir encara que només CURS tingués resolver.

**Correcció final 08/10:** PACK, GRUP i USOC injecten el mateix `RedsysCoveredInvoicePaymentService` que CURS. El resolver exigeix cobertura completa de totes les `INSCRIPCIO`, un únic `UUID_FACTURA`, total contractual coincident i conjunt exacte `SOURCE_ID → TOTAL` de línies. Si tot coincideix registra/reutilitza el CHARGE sobre la factura existent; cobertura parcial, UUIDs diferents o contracte incompatible → 409. REGAL queda fora perquè el seu origen és `REGAL`.

### UC03-FIX-09 — autoritat immutable en previews/processadors directes

**Problema:** CURS, GRUP, REGAL i USOC tenien scripts auxiliars que podien reconstruir des de legacy després del TPV.

**Correcció 08/10:** els scripts directes carreguen la intenció per `DS_ORDER`, validen `SOURCE_TYPE` i consumeixen `SNAPSHOT_JSON`. PACK ja seguia aquest patró. Els selectors manuals de REGAL/USOC passen a ser expectatives de control, no font d'autoritat.

### UC03-FIX-10 — JS candidat versionat

**Correcció 08/10:** incorporat `codi-drive/pay-prisma-cat-canvis-verifactu/js/mostrarEfectuarPagament.js` i `RedsysCourseCandidateAssetTest`.

### UC03-FIX-11 — reutilització UC-004 multiorigen estricta

**Correcció 08/10:** `RedsysCoveredInvoicePaymentService` deixa de ser específic d'una única inscripció CURS. Ara:
1. bloqueja tots els orígens `INSCRIPCIO` en ordre canònic;
2. exigeix un claim per cada origen;
3. exigeix que tots els claims apuntin al mateix `UUID_FACTURA`;
4. comprova `EMESA_ABANS_COBRAMENT=1` i factura `ISSUED`;
5. compara total contractual i conjunt exacte de línies `SOURCE_ID/TOTAL`, rebutjant línies extra no `INSCRIPCIO`;
6. reutilitza primer un payment equivalent per idempotency/DS_ORDER;
7. només per un payment nou comprova saldo pendent i registra el CHARGE.

**Efecte:** un retry del mateix DS_ORDER sobre factura ja `PAID` es reutilitza; una ordre nova sobre saldo 0 continua rebutjada. La cobertura UC-004 és autoritativa sobre quina factura prèvia correspon als orígens; el resolver no torna a decidir el receptor fiscal a partir del perfil/snapshot de pagament.

**Proves:** `RedsysMultiOriginCoveredInvoicePaymentTest` i `RedsysVariantCoveredInvoiceReuseTest`.

### UC03-FIX-12 — evidència exacta d'orígens congelats

**Problema:** el verificador transversal acreditava nombre d'orígens i cobertura completa, però no demostrava que els `SOURCE_ID` persistits fossin exactament els mateixos que els del `SNAPSHOT_JSON`.

**Correcció 08/10:** `RedsysCallbackEvidenceVerifier` llegeix internament el snapshot de la intenció, n'extreu les `INSCRIPCIO` esperades per CURS/PACK/GRUP/USOC, i compara el conjunt ordenat amb `fact_rels` i, quan la factura és UC-004, amb `invoice_before_payment_coverage`. El snapshot no es retorna a la sortida.

Nous checks:
- `invoice_origin_set_matches_snapshot`;
- `uc004_coverage_complete_if_reused` exigeix també coincidència exacta de conjunts;
- resum `origin_set_matches_snapshot`.

La prova negativa altera `fact_rels` i exigeix `ok=false`.

## 6. Proves

### Ja existents i revisades

- `RedsysAsyncFlowTest::testAuthorizedCallbackIsProcessedAsynchronouslyFromSnapshot`;
- `RedsysAsyncFlowTest::testTwoConnectionsCannotClaimSameJob`;
- `RedsysCallbackTest`: duplicat, contradicció, amount mismatch, IDPAG extern, payload normalitzat, cèntims i denegació;
- `RedsysCallbackWorkerTest`: processament, retry, incidències, rollback, redacció, stale locks i intents màxims.

### Afegides 03/10–04/10

1. `testIncompleteSuccessfulResultBecomesIncident`
   - processor retorna `ok=true` però sense `uuid_payment`;
   - expectativa: `INCIDENT`, sense UUID terminals a la cua.

2. `testPreviousWorkerCannotFinalizeReclaimedJob`
   - worker A reclama;
   - lock caduca;
   - worker B reclama;
   - A intenta `markProcessed`, `markRetry` i `markIncident`;
   - expectativa: 409 en els tres casos i `LOCKED_BY=worker-b`.

3. `RedsysCourseCoveredInvoicePaymentTest` — bloc UC-004→Redsys:
   - reutilització de factura emesa abans de cablejar el resolver;
   - cobrament complet idempotent sobre una sola factura;
   - parcial 50+70 amb `PARTIAL → PAID`;
   - sobrepagament rebutjat sense segon CHARGE;
   - guard contra nova emissió quan UC-004 ja cobreix l'origen.

4. Contracte Redsys cobert:
   - rebutja moviment diferent de `CHARGE/REDSYS/REDSYS`;
   - exigeix `movement_date` determinista;
   - rebutja import diferent del snapshot;
   - rebutja idempotency key no canònica;
   - rebutja `provider_ref != DS_ORDER`;
   - rebutja IDPAG diferent del snapshot.

5. Concurrència UC-003↔UC-004:
   - `testOriginMutexSerializesUc004AndRedsysAtReadCommitted`;
   - dues connexions MySQL, `READ COMMITTED`, `innodb_lock_wait_timeout=1`;
   - la segona connexió no pot adquirir el mateix `invoice_origin_guard` mentre la primera manté la transacció;
   - després del rollback/alliberament, la segona connexió adquireix el mutex normalment.

6. Contracte operatiu:
   - `RedsysCoveredInvoiceWorkerContractTest` comprova wiring del resolver i taules requerides pel preflight;
   - els preflights UC-004 SIF i legacy exigeixen també `invoice_origin_guard`.

**Estat de verificació 03/10:** les dues proves noves i tota la classe `RedsysCallbackWorkerTest` han passat al workflow **SIF checks #1204**. El job global acaba vermell amb **919 passed / 6 failed**, però les sis fallades són de baseline i es reprodueixen idènticament al PR #136, que parteix del mateix SHA base i no incorpora aquests canvis UC-003:
- 5 proves PACK de boundary/privacitat/transports;
- `RedsysSignatureValidatorTest::testValidNotificationDecodesAndNormalizesSignedPayload`, per un hash esperat desactualitzat/diferent.
Per tant, el hardening UC-003 d'aquest PR queda **VERIFICAT EN PROVES ESPECÍFIQUES**; el CI global continua bloquejat per baseline i no es presenta com a verd.

## 7. Mancances per severitat

### P0 — abans de rollout d'escenaris afectats

**GAP-003-P0-01 · factura fiscal preexistent — IMPLEMENTAT I ENDURIT / CI EXECUTABLE I PREPRODUCCIÓ PENDENTS.**  
Per CURS amb cobertura UC-004, `RedsysCoveredInvoicePaymentService`:
- resol `invoice_before_payment_coverage` per `INSCRIPCIO`;
- valida factura `ISSUED`, `EMESA_ABANS_COBRAMENT=1`, total contractual i línia única;
- registra/reutilitza `PAYMENT|REDSYS|ORDER:<DS_ORDER>` sobre el `UUID_FACTURA` existent;
- comprova saldo pendent sota lock i rebutja sobrepagament;
- suporta 50+70 sobre una factura de 120 sense nova emissió;
- deixa el guard de cobertura fora del payload/hash fiscal per compatibilitat amb reintents antics;
- valida de forma autònoma la identitat del cobrament (`DS_ORDER`, idempotency key, provider_ref, IDPAG, import i semàntica CHARGE/REDSYS/REDSYS);
- exigeix `movement_date` determinista;
- serialitza UC-004 i Redsys sobre `invoice_origin_guard`, amb adquisició canònica de locks, i després revalida cobertura/`fact_rels`; UC-004 adquireix el mutex abans de seqüència/cadena fiscal per evitar l'ordre invers de locks, i fa rollback si ja hi ha factura Redsys `ISSUED`;
- inclou prova de dues connexions MySQL a `READ COMMITTED` perquè la garantia no depengui de gap locks;
- inclou un contract test que exigeix `origin mutex → fiscal sequence → chain` dins `InvoiceService`;
- quan la cobertura ja existeix, el CHARGE bloqueja la fila UNIQUE de `invoice_before_payment_coverage` i factura/línia; `invoice_origin_guard` queda reservat a la serialització de les rutes competidores d'emissió.
La generalització a altres variants continua sent una decisió específica de cada UC.

### P0 restant

**GAP-003-P0-02 · cutover real.**  
Mentre `doit.php`/`realitzaPagamentAutomatic.php` estiguin actius, el llegat pot continuar escrivint factures i inscripcions. Cal executar i evidenciar pausa → drain → MerchantURL SIF → 410/retirada.

### P1

**GAP-003-P1-01 · JS candidat — CODI TANCAT / DESPLEGAMENT PENDENT.** L'asset ja està versionat i contract-testat; falta acreditar que el fitxer desplegat correspon al SHA auditat.

**GAP-003-P1-02 · worker runtime — ARTEFACTES TANCATS / EVIDÈNCIA PENDENT.** Hi ha health, plantilles systemd i runbook; cal acreditar instal·lació real, worker IDs, freqüència, restart, alertes i observabilitat.

**GAP-003-P1-03 · variants i factura prèvia — TANCAT EN CODI / EVIDÈNCIA PENDENT.** CURS/PACK/GRUP/USOC reutilitzen estrictament UC-004 quan el contracte congelat coincideix; REGAL té origen propi. CURS/PACK mantenen allocation quantitativa i GRUP/USOC conserven els seus efectes específics.

**GAP-003-P1-04 · preproducció.** Els cinc canals queden alineats amb snapshot congelat en el camí productiu/directe aplicable; continua pendent executar callback real amb Redsys, duplicat, retry, lock stale, parcial/complet i error posterior al commit.

**GAP-003-P1-05 · semàntica IDPAG transversal.** `IDPAG` no és unicitat global. CURS ara exigeix exactament una inscripció elegible per IDPAG; mantenir aquesta regla separada dels casos compartits de PACK/GRUP i usar `DS_ORDER` + ledger per-inscripció per a la traça econòmica.

### P2

- mètriques de latència de cua i antiguitat del job;
- runbook de replay/reconciliació;
- evidència exportable que uneixi intenció → notificació → job → factura → payment → assignacions → sync.

## 8. Casos de prova operatius obligatoris

| ID | Escenari | Resultat esperat |
| --- | --- | --- |
| RC-03-01 | callback autoritzat sense factura prèvia | una factura + un payment; job PROCESSED |
| RC-03-02 | factura prèvia compatible | cap segona factura; payment aplicat a l'existent |
| RC-03-03 | callback duplicat exacte | un sol efecte econòmic/fiscal |
| RC-03-04 | callback contradictori | 409 + incidència; cap efecte nou |
| RC-03-05 | error tècnic handler | RETRY amb backoff |
| RC-03-06 | 409/422 handler | INCIDENT |
| RC-03-07 | resultat sense uuid_payment | INCIDENT |
| RC-03-08 | A stale / B reclaims / A finishes | A no pot tocar job de B |
| RC-03-09 | pagament parcial → següent pagament | totals acumulats sense duplicats |
| RC-03-10 | commit SIF correcte + sync llegada falla | no repetir CHARGE/factura; retry/reconciliació idempotent |
| RC-03-11 | cutover drain | sessions antigues drenen, noves van només al SIF |
| RC-03-12 | variant CURS/PACK/GRUP/REGAL/USOC | traça completa segons contracte propi |

## 9. Criteri de tancament

### Auditoria tècnica/documental
Es pot considerar tancada quan:
- fitxa, classes, seqüències, activitats i inventari estan reconciliats;
- CI del head passa;
- no queda cap troballa de codi sense classificar.

### Implementació funcional general
No es considera tancada per al conjunt de casos Redsys mentre:
- la ruta de factura preexistent no tingui CI/preproducció/evidència;
- el JS candidat no estigui traçat si forma part del desplegament;
- no hi hagi evidència dels variants requerits.

### Acceptació operativa
Requereix:
- preflight verd a l'entorn objectiu;
- callback Redsys real;
- worker/supervisor real;
- cutover/drain;
- duplicat/retry/incidència;
- reconstrucció completa per `DS_ORDER`;
- evidències conservades.

## 10. Estat al final d'aquesta passada

**DOCUMENTAT:** paquet UC-003 completat en aquesta branca.  
**IMPLEMENTAT:** nucli asíncron + fencing/resultat complet + reutilització estricta UC-004 per CURS/PACK/GRUP/USOC; cinc canals alineats a snapshot immutable; JS candidat i artefactes operatius versionats.  
**VERIFICAT:** el PR #156 conserva evidència històrica de runs verds, inclosa contenció a `READ COMMITTED`. La reconciliació sobre `main` actual continua pendent de CI executable perquè els jobs del 07/10 acaben abans del checkout.  
**PENDENT:** CI executable del SHA actual, preproducció Redsys real, evidència de worker/timer instal·lat, drain/cutover i evidència final.

**Classificació temporal:** `AUDIT_PACKAGE_COMPLETE / CODE_GAPS_RECONCILED / CURRENT_HEAD_CI_NOT_EXECUTED / OPERATIONAL_EVIDENCE_PENDING`.


## 11. Evidència CI dedicada 08/10/2026

S'ha afegit:
- `sif/tests/run-uc003-tests.php`, que carrega la suite de tests i executa les classes Redsys més els contractes UC-004/go-no-go rellevants;
- `.github/workflows/uc003-sif-checks.yml`, workflow MySQL 8.4 + PHP 8.4 específic d'UC-003.

El workflow **UC-003 Redsys async checks** s'ha activat al PR #211. El job `uc003-tests` finalitza abans del checkout amb:
- `runner_id = 0`;
- `runner_name = ""`;
- label sol·licitada `ubuntu-latest`;
- `steps = []`.

Això acredita un bloqueig d'assignació/executabilitat d'Actions anterior al codi. La descàrrega del log del job retorna `404 BlobNotFound`, coherent amb el fet que no s'ha arribat a crear cap log d'execució. No és evidència que els tests passin ni que fallin.

## 11. Revalidació executiva 08/10/2026

| Àrea | Documentat | Implementat | Verificat | Pendent |
| --- | --- | --- | --- | --- |
| Callback/signatura/dedupe | sí | sí | evidència històrica + proves existents | CI actual/preprod |
| Fencing/resultat complet | sí | sí | evidència històrica PR #156 | reexecució SHA actual |
| CURS + factura UC-004 | sí | sí, reutilització | proves afegides | CI/preprod |
| PACK/GRUP/USOC + UC-004 | sí | sí, reutilització estricta | tests genèrics + handlers afegits | CI/preproducció |
| REGAL | sí | sí, origen propi | proves específiques existents | preprod |
| Snapshot immutable | sí | sí als 5 canals; scripts auxiliars reconciliats | contract-tests actualitzats | CI actual |
| JS candidat | sí | sí | contract-test afegit | evidència desplegament |
| Worker runtime | sí | health + service/timer + runbook | contrast estàtic | instal·lació/observació real |
| Cutover/drain | sí | guards implementats | proves de frontera | execució real |
| CI SHA actual | sí, inclòs workflow UC-003 dedicat | n/a | **no executat efectivament**: `runner_id=0`, `steps=[]` | desbloquejar assignació de runner i reexecutar |

**Conclusió 08/10:** els buits de codi identificats en aquesta auditoria queden reconciliats amb contracte executable estricte. El bloqueig per declarar UC-003 entregable és d'**evidència executable/operativa**, no d'arquitectura funcional pendent.
