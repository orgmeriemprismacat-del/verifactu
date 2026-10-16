# UC-019 — auditoria del lector de tarifa d'afiliació per curs i edició

**Tall revisat:** 16/10/2026, main SHA **d86dbe48e24dc3156296b071f99cc0354ad4f418**.  
**Lot:** només la lectura de la tarifa USOC ordinària al checkout PAY/SIF. Cap fusió, DDL, flags, migració, FTP, dades reals o SMTP.

## Regles revalidades

Consultats AGENTS.md (blob c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3), registre i protocol de decisions, README dels canals i les decisions **DEC-USOC-JASOM-SALDOS-2026-10-15-01**, **DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01** i **DEC-UC019-DESCOMPTE-CONVENI-2026-10-16-01**.

**UC-019** valida afiliació/decisió USOC sense emetre factura per l'acte de validar. **UC-019a** factura la part de l'alumne d'un curs finançat; **UC-019b** factura la diferència a USOC sense considerar-la cobrada fins al pagament real. Els títols consten a les fitxes històriques de documentacio-pendent-validacio/06-fitxes-funcionals/uc-019.md, uc-019a.md i uc-019b.md, i UML específics de 07-uml-integrat. L'estat d'aquelles fitxes continua **STRUCTURED_DRAFT_NEEDS_CASE_REVIEW**; no es promocionen sense revalidació.

Hi ha dues modalitats diferents amb TIPUS_DESC=4. **AFFILIATE_DISCOUNT**: VALID_DESC=1; l'alumne paga tot el net reduït i USOC no és deutor. **ENTITY_FINANCING**: curs presentat per USOC, quote WEB immutable, preu original − descompte comercial = preu contractual = 10,00 € alumne + resta entitat; dos obligats diferents. Tractament documental/fiscal **PENDENT VALIDACIÓ FISCAL**.

## Defecte de codi reproduït

El lector existent **sif/src/Repository/UsocAffiliateDiscountSnapshotReader.php**, blob de main **b51eb42c4b8e2a8e8a9a288309d3bf29faf97318**, seleccionava descomptes amb ID_PREU, TIPUS=4 i vigència, però sense filtrar **CURS ni MES**. El guard WEB de matrícula, **web/inc/CourseRegistrationPriceGuard.php** blob 20e5d4f3b33f444e6aeefd56aee836d1944d6025, i el selector públic web/ajax/calcularPreu.php ja exigien (CURS='TOTS' o codi o hores) i (MES='TOTS' o edició). El mateix ID_PREU pot estar compartit.

