# UC-020b — Import documental, matrícula pendent i rebut WEB a prova de lectures fallides

**Data/tall:** 24/10/2026. **PR propietària:** [#973](https://github.com/orgmeriemprismacat-del/verifactu/pull/973). **Main revisat:** `0393b9b277791c08b3c16e25749151492b6e775a`. La implementació descrita segueix **exclusivament en branca**, sense merge/DDL/desplegament.

## 1. Vincular un descompte aprovat a una operació fiscalment pendent

La implementació prèvia de `SensitiveDiscountApprovedAmountBinder` feia fins a quatre SELECT i l'UPDATE final de `discount_validation.RESULT_DISCOUNT_AMOUNT` sense comprovar que els `execute()` dels PDO preparats haguessin retornat `true`. Un INSERT/UPDATE amb PDO en mode silenciós pot tornar `false`; interpretar-lo com a `rowCount=0` transforma un error tècnic en conflicte 409 i pot confondre una decisió no materialitzada amb una altra de negoci.

**Correcció:** `sif/src/Service/SensitiveDiscountApprovedAmountBinder.php@4001d3bffdaaabd5fb8d61378556aee556a8a870`. Totes les consultes passen per `one/rows/query` amb comprovació de prepare + execute + fetch. Fallada tècnica → indisponibilitat 503; manca real de registre continua sent conflicte 409. L'UPDATE CAS segueix exigint exactament una fila i COMMIT cert, sense modificar WEB ni habilitar pagament.

**Regressió:** `sif/tests/run-uc020b-approved-amount-fakepdo.php@75a6c6592da14bbd2f74daadead360ddc9170d01`; inclou prepare/execute=false en parent, operació, REVIEW i UPDATE, exceptions fetch/fetchAll i comprovació rollback i import null. Test estructural de fonts `sif/tests/uc020b_approved_amount_pdo_failclosed_contract.test.cjs@5dee9c76a31a787c15e553aac66d8b8869a18fe7`: **16/16 PASS V8**.

## 2. Expedient nou: lectura de matrícula WEB realment pendent

`SensitiveDiscountPendingEnrollmentGuard.php@9e743ec7896c3260bc9a1d27ac0f05717c8df358` tracta fallades de fetch com indisponibilitat tècnica, en lloc de convertir `fetchAll()=false` en `[]` (matrícula absent). Conserva el `FOR SHARE` i la comprovació de `VALID_DESC=0`, preu exacte, estat sense cobrament i parella de BD DEV autoritzades.

Regressió `sif/tests/run-uc020b-pending-web-enrollment-fakepdo.php@28382aee83158753bd8b665fede59f96c7a69386` amb errors de fetch single/multi i 503. Cap dret o cobrament atorgat.

## 3. Rebut WEB immutable: una fallada SQL no és un rebut absent

`SensitiveDiscountWebReceiptVerifier.php@18c7c024f6702fc55da13da516991056234c4d89` rebutja `fetchAll()=false` o `PDOException` abans de fer passar la lectura del rebut per un conflicte de contingut. Conserva la verificació de SHA-256, identitat del receptor, matrícula, tipus, `request_id`, import exacte i read-lock WEB.

Regressió `sif/tests/run-uc020b-web-receipt-verifier-fakepdo.php@8cf87ef6a2e20d932c7c445db481329657f9f47a`, amb prova de fallada de lectura 503 i absència de confirmació.

**Prova composta de codi i fixtures:** `sif/tests/uc020b_critical_documentary_boundaries_pdo.test.cjs@1bdbeb6e2587b70926624158b9479dc6d765dd0c` — **15/15 PASS** en V8 sobre set fonts reals de GitHub amb imports Node simulats.

## 4. Proves, recuperació i bloquejos

**PASS només estàtic (no natiu):** 16/16 per import i 15/15 per tres fronteres. Els nous tests PHP FakePDO estan **versionats però NO EXECUTATS** en aquest tall; GitHub Actions no constitueix evidència d'execució del checkout. No s'ha accedit a MySQL, SOAP, SMTP, Redsys, PAY/SIF real, PDF ni AEAT.

**Error i recuperació:** una indisponibilitat PDO mai no marca un descompte com acceptat, no fixa un import no acreditat, no allibera el bloqueig de cobrament ni emet factura. El reintent es reconcilia per la mateixa operació/sol·licitud immutables; una resposta de COMMIT incerta es tracta com a conciliació, no com un nou dret.

**Manca per completar UC-020b:** acord/implementació materialitzada de política documental TIPUS 5–8 per cursos amb tarifa vigent, font/evidència verificable, custòdia i retenció, rols/grants revocables, confirmació de preu vinculada a `request_id`, provider privat sense defaults permissius i payment fence per tots els canals. Cal reconciliar selectivament #973 amb #1162/#1156/#963 i UC116/107, i verificar física i funcionalment. No confondre verificacions ajornades amb codi inexistent, ni declarar un GO en absència de decisions.

No s'ha fet merge, FTP, DDL, migració, activació, ni desplegament.
