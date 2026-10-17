# UC-020c — Integritat del descompte congelat en facturació manual i Redsys

## Manifest de publicació WEB/PAY — dependències noves incloses (17/10/2026)

El builder del paquet `sif/scripts/build-pay-dev-overlay.cjs` empaqueta els `sifFiles` i `webRuntimeFiles` de `sif/config/pay-domain-deployment.json`; falla si detecta fonts PHP SIF no declarades. El manifest de `main` **no contenia** les quatre classes SIF noves ni els dos helpers WEB, i un paquet podia quedar incomplet tot i tenir el codi fusionat.

**Correcció en PR #978:** s'han afegit exactament una vegada a `sifFiles` `TemporalCourseSnapshotPolicy.php`, `TemporalCourseSnapshotReader.php`, `TemporalCourseDiscountOverrideGuard.php`, `TemporalCourseManualAmountGuard.php` (sota `src/Repository` / `src/Service`), i a `webRuntimeFiles` `inc/CourseTemporalPromotionEnrollment.php` i `inc/CourseTemporalPromotionProof.php`. L'entrada de `ajax/enviarInscripcio.php` ja era a `webFiles` i no es duplica. Manifest blob SHA `fd1bee264dadc5e98e9ffd3ff39ac87fcbcc7295`.

`web/tests/uc020c_release_manifest_contract_test.cjs`, blob SHA `8eeb68f8b461573580d078e43acd96152913c805`, versiona els invariants de 6 fonts, dependències, no duplicats i ús del manifest al builder. **11/11 verificacions estàtiques PASS** executades sobre els continguts reals retornats per GitHub; no és una execució del generador del paquet FTP ni una publicació a cap host.

**Continua NO EXECUTAT:** bundling complet, scripts d'inspecció de release, FTP, configuració d'entorn, aplicació de migracions, grants, triggers, smoke WEB/PAY, Redsys i AEAT.

---



## Tall 17/10 — cèntims exactes, integració manual i runner aïllat

**Defecte real corregit:** el servei manual legacy convertia `amount` a `float` i feia `number_format(...,2)`, amb la qual cosa `80.001` i `8e1` podien esdevenir `80.00` abans de comparar-se amb el preu net UC-020c. `TemporalCourseManualAmountGuard::assertExact()` valida la representació original de la mateixa clau d'entrada triada per `ManualCourseInvoiceService::amount()` després de llegir el context WEB, però abans de l'override, del constructor i de l'emissor. Rebutja formats exponencials, valors amb més de dos decimals, zeros inicials i discrepàncies amb l'import normalitzat. **Només aplica a TIPUS_DESC 11–99 o origen congelat PROMOCIO_TEMPORAL**; la política històrica dels altres tipus no canvia.

| Fitxer de producció / prova | SHA de GitHub idèntic al hash local | Evidència |
| --- | --- | --- |
| `sif/src/Service/TemporalCourseManualAmountGuard.php` | `76aab9fb95b90a323208ce1452aef6dfc87254a9` | `php -l` PASS |
| `sif/src/Service/ManualCourseInvoiceService.php` | `0870e76d74e18598eedef618ee60d08a3cdb12d1` | `php -l` PASS, servei real invocat |
| `sif/tests/Offline/Uc020cTemporalManualAmountOfflineTest.php` | `7d7fd79c65fd796027dcb1c34f08ce913eaf6d56` | **25/25 PASS** amb PHP 8.4.24 |
| `sif/tests/Offline/Uc020cManualInvoiceOverrideOfflineTest.php` | `4af3307bfe55e588dfddcac64531d7a68831aee9` | **16/16 PASS**, servei manual real amb emissors fakes |
| `web/tests/uc020c_fiscal_override_wiring_test.cjs` | `55c9d9039481fd9f294b2e902faef5d575c9c8e0` | `node --check` PASS i **12/12 PASS** amb Node 22.16.0 sobre les classes originals reconstruïdes |
| `sif/tests/Offline/Uc020cRedsysInvoiceOverrideOfflineTest.php` | `a56de9c9c72813cb1b8785a4e6bf1179168943d0` | **13/13 PASS**, Redsys real amb dependències fakes |
| `sif/tests/Offline/Uc020cTemporalOverrideGuardOfflineTest.php` | `bc1710a2cdb8fe045b29780e7ac990c013fd55e4` | **22/22 PASS**, guard original |

