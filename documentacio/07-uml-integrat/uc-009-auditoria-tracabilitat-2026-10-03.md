# UC-009 · Auditoria exhaustiva i traçabilitat — 2026-10-03

**Cas:** UC-009 · Remetre registre fiscal a AEAT  
**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Base auditada:** `main@b0e8ff7150c5a8b415cc109d298d82f0db1f68df`  
**Branca de correcció:** `audit/uc-009-revalidacio-2026-10-03`

## 1. Veredicte per dimensions

| Dimensió | Estat | Conclusió |
| --- | --- | --- |
| Fitxa funcional | DOCUMENTAT | existeix i és extensa; requeria revalidar estat CI/canal real |
| Codi worker/cua | IMPLEMENTAT + VERIFICAT UC-009 | claim, fencing, intents, retry/dead-letter, REVIEW |
| Transport AEAT | IMPLEMENTAT TEST/PROD AMB GATE | endpoints canònics TEST/PROD; PROD exigeix `AeatReleaseGate` |
| Panell intranet | IMPLEMENTAT | PHP + JS + bridge + HMAC + API interna |
| Reconciliació REVIEW | IMPLEMENTAT + VERIFICAT UC-009 | sense segon SOAP, amb hash i latest attempt |
| Classes ACTUAL/FINAL | FALTAVA FITXER SEPARAT | creat en aquesta auditoria |
| Seqüències ACTUAL/FINAL | FALTAVA FITXER SEPARAT | creat en aquesta auditoria |
| Activitats ACTUAL/FINAL | DOCUMENTAT | existia; cal actualitzar tall i superfícies |
| Traçabilitat exhaustiva | PARCIAL | aquest document la completa |
| CI específic intranet UC-009 | MANCANÇA | no disparava/lintava els fitxers del panell; corregit a la branca |
| Preproducció real | PENDENT | no hi ha evidència de desplegament/rols/certificat/enviament real |
| Producció | NO-GO OPERATIU | transport PROD implementat però condicionat a release gate, qualificació i evidència real |

## 2. Inventari 1:1 de superfícies i codi

| ID | Superfície | Codi ACTUAL | Estat |
| --- | --- | --- | --- |
| P-AEAT-01 | shell panell | `codi-drive/intranet-actual/sif-registres-aeat.php` | implementat |
| P-AEAT-02 | client navegador | `codi-drive/intranet-actual/js/sif-registres-aeat.js` | implementat |
| P-AEAT-03 | estil panell | `codi-drive/intranet-actual/css/sif-registres-aeat.css` | implementat |
| P-AEAT-04 | bridge AJAX | `codi-drive/intranet-actual/ajax/sif/sifAeat.php` | implementat |
| P-AEAT-05 | client HMAC intranet | `codi-drive/intranet-actual/SifInternalAeatClient.php` | implementat |
| P-AEAT-06 | API operativa | `sif/public/api/aeat/operations.php` | implementat |
| P-AEAT-07 | repositori lectura | `AeatOperationsReadRepository` | implementat/provat |
| P-AEAT-08 | worker CLI | `run-aeat-worker.php` + `SerialWorker` | implementat/provat |
| P-AEAT-09 | processador cua | `FiscalQueueProcessor` | implementat/provat |
| P-AEAT-10 | persistència cua | `FiscalQueueRepository` | implementat/provat |
| P-AEAT-11 | ledger intents | `AeatSubmissionAttemptRepository` | implementat/provat |
| P-AEAT-12 | SOAP/mTLS | `SoapTransport`, `ClientCertificate`, `AeatReleaseGate` | implementat TEST/PROD gated; PROD NO-GO operatiu |
| P-AEAT-13 | XML/resposta | `XmlCodec`, `ResponseParser` | implementat/provat |
| P-AEAT-14 | evidència | `EvidenceStore` | implementat/provat localment |
| P-AEAT-15 | preflight | `AeatPreflight`, `preflight-aeat-worker.php` | implementat/provat |
| P-AEAT-16 | REVIEW | `AeatReviewReconciliationService` | implementat/provat |
| P-AEAT-17 | menú intranet | `apartats` d'entorn | pendent d'evidència |
| P-AEAT-18 | descobriment menú | `preflight-sif-registres-aeat-menu.php` | creat a la branca |

