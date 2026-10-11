# Arxiu històric de la PR #568

Aquest és el document original de la candidata #568. **No és la configuració de desplegament vigent**; la PR #578 governa el runtime PAY canònic. La capa `CheckoutOrigin.php` alternativa no s'ha d'integrar perquè duplicaria el contracte d'URLs de `PrismaPayUrls.php`. No activar 302, callbacks ni scripts a producció basant-se en aquest arxiu.

---

# Separació de confirmacions i pagaments WWW → PAY (11/10/2026)

**Estat: IMPLEMENTACIÓ PARCIAL, NO-GO per activar els redirects i la facturació real.**

Aquesta branca introdueix controls de seguretat de PAY i una política reutilitzable d'URLs.
**No desplega cap controlador de confirmació, no canvia callbacks en producció,
no copia codi ni credencials legacy, no activa Redsys ni la facturació.**

## Topologia i limitacions

- WEB prod: `www.prisma.cat`, BD actual `gestio` (futura `web` encara pendent).
- PAY prod: `pay.prisma.cat`, BD SIF `factures`; DocumentRoot HTTP `htdocs/public/`.
- DEV: `web-dev.prisma.cat` → `pay-dev.prisma.cat` (`web_dev`, `sif_dev`).
- PRE: `web-pre.prisma.cat` → `pay-pre.prisma.cat` (`web_pre`, `sif_pre`).
- TEST: `pay-test.prisma.cat` / `sif_test`; **cap WEB TEST independent confirmada**.
- `sif/public/` es copia dins `htdocs/public/`, no dins `htdocs/sif/public/`.
- El directori `codi-drive/` és **evidència / referència**, no un desplegament.
  No s'ha editat ni copiat automàticament al PAY.

## Fitxers proposats en aquesta branca

| Element | Funció | Activació |
| --- | --- | --- |
| `sif/public/.htaccess` | antiindexació, no-store, headers i denegació de fitxers sensibles, HTTPS 302 | Copiar a DocumentRoot PAY després de comprovar AllowOverride, SSL, mod_headers i mod_rewrite |
| `sif/public/robots.txt` | `Disallow: /` addicional; no substitueix X-Robots-Tag | Al mateix DocumentRoot |
| `web/CheckoutOrigin.php` | host PAY per entorn i ruta allowlist; `Prova` rebutjat; flag desactivat per defecte | Cal integrar-lo als productors d'URLs de la WEB nova, abans d'activar el flag |
| `web/tests/checkout_origin_test.php` | Proves pures de l'helper, sense BD ni Redsys | CLI PHP |
| `web/deploy/www-pay-compat.htaccess.example` | Exemple de redirects 302 GET/HEAD | **NO és un .htaccess actiu**; inserir només quan els receptors PAY estiguin provats |

### Integració del generador d'URLs

Exemple:

```php
require_once __DIR__ . '/CheckoutOrigin.php';
$urlPagament = CheckoutOrigin::url('pagament', $hashIdPag);
$urlPack = CheckoutOrigin::url('pagaments', $hashIdPag);
$urlFormulari = CheckoutOrigin::url('efectPagAuto');
```

Activació **per entorn** en configuració segura de servidor, no al navegador:

```dotenv
PRISMA_ENVIRONMENT=preproduction
PRISMA_PAY_CHECKOUT_ENABLED=0
```

Només quan s'hagin complert els gates, canviar a `PRISMA_PAY_CHECKOUT_ENABLED=1`
al canal WEB **de l'entorn corresponent**. El flag no canvia
`SIF_REDSYS_*_CUTOVER_ENABLED` i no autoritza per si sol cap cobrament.

## Inventari d'entrades

