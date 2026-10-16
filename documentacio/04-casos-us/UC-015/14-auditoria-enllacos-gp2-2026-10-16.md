# UC-015 — Auditoria selectiva i consolidació del transport PACK/GRUP gp2 (16/10/2026)

**Abast exacte:** productor d'invitació PACK, productor compartit GRUP, pàgina PAY /pagaments/, consumidor AJAX, manifest privat PAY i proves sense BD. No equival a auditar o donar per executables tots els camins fiscals de la UC. **NO-GO activació, PRE i PROD.**

**Baseline:** `main` `ec5b776ce2a7c9146a2577744c2adc0c705aa092` (16/10/2026). **Branca:** `fix/uc015-gp2-selective-browser-cutover-20261016`. Els SHA de PR alienes descriuen aquella implementació i no garanteixen integració; contrastar sempre amb el `main` vigent abans d'un merge. No s'ha fet merge, desplegament, FTP, migració ni activació de flags.

## Regles vigents i límits de decisió

- Aplicables: `DEC-FRAC-2026-10-11-01..06`, `DEC-INT-PACK-GRUP-2026-10-12-01`, `DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01` i protocol de governança del registre. Cap canvi nou de política comercial o fiscal en aquesta branca.
- **SUPERADA PER `DEC-INT-PACK-GRUP-2026-10-12-01`:** la lectura antiga que tota compra PACK comporta forçosament una sola factura i que cap rebut pot ser fraccionat. Cal distingir **alta pública**, **fraccions cobrades** i **factures segons cobertura fiscal real**.
- Les **decisions pendents** d'antiguitat, durada i reemissió d'enllaços de pagament no es resolen amb una constant de codi. `SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED` resta **OFF** i `SIF_GROUPED_PAYMENT_LINK_TTL_SECONDS` no té valor per defecte. En activar el cutover, el valor explícit ha d'estar entre 300 segons i 30 dies i la clau privada de `params.keyEncriptar` ha de tenir prou entropia/longitud (mínim 32 bytes al codec).
- No retornar el titular de la targeta com a titular bancari acreditat: el **pagador declarat PAY** és una declaració funcional, el **receptor de factura** és fiscal i la **propietat dels fons** exigeix evidència diferent.
- No atribuir als `gp2` cap permís de cobrament o emissió: són identitat d'accés **amb caducitat**; el servidor continua reconstruint la compra i exigint la confirmació fiscal, l'intent signat i el saldo autoritzat.

## Recorregut tècnic, errors i recuperació