## 3. Inventari documental

### Ja existia

- `documentacio/06-fitxes-funcionals/uc-009.md`
- `documentacio/07-uml-integrat/uc-009-remetre-registre-aeat.md`
- `documentacio/07-uml-integrat/uc-009-activitats-actual-final.md`
- `documentacio/05-governanca-operacio/uc-009-panell-registres-aeat-desplegament.md`
- `documentacio/09-evidencies/UC-009/00-tancament-tecnic-2026-09-30.md`

### Creat en aquesta auditoria

- `uc-009-classes-actual-final.md`
- `uc-009-sequencies-actual-final.md`
- `uc-009-auditoria-tracabilitat-2026-10-03.md`

Per tant, abans d'aquesta passada **no** hi havia totes les peces separades exigides pel patró d'auditoria avançat: classes i seqüències ACTUAL/FINAL estaven dins la fitxa integrada, però no en artefactes dedicats.

## 4. Contrast funcional ↔ codi

### 4.1. Remissió fiscal

**Documentat:** el UC envia un registre ja emès/congelat.  
**Implementat:** la cua conté snapshot fiscal, es verifica immutabilitat abans de xarxa i es crea un intent.  
**Verificat:** els tests de workflow/processador del run CI 02/10 passen.  
**Pendent:** una prova externa real contra AEAT de preproducció.

### 4.2. Idempotència i concurrència

**Documentat:** no repetir efectes fiscals ni sobreescriure ownership antic.  
**Implementat:** `CLAIM_TOKEN`, `FOR UPDATE`, lock global d'emissor, `REQUEST_HASH`, attempt number.  
**Verificat:** test d'obsolete claim i tests de competing worker passen.  
**Pendent:** evidència operativa amb dos processos reals no és necessària per acreditar el contracte de codi, però sí que pot formar part del runbook de preproducció.

### 4.3. Resultat remot incert

**Documentat:** no fer retry cec.  
**Implementat:** `AeatDeliveryUncertainException` → `REVIEW`; no `NEXT_RETRY_AT`.  
**Verificat:** test `testUncertainDeliveryMovesQueueToReviewAndNeverBlindlyRetries` passa.  
**Pendent:** procediment humà sobre un cas real.

### 4.4. Reconciliació

**Documentat:** persistir un resultat terminal ja guardat sense segon SOAP.  
**Implementat:** només últim attempt del mateix queue, estat terminal, hash de request coincident i transacció.  
**Verificat:** tests de reconciliació passen.  
**Correcció 03/10:** validació d'`attempt_uuid` passa de patró permissiu a estructura UUID 8-4-4-4-12.

### 4.5. Panell

**Documentat:** resum, cua, detall, intents, incidències, preflight i reconcile.  
**Implementat:** existeixen tots aquests blocs al PHP/JS.  
**Seguretat implementada:** sessió intranet, HMAC server-side, anti-replay intern, read/reconcile roles i CSRF de la mutació.  
**Mancança trobada:** els fitxers intranet UC-009 no estaven explícitament dins els paths/lint del workflow SIF.  
**Correcció 03/10:** s'afegeixen trigger, lint PHP/JS i `AeatIntranetUiContractTest`.

## 5. Proves i CI: estat exacte

### Evidència històrica 30/09

El paquet UC-009 conserva l'evidència de **558 passed / 0 failed** associada al seu tall de PR/merge. És una evidència històrica vàlida del commit que documenta, però no valida automàticament `main` posterior.

### Revalidació de `main` 02/10

Workflow `SIF PHP MySQL tests`, run `37061206441` sobre `main@b0e8ff7...`:

- **917 passed / 6 failed** globalment.
- Els tests AEAT/UC-009 mostrats al log passen.
- Les 6 fallades són de PACK/Redsys i no del UC-009.

Això implica:

- **UC-009 específic:** verificació automàtica disponible i verda dins del run.
- **pipeline global actual de main:** vermell; no s'ha de descriure com a “suite global passada”.
- **branca 03/10:** la cobertura UI/UUID/CI es va incorporar i el HEAD final del PR #133 va acabar amb els checks UC-009/SIF en SUCCESS.

