# UC-063 · Identitat signada canònica al front propietari #996

**Font vigent en aquesta branca:** `sif/src/Service/RedsysCoursePaymentIntentService.php@f648618e9255a8a7a27aba44d4fe32b8328ff205`. **No és a main**. Aquest annex no modifica original/codi-drive ni reintegra fiscalitat, i no aprova cap merge.

## Defecte i correcció de codi

Private positiveInt accepts only strict positive int or canonical decimal string <= PHP_INT_MAX. It rejects float, bool, whitespace, leading zeros and overflow before legacy snapshot access. Preserve discount gates UC-116 and UC-019, both FOR UPDATE paths, billing confirmation and payment/fiscal rules.

La conversió implícita anterior acceptava tipus no canònics i podia canviar la identitat abans del control bancari. S'ha limitat la mutació als mètodes d'identitat, sense canviar la resta de la classe. Els casos `bool true`, `42.0`, `"042"`, `" 42 "`, signes, zero i `PHP_INT_MAX+1` han de fallar 422 abans de SQL. Les entrades positives són enter o string decimal exacte dins de rang.

## Proves i evidència

Runner versionat que carrega la **classe completa**: `sif/tests/run-uc063-course-owner-idpag-no-db.php@433be105cff1674329cdbb59d859ce9e295a7906`, 24 assercions preparades; sense instanciar connexió MySQL ni executar cobrament. **NO EXECUTAT encara sobre checkout complet.** 

PHP 8.4.24 **24/24 PASS locals** en mirall del cos del mètode (no la classe sencera); lint PASS. [Evidència](../../05-proves-i-evidencies/UC-116/2026-10-17-course-id-uc063.json). No convertir-ho en PASS de les classes originals. Proves MySQL, concurrència, HMAC/Redsys/worker i E2E expressament ajornades.

## Integració i propietat

La PR #996 és l'única propietària d'aquest fitxer. La PR #1093 només valida la frontera HTTP de CURS amb el mètode canònic ja integrat de #1019; no substitueix aquest servei. Després del merge autoritzat cal comprovar el blob integrat i repetir regressions offline en classes completes. Fins aleshores: **IMPLEMENTAT EN BRANCA / PROVAT MIRALL / NO VERIFICAT EN ENTORN / NO DESPLEGAT**.
