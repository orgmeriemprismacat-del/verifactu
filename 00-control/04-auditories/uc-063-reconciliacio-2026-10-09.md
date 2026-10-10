# Control auditoria UC-063 — 2026-10-09

## Base i fonts

* Repositori: orgmeriemprismacat-del/verifactu. Tall main: **3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078**.
* Branca d'auditoria: audit/uc-063-reconciliacio-2026-10-09.
* Documentació UC vigent (estat de revisió estàtic): documentacio/04-casos-us/UC-063/README.md, 01-fitxa-inventari-tracabilitat.md, 02-uml-actual-final.md, 03-proves-i-riscos.md.
* Històric preservat: documentacio-pendent-validacio/06-fitxes-funcionals/uc-063.md; documentacio-pendent-validacio/07-uml-integrat/uc-063-crear-intencio-redsys.md.
* Fonts contrastades: original/web/pagina_efectuar_pagament_automatic.php; original/web/PagamentCursAutomatic.php; original/web/realitzaPagamentAutomatic.php; codi-drive/pay-prisma-cat-canvis-verifactu/SifRedsysCourseIntentClient.php i pagina_efectuar_pagament_automatic.php; sif/public/api/redsys/{course-intent.php,group-intent.php,gift-intent.php,intents/create.php}; sif/src/Service/{RedsysPaymentIntentService.php,RedsysCoursePaymentIntentService.php,RedsysPackPaymentIntentService.php,RedsysGroupPaymentIntentService.php}; sif/src/Repository/RedsysPaymentIntentRepository.php; sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql; sif/tests/Integration/RedsysPaymentIntentTest.php.

## Decisions de classificació

| Àrea | Determinació |
| --- | --- |
| original/ | IMMUTABLE; referència de codi original, no prova de desplegament |
| sif/ | CONSERVAR sense moviments/còpies; UC-063 reutilitza nucli existent |
| codi-drive/ | CONSERVAR per contrast i procedència, sense migració massiva |
| web/ | NO TRASLLADAR fins auditar PR #227 i dependències, instruccions de desplegament i canal runtime |
| intranet/, intranet-alumne/, intranet-tutor/ | Cap trasllat justificat al tall UC-063 |
| documentacio-pendent-validacio/ | Històric sense alterar |
| documentacio/04-casos-us/UC-063/ | Incorporar contrast/documentació sense marcar E2E verificat |

## PR, proves i gates

* #27 MERGED; codi curs integrat prèviament.
* #227 DRAFT i no mergeable, solapament amb API i repositori, més còpia de web.
* #240 DRAFT i no mergeable, solapament endpoint general i grup.
* #211 DRAFT i no mergeable, callback UC-003.
* #267 DRAFT i mergeable, fencing worker encara sense acceptació d'aquesta UC.
* GitHub Actions de main: run 37874491012 (UC-111) fallida; logs inacessibles (404); estat UC-063 no inferible.
* No es van executar proves PHP/MySQL/E2E d'UC-063 en aquesta sessió: NO PROVAT. Cap canvi de producció.
* **Bloqueig de lliurament:** concurrència DS_ORDER no reproduïda; consistència de canals, identitat web, factura prèvia i paritat d'entorn pendents; PR solapades.

## Estat final al tall

| Etiqueta | Valor |
| --- | --- |
| DOCUMENTAT | SÍ, auditoria estàtica parcial i traçable |
| IMPLEMENTAT | Components SIF i adaptadors localitzats a main/codi-drive |
| PROVAT | NO en aquesta sessió |
| VERIFICAT | ESTÀTIC per peces inventariades; no E2E |
| DESPLEGAT | NO VERIFICAT |
| ENTREGA UC-063 | **BLOQUEJADA PARCIALMENT**; documentació revisable, no acceptació productiva |

No convertir una revisió estàtica en prova de sistema ni declarar cap PR aliena com a fusionada sense evidència explícita.

## Avanç executat posterior a la PR #286 — 2026-10-09