## 6. Mancances detectades i tractament

| ID | Mancança | Impacte | Acció |
| --- | --- | --- | --- |
| GAP09-01 | classes A/F no separades | documental | creat fitxer |
| GAP09-02 | seqüències A/F no separades | documental | creat fitxer |
| GAP09-03 | docs encara parlaven de panell “pendent”/branca antiga | traçabilitat | actualitzar |
| GAP09-04 | referència a `pay.prisma.cat/sif/registres-aeat` | exactitud | corregir a intranet + API SIF |
| GAP09-05 | 558/0 podia llegir-se com estat CI vigent | evidència | etiquetar històric + revalidació 917/6 |
| GAP09-06 | workflow no cobria canvis només a UI UC-009 | regressió | paths + lint |
| GAP09-07 | no hi havia contracte específic UI/proxy | regressió/seguretat | crear test |
| GAP09-08 | no hi havia preflight específic de menú UC-009 | desplegament | crear script read-only |
| GAP09-09 | regex UUID reconciliació massa permissiva | validació | endurir + test |
| GAP09-10 | shell PHP no feia gate local de rol abans de renderitzar | defensa en profunditat | **TANCAT EN CODI**: `SIF_AEAT_READ_ROLES` + rols vigents de sessió; sense intersecció retorna 403 abans de CSRF/UI |
| GAP09-11 | `AeatSubmissionAttemptRepository` fixava `preproduction` | històric; supersedit per GAP09-29 | **TANCAT AL PR #213**: TEST=`preproduction`, PROD=`production` |
| GAP09-12 | cap evidència de xarxa/certificat/AEAT real | operativa | pendent preproducció |
| GAP09-13 | alta `apartats` no acreditada | operativa | executar preflight + alta controlada |
| GAP09-14 | el tall històric 02/10 tenia 6 fallades globals alienes | release/evidència | no usar 917/6 com estat vigent; exigir CI actual de `main`/PR en el moment del merge/release |
| GAP09-15 | UI/AJAX/assets i JS compartit hardcodejats a `intranet.prisma.cat` | preproducció | **TANCAT EN CODI**: panell i `general_v5.js` same-origin + contract test + `node --check` |
| GAP09-16 | `recoverStaleLocks()` feia `PROCESSING → RETRY` i podia provocar segon SOAP després d'una caiguda | fiscal/crític | canviat a `REVIEW` + incidència idempotent + cap retry automàtic |
| GAP09-17 | resultat remot terminal podia acabar en `RETRY` si fallava/era invàlid el flow wait | fiscal/crític | `FlowControlledTransport` preserva resultat terminal, fallback 60 s + `requires_review` |
| GAP09-18 | `UNCERTAIN` només conservava l'evidence id dins text/error i no tenia reconciliació verificable | operatiu/fiscal | `EVIDENCE_ID` únic + `AeatEvidenceReconciliationService` + request/response íntegres + `ResponseParser` |
| GAP09-19 | caiguda abrupta podia deixar `STARTED` sense una vinculació inequívoca a l'evidència | fiscal/recuperació | **TANCAT EN CODI**: `EVIDENCE_ID` es preassigna i persisteix amb l'intent abans de xarxa; stale `STARTED → UNCERTAIN` conserva el mateix ID |
| GAP09-20 | resultat remot retornat però fallada local en persistir l'intent podia perdre l'evidence id | fiscal/recuperació | `reviewHold(... evidenceIdOverride)` conserva `EVIDENCE_ID`; prova específica bloqueja reenviament |
| GAP09-21 | transport/excepció podia intentar substituir l'`EVIDENCE_ID` preassignat | integritat/fiscal | relació intent↔evidència immutable; divergència → `AEAT_EVIDENCE_REFERENCE_MISMATCH` + `REVIEW` |
| GAP09-22 | rol de reconciliació podia autoritzar mutació sense rol de lectura si la configuració divergia | autorització | **TANCAT EN CODI**: mutacions exigeixen `hasReadRole && hasReconcileRole`; UI rep només `capabilities.reconcile` |
| GAP09-23 | certificat/evidence root podien ser symlink directe o tenir permisos per a `others` | secrets/custòdia | **TANCAT EN CODI**: `ClientCertificate` i `EvidenceStore` rebutgen symlink i permisos OS per a altres usuaris; tests específics |
| GAP09-24 | `operational_event` de reconciliació no guardava el rol que autoritzava la mutació | auditoria | **TANCAT EN CODI**: API propaga `effectiveReconcileRole`; terminal i evidence reconcile persisteixen `ACTOR_ROLE`; tests BD |
| GAP09-25 | panell fiscal carregava jQuery sense SRI i un kit Font Awesome dinàmic | supply-chain browser | **TANCAT EN CODI**: jQuery 3.7.1 amb SRI/crossorigin/referrerpolicy; kit eliminat; icones locals Material Icons; contract test |
| GAP09-26 | hash de `response.xml` només residia al mateix bundle de filesystem | integritat/evidència | **TANCAT EN CODI**: `EVIDENCE_RESPONSE_SHA256` + `EVIDENCE_HTTP_STATUS` ancorats a MySQL abans de consolidar; `reconcile_evidence` exigeix coincidència DB↔bundle i HTTP 200 |
| GAP09-27 | `AeatSubmissionAttemptRepository::complete()` podia acceptar un terminal sense exigir explícitament evidència ancorada si s'injectava un transport alternatiu | defensa en profunditat/fiscal | **TANCAT EN CODI**: terminal exigeix `EVIDENCE_ID` preassignat + `EVIDENCE_RESPONSE_SHA256` + HTTP 200 abans de `STARTED → terminal`; test negatiu deixa `REVIEW/UNCERTAIN` i cap segon transport |
| GAP09-28 | un terminal podia comprovar només l'existència d'una àncora però no exigir que el hash/status de la resposta a persistir coincidissin amb ella | integritat/ledger | **TANCAT EN CODI**: `complete()` compara exactament `response_sha256` i `evidence_http_status` amb l'àncora DB; hash diferent manté l'intent `STARTED` i no consolida |

