# UC-019 — auditoria independent de validació d'afiliació USOC i correcció de reintents

**Tall auditat:** 15/10/2026. **main fixat:** `d2ce24affc851bea13b449323e6aaa77aab842ba`. Repositori `orgmeriemprismacat-del/verifactu`. Abast estricte: validació manual de descompte/afiliació, traça SIF, pont INTRANET i la dependència immediata de la qualificació USOC. **Estat: PARCIAL / NO-GO de cutover, PRE i PROD.** No equival a desplegament ni a prova MySQL.

## Regla funcional contrastada

UC-019 resol la decisió d'un operador autoritzat sobre una inscripció marcada USOC (`TIPUS_DESC=4`), amb `VALID_DESC=0` pendent, `1` acceptada o `2` denegada. La decisió en si **no** crea cobrament, factura ni dret a finançament. UC-019a/b i UC-013 gestionen l'emissió posterior quan correspon. `TIPUS_DESC` i `VALID_DESC` són marcadors del llegat, **no prova automàtica d'afiliació real, vigència ni autorització de l'entitat**. Cal determinar la font d'acreditació, l'evidència mínima, la vigència, la consulta/retenció i el responsable de la validació abans d'obrir el flux al públic.

La separació entre **afiliació USOC ordinària** i **curs personalitzat amb pagador entitat** és treball **en branca** a la PR #900, amb decisió `DEC-USOC-JASOM-SALDOS-2026-10-15-01` només en aquesta branca al tall. No elevar-la a regla **integrada a main** ni convertir automàticament una inscripció històrica `TIPUS_DESC=4` en finançament d'entitat. Conservar la regla de fraccionament vigent i la distinció entre descompte i dos pagadors de `DEC-FRAC-2026-10-11`. Cap política fiscal nova aprovada en aquest lot.

## Recorregut comprovat, estàticament i per fitxer

1. **Pantalla històrica** `/alumnes/validar-descomptes/`: mostra inscripcions pendents (`cnsAlumnDescNoValidat`). En el codi canònic hi ha `intranet/js/alumnes-validar-descomptes.js`, però **no** hi ha la pàgina canònica completa `intranet/alumnes-validar-descomptes.php` ni acreditació del seu menú, de la meta CSRF, de l'actor ni de l'estat real del navegador.
2. **Productor del POST**: JS envia al mateix origen `/ajax/alumnes/sendMsgValidatCurosDescomptes.php` amb `idInsc`, `verificat` (0/1), `csrfToken`, `requestId` i `responseFormat=json`; la variant de resguard de docent novell és **UC-111**, no s'ha modificat.
3. **Canal canònic real avui**: `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` retorna **HTTP 503 JSON abans de cap include, sessió, actor, SQL o mutació** i sense flag de sortida. Així es manté en aquest lot. La resta del fitxer és codi staged **inaccessible**, no un circuit funcional desplegable.
4. **Recorregut staged sota el 503 (no executable)**: GET de sessió, rol d'edició `/alumnes/validar-descomptes/`, CSRF, `SifAuthenticatedActor`; `DiscountValidationRequestMemo` lliga request/actor/inscripció/resultat; client intern SIF signat demana `begin_validation_decision`; només després llegiria el `LegacyDiscountValidationLookup` i aplicaria `Intranet::sendMsgValidatCurosDescomptes` al WEB llegat; `complete_validation_decision` confirma el journal SIF. Falta promoció **revisada** de dependències d'intranet i prova real de la transacció inter-BD.
5. **API SIF present a main**: `sif/public/api/usoc/manage.php` valida POST, signatura interna/HMAC i rol USOC, inicia/completa via `UsocValidationDecisionService` + `UsocValidationDecisionRepository`. La persistència és `usoc_validation_decision`, amb `REQUESTED`, `COMMITTED` i `REVIEW_REQUIRED`. L'índex `ACTIVE_ID_INSC` únic i la columna generada es comproven per inspector de només lectura. La migració és al repositori, **NO aplicada** per aquest lot.
6. **Conciliació**: begin cerca primer `requestId` existent, abans de rebutjar un TIPUS_DESC ja reclassificat de 4 a 0/1 després d'una denegació. Només una denegació inequívoca amb `VALID_DESC=2` es pot conciliar. Canvi inesperat de tipus/estat, solapament o deriva d'un COMMITTED => conflicte/revisió, sense fingir èxit.
7. **Consumidors posteriors**: `LegacyUsocSnapshotRepository`, `UsocIntentSnapshotValidator`, staging i constructors de factures USOC consumeixen només els marcadors i snapshots coherents. No són la font d'acreditació de l'afiliació. SMTP de la mutació llegat i possible outbox **NO traçats end-to-end**; no autoritzar enviament des del 503. La PR #902 tracta consumer de pagaments PACK/REGAL, no implementa aquesta comprovació d'afiliació.

