# UC-111 — Control transversal: journal durable secretaria, 09/10/2026

**Branca DRAFT:** `feat/uc-111-secretary-decision-journal-v2-2026-10-09`. Base inicial `main@89e3341338cf867b220754b5c4e20081ab60bf1a`; creada després de fusionar política pura [PR #359](https://github.com/orgmeriemprismacat-del/verifactu/pull/359). No es duplica aquesta política.

## Treball desenvolupat en aquesta branca, NO integrat

- **Nova migració additiva SIF:** `sif/database/migrations/2026_10_09_000038_add_novice_secretary_decision_journal.sql`.
- **Nou repositori SIF:** `sif/src/Repository/NoviceSecretaryDecisionJournalRepository.php`. API `begin`, `confirmLegacy`, `confirmProjection`, `confirmOutbox`, `requireManualReview`, `findOpen`; cada checkpoint reconsulta estat SIF/legacy/outbox real i només modifica la taula journal.
- **Tests MySQL de la branca:** `sif/tests/Integration/NovicePromotionSecretaryJournalRepositoryTest.php` — 8 casos: intents, replays, actor, checkpoints, drift de DNI/party key, destinataris i SMTP prematur, review terminal. **CREATS, NO EXECUTATS**.
- **Dossier d'arquitectura/seqüència:** `documentacio/04-casos-us/UC-111/09-journal-durable-secretaria-2026-10-09.md` + índex UC-111.

## Registre de contrast de main

- `NovicePromotionSecretaryDecisionProjector` i `NovicePromotionDecisionReconciler` existents; **NO duplicar**.
- `NotificationOutboxRepository` existent; **NO duplicar**.
- `UsocValidationDecisionRepository` i migració USOC de 30/09 ja estableixen patró precedent de journal de decisions, però no són intercanviables amb JASOM.
- PR #300, #309, #326, #335 i #359 integrades a main. No rescatar còpies obsoletes des de branches.
- PR #290 (handler SMTP pre-SIF), #327 (outbox després projecció) i #349 (writer legacy sense SMTP) segueixen DRAFT / NO MERGE.
- Issue [#311](https://github.com/orgmeriemprismacat-del/verifactu/issues/311) continua P0 NO-GO.

## Correccions recents, sense integració (revisió del 09/10 a les 16:49+02:00)

- `NoviceSecretaryDecisionJournalRepository::matchingLegacyStatus()` comprova en **cada** checkpoint que `inscripcions.DNI` i `commercial_operation_party.NIF_CIF` corresponen al mateix titular, fins i tot en replay.
- `assertSifProjected()` exigeix també `discount_validation.SUBJECT_PARTY_KEY == commercial_operation_party.PARTY_KEY`; un canvi de titular canònic invalida la confirmació.
- `confirmOutbox(..., secretaryEmail)` té una signatura **nova** encara només a la PR DRAFT #364: exigeix correu de secretaria des de configuració del servidor, comprova amb SHA-256 els dos destinataris reals, la versió del template i el payload JASOM, i rebutja el primer checkpoint quan un missatge ja està en `SENDING`/enviat/fallit.
- `sif/tests/Integration/NovicePromotionSecretaryJournalRepositoryTest.php` ja té **8 casos** amb alteració de DNI, `PARTY_KEY`, destinataris, `SENDING` prematur i drift de decisió SIF. **No han estat executats sobre MySQL 8**. No existeix cap desplegament.
- Les PR #290, #327 i #349 **NO s'han fusionat**. Coordinar especialment #327 perquè ningú no utilitzi una signatura antiga del journal ni activi el worker sense el gate real.

## Gates de validació i dependències

1. Test real MySQL 8 sobre `sif_test*` i BD legacy de prova isolada. Inspeccionar schema, hashes migració i UNIQUE keys, més repositoris existents.
2. Dues sessions simultànies amb conflicte del mateix `ID_INSC`, mateix/diferent actor i requestId; rollback després d'error; assegurar 409 sense efectes.
3. Verificar índexs, cost de bloqueig amb connexions SIF+legacy; evitar transacció distribuïda fictícia.
4. Revalidar lligam DNI SIF/legacy; roles/CSRF/actor real al controlador; reconciliador intern de `findOpen` amb una identitat de servei auditable, no impersonar l'actor.
5. Integrar únicament després de tests, sense tocar SMTP de producció fins tancar issue #311 i assegurar templates SMTP privats.
6. No fer cap acció en `original/`, `codi-drive/`, `sif/` econòmic existent, producció ni dades reals.

**Evidència parcial acreditada:** política pura de la PR #359: PHP 8.4.24 local, 3 proves/14 asserts PASS, hash Git exacte. **NO** interpretar això com a prova del repositori MySQL ni migració.

## Dependència nova — gate SMTP abans del claim (PR dependent del 09/10, NO MERGE)

Branca `fix/uc-111-preclaim-journal-gate-2026-10-09` **basada en el HEAD de la PR #364**, no en el main. El dif de la branca dependent no s'ha de fusionar a main sense incloure també la migració del journal, les seves claus d'idempotència i les proves conjuntes.

- La taula `novice_secretary_decision_journal` **candidata i no desplegada** conserva també `STUDENT_RECIPIENT_HASH` i `SECRETARY_RECIPIENT_HASH` després de comparar els emails amb les fonts fiables; no conté cap email en clar.
- `NoviceSecretaryOutboxDeliveryGate` consulta i bloqueja el journal **abans** que el `NotificationOutboxDeliveryService::claim()` bloquegi l'outbox. Només autoritza missatges JASOM ALUMNE/SECRETARIA relacionats amb un journal `OUTBOX_QUEUED`, UUIDs, digest, template v1 i payload exactes.
- `NotificationOutboxDeliveryService` compara la lectura prèvia sense lock amb la posterior bloquejada, i rebutja canvis entre lectures. El guard és fail closed davant migració inexistent.
- Tests: `sif/tests/Integration/NovicePromotionSecretaryOutboxDeliveryGateTest.php` (6 tests MySQL), `sif/tests/Unit/NovicePromotionSecretaryOutboxDeliveryGateUnitTest.php` (2 tests purs amb 6 assercions). **Encara no executats** amb el runner canònic ni MySQL.
- Diagrama i contracte a `documentacio/04-casos-us/UC-111/10-preclaim-journal-gate-2026-10-09.md`.
- Dependències no integrades: #364 journal, #327 productor outbox, #349 writer sense SMTP, #290 handler bloquejat; P0 #311 continua obert.

**Límit:** no existeix transacció distribuïda WEB/SIF ni exactly-once SMTP. Falta gate del worker real contra el journal, més preproducció, dues connexions simultànies i fallades injectades. **NO-GO / NO DEPLOY.**

## 10/10/2026 · Auditoria addicional PR #390 (dependent)

- **Correcció del ledger:** la migració de journal `2026_10_09_000038_add_novice_secretary_decision_journal.sql` és idèntica al blob original de #364 (`10b5186f42efa0a64cbf42926c06d454a6842ccf`). Nova migració additiva `2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql`, no reescriure hashes registrats.
- **Gate ampliat:** `applies()` considera `IDEMPOTENCY_KEY`, `TEMPLATE_CODE` i `CORRELATION_ID`. En cada `lockReady()` es verifica també el SIF comercial actual, l'estat de `discount_validation` i el `PARTY_KEY` abans del claim d'SMTP, amb ordre journal → operació SIF → outbox.
- **QA augmentada:** 8 casos MySQL + 2 unit tests de classificació + 1 test unitari d'immobilitat de migracions. Els fitxers són al repo, **cap test MySQL ni suite canònica d'aquesta branca es considera PASS**.
- **Bloqueig:** la deriva a BD WEB no pot quedar protegida per un worker que només té connexió SIF; cal reconciliació, propietat d'un flux de secretaria autenticat i cutover sense els correus legacy. PR #290/#327/#349/#364/#390 segueixen DRAFT. P0 #311 NO-GO.

## 10/10/2026 — tall nou PR #390: concurrència i resultat de CI

- Contrastos de la branca dependent: 000038 original `10b5186f42efa0a64cbf42926c06d454a6842ccf` **preservada**; nova migració additiva `2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql`.
- `NoviceSecretaryOutboxDeliveryGate` intercepta també correlació `NOVICE|DECISION|` i rellegeix SIF `commercial_operation`, `discount_validation`, `commercial_operation_party` abans de `NotificationOutboxDeliveryService::claim()`.
- Test nou `testAConcurrentJournalLockPreventsClaimUntilReleased()`: dues connexions MySQL, primer worker fa `FOR UPDATE`, segon ha de rebre `SifException` 503 i cap intent d'enviament; en alliberar lock, només un claim. **Prova escrita, NO executada**.
- Total HEAD: **9 casos d'integració MySQL** + 2 classificadors purs + 1 test pur d'evolució de migracions; 13/13 contractes estructurals de GitHub comprovats. SHA exactes dels blobs a PR #390. Sense suite completa/execució MySQL acreditada.
- GitHub Actions al HEAD `18647c8bc4c336600612cf26fc30b21968455440`: `uc111-tests`, `sif-tests`, `php-and-sif-tests` i `static-contract` marcats com a failure; el job `uc111-tests` retorna `steps=[]`. **No atribuir causa al codi sense logs.**
- **Cas de desplegament mixt NO-GO:** si 000038 s'aplica i `OUTBOX_QUEUED` s'enregistra abans de la 000039, els digest històrics són NULL. El gate ha de refusar aquestes files i requerir revisió/reconciliació segura; no fer backfill automàtic ni activar SMTP.

**Queden pendents** worker connectat al journal, coordinador autenticat, dues BD no atòmiques, prova de cursa real, recuperació de proveïdor SMTP incert, MySQL8, preproducció. #311 continua P0, totes #290/#327/#349/#364/#390 DRAFT.

## 10/10/2026 — Contracte canònic dels avisos en el journal

- La lectura `inscripcions.CORREU` s'ha recontrastat contra el codi real `codi-drive/intranet-actual/Intranet.php` (consulta `buscarInfoInscripcions` amb `ConnexioWeb`). **No són dades de MySQL executades ni confirma configuracions de producció**.
- A la branca dependent #390, `NoviceSecretaryDecisionJournalRepository::confirmOutbox()` ja compara el payload JSON **exacte**, no només les sis claus conegudes. Impedeix que un camp extra, com `alternate_recipient`, generi `OUTBOX_QUEUED` i després sigui rebutjat al gate SMTP.
- S'hi afegeix `NovicePromotionSecretaryJournalRepositoryTest::testExtraOrMaliciousOutboxPayloadCannotAdvanceJournal()`: comprova 409, persistència en `SIF_PROJECTED`, zero intents, i que el missatge normalitzat pot avançar després. **Prova escrita, NO EXECUTADA**.
- **Falta binding SMTP de destí efectiu**: el gate pre-claim contrasta hash però no és el worker que resol l'adreça final a enviar. Encara s'ha de provar que la destinació de transport coincideix amb el digest congelat, sense backfill o canvi implícit.
- El resultat continua **NO-GO** per a #364/#390 i per al cutover de #290. No es toca `original/`, `codi-drive/`, `main` ni producció.

## 10/10/2026 — Nou contracte de transport SMTP (DRAFT #390)

- Nou servei **read-only i encara no invocat per cap worker**: `sif/src/Service/NoviceSecretarySmtpRecipientGuard.php::authorize(PDO, uuidNotification, uuidDeliveryAttempt, resolvedEmail)`.
- Valida que existeixin una notificació i un intent `SENDING`, journal `OUTBOX_QUEUED`, rol i UUID correctes, hash congelat idèntic al hash del correu **realment resolt** i coherència actual amb operació/decisió/titular del SIF. Si passa, retorna exclusivament l'adreça normalitzada per utilitzar al transport.
- Afegides 4 regressions MySQL a `sif/tests/Integration/NovicePromotionSecretaryOutboxDeliveryGateTest.php`: destinatari correcte vs canviat, intent inexistent i revisió, intent fallit i drift de decisió/titular després del claim.
- Inventari DRAFT combinat: **9 proves d'integració journal + 13 preclaim/recipient = 22 proves MySQL escrites, NO executades**; 3 proves pures de classificació/migracions escrites, tampoc no executades com a suite canònica.
- **No confondre disponibilitat de la classe amb cutover SMTP:** el futur adaptador haurà de cridar `authorize()` i passar el valor retornat al missatge extern just abans del transport, amb errors i reintents conservadors. Una reversió després del check però abans de la xarxa continua essent una possible cursa. No es fa SMTP ni s'activa el legacy.
- Totes les PR #290/#327/#349/#364/#390 continuen DRAFT i el P0 #311 NO-GO; `main` i `original/`/`codi-drive/` intactes.

## 10/10/2026 — contrast DDL notificacions i nous gates de revalidació

- DDL de `notification_outbox` i `notification_delivery_attempt` recontrastada amb `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql` del `main`. Columns de plantilla, hash, payload, estat i intents existeixen a l'**esquema documentat**; MySQL real NO executat.
- `NoviceSecretarySmtpRecipientGuard` ara rellegeix **també** `PAYLOAD_JSON` després del `claim`, exigeix sis camps exactes i denega qualsevol alteració de la decisió o camp ocult. Test `testSmtpRecipientGuardDetectsPostClaimDecisionPayloadDrift()` incorporat.
- `NoviceSecretaryOutboxDeliveryGate::hasJournalBinding()` impedeix que un avís ja vinculat al journal esquivi el gate si se li treuen tots els marcadors UC-111. Si la taula journal encara no existeix, només una excepció MySQL exacta 1146/42S02 conserva enviaments genèrics; qualsevol altre error bloqueja.
- El lookup per UUID es recolza en nova migració `2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql` amb dos índexs. `000038` i `000039` es conserven sense alterar.
- Prova `testKnownJournalNoticeCannotBecomeGenericWhenAllThreeMarkersDisappear()` incorporada i segon test d'immobilitat de migracions. **Proves escrites, NO EXECUTADES**, sense worker real, SMTP, MySQL8 ni preproducció.
- **Risc encara NO-GO:** una notificació abans d'estar associada al journal que perdi tots els marcadors no es pot distingir sense un marcador immutable al productor; i el legacy WEB no està bloquejat per transaccions SIF. P0 #311 segueix obert, totes les PR #290/#327/#349/#364/#390 DRAFT.

## 10/10/2026 — PROVA EXECUTADA real del runner de la UC-111 (PHP 8.4.24)

- **Fitxer nou de test no-DB:** `sif/tests/run-uc111-pure-tests.php` a PR #390, Git blob `11dbc58e5e4116b944333c2c67fb8266e4c2624c`, `php -l` PASS.
- **Validació local real:** reconstrucció mínima de codi i fitxers exactes del repositori, tots amb SHA Git contrastats, PHP 8.4.24 CLI, comanda `php sif/tests/run-uc111-pure-tests.php` → **10 PASS / 0 FAIL / exit 0**. Inclou 3 pla notificacions, 3 política de fases, 2 classificador UC111 i 2 contracte textual de migracions.
- **Evidència amb manifest SHA i sortida:** `documentacio/04-casos-us/UC-111/11-evidencia-proves-pures-php-2026-10-10.md`.
- Aquesta prova NO requereix `pdo_mysql`; el runner canònic `sif/tests/run-uc111-tests.php` continua exigint-lo abans de cap test. **No és verificació MySQL**.
- **NO-GO P0 #311 mantingut:** totes les PR #290/#327/#349/#364/#390 en DRAFT; persistència MySQL 8, locks concurrents, crash-replay, HTTP, CSRF, certificació SMTP i transport real **NO EXECUTATS**.
- Cap cobrament, factura, email o taula real modificada; `main`, `original/`, `codi-drive/` i producció no tocats.