## 7. Traçabilitat requisit → implementació → prova

| Requisit | Implementació | Prova/evidència |
| --- | --- | --- |
| no duplicar ownership | `CLAIM_TOKEN` | `FiscalQueueProcessorTest::testObsoleteClaimCannotCompleteFiscalQueueItem` |
| ordre serial emissor | `SerialWorker::GET_LOCK` | `AeatWorkflowTest::testCompetingWorkerCannotClaimOrRecoverWhileLockIsHeld` |
| snapshot immutable | `assertImmutablePayload` | `PayloadIdempotencyFlowTest::testFiscalQueueTamperingIsQuarantinedWithoutSending` |
| intent abans de xarxa | `AeatSubmissionAttemptRepository::begin` | `AeatWorkflowTest::testPersistsSubmissionAttemptBeforeAndAfterAcceptedDelivery` |
| no retry cec | `REVIEW`, inclòs stale worker | `testUncertainDeliveryMovesQueueToReviewAndNeverBlindlyRetries` + tests de stale recovery |
| separar SENT/resultat fiscal | cua + `ESTAT_AEAT` | processor tests + panell |
| no exposar payload/XML | read repository projection | `AeatOperationsReadRepositoryTest` |
| HMAC/anti-replay | `InternalApiAuthenticator` | `InternalApiAuthenticatorTest` |
| gate local de lectura | `sif-registres-aeat.php` + `SIF_AEAT_READ_ROLES` | `AeatIntranetUiContractTest` |
| doble rol per mutació | `hasReadRole && hasReconcileRole` a `operations.php` | `AeatIntranetUiContractTest` |
| reconcile sense resend | `AeatReviewReconciliationService` | `AeatReviewReconciliationServiceTest` |
| reconcile `UNCERTAIN` des d'evidència | `AeatEvidenceReconciliationService` + `EvidenceVerifier::readVerifiedPair()` + àncora MySQL de resposta | `AeatEvidenceReconciliationServiceTest` (success, no-anchor, hash mismatch, HTTP, metadata, request mismatch) |
| evidència no reutilitzable | `aeat_submission_attempt.EVIDENCE_ID UNIQUE` | migració `2026_10_04_000033` |
| àncora independent de resposta | `EVIDENCE_RESPONSE_SHA256` + `EVIDENCE_HTTP_STATUS` a BD | migració `2026_10_04_000034` + tests evidence |
| terminal només amb evidència ancorada | `AeatSubmissionAttemptRepository::complete()` fail-closed | `AeatWorkflowTest::testTerminalResultWithoutEvidenceAnchorMovesToReviewWithoutResend` |
| terminal igual a l'àncora | `assertTerminalEvidenceAnchored()` compara SHA-256 + HTTP | `AeatWorkflowTest::testAttemptRepositoryRejectsTerminalResponseThatDoesNotMatchAnchoredHash` |
| actor/rol de mutació | `operational_event.ACTOR_ID` + `ACTOR_ROLE` | tests de les dues reconciliacions |
| browser dependency integrity | jQuery SRI + sense FontAwesome kit | `AeatIntranetUiContractTest` |
| boundary browser segur | bridge + client server-side | `AeatIntranetUiContractTest` (branca) |
| certificat/evidència | `ClientCertificate`, `EvidenceStore`: fora repo, no symlink, sense permisos `others`, P12 usable, evidence append-only | `AeatSecurityTest`; entorn real pendent |

