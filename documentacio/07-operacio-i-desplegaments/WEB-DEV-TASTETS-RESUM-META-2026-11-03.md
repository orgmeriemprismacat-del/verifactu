# WEB-DEV · Error del resum i fatal SEO d'inscripció de tastet (03/11/2026)

**Àmbit:** /tastets/{slug}, «Mostra’n un resum», /inscripcions/tastets/{slug}. **No activa el POST de UC-108.**

## Evidències

- Captura: «No s’ha pogut carregar el resum. Pots obrir la fitxa del curs.» després de clicar el resum al bloc «Curs original del tastet». No hi ha codi HTTP en el missatge; podria ser una resposta HTML no reconeguda, error de xarxa/redirecció o asset antic. **No atribuir una causa HTTP exacta sense Network.**
- Fatal server PHP 8.4: app/ConnexioBBDD.php:63 durant inc/buscarMetaTags.php:45. La consulta visible comença amb «SELECT TITLE, S…»; és compatible amb la lectura de OG (SELECT TITLE, SITE_NAME...) amb ID_OG nul, perquè el lector legacy concatena IDs sense verificar-ne l'existència.
- La fitxa de tastets consulta repertori de reptes actius i curs relacionat; el modal reutilitzava scope=catalog i el gate WEB_CATALOG_READ_ONLY_ENABLED. Això era més restrictiu que la vista del tastet, que funciona amb WEB_TASTETS_READ_ONLY_ENABLED.
- InscripcioTastet.php i ajax/obtenirCodiTastet.php feien servir num_rows() com un mètode de mysqli_stmt, en lloc de num_rows com a propietat, amb risc de fatal PHP després de carregar la pàgina inicial.

## Correcció

1. PublicTastetSignupMeta.php: SEO del tastet en DEV, amb SELECT preparat per reptes/amigable, escapament HTML i fallback sense dades. No consulta head/og/twitter ni concatena IDs absents; no indexa el formulari en DEV.
2. pagina_inscripcions_tastets.php: fa servir el meta segur només a SIF_ENV=development i web-dev.prisma.cat; fora de DEV manté la branca existent per minimitzar regressions.
3. InscripcioTastet.php i ajax/obtenirCodiTastet.php: num_rows com a propietat.
4. PublicPrismaSummary.php: accepta scope=tastet exclusivament per course, amb gate de tastets i consulta vinculada a reptes actius + edició pública no anul·lada. Els scopes catalog i cdd i el renderer del modal continuen sent els únics existents per als altres contextos.
5. prisma-resum.js: obre l'únic modal compartit amb scope=tastet; conserva scope=catalog a CDD. En fallada diferencia HTTP, HTML no reconegut o connexió, i conserva els diagnòstics HTTP/HTML/connexió del resum compartit i la capçalera segura X-Prisma-Summary-Diagnostic, sense exposar SQL ni dades privades.
6. PublicTastetsOriginalLayout.php: invalidació de memòria cau a prisma-resum.js?ver=5. La resta de la composició original no canvia.
7. Manifest de release WEB amb inc/PublicTastetSignupMeta.php.

## Paquet FTP de la correcció (un cop fusionat a main)

| GitHub | Destinació WEB-DEV |
|---|---|
| web/app/inc/PublicTastetSignupMeta.php | htdocs/app/inc/PublicTastetSignupMeta.php |
| web/public/pagina_inscripcions_tastets.php | htdocs/public/pagina_inscripcions_tastets.php |
| web/app/InscripcioTastet.php | htdocs/app/InscripcioTastet.php |
| web/public/ajax/obtenirCodiTastet.php | htdocs/public/ajax/obtenirCodiTastet.php |
| web/app/inc/PublicPrismaSummary.php | htdocs/app/inc/PublicPrismaSummary.php |
| web/public/js1619773569/prisma-resum.js | htdocs/public/js1619773569/prisma-resum.js |
| web/app/inc/PublicTastetsOriginalLayout.php | htdocs/app/inc/PublicTastetsOriginalLayout.php |

**Dependències del release que s'han de comprovar**: public/ajax/mostrar_tastet.php, public/css1619773569/prisma-resum.css, app/inc/PublicTastetsReadOnlyPage.php, app/PrismaWebLayout.php, connexions de BD i flags. No publicar només un JS de la PR si la classe de resum és antiga.

## Proves

