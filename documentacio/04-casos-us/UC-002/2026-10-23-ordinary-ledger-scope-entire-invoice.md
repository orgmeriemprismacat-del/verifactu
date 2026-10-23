# UC-002 — Guard de tots els CHARGE confirmats abans de la projecció ordinària WEB

**Data:** 23/10/2026 · **Propietari del cobrament ordinari:** PR #903 · **Candidata consolidada:** PR #1218. **Main fixat:** `cb6cbb2093334fb4a6f2b1d3e7b357710a78efc8`. El desenvolupament és en branques, encara sense GO ni desplegament.

## Buit real i abast

El callback de postcommit d'UC-002 ja verificava que **el CHARGE desencadenant** tenia `UUID_PAYMENT`, `UUID_FACTURA`, `INVOICE_PAYMENT`, clau idempotent i import exactes. La projecció `OrdinaryEnrollmentPaymentProjection::readTargets()`, però, recalcula tota la cronologia confirmada de la factura, incloent cobraments anteriors. La seva consulta no retornava `TIPUS_ASSIGNACIO`, import original de `payment_transaction` ni nombre total d'assignacions d'aquell rebut. Un CHARGE antic d'UC-023, parcial o compartit, amb moviments d'origen aparentment compatibles, podia travessar el projector genèric sense una comprovació de família equivalent a la CLI privada de recuperació.

Aquest increment no amplia cap permís fiscal ni modifica cap import: rebutja una projecció d'una família que no correspon a la via ordinària. **Conseqüència deliberada:** si hi ha un CHARGE d'assignació especial/històricament ambigua, queda pendent de reconciliació de l'UC propietària; no es reconstrueix ni redistribueix automàticament.

## Codi publicat

- `OrdinaryEnrollmentPaymentProjection::readTargets()` ara llegeix també `pa.TIPUS_ASSIGNACIO`, `pt.IMPORT AS PAYMENT_TOTAL` i una subconsulta `COUNT(*)` de **totes** les assignacions de cada `UUID_PAYMENT`. La consulta es fa al snapshot transaccional SIF existent, després dels locks WEB i abans de cap `UPDATE inscripcions`.
- Per **cada CHARGE confirmat**, el nou guard pur `Uc002OrdinaryInvoiceChargeScope::assert()` exigeix `TIPUS_ASSIGNACIO='INVOICE_PAYMENT'`, exactament una assignació física en el rebut, import assignat positiu i igual a l'import original del CHARGE en cèntims exactes. Null, tipus incorrecte, dues assignacions, import parcial i discrepàncies fallen tancats.
- El guard no substitueix el validador de l'ACK del rebut desencadenant ni el control de moviments `enrollment_fund_movement`, que continuen sent necessaris. `COMPENSATION` i `REFUND` segueixen passant pels seus controls específics existents (la nova comprovació de família només actua sobre `CHARGE`).
- S'han afegit **sis** casos negatius al runner transaccional existent: `historic installment charge`, `historic shared charge`, `historic partial receipt`, `missing historic charge type`, `missing historic total`, `missing historic allocation count`. El runner verifica que aquests estats es rebutgen abans d'escriure WEB.
- El *release checker* incorpora el nou fitxer com a **17a dependència requerida**. No s'ha modificat el manifest compartit ni cap configuració d'entorn.

## Traçabilitat SHA

| Fitxer | Git blob owner = candidata |
|---|---|
| `sif/src/Service/Uc002OrdinaryInvoiceChargeScope.php` | `953c110186f39ed090a79a8de3630f887e633cd0` |
| `sif/tests/run-uc002-ordinary-invoice-charge-scope-offline.php` | `d176f6b6c41010ca5208222ae6bb8d3885dbbae4` |
| `sif/src/Service/OrdinaryEnrollmentPaymentProjection.php` | `b0fc34cc1f0928c0de66659807ebfd1d9609fbcd` |
| `sif/tests/run-uc002-web-projection-offline.php` | `b58f97f5fd008985eb99aaa39cadbdd28efbe2a5` |
| `sif/tests/run-uc002-release-contract-no-db.php` | `29d05acb68982d2b52f4be5b4b8c67e92d184945` |

## Proves executades i límits

**Executat nativament:** PHP 8.4.24 CLI, `php -l` x2 PASS, `php sif/tests/run-uc002-ordinary-invoice-charge-scope-offline.php` **17/17 PASS** sobre el guard real i un `SifException::conflict(409)` sintètic. `git hash-object` dels dos fitxers locals verificat exactament amb els blobs GitHub. Casos positius de CHARGE ordinari i negatius de tipus compartit/fraccionat/parcial, valors absents, import invàlid i tractament de no-CHARGE.

**No executat nativament:** els sis casos acabats d'incorporar a la suite completa del projector, MySQL8 real amb dues sessions, relectura postcommit WEB, HTTP/HMAC/ACL/CSRF, navegador, PAY-DEV, FTP o dades productives. La comprovació textual de l'ordre és indirecta: `sync()` crida `readTargets()` abans de qualsevol UPDATE WEB, i el guard es troba dins de `readTargets()`; no és un test d'execució de MySQL real.

**Bloqueig separat:** el manifest compartit `sif/config/pay-domain-deployment.json` de la candidata, blob `7b230952c59656dfa3af061bd11fd881f4c29a81`, encara no enumera **cap de les 17 dependències** requerides pel checker UC-002. La presència de codi al repositori no converteix el paquet en desplegable. La responsabilitat del manifest és d'un altre front; no editar-lo sense reconciliació.

**NO-GO inalterat:** endpoint cobrament i lectures 503, GET mutadors antics 410, flags OFF; no merge a main, SQL/DDL, SMTP, FTP, AEAT ni pagament real. UC-023 i «Passar pagaments» no modificats en aquest lot.
