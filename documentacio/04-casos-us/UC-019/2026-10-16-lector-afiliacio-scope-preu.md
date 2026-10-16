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