## 8. Criteri de tancament

### Tancat a nivell de codi/documentació del tall actual quan Actions executi el HEAD

- fitxa reconciliada amb el baseline de `main` i amb les correccions del PR #133;
- classes, seqüències i activitats A/F presents;
- contracte UI UC-009 del **head final** passat;
- regressió UUID passada;
- lint del panell passat;
- cap nova fallada UC-009.

### Pendent per tancament operatiu

1. desplegar SIF/intranet a preproducció;
2. aplicar/verificar migracions;
3. configurar secrets i rols;
4. executar preflight de menú i donar d'alta `/sif-registres-aeat.php`;
5. provar usuari autoritzat/no autoritzat;
6. provar summary/list/detail/preflight contra SIF desplegat;
7. provar un `REVIEW` controlat;
8. acreditar certificat i enviament AEAT de preproducció;
9. conservar evidència;
10. només després definir el mecanisme explícit d'habilitació de producció.

**Conclusió:** UC-009 té el nucli funcional i operatiu de codi molt avançat i específicament provat, però no s'ha de marcar “producció llesta”. El que faltava principalment era el paquet d'auditoria separat, la cobertura CI de la frontera intranet i l'evidència d'entorn.


## 9. Extensió d'auditoria 2026-10-04 — conciliació d'evidència privada

### 9.1. Problema detectat

Un intent `UNCERTAIN` podia conservar una referència d'evidència només dins el text de l'excepció, però la BD no tenia una relació estructurada i el panell no podia convertir una resposta privada vàlida en resultat terminal sense SQL/manualitat.

### 9.2. Solució implementada a la branca

- migració additiva `2026_10_04_000033_add_aeat_attempt_evidence_id.sql`;
- `aeat_submission_attempt.EVIDENCE_ID` és nullable i **UNIQUE**;
- `AeatDeliveryUncertainException` exposa l'identificador d'evidència de forma estructurada;
- `AeatSubmissionAttemptRepository::fail()` el persisteix per `UNCERTAIN`;
- `EvidenceVerifier::readVerifiedPair()` torna a verificar integritat i límits abans de llegir;
- `AeatEvidenceReconciliationService` només accepta l'últim intent `UNCERTAIN` d'un job `REVIEW`;
- el request de l'evidència ha de coincidir **byte a byte** amb l'XML regenerat des del snapshot immutable i amb `REQUEST_HASH`;
- la resposta privada es valida amb `ResponseParser`, inclosa identitat de factura, operació, flags i estat de línia;
- l'intent passa de `UNCERTAIN` a `ACCEPTED|ACCEPTED_WITH_ERRORS|REJECTED`;
- la cua passa `REVIEW → SENT` sense invocar cap transport;
- es resolen incidències del queue i es crea `operational_event` amb `AEAT_EVIDENCE_RECONCILED`;
- el browser només rep `EVIDENCE_ID`, mai `request.xml` ni `response.xml`.

### 9.3. Límit que es manté