* La **PR #286 consta com MERGED** (2026-10-09T02:38:57Z). Aquesta auditoria documental ja és a main; no fer-ne una altra PR de còpia.
* Nova branca exclusiva **`audit/uc-063-race-ds-order-2026-10-09`**, base `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`. La branca antiga `audit/uc-063-reconciliacio-2026-10-09` (7 ahead / 10 behind en la consulta inicial) no es reutilitza ni es força.
* **CODI MODIFICAT, només a la nova branca:** `sif/src/Service/RedsysPaymentIntentService.php`: recuperació MySQL exclusiva de `23000/1062`, rellegida `FOR UPDATE` i verificació semàntica `sameIntent`. El repositori i la migració SQL no han canviat.
* **TESTS AFEGITS, NO EXECUTATS:** `sif/tests/Integration/RedsysPaymentIntentTest.php`: dues proves amb dues connexions MySQL i transacció `REPEATABLE READ` per T04 i T05. Sense MySQL local `sif_test*` aïllat accessible: no hi ha PASS acreditat.
* **DOCS+UML:** `documentacio/04-casos-us/UC-063/04-carrera-ds-order-2026-10-09.md` i addendes/enllaços a README, fitxa, UML i matriu de proves.
* **Codi no tocat:** `original/`, `codi-drive/`, `web/`, `intranet*/`, callback i worker. No hi ha desplegament.
* **GATES abans de merge:** executar T04/T05 + regressió; comparar PR #227 i #240; CI; evidències de preproducció per canal; mantenir NO VERIFICAT l'estat en producció.
* **Codex i altres UC:** no modificar ni reconstruir el component compartit a cegues. El canvi al servei comú és candidat a revisió; consultar la nova branca/PR i evitar cherry-pick duplicat.

## Seguiment de sincronització i col·lisió entre UC — 2026-10-09

- Branca UC-063 sincronitzada amb `main@2662d0fa9b50bff660ac352534e3f8bf735a3e3a` via merge no destructiu `a5a25a3580e21e572cd644237a2175ce0ac71a4f`; **0 behind, 8 fitxers UC-063 al diff**; PR #293 segueix DRAFT (mergeable a nivell Git, no validada funcionalment).
- GitHub Actions sobre aquest merge ha reportat **7 checks failed**; logs i passos no accessibles en les consultes anteriors. Causa NO VERIFICADA; cap prova PHP/MySQL/E2E acreditada. En l'entorn de treball s'ha confirmat PHP 8.4 però **sense drivers PDO**, per tant no és possible fer aquí l'execució MySQL de T04/T05.
- **Troballa creuada #240:** `intents/create.php` de main inclou dispatch PACK, però la versió a PR #240 només manté GRUP i perd PACK. S'ha registrat el bloqueig de regressió al fil de #240. També canvia la signatura del servei GRUP entre main i #240. No modificar el codi d'UC-016 des d'UC-063.
- Pendents reals: prova T04/T05 amb MySQL local `sif_test*`, prova per canal (sobretot PACK i GRUP), CI verificable, paritat d'entorns, acceptació E2E i revalidació de `main` abans de qualsevol merge.

## Ampliació de proves i evidències — 2026-10-09

