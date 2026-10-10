# Control UC-108 · reauditoria i reorganització selectiva
**Data:** 09/10/2026. **Font base:** `main@3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078`. **Resultat:** PARCIAL / NO-GO funcional.

## Lliurables nous
- `documentacio/04-casos-us/UC-108/00-auditoria-i-fitxa-2026-10-09.md`: flux funcional, quatre estats, inventari, troballes.
- `documentacio/04-casos-us/UC-108/01-uml-actual-final-reconciliats.md`: classes i seqüències, activitats per les quatre pàgines; ACTUAL estàtic i FINAL proposat.
- `documentacio/04-casos-us/UC-108/02-matriu-tracabilitat-i-acceptacio.md`: cada acció → pàgina → classe/endpoint → dades → diagrama → prova i evidència.
- `web/Uc108Validation.php` i `web/tests/uc108_validation_test.php`: promoció byte-a-byte del mòdul desenvolupat nou (absent a ORIGINAL), no connectat encara a una ruta executable.
- No tocar `original/`, `codi-drive/`, `sif/`, les carpetes d'intranet ni `documentacio-pendent-validacio/`.

## Fonts comprovades
- PR fusionades #8, #9, #10; hashes de blob ORIGINAL vs desenvolupat per PHP/JS/plantilles; codi actual de handlers PHP i JS.
- Problemes bloquejants: B01 variables `$input`/`$esPost`; B02 camps POST absents; B03 doble bloc i token; B04 concurrència; B05 verificador CBC no v2; B06 token en GET; B07/B09 contractes BD/mailing.
- Històrics NO reactivats com documentació vigent: `documentacio-pendent-validacio/07-uml-integrat/uc-108-*.md`.

## Prova real d'aquesta represa
- Validació unitaria pura: PHP lint de 2 fitxers OK, test **10 de 10 OK**.
- Comprovació Git blob: SHA de l'origen `cae231363a864650006cea59c40467ddd74269e4` i de test `69415bcb2efa28fe535a84fa2a664522a028991f`, reproduïts en còpia local.
- No afirmar comprovació HTTP, SQL, SMTP, Moodle, CI ni desplegament.

## Decisions pendents
- DEC-108-01: expiració i finestra de compatibilitat token.
- DEC-108-06: integrar o no operació gratuïta al SIF.
- Mailing A → baixa → B i estat de supressió UC-125.
- Esquema real i significat de `inscripcions_reptes.INSC_CURS`, `DATA_INSC` i `USUARI_MDL`; corresponsabilitat d'activació de secretaria.

**Condició d'integració:** només es pot considerar merge d'aquesta PR de documentació + mòdul pur després de contrast amb `main`; NO donar per integrats ni activats els handlers; no desplegar.


## Increment independent de contracte POST — 09/10/2026

