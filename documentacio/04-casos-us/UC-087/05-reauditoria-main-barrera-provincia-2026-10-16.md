# UC-087 · Reauditoria independent de `main` i barrera de província fiscal

**Data:** 2026-10-16. **Abast:** exclusivament UC-087 i punts de contracte amb UC-128, UC-069/UC-004 i rectificatives UC-005, sense intervenir en els fitxers propietat d'altres PR.

**Tall canònic consultat:** `main@d86dbe48e24dc3156296b071f99cc0354ad4f418`. La candidata **#942** es revisa inicialment a `3efe6c6c818bf03a00428f8ae2dc18f7f4365bf3`; base comuna `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`, divergida de main (60 commits ahead, 359 behind en el tall inicial). Aquesta continuació s'ha escrit **dins la mateixa #942**, no a main. Sense merge/rebase/deploy/FTP/DDL/flags.

## Regla i decisió

Llegits `AGENTS.md`, `README.md`, `documentacio/README.md`, `sif/README.md`, `registre-decisions.md` i `PROTOCOL-DECISIONS-2026-10-11.md`. La decisió de la responsable sobre camps del receptor i país ES per defecte es registra a `DEC-UC087-DADES-FACTURACIO-2026-10-16-01`, **només en #942**; no se li atribueix integració al registre de decisions de main.

Es manté la distinció **país de domicili ≠ país/tipus del document ≠ subjecte fiscal ≠ pagador**. Un resident a FR amb NIF espanyol expressament identificat no és automàticament IDOtro. La representació tècnica IDOtro 02–06 no equival a admissibilitat fiscal internacional: `SIF_UC087_IDOTRO_ISSUANCE_ENABLED` continua **OFF per defecte**, sense activació. Tipus 07, comprovació substancial NIF/NIE/CIF, matriu de documents per jurisdicció i recepció multi-receptor requereixen validació/decisió externa; no es creen regles fiscals implícites.

**Nova barrera compatible amb UC-128:** per a factura completa amb domicili fiscal `ES`, `billing.province` ha de ser una cadena UTF-8 amb un caràcter no blanc abans de congelar el snapshot fiscal. Rebutja camp absent, null, cadena buida, només blancs ASCII/Unicode i UTF-8 invàlid. No inventa província per a país no-ES, ni imposa la regla nova a F2. És una comprovació de presència/representació d'una dada **ja acordada**, no un normalitzador postal avançat ni una nova exigència universal per a altres països.

## Recorregut real i dependències

1. WEB/PAY, en la candidata propietària **#945**: formularis CURS/GRUP/PACK/REGAL, confirmació, sessió/nonce, `id_type/id_country`, dades del receptor i preflight contra la política SIF abans d'intenció Redsys.
2. API signada PAY→SIF; `CourseBillingConfirmationPolicy` i `RedsysCoursePaymentIntentService` contrasten la confirmació amb l'operació i congelen la identitat. El consumidor i la prova E2E coordinada continuen a #945/#852, no dins d'aquest delta.
3. Emissió SIF: `InvoicePayloadValidator` valida document/tipus i el gate; `InvoiceRepository` invoca `FiscalSnapshotFactory::freeze` i `RegistrationSnapshot::invoice` a la transacció. El delta actual tanca en `freeze` el forat de província ES de les **entrades directes que no hagin passat per un confirmador WEB**.
4. `FiscalMapper` genera `Destinatarios.IDDestinatario.NIF` o `IDOtro` i `RecordFactory/XmlCodec` valida XML contra XSD; la factura, línies, `factura_registres`, cadena i `fiscal_queue` són del writer SIF integrat, no d'una còpia legacy. Documents PDF/QR, outbox i notificacions són consumidors posteriors: no constitueixen validació prèvia de la identitat.
5. Rectificació UC-005: la PR propietària **#880** recupera classificació del registre original i conserva l'original immutable. Després d'emissió, derivar UC-074/UC-093; no UPDATE, nou DS_ORDER fictici o refund inventat. Si hi ha cobrament efectiu previ i error fiscal, cal reconciliar-lo per separat.

