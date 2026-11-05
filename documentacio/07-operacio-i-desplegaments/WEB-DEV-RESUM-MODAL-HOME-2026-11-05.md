# WEB-DEV · Recuperar el component ORIGINAL «Mostrar un resum» (05/11/2026)

## Què vol dir «original»
La referència de disseny és el circuit històric `original/web/Curs.php::crearTastet()`, `original/web/Pack.php::crearTastet()`, `Video::mostrarVideoTastet()` i els estils de `web/public/css1619773569/estructura.min.css`. L'usuari ha descartat el redisseny simplificat de la modal que mostrava un botó blau «Informació del curs» a la dreta; el que es vol és l'antic **Mostrar un resum**, no una nova modal diferent.

L'estructura original és:
- portada / vídeo responsive amb el botó vermell tradicional de YouTube; es pot activar des del botó o la imatge;
- títol i descripció en una columna de 8/12; dades del curs a la dreta en 4/12;
- peu complet amb «Més informació», no l'enllaç blau a l'inici de la columna de dades;
- estils propis de PrisMa de `.veure-tastet`, `.modal-titol-curs`, `.modal-descripcio-curta`, `.video-tastet`, `.mesinformacio`, aplicats a cursos, packs, CDD i perfils.

## Causes de la regressió
- La PR #1460 va unificar els proveïdors però també va substituir el DOM històric per una presentació simplificada. Els CSS posteriors (PR #1559) van limitar les imatges a 300/230 px; aquest límit no reproduïa el reproductor/portada originals.
- La PR #1579 va reparar el 400 de jQuery/manifest; no revertia la pèrdua d'estructura i contingut visual.
- La home i altres pàgines conservaven URLs de CSS/JS amb versions de memòria cau velles i un camí alternatiu de modal legacy al JavaScript.

## Canvi de la PR
**Un únic servei/renderitzador compartit, el disseny original**:
- `PublicPrismaSummary::renderHtml()` genera de nou la disposició històrica (mitjà, 8/4, dades i peu) amb el model read-only validat. El modal continua amb `.prisma-summary-modal`, el mateix ID i `data-summary-kind` per mantenir el controlador.
- `prisma-resum.css` es limita a compatibilitat responsive, accessibilitat i scroll, aprofitant de nou els estils originals d'`estructura.min.css`. Hi ha CSS crític de reserva, inclòs dins del fragment AJAX.
- `prisma-resum.js` també inicia vídeo des de la caràtula com feia el `Video::mostrarVideoTastet()`. L'iframe no s'injecta fins al clic i es retira en tancar.
- Assets versionats: `prisma-resum.css?ver=4`, `prisma-resum.js?ver=6`, la home segueix amb `mostrarHomePostLoad.min.js?ver=20.4-shared-summary-20261105`. S'aplica a tots sis consumidors clàssics, CDD, tastets i el fallback de CDD.
- En WEB-DEV, la home no mostra la modal antiga si el controlador compartit falta; es visualitza una incidència en lloc de barrejar plantilles. PRE/PROD conserven el flux anterior fins a desplegament separat.

**Límit explícit:** el codi antic renderitzava preus, rangs/descomptes, «Inscripció» i «Regala aquest curs» des de classes que barregen negoci i UI. Aquests controls no s'han reactivat: requereixen el contracte WEB–PAY homologat. No es mostren imports o enllaços d'alta enganyosos. La reproducció visual/estructural està preparada, però la paritat funcional completa amb la versió anterior **encara no** està assolida.

## Fonts → FTP (`htdocs/`; DocumentRoot WEB=`htdocs/public`)
- `web/app/inc/PublicPrismaSummary.php` → `app/inc/PublicPrismaSummary.php`.
- `web/public/css1619773569/prisma-resum.css` → `public/css1619773569/prisma-resum.css`.
- `web/public/js1619773569/prisma-resum.js` → `public/js1619773569/prisma-resum.js`.
- `web/public/js1619773569/mostrarHomePostLoad.min.js` → `public/js1619773569/mostrarHomePostLoad.min.js`.
- `web/public/js1619773569/cdd-tastet.js` → `public/js1619773569/cdd-tastet.js`.
- `web/public/index.php`, `pagina_curs.php`, `pagina_cursos.php`, `pagina_pack.php`, `pagina_packs.php`, `pagina_taller.php` → mateix nom sota `public/`.
- `web/app/inc/PublicCatalogReadOnlyPage.php`, `PublicTastetsOriginalLayout.php` → `app/inc/`.

No pujar `web/tests/`, documentació ni les fonts `original/` al servidor públic.

Comprovar abans que `web/public/ajax/mostrar_tastet.php` i les dependències de #1579 estan desplegades en versions coherents amb main.

## Verificació abans de fusionar i desplegar
```sh
php -l web/app/inc/PublicPrismaSummary.php
php web/tests/public_prisma_summary_test.php
node web/tests/public_prisma_summary_contract_test.cjs
node web/tests/public_cdd_prisma_release_test.cjs
```

Evidències HTTP/visuals pendents: home, cursos, packs, fitxa curs, CDD, tastet i perfils; escriptori i mòbil; vídeo amb caràtula (clicar imatge i botó), sense vídeo, tancament + focus + Escape i scroll de dades; resposta `200` de l'endpoint amb header `X-Prisma-Summary-Dispatch: shared`; modal retornat amb `data-summary-layout="original"`. Comparar amb la composició de l'original, sense confondre-la amb el redisseny de la PR #1460.

**Estat:** codi preparat en PR draft. Tests PHP/Node reals, MySQL, FTP, HTTP i comparació visual final **no executats** des d'aquest entorn. No donar GO de publicació per la inspecció estàtica.
