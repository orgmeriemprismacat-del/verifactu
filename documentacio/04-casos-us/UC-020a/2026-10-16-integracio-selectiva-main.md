# UC-020a — integració selectiva de Carnet Jove · 16/10/2026

## Veredicte vigent posterior a la fusió — 16/10/2026

Aquesta antiga candidata **ja s'ha integrat a `main`** per [#1013](https://github.com/orgmeriemprismacat-del/verifactu/pull/1013), merge `b3673d625adf2ded061e26f5eda278ae0b26a674`. El text «CANDIDATA IMPLEMENTADA EN BRANCA / NO FUSIONADA» de les seccions següents és la situació històrica anterior al merge, **SUPERADA PER** aquesta secció; es conserva expressament. El codepath UC-020a està integrat, però no ha estat desplegat ni provat en MySQL/HTTP/SOAP real. Vegeu [auditoria postmerge](../../05-proves-i-evidencies/UC-020a/2026-10-16-postmerge-1013.md).


**CANDIDATA IMPLEMENTADA EN BRANCA · NO FUSIONADA · NO VERIFICADA EN ENTORN · NO DESPLEGADA.**

## Baseline, decisions i procedència

Repositori `orgmeriemprismacat-del/verifactu`; base exacta `main@d86dbe48e24dc3156296b071f99cc0354ad4f418`. Revisats `AGENTS.md`, registre de decisions, protocol de governança, els dossiers de UC-020/020a i els fronts afectats. Regla vigent `DEC-UC020-FALLBACK-2026-10-16-01` seleccionada de #963 amb la seva traçabilitat `SUPERADA PER`; no s'inventa una aprovació fiscal.