- Branca: `audit/uc-108-contracte-post-2026-10-09`, base exacta `eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`. Destinació només del treball d'UC-108; no s'han modificat còpies de procedència, ni `original/`, ni `sif/`.
- Es modifica `web/Uc108Validation.php` per validar el contracte complet de P-TAS-03 en funció pura (sense enllaçar l'endpoint), i `web/tests/uc108_validation_test.php` per provar deu casos addicionals.
- Resultat local: `php -l` correcte sobre els dos fitxers; **20/20 assercions**. SHA blobs GitHub provats: `bc2498fedd8b64c8707b3333ac4c285fb61e7487`, `b6d196c6ab2da335d81ab6d31a427e61e4fd4738`.
- Documentació actualitzada: `documentacio/04-casos-us/UC-108/01-uml-actual-final-reconciliats.md`, `02-matriu-tracabilitat-i-acceptacio.md`, `03-validacio-contracte-post-2026-10-09.md`.
- **NO-GO funcional:** segueixen B01–B06 i els gates MySQL/SMTP/Moodle/CI, DEC-108-01, DEC-108-06 i mailing A→baixa→B. No hi ha cap cutover ni prova de desplegament.


## Tall incremental frontend 09/10/2026

Branca `audit/uc-108-frontend-transport-2026-10-09` (base `49c688706daf7c02f6019d5d02fdbc304b3f41c0`). Còpies modificades i justificades a `web/js1619773569/` per B02 i B06; eliminades crides AJAX hardcoded a producció a favor de same-origin. Scripts de pàgina no canviats; el nou JS no és desplegat ni carregat per cap plantilla. Test sense dependències externes: `web/tests/uc108_frontend_contract_test.js` amb 10/10 comprovacions de font en V8, sintaxi dels tres JS correcta; runner de PHP/Node disponible a `web/tests/run_uc108_transport_checks.sh`. Evidències detallades: `documentacio/04-casos-us/UC-108/04-transport-frontend-post-i-token-2026-10-09.md`. **NO-GO backend B01/B03/B04/B05**, ni proves HTTP/SQL/SMTP/Moodle o CI. Conservar originals i còpies intactes.


## Tall backend aïllat i provat — 09/10/2026

Branca audit/uc-108-backend-boundary-2026-10-09, base main@c34e0aa4afe36370a044c60d92cbc1fdad0aa322. Fitxers exclusius UC-108 nous: web/Uc108SubmissionBoundary.php (blob e0bf4d1b186233d053764cafd531662031be7437), web/tests/uc108_submission_boundary_test.php (blob 902bb743231363d80f51e7abdd60296465610e47), web/tests/run_uc108_backend_boundary_checks.sh i documentacio/04-casos-us/UC-108/05-frontera-backend-post-2026-10-09.md. PHP 8.4: 21/21 assercions i lints correctes sobre els bytes SHA. Sense cap codi endpoint nou, ni còpies històriques o nucli SIF modificats.

Nova evidència revisada de main: ConnexioBBDDSTMT ja inclou transaccions i named locks, però el handler legacy no inicialitza la seva connexió; buscarPagina() té connexió pròpia. El codi continua B01/B03/B04/B05 NO-GO, sense schema MySQL, SMTP, Moodle, GET/POST HTTP o CI. No confondre unitat pura amb desplegament.


## Tall transaccional aïllat — 09/10/2026

Branca `audit/uc-108-atomic-enrollment-2026-10-09` sobre `main@2235b2d2f86e6960253caf463a55180f4eaeddea`. Nou `web/Uc108AtomicEnrollment.php`, blob exacte `20ef20a1ddde1070ab98d99ab3a5651b93602fc1`; test `web/tests/uc108_atomic_enrollment_test.php`, blob `b222b2b3a45b8e392ebddfca8e153caeeeba0fd0`. PHP 8.4 local: lints 2/2 i 22/22 proves de fake DB, inclou errors a lock, begin, callback, commit i rollback. Runner canònic backend ampliat; no execució conjunta acreditada. Documentació i UML `documentacio/04-casos-us/UC-108/06-frontera-transaccional-i-proves-2026-10-09.md`. **No** s'ha canviat handler, original/, codi-drive/, sif/ ni component compartit. B04 segueix NO-GO fins a DDL MySQL + adapter + prova concurrència, com B01/B03/B05 i outbox.


## Incidència de contracte real JS/PHP (09/10/2026)

La promoció de #319 contenia una hipòtesi incorrecta: acceptava només `/inscripcions/tastets/{slug}` mentre el JS de #310 envia `/tastets/{slug}` després de transformar `vectUrlPagina[2]/[3]`. Branca `fix/uc-108-route-contract-2026-10-09`: s'ha corregit el parser de `web/` (blob `ff77d26e87efeefc0ff18970228afb01a2897677`), test 24/24 (blob `880449351c8a7fdb8453ea7c9099fd743713ba39`) i test JS 11/11 (blob `20bf45cdd99011cf5ac196030c7cdf26e88a3805`). PHP 8.4: hashes git locals idèntics als blobs remots, 3 lints OK i 24/24 assertions. El contracte real queda provat aïlladament; **cap endpoint PHP, BD, SMTP, Moodle o producció verificat**. Vegeu `documentacio/04-casos-us/UC-108/07-contracte-ruta-real-post-2026-10-09.md`.


## Tall preflight real MySQL preparat (09/10/2026)

Branca `audit/uc-108-legacy-schema-readiness-2026-10-09` sobre main@89e3341338cf867b220754b5c4e20081ab60bf1a. `web/Uc108LegacySchemaReadiness.php` SHA `b93f51a416f1f1831a58aa8de291ef18d4ca7260`, `web/tools/uc108_schema_inventory.php` SHA `bb4e8bf6db219ef27c31ccbfeae196cdf59ce193`, test `web/tests/uc108_schema_readiness_test.php` SHA `166fc86fd3246a80d6aeab1a381b744fc1ba09f1`. 3/3 lints PHP 8.4 i **13/13** tests simulats. L'eina refusa execució sense ACK=READ_ONLY i/o configuració DB, consultes només INFORMATION_SCHEMA, no dades de persones/DDL. Runner UC-108 ampliat. **No** s'ha connectat a BD real. Semàfor NO-GO fins a DDL i índexs acreditats, adapter SQL, concurrència i política UC-125/SMTP. Referència: fitxa 08.


## Tall de consulta legacy i decisions de duplicat (09/10/2026)

Branca `audit/uc-108-legacy-read-model-2026-10-09` sobre `main@36d26dcdb73bcf325120bfd16884cb4f02a84349`. Implementada classe desconnectada `web/Uc108LegacyRegistrationReadModel.php` (SHA Git `570aa3a5f606f956f6e5158a5914d1f4bc5e5a5c`) i test `web/tests/uc108_legacy_registration_read_model_test.php` (`b8cee255fa23890f96257fea69e4852e98e3d809`). Reproduït PHP 8.4 local amb `Uc108Validation.php` de `main` byte-a-byte (SHA `bc2498fedd8b64c8707b3333ac4c285fb61e7487`): 2/2 lints i **34/34 PASS**. Consultes `amigable`, `reptes`, `inscripcions_reptes`, només SELECT, parametritzades, resultats fail-closed; cap INSERT, SMTP o HTTP. Fitxa `documentacio/04-casos-us/UC-108/09-read-model-consultes-i-idempotencia-2026-10-09.md`. **No** s'han executat MySQL/CI/E2E; `CANDIDATE_UNVERIFIED` no autoritza alta. `original/`, `codi-drive/`, `sif/` intactes.


## Recheck transaccional sense INSERT (09/10/2026)

Branca `audit/uc-108-recheck-sota-lock-2026-10-09`, base `main@a3f576f8cd0b55eb55b566a14543aaab14440860`. Nou `web/Uc108EnrollmentReadCoordinator.php` SHA `541fcddf7c0d675daad3b67f2676efbdcdd38890`, test `web/tests/uc108_enrollment_read_coordinator_test.php` SHA `9250c12645c0ead0a5885d889809a51d58885432`; 2 lints PHP 8.4.24 i **32/32** proves locals, fitxers Git byte-a-byte idèntics. Combina frontera transaccional REAL de main (SHA `20ef20a1ddde1070ab98d99ab3a5651b93602fc1`) amb DOBLE del model SQL: no prova MySQL. El runner canònic es modifica per incloure'ls. Política fail-closed: qualsevol decisió retorna `writeAllowed=false`. Cap handler, DML, SMTP, Moodle, original/, codi-drive/ o sif/ modificat. Fitxa `documentacio/04-casos-us/UC-108/10-revalidacio-transaccional-doble-lectura-2026-10-09.md`. Continua NO-GO fins a DDL, MySQL concurrent i outbox.


## Evidència real de composició, amb MySQL simulat (09/10/2026)

Branca `test/uc-108-composicio-real-sense-db-2026-10-09`. S'ha afegit `web/tests/uc108_composed_read_transaction_test.php` SHA `086f55258563cb4a2ee5f2a28d88476286027d28`, reproduït localment amb PHP 8.4.24: **17/17** casos + lint OK. Importa quatre classes reals (validador, read model, atomic enrollment i coordinador), sense dobles d'aquestes classes; només dobles de DB/statement. Confirma 3 SELECT abans + 3 després de lock, claus i dades vinculades, duplicat/baixa sobrevinguda, curs revocat i fail-closed sense cap DML. Runner canònic ampliat. **No** és E2E, MySQL real, CI remota verda ni prova de producció; semàfor NO-GO inalterat. No s'han tocat `original/`, `codi-drive/` ni `sif/`.


## Hardening d'outcomes transaccionals (10/10/2026)

Branca `fix/uc-108-atomic-outcome-2026-10-10`. `web/Uc108AtomicEnrollment.php` SHA `37bb090c854dd3427bda6579e513a9531dae5b83`, test nou `web/tests/uc108_atomic_outcome_test.php` SHA `ea8199ccb625e91871faadd1027f1f66a8c753d6`, regressió existent actualitzada `web/tests/uc108_atomic_enrollment_test.php` SHA `7f2312733a1aaa910f51573f66ae2ecc136ddc75`. Execució PHP 8.4 local amb blobs idèntics de GitHub: dos tests 16/16 + 22/22, lints correctes. COMMIT ambigu i unlock fallit després de commit distingits; els errors primaris preservats i retorn false observable tractat com a fallada. Sense DML/endpoint/DDL; no s'ha comprovat el servidor MySQL real. La classe `ConnexioBBDDSTMT` legacy no valida resultat RELEASE_LOCK, observació P0 pendent. Fitxa `documentacio/04-casos-us/UC-108/11-classificacio-outcome-commit-rollback-release-2026-10-10.md`. Semàfor NO-GO.


## Sessió MySQL estricta read-only, sense modificar legacy (10/10/2026)

Branca `fix/uc-108-strict-read-session-2026-10-10`. `web/Uc108StrictReadSession.php` blob `19f9630840294f4207a86eee29c657c93c060e7e`; `web/tests/uc108_strict_read_session_test.php` blob `fc85ed08eda16f3403fee9551c62f9d3fad3a23c` amb **48/48 PASS**, PHP 8.4.24 (mock native mysqli); `web/tools/uc108_mysql_two_session_lock_probe.php` blob `1b60a6fffd3e01ce1cf3f803eb10be84252775da`, lint OK i gates sense ACK / extensió mysqli codi 2; **no executat en MySQL real**. Runner backend ampliat, proves/release i SQL amb allowlist exacta de quatre SELECT (inclòs bloqueig SELECT INTO OUTFILE); protegeix contra el `releaseNamedLock()` void de la dependència històrica sense editar-la. Fitxa `documentacio/04-casos-us/UC-108/12-sessio-mysql-estricta-i-prova-dos-clients-2026-10-10.md`. DDL, MySQL 2 sessions real, unicitat normalitzada, altres writers, INSERT/outbox, SMTP, Moodle i producció continuen NO-GO. No es modifica `original/`, `codi-drive/` ni `sif/`.


## Test integrat estricte de cinc classes reals (10/10/2026)

Branca `test/uc-108-strict-composition-five-real-classes-2026-10-10` sobre main@`b0e78ccddde6be4e216fa4e75a60441e480bd65e`. Fitxer nou `web/tests/uc108_strict_composed_transaction_test.php` SHA Git `3814ce811133220f31282219b6301d828988c289`; reproduït en PHP 8.4.24 local: lint correcte, **25/25 PASS**. Cinc classes reals amb SHAs Git exactes: validador `bc2498...`, read model `570aa3...`, coordinador `541fc...`, atomic `37bb0...`, sessió estricta `19f963...`. Només connexió/stmt simulat. 3 SELECT + GET_LOCK + BEGIN + 3 SELECT + COMMIT + RELEASE, duplicats sobrevinguts, estats INSC_CURS 0/1, canvis curs, errors lock/commit/rollback/release. Runner canònic ampliat. **No** és MySQL real, concurrència real, CI verda o HTTP/producció. Fitxa `documentacio/04-casos-us/UC-108/13-prova-integrada-cinc-classes-2026-10-10.md`. Cap DML ni canvi a `original/`, `codi-drive/`, `sif/`.


## Detecció i correcció de fals positiu de contenció GET_LOCK (10/10/2026)

A `web/tools/uc108_mysql_two_session_lock_probe.php` el `catch (RuntimeException)` genèric podia tractar errors SQL com a bloqueig competidor correcte. A la branca `fix/uc-108-lock-contention-false-positive-2026-10-10`, `Uc108StrictReadSession` introdueix `Uc108NamedLockAcquisitionException(reason=CONTENDED|UNKNOWN)` i el probe només accepta CONTENDED per `GET_LOCK=0`. Nou test `web/tests/uc108_named_lock_contention_test.php` blob `18fba7b969b8d14440008ee1e0d9f86761410f8d`, **25/25 PASS** PHP 8.4.24 amb fake DB. Runner ampliat. **No executat** MySQL real / HTTP / INSERT; NO-GO inalterat. Fitxa `documentacio/04-casos-us/UC-108/14-corregir-fals-positiu-prova-get-lock-2026-10-10.md`.


## Prova MySQL read-only real preparada, no executada (10/10/2026)

A la branca `test/uc-108-controlled-read-flow-cli-2026-10-10`, nou CLI `web/tools/uc108_mysql_controlled_read_flow_probe.php` blob `5d8deb27912fc586fdce8bd20c6314b9d360ae2a`: executa quan se n'autoritzi l'ús el flux de cinc classes reals amb `mysqli`, tastet actiu i document sintètic generat aleatòriament, només consultes read-only + GET_LOCK/COMMIT/RELEASE. PHP 8.4.24 lint local OK, ACK absent exit 2 i mysqli absent exit 2; **cap connexió MySQL real feta**. Runner ampliat amb lint però no executa el probe automàticament. Cap INSERT/outbox/HTTP/SMTP/Moodle ni canvis a original/codi-drive/sif. Fitxa `documentacio/04-casos-us/UC-108/15-prova-lectura-real-controlada-sense-alta-2026-10-10.md`. Semàfor NO-GO.


## Revisió dels índexs ÚNICS i camps NULL de l'esquema (10/10/2026)

Branca `fix/uc-108-schema-unique-status-nullable-2026-10-10`. Troballa: l'auditoria acceptava `UNIQUE(CURS,DNI,INSC_CURS)` com a candidata de curs/document, tot i permetre dues files amb estats diferents; també no comprovava si `CURS`/`DNI` permetien NULL. `web/Uc108LegacySchemaReadiness.php` ara separa unicitat global crua d'unicitat limitada per estat, comprova `IS_NULLABLE` i rebutja indexos incomplets, prefixats o posicions no contigües. `web/tests/uc108_schema_readiness_test.php` amplia a **26/26** comprovacions amb metadades sintètiques PHP 8.4 local. Mai acredita DDL/MySQL real, índex canònic ni autoritza alta; NO-GO. Fitxa `documentacio/04-casos-us/UC-108/16-indexos-uniques-global-vs-estat-nullabilitat-2026-10-10.md`. No es modifica original/, codi-drive/, sif/ ni DB.