| Ruta de negoci | Destinació prevista | Condició especial |
| --- | --- | --- |
| `/confirmacio/{key}` | PAY confirmació curs | JS i AJAX actuals encara criden WWW; token legacy pot contenir `/`, `+`, `=` |
| `/pagament/{key}` | PAY pagament curs/taller | Validar token contra BD i saldo autoritatius |
| `/efectPagAuto/` | PAY POST curs | **No redirigir**: action directe i guard de checkout |
| `/packs/confirmacio/` i `/packs/confirmacio/{v2}` | PAY confirmació pack | Cookie `uc015_pack_confirmation` HttpOnly amb path AJAX; transferència de token per POST a PAY, cookie host-only PAY |
| `/pagaments/{key}` | PAY pack/grup | Desambiguar l'objecte real; gate i intenció SIF per source |
| `/efectPagGrupsAuto/` | PAY POST pack/grup | No redirigir POST |
| `/tallers/confirmacio/{key}` | PAY taller | AJAX/controller de taller i validació pròpia |
| `/tallers/efectuarPagament/` | PAY POST taller | No redirigir POST |
| `/regal/confirmacio/{key}` | PAY regal | Token amb TTL/CSRF i dades de comprador |
| `/regal/pagament/{key}` | PAY regal | Respectar gate gift SIF |
| `/regal/efectuarPagament/` | PAY POST regal | No redirigir POST |
| `/bescanvia/confirmacio/{key}` | PAY bescanvi | Diferenciar bescanvi sense càrrec d'un cobrament |
| `/tastets/confirmacio/{key}` | PAY confirmació tastet | Comprovar si el tastet és gratuït i el token UC-108 |
| `/descompte-amic/confirmacio/{key}` | PAY | Comprovar receptor real |
| `/descompte-curs-grup/confirmacio/{key}` | PAY | Comprovar receptor real |

**No desplaçar només per canviar el host:** ni els controladors JavaScript/AJAX
que escriuen inscripcions, ni les rutes públiques de cursos, packs, tallers, regal o bescanvi.

**PROVA:** `confirmacioProva`, `pagamentProva`, `efectPagAutoProva`,
`pagamentsProva`, `efectPagGrupsAutoProva`, qualsevol `*Prova` de regal/bescanvi
no es mapen a PAY de producció. Testar-los únicament en DEV/TEST protegits.

## Fonts concretes que falten connectar (legacy, no desplegable directament)

- `codi-drive/web-actual/.htaccess`: regles de confirmació i pagament
  porten en diversos casos `?key=$2` amb només un grup de captura.
  Cal revisar contra el codi PHP abans de corregir-les; no fer substitució cega.
- `codi-drive/web-actual/ajax/enviarInscripcio.php`: genera `www/pagament/`.
- `codi-drive/web-actual/ajax/enviarInscripcioPack.php`: genera `www/pagaments/`.
- `codi-drive/web-actual/ajax/enviarInscripcioTaller.php`: genera `www/pagament/`.
- `codi-drive/web-actual/js1619773569/mostrarInscripcions.min.js`:
  redirecció del navegador a `www/confirmacio/`.
- `codi-drive/web-actual/PagamentCursAutomatic.php`: actions
  `www/efectPagAuto/`.
- `codi-drive/web-actual/PagamentGrupAutomatic.php`: action
  `www/efectPagGrupsAuto/`.
- `codi-drive/web-actual/PagamentRegalAutomatic.php`: fallback
  a `www/regal/efectuarPagament/`; flag especial gift.
- `codi-drive/web-actual/pagina_confirmacio_grup_automatic.php`:
  POST/303 i cookie de pack actualment a WWW.
- `codi-drive/web-actual/js1619773569/mostrarConfirmacio*.js` i
  `mostrarPagament*.js`: AJAX `https://www.prisma.cat/ajax/...`, que
  **no es poden reutilitzar a PAY** assumint CORS o cookies compartides.
- `codi-drive/web-actual/pagina_efectuar_pagament_automatic.php`:
  merchant callback legacy `www/realitzaPagamentAutomatic.php`,
  URL OK/KO a WWW.
- `codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php`:
  separació ja parcial sota flags, però conserva callbacks legacy amb
  paràmetres per URL; no activar sense retirar o drenar correctament.
- `codi-drive/pay-prisma-cat-canvis-verifactu/`: candidats de checkout,
  però no incorpora el conjunt complet de pàgines de confirmació/AJAX.