**Total dels tres executors PHP i del nou validador d'import:** 76 comprovacions natives (22 + 13 + 16 + 25); més 12 comprovacions Node del cablejat, sense MySQL ni factures reals.

**Runner compartit protegit:** els nou executors autònoms d'UC-020c són sota `sif/tests/Offline/`, no `Unit/`, perquè `run-tests.php` fa `require_once` de tots els `Unit/*Test.php` al mateix procés. El seu workflow els invoca cadascun amb PHP nou; **23/23 verificacions estructurals** sobre fitxers de la branca i workflow reals PASS (no execució Node integral d'aquesta última prova).

Comandes addicionals:

```bash
php sif/tests/Offline/Uc020cTemporalManualAmountOfflineTest.php
php sif/tests/Offline/Uc020cManualInvoiceOverrideOfflineTest.php
php sif/tests/Offline/Uc020cRedsysInvoiceOverrideOfflineTest.php
node web/tests/uc020c_fiscal_override_wiring_test.cjs
```

**Límit:** Els emissors i repositoris són mocks; els mètodes de producció d'ambdós serveis sí que s'han executat localment. No s'ha emès cap factura, registrat cap cobrament, executat MySQL ni consultat AEAT. Els PASS no equivalen a E2E ni GO de desplegament.

---

### Històric anterior (SUPERAT PARCIALMENT pel control de cèntims)



**Data:** 17/10/2026. **Repositori:** orgmeriemprismacat-del/verifactu. **Àmbit:** bloquejar el paràmetre `discountSnapshot` opcional quan existeix una matrícula amb promoció temporal congelada. No alterar la semàntica d'altres descomptes.

## Troballa reproduïble a main

Tant `sif/src/Service/RedsysCourseInvoiceService.php::issueFromValidatedNotification()` com `sif/src/Service/ManualCourseInvoiceService.php::issueFromLegacyCoursePayment()` carregaven la foto WEB de `LegacyCourseSnapshotRepository::loadByIdpag()` i **després** substituïen `$snapshot['discount']` si arribava un `$discountSnapshot` opcional. Això podia reemplaçar el descompte UC-020c validat amb IDPAG, A_PAGAR i fingerprint per dades d'entrada diferents, sense modificar el snapshot WEB.

## Correcció publicada a la PR #978

`sif/src/Service/TemporalCourseDiscountOverrideGuard.php` rebutja qualsevol override no nul per `TIPUS_DESC` 11–99, o per origen congelat `PROMOCIO_TEMPORAL`, amb conflicte 409. Falla tancat també si per un defecte futur el lector retorna matrícula temporal sense el bloc `discount`. El mateix guard s'executa després de `loadByIdpag()` i **abans** de l'assignació opcional als dos serveis, sense alterar la ruta de tipus no temporals. No llegeix taules de catàleg ni emet/rectifica cap factura.

## Ampliació verificada: serveis PHP productius amb dependències simulades

També s'han provat **els mètodes de producció originals**, no sols un helper sintètic. Les classes d'accés a dades, constructors de payload i emissors de factura eren dobles locals; els serveis invocats eren els fitxers exactes del repositori, verificats amb `git hash-object`.

| Fitxer | Blob GitHub = hash local | Resultat |
| --- | --- | --- |
| `sif/src/Service/ManualCourseInvoiceService.php` | `12667385c4b5cc09deae2b6dcb46babe6029e14e` | `php -l` PASS, invocat pel test |
| `sif/tests/Offline/Uc020cManualInvoiceOverrideOfflineTest.php` | `d96b67e41c1e7b07dc28004fd8d388e4881a15d7` | `php -l` PASS; **10/10 PASS** |
| `sif/src/Service/RedsysIntentHandler.php` | `8052621891c92d1f6aebcebbb13fdb7cffdc3b0d` | `php -l` PASS |
| `sif/src/Service/RedsysCourseReceiptIssuer.php` | `406d6737e2f24363be064f0b51fe79ec257057fa` | `php -l` PASS |
| `sif/src/Service/RedsysCourseInvoiceService.php` | `bf3995362304b3b6d51284ca6c99ae6f32f6214a` | `php -l` PASS, invocat pel test |
| `sif/tests/Offline/Uc020cRedsysInvoiceOverrideOfflineTest.php` | `a56de9c9c72813cb1b8785a4e6bf1179168943d0` | `php -l` PASS; **13/13 PASS** |

**45 comprovacions PHP PASS** entre el guard (22), el servei manual (10) i Redsys (13), sense comptar per segona vegada els lints.

