# DECISIÓ TRANSVERSAL — Analítica i confidencialitat a PAY

Data: 2026-10-12. Estat: **criteri aprovat; implementació parcial, desplegament NO-GO**.
Àmbit: `pay-dev.prisma.cat`, `pay-test.prisma.cat`, `pay-pre.prisma.cat`, `pay.prisma.cat`; compatibilitat temporal WEB→PAY.

## Política
- En pàgines de PAY no es carrega GA4, Google Ads, GTM, píxels de conversió, session replay ni scripts de màrqueting, independentment del consentiment preexistent a WEB.
- L'analítica funcional es fa al backend propi: comptatges/estats agregats de checkout, pagaments i incidències, evitant incorporar identificadors personals o fiscals. A WEB pot continuar l'analítica subjecta a consentiment, sense compartir URL/token de PAY.
- No transmetre a cap proveïdor analític noms, DNI/NIE, emails, IPs associades a identificadors de pagament, UUID_PAYMENT, UUID_FACTURA, DS_ORDER, imports vinculables, codis de regal, bearer, token d'inscripció ni URL completa del checkout.
- No usar `document.location` ni `page_location` per al tracking de pagament; tampoc `dataLayer` amb objectes de checkout.
- Redsys és un proveïdor necessari per executar el pagament, **no** una excepció d'analítica; el seu formulari i callbacks segueixen el contracte propi.
- Els assets executables (jQuery, Bootstrap, icones) han de passar a versions locals, pinnejades i auditades abans del GO. El Kit Font Awesome SVG+JS de #612 no s'autoritza en PAY. Els assets de WEB de confiança només temporalment amb CSP explícita i revisió de peticions.
- Amb el consentiment rebutjat, no es fan crides de màrqueting des de WEB; amb consentiment acceptat **tampoc** s'activen a PAY.

## Controls obligatoris de tokens
1. Mai bearer a path/query o `Referer` d'una pàgina renderitzada: enllaç preferent `/pagaments/#gp2...`; captura primerenca del fragment, `history.replaceState`, POST same-origin/host autoritzat, cookie Secure/HttpOnly/SameSite=Strict amb path mínim i 303 cap a URL neta.
2. Validar MAC, expiració, origen i idempotència al servidor. El TTL de cookie no substitueix `exp`; qualsevol token modificat/caducat falla tancat.
3. Enllaços legacy únicament en finestra i allowlist aprovades; no reenviar un bearer a un altre origen mitjançant 302/301. Cap token a logs, errors, missatges de consola ni telemetria.
4. Aplicar `Cache-Control: no-store`, `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex, nofollow, noarchive` i una CSP final restrictive a tota superfície PAY, incloent resultats OK/KO.

## Estat contrastat el 2026-10-12
- `main` encara contenia gtag/Google Ads a pàgines transaccionals, fins i tot amb dades de DNI/correu en elements ocults del DOM.
- PR #612: modificació d'icones, NO resol analítica ni secretisme; necessita evitar JavaScript extern a PAY i validació de navegador.
- PR #271: migració `gp2` de PACK/GRUP desenvolupada sobre `codi-drive/web-actual/` i **no** promoguda sobre els fitxers canònics `web/`. Conté dominis `www.prisma.cat` codificats i precisa reconciliació amb `PrismaPayUrls`, rutes i handlers del main actual. No fusionar-la en bloc.
- Aquest canvi deshabilita el carregador de Google a PAY en plantilles canòniques i estableix capçaleres de PAY. **No** resol per si sol les dependències de CDN, tokens als paths antics, remediació #271 ni l'E2E.

## Criteris de GO (pendents)
- Cap request de PAY cap a GA/Ads/GTM/Font Awesome Kit/CDNs executables; dependències locals auditades, CSP aplicada i revisada.
- Captura HAR redaccionada Chrome + Firefox + mòbil per: PACK, GRUP, REGAL, curs, taller, confirmació, OK/KO, consentiment acceptat i denegat.
- Casos de prova: tokens a fragment/POST, `303`, URL neta, cap token a `Referer`/resource URLs/logs, token alterat/caducat, dues sessions, legacy allowlisted/caducat; MySQL8, Redsys PRE, idempotència i no duplicació fiscal.
- Configuració i activació per entorn explícites, monitoratge de CSP i pla de reversió que no reactivi tracking a PAY.
- GitHub Actions amb passos/logs accessibles o execució local/Work amb evidència signada; estàtica ≠ navegador.

Relacions: PR #612 (icones, NO-GO), PR #271 (promoció canònica i E2E pendent), #264 i #270 (helpers de `gp2` ja fusionats).