- `sif/public/api/redsys/callback.php`: receptor SIF existent.
  Necessita POST real signat, estat i resposta HTTP contrastats en PRE.

## GATES obligatoris per fer el canvi de host

1. **Receptors PAY i dades:** portar els controladors i AJAX transaccionals
   a PAY amb consulta autoritativa a BD o API autenticada, sense copiar
   una sessió WWW assumint que també existeix a PAY. Evitar habilitar
   CORS indiscriminadament.
2. **Tokens i packs:** tokens curs/regal/tastet compatibles; pack v2:
   navegador fa POST directament a PAY, PAY valida, posa una cookie host-only
   segura i HttpOnly amb path del seu AJAX i fa 303 a la URL neta **PAY**.
   No compartir cookies de sessió amb tot `.prisma.cat`.
3. **Redsys:** verificar `DS_ORDER`, import, terminal, codi comerç, signatura,
   intenció i idempotència; generar `DS_MERCHANT_MERCHANTURL` directament a
   `https://pay.../api/redsys/callback.php` per a les **noves** ordres.
   `DS_MERCHANT_URLOK` i `URLKO` han de resoldre en PAY. Conservar
   els receptors WWW d'ordres ja emeses fins drenar-les.
4. **Factura/cobrament:** un callback vàlid no ha d'emetre dues factures ni
   repetir assentaments; l'ordre i la clau idempotent han de comparar payload,
   import, moneda, estat i titular de la intenció autoritativa.
5. **Preproducció real:** 2xx/4xx/5xx correctes, POST directe,
   callback duplicat/tardà, prova de refresc i reintent, pack, taller,
   regal, bescanvi, pagament parcial si escau; cap error CORS/CSP;
   secrets fora del webroot; HTTPS i bloqueig d'extensions sensibles.

**GO només amb evidències i validació formal.** Proves pures o PR verds
no equivalen a prova d'Apache real, FTP, Redsys, MySQL o AEAT.

## Ordre de desplegament reversible

1. Copiar la seguretat `sif/public/.htaccess` i `robots.txt` a PAY-DEV;
   comprovar que Apache carrega les directives i no genera errors 500.
2. Verificar cabeceres i rutes existents `/api/...` en HTTPS.
   Evitar bucles HTTPS si Comvive acaba TLS davant Apache.
3. Implantar receptors de confirmació i pagament PAY-DEV amb AJAX same-origin.
4. Integrar `CheckoutOrigin::url()` als productors de URLs/POST/correus
   de WEB-DEV i provar amb flag 0; després flag 1 només DEV.
5. Canviar noves ordres Redsys perquè l'endpoint SIF rebi el POST a PAY-TEST/PRE,
   sense redireccions. Comprovar drenatge i replays.
6. Repetir PRE → PROD amb acta GO; primer generar nous enllaços directes
   des de WWW, **després** inserir les regles 302 GET/HEAD del fitxer example.
7. No passar a 301 fins que tots els fluxos i els enllaços externs antics
   tinguin cobertura verificada i s'hagi definit política de caducitat.

### Rollback

Desactivar `PRISMA_PAY_CHECKOUT_ENABLED` només per a nous enllaços,
retirar les regles 302 introduïdes al WWW i mantenir receptors antics
d'ordres en curs. **No** apagar callback PAY/WWW si Redsys ja ha emès
ordres que hi apunten. No executar dues lògiques de cobrament
sobre el mateix `DS_ORDER`; reconciliar amb SIF abans de reintentar.

## Proves reproduïbles sense xarxa

```sh
php -l web/CheckoutOrigin.php
php -l web/tests/checkout_origin_test.php
php web/tests/checkout_origin_test.php
```

Proves HTTP manualment només amb tokens sintètics i hosts de DEV/PRE:

```sh
curl -k -I https://pay-dev.prisma.cat/robots.txt
curl -k -I https://pay-dev.prisma.cat/.env
curl -k -I https://pay-dev.prisma.cat/test.sql
curl -k -I https://pay-dev.prisma.cat/api/redsys/callback.php
```

