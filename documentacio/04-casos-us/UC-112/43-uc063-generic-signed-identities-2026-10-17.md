# UC-063 · Identitat signada canònica al front propietari #852

**Font vigent en aquesta branca:** `sif/src/Service/RedsysPaymentIntentService.php@1d252956b00a59e2f81a67a6ca8bd25ae4737722`. **No és a main**. Aquest annex no modifica original/codi-drive ni reintegra fiscalitat, i no aprova cap merge.

## Defecte i correcció de codi

DS_ORDER literal string only, 4-12 alphanumeric with leading digits; optional IDPAG null/empty preserved, otherwise canonical positive int/string within PHP_INT_MAX. The full generic replay/journal guards, school F-03 and historic expiry must be preserved.

La conversió implícita anterior acceptava tipus no canònics i podia canviar la identitat abans del control bancari. S'ha limitat la mutació als mètodes d'identitat, sense canviar la resta de la classe. Els casos `bool true`, `42.0`, `"042"`, `" 42 "`, signes, zero i `PHP_INT_MAX+1` han de fallar 422 abans de SQL. Les entrades positives són enter o string decimal exacte dins de rang.

## Proves i evidència

Runner versionat que carrega la **classe completa**: `sif/tests/run-uc063-generic-identities-no-db.php@4d4e9731766f963ba61d6f3f01d4c490df4cf67b`, 41 assercions preparades; sense instanciar connexió MySQL ni executar cobrament. **NO EXECUTAT encara sobre checkout complet.** 

PHP 8.4.24 **41/41 PASS locals** en mirall del cos del mètode (no la classe sencera); lint PASS. [Evidència](../../05-proves-i-evidencies/UC-112/2026-10-17-generic-id-uc063.json). No convertir-ho en PASS de les classes originals. Proves MySQL, concurrència, HMAC/Redsys/worker i E2E expressament ajornades.

## Integració i propietat

La PR #852 és l'única propietària d'aquest fitxer. La PR #1093 només valida la frontera HTTP de CURS amb el mètode canònic ja integrat de #1019; no substitueix aquest servei. Després del merge autoritzat cal comprovar el blob integrat i repetir regressions offline en classes completes. Fins aleshores: **IMPLEMENTAT EN BRANCA / PROVAT MIRALL / NO VERIFICAT EN ENTORN / NO DESPLEGAT**.
