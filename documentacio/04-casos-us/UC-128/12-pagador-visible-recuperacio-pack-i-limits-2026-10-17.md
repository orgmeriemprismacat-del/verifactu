# UC-128 · Pagador declarat visible i límit del confirmador PACK (17/10/2026)

> **Darrer increment de codi de #945. SUPERADA PARCIALMENT** la conclusió dels dossiers [10](10-revalidacio-formularis-tipus-i-integracio-2026-10-17.md) i [11](11-paritat-presencia-unicode-operador-pay-sif-2026-10-17.md) segons la qual la validació Unicode mínima només s'aplicava als camps del receptor. La política del receptor no es modifica: aquest increment fa el nom del **pagador declarat** realment present. Es conserven els documents i les proves dels SHAs anteriors.

## Regla vigent i propietaris

- Main contrastat abans del lot: `04f2d65dadc08b91f0449bb32157fe5e251b5dd2`. Codi propi dins de la PR [#945](https://github.com/orgmeriemprismacat-del/verifactu/pull/945), **DRAFT, no fusionada, amb conflictes**.
- La font d'autoritat fiscal segueix DEC-GOV-2026-10-11-01 i DEC-PAY-BILLING-CONFIRM-2026-10-12-01 de main i DEC-UC128-MINIM-2026-10-16-01 a la branca #945. No s'ha habilitat l'emissió internacional ni els múltiples receptors: #942, #944, #852 i #856 continuen propietàries dels respectius contractes.
- #1003 ha quedat **TANCADA SENSE MERGE**. `web/inc/PackBillingConfirmation.php` conserva el defecte d'ordre CSRF — classificació fiscal abans de CSRF — i **no s'ha modificat** en aquesta PR. El nou control PACK afecta **només** `web/pagina_confirmar_facturacio_pack.php` ja propietària de #945.
- Continua AJORNADA EXPRESSAMENT la normalització postal geogràfica, la regla de discrepàncies i la propagació de propostes. Es preserva `original/` i `codi-drive/`, la via fiscal legacy `410` i la immutabilitat d'intencions i factures.

## Defecte i solució publicada

El nom del pagador declarat podia ser només U+00A0, U+200B, U+E000 o U+0378. El document del pagador sí tenia una forma ASCII estricta, però els noms amb dos o més bytes no visibles eren acceptats com a nom present a PAY i SIF. Aquest defecte no és una normalització de CP/població ni una aprovació fiscal nova.

A #945, els nominals de pagador a `CourseBillingConfirmation::payer`, `GroupBillingConfirmation::normalizePayer`, `GiftBillingConfirmation::begin` i `CourseBillingConfirmationPolicy::normalize` exigeixen almenys un caràcter fora de les categories Unicode Z/C i nom de longitud admissible. Es preserven els noms amb accents reals i no s'infereix el titular bancari a partir del pagador declarat.

**Control d'escapat PCRE:** una versió intermèdia de les quatre fonts havia deixat `\\p` en comptes de `\p` al patró, fet que invalidava la protecció. S'ha reproduït el control negatiu en PHP 8.4 i corregit directament en la mateixa PR. Els blobs vigents que segueixen tenen **zero** ocurrències del patró de propietats doblement escapat.

| Fitxer de codi final | Blob SHA verificat | Commit corrector final |
| --- | --- | --- |
| `web/inc/CourseBillingConfirmation.php` | `c91e490124bf0051c9eaaa41a951ab7ca28d73ec` | `6b7f7493a86d5c52d907a271211b1ddf13879c40` |
| `web/inc/GroupBillingConfirmation.php` | `e0bec04db6e3378584fd73636c29600a22da8d08` | `a1c6ca9cea8d1f45a64ce17b5fcd67293474409c` |
| `web/inc/GiftBillingConfirmation.php` | `ba791f8fb5bcf148f3b4f70ea6a53c3e2be8a3b1` | `9b66b54182ac6b9ffec0bea83aeff6f1195a7539` |
| `sif/src/Service/CourseBillingConfirmationPolicy.php` | `27795cd91ae785bb4b99997005a4603337db45bb` | `369b134c3db1c22adc1a7d2e6ad22a4f2d21dbd3` |
| `web/pagina_confirmar_facturacio_pack.php` | `d09e2650d51169817e483f6097979db39cc1053d` | `ab4e6d40a027c193b08cf24cb75d297665bdb554` |

Per a PACK, la mateixa pàgina comprova el nom visible tant en el POST d'obertura com en el de confirmació i **rebutja amb 409 sense nonce** noms invisibles. No reimplementa sessions multi-PACK ni escriu al snapshot. Això **NO corregeix** l'ordre CSRF del confirmador PACK original, que continua pendent del seu propietari.

## Proves i recorregut comprovat

- **PASS real PHP 8.4.24 en programes aïllats:** guard de text fiscal Unicode **15/15**, guard de tipus POST d'identificació fiscal **12/12** i guard de nom de pagador **8/8**, amb `php -l` dels tres fitxers temporals. **35 comprovacions PASS de fragments**, no una suite de repositori ni cap E2E.
- **PASS estàtic sobre blobs GitHub:** tres confirmadors PAY i política SIF tenen patró de propietats amb barres correctes; plantilla PACK l'executa abans de `begin/confirm`, i el guard d'UC-087 continua igual que #942; no s'ha modificat `PackBillingConfirmation.php`.
- **Proves preparades, NO EXECUTADES sobre fonts exactes:** `php web/tests/uc128_billing_minimum_test.php` **43**, `php sif/tests/run-uc128-fiscal-address-pure.php` **49**, `php sif/tests/run-uc128-delegated-fiscal-address-pure.php` **135**, i `python3 web/tests/uc128_form_recovery_test.py` **206**. El render de quatre formularis comprovarà també pagador invisible a l'obertura de tots quatre i al POST de confirmació PACK, sense adjudicar proves del confirmador PACK no modificat.
- **NO EXECUTAT:** totes les suites complertes al HEAD actual, execució CI acreditada, PHP 8.2, MySQL/locks, navegació/HTTPS/CSRF/HMAC/CSP real, Redsys/worker/callback, PDF/QR/XML/AEAT, SMTP i hosting. Són proves de fase d'entorn ajornades o proves locals que requereixen un checkout disponible; no es poden marcar PASS.
- [Evidència precisa d'aquesta fase](../../05-proves-i-evidencies/UC-128/2026-10-17-payer-visibility-and-pack-template.json).

## Persistència, dependències i tancament

El recorregut modern CURS `RedsysCoursePaymentIntentService` rep confirmació signada, col·loca `confirmed_billing`, `declared_payer` i data al context, i passa aquest context al snapshot immutable de la nova intenció. Els constructors i repositoris fiscals no s'han canviat; el fallback del constructor legacy quan falta `confirmed_billing` continua tenint un consumidor públic històric separat i s'ha de revalidar abans de prohibir-lo transversalment. PACK/GRUP/REGAL i l'operador INTRA tenen fronts fiscals separats, no integrats per aquest lot.

**Pendents de codi/dependències:** (a) confirmador PACK: CSRF abans de classificar errors corregibles, respectant el model multi-PACK de #1003; (b) reconciliació entre #945/#944/#852/#942/#856 i main, sense importació de codi superat; (c) tancament dels drets/variacions fiscals i eventual camí legacy si efectivament és invocable; (d) execució real de les suites del HEAD. **No és lícit declarar la UC acabada perquè els PHP tenen mètodes o els dossiers estiguin complets.**

**Estat:** implementació mínima fiscal reforçada en branques, encara **UC-128 PARCIAL / NO-GO**. Cap merge, rebase, FTP, desplegament, migració, flags, secrets o dades reals.