1. **Alta PACK WEB:** `web/ajax/enviarInscripcioPack.php` valida l'alta POST i la idempotència `REQUEST_ID`, reserva `IDPAG` amb el comptador persistent i guarda les inscripcions `TIPUS_INSC=P` amb instantània comercial. `web/Pack.php`, formulari/pàgines i els correus de plantilla continuen actuant sobre l'alta; l'email duu l'enllaç de pagament, no una F1 fiscal.
2. **Enllaç inicial:** sense cutover manté exactament el format V1 històric i la ruta `/pagaments/<token>`. Amb cutover emet `GroupedPaymentAccessToken::encode(IDPAG, clau, caducitat)`, que autentica IV+ciphertext+claims `iat/exp`, i crea `/pagaments/#gp2.***` (fragment, no query ni path). `web/DescompteGrup.php` usa gp2 **només a l'enllaç de pagament enviat per correu**, amb `$paymentToken` separat. El token V1 `$hashIdPag` de **confirmació d'alta GRUP** es continua retornant a `/descompte-curs-grup/confirmacio/` i persistint sense canvis en `group_enrollment_attempts.RETURN_TOKEN`, per no trencar el consumidor de confirmació ni el replay del journal. Aquesta altra credencial històrica continua pendent de migració al seu propi circuit.
3. **Pont de navegador PAY:** `sif/src/Http/PayWebRouter.php` admet POST a `/pagaments/`; `sif/src/Http/PayBrowserPrivacy.php` exigeix host/origen PAY i `accessToken` en POST, crea una cookie `Secure/HttpOnly/SameSite=Strict` restringida al consumidor AJAX i redirigeix 303 cap a `/pagaments/?view=<selector>`. El JavaScript **ja integrat a main** `web/js1619773569/pay-browser-privacy.js` (blob `a7e711b9ab63746403bffbac9993137302a75763`) retira immediatament el fragment de l'historial i fa el POST, abans que el bundle de checkout iniciï l'AJAX. La pàgina PHP queda **idèntica a main**: l'intent inicial d'afegir-hi un segon POST a `DOMContentLoaded` era duplicat i s'ha revertit. La responsabilitat de l'intercanvi és de l'script canònic, no de la plantilla. No mostrar ni enviar tokens a analytics, query o localStorage.
4. **Lectura PAY:** `web/ajax/mostrar_pagina_pagament_grup_automatic.php` només obté el token de `PayBrowserAccess`. Si comença amb `gp2.`, HMAC/IV/TTL i identitat són verificats per `GroupedPaymentAccessToken`. V1 continua a `LegacyPaymentToken` amb cutover OFF; amb cutover ON només s'accepten les empremtes SHA-256 explícites, flag de drenatge i data límit de `GroupedPaymentLegacyCompatibility`. Un token manipulat o caducat rebutja l'accés **sense escriure pagaments**. La reemissió segura d'enllaços caducats per secretaria és un procés administratiu pendent, no un fallback silenciós a V1.
5. **Preflight comercial i fiscal posterior (integrat d'altres PRs):** `PagamentGrupAutomatic` prepara dades; `PackPaymentGate` rellegeix les matrícules, preu base, descompte separat, receptor i saldo projectat. `PackBillingScope` fixa cobertura amb hash, `PackBillingConfirmation` requereix CSRF+nonce i pagador declarat independent del receptor. L'import de navegador no autoritza res. Un lector de fraccions que tingui els tres flags ON però `SIF_ENV` inadequat és un defecte de **#868 oberta**, no corregit en aquesta branca.
6. **Intent/TPV/SIF:** `pagina_efectuar_pagament_grup_automatic.php` reconstrueix i confirma scope abans d'invocar `SifPaymentIntentClient`, exigeix resposta completa i genera cèntims exactes. `RedsysPackPaymentIntentService` immobilitza confirmació i intenció; `PackSharedProjectedBalanceGuard` confronta WEB amb saldo SIF sota locks. Callback Redsys signat entra al journal/worker; el retorn HTTP del navegador no liquida. El camí compartit opt-in `SharedReceiptWorkerBridge`→`InvoiceService::settleSharedConfirmedReceipt` ha de produir **un CHARGE per DS_ORDER** i assignacions/lots atòmics, amb factures F1 **només per cobertura no emesa**. La projecció WEB, notificacions i custòdia/PDF/AEAT són passos postcommit idempotents i/o cues separades; no certificats en aquest lot.
7. **Recuperació:** error de token/CSRF/identitat/saldo/consentiment → resposta tancada, no reintentar ni cobrar sense nou intent. Error de callback/worker → revisió i replay sobre el mateix DS_ORDER; error de projecció o email després de commit → reprendre el consumidor sense recrear CHARGE ni F1. Estat REVIEW o vinculació fiscal inconsistent → intervenció administrativa. El callback V1 històric es conserva com evidència signada, no com emissió fiscal legacy.
8. **Multireceptor:** `PackMultiRecipientReceiptPartitionPlanner` i preflight estan al `main` (#806) però **no hi ha executor transaccional complet de N F1 + 1 CHARGE** acreditat. #856 és una PR oberta que tracta congelació/consentiment; no duplicar-la ni aprovar-la com a GO. Fins al tancament de #778, el circuit fiscal multireceptor és NO-GO.

## Procedència i classificació (aquest tall)

| Fitxer / peça | Canonical blob `main` | Origen / situació | Classificació |
| --- | --- | --- | --- |
| `web/ajax/enviarInscripcioPack.php` | `c01bf78c3c6fbf4e6fe3609220ab888b60bce050` | `codi-drive/web-actual` `2984d114...`; `original/web` `817cf52d...` | **Adaptat**: no substituir alta idempotent/IDPAG; només opt-in gp2 en branca |
| `web/DescompteGrup.php` | `bef6e2b9686cc988bfce4feaeaa6b54ab8e60a6c` | `codi-drive` `75967f7e...`; `original` `dcda092f...` | **Adaptat**: preservats journal, token de confirmació i IDPAG; només l'enllaç PAY opt-in gp2 en branca |
| `web/ajax/mostrar_pagina_pagament_grup_automatic.php` | `d13a1907a9f2162285a548b6ec4d5d282bea7f63` | `codi-drive` i `original` `a74d0daa...` | **Adaptat**: cookie PAY canònica; descodificador gp2/V1 en branca |
| `web/pagina_pagament_grup_automatic.php` | `a836c394c50ea76efd094989a39061b0db23b1b2` | `codi-drive` i `original` `586cb764...` | **Ja consolidat**: exactament igual a `main`, sense duplicar el handoff |
| `web/PagamentGrupAutomatic.php` | `b872b28974cddc3c6609f8f414ebb28f756a04b1` | `codi-drive` `36f0ad92...`; `original` `172d1d17...` | **Ja consolidat/adaptat** al SIF actual; no restaurar l'origen |
| `web/js1619773569/pay-browser-privacy.js` | `a7e711b9ab63746403bffbac9993137302a75763` | Runtime PAY existent, sense restauració de legacy | **Ja consolidat**: intercanvi immediat fragment → POST → cookie; no duplicar |
| `web/js1619773569/mostrarPagamentGrupAutomatic.min.js` | `b21455226b85699570be6806960c0c1b7cc18803` | `codi-drive` i `original` `009cea22...` | **Ja adaptat** a cookies `view`; no sobreescriure'l |
| `web/inc/GroupedPaymentAccessToken.php`, `GroupedPaymentTokenPolicy.php`, `GroupedPaymentLegacyCompatibility.php` | `1162aa0d...`, `a3a562a8...`, `347a0ab4...` | Components nous, canònic via #763 | **Ja consolidats**, fins ara inerts al consumidor |
| `web/inc/PackPaymentGate.php`, proves i README UC-015 | `22abf17d...` | #868 **oberta**, propietària del guard d'entorn | **Pendent promoció per altre front**; no implementació competidora |
| `sif/src/Service/RedsysPackPaymentIntentService.php` i guard receptor | `188bfcb1...` | #856 **oberta** modifica els mateixos fitxers | **Pendent promoció d'altre front**; multireceptor incomplet |
| `sif/config/pay-web-dependencies.json` | `7f2ebc15...` | manifest privat canònic | **Adaptat**: incloure 3 helpers gp2 al paquet PAY |
| Executor multireceptor N F1/1 CHARGE | No identificat al `main` revisat | Planner/preflight #806 no són emissor | **Funcionalitat realment absent/no acreditada**; no desenvolupada aquí |

Les diferències respecte d'`original` no impliquen defecte: el codi canònic conserva controls actuals de privacitat, idempotència, DB fiscal única i callbacks signats. `original/` i `codi-drive/` no s'han modificat ni restaurat.

## Release DEV: dependències efectives, sense competir per manifests

A `main@ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1`, `sif/config/pay-domain-deployment.json` **no** enumera els tres helpers gp2 en cap dels arrays `webFiles` ni `webRuntimeFiles`, malgrat que la PR #954 els afegeix al contracte `pay-web-dependencies.json`. El generador `sif/scripts/build-pay-dev-overlay.cjs` només copia aquests dos arrays i excepcions expresses; **un manifest de dependències no equival a un fitxer lliurat**. Sense correcció, l'overlay WEB-DEV/PAY-DEV es quedaria incomplet.

**Correcció selectiva en aquesta branca:** `build-pay-dev-overlay.cjs` afegeix tres fitxers PHP revisats i declarats al conjunt de destinacions `web-dev/htdocs/inc/` i `pay-dev/htdocs/private/checkout-release/inc/`; no els publica a PAY `public/`, no els torna a copiar si un manifest futur els inclou i conserva els hashes `release-manifest.json`. El test `web/tests/pay_domain_release_test.cjs` exigeix existència física als dos destins, SHA registrat al paquet i absència del directori públic. **Ni builder ni test executats amb l'overlay complet en aquest lot**: passar la revisió estàtica no és acreditar el paquet.

**Frontera de propietat:** `pay-domain-deployment.json` es modifica a les PR **#862** i **#902**, amb cap integració acreditada d'aquest delta gp2; per tant aquest lot no l'edita. Incidència registrada a la conversa de la PR #862, comentari `6205516548`. La reconciliació general del manifest ha d'afegir els tres helpers en el front de desplegament responsable, i posteriorment comparar l'overlay complet. La solució excepcional actual és només **DEV**, no una publicació automàtica de PRE/PROD.

**Configuració:** `web/inc/development-php-process.environment.example.txt` documenta `SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED=0` i `GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT=0`, sense TTL comercial ni claus reals. `sif/config/load-runtime-secrets.php` importa de l'INI privat PAY **només** claus `SIF_*`; `GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT`, `..._UNTIL` i `..._SHA256_ALLOWLIST` han de provenir d'un **entorn de procés PAY configurat explícitament**, no d'afegir-los ingènuament a l'INI. Els fronts #902 i #862 són propietaris de fitxers PAY compartits: no s'ha deixat cap canvi competidor en els seus manifests o exemples de PAY.

## Fitxers i proves d'aquest increment

Canvis executables: dos productors (`enviarInscripcioPack.php`, `DescompteGrup.php`), consumidor AJAX i manifest de dependències `pay-web-dependencies.json`; l'overlay DEV inclou explícitament els helpers. **La pàgina PAY no es modifica** perquè el transport existent ja és correcte. Proves noves `web/tests/uc015_grouped_gp2_browser_cutover_test.php` i `web/tests/uc015_gp2_browser_handoff_test.cjs`; regressió de paquet ampliada a `web/tests/pay_domain_release_test.cjs`; control de sintaxi i proves offline al principi del workflow `pay-domain-tests.yml`. Cap test nou fa pagaments, connexions DB o SMTP.

Ordres reproduïbles a un checkout local que disposi de PHP 8.4:

```sh
php -l web/ajax/enviarInscripcioPack.php
php -l web/DescompteGrup.php
php -l web/ajax/mostrar_pagina_pagament_grup_automatic.php
php -l web/pagina_pagament_grup_automatic.php
php -l web/tests/uc015_grouped_gp2_browser_cutover_test.php
php web/tests/run-grouped-payment-token-pure.php
php web/tests/pay_legacy_token_consumers_test.php
php web/tests/uc015_grouped_gp2_browser_cutover_test.php
node web/tests/uc015_gp2_browser_handoff_test.cjs
node web/tests/pay_domain_release_test.cjs   # necessita checkout/overlay complet
```

**Mètode d'evidència:** diferenciar estàtica (comparar hashes/estats/codi), prova PHP real (executar i conservar stdout/stderr/exit), i prova d'entorn (WEB/PAY/SIF MySQL/Redsys/SMTP/PDF/QR/AEAT). Una compilació de codi o test escrit **no és PASS**. Sense checkout íntegre disponible en aquest entorn, els runners natius poden quedar NO EXECUTATS i cal conservar-ne la traça. No extrapolar a E2E. La resolució `/pagaments/` amb POST i les dependències PAY també requereixen preflight de l'overlay abans de qualsevol publicació.

## Evidències executades en aquesta auditoria (16/10/2026)

**Tall executat:** branca `615ad5e76917b3504ea9f050eeaa07fd02c1f25b` abans de publicar aquesta addenda. La revisió `main` posterior `7953aaea0cf8ab52aa799a7030ce5b412f9967b9` incorpora **dos commits, 12 fitxers UC-014/UC-058/CURS sense cap solapament amb els set fitxers d'aquesta PR**. No es fa rebase ni merge.

- **PASS estàtic: 23/23.** Fitxers PHP de productor PACK i GRUP, token de confirmació/journal de GRUP preservat, consumidor PAY, POST PAY amb comprovació d'Origin, flags de cookie, 3 dependències de manifest i cap canvi competidor a `PackPaymentGate` o `RedsysPackPaymentIntentService` respecte del tall.
- **PASS PHP CLI 8.4.24, reconstrucció de blobs exactes: 20/20**: `php web/tests/run-grouped-payment-token-pure.php`, amb runner blob `0925a5bc3f058c59f6e96fc359e7db370fb0164e`; helpers blobs `1162aa0db380183c367cc262aa86c82093dd3d52` / `a3a562a84cd43968bea8572a6a324c7396779d13` / `347a0ab408c93f3caf8a82763f65b389e38e564f`. Inclou tampering d'IV, caducitat, clau feble, TTL, allowlist i límit V1. **No és execució de la compra**.
- **PASS històric PHP CLI 8.4.24 `php -l`: 8/8 sobre el candidat anterior, no sobre el HEAD actual.** fitxers byte-idèntics de l'auditoria: els tres helpers esmentats, `LegacyPaymentToken.php` (blob `f1732d7394f522e6dfbc6a3deae3ec14471d15da`), `web/ajax/mostrar_pagina_pagament_grup_automatic.php` (blob de branca `515b7018659a8ccfa7d1a1f171e6d078db6005d2`), `web/pagina_pagament_grup_automatic.php` (blob històric `f225688a3f58799164962e846b5e8453a1e0e4cf`, **revertit**; HEAD usa `a836c394c50ea76efd094989a39061b0db23b1b2`) i runner pur, més el nou `web/tests/uc015_grouped_gp2_browser_cutover_test.php` (blob `01883223b0ff35e11c8099b39536ffdf93426aef`). La reconstrucció es va verificar comparant `git hash-object` amb el blob GitHub de cadascun.
- **SUPERADA PER la revisió del 16/10:** l'evidència de **8/8** de l'script inline de la versió anterior `f225688a...` s'ha preservat com a antecedent; aquell codi **ja no és al HEAD** perquè duplicava una funcionalitat existent.
- **PASS Node 22, `vm`, 13/13 en aquesta continuació:** test `web/tests/uc015_gp2_browser_handoff_test.cjs`, blob `649a39a630d2c92eb7d6dbbdb2d1feb46c403829`, executat amb l'**script real de main** `pay-browser-privacy.js`, blob `a7e711b9ab63746403bffbac9993137302a75763` (confirmat amb `git hash-object`). Un POST immediat per token, same-origin, fragment no queda a la URL, V1 conserva compatibilitat, malformed fail-closed, sense interferir amb `/packs/confirmacio/`. **No equival a Chromium/HTTP real**.
- **FAIL infraestructura CI / NO EXECUTAT codi en Actions**: al commit `615ad5e...`, 10 workflow runs (entre ells **UC-015 SIF pack checks** `38827878194`, **PAY domain boundary** `38827878182` i rutes `38827878202`) figuren fallits, però els jobs consultats retornen `steps=[]`. El log de `uc015-tests` (`job 116739494907`) no és recuperable (BlobNotFound). No hi ha evidència que s'hagi executat cap prova PHP d'aquests jobs; **no atribuir l'estat failure a codi**.
- **NO EXECUTAT sobre el HEAD actual:** `php web/tests/uc015_grouped_gp2_browser_cutover_test.php` complet nou, `php -l` dels dos productors de milers de línies, suite completa UC-015, test `pay_legacy_token_consumers_test.php` complet, MySQL, HTTP/navegador real, overlay PAY, Redsys i resultats fiscals. La manca de checkout íntegre i els jobs sense passos ho impedeixen; les comandes queden reproduïbles a la secció precedent.

**Nou gate versionat:** `pay-domain-tests.yml` executarà `php -l` dels tres productors/consumidors modificats, `node --check` del builder i test, i els tests PHP/Node offline **abans de MySQL** quan Actions disposi de runner; el test existent `pay_domain_release_test.cjs` verificarà la còpia efectiva. Els fallos `steps=[]` no acrediten errors del codi.

**Reexecució real dels components de token (continuació 16/10):** sobre fitxers reconstruïts idèntics als blobs de GitHub, s'han executat `php -l` de `GroupedPaymentAccessToken` (`1162aa0db380183c367cc262aa86c82093dd3d52`), `GroupedPaymentTokenPolicy` (`a3a562a84cd43968bea8572a6a324c7396779d13`), `GroupedPaymentLegacyCompatibility` (`347a0ab408c93f3caf8a82763f65b389e38e564f`) i `run-grouped-payment-token-pure.php` (`0925a5bc3f058c59f6e96fc359e7db370fb0164e`): **4/4 PASS de lint**. El runner pur PHP ha donat **20/20 PASS**; proves complementàries locals de política TTL **8/8 PASS** i compatibilitat V1 **7/7 PASS**. Tots aquests casos són **offline, sintètics i sense cap escriptura**. No constitueixen proves dels productors WEB complets, ni del checkout HTTP/DB/TPV.

**Límit de cobertura actual del HEAD:** `web/tests/uc015_grouped_gp2_browser_cutover_test.php` complet i `web/tests/pay_domain_release_test.cjs` sobre checkout íntegre continuen **NO EXECUTATS** en aquesta sessió. Els dos controls ja tenen les ordres i el workflow versionats; cap FAIL de runner previ es requalifica com a resultat del PHP.

**Verificació negativa:** no s'ha activat `SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED`, no s'ha afegit cap TTL d'explotació per defecte, no s'han migrat dades ni fet proves sobre un cobrament real. Cap PASS del codec o del navegador simulat certifica que la UC-015 sigui executable end-to-end.

## Dependències alienes i següents gates

- **#868 oberta:** addició `SIF_ENV` DEV/TEST al `PackPaymentGate`; no duplicar els fitxers propietat d'aquesta PR. El commit de #868 és `96ae7ec919ca0958d020e93e295057b677d294cf`, però **no està integrat al `main`**.
- **#856 oberta:** consentiment/fiscal multireceptor, no és emissió multi-F1; **#778** manté el seguiment de l'executor.
- **#861 tancada sense merge:** preservació del pagador precharge; comprovar cobertura actual abans de donar per integrada la seva proposta.
- **#840, #806, #798, #788, #838, #898 integrades:** no recrear intencions, worker o writer de relacions com a part d'aquesta PR.
- **#729 i #271:** helpers gp2 de #763 ja integrats; #271 tancada sense fusió, conserva antecedents. Aquesta branca promociona únicament els productors/consumidor del circuit que faltaven amb adaptació al PAY privat actual, sense copiar codi-drive. **El token de confirmació d'alta GRUP no és gp2** i no es pot considerar substituït per aquest canvi; l'eventual substitució és una UC/frontera de recuperació diferent.
- **Política d'enllaços V1 pendents:** decidir caducitat comercial de gp2, reemissió d'invitacions, temporalitat de compatibilitat i allowlist; inspeccionar enllaços enviats abans del cutover. Sense una finestra d'extinció aprovada no activar el flag.
- **Proves posteriors:** sobre checkout/CI natiu, `php -l`, proves PHP/JS, overlay privat i rutes; després MySQL WEB/SIF, doble callback, navegador real amb cookie/tab i fonts externes, Redsys sandbox, outbox SMTP, PDF/QR/AEAT. Qualsevol GO requereix decisió d'activació separada.

**Veredicte d'abast:** pont gp2 en **branca**, no en `main`; comportament legacy preservat per defecte; **UC-015 continua parcial**, sense GO fiscal ni funcional global. Els controls ajornats explícitament no bloquegen la revisió i integració del codi inert, però sí l'activació en entorn.
