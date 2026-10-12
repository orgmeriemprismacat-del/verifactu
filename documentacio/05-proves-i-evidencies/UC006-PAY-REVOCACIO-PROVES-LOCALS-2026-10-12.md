# Evidència de prova local aïllada — bloqueig d'enllaç PAY

**Data:** 12/10/2026  
**Entorn de prova:** PHP CLI 8.4.24 local a ChatGPT; no s'ha executat res al servidor, per FTP, ni a DEV/TEST.  
**Font contrastada:** guard `sif/src/Service/PaymentLinkSourceBlockGuard.php` (blob GitHub `0c99aec4412f3cce8b142cf5bd53af9c12cc2c0b`) i test `sif/tests/Unit/PaymentLinkSourceBlockGuardTest.php` (blob GitHub `d696f53b3cb727f75f50044f489fc25de99e68c9`). El codi d'aquests dos fitxers s'ha reproduït manualment en un mirall local i s'ha executat amb els stubs mínims de `SifException`, `Assert` i autoload. **No s'ha verificat equivalència criptogràfica de bytes mirall↔GitHub.**

## Proves que han passat al mirall local

- [x] `php -l` del guard reproduït.
- [x] `php -l` del test reproduït.
- [x] `php -l` del runner local.
- [x] `testRevokedOriginalEnrollmentPreventsNewDsOrder`.
- [x] `testNonrevokedEnrollmentIsNotBlocked`.
- [x] `testOffFeatureDoesNotQueryUnmigratedDatabase`.
- [x] `testInvalidOriginalCourseScopeIsAlwaysRejected`.

`4 PASS / 0 FAIL` en PDO simulat. Aquests tests **no obren MySQL** ni validen bloquejos InnoDB, redsys_notifications, SIF comercial, factura o idempotència del ledger.

## Encara sense proves

- [ ] `php -l` sobre tots els fitxers remots versionats, especialment `PaymentLinkSourceBlockService`, API i client Intranet.
- [ ] Runner original del repositori complet sobre la versió exacta del checkout.
- [ ] Migracions en sif_dev/sif_test; SQL read-only diagnòstic.
- [ ] Carrera checkout/revocació i callback tardà signat, dues connexions MySQL 8.
- [ ] Doble cobrament, replay, rollback atòmic i canvi real de pagador escolar.
- [ ] Navegador, FTP, credencials i rols reals, i E2E d'una baixa amb saldo exigible.

**Conclusió de qualitat:** els quatre casos pures es comporten com s'esperava **només al mirall aïllat**. Cap GO de PRE/PROD, cap prova transaccional/HTTP acreditada, ni desplegament.

## Proves negatives noves preparades després del mirall

