# UC-009 — Candidat de panell intranet i mapa de dependències

Data: 09/10/2026. Branca: `feat/uc-009-intranet-panel-candidate-2026-10-09`. **No desplegar ni fusionar sense revisió/CI.**

## Fonts i comparació

**ORIGINAL:** el directori `original/intranet/` inspeccionat conté recursos, `inc/comprovarSessio.php`, `js/general_v5.js` i CSS general, però no les peces específiques `sif-registres-aeat` als nivells revisats (PHP de pàgina/bridge, JS i CSS). No interpretar aquestes còpies d'origen com a desplegament.

**ACTUAL PRODUCCIÓ:** **NO VERIFICAT**. Cap evidència de pàgina, menú `apartats`, build, desplegament, rols o versió real dels recursos en `intranet.prisma.cat`.

**DESENVOLUPAT:** el panell complet es trobava a `codi-drive/intranet-actual/`. La PR #213 conté actualitzacions de UI de `ENVIRONMENT/RELEASE_ID` i checks no bloquejants. Es recuperen només els fitxers nous/necessaris, no tot `codi-drive/` ni assets general compartits.

**FINAL:** overlay `intranet/` amb PHP/JS/CSS/bridge/client dedicat, integrat amb les API SIF #313/#316/#324 i autenticació real, proves amb rols, CSRF, preflight i reconciliació abans d'acceptació PRE.

## Inventari exacte de fitxers candidats

| Destinació al nou overlay | Font revisada | Justificació i dependències |
| --- | --- | --- |
| `intranet/sif-registres-aeat.php` | `codi-drive/intranet-actual/sif-registres-aeat.php` a PR #213, blob `54254f88f15e78fa70446f53ddc659724f63279a` | Pàgina específica nova. Requereix `inc/comprovarSessio.php`, sessió/rol READ, estils generals de l'original, JS/CSS específics |
| `intranet/js/sif-registres-aeat.js` | PR #213, blob `444a8b5289bb9fef563ace42cb6a00c3f98a92b9` | Accions summary/list/detail/preflight/reconcile, mateixa-origin, visualització `ENVIRONMENT/RELEASE_ID` i N/A de diagnòstics |
| `intranet/css/sif-registres-aeat.css` | `codi-drive` main, blob `49bd28c1f952c21e2d2c273d503c10a6fbd4368a` | Estils exclusius de la pantalla, sense duplicar CSS general |
| `intranet/SifInternalAeatClient.php` | `codi-drive` main, blob `c35d809407e77726e2b64aae0e55f109458c4719` | Client HMAC AEAT amb endpoint/signature específics. `intranet/SifInternalApiClient` compartit existeix, però `requestTo()` és privat i no exposa un mètode AEAT reutilitzable; **revisar posterior unificació segura**, no alterar el client d'altres UC |
| `intranet/ajax/sif/sifAeat.php` | `codi-drive` main, blob `402c67bf92838c0bcc339e7a35c0f135f5206b3c` amb adaptació | Bridge `POST` i CSRF; reemplaça extracció duplicada d'identitat per `SifAuthenticatedActor::fromUser()` compartit |
| `intranet/tests/test-uc009-panel-static.php` | nou contracte inert | Comprova existència, rutes, HMAC, CSRF, READ, accions, entorn/release i que no hi ha mutacions GET ni TLS sense verificar |

**Conservats sense copiar:** `original/**`, `codi-drive/**`, `sif/**`, `intranet/SifAuthenticatedActor.php`, `intranet/SifInternalApiClient.php`, `original/intranet/js/general_v5.js`, `original/intranet/css/general*.css`.

**No promogut:** `codi-drive/intranet-actual/preflight-sif-registres-aeat-menu.php`. És un diagnòstic CLI read-only que depèn del model `ConnexioIntranet`; no és una pàgina i no s'ha de publicar sense decidir la ubicació tècnica i el procés d'alta de `apartats`.

## Contracte de desplegament futur (no executat)

1. Integrar overlay sobre **còpia completa** de la intranet original (aquest repositori no conté el paquet executiu complet a `intranet/`), resolent `inc/comprovarSessio.php`, l'usuari serialitzat i els assets.
2. Configurar variables `SIF_AEAT_READ_ROLES`, `SIF_AEAT_RECONCILE_ROLES`, `SIF_INTERNAL_AEAT_URL`, `SIF_INTERNAL_AEAT_OPERATIONS_SIGNED_PATH`, `SIF_INTERNAL_API_KEY_ID` i secret privats; no exposar-los a HTML/JS.
3. Comprovar a PRE una sessió READ, una denegació sense READ, i una reconciliació només per READ+RECONCILE amb token CSRF; no hi ha permís implícit per consola.
4. Confirmar menú `apartats` sense duplicats ni escriptura per GET, amb consulta de base real i evidència. Sense certificar que està donat d'alta.
5. Fer E2E amb API SIF adequada i comparació dels checks requerits/N/A; revisar control d'errors i de protecció XSS.
6. Execució del contracte inert: `php intranet/tests/test-uc009-panel-static.php`, amb lint PHP/JS i suite focalitzada SIF. **Les proves existeixen en branca, no s'han executat en aquesta sessió.**

## Estat

- **Codi candidat:** IMPLEMENTAT EN BRANCA NO FUSIONADA.
- **Documentació:** contrastada amb originals/fitxers de procedència consultats.
- **Proves:** contracte escrit i verificacions estructurals de contingut; no prova PHP/HTTP/BD executada.
- **Desplegament i ús real:** NO VERIFICAT.
- **Producció AEAT:** NO-GO.


## Hardening selectiu 10/10/2026 — allowlist del bridge

A `intranet/ajax/sif/sifAeat.php` s'ha fixat el catàleg d'accions acceptades pel pont del navegador:
`summary`, `list`, `detail`, `preflight`, `reconcile`, `reconcile_evidence`.

Una acció desconeguda es rebutja amb HTTP 400 **abans** d'invocar `SifInternalAeatClient`. Això és una defensa en profunditat contra l'alta accidental d'una nova acció mutadora a l'API que encara no disposi de control CSRF específic al pont. `reconcile` i `reconcile_evidence` continuen exigint el token de sessió i el backend SIF continua aplicant READ+RECONCILE.

S'han afegit les dues assercions de contracte corresponents a `intranet/tests/test-uc009-panel-static.php`. Revisió estàtica de codi fet; **sense execució PHP/web ni E2E**. No moure a producció sense provar sessions reals, rols, CSRF i el camí HMAC.


## Transport HTTPS endurit (10/10/2026)

El client específic `intranet/SifInternalAeatClient.php` força explícitament `CURLOPT_SSL_VERIFYPEER=true`, `CURLOPT_SSL_VERIFYHOST=2`, `CURLOPT_FOLLOWLOCATION=false` i limita `CURLOPT_PROTOCOLS` al protocol declarat per la URL. HTTP només es permet per a `localhost`/`127.0.0.1`/`::1` si l'operador ha activat `SIF_INTERNAL_API_ALLOW_HTTP`; no s'amplia aquesta excepció.

El contracte estàtic `intranet/tests/test-uc009-panel-static.php` comprova explícitament les tres noves directives. **Sense prova TLS ni autenticació E2E executada**; la PR continua candidata i no desplegada.
