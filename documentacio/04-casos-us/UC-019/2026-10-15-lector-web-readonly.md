# UC-019 — port selectiu del lector d'inscripcions WEB (15/10/2026)

**Tall `main`:** `d2ce24affc851bea13b449323e6aaa77aab842ba`. **Estat:** implementació i test offline en branca; **NO-GO** de cutover, PRE i PROD. Sense merge, FTP, migracions ni flags.

## Regla i dependències

UC-019 valida administrativament una inscripció USOC (`TIPUS_DESC=4` i `VALID_DESC`: 0 pendent / 1 acceptada / 2 denegada). No acredita automàticament afiliació, no emet factura, no cobra i no aprova finançament de l'entitat. La font i vigència de l'acreditació, la prova documental i la seva custòdia continuen pendents. La distinció USOC ordinari / personalitzat finançat és a **#900 en branca**, no aprovada per fusió al tall; cal revalidar les decisions integrades abans de qualsevol activació. Respectar `AGENTS.md`, el registre/protocol de decisions i DEC-FRAC-2026-10-11.

El camí és `intranet/js/alumnes-validar-descomptes.js` → `POST /ajax/alumnes/sendMsgValidatCurosDescomptes.php` → **503 incondicional**, abans de qualsevol sessió/BD. El cos preparatori demanaria al SIF `begin_validation_decision`, llegiria el WEB, aplicaria la decisió legacy i cridaria `complete_validation_decision`; **no és executable** ni té totes les dependències. La persistència SIF (`REQUESTED`, `COMMITTED`, `REVIEW_REQUIRED` i la protecció de concurrència) està integrada per **#818 MERGED**, però les proves MySQL/HTTP, el cutover i l'SMTP segueixen pendents.

## Procedència i classificació

| Element | Evidència | Classificació |
| --- | --- | --- |
| `codi-drive/intranet-actual/LegacyDiscountValidationLookup.php` | blob `d101b978d93a3ccccfdd64799635c8c51fbb5b37`. Llegeix `inscripcions` amb `parametres-connexio-intranet.php`, però la propietat de les inscripcions és WEB | **Substituït/adaptat**, no copiat literalment |
| `intranet/LegacyDiscountValidationLookup.php` | nou lector `isUsoc()/enrollment()` amb `ConnexioWeb`, SELECT parametrizat, `LIMIT 2`, exactament una fila, valors validats | **Adaptat i publicat en branca**, sense activar el 503 |
| `intranet/ConnexioWeb.php` | blob `20c4b36e4fda1b1de658942d59f37e808f306ade` | **Ja consolidat**, no modificat |
| `intranet/InvoiceReadDatabaseConnection.php` | blob `bf7e41629cb654bcf06f91af7b86f33c326efe63` | **Ja consolidat**. Connexió físicament fixada i només lectura a development/test |
| `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` | blob `453bae55207bd2e7ab85b289fb27131342102afc` | **Ja consolidat però desactivat** (503) |
| `original/`, `codi-drive/` | fonts històriques | **Immutables**, sense canvis |
| `SifInternalUsocClient.php` | propietat de la PR **#900 OPEN/DRAFT** | **Pendent de promoció per l'altre front**, no duplicat |
| JS requestId | branca `audit/uc019-validacio-reintent-idempotent-20261015`, head `a3cd2b78d6254b250d93550f366b04af44191c39` | **Implementat en altra branca**, no integrat ni modificat |
| Terms/snapshot #143 | issue **#708 OPEN** | **Pendent de determinar/reconciliar**, no recuperar polítiques antigues |
| Imports UC-013 | PR **#867 OPEN/DRAFT** | **A càrrec d'altre front** |
| SMTP PACK/REGAL | PR **#902 OPEN/DRAFT** | **Altre circuit**; no confondre amb email d'afiliació |

Aquest port conserva la forma de consulta del llegat, però canvia el destí físic segons la separació de BDs WEB/INTRANET. Una diferència de l'origen és intencional; tampoc s'ha restaurat cap mutació GET, secret o writer fiscal antic.

## Proves del lot

- PHP 8.4.24 local: `php -l` del lector **PASS**; `php -l` del test **PASS**.
- `php intranet/tests/uc019-legacy-discount-lookup-pure.php`: **12 PASS / 0 FAIL** sobre el candidat local, que es contrastarà amb el blob publicat; sense MySQL ni xarxa. Localment s'ha usat un stub mínim de `ConnexioWeb` per carregar el test pur perquè aquesta màquina no té l'extensió `mysqli`; el fitxer test versionat usa el `ConnexioWeb` real present al checkout.
- **NO EXECUTAT:** connexió WEB real, SELECT MySQL 8, dues connexions concurrents, rols/sessió/CSRF, HMAC, HTTP, notificacions/SMTP, cobertura després del commit WEB i reintents, i E2E DEV/PRE/PROD.

## Gate pendent de la UC

Abans de retirar el 503 cal validar pàgina/menú/actors, font verificable d'afiliació, resposta després del commit WEB i fallada abans del `COMMITTED`, replay d'ID durable després de recàrrega, outbox vs SMTP de la mutació llegat, índex físic únic per `REQUESTED`, lector WEB per entorn i prova E2E. `ConnexioWeb` no és una via de producció: actualment falla tancat fora de DEV/TEST; modificar aquesta política és una tasca/autorització diferent. No activar flags ni migrar des d'aquesta PR.

**SUPERADA PER aquest tall:** qualsevol frase antiga que presenti #818 encara com a DRAFT/no fusionada. **No superats:** els NO-GO de cutover, SMTP, permisos, evidència d'afiliació i entorns. Conservar documents històrics sense promoció cega.