`PaymentLinkSourceBlockServiceGateTest` afegeix 5 escenaris: feature OFF, DB de producció, DB PRE disfressada de test, bloqueig del canvi de pagador individual a escola fins a operació atòmica, ID d'inscripció no canònic. Aquestes proves estan **ESCRITES A GITHUB però NO EXECUTADES**; s'inclouen al runner per al futur gate local/FTP. Suma de proves pures de la PR: **9** (4 PASS local mirall reproduït, 5 pendents d'execució). Cap E2E ni prova amb MySQL.

## Continuació — controlador i pantalla Intranet

La branca ara conté `intranet/tests/run-payment-link-admin-pure.php` amb **6 regressions de contracte escrites**, però **NO executades**: actor signat i scope original, denegació a rol no financer, PAYER_TRANSFER 409, error SIF sense falsa confirmació, lectura original sense estat acadèmic actiu i rebuig de resposta SIF amb altra matrícula.

El controlador `intranet/ajax/facturacio/sifBloquejarEnllacPagament.php` ha estat connectat a la pàgina `intranet/facturacio-sif-bloquejar-enllac.php`, amb JS/CSS propis i token de sessió `csrf_sif_link_admin`, però **no existeix cap evidència de lint PHP, prova HTTP d'autenticació, sessió/CSRF, prova de navegador, paquet FTP o desplegament** per aquests fitxers.

**Total de proves de contracte preparades:** 9 SIF (4 mirall local PASS, 5 no executades) + 6 Intranet no executades. Això **no** és una suite E2E funcionalment superada.

SIF `PaymentLinkSourceBlockService` ha afegit relectura de l'original després del lock, guard `DATA_BAIXA` per WITHDRAWAL i cancel·lació conjunta d'intents CURS/USOC. La relectura no equival a transacció distribuïda amb WEB; cal E2E de concurrència amb dos processos i la gestió real de baixes/canvis.

## Continuació — estats Redsys i WEB/PAY

En aquest lot s'han **ESCRIT però NO EXECUTAT sobre els fitxers remots exactes**:

- 5 proves pures amb PDO simulat a `sif/tests/Unit/RedsysCancelledCourseStatusReadOnlyTest.php`: `CANCELLED` sense callback; `CANCELLED` amb callback tardà; `REVIEW` original; `PENDING` normal; estat desconegut no pendent.
- 3 proves d'integració MySQL a `sif/tests/Integration/RedsysCoursePaymentStatusServiceTest.php`: cancel·lació sense notificació, review sense callback i notificació tardana en `REVIEW` després de cancel·lar.
- Nou endpoint HMAC de només lectura `payment-link/status.php` i client WEB `SifPaymentLinkStatusClient.php`, amb guardes en la pàgina de pagament i POST canònic. **No hi ha encara test HTTP ni prova navegador d'aquesta comunicació**.

**Execució local en aquesta continuació:** s'ha tornat a executar el runner del *mirall local anterior* de `PaymentLinkSourceBlockGuardTest` a `/mnt/data/revocation_qa` amb PHP 8.4.24, resultat **4 PASS / 0 FAIL**. És només el mateix guard antic en mirall (no valida els PHP nous ni la correspondència de bytes del repositori). No s'han executat les altres proves, el SIF complet, ni MySQL 8 o Redsys.

No confondre el nombre de casos escrits amb un PASS. Cal verificar amb PHP CLI local o un procediment de prova controlat per FTP (sense runners públics), documentar hashes exactes i executar E2E posteriorment amb l'entorn DEV/TEST complet.

## Nova preparació de liquidació Redsys de baixa — evidència pendent

**Codi versionat (NO E2E acreditat):** `WithdrawnDebtBillingConfirmationPolicy`, `WithdrawnDebtPaymentLinkService`, `RedsysWithdrawnDebtSettlementHandler`, `WithdrawnDebtLegacyPaymentSyncService`, rutes internes SIF i pàgines WEB/PAY. S'ha revisat estàticament que el processador especial retorna factura i cobrament originals, que les assignacions de fons es fan al SIF abans del commit, que el replay d'una notificació bancària no torna a presentar la mateixa ordre, i que WEB només actualitza `PAGAMENT` sense canviar la baixa.

**Proves pures noves ESCRITES però NO EXECUTADES:** `sif/tests/Unit/WithdrawnDebtBillingConfirmationPolicyTest.php` (6 escenaris de destinatari F1 immutable, canvi de fingerprint, adreça invàlida, caràcters HTML, pagador declarat al PAY i origen del pagador incorrecte); inclòs al runner pur. Les proves de política econòmica i d'estat Redsys anteriors continuen amb les limitacions ja descrites.

**Pendents crítics:** lint PHP dels fitxers exactes de la PR, execució de proves pures amb el repositori i autoload real, migracions MySQL 8 000010-000013, idempotència en dues connexions, event callback validat / rebutjat / tardà, control de fons i CHARGE, sincronització WEB fallida i retry, tokens/cookies/URLs sense filtració, formulari/confirmació fiscal i política de baixa contractual. Cap PASS nou no s'infereix del codi ni del manifest.

**Conclusió:** NO-GO DEV/TEST com a circuit bancari fins a les proves corresponents; PRE/PROD NO-GO. Els flags de liquidació i publicació es mantenen OFF i no s'ha executat cap desplegament.

## Continuació: tests de cancel·lació del nou enllaç

`sif/tests/Unit/WithdrawnDebtLinkCancellationPolicyTest.php`: **5 mètodes de prova ESCRITS i NO EXECUTATS** per cancel·lar un link sense intenció, cancel·lar una ordre PENDING sense resultat, rebutjar qualsevol notificació/CHARGE, rebutjar identitat o estat bancari diferent, i denegar estats SETTLED/REVIEW/CANCELLED o un LINK_ISSUED amb ordre inesperada.

`sif/tests/Unit/WithdrawalDebtEligibilityPolicyTest.php`: **2 regressions noves ESCRITES i NO EXECUTADES** que rebutgen un descompte incorporat a la línia de producte o un ajustament amb `IMPORT_BASE` no zero. `WithdrawalDebtEligibilityService` ja llegeix ara `IMPORT_BASE` de MySQL.

**Encara sense evidència:** lint de tots els fitxers exactes GitHub, runner íntegre, MySQL 8 i concurrència, Redsys TEST, callback posterior a cancel·lació, pantalla amb rol/CSRF, releases FTP i prova de recuperació després de rollback. Les 4 proves PASS de l'antic mirall local continuen sent només evidència d'aquell mirall; no estendre aquest PASS a les proves noves.

**Veredicte de proves:** NO-GO PRE/PROD. No hi ha cap cobrament bancari real ni desplegament confirmat.
