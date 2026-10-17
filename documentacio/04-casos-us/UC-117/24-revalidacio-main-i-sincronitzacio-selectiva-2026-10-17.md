# UC-117 — Auditoria independent i sincronització amb main (17/10/2026)

**Tall auditat:** `main@2257d198e81bf408697a80a2d7fa8530ca269153` (arbre `b4f0d911c0178302b0b1029a22e024d4ca8d5fdb`); candidata propietària [#1113](https://github.com/orgmeriemprismacat-del/verifactu/pull/1113) `697f189c570176578ab860b064f2fbe3f9325165` (arbre `72fd883ab545b9cd436e382044f981a3106428df`, abans d'aquest commit). **Cap merge ni desplegament.** Aquesta auditoria reconcilia la [#1092](https://github.com/orgmeriemprismacat-del/verifactu/pull/1092) amb el codi ja integrat per la [#1097](https://github.com/orgmeriemprismacat-del/verifactu/pull/1097) sense fusionar la candidata solapada [#1115](https://github.com/orgmeriemprismacat-del/verifactu/pull/1115).

## 1. Prova de contingut, no inferència de PR

Arbres GitHub recursius **sense truncament**: main 20545 entrades / 19456 blobs; candidata 20590 entrades / 19500 blobs. Diferencial previ: **6 fitxers canònics absents**, **19 fitxers compartits de blobs diferents** i **50 fitxers addicionals de la candidata**. Dels 19 compartits, **11 són deltas deliberats d'UC117** (10 runtime/tests i un manifest); els altres **8** són versions canòniques recents que es recuperen exactament. Un blob divergent d'original no implica defecte.

**Fitxers de main recuperats perquè faltaven:**

- `documentacio/04-casos-us/UC-020/uc-020c-fitxa-funcional-vigent-2026-10-17.md`
- `documentacio/04-casos-us/UC-020/uc-020c-uml-integrat-main-2026-10-17.md`
- `documentacio/04-casos-us/UC-116/19-reauditoria-postmerge-main-2026-10-17.md`
- `documentacio/04-casos-us/UC-116/20-revisio-postmerge-dependencies-2026-10-17.md`
- `intranet/tests/uc116-discount-summary-pure.php`
- `web/tests/uc020c_documentacio_uml_contract_test.cjs`

**Versions de main que substitueixen còpies antigues de la candidata sense crear implementació nova:**

- `documentacio/04-casos-us/UC-020/README.md` (substituït pel blob vigent de main)
- `documentacio/04-casos-us/UC-020/uc-020-activitats-pagines-actual-final.md` (substituït pel blob vigent de main)
- `documentacio/04-casos-us/UC-020/uc-020-classes-actual-final.md` (substituït pel blob vigent de main)
- `documentacio/04-casos-us/UC-020/uc-020-sequencies-actual-final.md` (substituït pel blob vigent de main)
- `documentacio/04-casos-us/UC-020/uc-020.md` (substituït pel blob vigent de main)
- `documentacio/04-casos-us/UC-116/README.md` (substituït pel blob vigent de main)
- `documentacio/README.md` (substituït pel blob vigent de main)
- `web/js1619773569/mostrarInscripcions.min.js` (substituït pel blob vigent de main)

**Diferències preservades en branca (no confondre amb main):**

- `sif/config/pay-domain-deployment.json` (manifest adaptat)
- `sif/src/Repository/CommercialEntitlementRepository.php` (diferència UC117 preservada)
- `sif/src/Service/GiftEnrollmentStager.php` (diferència UC117 preservada)
- `sif/src/Service/GiftEntitlementIssuerService.php` (diferència UC117 preservada)
- `sif/src/Service/GiftRedemptionService.php` (diferència UC117 preservada)
- `sif/tests/Integration/GiftEnrollmentStagerTest.php` (diferència UC117 preservada)
- `sif/tests/Integration/GiftRedemptionConcurrencyTest.php` (diferència UC117 preservada)
- `sif/tests/Integration/GiftRedemptionServiceTest.php` (diferència UC117 preservada)
- `web/inc/PersonalPromotionPreview.php` (diferència UC117 preservada)
- `web/tests/uc117_personal_preview_endpoint_simulated_test.php` (diferència UC117 preservada)
- `web/tests/uc117_personal_promotion_preview_test.php` (diferència UC117 preservada)

Les **50 rutes només de candidata** continuen sense promocionar a main: dependències SIF GIFT, proves, workflows, dossiers, evidències i overlay. El detall path/blob de cadascuna es conserva a [l'evidència estructurada](../../05-proves-i-evidencies/UC-117/2026-10-17-revalidacio-main-sincronitzacio.json). La dada de procedència segueix a les evidències dels dossiers 21–23; no reescrivim la seva història.

## 2. Contrast amb codi-drive / original

- `web/ajax/obtenirDadesPromo.php`: **ja consolidat i adaptat** a main (blob `38688a5f45cf5749a903896f2632a24bad4c7697`) respecte del legacy `be54e211f7f05af64d3de3232140925b7af00d61` (igual a original i codi-drive). Ara usa POST, resposta neutra en cas denegat, consulta read-only, titularitat i DNI buit al camp 4.
- `web/ajax/obtenirCodisPromo.php`: **ja consolidat i adaptat** (main `ba7e2623c9902dd76aa278206a1a19b9f6e44c21`; legacy `89a7788773248f5b717df682ee159339ef5ad26a`). Matching exacte de curs, vigència/tipus verificats; no el reimportem.
- `web/ajax/enviarInscripcio.php`: **substituït funcionalment per versió canònica protegida**, no recuperar el GET de `original` (`2c730d9193ff36b698d341e329a8f77273e3f089`) ni la versió de `codi-drive` (`8bbb14c764ca4e576ef5da61812e7a3775a5c970`). Main `1268f890a1018eb9e694fc6420eb4a186c57c9d9` integra locks UC107 i claim/promoció UC020c-d.
- `PersonalPromotionPreview.php`, GIFT service/repository i proves: **pendent promoció** des d'aquesta branca, no present idèntic a main. `sif/config/pay-domain-deployment.json` és **adaptat**, no pas un reemplaçament regressiu del manifest principal.
- `original/` i `codi-drive/`: **sense cap canvi**.

## 3. Recorregut real i recuperació

1. **Consulta WEB**: `POST web/ajax/obtenirDadesPromo.php` rep promoció/curs/hores/edició/document al cos; MySQL determina `VALID_NOW`; `PersonalPromotionPreview` amaga DNI, no acredita reserva ni concedeix cap dret. `GET web/ajax/obtenirCodisPromo.php` obté promocions `trobades` de curs exacte; `MeetingPromotionPreview` pot rebutjar les files malformades. Resposta de consulta és informativa.
2. **Confirmació i matrícula WEB** (UC020c/d, #1097 **ja a main**): el navegador pot mostrar tarifes, però `CourseRegistrationPromotionGuard`, `CoursePromotionSequentialQuote`, `CourseRegistrationPriceGuard` i `web/ajax/enviarInscripcio.php` revaliden servidor, tarifa, titular, vigència, `USED` i `ACUM` sota lock. `ACUM=1` acumula sobre el net previ; `ACUM=0` calcula des de base i substitueix el descompte anterior. Es fa CAS, INSERT de matrícula i snapshots en la mateixa transacció acadèmica; error ⇒ rollback, preu canviat ⇒ reconfirmació. La persistència de `IDPAG`, journal, notificacions i reintents pertanyen a UC106/107; el SIF llegeix proves congelades, no el POST.
3. **Dret GIFT** (UC017/018 amb UC117 **només candidata**): compra cobrada/facturada → `GiftEntitlementIssuerService::issue` registra operació i dret amb hash i `ISSUE/SUCCESS` causal en una transacció. `GiftRedemptionService::preview` és read-only; `redeem` exigeix original `ISSUE`, titular, data UTC, lock i transacció; `CommercialEntitlementRepository` transita `CLAIM → RESERVE → CONSUME` amb events append-only i consum per destinació. Reintents idèntics han de provar la mateixa causa i destinació; variacions/expiració/consum aliè ⇒ denegació. `GiftEnrollmentStager` és consumidor de matrícula; `RELEASE` només amb autorització/motiu explícits, mai un auto-undo de Redsys KO.
4. **Auditoria/recuperació**: `sif/scripts/audit-uc117-entitlement-lifecycle.php` i `CommercialEntitlementLifecycleAudit` són diagnòstic read-only i detecten rights/events orfes o causes incoherents; no fabriquen esdeveniments. Efectes fiscals i compensacions segueixen els contractes UC017/018/SIF, mai es reescriu factura passada.

## 4. Proves diferenciades i contracte de release

**PASS / executat ara:** comparació recursiva de blobs i paths sense truncament; manifest original de main **956/124/673** i candidata **960/124/673**; **1.757/1.757** fonts resoltes, cap duplicat, cap ruta insegura, cap dependència de main perduda, camps `environment`, `kind`, `webScope` intactes. És **prova estàtica V8**, no PHP, CI ni hosting.

**Evidència anterior, no executada en aquest tall:** el dossier 23 documenta **22/22 + 25/25** asserts PHP (47) sobre SHA fixos de GIFT; el dossier 22 documenta proves del preview/manifest. Cal tornar a executar-les quan hi hagi un checkout integrat, sense donar per acreditats jobs GitHub Actions sense passos.

**NO EXECUTAT:** PHP/Node de tota la candidata, MySQL dues sessions i transaccions, efectes/SMTP/outbox, concurrència real, HTTP/browser amb cookies/CSRF, Redsys, factura/PDF/QR/AEAT, verificació DEV/PRE/PROD. Proves d'entorn expressament ajornades a verificació conjunta. No s'han aplicat DDL, migracions, FTP, flags ni dades.

## 5. Dependències i NO-GO

- [#963](https://github.com/orgmeriemprismacat-del/verifactu/pull/963): `web/ajax/calcularPreu.php` encara consumeix `$_GET['doc']`; privadesa PHP+JS d'un mateix propietari, **no duplicar correcció** a UC117. Prova posterior: cap document a query/log i paritat de tarifa.
- [#1106](https://github.com/orgmeriemprismacat-del/verifactu/pull/1106): guard contra reintroducció de quatre endpoints promocionals retirats. Verificar-lo amb manifest actual, no copiar un test premerge tal qual.
- [#1115](https://github.com/orgmeriemprismacat-del/verifactu/pull/1115): candidata solapada, conservar com a antecedent; no fer merge en bloc perquè perdria millores de main.
- **Decisió funcional pendent** de cada dret no GIFT: qui emet, titular, caducitat, acumulabilitat, ús parcial, reserva/consum en matrícula impagada, cancel·lació/restitució/transferibilitat. La fitxa `documentacio-pendent-validacio/06-fitxes-funcionals/uc-117.md` continua esborrany i NO s'ha promocionat com a aprovada.
- **PENDENT VALIDACIÓ FISCAL:** compensacions, taxes, rectificatives/cancel·lacions de saldo/drets, reconciliació de pagaments. **PENDENT D'ENTORN:** MySQL InnoDB, migracions/grants/versionat, configuració WEB↔PAY, flags econòmics OFF, sandbox Redsys/AEAT i evidències de notificació.

**Conclusió:** codi GIFT i proves **consolidats dins #1113** però **NO INTEGRATS a main**, UC020c-d integrada amb verificació final pendent, UC117 global **PARCIAL / NO-GO**. Aquest document **SUPERA PARCIALMENT** els tall de SHA/fitxers i manifests dels dossiers 21–23, sense invalidar les proves històriques que identifiquen els seus blobs.


## 6. Proves PHP natives d'aquest mateix lot (afegides després del primer commit)

**PASS executat localment amb PHP CLI 8.4.24, fitxers reconstruïts amb Git blob verificat `git hash-object`:** 31/31 comprovacions de `web/tests/uc117_personal_promotion_preview_test.php` (`php -n`) i 22/22 de `sif/tests/run-uc117-gift-transition-guard-no-db.php` (`php`, amb PDO). **Total nou d'aquesta auditoria: 53 PASS / 0 FAIL d'assertions.** Sis fitxers/font amb SHA idèntic a la PR i sis `php -l` PASS. Evidència de [comandes, blobs i limitacions](../../05-proves-i-evidencies/UC-117/2026-10-17-php-native-blobs-53-pass.json).

L'intent inicial `php -n` per al test GIFT no va arrencar perquè aquest mode deshabilita PDO; repetit amb PHP CLI normal, **22/22 PASS**. No classificar aquest error de configuració com a defecte del guard. No s'ha executat suite completa ni integració real MySQL/HTTP/SMTP/Redsys/PDF/AEAT, i el nombre de casos de prova del helper no és prova de completitud del cicle UC117. No altera els pendents funcionals ni el NO-GO.