Des de la preassignació 2026-10-04, qualsevol intent creat pel worker normal té `EVIDENCE_ID` abans de sortir a xarxa. En recuperar un stale lock, l'últim intent `STARTED` passa a `UNCERTAIN` mantenint el mateix ID. Si el bundle és complet i íntegre, es pot conciliar; si no existeix o és incomplet, continua `REVIEW`. No es fa matching heurístic per hora, factura o ordre de fitxers.


### 9.4. Preassignació d'evidència abans de xarxa

L'ordre executable queda:

`claim queue → begin attempt + EVIDENCE_ID en BD → passar context al transport → EvidenceStore::beginWithId() → cURL`.

Això elimina la finestra en què el transport podia crear un bundle privat sense que la BD sabés quin era. `SoapTransport` rebutja qualsevol `send()` sense `uuid_attempt` i `evidence_id` preassignats.

En recuperació stale:
- si l'últim intent és `STARTED`, passa a `UNCERTAIN`;
- conserva el mateix `EVIDENCE_ID`;
- la cua passa a `REVIEW`;
- no hi ha transport;
- una evidència completa pot ser conciliada posteriorment;
- una evidència absent/incompleta manté el bloqueig.


### 9.5. Immutabilitat de la referència d'evidència

Un cop creat l'intent:
- `EVIDENCE_ID` no es modifica a `complete()` ni `fail()`;
- una resposta amb `evidence_id` ha de coincidir amb el preassignat;
- una `AeatDeliveryUncertainException` amb referència diferent no pot substituir-la;
- una divergència crea `AEAT_EVIDENCE_REFERENCE_MISMATCH`, deixa l'intent `UNCERTAIN` i la cua `REVIEW`;
- el resultat fiscal no es consolida i no es torna a enviar automàticament.

Aquesta invariant evita que un adaptador defectuós, una prova sintètica o una resposta mal correlacionada desvinculin la custòdia privada de l'intent que la va reservar.


## 10. Extensió d'auditoria 2026-10-04 — àncora independent de resposta

Els hashes del bundle privat permeten detectar inconsistències accidentals, però no són una àncora independent si hash i XML resideixen al mateix filesystem. Per això la conciliació automàtica d'evidència exigeix també una empremta persistent a MySQL.

Flux implementat al PR #133:

1. `EVIDENCE_ID` es reserva i persisteix abans de xarxa.
2. `SoapTransport` calcula `response_sha256` i conserva l'HTTP status.
3. `FiscalQueueProcessor` intenta persistir-los mitjançant `anchorEvidenceResponse()` abans de completar l'intent o de deixar-lo `UNCERTAIN`.
4. L'àncora és immutable/idempotent: repetir els mateixos valors és vàlid; qualsevol divergència bloqueja.
5. `reconcile_evidence` exigeix:
   - intent últim i `UNCERTAIN`;
   - `EVIDENCE_ID` preassignat;
   - bundle privat íntegre i complet;
   - metadata del mateix `UUID_ATTEMPT + UUID_FACTURA + FISCAL_ORDER`;
   - HTTP 200 tant al bundle com a l'àncora DB;
   - hash de `response.xml` igual a `EVIDENCE_RESPONSE_SHA256`;
   - request byte a byte igual al snapshot fiscal immutable;
   - resposta validada per `ResponseParser`.
6. Sense àncora DB, el panell no mostra l'acció de conciliació d'evidència i el backend retorna conflicte si s'intenta igualment.
7. Una caiguda que impedeixi ancorar la resposta es manté `REVIEW`: no hi ha reenviament automàtic ni promoció fiscal basada només en fitxers locals.

## 11. Reobertura 2026-10-08 — runtime TEST/PROD

Els canvis posteriors al PR #133 han introduït transport PROD amb `AeatReleaseGate`, separació `SIF_ENV` / `SIF_AEAT_MODE` i configuració runtime privada. Aquesta secció supersedeix les afirmacions anteriors que descrivien `SoapTransport` com a exclusivament TEST.

### 11.1. Nous gaps i tractament

