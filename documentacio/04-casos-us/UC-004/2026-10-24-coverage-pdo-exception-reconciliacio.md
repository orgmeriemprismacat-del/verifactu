# UC-004 — 24/10/2026, continuació de la consolidació #1143

**Tall inicial:** `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`, PR #1143 `58748f0a526029848bcc113e93dfc58165fb7368` abans d'aquest increment. El tall inicial de la PR era **1 ahead / 154 behind**. A l'arbre de main s'han comprovat individualment les 24 rutes pròpies: cinc fitxers existents amb SHA original de base sense modificació posterior i dinou nous absents. El nombre de commits divergents no es converteix en una prova E2E.

## Defecte i correcció executable pròpia

`sif/src/Repository/InvoiceBeforePaymentCoverageRepository.php::findClaims()` protegia retorns `false` de PDO en mode silenciós, però no classificava com a 503 les excepcions de `prepare()`, `execute()` o `fetchAll()` en `PDO::ERRMODE_EXCEPTION`. Un error de consulta de claims fiscal és **cobertura desconeguda**, no pas absència de cobertura. La correcció limita el `catch (PDOException)` **només** al SELECT de `findClaims()`, reemetent `SifException::unavailable` (503). No amplia origens, idempotència, privilegis ni semàntica comercial.

**Invariància crítica:** `claim()` manté la propagació original de `PDOException` d'INSERT perquè `InvoiceService::issueInvoice()` ha de continuar interceptant el duplicat UNIQUE de coverage i convertir-lo en **409 fiscal**; capturar totes les excepcions PDO de claim com a 503 seria una regressió. Per a `prepare/execute=false` d'INSERT, el 503 existent es conserva i la transacció pertany al caller. No es creen locks ni commits independents.

La regressió `sif/tests/Unit/InvoiceBeforePaymentCoveragePdoFailureTest.php` amplia de 7 a **11** els mètodes: tres excepcions de lectura, preservació d'excepció d'INSERT per a l'emissor, i els set casos previs (retorns falsos, consulta buida correcta, `FOR UPDATE`, inserts fallits i dos origens). El runner `sif/tests/run-uc004-coverage-pdo-no-db.php` s'ha conservat, sense DB.

## Segona passada local — 15/15 comprovacions exactes

S'ha reexecutat també `php sif/tests/run-uc004-coverage-id-no-db.php` sobre els blobs exactes del repositori: **4/4 PASS**, exit 0. El primer runner de PDO manté **11/11 PASS**. Total d'aquesta passada: **15/15 mètodes PASS i 8/8 fitxers PHP amb lint PASS**, amb els vuit Git blob SHA verificats. No és MySQL real ni concurrència. [Evidència conjunta amb els vuit SHA](../../05-proves-i-evidencies/UC-004/2026-10-24-coverage-combined-15pass.json). La primera evidència de 11/11 es conserva com a sublot històric.

## Evidència executada, no inferida

`php sif/tests/run-uc004-coverage-pdo-no-db.php` — **11/11 PASS**, codi de sortida zero amb PHP CLI 8.4.24. Els **6 fitxers PHP exactes** (repositori, test, runner, excepció, Assert i autoload) coincideixen amb els Git blob SHA de la PR; `php -l` **6/6 PASS**. [Manifest amb els SHA i proves](../../05-proves-i-evidencies/UC-004/2026-10-24-coverage-pdo-exceptions-11pass.json). Reconstrucció local parcial, **no checkout complet**; sense MySQL/HTTP/AEAT/SMTP. Els 13/13 de la passada del 21/10 són evidència d'un HEAD anterior amb blobs del selector que cal tornar a comprovar en qualsevol rebase; no s'atribueixen com a nova execució d'aquesta prova.

## Recorregut i estat de les dependències

1. Pantalla i proxies `intranet/alumnes-genera-factura-abans-pagar.php`, `sifFacturaAbansPagar.php`, SIF `before-payment.php`, consulta de document i descàrrega P06: gates **503 previs** a dependències, encara en main. No s'activen.
2. Selecció WEB read-only → receptor fiscal INTRANET → assembler fiscal exacte → preview/fingerprint → consulta de claims UC-004; fallada PDO SELECT és 503 i **mai `[]` aparent**.
3. Confirm amb relectura i consentiment fiscal: **#944 UC-069**, no implementació competidora. `InvoiceService`: locks, idempotència, emissió i UNIQUE claim en la transacció SIF; una fallada documental després del COMMIT mai justifica una nova factura.
4. Cobrament posterior del **mateix UUID** i assignacions: UC-002/003/014; recuperar d'errors intercanal i post-COMMIT amb prova E2E separada.
5. PDF/QR privat, custòdia, polling/download, auditoria i avisos: dependències de canal i operació; la mera existència de classes no acredita cap lliurament real o SMTP.

Les decisions canòniques sobre `FACTURA_RELACIONADA` (NULL/buit/0), cèntims exactes i facturació posterior no canvien. `original/` resta immutable, `codi-drive/` només és referència; el tombstone 410 canònic es preserva. No recuperar cap writer antic.

**PENDENT / NO-GO global:** #944 (consentiment, 503, post-COMMIT), claims intercanal, MySQL 8 amb col·lisions reals i rollback, prova navegador/session/HMAC, UC-002/003, P06 i ACL/QR, qualificació fiscal E1, dades/entorns DEV/TEST/PRE, AEAT i SMTP. La prova de crash PDF continua **expressament ajornada**. No s'ha fet merge, desplegament, FTP, DDL, migració ni activació de flags.

**Interpretació correcta:** codi propi del repositori coverage ampliat i prova específica PASS, **UC-004 completa NO**. Separar DOCUMENTAT / IMPLEMENTAT EN PR / PROVAT AÏLLAT / VERIFICAT EN ENTORN / DESPLEGAT.