**Errors i recuperació:** 422 per dada absent/invàlida, 409 per IDOtro amb gate OFF o incompatibilitat de perfil congelat; el formulari pot demanar correcció i una nova confirmació. No mutar intents/rebuts congelats en reintents. MySQL/HTTP/Redsys/SMTP/AEAT reals no s'han verificat en aquest lot.

## Comparació fitxer a fitxer i propietat

| Ruta o grup | Classificació en el tall | Evidència i acció |
|---|---|---|
| `sif/src/Repository/InvoiceRepository.php`, `sif/src/Service/InvoiceService.php`, `sif/src/Aeat/XmlCodec.php` | Ja consolidat a main com a infraestructura, no UC-087 completa | Conservar transacció, snapshots, decimals, hash/XSD i cua; cap edició |
| `sif/src/Aeat/FiscalMapper.php` | Adaptat a #942; pendent de promoció | Respecta mapper modern/precisió de main (#835 fusionada), afegeix NIF/IDOtro sense reintroduir l'antic |
| `sif/src/Service/InvoicePayloadValidator.php` i `sif/src/Aeat/RegistrationSnapshot.php` | Adaptats a #942; pendents de promoció | Revalidació del receptor i gate a frontera d'emissió/registre |
| `sif/src/Aeat/FiscalSnapshotFactory.php` | Adaptat de nou a #942 | **Correcció publicada**: província ES no buida abans de congelar; exceptions F2/no-ES respectades |
| `sif/src/Service/FiscalRecipientIdentificationBoundary.php`, `sif/src/Aeat/AeatRecipientCountryCatalog.php` | Nous a #942; absents a main | Catalogació CountryType2 XSD, document classificat, bloqueig de l'IDOtro no autoritzat |
| `web/inc/CourseBillingConfirmation.php`, formularis, `sif/src/Service/CourseBillingConfirmationPolicy.php` | Pendents de promoció per #945, NO duplicar | Captura, comprovació Unicode, preflight i transmissió són propietat de #945 |
| `intranet/ajax/alumnes/sifFacturaAbansPagar.php`, serveis/clients UC004 | Ja adaptat parcialment a main; evolució a #944/#852 | Receptor explícit/confirmació d'operador, variant estrangera pendent de comprovar |
| `sif/src/Service/ManualRectificationPayloadBuilder.php`, proxy | Pendents de promoció per #880 | Identificació immutable de l'original i rectificació, no duplicats |
| `sif/src/Service/SharedCheckoutFiscalRecipientPreflightGuard.php` / PACK | Ja existeix el límit single-recipient; extensió #856 | Clau històrica `NIF:` no acredita per si sola compatibilitat IDOtro/multi-receptor |
| `codi-drive/pay-prisma-cat-canvis-verifactu/SifRedsysCourseIntentClient.php` | Substituït en la capa canònica | Blob origen `81b6a19ce97c2f03a161fc4fe894abb2c1cc044b`; `web/SifRedsysCourseIntentClient.php` main `5d448ab6b97cc2a29b5bbb4fba683176072099b6`, amb HMAC/URL i contracte de confirmació moderns; NO copiar literalment |
| `codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php` | Adaptat/selectiu al WEB canònic | Origen blob `a3a5620864a31368edae63c0cd378f57c8ea87aa`; main `361cfe89ca969c24c8742a84da45db31609c5d6e`; evolució de formularis a #945 |
| `codi-drive/intranet-actual/ajax/alumnes/sifFacturaAbansPagar.php` | Substituït/adaptat al canònic | Origen `11bd88665214e41d3aa16d03608e12311fe7c60c`; main `e68b876180456466fe96e76fa7bbcd866f3477d6` amb nou validador d'IDs; evolució a #944 |
| `original/web/PagamentCursAutomatic.php`, `original/web/pagina_efectuar_pagament_automatic.php` | Històric, no promocionable | Blobs `8d3191940ecbd5f4c3b271fe8ef713ef38caa15c` i `8f3487a2ecd45ba5852d6b84c693a486262fbbd0`; no restaurar vies fiscals antigues |
| `billing_profile_history` i variants fiscals d'operador | Pendent de determinar en el circuit de dades efectiu | No suposar writer ni desplegament per tenir la taula/fitxa; #944/#852 dependents |

