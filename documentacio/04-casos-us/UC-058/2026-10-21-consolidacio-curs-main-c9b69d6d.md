# UC-058 — Consolidació final de codi CURS sobre main c9b69d6d

**Data:** 21/10/2026. **Main de base:** `c9b69d6da6f746131402725da030fc81cc83a681`. **Font de la PR #969:** `2a35fefea90500a43008afb8b0411f9bd7edca6f`. **Branca d'arxiu recuperable:** `archive/uc058-course-pre-reconcile-20261021-2a35fefa`. No s'ha fusionat a main, desplegat, fet FTP, DDL, activació de flags ni enviament.

## Per què s'ha reconstruït la mateixa PR

Des de la base antiga `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`, `main` ha acumulat **129 commits** en altres fronts. La comparació de paths no mostrava canvis concurrents als PHP, runners, README de scripts ni dossiers propis d'UC058; l'únic fitxer propi amb canvi concurrent era `00-control/01-governanca/registre-decisions.md`.

La branca es reconstrueix selectivament sobre el main nou. El registre de main blob `334080c60b6196afdd782317c412134e278f18b3` es conserva byte per byte i se li afegeix el bloc aprovat `DEC-UC058-BATCH-PRECLAIM-2026-10-16-01` + `DEC-UC058-HISTORICAL-RECEIPT-2026-10-16-02`, només una vegada; no es recupera un registre vell de #969 que pugui esborrar decisions d'UC087/088 o altres fronts.

## Codi executable preservat

- `sif/scripts/process-course-notification-outbox.php` @ blob `c7734df49e1764e3629fb2013414929dd4868830`: càrrega terminal read-only; versió de plantilla v1; UUID canònic; DEV QA recipient; opt-ins de transport; batch fix 20; errors preclaim que continuen; `--dry-run` sense SMTP; preclaim i postclaim de CHARGE confirmat SIF + recipient WEB; claim i intents sota servei canònic; tornada `SENDING` amb SMTP ambigu (excepció o `false`), `FAILED/PRE_SEND_CONFLICT` només abans d'SMTP.
- `sif/src/Service/CoursePaymentNotificationService.php` @ blob `1203153a67ea95d7d502e8fe83210497f621d4fe`: productor després del cobrament efectiu i de la projecció legacy, clau idempotent per Redsys `DS_ORDER`, fotografia històrica preservada davant replays.
- `sif/tests/Contract/uc058-course-preclaim-pure.php` @ `467f5c765fb53a804b83ce62836fba6313e7dd1f`; `sif/tests/run-uc058-worker-preflight-pure.php` @ `4733b724f30c6296a98f191b8fee38bfc8ae66b0`: regressions versionades sense serveis externs, encara NO EXECUTADES. `run-uc058-replay-pure.php` i `CoursePaymentNotificationContractTest.php` conserven el replay històric i les invariants de cobrament.
- Cap canvi en els escriptors fiscals, `NotificationOutboxDeliveryService` del main, `payment_transaction` o taules; cap escriptura addicional al worker fora del seu claim/compleció canònics.

## Límits funcionals i d'operació

El productor Redsys exigeix el mateix `DS_ORDER` i genera `CORRELATION_ID=REDSYS|ORDER` i `IDEMPOTENCY_KEY=NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:ORDER` que rellegeix el worker; `payment_amount` és decimal normalitzat en dos decimals. Els fronts de rebut manual (#903), GRUP (#976), PACK/REGAL ja integrat (#902) i l'inspector read-only (#1020) tenen propietaris i gates propis.

Per a #1020 s'ha preparat una candidata separada que afegeix **les dues rutes del lector** sobre el manifest PAY íntegre de main, sense copiar manifest d'un altre front, i manté #1165 per a la qualificació del builder i del paquet real. El manifest no es modifica dins #969.

**Verificacions:** comprovació estructural remota dels blobs i d'unicitat/ordre de guards, de l'encaix DS_ORDER entre productor i consumidor, de la paritat del registre, i de les dependències de release. **NO EXECUTATS expressament:** `php -l`, PHPUnit/runners PHP, MySQL8, SMTP sintètic en PHP, SMTP real, simultaneïtat, builder PAY, host/FTP, Redsys/AEAT/PDF i E2E.

**Estat:** desenvolupament funcional CURS complet en **candidata #969**. Els runners i l'entorn encara són pendents i no hi ha GO de release ni de merge.
