# UC-020 — Composició offline del preflight PAY/SIF abans de crear una intenció Redsys

**Revisió:** 19/10/2026. **Base contrastada:** `main@2e896a69ed75921cf65d157b1264f8590341eec5`. **Branca candidata:** [PR #1162](https://github.com/orgmeriemprismacat-del/verifactu/pull/1162) (DRAFT, sense merge). **Abast d'aquest lot:** prova d'interacció entre quatre dependències de producció ja corregides a #1162, sense tocar codi d'un front propietari.

## Subrecorregut verificat

La crida de pagament AP de `PrismaStudentCourseCheckoutService::stageAndCreateIntent` fa diversos controls en la seva transacció. Aquesta prova reprodueix **en el mateix ordre relatiu** el subconjunt executable següent, amb les classes **reals**:

1. `EnrollmentPaymentFlowLockRepository::lockInscription`: crea o reutilitza el mutex SIF per `INSCRIPCIO=41` i confirma el `SELECT ... FOR UPDATE`.
2. `PaymentLinkSourceBlockGuard::assertCourseLinkUsable`: comprova primer `GroupSchoolPayerTakeoverGuard` (estat de cessió escolar del deute) i després la revocació opcional de l'enllaç `CURS/USOC_ALUMNE`. La flag s'activa només dins el procés de test.
3. `RedsysCourseSifBalanceGuard::reconcile`: exigeix el lock de saldo `ID_INSC=41, IDPAG=700, CONTRACT_TOTAL=90.00`, les intencions prèvies i els ledgers confirmats del SIF.

**Aquesta no és la seqüència completa del servei:** entre el mutex i el guard d'enllaç el checkout real també passa pel control documental `DiscountEvidenceCheckoutProvenanceGuard` (front #1060/#1098); abans del saldo també consulta `InvoiceBeforePaymentCoverageRepository` (front #1143). El test els **omet deliberadament**, així com la construcció d'intenció `RedsysPaymentIntentService` i l'emissió fiscal. No confondre una prova del subgraf amb l'execució d'`stageAndCreateIntent`, un rollback o una reserva bancària.

## Nova regressió

`sif/tests/run-uc020-payment-preflight-composed-pdo-offline.php` — blob Git `9ef0406ad54f5344a4dac8d9df1dadaa15229ef8` — fa servir PHP 8.4.24 i una classe `PDO` sintètica, sense obrir connexions. Comprova les **11 crides SQL** esperades quan la flag de revocació està ON, la correspondència de paràmetres i que no s'executa cap consulta posterior davant un error d'un guard previ. També cobreix la política amb revocació OFF, cessió escolar COMMITTED, revocació detectada, absència legítima de taula opcional, congelació errònia d'IDPAG/import i una quota de 90 € amb 30 € confirmats i 60 € pendents.

- Errors sintètics `prepare/execute/query=false`, `PDOException`, `fetchColumn` i `fetchAll` fallits en els 11 punts consultats.
- `409` per conflictes comercials confirmats, `503` per fallada tècnica; cap error de consulta es converteix en permís per avançar al ledger.
- No es modifica cap regla de preu, elegibilitat Alumne PrisMa, límit de pagament, cobrament bancari, política escolar, flag de hosting o fiscalitat.
- Test identificat i documentat com a **COMPOSICIÓ PARCIAL**: no accepta un resultat verd com a GO global de l'UC.

## Fonts i resultats

[Evidència reproduïble](../../05-proves-i-evidencies/UC-020/2026-10-19-preflight-lock-source-balance-composed-64-pass.md) amb SHA exactes, comanda, matriu de resultats i límits. **64/64 PASS**, PHP CLI 8.4.24; **6/6** `php -l` PASS. Els bytes de les cinc dependències i del runner executats coincideixen amb els blobs GitHub.

## Dependències externes al lot

- **#1060** és propietària de `PrismaStudentCourseCheckoutService` i de la verificació completa `assertNoUnsettledIntent`; aquesta prova no en fa una implementació paral·lela.
- **#1143** és propietària d'`InvoiceBeforePaymentCoverageRepository`, encara un gate crític perquè un `fetchAll=false` no pugui semblar absència de factura emesa abans de cobrar.
- **#976** és propietària del repositori i servei d'intencions Redsys; no s'ha canviat cap ruta de callback o pagament.
- **#1156/#963** WEB i preview, **#1052** PriceGuard, **#973** documental sensible; estats independents, sense portar branques antigues sobre `main`.

**Estat:** PROVAT offline en DRAFT; NO EXECUTAT MySQL de dues connexions, HTTP/HMAC, Redsys sandbox, PDF/QR/AEAT, DEV/PRE/PROD, SMTP o validació fiscal. No merge, DDL, dades reals, flags ni desplegament.
