# UC-023 → UC-047 → UC-058 · Recuperació d'un rebut original (26/10/2026)

## Abast, decisió i propietat

S'aplica [DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01](../../../00-control/01-governanca/DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01.md), les regles de fraccionament i `AGENTS.md`. L'únic CLI de recuperació continua sent `sif/scripts/recover-uc023-web-family.php` del front propietari #1218. **No hi ha segon executor, nou cobrament, F1, DS_ORDER ni transport SMTP.**

Abans de la correcció, `--apply` només reprojectava els imports WEB de la família F1 de la inscripció, sense reprendre els resums versionats UC-047 ni la cua de rebut UC-058 corresponents a **cada `UUID_PAYMENT` confirmat original**. El resultat WEB no prova per si sol que els avisos s'hagin encolat.

## Implementació al front #1218

- S'afegeix `sif/src/Service/Uc023FamilyPostcommitRecovery.php` i s'invoca **després** que `CourseInstallmentFamilyWebProjection::sync` retorni un ACK WEB `ok=true` de la inscripció exacta. Manté `family_payment_status` original, i un `status=PROJECTED` tipificat per a l'orquestració. Un error UC-047/058 mai converteix el COMMIT SIF ni WEB en «pagament fallit».
- El servei cerca amb **SELECT exclusivament SIF**, límit de 100 `UUID_PAYMENT` originals de `INSTALLMENT_PAYMENT`/CHARGE/CONFIRMED amb origen d'inscripció. Per cada cobrament verifica una única assignació i moviment de fons, imports exactes en cèntims, mateixa inscripció, factura F1/A `ISSUED`, canal `INTRANET`, mètode manual/transferència i absència de `DS_ORDER`. Abans de començar cap writer UC-047/outbox, **valida tota la llista** i exigeix pertinença literal a `invoice_uuids` de la projecció WEB.
- Per cada identitat original `uuid_payment / uuid_factura / inscription_id`, crida l'únic `Uc047PostcommitInvoiceSummaryRuntime::afterCommit`, passant un ACK `status=PROJECTED` verificat. Només amb resum UC-047 `VERIFIED` tipificat pot cridar `Uc023PostcommitManualNoticeRuntime::afterCommit` de UC-058, amb els tres identificadors immutables. La cua UC-058 **torna a rellegir** SIF i WEB abans d'encolar.
- Retorna `postcommit_status`, recomptes i traça privada individual de `uuid_payment`, resum i `notification_outbox_status`. `PENDING` no és `SENT`; `SENDING`/ `SENT` reutilitzats no s'envien un altre cop. Tot resultat declara `retry_payment=false` i `smtp_attempted=false`. Les excepcions es contenen i només deixen `PENDING_OR_REVIEW`.

**Codi en propietària #1218, no fusionat a main:** `sif/scripts/recover-uc023-web-family.php`, `sif/src/Service/Uc023FamilyPostcommitRecovery.php`. Els dos runtimes UC-047/058 complets són dependències de `main` + [candidata #1221](https://github.com/orgmeriemprismacat-del/verifactu/pull/1221); **#1218 sola és una branca històrica divergida, no una distribució desplegable**.

## Proves preparades i ajornament

Nou contracte `sif/tests/run-uc023-family-postcommit-recovery-no-db.php`: PDO sentinel sense consultes, injecta originals sintètics i ACKs UC-047/outbox; cobreix dos pagaments, rebut nou i reutilitzat `SENT`, duplicat i factura aliena, inscripció o import alterats, falta de resum, `SENDING` falsament nou, transacció oberta, saldo WEB zero i ordre de passos. El runner és **font preparada, NO EXECUTADA**; no inclou prova real de les consultes MySQL.

Quan la responsable reprengui l'acceptació ajornada a [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239): `php -l` dels tres fitxers, executar contracte pur i la porta de 24 suites, MySQL8 amb origen i assignacions històriques, cursor i topall de 100, ACK perdut després del COMMIT SIF, WEB ja projectada, resum parcial, repetició sense nou CHARGE/F1 ni avís duplicat; permisos, flags, locks, HTTP i SMTP sink de DEV per separat. Les proves destructives només en `sif_test*` amb autorització, **mai** en `sif_dev` o `web_dev`.

## Auditoria de cablejat posterior (26/10/2026, candidata #1331)

**Correcció d'identitat SIF–WEB:** abans del primer intent UC-047, el recuperador exigeix que `family.idpag` vingui del resultat confirmat del projector WEB i sigui un identificador canònic positiu. La consulta SELECT dels CHARGE originals també llegeix `payment_transaction.IDPAG` i exigeix coincidència exacta. Cap valor del navegador no serveix d'IDPAG autoritatiu.

**Control de cèntims acumulats:** la suma dels rebuts originals recuperats pot ser parcial respecte al cobrament total de la família, però mai superior a `family.projected_payment`. Una família WEB desfasada queda `PENDING_OR_REVIEW` abans d'escriure un journal UC-047 o encuar UC-058. El resum UC-047 per aquest rebut d'assignació única ha de tenir `invoice_count===1`.

**Regressions preparades (no executades en PHP):** IDPAG absent, aliè i amb tipus inconsistent; import original acumulat superior al projectat; resum UC-047 multifactura; preservació de replay sense segon CHARGE ni SMTP. Blobs de la candidata: helper `42f931b201304cdae41f777de5f4dfa0691e8ddf`, runner `bdaa85f1579e0cc0ea6ffe9464fa771a229c6607`. Vegeu [evidència de verificacions de font](../../05-proves-i-evidencies/UC-002/2026-10-26-uc023-047-058-wiring-1331-structural.json).

**Punt d'entrada real comprovat:** `intranet/alumnes-pagaments.php`, `intranet/ajax/alumnes/efectuarPagament.php`, `intranet/ajax/alumnes/uc023FirstManualSettlement.php` i `sif/public/api/payments/uc023-first-manual-settlement.php` conserven HTTP **503 predispatch**. Hi ha adaptadors, contractes PHP i JS en el codi, però la barrera no acredita que la pantalla sigui accessible. No modificar-la per fer passar proves de desenvolupament. L'accés a la base de dades, la configuració HMAC i l'execució HTTP s'han de verificar a DEV en la fase ajornada.

**Abast no compost:** l'alerta SAVE_SEND de notes segueix pendent a #1237, i la PR #1243 proposava `queueManualReceiptNotice` contra `/api/payments/manual-notice.php`, una ruta que **sí que és present a `main`**, però amb **503 incondicional** (blob `d3a9868475c4b8fb91bb09d6df19e57e54bd4bab`). La proposta de client no està integrada a Intranet; no activar aquella via HMAC, ni confondre-la amb el nou consumidor intern postcommit UC-002 de la candidata #1331. Els rebuts manuals mantenen també el CLI privat existent. Les integracions UC-047 de #946 relatives a altres canals no s'importen en bloc. La candidata #1331 cobreix **aquest tram postcommit**; no pretén certificar tot el recorregut UC-002/023/047/058.

## Estat i limits de lliurament

**DOCUMENTAT + IMPLEMENTAT EN BRANCA #1218**, no a `main`. **PROVAT funcionalment, VERIFICAT EN ENTORN, DESPLEGAT:** no. No executar DDL, flags, FTP, SMTP ni pagaments; conservar GET econòmic 410, POST 503, pilot OFF i SAVE_SEND d'observacions separat. La promoció final exigeix reconciliar selectivament amb `main`, incloure el servei al manifest PAY de la candidata conjunta i conservar l'outbox idempotent existent.
