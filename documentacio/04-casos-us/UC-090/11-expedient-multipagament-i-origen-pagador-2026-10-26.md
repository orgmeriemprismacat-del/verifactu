# UC-090 · Expedient multipagament i origen del pagador

**Data:** 26/10/2026. **Estat:** implementació en la PR #1295 DRAFT; recorregut funcional complet pendent. Aquest lot continua la reconciliació amb `main`; no fusiona la PR, aplica SQL ni activa canals.

## 1. Fonts i criteris preservats

- `main`: `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`.
- PR #1295 a l'inici: `1b65ebd5fcb733efc6e82b8a1b8fcb7c5e7801a1`, ja reconciliada amb aquest main.
- `DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01`: una concessió comercial no és una devolució; el pagador legítim escull devolució o saldo quan existeix superàvit real. Sense resposta confirmada no es fa moviment.
- `DEC-FRAC-2026-10-11-01..06`: una inscripció pot tenir diverses factures i cobraments; no repetir el descompte per cada fracció ni confondre rectificació amb retorn de diners.
- `DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01`: conservar dades i origen del pagador del canal. No exigir una nova aprovació comptable/documental per cada cobrament ordinari ni etiquetar la declaració PAY com a certificació bancària.
- UC074/#1296 consultada a `a8e0cb0be880b84cdedf2fde1d108680c9a9c238` i UC005/#880 a `a565d4e3c4a6a158896f66ce94ed458f298d2b63`: obertes DRAFT al tall revisat. No s'han copiat ni modificat els seus fitxers.

La forma de persistir l'evidència és una concreció tècnica de la traçabilitat ja aprovada. No introdueix regles noves d'elegibilitat, retroactivitat, acumulació, titularitat, repartiment del descompte ni classificació fiscal.

## 2. Error de les fraccions corregit

`LateDiscountCommercialPayerEvidenceReader` exigia que el cobrament fos el `UUID_PAYMENT` primari de `commercial_operation` i consultava l'intent primari `UUID_INTENT`. Aquests punters històrics no representen tots els rebuts de l'operació: una segona fracció vàlida podia acabar rebutjada.

Ara un cobrament online es vincula al seu `DS_ORDER` exacte i al snapshot d'aquell intent. Es contrasten l'operació, IDPAG, moneda i import. Els punters primaris d'una altra fracció ja no invaliden el rebut anterior ni alteren artificialment el seu fingerprint.

En PACK/GRUP amb confirmació PAY congelada es reutilitzen `SharedReceiptCheckoutPayerResolver::fromFrozenIntent()` i `assertFrozenReplayOwners()`. El lector contrasta els lots i les files de `shared_receipt_fund_ownership` del mateix cobrament, amb imports exactes i suma completa. El pont `LateDiscountPaymentGroupEvidenceService::bindDeclaredPayer()` conserva la identitat operativa amb origen `PAY_CHECKOUT_DECLARED` sense convertir-la en consentiment o en titularitat bancària certificada.

Un cobrament manual sense DS_ORDER conserva la vinculació primària existent. Si és una fracció manual sense vincle immutable suficient, continua en revisió; no s'atribueix només perquè comparteixi IDPAG. Tampoc s'inventa una equivalència entre la identitat PAY i la clau de pagador comercial.

## 3. Un expedient, diverses factures i pagaments

El registre comercial existent continua essent únic per `APPROVAL_ID`, `SOURCE_REF` i `REQUEST_ID`. El seu `UUID_PAYMENT` identifica el cobrament àncora del context postcobrament. La nova taula `uc090_postpayment_coverage` conserva **una sola fotografia immutable de l'abast SIF** vinculada al `SNAPSHOT_HASH` del registre comercial. No duplica la concessió per cada CHARGE.

`LateDiscountPostpaymentCoverageJournal` captura:

| Evidència | Captura i contrast |
|---|---|
| Inscripció i factures | Línies i relacions de la matrícula; també factures descobertes als moviments. |
| Factures correctores | Relacions `factura_rectificacio` en ambdues direccions, sense decidir-ne el tractament fiscal. |
| Cobraments i altres transaccions | Tots els pagaments descoberts per assignacions o moviments, inclosos retorns i compensacions. |
| Rebut compartit | Scope global de cada CHARGE confirmat: inclou assignacions fora de la matrícula consultada. |
| Fons i reversions | Moviments i reversions encara que tinguin ID_INSC diferent o nul. |
| Procedència consumida | Files de `enrollment_fund_movement_provenance` i els seus dos extrems. |
| Saldo existent i consum | UUID_CREDIT i PROVIDER_REF de les compensacions, import original/disponible i estat, més moviments vinculats al mateix crèdit encara que siguin d'una altra matrícula. Una compensació sense lot també conserva el crèdit origen; una referència absent o invàlida es rebutja. No es capturen noms o NIF del titular. |

El recorregut es repeteix fins que no apareixen nodes nous: un cobrament compartit pot descobrir una altra factura, aquella factura un altre moviment i aquell moviment una reversió o un saldo. Els límits de 300 nodes/files per conjunt i d'1 MiB de JSON provoquen un rebuig explícit, mai una fotografia truncada presentada com a completa.

L'àncora ha d'aparèixer en el graf descobert a partir de la matrícula. No s'afegeix artificialment un CHARGE aliè per fer coincidir un paràmetre. Les files es normalitzen de manera que un ID retornat per PDO com a enter o com a text no produeixi una falsa deriva. Els imports es conserven en decimal exacte; aquesta captura no els suma per calcular una liquidació.