## Errors, reintents i recuperació

- **401/403/405/422 previs al canvi:** sessió/rol/CSRF/mètode/dades invàlides; la nova UI pot oblidar el requestId i permetre una petició corregida.
- **Timeout, xarxa, 409, 503 o 5xx incerts:** no suposar que la mutació no ha passat. La UI conserva el **mateix** requestId per a la **mateixa** inscripció i el **mateix** resultat mentre no hi ha èxit o rebuig inequívoc. Un canvi de resultat queda bloquejat fins a consultar/reconciliar el journal. No fer un segon càrrec o factura.
- **Èxit tipificat després de COMMITTED:** es pot oblidar l'ID i obrir una operació posterior; el memo del servidor impedeix replay d'altre actor/inscripció/resultat i exigeix estat durable SIF.
- **Límit conscient del fix:** el requestId es conserva només durant la vida de la pàgina; **una recàrrega o nou navegador el perd**. Cal recuperar l'estat/ID des del journal durable, i comprovar actors i duplicats amb MySQL abans d'habilitar. El fix de frontend NO converteix el 503 en executable.
- **SMTP ambigu després de la mutació WEB:** no hi ha garantia de lliurament únic al canal bloquejat; no repetir la mutació com a mecanisme de reintent de correu. Auditoria separada del productor/outbox/transport abans del cutover.

## Classificació canònic / codi-drive / original (aquest tall)

| Ruta o peça | A main | Diagnòstic / decisió de promoció |
| --- | --- | --- |
| `sif/public/api/usoc/manage.php` | Sí, blob `928d15b4a27e34406383692455db291822413d56` | **Ja consolidat** per accés intern, no verificat a hosting |
| `sif/src/Service/UsocValidationDecisionService.php` | Sí, blob `e183adca94e3e92f26251b83835a654424f5bc56` | **Ja consolidat**; serialització i deriva, manca MySQL real |
| `sif/src/Repository/UsocValidationDecisionRepository.php` i `sif/src/Database/UsocValidationSerializationSchemaInspector.php` | Sí | **Ja consolidats** des de #818, sense DDL executat |
| `intranet/DiscountValidationRequestMemo.php` | Sí, blob `ad541f299599a8ed395f9f008650d482dee339cc` | **Ja consolidat**; test PHP real offline 17/17 en aquesta auditoria |
| `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` | Sí, blob `453bae55207bd2e7ab85b289fb27131342102afc` | **Adaptat i consolidat però desactivat** (503). No restablir GET llegat de `original/` |
| `intranet/js/alumnes-validar-descomptes.js` | Sí, blob base `42e4823e544496cfb873edffc9143ac1da3ea516` | **Adaptat** respecte a codi-drive (mateix origen i JSON); aquest lot corregeix requestId a branca (nou blob `8e80c5166f57e43585294d3c661bebab24f0fcf4`) |
| `intranet/SifInternalUsocClient.php` | No al tall | **Pendent de promoció: #900** (OPEN/DRAFT); no duplicar |
| `intranet/LegacyDiscountValidationLookup.php`, `ConnexioMoodle*.php`, `Date.php`, pàgina/menu/CSRF | No acreditats com a paquet canònic complet | **Pendent de determinar/promocionar selectivament** després de rol, secret, include i prova de dependències |
| `sif/src/Service/UsocFinancingTermsStateHasher.php` | Sí, blob `033ca788268b95108e019062f6fa50d794091f01` | **Ja consolidat** per #632: decimals textuals exactes, no recuperar float antic |
| `sif/src/Service/UsocIntentSnapshotValidator.php` | Sí, blob `34b13306c9a127045bbe4a5fb61ecf19fc35e95d` | **Ja consolidat** per #641, sense atribuir-li el wiring complet |
| `UsocFinancingTermsRepository/Service` de #143 | No verificats a main | **Pendent de determinar** a #708; no restaurar polítiques econòmiques històriques sense decisió |
| `sif/src/Repository/UsocFinancingCaseRepository.php` | Sí amb comparacions float antigues | **Substitució en branca #867**, no crear una correcció competidora |
| `codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatCurosDescomptes.php` | Font de comparació, blob `a8ff0df3782e5e2cf53400cc48f9c044804427af` | **Substituït/adaptat** per endpoint canònic; immutable |
| `original/intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` | Font original, blob `69258e6048c7128a39120ce1519308b5595ae26a` | **Substituït**, feia GET/mutació directa; NO recuperar |
| `codi-drive/intranet-actual/js/alumnes-validar-descomptes.js` | Font de comparació, blob `dce06c04c5cb8b0ac476fc19b1ce482ef194fede` | **Substituït/adaptat**: URL PROD hardcoded i HTML de resposta no reintroduïbles |

## PRs, governança i SUPERADA PER (només vigència de l'estat)

