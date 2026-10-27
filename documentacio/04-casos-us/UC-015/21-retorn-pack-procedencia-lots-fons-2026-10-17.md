# UC-015 · procedència immutable i no-duplicitat dels lots del cobrament PACK

**Tall de codi de treball:** PR [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006), HEAD previ `edc20e456f9a2fb8f90068ec17a570df8af3b723`, `main@489c2bcff4a1dae1b95c369c171e817f199a1142` contrastat en aquesta auditoria. **Defecte:** UC015-RECEIPT-FUND-PROVENANCE-01. Aquest canvi només ocupa el lector SIF de retorn PACK, dos runners i aquesta documentació; no reobre #856, #976, ni les decisions de fiscalitat internacional.

## Fonts autoritatives i recorregut

El `RedsysPackPaymentIntentService::withCommercialReferences()` congela la identitat de l'operació en `redsys_payment_intent.SNAPSHOT_JSON.operation.uuid`, i `items[].inscription.ID/IDPAG`. Un callback Redsys vàlid arriba al worker, que emet un únic CHARGE i reparteix els cèntims entre F1 i matrícules. Dins de la mateixa transacció, `SharedReceiptFundPersistenceService::persist()` escriu cada `enrollment_fund_movement` amb `UUID_OPERATION` exacte, `CORRELATION_ID=REDSYS|DS_ORDER`, `ID_FACTURA_LINIA`, `UUID_MOVEMENT` i el seu registre immutabilitzat a `shared_receipt_fund_ownership` amb `SOURCE_TYPE=PACK`. El replay fiscal `InvoiceService::settleSharedConfirmedReceipt()` i `SharedReceiptCheckoutPayerResolver::assertReplayEvidence()` exigeixen aquesta procedència sota locks.

El lector `RedsysPackPaymentStatusService` de la PR #1006 ja exigia una notificació signada, job `PROCESSED`, CHARGE Redsys confirmat, `INVOICE_PAYMENT`, factures emeses i suma de lots per F1, però **no** llegia ni contrastava els camps de procedència de cadascun dels lots. Amb imports totals reconciliats, podia presentar `CONFIRMED` per un lot amb `UUID_OPERATION` aliè, `CORRELATION_ID` d'una altra ordre, propietat de `GRUP` o sense registre original de propietat. Dos lots diferents de la mateixa línia i matrícula també podien sumar correctament i superar la prova de cèntims. Això **no demostra cap incidència real de producció**: és la regressió reproduïda amb fixtures sintètiques.

## Correcció executiva acotada

1. El SELECT sobre `enrollment_fund_movement` incorpora `UUID_OPERATION`, `CORRELATION_ID`, `ID_FACTURA_LINIA` i `UUID_MOVEMENT`. Un `LEFT JOIN` de només lectura a `shared_receipt_fund_ownership` per **tots dos** `UUID_MOVEMENT` i `UUID_PAYMENT` retorna l'evidència original, sense fabricar-la ni modificar-la.
2. `PackReturnReceiptStatusPolicy` comprova també que `SNAPSHOT_JSON.operation.uuid` és un UUID i coincideix amb cada lot, `CORRELATION_ID` identifica el mateix `DS_ORDER`, la fila d'ownership és present i correspon al mateix moviment i CHARGE, i `SOURCE_TYPE=PACK`. També exigeix identificador positiu de línia fiscal i absència de duplicats per `(UUID_FACTURA, ID_FACTURA_LINIA, ID_INSC_DESTI)`.
3. Una anomalia retorna `REVIEW` sense `uuid_payment` ni factures, mai genera una altra operació o un cobrament. El control és compatible amb fraccions que cobreixen només una part de les matrícules del snapshot. Es preserven el guard de Redsys signat, TTL canònic, selecció de factura, pagador i tots els controls de l'HEAD anterior.

**No modifica:** `InvoiceService`, el worker, el classificador de titular/pagador, el correu, `sif/config/pay-domain-deployment.json` (propietat #976), cap DDL ni els arbres `codi-drive/` o `original/`. La comprovació del propietari de fons és *bàsica* (presència/lligam/tipus); no es presenta com a comprovació completa del consentiment fiscal multireceptor de #856.

## Proves realment executades

Des d'un espai local aïllat amb **PHP 8.4.24** i **Node 22.16.0**: els quatre blobs PHP modificats han estat contrastats exactament amb `git hash-object` i els cinc runners originals s'han executat amb dependències sintètiques:

| Runner | Resultat |
| --- | --- |
| `php sif/tests/run-uc015-pack-return-no-db.php` | **103/103 PASS** |
| `php sif/tests/run-uc015-pack-status-service-no-db.php` | **58/58 PASS** |
| `node web/tests/uc015_pack_return_browser_test.cjs` | **30/30 PASS** |
| `php sif/tests/run-pay-web-dependencies-parser-test.php` | **16/16 PASS** |
| `node sif/tests/run-uc015-pack-release-no-db.cjs` | **15/15 PASS** |

**Total 222/222 PASS**, `php -l` dels quatre PHP i `node --check` dels JS executats PASS. La nova regressió contra el lector anterior ha produït un **FAIL esperat** (`Expected REVIEW got CONFIRMED for case 95`): la versió antiga no comprovava procedència; el servei anterior tampoc feia JOIN a la taula de propietat. Els tests nous cobreixen operació alterada/absent, DS_ORDER aliè, ownership absent/GRUP/CHARGE diferent, línia inexistent i duplicació de lot amb imports conservats.

L'execució **no equival** a una prova d'integració física: PDO i repositoris estan simulats, no hi ha MySQL8 real, bloquejos, dades fiscals, Redsys, SMTP, PDF/QR, AEAT, navegador real ni GitHub Actions amb passes disponibles. La presència de la migració `2026_10_12_000005_shared_receipt_fund_ownership.sql` al repositori **no acredita que s'hagi aplicat a cap entorn**. L'absència de la taula causa un error de lectura i no un GO.

## GO / NO-GO

**CODI:** implementat a la PR candidata; **MAIN:** no integrat; **RELEASE:** NO-GO. Es manté pendent l'executor multireceptor i les decisions fiscals (#856/#778/#679), l'alta de tres paths PACK al manifest SIF (front #976), la verificació del journal/ownership en MySQL8, i les proves reals WEB→PAY→SIF, Redsys, outbox/SMTP, PDF/QR/AEAT i PRE/PROD.

**Evidència versionada:** [2026-10-17-pack-fund-provenance-no-db.json](../../05-proves-i-evidencies/UC-015/2026-10-17-pack-fund-provenance-no-db.json). Cap merge, desplegament, DDL, FTP, activació de flags o operació bancària.