- PHP: php -l dels cinc PHP canviats; php web/tests/public_tastet_signup_meta_test.php; php web/tests/public_prisma_summary_test.php; php web/tests/public_tastets_original_parity_test.php.
- Node: node web/tests/public_tastet_signup_preview_contract_test.cjs; node web/tests/public_tastets_summary_dispatch_test.cjs; node web/tests/public_tastets_summary_success_test.cjs; node web/tests/public_cdd_summary_dispatch_test.cjs.
- SQL: executar només SELECT de web/database/diagnostics/WEB_DEV_TASTET_SIGNUP_PREVIEW_READ_ONLY_2026_11_03.sql quan calgui contrastar els registres reals.
- Navegador WEB-DEV: GET /inscripcions/tastets/conflicte-mediacio-escola sense fatal i sense SQL al HTML; càrrega AJAX del formulari, lectura del codi de tastet, clic «Mostra’n un resum» a /tastets/conflicte-mediacio-escola i comprovació a Network de GET /ajax/mostrar_tastet.php amb scope=tastet, 200, Content-Type HTML i .prisma-summary-modal. Repetir en CDD per evitar regressions. Si falla, anotar status HTTP i X-Prisma-Summary-Diagnostic, mai deduir el motiu només d'un missatge genèric.

**Límit d'autorització:** web/public/ajax/enviarInscripcioTastet.php continua responent 503 UC108_BACKEND_NOT_RELEASED. El formulari pot ser visible, però enviar-lo no equival a una alta, matrícula Moodle ni confirmació. No eliminar el bloqueig fins a validar UC-108 amb MySQL, idempotència, notificacions i campus.

**Estat:** correccions de codi preparades i tests de regressió; falta E2E real del hosting i FTP. No afirmar que el resum o la inscripció funcionen al servidor fins a verificar-ho.

## Incidència posterior 04/11/2026 — HTML inesperat en el resum del tastet

Després de l'FTP de #1514, l'usuari informa que el botó «Mostra’n un resum» segueix mostrant «el servidor ha retornat un HTML inesperat». El controlador de JS només emet aquesta causa si la resposta HTTP és considerada correcta però no troba el modal compartit amb ID/tipus esperat, o detecta elements prohibïts. Sense el cos real de Network no es pot afirmar quina branca s'ha produït ni si el PHP AJAX encara serveix una versió antiga.

### Correcció selectiva en aquesta PR

En el detall del tastet, PublicTastetsOriginalLayout calcula el resum **directament a partir del curs que la mateixa fitxa ja ha llegit** (títol, enllaç, descripció, imatge, hores i nivells). Crida el mateix PublicPrismaSummary::renderHtml —no en crea un de nou— i col·loca el resultat després de main. El controlador compartit prisma-resum.js detecta el modal existent amb document.getElementById i el mostra sense fetch. Així no depèn d'un segon GET AJAX susceptible de retornar HTML legacy o diferent.

- No fa consultes de dades addicionals ni POST, ni inferències de preus, perfils o acreditacions.
- Només utilitza dades ja visibles a la pàgina pública; el vídeo no s'inclou en el model precarregat fins que la font en documenti la referència. No activar iframes automàticament.
- La dependència PHP es comprova amb is_file i require_once dins d'un try/catch; si falta, el detall segueix funcionant i el JS conserva l'AJAX fallback. No repetir el fatal anterior per dependència de FTP no instal·lada.
- Els altres resums —cursos, CDD, perfils, packs— no canvien. Continuen fent servir el seu recorregut actual.
- No canvia l'estat d'UC-108: el POST d'inscripció segueix responent 503 UC108_BACKEND_NOT_RELEASED.

### FTP

**Únic fitxer nou per a aquesta correcció:** web/app/inc/PublicTastetsOriginalLayout.php → htdocs/app/inc/PublicTastetsOriginalLayout.php.

**Dependència obligatòria per obrir el modal precalculat:** htdocs/app/inc/PublicPrismaSummary.php, en versió concordant amb main. La pàgina també necessita el JS /js1619773569/prisma-resum.js?ver=5 i el CSS /css1619773569/prisma-resum.css?ver=1 (ja previstos a #1514).

### Validació

PHP: php -l web/app/inc/PublicTastetsOriginalLayout.php, php web/tests/public_tastets_original_parity_test.php.

Node: node web/tests/public_tastet_inline_summary_no_ajax_test.cjs i node web/tests/public_tastets_summary_success_test.cjs.

QA manual: en la fitxa d'un tastet actiu, HTML conté exactament un element .prisma-summary-modal amb id veure_tastet_{codi_del_curs}; el clic del botó l'obre sense cap fetch de /ajax/mostrar_tastet.php. Comprovar accessibilitat, tancament Escape, pantalla mòbil i no aparició de missatges d'error o dades fictícies. Si no hi ha cap modal inline, verificar primer l'existència de PublicPrismaSummary.php a app/inc i el log WEB_TASTETS_SUMMARY_RENDERER_MISSING/WEB_TASTETS_INLINE_SUMMARY_FAILED. La inspecció del PHP i tests no substitueixen les proves HTTP/MySQL/FTP del servidor.