El servei manual rebutja l'override temporal abans de `buildFromSnapshot()` i `issueInvoice()`, conserva el descompte original quan no hi ha override i permet la via existent dels tipus no temporals. Redsys rebutja la mateixa substitució abans del constructor de payload o de l'emissor, exigeix notificació `VALIDATED` i conserva el camí no temporal. **Les factures retornades són valors ficticis d'un fake, no s'ha executat InvoiceService real ni s'ha creat cap factura.**

Comandes de regressió addicionals:

```bash
php sif/tests/Offline/Uc020cManualInvoiceOverrideOfflineTest.php
php sif/tests/Offline/Uc020cRedsysInvoiceOverrideOfflineTest.php
```

Aquesta evidència correspon als SHA concrets; futures modificacions a les classes productives exigeixen repetir els tests. El workflow ha estat actualitzat, però no hi ha un PASS de GitHub Actions acreditat.

---

## Proves efectivament executades localment

Entorn: PHP CLI **8.4.24** i Node **22.16.0**, sense connexió externa ni credencials. Es van reconstruir aquests tres fitxers textuals i es va fer `git hash-object` sobre cadascun. **Coincideixen amb el blob SHA publicat a GitHub**, sense normalitzacions ni edicions de la font:

| Fitxer | SHA GitHub = SHA local | Prova |
| --- | --- | --- |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` | `php -l` PASS |
| `sif/src/Service/TemporalCourseDiscountOverrideGuard.php` | `e3fddd85e1bd33f0a5b63932cad52afec6c931a5` | `php -l` PASS |
| `sif/tests/Offline/Uc020cTemporalOverrideGuardOfflineTest.php` | `bc1710a2cdb8fe045b29780e7ac990c013fd55e4` | `php -l` PASS; **22/22 PASS** |
| `web/tests/uc020c_fiscal_override_wiring_test.cjs` | `725480bacde0c4f1802c4c10253d0be38b5005d0` | `node --check` PASS |

S'han executat **9/9 asserts de wiring estàtic sobre el contingut exacte dels blobs de GitHub**: tipus temporal i origen, nul permès, conflicte i absència de recalcul, i verificació en ordre `loadByIdpag` → guard → override als dos serveis. La comprovació de wiring no és una execució Node contra un checkout complet; distingeix-la del `node --check` de sintaxi.

La prova PHP cobreix nul permès, override diferent o idèntic rebutjat per TIPUS 11/15/20/99, matrícula temporal sense bloc de descompte, origen temporal amb tipus incorrecte, i continuïtat dels tipus 0/1/2/4/10/100.

## Aïllament del runner SIF (17/10/2026)

Els executors UC-020c que estaven a `sif/tests/Unit/*Test.php` s'han **mogut sense alterar cap blob** a `sif/tests/Offline/`. El runner general `sif/tests/run-tests.php` carrega automàticament tota la carpeta Unit en un procés, de manera que els dobles de classes productives usats als tests manual/Redsys podrien causar classes duplicades i fer fallar tota la suite. El workflow els invoca ara un per procés; el contingut i els SHA dels tests continuen sent exactament els acreditats. Prova repetida localment després del trasllat: guard **22/22 PASS**, servei manual **10/10 PASS** i Redsys **13/13 PASS**, amb PHP 8.4.24 i hash de fitxer idèntic.

## Comandes de regressió en checkout

```bash
php -l sif/src/Service/TemporalCourseDiscountOverrideGuard.php
php -l sif/src/Service/ManualCourseInvoiceService.php
php -l sif/src/Service/RedsysCourseInvoiceService.php
php sif/tests/Offline/Uc020cTemporalOverrideGuardOfflineTest.php
node web/tests/uc020c_fiscal_override_wiring_test.cjs
```

Els dos lints de serveis i el Node de wiring complet estan **versionats a CI però no acreditats com executats localment**; només s'han inspeccionat els seus fragments de codi des del connector GitHub. El mecanisme existent de GitHub Actions ha retornat `failure` amb `steps=[]` en runs anteriors: no equival a prova PHP fallida.

**No executat, NO-GO:** MySQL real, migracions, triggers/GRANTs, HTTP, Redsys, SIF de factura real, AEAT, SMTP, E2E DEV/PRE, flags, merge i desplegament. Les decisions sobre TIPUS=15, PERCENTATGE i acumulació, així com la reconciliació de #963, continuen pendents i no s'han aprovat implícitament.
