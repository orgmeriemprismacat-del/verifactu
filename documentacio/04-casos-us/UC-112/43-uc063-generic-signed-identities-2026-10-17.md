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


## Reauditoria i coordinació UC-063 · 18/10/2026

**Main revisat:** `6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`.
**Propietària:** #852 HEAD `e81dc4f47ce35700a213637877934f92cbf36418` abans d'aquesta nota.
**Codi genèric a main:** `sif/src/Service/RedsysPaymentIntentService.php@9fe759bab50da2eb146896023b79256a31628f10`.
**Codi del parser al front propietari:** `sif/src/Service/RedsysPaymentIntentService.php@1d252956b00a59e2f81a67a6ca8bd25ae4737722`.

Comparació directa del **mètode real**:
- `main::dsOrder()` converteix `mixed` amb `(string)` i només després valida el format bancari; `#852::dsOrder()` exigeix `string` literal abans de validar l'ordre, sense normalitzar-la. El format `4–12` i prefix numèric ja és a main; el delta pendent és la identitat del tipus.
- `main::optionalPositiveInt()` fa `trim((string)`, `ctype_digit` i cast a int; `#852` exigeix int positiu o string decimal canònica sense zeros inicials ni espais i limita per `PHP_INT_MAX`. Evita falses igualtats per bool/float/cadenes amb padding/desbordament.
- El mateix servei porta custòdia de journal/replay, proteccions bancàries i guards d'assumpció escolar F-03; **NO substituir-ne la classe sencera ni eliminar aquests guards**. `sif/src/Repository/RedsysPaymentIntentRepository.php` té el mateix blob `735edecb4cd2247693c1fd6e1a6786937d054204` en `main` i #852; no cal duplicar-lo.

**Dependència amb UC-063:** #1093 aporta el boundary de l'API i preflight en la seva pròpia PR; #996 aporta el parser `positiveInt` de CURS, ara reconciliat sobre `main@6d7e5b1` a `#996@c27bf32ce9eff0862ed05e567d0126f7d953caa6`. Aquests canvis **encara són branques**, no codi integrat a `main`. El lector status #1019 sí que és canònic a main.

**Conflictes reals fora del delta petit UC-063:** #852 té 50 paths propis amb treball F-03/UC-069/UC-112. Per exemple `intranet/SifInternalApiClient.php`, `intranet/SifPaymentLinkAdminService.php`, `sif/src/Service/InvoiceService.php`, `sif/src/Service/RedsysGroupPaymentIntentService.php` i `sif/src/Service/RedsysPaymentIntentService.php` tenen blobs diferents entre main i branca. També la mateixa evidència `documentacio/05-proves-i-evidencies/UC-069/2026-10-16-contracte-signat-i-emissor.json` té versions diferents; una part de la funcionalitat escolar només existeix a la branca. El comparador global GitHub trunca a 300 fitxers per la divergència antiga; per tant **no hi ha base per declarar aquesta PR globalment sincronitzada, fusionable ni lliure de conflictes**. El front F-03 ha de reconciliar-se selectivament amb el seu propietari, sense substituir serveis de main.

**Proves:** 41 casos del parser genèric existeixen al runner `sif/tests/run-uc063-generic-identities-no-db.php@4d4e9731766f963ba61d6f3f01d4c490df4cf67b`. PASS 41/41 del mirall local anterior és històric; **NO EXECUTAT** aquí ni el runner original de classe completa, ni PHP lint, MySQL, concurrència, Redsys o E2E. Aquest registre és revisió estàtica, no un GO ni autorització de merge. Mantenir les proves d'entorn ajornades expressament.


## Regressió de create() abans de SQL · 18/10/2026

Aquesta continuació afegeix **codi de prova real** a la mateixa PR #852, sense canviar el servei de producció ni competir amb els fronts #1093/#996.

- `sif/tests/run-uc063-generic-create-pre-sql-no-db.php` — blob exacte `286d895dc5835982c1ed517495ed9dc5a8532072`; nou runner de **22 entrades no canòniques** contra `RedsysPaymentIntentService::create()` de classe completa, instanciada amb repositori i `UuidGenerator` reals. PDO fals sense connexió; qualsevol `prepare()` anterior al rebuig incrementa un comptador i produeix fallada explícita. L'invariant exigit és HTTP 422 i zero intents SQL.
- `.github/workflows/uc112-generic-null-expiry.yml` — blob `f418295484c4fba71f1e2430209dce0babedc6c9`; els 22 casos s'han afegit a `paths` de `pull_request` i `push`, `php -l` i execució, amb matriu PHP 8.2/8.4. El runner anterior de 41 casos es conserva intacte.
- Commits: `76720b8aa341d4e749857d2ef260f730e59df45b` (runner) i `1874306cf53fbf1f72de53b45c42cd5e5da4eb97` (workflow). **No merge**.
- **PASS executat:** PHP 8.4.24 `php -l` sobre còpia local de contingut amb `git hash-object` igual al blob GitHub `286d895d...`; resultat «No syntax errors detected».
- **NO EXECUTAT:** els 22 casos complets contra la classe real (no es disposa del checkout privat connectat al PHP local); MySQL/HTTP/Redsys/E2E també ajornats.
- **CI sense execució:** run `39077964720`, jobs PHP 8.2 i 8.4 `failure`, `runner_name=""`, `steps=[]`; no és FAIL acreditat del runner PHP ni PASS. No es pot donar per acabada ni validada la UC.
- **Conciliació pendent de F-03:** múltiples classes d'UC-006/069/112 estan divergents de main; aquesta prova preserva els dos parsers estrictes en el front propietari sense rebase global de #852, sense tornar a promoure una branca antiga per damunt de main.

