# WEB-DEV · Modal compartit «Mostrar un resum» a la home (05/11/2026)

## Incidència visual
Captura de la home amb **La Veu: el Nostre Instrument**: la caràtula de vídeo té text editorial a la imatge; el resum mostrava la caràtula en un contenidor de fins a 300 px amb `object-fit:cover`, que la retalla. El text i el botó de reproducció poden quedar desproporcionats i les dades de sota ocupen poc espai.

No és una segona plantilla: `PublicPrismaSummary::renderHtml()` ja genera el modal compartit (classe `.prisma-summary-modal`, enllaç «Informació del curs», hores i informació opcional). La modal antiga, en canvi, té botons i preus de checkout no homologats. No es poden atribuir els detalls concrets del hosting sense inspeccionar Network/DOM.

## Causa al repositori i solució
- PR #1460 va centralitzar la representació HTML/JS/CSS però va mantenir composició/estil de classes originals. No recupera preus o compra fins que WEB–PAY estigui homologat.
- PR #1559 limitava l'alçada de la imatge, sense impedir el retall de la caràtula. El nou CSS i el CSS crític dins del renderitzador fan `object-fit:contain`, `width:auto!important`, `max-width:100%`: Bootstrap `.w-100` no pot forçar la imatge a omplir i retallar el marc.
- La home i la majoria de pàgines encara referenciaven `prisma-resum.css?ver=1`, mentre el CSS ja havia canviat. Ara totes les pàgines del component referencien `?ver=3` (inclou CDD i tastets) per evitar CSS antic en memòria cau.
- El `mostrarTaset` de la home, només a WEB-DEV, **no** executa la modal legacy si falta `window.PrismaSummary`: mostra un error accessible. En producció i PRE manté l'alternativa antiga com abans. El JS de la home té una nova versió d'asset.

**Sense modificacions** a facturació, inscripcions, preus, flags, BD, PAY/SIF ni contracte de l'endpoint. No s'introdueix un altre component.

## Fitxers que s'han de sincronitzar després de revisar la PR
Font al repositori → ubicació del servidor sota `htdocs/` (DocumentRoot de WEB = `htdocs/public`):

- `web/public/css1619773569/prisma-resum.css` → `public/css1619773569/prisma-resum.css`
- `web/app/inc/PublicPrismaSummary.php` → `app/inc/PublicPrismaSummary.php`
- `web/public/index.php` → `public/index.php`
- `web/public/js1619773569/mostrarHomePostLoad.min.js` → `public/js1619773569/mostrarHomePostLoad.min.js`
- `web/public/pagina_curs.php`, `pagina_cursos.php`, `pagina_pack.php`, `pagina_packs.php`, `pagina_taller.php` → mateix nom sota `public/`
- `web/public/js1619773569/cdd-tastet.js` → `public/js1619773569/cdd-tastet.js` (càrrega de reserva en pàgines CDD emmagatzemades en caché)
- `web/app/inc/PublicCatalogReadOnlyPage.php`, `PublicTastetsOriginalLayout.php` → mateix nom sota `app/inc/`

Confirmar també que ja estan publicats `public/ajax/mostrar_tastet.php`, `public/js1619773569/prisma-resum.js` i les dependències de la PR #1579; si no, desplegar les versions de main de forma coherent. No copiar `original/` ni fitxers de `web/tests/` al DocumentRoot.

## Proves i evidències
- `php -l web/app/inc/PublicPrismaSummary.php`
- `php web/tests/public_prisma_summary_test.php`
- `node web/tests/public_prisma_summary_contract_test.cjs`
- A WEB-DEV obrir home, «Mostrar un resum» del curs amb vídeo, pack i curs sense vídeo, i CDD/tastet. Network: CSS i JS 200, `/ajax/mostrar_tastet.php` 200, cap 400; resposta de modal amb `X-Prisma-Summary-Dispatch: shared` i `.prisma-summary-modal`.
- DevTools: `window.PrismaSummary?.enabled()` és `true`; el modal té classe `prisma-summary-modal`; la portada es veu sencera (títol no retallat); «Reprodueix el vídeo» crea l'iframe només després del clic, i el tancament l'elimina.
- Verificar durada, descripció, perfils/nivells quan estiguin disponibles, el tancament amb Escape, focus, responsive i retorn des de l'enllaç «Informació del curs». Les dades opcionals no s'han d'inventar.
- Registrar captures desktop i mòbil abans de donar el GO de desplegament.

## Límits
Inspecció de fonts i contractes estàtics; **no s'ha pogut accedir a WEB-DEV per HTTP** des de l'entorn d'execució i no hi ha FTP. Proves reals de PHP/Node/MySQL, visual/E2E i publicació al hosting pendents. No afirmar que la captura final ja està corregida a WEB-DEV.
