# UC-077 · Cobertura d'implementació i acceptació local

Encàrrec: «continua finss a tenir tot el cas dus implementat». Aquest dossier delimita el lliurament executable i vincula cada obligació amb el codi i les proves. No altera les fitxes/UML històrics pendents de validació funcional global, ni converteix una prova sintètica en qualificació AEAT.

## Matriu d'acceptació

| Requisit | Implementació executable | Evidència automatitzada |
| --- | --- | --- |
| R-77-01, snapshot i hash immutables | `FiscalQueueRepository::assertImmutablePayload`, `PayloadIdempotencyValidator`, `HashCalculator`; mateix registre i fiscal_order | SQLite tampered queue; proves de reconciliació rebutgen cadena alterada i registre diferent |
| Propietat i concurrència | `assertClaimOwnership`, claim token a complete/fail/review, `SerialWorker` amb lock per BD | SQLite obsolete claim; MySQL obsolete complete, dos processos i worker ocupat |
| R-77-02, tres intents totals i backoff | `FiscalQueueProcessor`, parsers UC054, rellotge MySQL; retry de transport només amb `AeatNotSentException` | MySQL retries same snapshot, dead-letter, deadline/timezone; SQLite pressupost de tres intents |
| Cada enviament té un intent durable abans de xarxa | `SerialWorker` injecta `AeatSubmissionAttemptRepository`; XML/hash/evidence ID preassignats | Workflow tests before/after accepted delivery, preassigned context, crash i recovery |
| CSV, XML, codi/error i resposta fiscal | `FiscalQueueRepository::complete`, ledger i `SoapTransport`/`EvidenceStore` | Accepted, accepted with errors, rejected, Unicode, hash d'ancoratge |
| Resultat incert sense reenviament cec | `FlowControlledTransport` conserva HOLD; processor a REVIEW/UNCERTAIN | timeout/desconegut, resultat o espera invàlids, restart bloquejat |
| Rebuig definitiu i esgotament a DLQ | `complete` conserva REJECTED fiscal i DEAD_LETTER; `fail`/`exhaust` limiten intents | Processor terminal rejection, exhaustion i head que bloqueja la cadena |
| Incidència, OPEN i alerta durable atòmics | `FiscalQueueIncidentRepository`, journal i operational event a la transacció fiscal | SQLite rollback d'alerta; MySQL journal conflict, event recovery i idempotència |
| Alerta visible amb autorització | `publish-aeat-alerts.php`, `AeatOperationalAlertPublisher`, `DashboardNotificationService` | MySQL dry-run/publicació/replay, rols, visibilitat, audit rollback, identitat corrupta |
| Diagnòstic/previsualització sense mutar | CLI preflight, API signada UC054 i projecció read-only UC009 | MySQL CLI/HTTP preflight, HMAC, permisos, replay i absència de mutacions fiscals |
| Recuperació després de crash | recovery stale → REVIEW, claim alliberat, intent STARTED → UNCERTAIN | Workflow crash entre enviament i resposta; rellotge de BD i bloqueig del següent job |
| Reconciliació sense reenviar | `AeatReviewReconciliationService` i `AeatEvidenceReconciliationService`; guardes de darrer intent, registre exacte i resposta | MySQL resultats acceptats/rebutjats, incidència terminal nova oberta, evidència incompleta/conflictiva rebutjada |
| R-77-03, emissió i job al mateix commit | Emissor UC001/UC069 existent, snapshot central i cua; worker només posterior | Workflow issue/subsanate/cancel i mateixa fotografia central; cap segona factura/registre/intent en reconciliació |
| CLI privat segur | worker rebutja flags desconeguts/duplicats i exigeix un destí; publicador rebutja modes incompatibles, límits i duplicats, i suprimeix advertiments privats | 14 proves de procés CLI real amb INI invàlid i secrets sintètics, sense SQL/HTTP; regressió UC054 bootstrap |
| Procedència i paquet | capa candidata explícita amb origen històric conservat; constructor estricte PAY | Gate candidat 25/25; 16 mutacions negatives; self-test runner 8/8; inspecció passiva SIF/WEB |

## Com executar la regressió

1. PHP 8.4 amb pdo_mysql, pdo_sqlite, mbstring, ctype, dom, xml i tokenizer.
2. `php sif/tests/run-uc077-cli-boundaries-no-db.php` i `php sif/tests/run-uc077-queue-sqlite.php`.
3. `php sif/scripts/run-uc009-offline.php --uc077-candidate`, `php sif/tests/run-uc077-provenance-no-db.php` i `php sif/tests/run-uc009-offline-gate-selftest.php`.
4. MySQL 8.4 local exclusiu, dades sintètiques i BD amb nom `sif_test*`: configurar SIF_ENV=test i SIF_DB_DSN/USER/PASSWORD de prova; `php sif/tests/run-uc077-mysql.php`. La suite aplica les migracions i és destructiva només en la BD de prova permesa; necessita port loopback per als tests HTTP i processos fills per concurrència.
5. `node sif/scripts/build-pay-dev-overlay.cjs <directori-temporal-nou> --require-complete`; inspectors `inspect-sif-code-release.php` i `inspect-web-pay-release.php` sobre les còpies privades generades. No copiar el paquet a cap hosting en aquesta tasca.

## Operació preparada

Configurar privadament AEAT TEST, certificat, custòdia d'evidències i connexió de l'entorn quan la responsable l'habiliti. Primer executar `preflight-aeat-worker.php`. Només llavors executar `run-aeat-worker.php --send-test` amb autorització d'aquell entorn. `--recover-stale` demana recuperació conservadora a REVIEW; no autoritza reenviar resultats incerts. El publicador d'alertes previsualitza per defecte; `--publish` requereix flag explícit i rols autoritzats. Tots els flags continuen OFF en les plantilles.

No hi ha una ordre de buidar DLQ, modificar el snapshot, alliberar automàticament HOLD incert o consultar AEAT remota sense evidència i permisos. La política pendent de reobertura manual no s'inventa com a funcionalitat obligatòria d'aquest lot: el contracte segur implementat immobilitza i deriva a revisió/reconciliació. SMTP, un nou front UC058 i qualificació fiscal/productiva no formen part del motor d'enviament UC077.

## Estat real

Implementació local del contracte tècnic d'UC077 coberta pels components i proves indicats, inclosa la integració d'alertes al panell. La responsable ha ajornat expressament DEV/PRE fins a completar el procés de compra, pujar el codi i donar accés. Pendents externs: ratificació de les concrecions tècniques documentades, qualificació de transport/certificat al hosting i CI amb runner real. No són proves executades ni autorització de merge/desplegament. PR #1340 continua en revisió.

## Resultat de la reexecució final

104/104 MySQL sobre 110 migracions; 14/14 CLI; 25/25 gate candidat; 15/15 SQLite; 16/16 mutacions de procedència; 8/8 self-test del runner i 7/7 bootstrap. Paquet estricte de 2.697 fitxers i inspectors SIF/WEB PASS, amb readyToActivate=false. Logs i hashes a [evidència final](../../05-proves-i-evidencies/UC-077/2026-10-26-implementation-complete.json). No hi ha una prova AEAT remota ni un deploy atribuïts a aquests resultats.

Correcció posterior de la configuració CI, sense canvi de runtime: [context runner del workflow UC077](10-correccio-workflow-ci-2026-10-26.md). La validació estàtica del YAML passa; no implica CI remota satisfactòria.
