# UC-116 · Secretaria, consulta i decisió de justificants privats

**Data:** 17/10/2026. **Base de composició:** PR #1049 @ `fcf21879006a4685ba58cd8cbd0f9cbce8799f3c`, que depèn de #972 i #958. Main comprovat a l'inici `e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`. **Implementat en branca, no integrat; DRAFT / NO-GO.**

## Objecte i decisions

Conservades DEC116-01…05 del dossier històric: Secretaria ha de decidir manualment; autorització granular de CONSULTAR/DECIDIR per expedient, rols diferenciats, no cobrar pendent, denegació conserva la matrícula i prepara oferta AP/ordinària. No es creen permisos automàtics. La política dels tres mesos i final de mes de #972 no es redefineix. `documentacio-pendent-validacio/` és històric, no es promociona.

## Rutes implementades (sense solapament)

- `intranet/uc116-revisio-justificants.php`: pàgina independent del circuit UC-019/USOC, sessió rerevalidada amb `inc/comprovarSessio.php`, actor actual de `SifAuthenticatedActor`, rol restringit via `SIF_UC116_SECRETARIA_ROLES`, CSRF propi i no-store.
- `intranet/js/uc116-secretaria.js`: llistat per grants vigents, consulta per matrícula, preview metadades, descàrrega amb Blob efímer, acceptació/denegació manual i request_id UUIDv4 conservat per reintents. Text de sortida mitjançant textContent, no HTML dinàmic de fonts externes.
- `intranet/ajax/uc116-justificants.php`: únic receptor POST, XHR, origin/host DEV o PRE explícits, sessió/rol actual, CSRF; resolució no retorna preu aplicat sinó `projection_status`. Descàrrega com attachment, SHA-256/MIME/mida rellegits, no URL pública ni nom original.
- `intranet/Uc116CaseLookupClient.php`: POST HMAC propi, nonce nou, TLS, host PAY mateix entorn, path constant /api/discount-evidence/case.php, sense redirects ni secrets al navegador.
- `sif/public/api/discount-evidence/case.php`: consulta privada de l'expedient i cua de màxim 25 resultats; HMAC abans de SQL, `UC116_DOC`, categories 5–8, grant `READ_EVIDENCE` vigent més rol configurat i actor concret. Cap metadata personal, ruta física o bytes exposats al navegador. `preview/download/resolve` tornen a comprovar l'autorització per cas mitjançant l'API pròpia de #972. A `main`, el handler UC-019 de descomptes és exclusivament USOC i no es reutilitza.

## Errors i recuperació

- Sense rol, actor, sessió, CSRF, grant, origen o configuració: 401/403/503, cap document.
- Cas absent/ambiguous o estat no pendent: 409/503; mai inventar UUID_VALIDATION ni tornar a uploads públics.
- Descàrrega: no lliurar si SHA-256, mida o MIME no coincideixen; backend reforça controls del SIF.
- Decisió amb hash de preview obsolet, actor revocat o estat canviat: 409; resultat HTTP incert obliga a repetir **el mateix** request_id, hash i decisió. No generar una segona decisió.
- Decisió enregistrada SIF: `PENDING_PROJECTION` fins execució de #1049; sense canvi directe de WEB, SMTP ni cobrament.
- La pàgina no és encara un link del menú principal: el menú de Secretaria és compartit amb fronts UC019/UC111. Ruta directa preparada però cap desplegament.

## Configuració i proves

Per habilitar **posteriorment i només amb ordre explícita**: `SIF_ENV=development|preproduction`, `SIF_UC116_SECRETARIA_ENABLED=1`, `SIF_UC116_SECRETARIA_ROLES`, `SIF_UC116_INTRANET_ORIGIN` (exactament https://intranet-dev.prisma.cat o https://intranet-pre.prisma.cat), `SIF_UC116_INTR_KEY_ID/SECRET` (corresponents al PAY del mateix entorn), matriu `SIF_UC116_ROLES_BY_ACTION_JSON`, grants per actor/expedient i permisos d'accés. **Cap flag ni grant creat per aquesta PR.**

Proves versionades `intranet/tests/uc116_secretary_private_boundary_pure.php` i workflow `uc116-secretary-private.yml`: env i host fail-closed, XHR/CSRF, ID, HMAC i nonce. A més, test local de contracte simple 32 assertions PASS, **no equivalent a executar el runner GitHub contra les fonts completes**; el resultat CI del HEAD s'ha de consultar. Sense MySQL, cookies reals, navegador, SMTP, permís de fitxer, cURL o E2E; respectat ajornament.

**Altres pendents UC-116:** enllaçar WEB `uc116-upload.js` amb #950/#963, integrar doble gate de cobrament #996, consum comercial de #1049, acceptació autenticada de la nova oferta després de denegació, avisos genèrics, permisos per categoria, retenció de final de mes, còpies històriques/aliases/backups i proves de DEV/PRE. Aquesta via de Secretaria és codi real en branca, no GO ni cas completat.