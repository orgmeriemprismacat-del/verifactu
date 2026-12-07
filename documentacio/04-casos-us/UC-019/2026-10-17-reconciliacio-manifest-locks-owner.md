# UC-019 — Reconciliació de manifest i protecció del checkout (17/10/2026)

**Tall de referència:** main `489c2bcff4a1dae1b95c369c171e817f199a1142`; PR #1060 (UC-019, draft), #978 (writer WEB / UC-020c, draft) i #996 (guards UC-116 / UC-019, draft). Cap d'aquestes tres PR no es considera integrada a main, ni cap canal desplegat.

## Manifest sense pèrdua d'altres fronts

Comparats els dos blobs contemporanis del manifest `sif/config/pay-domain-deployment.json`: #1060 `5ed9326d8114fbd334722d975445c3e247a0f23f` i #978 `90053fc50876d0ccff39b46e791e4c3ade4bee78`. El segon té **5 dependències SIF i 3 WEB runtime absents** al primer: `TemporalCourseSnapshotPolicy.php`, `TemporalCourseSnapshotReader.php`, `TemporalCourseDiscountOverrideGuard.php`, `TemporalCourseManualAmountGuard.php`, `TemporalCourseInvoiceSnapshotGuard.php`, `CourseTemporalPromotionEnrollment.php`, `CourseTemporalPromotionProof.php` i `CourseTemporalPromotionAccumulationPolicy.php`. El primer té 4 serveis SIF nous de UC019 i 3 helpers WEB absents al segon.

**Correcció efectiva en #1060:** unió additiva dels dos manifests, **zero entrades eliminades, zero duplicades**, nou blob `3db0b3ed5b37b078232e5c0632c2c48e337d0424`: **909 `sifFiles` / 124 `webFiles` / 656 `webRuntimeFiles`**. S'han conservat 100% dels paths de #978 i #1060. Això és una **composició documental del paquet**, no còpia automàtica de les classes #978 ni disponibilitat d'una release funcional: fins a integració entre les tres PR, diversos paths apuntaran a fonts que només viuen en l'altra branca.

## Regressions de main reparades en la PR propietària #996

Comparació del `sif/src/Service/RedsysCoursePaymentIntentService.php` de main (blob `120b9152edd9351a20370314e3f23589eb877171`) amb el de #996 anterior (blob `b0e94b98623bdce8c68760375b5cedc825a13b0b`) ha acreditat dos canvis desfavorables **no relacionats amb el nou guard UC-019**:

1. Les cerques `findUnnotifiedBySource` per CURS i USOC_ALUMNE havien perdut el quart argument `true` (lectura amb bloqueig); el circuit amb claims concorrents no podia assumir el mateix pany que main.
2. `$requestedDsOrder = trim((string) ($input['ds_order'] ?? ''))` havia substituït la validació de tipus estricte, el valor raw intacte i `dsOrder()` precoç. Aquesta transformació podia acceptar/normalitzar un valor diferent del DS_ORDER originari.

**Reparació dins #996 mateix**, no en un servei competidor: commit `694dd1eb6d4c1fe3d4433aa6c19d5d0ac7e596b2`, blob actual `debecacd26c09614a96fe161a466c3406722da5b`. Ara els dos `findUnnotifiedBySource(..., true)` i la validació `$rawOrder` són presents. Continua també `assertDocumentaryDiscountPayable` de UC116 i els readers d'oferta denegada 0/1 d'UC019.

El control WEB propietari `JasomNovicePaymentGate.php` refusava documents pendents 5–8 però no exigia explícitament `VALID_DESC=1` per `TIPUS_DESC=4` en un POST directe. La PR #996 ho ha corregit additivament, commit `52c9ad76c74a3985fc951c1bdb1058da5d76a539`, blob `8375e7e815315ef9458c09de512f4141af242c64`; cap ampliació de la via de pagament llegada, i les denegacions reclassificades 0/1 continuen necessitant una prova WEB immutable.

## Evidència específica