- Noves proves **driver-free** a `sif/tests/Unit/RedsysPaymentIntentRecoveryUnitTest.php` (4 escenaris d'errors PDO, replay coherent i conflicte) i runner `sif/tests/run-uc063-offline.php`. Són complements als tests reals T04/T05 amb dues connexions MySQL.
- Sintaxi `php -l` dels dos nous fitxers: **PASS en còpia local equivalent**. No confondre-ho amb l'execució de tests del repositori: **NO EXECUTATS**.
- Entorn aïllat local: PHP 8.4 amb extensió PDO, però **sense `pdo_mysql`** ni MySQL instal·lat; no s'ha realitzat cap mutació de base de dades ni s'ha executat el runner destructiu SIF.
- Canvis només a la branca PR #293; pendent verificar resultats runner unitari i integració InnoDB, CI i regressions entre UC. Conservar PR DRAFT, no desplegar.

- **Evidència exacta local/GitHub:** el `git hash-object` dels 2 fitxers nous coincideix amb blob SHAs `a7a79158f7289fb67e7dca9535c7badcc107db4d` (4 proves unitàries) i `68fe04921d2509f903bdf5b383d0dbe6e481f5f6` (runner). `php -l` PHP 8.4: 2/2 PASS. Són controls sintàctics; **no s'han executat les 4 proves unitàries del checkout real**.

## Verificació de regressions sense MySQL — 2026-10-09 (ampliació)

- La PR #293 ha ampliat `sif/tests/Unit/RedsysPaymentIntentRecoveryUnitTest.php` de 4 a **9 casos**. SHA de blob actual: `ca9b27db5d39808513e8a7f55c208da8093abbe2`. Cobreix SQLSTATE i errno combinats, snapshot immutable, status de la intenció existent i idempotència sense segon INSERT. El runner `sif/tests/run-uc063-offline.php` segueix igual (SHA `68fe04921d2509f903bdf5b383d0dbe6e481f5f6`).
- **Correcció d'evidència:** el `php -l` previ (PASS) era del blob `a7a79158f7289fb67e7dca9535c7badcc107db4d` de **quatre** proves, no del blob actual de nou. No registrar lint/test PASS del blob actual fins que s'executi en checkout idèntic i amb sortida preservada.
- Després de cada push d'altres xats, revalidar `main`, intersecció de rutes i PR #293 abans de sincronitzar o integrar. PR #240 manté incidència potencial de dispatch PACK i signatures GRUP diferents. **NO-GO** de merge fins a PHP runner real + T04/T05 MySQL + regressions per canal + CI concloent.

## Contrast transversal de GitHub Actions i sincronització — 09/10/2026

- Branca UC-063 sincronitzada sense reescriure historial amb `main@9691409823372435639b9878806d495a508a0d1f`, commit de merge `55bb4a7f35b27a91b006667e18d8cd7202b16445`. Previ a l'operació s'han comparat **31 commits** a `main`: **cap dels deu fitxers UC-063** tenia canvis solapats. `main` pot avançar de nou immediatament per treball paral·lel; revalidar antes del merge final.
- El SHA de la branca `55bb4a7f...` mostra **7/7 checks de GitHub Actions fallats** en aproximadament 2–3 segons.
- Contrast amb la branca principal independent: `main@d78dddeb4b6bd84a03db761872663afaf33675c5` també té `uc111-tests` fallit en uns 2 segons, i commits anteriors de `main` mostren fallades semblants de `sif-tests`, `uc014-tests`, `uc015-tests` i `uc006-tests`. Els jobs inspeccionats abans no tenien passos accessibles i el servei de logs retornava `404 BlobNotFound`. La incidència **no és exclusiva de PR #293**, però **no està demostrada la causa** (runner, infraestructura, quota, configuració o codi). No inferir tests PASS.
- La unit suite actual té **9 proves escrites** i **zero execucions acreditades** amb el blob actual, T04/T05 MySQL no executades, E2E per canals no executat. **PR #293 roman DRAFT / NO-GO**.

## Proves PHP executades i verificades per SHA — 2026-10-09

- **Execució real** del runner de la PR #293 sobre una còpia local amb **nou fitxers exactes**, cadascun verificat amb `git hash-object` contra el Git blob SHA de GitHub. PHP 8.4.24, PDO disponible, `pdo_mysql` absent.
- `php -l` en **9 fitxers: 9/9 PASS**. `php sif/tests/run-uc063-offline.php`: **9 PASS, 0 FAIL**; servei i repositori reals, doble de PDO per simular consultes i errors MySQL.
- Evidència perdurable: [`05-evidencia-execucio-php-simulat-2026-10-09.md`](../../documentacio/04-casos-us/UC-063/05-evidencia-execucio-php-simulat-2026-10-09.md). Els paràgrafs anteriors amb «zero execucions» reflecteixen l'estat anterior a aquesta prova.
- **NO validat**: concurrència real InnoDB T04/T05, MySQL, CI, regressions de canals i E2E. **Mantenir PR #293 DRAFT, no fer merge/desplegament.**

## Troballa crítica DS_ORDER / col·lació — 2026-10-09

- La taula `redsys_payment_intent` usa `COLLATE=utf8mb4_unicode_ci`, amb `UNIQUE(DS_ORDER)`; la consulta `findByDsOrder` també segueix la col·lació. `sameIntent` de `main` no contrastava `DS_ORDER` exacte: dos valors amb diferència de majúscules podien tractar-se com a mateix reintent.
- **Correcció aplicada només a la branca #293:** `(string) $existing['DS_ORDER'] === $intent['ds_order']` al predicat semàntic comú. Servei blob `48808f7c52d5c580fd79f618850d70ab1854d137`, commit `7a5784a56b6ba49d87f4dedfa5d7d33a621655f6`.
- Dues proves unitàries noves, amb cas de consulta inicial i cas de `INSERT 1062` + `FOR UPDATE` (11 mètodes unitaris totals), test blob `3e78bf13dcc7e812e4c607bd4d792df37c3611a9`, commit `7037ee2c26eebf009f70fc3c9ecffd6adf0a2051`.
- Dues proves MySQL noves: col·lisió cas abans d'INSERT i sota `REPEATABLE READ` de dues connexions, integració blob `cb24962c5e0d1f166bf15c4fbf2b93cb1ab4a12a`, commit `fb36a11c0aa4aff995236509f028decca5b1ebfb`.
- **Evidència PASS anterior 9/9 és vàlida només per als blobs antics** de servei `20264fcb555bc6161f3134b0247cef330f93403b` i test `ca9b27db5d39808513e8a7f55c208da8093abbe2`. **El nou bloc de 11 tests i les 2 proves MySQL noves encara no s'han executat en aquesta intervenció.** No modificar la classificació a VERIFICAT fins a tenir stdout/sha actuals.
- Comparació exhaustiva dels **onze fitxers previs** de la UC-063 entre la darrera base fusionada `main@9691409823372435639b9878806d495a508a0d1f` i la versió actual de `main`: SHA idèntics o absència en ambdós. Cap solapament detectat, encara que la comparació de commits general arribi al límit de fitxers de GitHub. `original/` no modificat.
- **Documentació:** [06 · identitat exacta DS_ORDER i regressions](../../documentacio/04-casos-us/UC-063/06-collisio-ds-order-collation-2026-10-09.md). **GATE NO-GO:** PHP 11/11 a SHA nou, MySQL col·lació + T04/T05, CI i E2E per canals. Mantenir PR DRAFT / sense merge ni desplegament.

## Actualització executada: runner unitari 11/11 PASS — 2026-10-09

- La PR #293 s'ha validat amb **9/9 fitxers PHP sense errors de sintaxi** i **11/11 tests PASS, 0 FAIL**, fent servir el runner `sif/tests/run-uc063-offline.php` en una còpia local temporal. Els **nou Git blob SHA** dels fitxers reconstruïts són idèntics a la versió GitHub de la PR, especialment servei `48808f7c52d5c580fd79f618850d70ab1854d137`, repositori `6ae977bf6e9cfb4ce0a0c2eaac38965abfa91414`, unit tests `3e78bf13dcc7e812e4c607bd4d792df37c3611a9` i runner `68fe04921d2509f903bdf5b383d0be6e481f5f6`.
- **Evidència perdurable, comandes i stdout:** [`07-evidencia-runner-11-tests-2026-10-09.md`](../../documentacio/04-casos-us/UC-063/07-evidencia-runner-11-tests-2026-10-09.md). Aquesta prova substitueix l'estat anterior «11 proves escrites, no executades» de les notes històriques d'UC-063.
- **Continua pendent:** tests de transacció real InnoDB/MySQL (inclosa col·lació SQL, T04/T05), regressions CURS/PACK/GRUP/REGAL/USOC, GitHub Actions verificables i E2E. Cap base real ni entorn de producció ha estat modificat. **PR #293 DRAFT / NO-GO merge i deploy.**

## Runner focalitzat de proves MySQL i guàrdies — 2026-10-09

- Creat a la PR #293 el fitxer **`sif/tests/run-uc063-mysql-races.php`**, blob SHA exacte `03683ba0c6756a2fe2c8eda0518b7fd5a973b039`, 6 proves seleccionades. Proteccions: `SIF_ENV=test`, `SIF_UC063_ALLOW_RESET=1`, `pdo_mysql`, `TestDatabase::connect()` amb host local, schema `sif_test*` i lock `GET_LOCK` compartit amb el runner principal.
- **Verificat amb PHP 8.4.24:** lint PASS; `SIF_ENV=prod` → `REFUSED`, exit 2; `SIF_ENV=test SIF_UC063_ALLOW_RESET=1` sense `pdo_mysql` → `INFRASTRUCTURE FAIL`, exit 2. No s'ha connectat cap BD ni s'han truncat dades.
- Guies i evidències: [`08-runner-mysql-guardat-2026-10-09.md`](../../documentacio/04-casos-us/UC-063/08-runner-mysql-guardat-2026-10-09.md). **Actual: 11 unit tests PASS simulats; 6 integració MySQL pendent; CI/E2E pendent. PR DRAFT NO-GO.**

## Contraprovació de test d'idempotència i runner MySQL — 2026-10-10

- **Troballa confirmada:** `testDifferentIntentForSameDsOrderConflicts` podia obtenir 409 per inconsciència entre `expected_amount=121.00` i `snapshot.payment.amount=120.00`, sense arribar a `sameIntent`. Això era un **fals positiu de cobertura d'idempotència**, no un defecte demostrat del servei.
- **Corregit a PR #293** en `sif/tests/Integration/RedsysPaymentIntentTest.php`: sincronitzar el snapshot a `121.00`, requerir el missatge `DS_ORDER already exists with different data` i verificar `COUNT(*) = 1`; commit `5f43f0bdb1ee3f6d88340018e0d391ba80445425` (cal mantenir la traça si el blob canvia després).
- Verificats un per un els **6 noms** invocats per `run-uc063-mysql-races.php`: són mètodes públics existents (6/6). També verificats els noms reals de configuració `SIF_DB_DSN`, `SIF_DB_USER`, `SIF_DB_PASSWORD` via `sif/config/sif.php`.
- **No executat** el test canviat contra MySQL; `pdo_mysql` i BD test local no disponibles. Els 11 unit tests simulats prèviament PASS romanen vàlids per al codi productiu no modificat en aquesta intervenció. PR DRAFT, CI no acreditada, no merge ni deploy.

## CI pròpia i assertions 409 contra falsos positius — 2026-10-10

- Corregit a la mateixa PR el test d'integració per reclamar no sols HTTP 409 sinó també el **missatge específic** `DS_ORDER already exists with different data` en **tres casos**: col·lació detectada a la lectura inicial, col·lació sota snapshot antic i carrera amb payload divergent. Blob de la classe de proves **`db978d910876de591c0a4b1a57b514fb330107c3`**. És una millora dels asserts de la prova, no del servei de cobrament; **sense execució MySQL validada** encara.
- Afegida `.github/workflows/uc063-offline-idempotency.yml` (blob GitHub **`6316c71d681ffe3abc63d5dd1f7a105f3555df08`**) amb dos jobs PHP 8.2/8.4 de **lint + 11 unit tests PDO simulats** i un job MySQL 8.4 d'integració sobre contenidor descartable `mysql:8.4`, nom de DB `sif_test`, `SIF_ENV=test` i opt-in de reset.
- Workflow executat a GitHub (run **`38016686893`**) i els tres jobs apareixen com **failure**. En consultar-los via GitHub, cadascun mostra `steps: null` / `[]` i els logs donen `404 BlobNotFound`. **No hi ha prova que cap test PHP/MySQL hagi començat realment a executar-se en GitHub.** Altres workflows de `main` i d'aquesta PR presenten fallades igualment sense logs útils; no atribuir l'origen sense diagnòstic.
- Nova fitxa traçable: [09 · CI pròpia, falsos positius i gates](../../documentacio/04-casos-us/UC-063/09-ci-dedicada-i-falsos-positius-2026-10-10.md). **Estat final:** 11/11 PASS només d'execució local prèvia en PHP 8.4 amb PDO simulat; PHP 8.2 i MySQL real **NO verificats**. Mantenir **DRAFT / NO-GO merge i desplegament**.

## Compatibilitat intercanal DS_ORDER: reintent PACK preservat — 10/10/2026

- Inspecció del codi de `RedsysCoursePaymentIntentService::existingIntentResult`: si existeix una comanda explícita diferent, CURS fa 409. Inspecció de `RedsysPackPaymentIntentService::existingIntentResult` i test existent `testRetryReusesCanonicalPackIntentEvenWhenCheckoutGeneratedAnotherOrder`: PACK retorna l'UUID/DS_ORDER canònics de la compra quan el checkout torna a generar un altre DS_ORDER. **Diferència funcional intencional, no defecte a corregir al servei PACK.**
- PR #293: afegida al runner MySQL dirigit com a **setena prova**, i al workflow PHP/MySQL afegides les dependències PACK i comprovació de sintaxi. **Cap servei/taula PACK modificats.**
- [Fitxa 10](../../documentacio/04-casos-us/UC-063/10-semantica-idempotencia-ds-order-per-canal-2026-10-10.md) documenta les regles ACTUAL/DESENVOLUPAT/FINAL i la matriu de canals. **7 tests MySQL escrits/seleccionats, NO executats; 11 unit tests PDO simulats PASS en evidència anterior. PR DRAFT / NO-GO.**

## Verificació SHA, lint i refusos del runner de 7 proves — 10/10/2026

- Runner ampliat a **7 proves** (6 genèriques UC-063 + 1 regressió de reintent canònic PACK). Test PACK existent a main, cap codi productiu PACK modificat. [Fitxa 10](../../documentacio/04-casos-us/UC-063/10-semantica-idempotencia-ds-order-per-canal-2026-10-10.md).
- **Prova local real** sobre runner `sif/tests/run-uc063-mysql-races.php@9a1e0c4f9c3dd39ada6fda793368dab8902ad1ff`, bootstrap `36d925aeaedb0bf83b62ef02736514554d22389f` i autoload `90a706911186688d3f4e81cdcd3ef137dddadbd8`: **3/3 SHA coincidents amb GitHub**, **3/3 `php -l` PASS**, sense autorització → **exit 2 REFUSED**, autoritzat però falta `pdo_mysql` → **exit 2 INFRASTRUCTURE FAIL**. Cap connexió real ni dades modificades.
- Set noms de mètodes verificats contra la classe real (**7/7**), **però 0/7 execucions MySQL acreditades**. Els 11 tests PHP simulats tenen evidència històrica en fitxa 07; no inferir MySQL PASS ni compatibilitat E2E.
- Workflow `.github/workflows/uc063-offline-idempotency.yml` actualitzat per lintar els components PACK i incloure la regressió com a setè test. **NO-GO merge/desplegament**, PR DRAFT.

## Invariants de base de dades verificats pel test MySQL — 10/10/2026

- Confirmada la definició literal de la migració `2026_06_19_000002_create_redsys_payment_intent.sql`: `DS_ORDER` és `VARCHAR(40)`, `UNIQUE(DS_ORDER)`, amb `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`.
- Afegit a `sif/tests/Integration/RedsysPaymentIntentTest.php` (blob `8f9dfb6cdd3aee26b866723c64787e4e4765a36f`) el helper `assertRealDsOrderSchema`: comprova, a `INFORMATION_SCHEMA` de la BD activa, col·lació `utf8mb4_unicode_ci` i motor `InnoDB` abans de les dues proves de col·lació/REPEATABLE READ. Això impossibilita un PASS amb esquema d'un altre tipus silenciosament.
- [Fitxa 11 d'evidència i acceptació](../../documentacio/04-casos-us/UC-063/11-precondicions-esquema-collacio-2026-10-10.md). **Verificat estàticament, NO executat MySQL**; no confondre amb 11/11 PASS PDO simulat del SHA anterior. PR #293 DRAFT / NO-GO, mai desplegament.
