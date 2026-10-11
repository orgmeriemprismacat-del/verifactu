# UC-009 · Revalidació exhaustiva post-runtime AEAT — 2026-10-08

**Cas:** UC-009 · Remetre registre fiscal a AEAT  
**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Base de reobertura:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`  
**Branca:** `audit/uc-009-completar-pendents-2026-10-08`  
**PR:** #213

## 1. Motiu de la reobertura

El paquet UC-009 del 03–04/10 va quedar tècnicament revalidat i el HEAD final del PR #133 va obtenir PASS als workflows `UC-009 AEAT audit`, `SIF PHP MySQL tests` i `SIF checks`.

Després d'aquell tall, els PR #184, #202 i #203 van evolucionar el runtime AEAT:
- separació explícita TEST / PROD;
- `AeatReleaseGate` fail-closed;
- `SIF_AEAT_MODE` com a selector canònic;
- `--send-test` / `--send-production`;
- configuració runtime privada per entorn.

Aquesta evolució va deixar part de la documentació UC-009 per darrere del codi i va exposar una incoherència al ledger d'intents.

## 2. Veredicte revalidat

| Dimensió | Estat 08/10/2026 |
| --- | --- |
| Panell intranet | IMPLEMENTAT |
| API HMAC + READ/RECONCILE | IMPLEMENTAT |
| Worker/cua/fencing | IMPLEMENTAT |
| REVIEW i no-retry cec | IMPLEMENTAT |
| Evidència preassignada + àncora MySQL | IMPLEMENTAT |
| Reconciliació terminal | IMPLEMENTAT |
| Reconciliació UNCERTAIN des d'evidència | IMPLEMENTAT |
| Transport TEST | IMPLEMENTAT |
| Transport PROD + release gate | IMPLEMENTAT EN CODI / NO QUALIFICAT |
| Ledger ENVIRONMENT | CORREGIT EN PR #213 |
| CI focalitzat postcorrecció | NO EXECUTAT: jobs `steps=null` al PR #213 |
| Preproducció real | PENDENT |
| Producció real | NO-GO |

## 3. Correccions de codi del PR #213

### GAP09-29 — entorn de l'intent AEAT

**Problema:** `AeatSubmissionAttemptRepository::begin()` persistia literalment `ENVIRONMENT='preproduction'`, fins i tot si el worker s'executava amb `SIF_ENV=production` i transport PROD.

**Correcció:**
- `AeatSubmissionAttemptRepository` rep l'entorn de destí AEAT com a dependència;
- només admet `preproduction|production`;
- `SerialWorker` propaga aquest entorn al repositori;
- `run-aeat-worker.php` el deriva del mode seleccionat: TEST → `preproduction`, PROD → `production`;
- prova de regressió: un worker configurat com `production` ha de persistir `aeat_submission_attempt.ENVIRONMENT='production'`.

**Estat:** TANCAT EN CODI · CI HEAD NO EXECUTAT.

**Compatibilitat BD:** la taula existent defineix `ENVIRONMENT VARCHAR(20) NOT NULL`; `preproduction` i `production` hi caben i no cal una migració addicional.

### GAP09-30 — release gate fora del runner UC-009

**Problema:** `AeatReleaseGateTest` existia, però no formava part de `run-uc009-tests.php`.

**Correcció:** s'incorpora al runner focalitzat.

**Estat:** TANCAT EN CODI · CI HEAD NO EXECUTAT.

### GAP09-31 — variable de mode inconsistent a la documentació

**Problema:** part de la guia encara presentava `SIF_AEAT_TRANSPORT_MODE` com a variable principal.

**Correcció:** `SIF_AEAT_MODE` queda documentada com a variable canònica; `SIF_AEAT_TRANSPORT_MODE` només és fallback de compatibilitat.

**Estat:** TANCAT DOCUMENTALMENT.

### GAP09-32 — plantilla PROD incompleta

**Problema:** `production.runtime-secrets.example.ini` no contenia les claus necessàries per obrir la porta productiva:
- `SIF_AEAT_PRODUCTION_ENABLED`;
- `SIF_AEAT_RELEASE_ID`;
- `SIF_AEAT_RELEASE_GATE_FILE`.

**Correcció:** s'incorporen i l'endpoint PROD queda explicitat.

**Estat:** TANCAT DOCUMENTALMENT.

### GAP09-33 — workflow UC-009 no cobria tota la frontera runtime

**Correcció:**
- paths de plantilles runtime i release example;
- lint explícit de `AeatReleaseGate`, `SerialWorker`, `AeatPreflight`, scripts worker/preflight;
- runner focalitzat amb release gate.

**Estat:** TANCAT EN CONFIGURACIÓ CI · CI HEAD NO EXECUTAT.

### GAP09-34 — plantilles AEAT sense identitat fiscal mínima

**Problema:** les plantilles per entorn no incloïen `SIF_ISSUER_NIF` / `SIF_ISSUER_NAME`, tot i que el preflight exigeix l'emissor; les plantilles TEST també deixaven l'endpoint com a placeholder encara que el runtime només admet el TEST canònic.

**Correcció:**
- totes les plantilles incorporen emissor i productor SIF;
- development/test/preproduction fixen l'endpoint TEST canònic;
- production fixa l'endpoint PROD canònic i conserva el release gate;
- `AeatWorkerPreflightScriptTest` comprova aquests contractes.

**Estat:** TANCAT DOC + TEST · CI HEAD NO EXECUTAT.

### GAP09-35 — conciliació d'evidència no vinculava entorn i endpoint

**Problema:** el bundle privat ja guardava `environment`, `aeat_transport_mode`, `release_id` i `endpoint`, però `reconcile_evidence` no els contrastava amb el ledger de l'intent.

**Correcció:**
- `EvidenceVerifier::readVerifiedPair()` retorna també el context de transport;
- `AeatEvidenceReconciliationService` exigeix coincidència entre `aeat_submission_attempt.ENVIRONMENT` i la metadata del bundle;
- l'endpoint ha de ser exactament el canònic TEST/PROD corresponent;
- PRE exigeix mode `test` i cap `release_id`;
- PROD exigeix mode `production` i `release_id` amb format vàlid;
- prova negativa específica impedeix conciliar evidència PROD contra un attempt PRE encara que XML i hashes coincideixin.

**Estat:** TANCAT EN CODI + TEST · CI HEAD NO EXECUTAT.

### GAP09-36 — GitHub Actions falla abans d'assignar runner

**Problema:** des del PR #194 els jobs UC-009 observats acaben en pocs segons amb `steps=null`; la reexecució manual del PR #213 reprodueix el patró.

**Impacte:** no es pot obtenir un veredicte funcional del HEAD actual.

**Estat:** BLOQUEIG D'INFRAESTRUCTURA/COMPTE · causa exacta no observable amb els permisos disponibles. Evidència: `documentacio/09-evidencies/UC-009/01-ci-runtime-revalidacio-2026-10-08.md`.

### GAP09-37 — `release_id` productiu només residia al bundle

**Problema:** l'evidència privada conservava el `release_id` del gate productiu, però el ledger MySQL de l'intent no l'ancorava de forma independent.

**Correcció:**
- migració `2026_10_08_000001_add_aeat_attempt_release_id.sql`;
- nova columna `aeat_submission_attempt.RELEASE_ID VARCHAR(128) NULL`;
- TEST exigeix `RELEASE_ID=NULL`;
- PROD exigeix un release id vàlid i el persisteix abans de xarxa;
- `reconcile_evidence` exigeix coincidència exacta `RELEASE_ID DB == release_id bundle`;
- prova d'integració rebutja el mismatch i només concilia després d'alinear el ledger amb la mateixa release.

**Estat:** TANCAT EN CODI + MIGRACIÓ + TEST · CI HEAD NO EXECUTAT.

### GAP09-38 — worker no verificava migracions abans de processar

**Problema:** el preflight AEAT validava certificat, endpoint, evidència, cua i cobertura F3, però no comprovava que el ledger de migracions i les columnes esperades estiguessin aplicats. Amb `RELEASE_ID`, un desplegament de codi abans de migració podia fallar en crear l'intent.

**Correcció:**
- `preflight-aeat-worker.php` executa `MigrationRunner::inspect()`;
- publica només `schema.ready` i els noms dels checks fallits;
- afegeix alerta `SIF_SCHEMA_NOT_READY`;
- `run-aeat-worker.php` repeteix el gate i bloqueja abans de crear `SerialWorker`;
- contract test comprova que tots dos scripts conserven aquest fail-closed.

**Estat:** TANCAT EN CODI + TEST · CI HEAD NO EXECUTAT.

### GAP09-39 — el panell no mostrava entorn/release de l'intent

**Problema:** el read model ja retornava `ENVIRONMENT`, però la taula d'intents no el mostrava; el nou `RELEASE_ID` tampoc formava part de la projecció operativa. Això dificultava distingir visualment un intent TEST d'un PROD i identificar la release productiva autoritzada.

**Correcció:**
- `AeatOperationsReadRepository::detail()` inclou `RELEASE_ID`;
- la UI d'intents mostra `Entorn AEAT` i `Release`;
- TEST mostra `preproduction` i release buida;
- PROD mostra `production` i el `release_id` ancorat;
- no s'exposa `RELEASE_GATE_FILE`, XML, payload ni hash privat de resposta;
- tests de read model i contracte UI cobreixen la projecció.

**Estat:** TANCAT EN CODI + TEST · CI HEAD NO EXECUTAT.
### GAP09-40 — preflight web no incorporava schema gate

**Problema:** el worker bloquejava si `MigrationRunner::inspect()` detectava migracions/esquema incomplets, però l'acció `preflight` del panell només retornava `AeatPreflight`. Això podia mostrar `ready=true` al navegador mentre el worker real continuava bloquejat.

**Correcció:**
- `/api/aeat/operations.php?action=preflight` executa també `MigrationRunner::inspect()` en mode read-only;
- afegeix només el booleà segur `schema_ready` a la projecció del panell;
- `data.ready` passa a ser `aeat_ready && schema_ready`;
- no s'exposen noms de fitxers de migració, SQL ni detalls de BD al navegador;
- el contract test de la UI exigeix aquest gate.

**Estat:** TANCAT EN CODI + TEST · CI HEAD NO EXECUTAT.
### GAP09-41 — el modal marcava com a REJECTED checks diagnòstics no bloquejants

**Problema:** `AeatPreflight` conserva checks diagnòstics com `production_endpoint_allowed` o els components del release gate encara que no siguin requisits del mode TEST. La UI pintava qualsevol `false` com `REJECTED`, tot i que `ready=true` fos correcte.

**Correcció:**
- `AeatPreflight` retorna `required_checks`;
- l'API afegeix `schema_ready` a aquesta llista bloquejant;
- el CLI també publica la llista de checks requerits;
- la UI mostra `REJECTED` només per falsos bloquejants i `N/A` per falsos diagnòstics/no aplicables;
- tests unitaris i de contracte cobreixen aquesta distinció.

**Estat:** TANCAT EN CODI + TEST · CI HEAD NO EXECUTAT.
### GAP09-42 — conciliació terminal no validava contracte TEST/PROD

**Problema:** `AeatReviewReconciliationService` validava latest attempt, estat terminal, resposta i `REQUEST_HASH`, però no `ENVIRONMENT`, `ENDPOINT_CODE` ni `RELEASE_ID`.

**Correcció:** PRE exigeix `ENVIRONMENT=preproduction`, `ENDPOINT_CODE=AEAT_WORKER` i release buida; PROD exigeix `ENVIRONMENT=production`, el mateix canal i un `RELEASE_ID` vàlid. El context queda també al `before_snapshot` de l'event operacional.

**Estat:** TANCAT EN CODI + TEST · CI HEAD NO EXECUTAT.

### GAP09-43 — conciliació terminal no exigia àncora de resposta

**Problema:** un resultat terminal legítim del worker només pot existir després de persistir `EVIDENCE_ID`, `EVIDENCE_RESPONSE_SHA256` i `EVIDENCE_HTTP_STATUS=200`, però el servei de conciliació no ho revalidava.

**Correcció:** la conciliació terminal exigeix identificador d'evidència estructurat, hash ancorat, HTTP 200 i coincidència exacta amb `RESPONSE_JSON`. Una fila terminal manual/corrupta sense aquesta àncora continua `REVIEW`.

**Estat:** TANCAT EN CODI + TEST · CI HEAD NO EXECUTAT.
### GAP09-44 — CLI `required_checks` no incloïa el schema gate

**Problema:** el CLI ja bloquejava per schema mitjançant `SIF_SCHEMA_NOT_READY`, però la nova llista `required_checks` no incloïa `schema_ready`, de manera que la projecció de checks bloquejants era incompleta.

**Correcció:** `preflight-aeat-worker.php` afegeix `checks.schema_ready` i `schema_ready` a `required_checks` després de `MigrationRunner::inspect()`.

**Estat:** TANCAT EN CODI + TEST · CI HEAD NO EXECUTAT.

### GAP09-45 — plantilla PROD prearmada

**Problema:** l'exemple `production.runtime-secrets.example.ini` portava `SIF_AEAT_PRODUCTION_ENABLED=1`. Encara que el release gate continués fail-closed, copiar la plantilla deixava el flag d'habilitació ja activat.

**Correcció:** la plantilla es distribueix amb `SIF_AEAT_PRODUCTION_ENABLED=0`. El valor `1` només s'estableix com a pas final d'una release productiva formalment aprovada, amb release id, gate file, certificat i preflight vàlids.

**Estat:** TANCAT SEGURETAT + TEST.
### GAP09-46 — `reconcile_evidence` no validava el canal emissor

**Problema:** el servei carregava `ENDPOINT_CODE` però no exigia que l'intent hagués estat creat pel canal emissor canònic `AEAT_WORKER`.

**Correcció:** la conciliació d'evidència rebutja qualsevol intent amb `ENDPOINT_CODE` diferent d'`AEAT_WORKER`; una prova negativa específica manté `REVIEW/UNCERTAIN` davant un canal manipulat.

**Estat:** TANCAT EN CODI + TEST · CI HEAD NO EXECUTAT.

### GAP09-47 — paths CI incomplets per al nou hardening

**Problema:** el workflow focalitzat no es disparava necessàriament si canviava només `AeatPreflight`, `MigrationRunner`, `load-runtime-secrets.php`, `SifSchemaTest` o la nova migració `RELEASE_ID`.

**Correcció:** aquests fitxers queden incorporats als `paths` de `.github/workflows/uc-009-audit.yml`; el lint i la suite focalitzada continuen sent el gate quan Actions torni a assignar runner.

**Estat:** TANCAT CONFIG CI · EXECUCIÓ BLOQUEJADA PER GAP09-36.

### GAP09-48 — flag PROD quedava comentat per un `\\n` literal

**Problema:** la plantilla `production.runtime-secrets.example.ini` contenia el text literal `\\n` dins d'una línia iniciada per `;`. En conseqüència, `SIF_AEAT_PRODUCTION_ENABLED="0"` quedava textualment dins del comentari i `parse_ini_file()` no creava la clau.

**Correcció:**
- substituir el `\\n` literal per un salt de línia real;
- mantenir `SIF_AEAT_PRODUCTION_ENABLED="0"` com a clau INI efectiva i segura per defecte;
- canviar el contract test perquè parsegi realment les plantilles amb `parse_ini_file(..., INI_SCANNER_RAW)` i comprovi valors, no simples substrings.

**Estat:** TANCAT CONFIG + TEST · CI HEAD NO EXECUTAT.
### GAP09-49 — `ready_to_send` no representava el GO final

**Problema:** `preflight-aeat-worker.php` inicialitzava `ready_to_send` amb el resultat de `AeatPreflight` abans de comprovar BD, schema, F3 i alertes operatives. Podia existir una sortida contradictòria `ready_to_send=true` amb `ok=false`.

**Correcció:** `ready_to_send` comença en `false` i només s'iguala a `ok` després de tots els gates. Si la BD falla o qualsevol gate bloqueja, continua `false`.

**Estat:** TANCAT CODI + TEST · CI HEAD NO EXECUTAT.

### GAP09-50 — l'abast F3 no bloquejava el worker real ni el preflight web

**Problema:** el CLI de preflight detectava `F3_OUT_OF_DECLARED_SCOPE`, però `run-aeat-worker.php` només comprovava configuració i schema. Per tant, un operador podia invocar directament el worker i saltar-se el guard F3. El preflight web tampoc incorporava aquest gate.

**Correcció:**
- `run-aeat-worker.php` executa `InvoiceTypeCoverageAuditService` després del schema gate i bloqueja abans de crear `SerialWorker` si `f3_absent !== true`;
- `preflight-aeat-worker.php` i `/api/aeat/operations.php?action=preflight` publiquen `declared_invoice_scope_valid` com a check requerit;
- el workflow UC-009 incorpora `InvoiceTypeCoverageAuditService.php` als paths i al lint;
- contract tests exigeixen el gate al worker i a l'API.

**Estat:** TANCAT CODI + TEST + CI CONFIG · CI HEAD NO EXECUTAT.

### GAP09-51 — contract test UC-009 no era executable amb l'estat actual

**Problema:** `AeatIntranetUiContractTest` tenia una referència a `$page` sense inicialitzar al test de separació d'estats, i l'assert del preflight encara esperava l'expressió antiga sense el gate F3. Durant la correcció manual es va detectar i eliminar també una signatura de mètode duplicada.

**Correcció:** carregar explícitament la pàgina al segon test, adaptar els asserts a `schema_ready + declared_invoice_scope_valid`, i deixar una única declaració del mètode.

**Estat:** TANCAT TEST · CI HEAD NO EXECUTAT.
### GAP09-52 — errors interns exposaven massa detall

**Problema:** `preflight-aeat-worker.php` retornava `Throwable::getMessage()` dins `database_error`, amb risc d'exposar detalls de BD/esquema/paths en una evidència exportada. L'API interna AEAT també delegava qualsevol `Throwable` a `JsonResponse::fromThrowable()`, que retorna el missatge original.

**Correcció:**
- el CLI retorna només `DATABASE_OR_SCHEMA_CHECK_FAILED` i manté `ready_to_send=false`;
- `/api/aeat/operations.php` conserva missatges només per `SifException` controlades i retorna `SIF AEAT operation failed` per errors interns inesperats;
- contract tests impedeixen recuperar la filtració.

**Estat:** TANCAT SEGURETAT + TEST · CI HEAD NO EXECUTAT.
## 4. Runtime ACTUAL després del PR #213

### TEST

```text
SIF_ENV=development|test|preproduction
SIF_AEAT_MODE=test
--send-test
endpoint = SoapTransport::TEST_ENDPOINT
attempt.ENVIRONMENT = preproduction
```

### PROD

```text
SIF_ENV=production
SIF_AEAT_MODE=production
--send-production
endpoint = SoapTransport::PRODUCTION_ENDPOINT
AeatReleaseGate = obligatori
attempt.ENVIRONMENT = production
```

La porta PROD exigeix simultàniament:
- flag explícit de producció;
- release id vàlid;
- fitxer privat de release;
- fitxer no symlink, fora del codi i amb permisos privats;
- schema, entorn, endpoint i release id coherents;
- preflight satisfactori.

`SoapTransport` revalida el gate abans de cada enviament productiu.

## 5. Estat de verificació

### Evidència històrica vàlida

- HEAD final PR #133 (`991accd...`): `UC-009 AEAT audit` SUCCESS, `SIF PHP MySQL tests` SUCCESS, `SIF checks` SUCCESS.
- HEAD PR #184 (`80d8f0b...`): transport TEST/PROD + release gate amb workflows principals SUCCESS.

Aquestes evidències són vàlides per als commits que documenten, però no substitueixen el CI del HEAD #213.

### Evidència exigida per tancar aquest tall

Cal obtenir en el HEAD final del PR #213:
1. `UC-009 AEAT audit = SUCCESS`;
2. `SIF PHP MySQL tests = SUCCESS`;
3. `SIF checks = SUCCESS`;
4. prova `testWorkerPersistsConfiguredAeatTargetEnvironmentOnSubmissionAttempt` PASS;
5. `AeatReleaseGateTest` PASS dins del runner UC-009.

Fins que Actions arribi a executar passos, l'estat correcte és **IMPLEMENTAT / CI HEAD NO EXECUTAT**. Vegeu `documentacio/09-evidencies/UC-009/01-ci-runtime-revalidacio-2026-10-08.md`.

## 6. Pendents operatius que NO es tanquen amb aquest PR

Protocol executable: `documentacio/09-evidencies/UC-009/02-acceptacio-preproduccio-uc-009.md`.

1. desplegar SIF i intranet a preproducció;
2. aplicar/verificar migracions;
3. configurar secrets HMAC i rols READ/RECONCILE reals;
4. acreditar l'alta del menú `/sif-registres-aeat.php`;
5. provar usuari autoritzat i no autoritzat;
6. provar summary/list/detail/preflight sobre el runtime desplegat;
7. executar un REVIEW controlat sense segon SOAP;
8. instal·lar i validar certificat privat des del mateix worker;
9. executar un enviament real a l'endpoint AEAT TEST;
10. custodiar request/response, hashes, estat/CSV i evidència no secreta;
11. mantenir PROD en NO-GO fins qualificació i release explícita.

## 7. Criteri de tancament

### Tancament tècnic/documental

Es podrà marcar **AUDIT_CLOSED_TECHNICALLY** quan Actions torni a assignar runner i:
- el CI del HEAD #213 sigui verd;
- fitxa, classes, seqüències i activitats reflecteixin TEST/PROD i release gate;
- no quedi cap afirmació que descrigui `SoapTransport` com a exclusivament TEST;
- la traçabilitat GAP09-29…52 quedi actualitzada i GAP09-36 consti explícitament com a bloqueig extern de CI.

### Tancament operatiu

Només després de l'evidència real de preproducció.

### Producció

Continua **NO-GO** fins que existeixi qualificació explícita, certificat/configuració reals, preflight verd, release gate autoritzat i evidència operativa conservada.


## 8. Manifest d'entrega

Índex consolidat de lliurables i estat final d'aquest tall:
`documentacio/09-evidencies/UC-009/03-manifest-entrega-uc-009-2026-10-08.md`.