## Fitxers realment canviats en aquest lot

- `sif/src/Aeat/FiscalSnapshotFactory.php`: commit funcional `a6a56843328bf14e9428a9dfc7b4c406bfc147de` i normalització de regex `3f86f0227b6fe6a54bac66dd32a009fdd1ea55d0`, blob **final** `415e004e117cb6f8b11d12f1856e2ab2478d0f41`.
- `sif/tests/run-uc087-issuance-boundaries-no-db.php`: commit `727c87f1be897980300f55401c7acced2a993a39`, seguit de correcció de literals Unicode a `604b49dc4afefbbf7479ad18f1e8c65341757b2f`, blob final `e421878454273c343dafada494ca6b72645c5b60`.
- Aquest dossier i el README de UC-087, només a #942.

## Proves i límits d'evidència

**PASS real, limitat:** PHP CLI 8.4.24 en prova de l'expressió `preg_match('/\\S/u', value)`: 7/7 valors sintètics (Barcelona, buit, blanc ASCII, NBSP, espai em, NBSP estret i UTF-8 invàlid) produeixen la distinció prevista. Aquesta és una **prova de la regla**, no una execució del runner real. El runner nou exercita també F2, FR sense província i el `FiscalSnapshotFactory` real, però **NO EXECUTAT** localment en aquest lot: checkout PHP de GitHub no disponible per al contenidor, `mbstring` i `DOM` no instal·lats; no atribuir PASS artificial. `php -l` dels fitxers exactes, XML/XSD del nou HEAD, suite completa, PDO/MySQL, HTTP real, Redsys, AEAT, PDF/QR, SMTP, DEV/PRE/PROD: **NO EXECUTAT**.

**Evidència executada d'aquest lot:** [7/7 regressions d'expressió PHP i límits](../../05-proves-i-evidencies/UC-087/2026-10-16-main-provincia-regex-7-pass.json), que no substitueix cap runner de classes.

**Evidències anteriors a aquest canvi, només del HEAD històric de les PR:** #942 115 casos focals + 6 regressions locals, #945 180 PHP/104 render i #880 12+111 locals en els seus respectius entorns; cap d'aquests recomptes és PASS del nou delta. El workflow de #942 anterior va fallar sense passos (`steps=[]`), per tant no provar execució remota. Cal consultar la CI **del HEAD nou** i el resultat amb passes abans de cap GO.

**Estat:** implementació additiva a #942 amb cobertura executable preparada, **pendent reconciliació amb main** i proves. Per internacional continua **PENDENT VALIDACIÓ FISCAL · NO-GO**, flag OFF i sense actuació en entorn.

## Documents i antecedents

Vigents com a seqüència de revisió: [00 auditoria](00-auditoria-frontera-receptor-estranger-2026-10-16.md) → [01 contracte](01-contracte-identificacio-nif-idotro-2026-10-16.md) → [02 barreres](02-reauditoria-barreres-reals-2026-10-16.md) → [03 XML/F2](03-correccions-xml-f2-i-regressions-2026-10-16.md) → [04 connexió](04-connexion-captura-i-identitat-immutable-2026-10-16.md) → **05 present reauditoria**. Els límits antics sobre captura pendent es consideren **SUPERATS PARCIALMENT per 04** i els límits sobre província en les entrades SIF directes **SUPERATS PARCIALMENT per 05**; no es destrueixen documents ni fitxes històriques de `documentacio-pendent-validacio/`.

**PR dependents:** [#942](https://github.com/orgmeriemprismacat-del/verifactu/pull/942), [#945](https://github.com/orgmeriemprismacat-del/verifactu/pull/945), [#944](https://github.com/orgmeriemprismacat-del/verifactu/pull/944), [#880](https://github.com/orgmeriemprismacat-del/verifactu/pull/880), [#852](https://github.com/orgmeriemprismacat-del/verifactu/pull/852), [#856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856).