**Abast exacte:** fotografia dels registres SIF connectats que s'han rellegit sota bloqueig. No acredita moviments bancaris encara no registrats, la correcció del tractament fiscal, una oferta WEB vigent o la titularitat de tots els lots. Per això conserva `reconciliation_complete=false`, `available_surplus_cents=null`, `payer_party_key=null` i les dues autoritzacions fiscals/econòmiques a `false`.

## 4. Connexions, reintents i ordre de bloqueig

S'han connectat les noves funcions als serveis existents de la UC:

| Entrada | Comportament |
|---|---|
| `LateDiscountPostpaymentApprovalJournal::recordWithCoverage()` | Adquireix el lock canònic de la matrícula, registra la concessió, la rellegeix i desa l'attachment dins la mateixa transacció del caller. Una excepció obliga a rollback conjunt. |
| `LateDiscountPostpaymentApprovalEvidenceReader::inspectWithCoverage()` | Verifica el registre comercial, comprova JSON/hash/vincle del seu attachment i compara l'evidència actual amb la conservada. |
| `LateDiscountPostpaymentGroupEvidenceService::inspectWithRecordedCoverage()` | Connecta la lectura WEB/IDPAG amb la concessió i la cobertura conservada, sense donar permís per a una liquidació. |

La nova entrada de grup usa `inspectWithEnrollmentLock()`: primer locks WEB, després els locks SIF de les matrícules ordenats pel repositori canònic i després el CHARGE i la resta d'evidències. No inverteix l'ordre entre les dues connexions. Això no és una transacció distribuïda WEB/SIF ni una garantia d'absència de phantoms o deadlocks en tots els writers; davant error transaccional cal rollback i reintent complet.

El lock canònic executa `INSERT IGNORE` a `enrollment_payment_flow_lock` abans del `SELECT FOR UPDATE`. La nova inspecció necessita aquesta taula i el permís de coordinació: no és una API de només SELECT, encara que no modifiqui imports, factures o la fotografia existent.

Un reintent del mateix registre retorna l'attachment original, sense refrescar-lo. La revalidació és una operació separada: si s'ha afegit un cobrament, una rectificació, un consum de saldo o qualsevol altre canvi capturat, retorna `SIF_COVERAGE_CHANGED_REVIEW`. Un ACK perdut no crea una nova concessió ni una nova fotografia sobre dades diferents.

Un expedient antic reutilitzat que no tingui attachment **no es completa silenciosament** amb una foto posterior. Requereix revisió explícita. La data de captura es conserva separada de la data d'aprovació.

## 5. Serveis de diners existents i impediments concrets

No s'ha creat un altre registre de pagaments o un altre executor econòmic. A main ja existeixen:

| Servei | Ús que haurà de fer la UC-090 |
|---|---|
| `ManualRefundService::registerByUuid()` | Registrar un retorn **ja confirmat externament**, amb prova i procedència. Aquest servei no ordena la transferència bancària. |
| `CreditBalanceService::createCreditInTransaction()` | Crear saldo al titular legítim amb quantia disponible, idempotència i procedència. |
| `PaymentActionGateway` | Registrar REQUESTED i resultat terminal, amb tots els segments econòmics dins el commit apropiat. |
| `NotificationOutboxRepository` | Encolar la notificació dins el commit i lliurar-la posteriorment. |
| `FiscalCorrectionDecisionResolver` i `RectificationCommandService` | Consumir classificació fiscal real per factura, preview/confirm, permisos i fingerprint. No inferir R1/R4 des de la UC-090. |

Hi ha una dependència concreta que impedeix connectar el retorn només amb una crida: `REFUND_EXIT` consumeix FIFO de lots externs de la factura i `CREDIT_CREATE` consumeix FIFO de fons de la matrícula. Les signatures actuals no restringeixen directament el consum a un UUID_PAYMENT/pagador concret. Amb diversos pagadors cal comprovar els lots consumits o ampliar el contracte canònic; conèixer el pagador al nou lector no resol automàticament aquest punt.

També persisteixen conversions `float` a `CreditBalancePayloadBuilder::amount()` i al resultat de replay del servei. S'han identificat com a dependència real de codi, no com a validació DEV pendent. No s'han modificat aquests owners en aquest lot.

## 6. Què queda pendent d'implementació

- Productor autenticat de Secretaria que concedeixi el descompte amb la norma, elegibilitat, retroactivitat i imports congelats. El callback actual del journal continua requerint una font real de confiança.
- Consum dels guards prepagament pels productors WEB/PAY de CURS/GRUP/PACK i les seves recuperacions, coordinat amb els owners.
- Càlcul autoritatiu del superàvit, assignació de la reducció entre les factures i lots i comprovació de pagador/representació per a la resposta. La nova cobertura conserva evidència, no aquest pla liquidable.
- Handoff a UC074/UC005 i correcció fiscal per cada factura. Les PR dels owners continuen separades i pendents d'integració.
- Canal real d'elecció del client, prova custodiada i vigent, executor canònic de retorn/saldo, terminal, outbox i recuperació de resultat.

Les proves MySQL, concurrència, HTTP/ACL/HMAC/CSRF, DEV, Redsys, AEAT i E2E es mantenen separades del desenvolupament. Les tres migracions UC090 estan preparades però no aplicades. No hi ha merge a main, desplegament, canvi de flags, correus ni moviment de diners.

## 7. Evidència de verificació

Vegeu [execució nativa i hashes del lot](../../05-proves-i-evidencies/UC-090/2026-10-26-cobertura-persistent-i-fraccions.md). Els resultats estan vinculats als blobs enumerats en aquella evidència; no són proves MySQL ni un GO funcional de tota la UC.
