# UC-111 — no donar per completat un lot de concessions amb PDO silenciós

**Data:** 2026-10-27 · **PR propietària:** #1109 · **Tipus:** correcció d'implementació i regressió offline, sense canvi comercial.

## Defecte reproduït

`NovicePromotionGrantReconciler::run()` validava `PDO::prepare`, `bindValue`, `execute`, els UUIDv4 i la unicitat abans de generar cap dret JASOM, però no exigia que `PDOStatement::fetchAll(PDO::FETCH_COLUMN)` deixés `SQLSTATE 00000`. Un PDO en mode silenciós pot produir una llista buida `[]` mentre la consulta és invàlida, i el lot notificava `candidates=0/ok=true` malgrat no haver pogut verificar la font. Una font no buida amb error pendent també podia avançar.

**Correcció:** una única comprovació de `$stmt->errorCode() === '00000'` immediatament després del `fetchAll()`, **abans de `requireCandidateRows()` i abans del primer `issueForOperation()`**. Qualsevol altre SQLSTATE, inclòs `HY000`, un avís `01000` o `null`, resulta en `SifException::unavailable` (503). No s'obren transaccions de concessió ni es fabriquen reintents quan la selecció és incerta. El validador d'UUID/duplicats, pagament complet i dret únic per persona resta intacte.

## Proves i compatibilitat dels dobles

**Prova real local (PHP 8.4.24):**
- `php -l sif/src/Service/NovicePromotionGrantReconciler.php`: PASS.
- `php -l sif/tests/run-uc111-grant-candidate-preflight-offline.php`: PASS.
- `php sif/tests/run-uc111-grant-candidate-preflight-offline.php`: **37 PASS / 0 FAIL** sobre la classe real del reconciliador, PDO/PDOStatement sintètics i concessor inert. Els nous dotze casos proven un resultset `[]`, un element i dos elements, cadascun amb `SQLSTATE HY000` o `01000`, i verifiquen `zero` crides al concessor en error.
- En una primera execució abans d'adaptar la fixture `PDOStatement::errorCode()`, PHP va abortar per objecte PDOStatement no inicialitzat; **això era un defecte de la fixture**, corregit abans de la repetició final PASS.

**Blobs exactes contrastats amb GitHub i `git hash-object` dels fitxers executats:**
- Servei: `sif/src/Service/NovicePromotionGrantReconciler.php` → `b0862ea76a429c57a16e06dc24e218fe3462e28a`.
- Test canònic: `sif/tests/run-uc111-grant-candidate-preflight-offline.php` → `6ec779203bf06bd612b938b0efe639c98fb3c11a`.

**Compatibilitat de la suite integrada:** `sif/tests/support/Uc111FaultPdo.php` ara implementa `Uc111FaultStatement::errorCode()` a partir del pla `sql_state` o `00000` si l'operació és correcta (blob `a42ce8ff3081aaff33bb5ea7ec6438430eadec7b`). `sif/tests/run-uc111-durable-phases-offline.php` conté dos nous escenaris de SQLSTATE fallit `HY000`/`01000` amb la font buida, refusats abans de transacció (blob `d3bfa365c799ca33b40b09af5abba085dca4749e`). Els dos fitxers s'han comprovat estàticament per correspondència de contracte, **però no s'ha executat la suite durable completa en aquest HEAD**.

## Límit d'acceptació i treball pendent

La regressió de 37 comprovacions no equival a una prova MySQL. El contenidor local té PHP 8.4.24 amb PDO genèric però no `pdo_mysql` i no té un checkout GitHub complet; GitHub Actions encara no havia proporcionat execucions amb passos verificables. Cal executar `bash sif/tests/run-uc111-consolidated-offline.sh` amb un checkout complet, corregir qualsevol fallada reproduïda i després qualificar MySQL 8, índexs, Performance Schema, dues sessions, HTTP/TLS/HMAC, persistència d'outbox/ACK, retenció i SMTP DEV.

El handler HTTP `intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` es conserva amb **503 incondicional**, i els gates de staging/notificacions/concessió estan OFF. No s'han executat DDL/migracions, SMTP, Redsys, AEAT, concessions reals, merge a main, FTP ni desplegament. Aquest canvi és **IMPLEMENTAT I PROVAT OFFLINE EN BRANCA**, **NO verificat a hosting**. No reobre el criteri de saldo JASOM, identitat DNI/NIE o IVA EXEMPT/E1.