- #818 **MERGED** sobre main abans d'aquest tall, head `00dbb9cffc095425009053925e0de3ebb9b948bf`; integració del memo, endpoint 503, JS i serialització. **SUPERADA PER aquesta revalidació la frase «#818 DRAFT/no integrat»** de `2026-10-13-consolidacio-validacio-usoc-637-759.md`; **no** queden superades les seves alertes NO-GO d'entorn/cutover. Fonts #288, #637, #759 no són noves candidates directes.
- #143 tancada administrativament **sense merge**; #708 segueix **OPEN** per mapatge dels 45 paths i deltes terms/snapshot/cutover. #632, #641, #250, #260 ja consten fusionades, però no impliquen UC completada.
- #900 **OPEN/DRAFT**, head `c0d48fb49dc6abadcfa1d24d4c45eba38b42b3bd`: separació comercial USOC, client intern i decisió documentada només en branca. No aplicar-la a main de manera implícita.
- #867 **OPEN/DRAFT**, head `2021e1031c1e86dfd1d1babcef700ec31dec5a67`: precisió d'import i replays de finançament en UC-013, evitar edició del mateix PHP.
- #902 **OPEN/DRAFT**, head `7bd5c3344b1dd2eb8cb10776cbb77b44ed3b34e1`: consumer SMTP PACK/REGAL, fora del cutover d'afiliació.
- Històric `documentacio-pendent-validacio/06-fitxes-funcionals/uc-019.md` i `.../07-uml-integrat/uc-019-validar-afiliacio-usoc.md`: **no promocionats com a contracte canònic sense revalidació**. Els seus diagrames de servei extern descriuen objectiu i no un verificador implementat.
- Referència obligatòria: `AGENTS.md`, `00-control/01-governanca/registre-decisions.md`, `00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md`, `DECISIONS-FRACCIONAMENT-2026-10-11.md`.

## Codi i proves d'aquest lot

**Només dos fitxers executables/tests nous en branca**, cap endpoint ni PR dependent modificat:

1. `intranet/js/alumnes-validar-descomptes.js`: requestId estable mentre el resultat és incert; rebutjos previs distints d'èxit; mateixa-origin; no canvia el flux de resguard UC-111.
2. `intranet/tests/uc019-request-id-retry.test.cjs`: proves Node V8 de resposta amb timeout, doble clic, canvi de decisió, 503 recuperable, 422 i 409.

Evidència específica `documentacio/05-proves-i-evidencies/UC-019/2026-10-15-reintents-offline.json`: **6/6 PASS** test Node, **17/17 PASS** memo PHP existent i lints (Node x2, PHP x2) **PASS** en còpies locals **byte idèntiques als blobs GitHub**, Node 22.16.0 i PHP 8.4.24. Execució sense BD, HTTP, SSL, correus, dades reals ni consumidors deployats.

**NO EXECUTAT:** runners `sif/tests/run-uc019-serialization-policy-pure.php`, `run-uc019-financing-hash-offline.php`, `run-uc019-intent-snapshot-offline.php` (necessiten tot el subset SIF/checkout); suite global, CI del HEAD, MySQL 8, dos processos, preflight físic, navegació i HTTP signat, SMTP, Redsys, factura/AEAT, E2E. Proves històriques declarades en PR no són proves del HEAD actual.

## Pendents per autoritzar el tall (separats)

**Codi/decisions:** confirmar font real d'acreditació USOC, justificants i caducitat; separar afiliació ordinària/finançament d'acord amb regla **integrada** posterior; encaixar #900 sense duplicació; promoure selectivament pàgina/session/CSRF/rol/lookup/client, i eliminar o adaptar SMTP directe del writer abans del tall; definir recuperació durable requestId després de recàrrega i fallada entre WEB commit i SIF COMMITTED; verificar terminologia i contracte F-120/F-122 i #708; decidir outbox vs SMTP del llegat sense dobles enviaments. **No obrir el 503 fins al cutover complet.**

**Dades/configuració/entorn:** revisar `usoc_validation_decision` i duplicats REQUESTED, generated column i índex amb preflight SELECT-only; confirmar migració autoritzada i escriptors quiets **en altra tasca**, sense aplicar-la aquí; HMAC/rol/CSRF i configs independents WEB/INTRA/PAY del mateix entorn; prova simultània a MySQL 8, canvi TIPUS_DESC 4→0/1, requestId creuat, timeout entre BD, replay postcommit, navegador/reload, SMTP capturat i consulta efectiva d'afiliació; evidència de PRE abans de plantejar PROD.

**Conclusió:** documentat i **implementat parcialment a main**, millora de reintent i regressió **implementades en aquesta branca**; UC-019 **NO VERIFICADA E2E i NO DESPLEGADA**. Aquest lot no fa merge, FTP, migracions, activació de flags ni canvis a `original/` o `codi-drive/`.