- **Revisió estàtica real dels blobs GitHub:** els dos locks `(..., true)`, validació de tipus i `dsOrder()`, `assertDocumentaryDiscountPayable`, policies UC-019 i guard WEB de tipus4 han quedat contrastats després de publicar els commits. La comparació de diffs ha descartat la regressió de bloqueig detectada, sense atribuir cap PASS de PHP/E2E a aquesta comparació.
- **Tests nous versionats a #996:** `sif/tests/run-uc019-affiliate-validation-post-gate-pure.php` (estats de tipus4 i compatibilitat documental 5–8), i `sif/tests/uc019_uc116_main_regression_contract.test.cjs` (panys, DS_ORDER i guard UC019). **NO EXECUTATS encara en un checkout natiu**; la lectura estructural dels codis i les proves és l'evidència disponible. No confondre el test publicat amb PASS executat.
- **Proves PHP/Node executades anteriorment en aquesta continuació, només per a #1060:** consentiment 19 PASS, WEB offer mysqli simulat 36 PASS, preflight Node 14 PASS, tots amb SHA Git idèntic; no són una suite conjunta #978/#996.
- **Proves pendents:** `php -l` i suite completa de la PR #996 sobre el seu checkout real, lock i idempotència en MySQL 8 amb dues sessions, HTTP/CSRF/HMAC, confirmació de facturació, Redsys sandbox/callback, PDF/QR/AEAT i E2E DEV/PRE. DDL/triggers/GRANTs i flags no aplicats.

**Estat:** codi i manifest preparats en branques propietàries; la integració conjunta i les proves d'entorn continuen **NO-GO**, igual que la UC-019 global. Cap merge/FTP/migració/desplegament/activació/SMTP/cobrament.

## Addenda · guard directe d'afiliació i preflight de locks (17/10/2026)

- A #996, `web/inc/JasomNovicePaymentGate.php` (blob `8375e7e815315ef9458c09de512f4141af242c64`) exigeix ara explícitament `TIPUS_DESC=4 / VALID_DESC=1` també en POST directe, en lloc de confiar només en la pantalla que oculta el pagament pendent. Manté el contracte d'UC116 5–8 i el lector immutable independent de les denegacions reclassificades 0/1. `sif/tests/run-uc019-affiliate-validation-post-gate-pure.php` blob `3aac1bae768a85a445a0d66afff95f5fdf21989f` **VERSIONAT, NO EXECUTAT nativament**; revisat estàticament per marcadors de rebuig i compatibilitat.
- La política strict DS_ORDER + dos locks actual de #996 continua al blob `debecacd26c09614a96fe161a466c3406722da5b`. Test Node nou `sif/tests/uc019_uc116_main_regression_contract.test.cjs` blob `b8ee5c3fb696ac5516a3e77df40b5245ef3dbec0` **VERSIONAT, NO EXECUTAT nativament**; no se'l qualifica de PASS.
- El preflight canònic de #1060 `sif/scripts/preflight-uc019-functional-code.cjs`, blob `f0ced663367b2184d44fd9b99c8a7ea35f522add`, exigeix ara explícitament ambdós locks, validació DS_ORDER de main i barrera WEB tipus4. Els bytes d'aquest blob s'han tornat a executar en Node v22.16.0 contra el runner versionat `uc019-functional-code-preflight.test.cjs` blob `3f9d1626ef063430b6f4208c43dc61b5d0dba479`: **14 PASS/0 FAIL**, `node --check` PASS. És un test de fixtures, no prova conjunta dels tres HEAD.
- La comparació amb main del `web/ajax/enviarInscripcio.php` propietari de #978 (blob `39c849d3d60f07cd167a683d0b1a27ed6b0b577b`) només detecta ampliacions selectives de guard/UC020c/UC019 i tres línies prèvies substituïdes per condicions ampliades; no s'ha observat un altre bloc canònic suprimit en aquella comparació estàtica.

**Pendent:** revalidar els HEAD concurrents abans d'una integració autoritzada; la presència de proves a la PR #996 no acredita PHP natiu, ni integració MySQL, Redsys, facturació o entorn. No s'ha aplicat cap DDL, flag, FTP, deploy o merge.