| ID | Mancança | Impacte | Acció | Estat |
| --- | --- | --- | --- | --- |
| GAP09-29 | `aeat_submission_attempt.ENVIRONMENT` quedava fix a `preproduction`, també per PROD | fiscal/auditoria crític | derivar entorn de destí AEAT (TEST=`preproduction`, PROD=`production`) i propagar-lo `run-aeat-worker → SerialWorker → AeatSubmissionAttemptRepository`; prova TEST/PROD | TANCAT EN CODI · CI HEAD NO EXECUTAT |
| GAP09-30 | `AeatReleaseGateTest` no formava part del runner UC-009 | regressió PROD | incorporar-lo a `run-uc009-tests.php` | TANCAT · CI HEAD NO EXECUTAT |
| GAP09-31 | documentació usava `SIF_AEAT_TRANSPORT_MODE` com a variable principal | desplegament | `SIF_AEAT_MODE` canònica; fallback només compatibilitat | TANCAT DOC |
| GAP09-32 | plantilla runtime PROD sense flag/release id/gate file | desplegament | completar `production.runtime-secrets.example.ini` | TANCAT DOC |
| GAP09-33 | workflow focalitzat no cobria tota la frontera runtime/config | regressió | paths runtime + lint release gate/preflight/worker | TANCAT CONFIG · CI HEAD NO EXECUTAT |
| GAP09-34 | plantilles per entorn sense `SIF_ISSUER_NIF/NAME` i endpoint TEST encara placeholder | desplegament/preflight | completar identitat fiscal, productor i endpoints canònics + contract test | TANCAT DOC+TEST · CI HEAD NO EXECUTAT |
| GAP09-35 | `reconcile_evidence` no contrastava environment/mode/endpoint/release metadata del bundle amb el ledger | integritat/auditoria | exposar metadata verificada i exigir coherència PRE/PROD abans de conciliar | TANCAT CODI+TEST · CI HEAD NO EXECUTAT |
| GAP09-36 | GitHub Actions acaba abans de `Set up job` amb `steps=null` | evidència/release | documentar cronologia, reexecució i exigir runner real abans de declarar PASS/FAIL funcional | OBERT INFRA · FORA CODI UC-009 |
| GAP09-37 | `release_id` PROD només quedava al bundle privat, sense àncora DB independent | auditoria/release | columna `RELEASE_ID`, propagació worker i coincidència exacta DB↔bundle en reconcile | TANCAT CODI+MIGRACIÓ+TEST · CI HEAD NO EXECUTAT |
| GAP09-38 | worker/preflight no comprovaven ledger de migracions abans de processar | desplegament/fail-closed | `MigrationRunner::inspect()` al preflight i al worker; alerta `SIF_SCHEMA_NOT_READY` | TANCAT CODI+TEST · CI HEAD NO EXECUTAT |
| GAP09-39 | panell/read model no mostrava `ENVIRONMENT` + `RELEASE_ID` de l'intent | auditoria operativa TEST/PROD | afegir camps a projecció, UI i contract tests sense exposar gate file/XML | TANCAT EN CODI+TEST · CI HEAD NO EXECUTAT |
| GAP09-40 | preflight web podia marcar ready amb schema incomplet | coherència operativa | executar `MigrationRunner::inspect()` també a l'API i combinar `aeat_ready && schema_ready` | TANCAT EN CODI+TEST · CI HEAD NO EXECUTAT |
| GAP09-41 | UI pintava com `REJECTED` checks diagnòstics/no aplicables | risc d'interpretació operativa | publicar `required_checks` i mostrar falsos no bloquejants com `N/A` | TANCAT EN CODI+TEST · CI HEAD NO EXECUTAT |
| GAP09-42 | reconcile terminal no validava `ENVIRONMENT/ENDPOINT_CODE/RELEASE_ID` | integritat de ledger | validar contracte PRE/PROD abans de `REVIEW→SENT` | TANCAT EN CODI+TEST · CI HEAD NO EXECUTAT |
| GAP09-43 | reconcile terminal no exigia àncora de resposta | integritat de resultat remot | exigir `EVIDENCE_ID` + SHA256 + HTTP 200 i coincidència amb `RESPONSE_JSON` | TANCAT EN CODI+TEST · CI HEAD NO EXECUTAT |
| GAP09-44 | CLI `required_checks` no incloïa `schema_ready` | coherència preflight | afegir schema al conjunt bloquejant després de `MigrationRunner::inspect()` | TANCAT EN CODI+TEST · CI HEAD NO EXECUTAT |
| GAP09-45 | plantilla PROD portava `SIF_AEAT_PRODUCTION_ENABLED=1` | risc d'activació operativa | distribuir exemple amb `0`; passar a `1` només en release aprovada | TANCAT SEGURETAT+TEST |
| GAP09-46 | `reconcile_evidence` no exigia `ENDPOINT_CODE=AEAT_WORKER` | ownership/canal | validar canal emissor abans de conciliar | TANCAT EN CODI+TEST · CI HEAD NO EXECUTAT |
| GAP09-47 | workflow UC-009 sense paths de schema/preflight/runtime nous | regressió futura | afegir `AeatPreflight`, `MigrationRunner`, loader, schema test i migració release | TANCAT CONFIG CI · GAP09-36 BLOQUEJA EXECUCIÓ |
| GAP09-48 | `SIF_AEAT_PRODUCTION_ENABLED=0` quedava dins un comentari per `\\n` literal a la plantilla PROD | desplegament/seguretat | salt de línia real + contract test amb `parse_ini_file` | TANCAT CONFIG+TEST · CI HEAD NO EXECUTAT |
| GAP09-49 | `ready_to_send` podia ser `true` amb `ok=false` | operació/preflight | calcular-lo només després de BD/schema/F3/alertes i igualar-lo al GO final | TANCAT CODI+TEST · CI HEAD NO EXECUTAT |
| GAP09-50 | F3 només bloquejava el script de preflight, no el worker ni el preflight web | fiscal/abast crític | `InvoiceTypeCoverageAuditService` al worker i API; check `declared_invoice_scope_valid` requerit en CLI/web | TANCAT CODI+TEST+CI CONFIG · CI HEAD NO EXECUTAT |
| GAP09-51 | contract test amb `$page` no inicialitzat i assert de preflight obsolet | verificació | inicialitzar fixture, adaptar asserts i eliminar signatura duplicada detectada en revisió | TANCAT TEST · CI HEAD NO EXECUTAT |
| GAP09-52 | CLI/API interna podien exposar missatges bruts d'errors inesperats | seguretat/evidència | redacció genèrica per errors interns; conservar només `SifException` controlades | TANCAT SEGURETAT+TEST · CI HEAD NO EXECUTAT |

