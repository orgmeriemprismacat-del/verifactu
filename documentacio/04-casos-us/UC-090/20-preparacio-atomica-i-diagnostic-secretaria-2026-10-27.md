# UC-090 — Preparació atòmica i diagnòstic de fonts comercials

**27/10/2026 · PR #1295 DRAFT, NO-GO global.**

## 1. Preparació real de dues evidències en un mateix commit SIF

Nou LateDiscountPostpaymentEvidencePreparationService (blob 8f62de7e0cb513769bd0e347e10e0623072a62e7). A partir de dos lectors independents de decisions fiables del backend, i dins la transacció SIF del caller, congela **conjuntament** les files de uc090_postpayment_approved_price i uc090_postpayment_reviewed_proof. Les fonts no poden ser preus ni afirmacions de validació del POST del navegador.

Fa el lock canònic de matrícula, rellegeix l'expedient de Secretaria, comprova CHARGE i F1 originals, rol i grant per expedient, vigència i retroactivitat de la regla, import posterior en cèntims enters, autenticitat de la revisió de l'elegibilitat i subjecte, i bytes privats amb DiscountEvidencePrivateStorage::verifyPrivate(). Recalcula hashes, exigeix les dues files completes i fa readback amb els lectors canònics. Reintents diferents o amb una sola fila antiga es rebutgen. **Cap certificat fiscal ni execució de diners.**

Nou mètode LateDiscountPostpaymentApprovalJournal::prepareAndRecordFromIntakeWithCoverage(): uneix preparació de preu/prova, concessió comercial, cobertura N:M i link 1:1 en la mateixa transacció, amb rollback responsabilitat del caller. **Encara no està connectat a approve.php**: les fonts reals que autoritzen el preu i certifiquen la revisió privada són dependències pendents i no es poden substituir per camps HTTP.

### Coordinació amb propietat de transacció i rollback

Nou LateDiscountPostpaymentCommercialGrantApplication: l'aplicació obre i gestiona la transacció SIF completa, invoca prepareAndRecordFromIntakeWithCoverage, exigeix ACK comercial/cobertura/intake complet i fa commit. Davant un error de preparació, journal o commit intenta rollback; si el rollback també falla, exigeix conciliació abans del reintent. Continua sense endpoint operatiu fins a disposar de fonts autoritzades del preu i del justificant. Test versionat LateDiscountPostpaymentCommercialGrantApplicationFakePdoTest.php: **16 PASS**, SHA 350adadb03b18c27ef09b4719db7a6c7bedba053. Font productiva SHA f7ed95836158c6513acb34b9418ff81e07fb2f91.

## 2. Diagnòstic autoritzat per a Secretaria

Nou LateDiscountPostpaymentApprovalReadinessService i acció signada HMAC readiness a PAY/SIF. Torna un únic codi genèric: RULE_REVIEW_REQUIRED, FISCAL_SOURCE_REVIEW_REQUIRED, PRICE_REVIEW_REQUIRED, PRIVATE_EVIDENCE_REVIEW_REQUIRED o SOURCES_VERIFIED_NOT_GRANTED.

El SIF exigeix primer el grant d'aprovació específic i vigent per REQUEST_ID, actor i rol, i comprova les fonts sota transacció abans d'informar. Els errors de BD/infraestructura es propaguen, no es confonen amb absència de norma. La resposta no revela imports, proves privades, URL, documents ni drets econòmics.

Intranet incorpora el botó **Comprovar requisits al SIF** al formulari existent, AJAX amb sessió/CSRF i client HMAC PAY-DEV. L'estat de fonts verificades **no** és una concessió ni un GO fiscal/financer. Flags DEV continuen OFF.

## 3. Proves reproduïdes (PHP 8.4.24)

- Preparació atòmica: 21 PASS / 0 FAIL en runner local de fake PDO; la font productiva provada és byte-idèntica al blob GitHub, però el runner extens encara no és un test publicat al repositori.
- Contracte UTC/retroactivitat: 14 PASS / 0 FAIL; runner versionat LateDiscountPostpaymentEvidencePreparationContractTest.php, SHA 232c392e82834cce8df94b6c809094ebe9b21abd.
- Diagnòstic de prerequisites: 21 PASS / 0 FAIL; runner versionat LateDiscountPostpaymentApprovalReadinessFakePdoTest.php, SHA cf0ed01b8a3a218c24b3cb3eb945161704dd18e4.
- Aplicació propietària de transacció: **16 PASS / 0 FAIL** en runner versionat amb fake PDO/journal. Simula commit, rollback per errada, ACK incomplet, error de commit i rollback incert.
- Total local: **72 PASS / 0 FAIL** (51 en runners versionats, 21 de preparació en runner només local); lints PHP i node --check JS correctes per als fitxers byte-idèntics verificats. Fake PDO no demostra el rollback MySQL real, FK, grants físics, HTTP o hosting.

**Fora de prova:** MySQL8, migracions/locks reals, HTTP/ACL a DEV, factures complexes, conciliació N:M liquidable, UC074/UC005, consentiment del pagador, refund/credit, AEAT, Redsys, correus, FTP.

## 4. Mancances reals

P0-A millora però continua PARCIAL: falten el productor autoritzat de decisió de preu comercial i la font independent de revisió documental (actualment closures explícitament no connectades a HTTP). No inventar tarifes, percentatges ni permisos per fer passar el circuit.

P0-B/C/D/E segueixen pendents de codi o d'integració: guards WEB/PAY, conciliació real per pagador i factures, correcció fiscal, tria legítima, execució canònica, outbox i recuperació integral.

**PR DRAFT / NO-GO, sense merge a main, flags, DDL aplicada, desplegament ni moviments monetaris.**