Es preserven els quatre fronts originals, sense escriure-hi en aquesta candidata: [#963](https://github.com/orgmeriemprismacat-del/verifactu/pull/963) `ca179c0d8b96e835677a244196a9e8fadee17728` (preview, SOAP, AP i reconfirmació), [#974](https://github.com/orgmeriemprismacat-del/verifactu/pull/974) `423019b22f148b08739bfb3d555513f582410111` (contracte SOAP/dossier), [#1009](https://github.com/orgmeriemprismacat-del/verifactu/pull/1009) `52b34be7812671eb90299b65a46d32f71d9ac9eb` (preview real-file/prova) i [#1000](https://github.com/orgmeriemprismacat-del/verifactu/pull/1000) `cecd13893771347a7ff16542542b835bb590e7c0` (POST pricing OFF, parser P0 i tests). #990 i #957 consten tancades sense fusió directa; les peces útils d'UC107/117 estan seleccionades des del main, no des dels seus arbres antics.

## Recorregut, errors i recuperació

El formulari WEB i el JS vigent sol·liciten el preu; `web/ajax/calcularPreu.php` llegeix WEB.`preu/descomptes` i comprova Carnet Jove via `buscarAlumneCarnetJove.php` amb SOAP HTTPS/configuració privada. Concessió explícita → TIPUS 2 i tarifa vigent. Denegació definitiva → consulta Alumne PrisMa; si tampoc és elegible, oferta ordinària. Resposta inconnexa, error tècnic, configuració absent o SOAP no disponible → HTTP 503, sense fallback ni autorització de compra. El document enviat per GET al preview és un risc de privadesa pendent d'enduriment coordinat; no es presenten dades reals.

El POST `web/ajax/enviarInscripcio.php` valida estrictament el `tipusDescompte` cru abans de connexió, mutex, SMTP, IDPAG o INSERT. Tipus malformat/array/coercible → HTTP 409. TIPUS 2 amb pricing general OFF continua obligat a `CourseRegistrationPriceGuard::validate()`: prova SOAP i tarifes reconsultades, tipus/import reconfirmats si canvien. `Throwable`/SOAP tècnic es tracta com indisponibilitat i s'allibera el mutex, no com a denegació. Si el guard aprova, el writer actual d'UC107 conserva capacitat de replay/journal i persistència WEB `TIPUS_DESC, VALID_DESC, A_PAGAR`. L'alta no demostra ni genera automàticament pagament, factura o AEAT; el circuit WEB/PAY/SIF continua separat.

## Classificació selectiva de fitxers

- **JA CONSOLIDAT:** `buscarAlumnePrisMa.php`, `buscarAlumneJornada.php`, mutex/replay/confirmació privada UC107, i consulta promocional POST protegida d'UC117 que ja formen part del main.
- **ADAPTAT de #963:** `calcularPreu.php`, `CourseRegistrationPriceGuard.php`, `buscarAlumneCarnetJove.php`; JS de main amb només tres hunks de #963 per resposta estricta, checkbox AP i AJAX fail-closed. **No s'ha substituït el JS complet per la branca antiga**.
- **ADAPTAT de #1000:** `enviarInscripcio.php`, `CourseRegistrationDevActivation.php` i wiring preus, amb parser canònic abans d'efectes.
- **DOCUMENTAT/PROVAT:** fitxes, decisions i regressions dels fronts #963/#974/#1009/#1000, amb addendes que diferencien branques i main.
- **SUBSTITUÏT, no restaurar:** nuSOAP HTTP/credencials del llegat, vies fiscals antigues, dumps o fitxers `original/`/`codi-drive/`.
- **PENDENT EN ALTRE FRONT:** verificació documental P05/UC-019/116 i promocions UC-020c/d; no eliminar el 503 canònic ni assumir-ne funcionalitat.

## PASS, FAIL i NO EXECUTAT

**PASS real local PHP 8.4.24:** parser/guard d'activació `web/tests/uc020a_pricing_off_gate_test.php` **48/48** i `php -n -l` helper/test **2/2** (blobs Git exactes `b6bbf16a1ce5d921c58cdf433c81a049235629ed` i `0b42bed06ef12f53b31c4f860f873d286c4d108e`); preview executant els fitxers reals amb dobles `web/tests/uc020a_preview_carnet_jove_offline_test.php` **28/28 + lint PASS**, blob `7e79df9377f34606a4a8c8d143b5c22deb99c98a`. La #974 documenta 22/22 d'adaptador SOAP executats al seu tall, sense comptar-los com nova execució en aquesta sessió.

**PASS revisió estàtica de la candidata:** parser abans de WEB/lock/IDPAG, guard de preu abans d'IDPAG/SMTP/INSERT, fallback només per denegació real, SOAP explícit, registre de decisions actual preservat, JS privat UC107/117 conservat i errors AJAX no confirmables. La comprovació estàtica no és una prova HTTP.

**NO EXECUTAT / ajornat:** PHP POST complet amb mysqli, JS navegador/DOM, MySQL 8, servei SOAP proveïdor, SMTP, Redsys, PAY/SIF/AEAT, concurrència i replay UC107 (expressament ajornats), CI runner, privadesa real de logs i E2E. Cap FAIL funcional reproduït en aquests entorns.

## Gates de validació abans de GO

Revalidar main/PR i els fitxers compartits abans d'una fusió autoritzada; provar el commit conjunt amb `php -n`, Node i suites viables. En entorn controlat: tipus POST malformat 409 sense IDPAG/SMTP/INSERT, CJ true/false/error, AP elegible/no elegible, reconfirmació d'import, duplicats/replay, contracte SOAP extern i dades/tarifes efectives. Les proves fiscals i documentals requereixen els fronts corresponents. **Sense autorització no fer merge, FTP, desplegament, migracions, DDL ni flags.**

Aquesta és una **integració selectiva de fonts existents**, no una implementació competidora ni una declaració de UC completada en producció.


## Correcció executada després de la primera prova integrada — mysqli_stmt::num_rows

El test sintètic inicial amagava un defecte del PHP real: `ConnexioBBDDSTMT::prepare()` retorna un `mysqli_stmt` natiu, i el seu recompte és la propietat `$stmt->num_rows`, **no** el mètode `num_rows()`. La revisió ha identificat els tres consumidors necessaris del recorregut: `web/ajax/calcularPreu.php`, `web/inc/buscarAlumnePrisMa.php` i `web/inc/buscarAlumneJornada.php`. Abans del patch, una prova amb doble que imitava el contracte natiu fallava reproduïblement amb `Call to undefined method PreviewSyntheticStatement::num_rows()` a `calcularPreu.php:46`. Aquesta fallada és un **FAIL reproduït**, no una suposició.

**SUPERADA PER la correcció d'aquesta candidata:** substituït únicament `->num_rows()` per `->num_rows` als tres fitxers; `PreviewSyntheticStatement` ja no ofereix el mètode fictici i només exposa `public int $num_rows`, actualitzat en `store_result()`. Afegides proves de jornada vàlida/no elegible i de l'absència del mètode fals. **PASS reexecutat PHP 8.4.24: 31/31 assertions, 4/4 lints** (tres fitxers runtime + test), hash dels quatre blobs verificat amb `git hash-object` local. Els 28 PASS històrics del test anterior queden **SUPERATS PER 31 PASS**, no s'han de sumar. MySQL real, SQL de la BD efectiva i HTTP continuen **NO EXECUTATS**. El canvi de mysqli s'ha fet només als tres consumidors d'UC-020a/020, sense migracions ni alteracions de consultes.


## Comprovació final de paquet, CI i risc residual de rollback — 16/10/2026

- **Manifest versionat:** `sif/config/pay-domain-deployment.json` de main (blob `c1d4e4d2e8cdb4696edaf2f9117a37e2e5d70082`) ja enumera els nou fitxers runtime crítics del recorregut CJ/AP, writer i UC107 comprovats. **PASS estàtic 9/9 presències**, no equival a generar ni instal·lar físicament l'overlay WEB/PAY.
- **CI a `a25c5d82c0d2052c66b6b8250b0de6207ac4c731`:** cinc workflows conclouen `failure`, però tots els jobs tenen `runner_id=0` i `steps=[]`. Classificació: **CI NO EXECUTAT**, cap asserció iniciada, sense inferir FAIL funcional ni PASS.
- **Risc residual transversal al pricing general:** quan `CourseRegistrationDevActivation::pricingFromEnvironment()` és **OFF**, la branca legacy del POST només revalida específicament Alumne PrisMa `TIPUS_DESC=1`; `TIPUS_DESC=0` pot continuar conservant `preuCar/preuDescompte` declarats pel navegador. L'enduriment de #1000 garanteix la revalidació de les peticions explícites CJ (`TIPUS_DESC=2`) però **no converteix el rollback de preus de la resta del checkout en autoritatiu**. És troballa estàtica i dependència del front UC-014/preu WEB, **no un atac MySQL reproduït**. No alterar l'abast dels flags ni forçar tota l'alta ordinària sense decisió/reconciliació amb els altres fronts. Prova futura amb pricing OFF, TIPUS 0 i import manipulat ha de confirmar rebuig abans d'IDPAG/SMTP/INSERT per donar GO global al checkout.

**Conclusió tècnica:** el recorregut explícit Carnet Jove està codificat i provat de manera sintètica en aquesta candidata. El rollback comercial transversal i les proves d'entorn segueixen pendents; no declarar-ne el desplegament ni un GO global.
