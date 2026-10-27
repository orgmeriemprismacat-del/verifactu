# UC-111 — guard fail-close de totes les fases de concessió contra PDO silenciós

**Data:** 27/10/2026 · **Branca propietària:** `fix/uc111-jasom-enrollment-atomicity-20261017` · **PR:** #1109.
**Abast:** codi i proves offline SIF (sense modificació de l'import comercial, de l'IVA ni de les regles d'elegibilitat).

## Defecte i correcció

El reconciliador ja validava l'SQLSTATE de la llista de candidats. En canvi, dins de `NovicePromotionGrantService` les consultes `many()` podien interpretar un `fetchAll([])` d'un `PDOStatement` en mode `ERRMODE_SILENT` com una lectura correcta malgrat un SQLSTATE fallit. Les escriptures `execute()=true` amb un error/avís SQLSTATE tampoc tenien aquesta barrera. La transició final `discount_validation.FUTURE_ENTITLEMENT_REF` comprovava `execute` i `rowCount`, però no l'SQLSTATE.

**Correcció publicada en aquesta PR:**
- Lectures: comprovar `errorCode() === '00000'`, llista de files i tipus de cada fila abans d'usar-la per a absència, replay, factures, participants o cobraments.
- Escriptures: no acceptar `execute=true` amb SQLSTATE diferent de `00000`; inclou el vincle final de validació.
- Excepcions no-PDO: un `rollBack()=false` manté la connexió en revisió i no es reporta com a rollback confirmat.
- No activar automàticament cap nova concessió, cap dret, factura o moviment i no canviar gates, SMTP ni operació fiscal.

## Regressions afegides

`sif/tests/run-uc111-durable-phases-offline.php` ara injecta `HY000` i `01000` en cada SELECT/INSERT/UPDATE dels camins de concessió nova, replay per operació i replay per titular, i rebutja totes les confirmacions incertes abans de COMMIT. També prova files malformades i rollback fals, i exigeix `commits=0`.

**Estat d'evidència d'aquest increment:** canvis **publicats al GitHub**; els dos fitxers s'han rellegit després de l'escriptura. **No s'ha executat el runner ni el lint del HEAD nou**: el contenidor disponible no disposa del checkout complet del repositori. Els PASS de dates/commits anteriors no s'atribueixen a aquests commits.

Per qualificar-lo: `php -l sif/src/Service/NovicePromotionGrantService.php`; `php -l sif/tests/run-uc111-durable-phases-offline.php`; `php sif/tests/run-uc111-durable-phases-offline.php`; `bash sif/tests/run-uc111-consolidated-offline.sh`, amb el checkout íntegre i el SHA fixat, sense executar `run-uc111-tests.php` contra una base no autoritzada.

**Independència:** aquestes comprovacions offline no substitueixen MySQL 8, dues sessions, HTTP/HMAC/TLS, SMTP ni la qualificació de flags de Secretaria en DEV. No s'ha efectuat DDL, FTP, migració, activació, concessió ni fusió amb `main`.
