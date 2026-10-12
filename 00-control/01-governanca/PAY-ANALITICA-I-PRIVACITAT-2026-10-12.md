# Analítica, tercers i tokens al navegador PAY

DEC-PAY-PRIVACY-2026-10-12-01 — ACORDADA per Meriem el 12/10/2026.
Font: opció explícita «Només mètriques internes (Recommended)» en aquesta sessió.
Autoritza política/preparació tècnica; no fusió ni desplegament.

## Contracte de dades

| Ús | Dades permeses | Dades excloses |
| --- | --- | --- |
| Mètriques internes | Recomptes/durades agregats per dia, entorn, canal, resultat i codi d'error sanititzat | URL completa, fragments, tokens, cookies, dades personals, imports individuals, UUID fiscals/econòmics, DS_ORDER i signatures |
| Ledger/auditoria | Dades necessàries del contracte SIF existent, amb permisos/custòdia vigents | No reutilitzar ni exportar com a tracking publicitari |
| Analítica/Ads al navegador | Cap carregador ni esdeveniment extern, encara que hi hagi consentiment WEB | GA, GTM, Ads, píxels i replay de sessions |
| Redsys | Formulari signat i dades operatives del contracte vigent | No afegir tracking ni considerar el retorn visual com a cobrament confirmat |

Cap nou collector/BD de mètriques implementat. No hi ha conversions
server-to-server aprovades. La WEB conserva el seu contracte actual; aquesta
decisió no valida retroactivament el seu consentiment.

## Implementació canònica

- 18 plantilles identificades per `pay-web-routes.php`: sense Analytics/Ads,
  Kit remot o Google Fonts. jQuery 3.5.1, Bootstrap 4.5.0 i Font Awesome Free
  7.3.1 SVG+JS serveixen per rutes PAY pròpies, amb versió/procedència fixades.
- `PayBrowserPrivacy` emet CSP per entorn: recursos/connexions a PAY i WEB
  del mateix entorn; formularis a PAY i Redsys de l'entorn. TEST no inventa
  un WEB TEST. Apache afegeix una segona CSP més ampla; la política PHP
  restrictiva també s'ha de verificar efectiva al hosting.
- `unsafe-inline` es manté pel legacy: no és una certificació anti-XSS.
  Retirar-lo exigeix nonces/hashes i auditoria del HTML/AJAX heretat.
- Set fronteres: confirmació/pagament curs, pagament agrupat, confirmació
  taller, confirmació/pagament regal i bescanvi. GET amb token al path -> cookie
  host-only `Secure/HttpOnly/SameSite=Strict`, path AJAX restringit -> `303`
  sense render de URL sensible. Fragment -> neteja -> POST same-origin -> cookie.
- `?view=` és un selector públic aleatori de 16 hexadecimals, **no un bearer**.
  Cada visita té cookie pròpia; dos tabs no se sobreescriuen. Sense cookie
  no hi ha accés. Els consumidors ignoren tokens antics de query i continuen
  autenticant/desxifrant al servidor segons el contracte anterior.
- Cookies de sessió: no s'inventa la vigència funcional del token. El límit
  de cookies del navegador fa fallar sense cookie; sessions amb molts enllaços
  poden requerir custòdia server-side/neteja posterior.
- Retorns Redsys sense correu a l'URL; GET/HEAD amb query heretada -> `303` net.
  POST/callback bancari es conserven; no s'usen com a analítica.
- Bundles PAY `pay-privacy-1`; manifests i allowlists inclouen dependències.
  HTML/JS/router/consumidors es despleguen com una única release.

## PR anteriors i límits

**#612:** PAY recupera icones Free SVG+JS amb fitxer local 7.3.1, no amb Kit.
No portar-hi el seu test de Kit remot. WEB pot tenir contracte separat.
Render d'icones AJAX, fletxes footer, modal Bootstrap i CSS: pendent de navegador.

**#271:** head revisat `9844c88b40909f9b4ae64872cf2a97f93e8a5461`, a
`codi-drive/web-actual/`, amb URLs fixes WWW/dependències no promogudes.
No fusionar en bloc. Aquesta candidata porta transport a `web/` + `sif/`;
**no implementa ni activa el contracte gp2 complet**. Pendent: autenticació
IV+payload, producers d'email PAY amb fragment, TTL, allowlist/cutoff legacy,
confirmació GRUP i reemissió. L'AES legacy conserva les limitacions anteriors;
HttpOnly no les corregeix. PACK v2/tastets conserven transport específic existent;
no s'afirma que totes les variants tinguin cookie nova.

El primer GET legacy encara pot deixar bearer als access logs de servidor/proxy.
Netejar navegador no esborra logs previs. Cal redacció/restricció dels logs i
producers de links nous per tancar el risc. No publicar PHP sueltos que evitin
el gateway i les seves capçaleres/intercanvi.

## Evidència i portes pendents

PASS local PHP 8.3.6/Node 24: contracte 18 pàgines, sintaxi bundles, frontend
WEB, 39 renders reals amb dependències sintètiques DEV/PRE/PROD; HTTP de 7
fronteres, cookies/303, dos tabs lògics, replay, refús d'origen/query i retorns.
Sense dades/pagaments reals. El transport no prova l'autorització de negoci
ni la criptografia legacy.

**Navegador real NO EXECUTAT:** Playwright no ha pogut instal·lar Chromium;
descàrrega truncada. No declarar PASS de xarxa, CSP del navegador, render,
rendiment, mòbil o hosting. Prova preparada: `pay_browser_network_test.cjs`.

Abans d'integrar/activar: navegador amb consentiment absent/acceptat i cookies
antigues; tokens alterats/caducats i multi-tab; E2E PACK/GRUP i Redsys; CSP
efectiva Apache/hosting; promoció/cutover gp2 coordinat; banc per entorn i logs.
Flags, imports, facturació, BD i AEAT no s'han activat/modificat.

DOCUMENTAT/IMPLEMENTAT a candidata; PROVAT/VERIFICAT local parcial; DESPLEGAT: no.
La PR encara no és contracte integrat a `main`. #271/#612 continuen obertes.


## Estat contrastat després de la integració — 12/10/2026

#700 consta **MERGED** al commit `091c5750982862c9699f5a4df77d932e7b1c302a`, present en la fotografia main `90d562577df65b283eaba74b1995cb19bdfba7ae`. Les expressions anteriors de «candidata», «no main» o «no fer merge» descriuen el tall històric de preparació; no són l'estat actual de la PR integrada.

Fonts #666/#678 tancades administrativament amb 174 rutes preservades; revisió de deltes i verificació d'entorn pendents a #726. Font d'icones #612 arxivada amb 50 rutes i pendents a #727; no restaurar Kit remot a PAY. **#271 continua oberta**, gp2/IV+payload/TTL/productors/cutoff/reemissió sense promoció completa. [Auditoria i manifest](../04-auditories/2026-10-12-pr-antigues-vuitena-passada.md).

La integració no acredita HAR de navegador, CSP efectiva al hosting, E2E Redsys/MySQL, propietats criptogràfiques legacy ni desplegament. No s'han reexecutat tests funcionals en aquesta auditoria ni s'activen flags. Conservar els límits de les evidències històriques; no convertir-los en PASS del main actual.