Esperat: header X-Robots-Tag/no-store en 200/4xx, bloqueig 403
dels fitxers sensibles, i absència de 301, CORS o redirecció externa
en el callback. `-k` només per diagnòstic tècnic; la validació
definitiva ha de comprovar TLS sense `-k`.

## Estat declarat d'aquest lot

- **Implementat al repositori:** seguretat HTTP PAY, robots, helper URLs,
  plantilla 302 de WWW i runner pur.
- **No acreditat:** aplicació FTP, Apache viu, callbacks reals, formularis
  amb host PAY, mails, compatibilitat de cookies/AJAX, E2E, migracions BD,
  certificat PRE, controls fiscals i facturació real.
- **Prohibit concloure:** “WWW/PAY separats en producció” o “Redsys migrat”
  sense evidència dels gates anteriors.

## Evidència local real: PHP + Apache 2.4.68

Executat el 11/10/2026 sobre una còpia local temporal, **sense tocar cap servidor PrisMa**.

- Fitxer `web/CheckoutOrigin.php`: `php -l` PASS; Git blob SHA provat
  `f74f08432cba036d6d84a91477fdf96aa131dd63`.
- Fitxer `web/tests/checkout_origin_test.php`: `php -l` PASS;
  `18 PASS, 0 FAIL`; Git blob SHA provat
  `0387cb552b9f2b3716a2a4feea96342e14980121`.
- Fitxer `sif/public/.htaccess`: SHA exacta provada
  `2dd77b4c43283197f2a6abd51f46c7919c253ccf`.
- Apache `Syntax OK` amb `mod_headers`, `mod_rewrite`,
  `mod_authz_core` i `AllowOverride All` sobre un DocumentRoot simulat.
- `GET /robots.txt`: 200 + `X-Robots-Tag: noindex, nofollow, noarchive`
  + `Cache-Control: private, no-store, max-age=0, must-revalidate`.
- `/.env`, `/test.sql`, `/private/key.pem`: **403** amb els headers.
- `/api/redsys/callback.php` fictici: 200 sense rewrite al host local
  (únicament comprova que la regla no el bloqueja, no processa Redsys).
- Amb host `pay-dev.prisma.cat` i HTTP: GET/HEAD **302** al mateix host HTTPS; POST HTTP a `/api/redsys/callback.php`: **403 sense redirecció** per no perdre el body.

Aquests resultats **no** validen la configuració d'Apache Comvive,
el terminador TLS, PHP-FPM, cookies, l'accés a BDs ni la signatura Redsys.
Cal repetir en PAY-DEV/PRE real abans de copiar a producció.

### Smoke Apache de la plantilla WWW (encara NO activa)

Còpia exacta del blob `df73cc50f4157cb1af40e108f0171ff6dbbf7b04`
provat amb Apache 2.4.68, sobre un host simulat `www.prisma.cat`:

| Petició sintètica | Resposta | Resultat |
| --- | --- | --- |
| GET `/confirmacio/curs/ABC+/DEF==?camp=ok` | 302 a PAY amb path i query intactes | PASS |
| HEAD `/pagament/ABC==?x=1` | 302 a PAY amb query intacta | PASS |
| POST `/confirmacio/curs/ABC+` | 404 del servidor simulat, **sense redirect** | PASS |
| GET `/packs/confirmacio/v2.XYZ` | 404 del servidor simulat, **sense redirect** | PASS (cookie encara pendent) |
| GET `/pagamentProva/TEST` | 404 del servidor simulat, **sense redirect** | PASS |
| GET `/regal/confirmacio/X` | 302 a PAY | PASS |
| GET `/tastets/confirmacio/X` | 302 a PAY | PASS |
| POST `/efectPagAuto/` | 404 del servidor simulat, **sense redirect** | PASS |

L'HTTP 404 només expressa que el DocumentRoot sintètic de prova **no té
controladors legacy**; no s'ha validat el flux funcional, ni el comportament
quan es combina el fragment amb el `.htaccess` complet de producció.