Efectes del bug: un preu amb tarifes diferents per cursos/edicions dona **409 espuri** (dues files d'altres àmbits), mentre que una única tarifa per una altra edició pot superar la comprovació si el seu import coincideix amb A_PAGAR, sense acreditar la correspondència de curs.

**Adaptació selectiva**: el lector PAY obté CURS/MES de la inscripció server-side, HORES/ID_PREU del curs i executa el SELECT amb quatre paràmetres. Preserva la semàntica de WEB i els wildcards legítims TOTS, exigeix una sola fila aplicable i reconcilia preu base/net/A_PAGAR en cèntims. No accepta imports, models, cursos o edicions enviats pel navegador. Si manca curs/edició, no hi ha tarifa elegible, hi ha ambigüitat o hi ha incoherència monetària, llança conflicte **409** sense cap intent, factura, cobrament o escriptura.

**Blobs del lot**: lector adaptat **5f6588fdc4f0ae424a8717c6c13bce82adf16b5c**, test existent adaptat **b3fea787d341701f4f9d7e146faca4468721ab14**, regressió nova **66587bf1b26659f18b4ec4b43935c0a6db3a02e2**. Cap nova migració, flag, privilegi, secret o política comercial.

## Recorregut i dependències

1. **WEB alta**: web/ajax/enviarInscripcio.php distingeix AFFILIATE_DISCOUNT de web/ajax/enviarInscripcioAfiliat.php (ENTITY_FINANCING). #900/#938/#985 estan integrades. El writer finançat usa web/inc/UsocFinancingTariff.php i una quote de WEB que necessita configuració física i dades contractuals reals no acreditades.
2. **Secretaria**: intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php a main (blob 453bae55207bd2e7ab85b289fb27131342102afc) retorna **503 incondicional abans de sessió/includes/SQL**. El journal intern de #818 no converteix la ruta en operativa. **#1004** és el front successor de #987 per cua, autorització, CAS, comunicació i accés al pagament; **#906/#907** han de ser reconciliades amb ell. No reactivar GET/SMTP/escriptures fiscals antigues.
3. **PAY lectura**: sif/src/Repository/LegacyCourseSnapshotRepository.php (blob faaace012a7b89fd6a694b4f941f38a01ba13a09) llegeix inscripció/curs, model explícit amb UsocWebEnrollmentClassificationReader (blob 150bf002d5f264a6754cd6b6b96982a6196a32d5) i crida aquest lector només per AFFILIATE_DISCOUNT. ENTITY_FINANCING utilitza UsocApprovedContractQuoteReader (blob fca124a4d3cc273fee32359507bf9a5715176ff8).
4. **Validació de model i import**: UsocCheckoutModelPolicy (blob 1153070a171c8c63399a32c2050477e7cddd6ac0) rebutja model absent/ambigu, exigeix afiliació aprovada i base − descompte = net; no genera deute USOC per una afiliació.
5. **Intenció/factura**: sif/public/api/redsys/course-intent.php, worker Redsys, RedsysUsocInvoiceService, UsocEntityInvoiceService, InvoiceService i cua documental/AEAT són etapes separades. Cap E2E d'aquestes fases s'atribueix al canvi present.
6. **Recuperació**: una tarifa incorrecta es resol a WEB i es revalida, mai amb un fallback al POST. Quan ja hi ha DS_ORDER, pagament o factura, reintentar requereix conciliar les obligacions existents, no crear-ne altres. La caducitat/revocació posterior d'una quote finançada exigeix revisió de l'obligació d'entitat, no esborrat automàtic.

## Comparació selectiva main / codi-drive / original

| Peça | Estat al tall | Comentari |
| --- | --- | --- |
| UsocAffiliateDiscountSnapshotReader.php | **Adaptat en aquesta branca** | SQL alineat amb WEB, blob 5f6588f |
| Runners d'afiliació (existent + nou) | **Adaptat / afegit** | Cobertura específica de curs, edició, hores, TOTS, 409 |
| web/inc/CourseRegistrationPriceGuard.php; web/ajax/calcularPreu.php | **Ja consolidats** | Contracte d'abast WEB reutilitzat |
| web/ajax/enviarInscripcio.php; enviarInscripcioAfiliat.php; UsocFinancingTariff.php | **Ja consolidats en main; entorn pendent** | #900/#985; no restaurar GET/anticipi-preu-usoc com a preu contractual |
| sif/src/Repository/LegacyCourseSnapshotRepository.php i lectors WEB USOC | **Ja consolidats** | #938 merged; cap reimport antic |
| intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php | **Bloqueig canònic legítim; promoció en #1004** | Main 453bae vs codi-drive a8ff0d, diferents intencionadament |
| intranet/alumnes-validar-descomptes.php, LegacyDiscountValidationLookup.php | **Pendents de promoció/reconciliació** | Absents a main; #1004/#907 tenen les peces candidates |
| intranet/js/alumnes-validar-descomptes.js, SifInternalUsocClient.php | **Ja existeixen, canvis de branca per reconciliar** | #906 i #1004; no dues implementacions competidores |
| sif/src/Service/UsocEntityInvoiceService.php, UsocFinancingCaseRepository.php | **En front aliè** | #867 / UC-013 |
| sif/src/Service/UsocIntentSnapshotValidator.php | **En front aliè** | #991, guard d'identificadors |
| sif/public/api/redsys/intents/create.php | **En front aliè** | #968, canal genèric |
| original/ i fitxes/UML històrics | **Preservats, no promocionats en bloc** | Referència d'origen, no target de desplegament |

Per a l'alta de finançament s'han contrastat original/web/ajax/enviarInscripcioAfiliat.php **8e01366e0273b30bb4fef06aa79023970711562a**, codi-drive/web-actual/ajax/enviarInscripcioAfiliat.php **73ea0d64f81a03718d6f49a9b5b7feeac8361fc4** i main **29e34c923eeec9c5f327b017baaa703c1acf083d**. La diferència és esperable per la migració de fronteres i no prova un defecte per si mateixa.

**SUPERADA PER aquest tall pel que fa a l'estat d'integració:** la frase històrica que #900/#938/#985 són només branques en 2026-10-16-reauditoria-operativitat-no-go.md i altres snapshots anteriors. Es preserven els documents i les proves amb la data/SHA original. **No** se superen els bloquejos d'entorn/funcionalitat/fiscalitat. Les notes que modifica #991 no es trepitgen.

## Evidència local

PHP CLI **8.4.24**, arbre parcial amb les fonts rellegides i **blobs Git idèntics**: autoload 90a706911186688d3f4e81cdcd3ef137dddadbd8; DecimalAmount 1cc97a4125df109da1f73664fc5b4e9bc3f22dd9; SifException 666b776e462322f5112b52908a178e026cc979; UsocCheckoutModelPolicy 1153070a171c8c63399a32c2050477e7cddd6ac0; lector i dos runners segons el paràgraf anterior.

- **FAIL previ reproduït** amb el lector de main i el runner de scope: dues tarifes d'àmbit diferent apareixien juntes i el test acabava amb excepció no esperada (exit 255).
- **PASS després de corregir**: php sif/tests/run-uc019-affiliate-tariff-scope-pure.php → **12 PASS / 0 FAIL**.
- **PASS runner natiu adaptat**: php sif/tests/run-uc019-affiliate-discount-pure.php → **15 PASS / 0 FAIL**.
- **PASS sintaxi**: php -l dels 3 PHP canviats/afegits → **3 PASS**.

Els runners fan servir **PDO simulat** i validació dels predicats/arguments SQL, no un servidor SQL. No inferir execució MySQL ni un backend HTTP operatiu.

**NO EXECUTAT / expressament diferit al final del desenvolupament:** MySQL 8/InnoDB i dues sessions, migracions i grants, verificació de tarifes reals, HTTP/session/rol/CSRF/HMAC, SMTP, Redsys sandbox, callback/worker, PDF/QR/AEAT, CI i E2E WEB/PAY/INTRA de DEV/PRE/PROD.

## Pendents de la UC global

- **#1004**, successor de #987: completar i reconciliar secretaria/correus/accés al checkout, no retirar 503 abans de validar totes les dependències. Contrastar deltes residuals de **#906/#907**.
- **#991**: identitat exacta d'snapshots, independent d'aquest canvi; **#708**: terms i afiliació històriques encara per mapar.
- **#867/UC-013/UC-019b**: dues potes amb UUID real de factura alumne, receptor/quantia idempotents, quote revocada després de cobrar, conciliació i cobrament real d'entitat.
- **#963/#996/#1004**: denegació final, oferta ordinària/AP i documentació pendent coherents; un VALID_DESC=2 no és aprovació USOC.
- **#968**: guard de l'API genèrica; **#902**: notificacions suplementàries PACK/REGAL, no validació d'afiliació.
- Abans de cap activació: comparar amb la BD les migracions 2026_10_15_usoc_payment_model.sql, 2026_10_16_usoc_enrollment_contract_quote.sql i 2026_10_16_usoc_financing_discount_tariff.sql; verificar InnoDB, usuaris/grants i tarifes reals. No editar dades ni aplicar DDL automàticament. Comprovar la vigència/abast CURS/MES de les tarifes d'afiliació històriques.
- Validació del conveni i el tractament fiscal de les dues factures separada de la integració de codi.

**Estat del lot:** DOCUMENTAT + IMPLEMENTAT **en branca**, PROVAT localment amb dobles, NO integrat, NO verificat al hosting, NO desplegat. **UC-019 global: PARCIAL / NO-GO**, fins consolidar els fronts i les proves posteriors.

## Addenda de CI al HEAD publicat (16/10/2026)

GitHub Actions per al HEAD **9bdb223fb34e762b267e3e7ae5ac58d3114f45d1**: **9 workflows en estat completed/failure**, inclosos SIF PHP MySQL, SIF checks i UC-111. Mostra consultada: runs **38915476846** / job **117021708888**, **38915476932** / job **117021708800**, **38915476899** / job **117021708713**. Tots tres jobs retornen **steps=[]**; la descàrrega de logs dels tres retorna **404 BlobNotFound**. Per tant, **CI FAIL / execució funcional no acreditada** en aquesta mostra: no es pot afirmar que s'hagin executat ni que fallin assercions del lector. Els PASS locals 12+15 i lint 3 del lot són una evidència separada. No s'ha reintentat cap workflow ni modificat la configuració de CI.


## Continuació de codi del 17/10/2026 — identificadors, tarifes i manifest de release

**Bases pin:** lot original `main@d86dbe48e24dc3156296b071f99cc0354ad4f418`; revalidació actual `main@62939a416fcce1029a1275879a18b01fcc55bc5b`. No confondre conclusions de l'un amb l'altre: `main` ha avançat mentre es publicaven proves. El manifest actual es consulta per SHA abans de cada GO de codi.

### Codi executable corregit en la mateixa #1025

- `sif/src/Repository/UsocAffiliateDiscountSnapshotReader.php` ara també comprova TIPUS_DESC/VALID_DESC com enters decimals canònics i ID_PREU **abans de cap cast a int**. Rebutja 409 valors `42text`, `42.0`, `4.2e1`, floats, booleans, zero o cadenes superiors a `PHP_INT_MAX`; `00042` és equivalent al 42 legítim, no una col·lisió amb una altra tarifa. Preserva la consulta SELECT-only d'àmbit curs/hores/edició i cèntims exactes. **Blob definitiu:** `ff533d51b42e03d02fe49dbe7757116f666071b1`.
- Runner ampliat `sif/tests/run-uc019-affiliate-tariff-scope-pure.php` blob `7fc8454b6944b67034eb17cabf27f2e57b28e022`: **32 PASS / 0 FAIL** amb PDO simulat, inclosos un màxim representable vàlid i el literal superior que abans podia saturar-se. El runner ordinari `run-uc019-affiliate-discount-pure.php` blob `b3fea787d341701f4f9d7e146faca4468721ab14`: **15 PASS / 0 FAIL**. `php -l` dels PHP canviats: PASS. Regressió anterior reproduïda com a FAIL esperat amb el lector antic, no com a FAIL del HEAD.

### Auditoria de dependències de release sense modificar el front propietari

- `sif/scripts/preflight-uc019-code-release.cjs`, blob `2ef0db07f3da2dac8fb5779d785d3b192cc336e9`, comprova amb lectura de fonts i manifest la presència del nucli PAY/WEB de l'UC-019, diferencia `MISSING_SOURCE`, `MISSING_MANIFEST` i `NOT_IN_MAIN`, i té `--strict`, `--root` i comprovació separada `--require-secretary`. No genera paquets, no envia xarxa, no obre BD i sempre declara `operational_go=false`.
- `sif/tests/uc019-code-release-preflight.test.cjs`, blob `84376abc4bc457f48acde5949c7a39c9e5d40056`: **16 PASS / 0 FAIL** amb manifest sintètic efímer. `node --check` de tots dos fitxers PASS. És prova de l'inspector, **no** un build real ni preflight físic de PAY.
- **Canvi concurrent que supera parcialment la primera detecció:** al manifest de `main@89859625f94629c56d83649cf7c62358a962f22d`, encara faltaven quatre fonts SIF ja integrades (UsocAffiliateDiscountSnapshotReader, UsocApprovedContractQuoteReader, UsocWebEnrollmentClassificationReader i UsocFundedCourseAmounts). Al manifest posterior de `main@62939a416fcce1029a1275879a18b01fcc55bc5b` ja consten declarades: **resolt en aquest front concurrent, no atribuït a #1025**.
- **Defecte que continua confirmat al segon tall:** `web/inc/UsocFinancingTariff.php` és utilitzat per `web/ajax/enviarInscripcioAfiliat.php` però no consta ni a `webFiles` ni a `webRuntimeFiles` del manifest PAY/WEB. `build-pay-dev-overlay.cjs` copia només les rutes declarades. Això impedeix considerar complet el paquet del recorregut de finançament, encara que el PHP font existeixi. **Propietat: #976/#967**, que ja treballen el manifest; no crear una edició competidora en aquest lot. La prova nova detecta l'absència i indica el path exacte.
- Les classes de secretaria de **#1004 encara no són a main**; l'inspector les tracta com a dependències *staged* i no les presenta com a instal·lades. En habilitar el cutover cal reconciliar els seus `sif/src/Service/UsocSecretary*`, CLI, INTRA i el manifest sense copiar-los a cegues.

### Defecte dependent del writer WEB aliè: tarifa mutable vs preu original congelat

El lector ordinari compara `A_PAGAR` amb la tarifa **vigent en el moment del checkout**. No hi ha prova d'un snapshot immutable del descompte d'afiliació ordinària creat durant l'alta (el snapshot WEB `course_enrollment_pricing_snapshot` és per promocions `UNIQUE/MEETING`, i el quote `usoc_enrollment_contract_quote` és per `ENTITY_FINANCING`). Si `preu.IMPORT` canvia de 100,00 a 120,00 mentre `descomptes.PREU` roman 80,00 després d'inscriure's l'alumne, es podria construir un descompte de **40,00** en lloc dels **20,00** de l'oferta original. Si només varia el net, el lector retorna 409, però no resol la procedència contractual. **No inventar origen ni retroactuar en factures.** Cal acordar persistència de la tarifa validada en alta, associació exacta ID_INSC/IDPAG, vigència i relectura PAY SELECT-only. `web/ajax/enviarInscripcio.php` i `LegacyCourseSnapshotRepository.php` són compartits amb **#978** i altres fronts (#973/#1000); no duplicar un writer competidor. Documentar i provar la congelació amb el front propietari.

### Proves / límits / titularitat

**Executat i acreditat en local:** PHP 8.4.24, 32 + 15 = **47 PASS / 0 FAIL** amb PDO simulat, lints PHP; Node v22.16.0, 16 PASS i sintaxi. Les fonts executades s'han contrastat amb els blobs publicats. **Revisió estàtica:** manifest SIF/WEB del SHA indicat, llistat de dependències i comparació de propietat de PR.

**NO EXECUTAT**: MySQL 8/InnoDB, dues sessions, real SQL, expedient FEUSOC, HTTP/sessió/rol/CSRF/HMAC, Redsys, SMTP, PDF/QR/AEAT, transferència de fitxers, CLI real de build WEB/PAY, entorn DEV/PRE/PROD i E2E. CI anterior fallida amb `steps=[]`, no és PASS. Manté ajornament explícit d'aquestes verificacions fins al final del desenvolupament. Cap merge/FTP/DDL/dada/flag.

**Altres propietaris:** #1004 secretaria+denegació+notificacions; #1033 hash/UUID factura alumne; #1036 constructor/worker monetari; #991 validador snapshot; #867 entitat; #906/#907 antics; #963/#996 alternatives; #968 API genèrica; #708 mapatge fonts #143. **#902 ja està merged**, però el seu SMTP PACK/REGAL no acredita correu FEUSOC/secretaria. La PR #1025 no modifica cap fitxer de cap d'aquests fronts. Les afirmacions d'aquesta addenda SUPEREN les fotografies històriques sobre `main`, no reescriuen decisions fiscals ni proven una UC completa.

**RESULTAT:** el lector ordinari i l'inspector de release estan IMPLEMENTATS EN BRANCA i PROVATS LOCALMENT dins l'abast. **UC-019 / 019a / 019b globals continuen PARCIAL / NO-GO** mentre els fronts propietaris no siguin reconciliats, integrats i comprovats.

## Diagnosi WEB afegida el 17/10/2026 — execució ajornada

La PR incorpora `web/database/diagnostics/UC019_AFFILIATE_TARIFF_READ_ONLY.sql` (blob `c026eecf5a3a6e9446b75467a533d304167d4820`). És **només lectura**, sense cap `INSERT`, `UPDATE`, `DELETE`, DDL, locks ni dades personals identificatives: retorna `ID_INSC`, `IDPAG`, comptadors i motiu tipificat. Mostra acotada de les **500 matrícules d'afiliació USOC ordinària més recents** que consten validades (`TIPUS_DESC=4`, `VALID_DESC=1`, `USOC_PAYMENT_MODEL=AFFILIATE_DISCOUNT`). Per tant, és una mostra, no un inventari exhaustiu de totes les altes.

Contrasta `IDPAG` unívoc, fila del curs/edició única, tarifa de tipus 4 en `preu`/`descomptes` activa i acotada per CURS/HORES/MES/TOTS, unicitat de tarifa i coherència del net amb `A_PAGAR`. Les sortides són `SHARED_IDPAG_REVIEW`, `COURSE_SCOPE_REVIEW`, `MISSING_TARIFF_REVIEW`, `AMBIGUOUS_TARIFF_REVIEW` o `CURRENT_PRICE_MISMATCH_REVIEW`. Els imports original i descompte **no** es poden certificar històricament des de la tarifa viva; aquesta consulta no ho pretén ni modifica cap registre.

**Proves realment executades:** `python -m unittest web.tests.uc019_affiliate_tariff_diagnostic_sqlite_test -v`, runner blob `b6525f30483408cc87e72963e11b1e72af361dfe`: **3 tests PASS / 0 FAIL**. Durant el primer intent, una fixture `TOTS` provocava ambigüitat legítima per a altres cursos; s'ha corregit l'escenari sintètic perquè la segona tarifa només s'apliqui a les hores de DELTA. El SQL final, blob `c026eec...`, i el test final, blob `b6525...`, coincideixen byte a byte amb GitHub. Aquesta execució **és SQLite sintètic**, no MySQL 8: no verifica tipus DECIMAL, plans d'execució, índexs reals, zona horària, PDO, privilegis ni concurrència. Executar la consulta contra WEB real queda ajornat a les proves d'entorn i requereix autorització. La fixture SQLite utilitza `CREATE TABLE` només en una base efímera de memòria; el fitxer SQL entregat és exclusivament SELECT.

**Total d'aquesta continuació, proves locals:** 47 PHP + 16 Node + 3 Python/SQLite = **66 PASS / 0 FAIL** en els respectius arnesos, separats de CI/entorn. El resultat global de l'UC segueix **PARCIAL / NO-GO**.

## Increment UC-019b · lectura exacta i deute de les dues potes (17/10/2026)

**Abast:** sif/src/Repository/LegacyUsocSnapshotRepository.php. Cap PR activa relacionada (#1004, #991, #867, #1033, #1036, #978, #968) toca aquest fitxer en la comparació de propietat. No es modifica cap servei fiscal d'aquests fronts.

**SHA font main:** 1db9196cfda9db7de92c31abed413ac4a6d7f80b. **Blob corregit:** b0d3049a9284b437aacdb80701d311de22f30358.

### Correccions efectives

1. El requiredInt() antic acceptava is_numeric i cast a int, i per tant podia acceptar 4.0, 1e0 o saturar un ID fora de rang a PHP_INT_MAX. Ara només reconeix enters PHP o literals decimals de dígits purs dins de rang, sense floats, exponents o prefixos; conserva els enters representables i normalitza zeros inicials.
2. Contrasta literalment ID_INSC i IDPAG de la fila WEB amb el que s'ha demanat abans de normalitzar, classificar o llegir la quote. Un mismatch retorna 409 i les representacions malformades es rebutgen amb 422.
3. El SELECT individual exclou TIPUS_INSC=T i qualsevol altra inscripció que comparteixi IDPAG. És coherent amb el lector CURS canònic i rebutja TALLER, altres tipus o identificadors de pagament ambiguos.
4. Exigeix que A_PAGAR WEB coincideixi en cèntims exactes amb l'import de la pota alumne congelada, abans de llegir usoc_enrollment_contract_quote. Si el WEB passa de 10,00 a 11,00 o aporta una quantitat malformada, no habilita la factura de l'entitat. La incidència requereix conciliació; no esborra automàticament un deute ni modifica una factura històrica.

Preserva el model contractual: preu base - descompte real = 10 EUR alumne + resta USOC. Dades fiscals, UUID de factura alumne, verificació del receptor USOC, data de revocació de quote i reintents continuen en #867/#1033/#1036. Quotes revocades o caducades després de cobrar l'alumne no anul·len el deute automàticament i requereixen recuperació documentada.

### Execucions reals locals d'aquest increment

- sif/tests/run-uc019-entity-legacy-identity-pure.php: 33 PASS / 0 FAIL. Blob 170215400d3a7fe072cfa0ba61dd819283ae694a. Crida la classe real del lector, el classificador i el lector de cotització reals, amb PDO simulat.
- sif/tests/Unit/LegacyUsocSnapshotRepositoryTest.php: 11 mètodes PASS / 0 FAIL via sif/tests/run-uc019-entity-unit-no-db.php. Blobs 28dff10d1ce36b73912d762ad845304bdb880c58 i 5a05e04cdc9c09af92f1cc2e21f0ca4da5dd30ba. La unitat històrica que exigia només dues consultes i imports 75+25 ha estat revalidada al circuit de quatre SELECTs + quote immutable 10+70; no s'ha eliminat cobertura essencial.
- sif/tests/uc019_entity_legacy_sql_scope_test.py: 4 tests SQLite en memòria PASS / 0 FAIL. Blob 769cba76f3eedaa24be7413c53b418882e36515c. Extreu el SELECT literal del PHP i prova exclusió TALLER, IDPAG compartit, matrícula inactiva i coincidència de fila, sense duplicar SQL en un fixture.
- PHP CLI 8.4.24: lint del lector PHP i runners PHP PASS. SHA locals amb git hash-object iguals als blobs publicats. Autoload, SifException, DecimalAmount, lector WEB de classificació, lector quote, càlcul USOC i Assert rellegits amb hashes exactes.

**Increment 48 comprovacions locals PASS / 0 FAIL (33+11+4).** PDO simulat i SQLite no són MySQL 8 ni E2E. No executats els locks reals, dues sessions, HTTP/sessió/CSRF/HMAC, Redsys, factures, PDF/QR/AEAT, SMTP, PRE/PROD i CI del HEAD actual. Les proves d'entorn expressament ajornades no s'han avançat.

**Estat:** implementat, provat localment i documentat EN BRANCA, no integrat ni desplegat. No merge/DDL/dades reals/FTP/flags/SMTP. UC-019 i les seves potes globals encara PARCIAL / NO-GO, condicionades als fronts independents.

### Addenda de l'últim tall UC-019b (17/10/2026) · curs/edició unívocs

**SUPERADA PARCIALMENT** la fotografia precedent amb el blob b0d3049a i 11 tests de classe: després de revalidar la procedència del curs, el lector també ha deixat d'acceptar la primera fila arbitrària del SELECT de curs. La consulta ara limita a dues files i requereix exactament una fila per ANY/MES/CURS abans de consultar la quote de l'entitat. Si no hi ha curs o hi ha dues edicions idèntiques amb diferents ID_PREU, retorna 409 i no genera una obligació fiscal. No altera cap preu, factura ni fila WEB.

**Blobs definitius:** sif/src/Repository/LegacyUsocSnapshotRepository.php = 7e058715e51d906c167b0fc857682fa010aca23d; sif/tests/Unit/LegacyUsocSnapshotRepositoryTest.php = b00291c67196094cae63d25cf16f857336fdae22; sif/tests/run-uc019-entity-unit-no-db.php = 86ccbcb6cd40858dcf4be83544dc1136f5ada5d7.

**Regressions locals finals executades sobre aquests blobs exactes:** runner de lectura USOC 33 PASS; runner de classe amb nova prova de 0 o 2 files CURS 12 PASS; SQL extret del PHP sobre SQLite sintètic 4 PASS, total **49 PASS / 0 FAIL** en aquest increment; tres PHP lint PASS. Els runners poden utilitzar PDO simulat i no inclouen MySQL real ni prova de dues sessions. Els resultats històrics de 66 comprovacions del lector d'afiliació i diagnosi publicats anteriorment es mantenen com a evidència separada; no es sumen com a tests executats en aquesta verificació.

**NO EXECUTAT**: servidor WEB/PAY, E2E, base MySQL/InnoDB, bloqueig real, verificació fiscal, SMTP i Redsys. **Implementat en draft, no integrat ni desplegat.** Qualsevol expedient amb curs ambigu necessita revisió de dades, no correcció automàtica.

