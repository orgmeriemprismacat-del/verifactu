# UC-019 / UC-019a / UC-019b · Reauditoria de la implementació a main

**Data:** 17/10/2026. **Base de codi:** `main@b34fd91cb226e69cd621e8b52eb0a2aaa853eeb0`, després del merge [#1076](https://github.com/orgmeriemprismacat-del/verifactu/pull/1076) `013171efcc02ba0974211900107cf104375399a1`. Les actualitzacions posteriors a aquest tall d'aquest dossier i del registre de proves són només documentals.

## Veredicte

**UC-019/019a/019b: CODI IMPLEMENTAT I INTEGRAT A MAIN, EN L'ABAST DE DESENVOLUPAMENT (DEV) VIGENT.** En els recorreguts revisats no s'identifica un servei, hook de negoci o consumidor UC019 pendent de codificar. **No confondre amb validació executada ni amb capacitat d'activar PRE/PROD.** L'accés/secretaria nous són DEV-only per decisió expressa; PRE/PROD necessitaran un cutover futur propi, no pas simplement donar per passada una prova.

## Comprovació de les peces reals

| Camí | Evidència de codi en main | Estat de programació |
| --- | --- | --- |
| Alta afiliació ordinària | `web/ajax/enviarInscripcio.php` (`31d3dcfc6195232a8b50dab12d74b49c3f5fec5e`) força preu autoritatiu `TIPUS_DESC=4` i invoca `Uc019AffiliateEnrollmentPriceFreeze::freeze` abans de confirmar UC107 | CONNECTAT |
| Preu afiliat immutable | `web/inc/Uc019AffiliateEnrollmentPriceFreeze.php` (`dc12d24ecb06abf3702cbbe21307bd6a260ae8ac`), `sif/src/Repository/UsocAffiliateDiscountSnapshotReader.php` (`417e70b0f34d7dd4b3565df25a3de4b5fc8fb2ef`); lectura des de quote immutable per matrícula, no catàleg vigent | CONNECTAT |
| Alta finançada | `web/ajax/enviarInscripcioAfiliat.php` (`29e34c923eeec9c5f327b017baaa703c1acf083d`) fixa `ENTITY_FINANCING`, net alumne i quote contractual en la mateixa transacció; lector `UsocApprovedContractQuoteReader` (`fca124a4d3cc273fee32359507bf9a5715176ff8`) | CONNECTAT |
| Secretaria i recuperació | `UsocSecretaryValidationService` → `UsocSecretaryLegacyWriter` (`67194b5ee63187416bc172cad8b4fd7e90a2aa0c`) → journal `COMMITTED` → outbox; `UsocSecretaryPaymentAccessService` (`001335e7ad60f65cc0d47dcd07d4007d7c6704a0`) crea token `usoc2` només amb identitat/estat actual | CONNECTAT, DEV-ONLY |
| Denegació ordinària/AP | `UsocSecretaryDenialOffer` conserva model original, oferta immutable i `VALID_DESC=2 / TIPUS_DESC=0/1`; `UsocDeniedOfferCheckoutProof` (`631b23cd21405b3f99bafd503f5824c96b7edac4`) relliga matrícula+edició+REQUEST_ID SIF `COMMITTED` | CONNECTAT |
| Checkout PAY/SIF | `RedsysCoursePaymentIntentService` (`debecacd26c09614a96fe161a466c3406722da5b`) exigeix les polítiques de preu de denegació 0/1 i conserva bloquejos d'intents, rebuts i DS_ORDER; `PrismaStudentCourseCheckoutService` (`b9d6f71770e36272ddc2b60cf04f6cc3d9fb78b6`) també protegeix callers interns, sense alterar UC020 ordinari | CONNECTAT |
| Selector i consentiment WEB | `mostrar_pagina_pagament_automatic.php`, `JasomNovicePaymentGate.php`, `Uc019DeniedWebOfferGuard.php`, `Uc019DeniedOfferConsentPolicy.php`, `pagina_confirmar_facturacio_automatic.php`; token només accés, confirmació expressa preu/target/REQUEST_ID vinculada al billing nonce | CONNECTAT, DEV-ONLY |
| Potes fiscals | `RedsysUsocInvoiceService` (`e77d1d08562d088d4f3dd1a40d77266234e7f0a0`) i `UsocEntityInvoiceService` (`3540d3c6b6b07a946bd12ee947683355e14cd3d0`), amb import i factura USOC independents i relació de cas financer | CÒDIG PRESENT |

L'esquema necessari per a les noves quotes és **migració preparada en Git**; la seva aplicació no forma part de la reauditoria de codi. Les quotes històriques que no tenen procedència immutable es deixen en revisió, no se'n reconstrueix el descompte amb el catàleg actual.

## Límits que NO rebaixen el codi DEV a parcial

- **QA pendent:** PHP/Node combinats no acreditats al SHA fusionat perquè els runners d'Actions no van executar steps. No s'infereix cap resultat PASS o FAIL de negoci d'aquesta fallada de CI.
- **QA d'entorn pendent:** WEB/SIF MySQL 8, InnoDB, migracions/grants/triggers, concurrència, HTTP, sessió/rol/CSRF/HMAC, missatges a bústia QA, Redsys sandbox/callback, factura/AEAT/PDF/QR i PRE/PROD. Cap test real executat en aquest repàs.
- **Limitació de cutover que SÍ és explícita al codi:** l'API `usoc/manage.php`, `UsocPaymentHandoffToken::context()`, `Uc019DeniedWebOfferGuard::assertDevSifRoute()` i el retorn `pay-dev.prisma.cat` de `UsocSecretaryPaymentAccessService` limiten la via nova a DEV. La decisió `DEC-UC019-SECRETARIA-DEV-2026-10-16-01` no autoritza PRE/PROD. Generalitzar-ho a PRE/PROD requerirà una decisió i una actuació de cutover diferenciada; **no és cert que només faltin proves per habilitar directament producció**.

**Proves ajornades formalment registrades:** [2026-10-17-proves-pendents-postpublicacio.md](../../05-proves-i-evidencies/UC-019/2026-10-17-proves-pendents-postpublicacio.md). No convertir aquest registre de QA en noves tasques d'implementació sense un defecte reproduït.

**Resultat final per a seguiment:** **IMPLEMENTADA + INTEGRADA A MAIN** per l'abast DEV acordat. **PENDENT DE VALIDACIÓ I DESPLEGAMENT** per separat. Les notes històriques prèvies a #1076 que diuen «code parcial» són obsoletes respecte d'aquest tall, no pas evidència d'un nou bloqueig funcional.
