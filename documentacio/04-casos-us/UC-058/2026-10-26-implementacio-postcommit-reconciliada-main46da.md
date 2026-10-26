# UC-058 · Reconciliació del recorregut postcommit amb main (26/10/2026)

**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Referència main auditada:** `46da43261aa29de0360ac4d99bf7830c6a7c5e6a`  
**Candidata:** PR [#1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331), composició inicial `7af446efaf0f0d87ce11438a2c7d9e04d1b1fcb9` (68 commits davant / 0 darrere respecte al main indicat), **DRAFT / NO-GO**.  
**Reserva abans de reconciliar:** `archive/uc002-023-047-058-1331-before-main-46da-20261026` (`f8d97c1d6bc7f0af26d98a0e30d0e9d6ac9a93b6`).

## Contracte i propietats

Es manté `DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01`: UC-002, UC-023, UC-047 i UC-058 són parts d'un mateix recorregut, però el fet d'unir codi no valida els quatre casos globalment. El cobrament/factura SIF estan **confirmats abans** del resum WEB versionat i la notificació UC-058; l'error del postcommit no crea un segon CHARGE/F1, no envia SMTP directament i no pot tornar el cobrament confirmat a «fallit».

Les rutes i les responsabilitats es preserven:
- `sif/public/api/payments/register.php` (UC-002): conserva `PaymentActionGateway` i les decisions d'auditoria/rebuig del main actual. El projector WEB i el consumidor d'outbox postcommit tenen cadascun una frontera `try/catch` que retorna PENDING/REVIEW i `retry_payment=false`.
- `Uc023FamilyPostcommitRecovery`: font original SIF i `UUID_PAYMENT`, lot màxim 100, resum UC-047 tipificat abans d'UC-058; sense segon recuperador ni operacions monetàries.
- `ManualCourseReceiptNoticeService`: un BEGIN incert és tractat conservadorament. `beginTransaction()` amb `false` o excepció exigeix rollback best-effort si existeix transacció; no pot continuar a SELECT, enqueue o COMMIT. Un COMMIT incert de notificació segueix requerint consulta de la clau d'outbox original, no reenviar cobrament.
- `ManualCourseReceiptDeliveryWorker` i `ManualCourseReceiptMailComposer`: relectura de factura/CHARGE i del destinatari abans del claim i després del claim, comparació semàntica estricta del JSON, cap reenviament automàtic després d'acceptació SMTP incerta.
- El manifest PAY incorpora `Uc002OrdinaryManualReceiptPostcommitRuntime.php` i `Uc023FamilyPostcommitRecovery.php` **sense perdre** cap dels 1.112 fitxers SIF que ja constaven a main; 1.114 entrades úniques.

## Solapaments reconciliats selectivament

Només tres paths del delta de la PR conflictuaven amb l'avanç del main:
1. `00-control/01-governanca/registre-decisions.md`: conserva el registre actual, 18 línies històriques de decisions UC-058 sense esborrar-ne d'altres.
2. `sif/config/pay-domain-deployment.json`: extensió additiva de dues entrades, tota la resta preservada.
3. `sif/public/api/payments/register.php`: nova protecció postcommit mantenint el `PaymentActionGateway` i l'auditoria nova de main.

Els altres 44 paths revisats de la candidata es preserven amb els seus blobs de GitHub. La fusió és **només a la branca**; `main` no es modifica.

## Evidència i límits

- **IMPLEMENTAT EN BRANCA:** el tractament de BEGIN incert, commit `a3dbac107c6fe39d1502d5fd73f120c00f7462d0`.
- **PROVA PREPARADA (NO EXECUTADA EN PHP):** `php sif/tests/run-uc058-manual-notice-begin-no-db.php`, commit `f68b8619f82e17236aceaac06ab93105f2490b76`. Fake PDO per BEGIN fals/tardà, rollback fallit i transacció aliena; no DB, F1, CHARGE ni SMTP.
- **EXECUTAT:** 22/22 comprovacions estrictament **estructurals JS/V8**, sense prova semàntica PHP ni garantia de temps d'execució. Evidència [JSON](../../05-proves-i-evidencies/UC-058/2026-10-26-1331-main46da-structural-checks.json).
- **NO EXECUTAT / NO ACREDITAT:** `php -l` del nou SHA, runners PHP complets, MySQL8, 2 sessions, SMTP real/simulat, HTTP amb rols, navegador, builder PAY, FTP, E2E, validació al hosting. Validacions d'entorn ajornades a [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).
- **Propietats dependents:** UC-047 [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946) evoluciona en un front independent. El `SAVE_SEND` de notes/intranet [#1237](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237) és una notificació diferent, amb política encara incompleta; no activar-la amb el rebut manual UC-058.

**Estats:** DOCUMENTAT sí, IMPLEMENTAT només en branca candidata; PROVAT nativament no, VERIFICAT a DEV no, DESPLEGAT no. Cap merge de la candidata a main, DDL, canvi de flags, correus reals, cobrament, AEAT o desplegament.