### 11.2. Evidència CI

- HEAD final PR #133 `991accd...`: `UC-009 AEAT audit` SUCCESS, `SIF PHP MySQL tests` SUCCESS, `SIF checks` SUCCESS.
- HEAD PR #184 `80d8f0b...`: transport TEST/PROD + release gate amb els checks principals SUCCESS.
- HEAD PR #213: no es declara verificat fins que finalitzin els workflows del tall vigent.

### 11.3. Traçabilitat nova

| Requisit | Implementació | Prova / evidència |
| --- | --- | --- |
| intent conserva entorn de destí AEAT | `SerialWorker::$submissionEnvironment` + `AeatSubmissionAttemptRepository` | `testWorkerPersistsConfiguredAeatTargetEnvironmentOnSubmissionAttempt` |
| PROD només amb gate | `AeatReleaseGate` + `SoapTransport` | `AeatReleaseGateTest` |
| mode canònic | `SIF_AEAT_MODE` + `run-aeat-worker.php` | `AeatWorkerPreflightScriptTest`, `AeatPreflightTest` |
| plantilla PROD completa | `production.runtime-secrets.example.ini` | revisió documental + workflow path |

### 11.4. Estat de tancament revalidat

**Codi/documentació:** implementat en PR #213. El CI del HEAD no està acreditat perquè els jobs fallen abans de crear passos (`steps=null`); no és un FAIL funcional demostrat.

**Preproducció:** pendent certificat/configuració/rols/menú/enviament AEAT TEST/evidència.

**Producció:** NO-GO fins qualificació explícita encara que el transport productiu existeixi en codi.

Evidència del bloqueig CI: `documentacio/09-evidencies/UC-009/01-ci-runtime-revalidacio-2026-10-08.md`.

Vegeu `uc-009-revalidacio-2026-10-08.md` per al tall consolidat.
