# WEB-DEV · Recuperació de l'estètica original de Tastets — 02/11/2026

**Àmbit:** llistat /tastets i fitxa /tastets/{slug} de WEB-DEV.
**Estat:** implementació en branca; encara no s'ha fet una prova HTTP, MySQL, FTP ni comparació visual al navegador.
**Fonts:** original/web/Tastets.php, original/web/Tastet.php, original/web/pagina_tastets.php, original/web/pagina_tastet.php, original/web/js1619773569/mostrarTastets.min.js, AGENTS.md, DEC-108-06, dossier UC-108 (NO-GO) i el shell públic unificat.

## Troballa

La implementació anterior de web/app/inc/PublicTastetsReadOnlyPage.php només imprimia una llista HTML de títols/enllaços i una fitxa de títol/retorn. No consumia el model visual ni els recursos de tastets originals.

L'original ofereix: títol «Tastets» amb etiqueta «GRATUÏT», subtítol «Càpsules d'aprenentatge a l'abast de tothom», banner des de params.TIPUS='id-img-tastets', explicació introductòria i targetes de dues columnes .cnt-tastet amb foto, títol, nivells, descripció i curs relacionat. La fitxa incorpora una altra foto, presentació i etiqueta «GRATUÏT!».

## Canvis

- Nou web/app/inc/PublicTastetsOriginalLayout.php: maquetació del llistat i fitxa ajustada al disseny d'origen, amb HTML escapant dades, enllaços locals i imatges restringides a /img/ i /img_cursos/.
- Modificat web/app/inc/PublicTastetsReadOnlyPage.php: dades des de reptes + amigable + imatges + informacio, resolució de claus SHORT_DESC i PRESENTACIO via textos.NOM, noms de nivell des de filtres i nivells.
- Recuperats els CSS originals sense tocar original/: tastets.min.css, blocTastet.min.css i tastet.min.css a web/public/css1619773569/.
- El shell canònic és PublicPrismaShell. Ni JS antic de header ni capçaleres/peus addicionals.
- GET/HEAD, host web-dev.prisma.cat, SIF_ENV=development, flag WEB_TASTETS_READ_ONLY_ENABLED=1, CSP i noindex continuen obligatoris. No s'han habilitat formularis, subscripcions, POST ni inscripcions UC-108. El botó d'inscripció es mostra deshabilitat i no pot enviar cap petició.

**Diferència funcional coneguda:** a la fitxa original, el curs relacionat prové de Curs::crearTastet() i Curs::mostrarCursBescanviaInscripcio(1200). Aquesta primera recuperació mostra el curs relacionat com a enllaç/targeta informativa; no introdueix un segon resum de curs independent de PublicPrismaSummary. La vinculació final amb el component compartit i la inscripció resten a UC-108. No afirmar paritat pixel a pixel ni finalització UC-108 fins a QA real.

## Dependències de les dades migrades

Comprovar les taules reptes (ID_URL, TITOL, ESTAT, ID_IMG_SMALL, ID_IMG_LARGE, CURS_ORIG, SHORT_DESC, PRESENTACIO), amigable, imatges (ID, URL, ALT, VERSIO), params (TIPUS, VALOR, DATAI, DATAF), textos (NOM, DESCRIPCIO, DATAI, DATAF), informacio, filtres i nivells. Els camps SHORT_DESC/PRESENTACIO contenen **identificadors** separats amb |; no mostrar-los en cru. Assegurar les imatges físiques a public/img i public/img_cursos, no sols els registres SQL.

SQL orientatiu de **només lectura** (no executar sentències de taules inexistents):

~~~sql
SELECT COUNT(*) AS tastets_actius FROM reptes WHERE ESTAT=1;
SELECT r.TITOL, r.SHORT_DESC, r.PRESENTACIO, a.URL, im.URL AS foto
FROM reptes r JOIN amigable a ON a.ID=r.ID_URL
LEFT JOIN imatges im ON im.ID=r.ID_IMG_SMALL
WHERE r.ESTAT=1 ORDER BY r.TITOL;
SELECT p.TIPUS, p.VALOR, im.URL AS banner
FROM params p LEFT JOIN imatges im ON im.ID=p.VALOR
WHERE p.TIPUS='id-img-tastets';
~~~

Per validar textos, separar una clau de SHORT_DESC/PRESENTACIO per | i consultar textos.DESCRIPCIO amb NOM=la_clau. No substituir errors de migració per contingut inventat.

## FTP exclusiu d'aquesta correcció (un cop fusionada i verificada)

La carpeta privada app queda fora de DocumentRoot; public és el DocumentRoot. Si el release existent ja té PrismaWebLayout i PublicPrismaShell:

| Font al repositori | Destí a htdocs |
|---|---|
| web/app/inc/PublicTastetsReadOnlyPage.php | htdocs/app/inc/PublicTastetsReadOnlyPage.php |
| web/app/inc/PublicTastetsOriginalLayout.php | htdocs/app/inc/PublicTastetsOriginalLayout.php |
| web/public/css1619773569/tastets.min.css | htdocs/public/css1619773569/tastets.min.css |
| web/public/css1619773569/blocTastet.min.css | htdocs/public/css1619773569/blocTastet.min.css |
| web/public/css1619773569/tastet.min.css | htdocs/public/css1619773569/tastet.min.css |

No s'han modificat pagina_tastets.php, pagina_tastet.php, .htaccess ni el shell en aquesta branca.

## Proves que cal executar en una còpia local amb PHP i a WEB-DEV

~~~bash
php -l web/app/inc/PublicTastetsOriginalLayout.php
php -l web/app/inc/PublicTastetsReadOnlyPage.php
php web/tests/public_tastets_original_parity_test.php
php web/tests/public_tastets_read_only_test.php
node web/tests/public_tastets_gate_test.cjs
php web/tests/public_prisma_shell_test.php
~~~

Després, provar /tastets i un /tastets/{slug} en navegador d'escriptori i mòbil, comprovar les dues imatges (HTTP 200), tipografia, marges, targetes, textos resolts, curs relacionat i shell sense capçalera duplicada; verificar també l'absència de POST i de redireccions cap al WWW.

**Evidència encara pendent:** php -l, tests del repositori, MySQL real, navegació i FTP. El codi a GitHub no equival a DESPLEGAT.

## Correcció posterior — Fatal require de PublicPrismaSummary (03/11/2026)

Incidència real al WEB-DEV: l'arxiu privat app/inc/PublicPrismaSummary.php no s'havia pujat per FTP i el nou PublicTastetsOriginalLayout.php l'importava al principi amb require_once, provocant Fatal error abans de començar a renderitzar /tastets. La llista FTP original ometia aquesta dependència: error del paquet de desplegament.

Solució: el renderitzador de tastets ara resol els textos editorials amb un sanititzador local i no fa cap require de PublicPrismaSummary. Conserva l'allowlist de format segur (en entorns amb DOM) i un fallback d'escapat en entorns sense DOM. Això no canvia les regles de la UC-108 ni els flags.

**FTP de l'incident:** després d'integrar el fix a main, pujar **només** web/app/inc/PublicTastetsOriginalLayout.php a htdocs/app/inc/PublicTastetsOriginalLayout.php per corregir el fatal de tastets. No és necessari PublicPrismaSummary per al renderitzador de tastets, però continua sent una dependència d'altres pàgines (cursos, packs, CDD i perfils) i caldrà assegurar-ne la presència en el seu release.

Prova de regressió: web/tests/public_tastets_original_parity_test.php comprova que instanciar les classes de tastets no carrega PublicPrismaSummary. No donar per validada la ruta HTTP fins a provar-la amb el MySQL i el PHP del servidor. S'ha verificat la sintaxi PHP i el fallback de sanitització de manera aïllada en PHP 8.4 CLI sense DOM; no és una prova d'execució de la pàgina completa.

## Revisió funcional de tastets (03/11/2026)

**Origen:** incidència visual comunicada amb captura de la fitxa d'un tastet. L'original tenia el bloc sencer clicable i el curs relacionat en fitxa horitzontal. No és un canvi de les regles aprovades d'UC-108.

### Correccions incorporades en aquesta branca

- Les targetes de /tastets tornen a ser clicables a tota la superfície amb un enllaç absolut de superposició, accessible amb teclat i sense onclick. Els enllaços al curs relacionat continuen navegant al curs.
- La fitxa de /tastets/{slug} recupera la presentació horitzontal de Curs::mostrarCursBescanviaInscripcio: secció de títol, hores quan consten a curs, nivells, descripció curta del curs i imatge pròpia procedent d'informacio.ID_IMG_SMALL. És un component informatiu, sense duplicar el resum modal de cursos, preus, tutors ni inscripció al curs; no afirmar paritat funcional completa amb el mètode original.
- El CSS del botó d'alta es limita al propi element i no a tota la pàgina. L'enllaç recupera la navegació original GET a /inscripcions/tastets/{slug}, sense prometre alta completa: el POST de web/public/ajax/enviarInscripcioTastet.php continua expressament en 503 UC108_BACKEND_NOT_RELEASED. El text de DEV ho indica; no registrar dades personals o confirmacions falses.
- Imatges: l'etiqueta IMG usa únicament rutes locals sanejades; si retorna un error 404 es prova la imatge del curs, la imatge gran del tastet i /img/tastets.png (recurs estàtic versionat), fins a mostrar un placeholder accessible. El JS informa del recurs original que falla a la consola amb WEB_TASTETS_IMAGE_NOT_FOUND. Això evita imatges trencades, però **no crea el binari absent**.
- El manifest webRuntimeFiles de sif/config/pay-domain-deployment.json ara inclou les dependències originals omeses a la fusió anterior i els dos recursos nous. La capçalera única PublicPrismaShell i les restriccions DEV-only es mantenen.

### Localitzar la fotografia que realment falta

No es pot identificar el nom concret a partir de la captura de la fitxa: la fotografia problemàtica és al llistat, fora de la captura. Comprovar /tastets al navegador, pestanya Network (Img) o els missatges WEB_TASTETS_IMAGE_NOT_FOUND de la consola. La consulta SQL no mutadora és web/database/diagnostics/WEB_DEV_TASTETS_IMAGES_READ_ONLY_2026_11_03.sql i relaciona r.TITOL, r.ID_IMG_SMALL, r.ID_IMG_LARGE i informacio.ID_IMG_SMALL amb els imatges.URL. Comparar els URLs amb htdocs/public/img/ o htdocs/public/img_cursos/ respectant majúscules/minúscules. Els fitxers d'img_cursos no estan versionats íntegrament a GitHub i s'han de copiar específicament al servidor si no hi són.

### Arxius de la revisió per FTP després de fusionar

| GitHub main | WEB-DEV |
|---|---|
| web/app/inc/PublicTastetsReadOnlyPage.php | htdocs/app/inc/PublicTastetsReadOnlyPage.php |
| web/app/inc/PublicTastetsOriginalLayout.php | htdocs/app/inc/PublicTastetsOriginalLayout.php |
| web/public/css1619773569/tastets-compat.css | htdocs/public/css1619773569/tastets-compat.css |
| web/public/js1619773569/tastets-images.js | htdocs/public/js1619773569/tastets-images.js |

Els tres CSS originals tastets.min.css, tastet.min.css i blocTastet.min.css ja formen part del release anterior, però el manifest ara els declara expressament. PublicPrismaSummary **no és un include requerit** pel renderitzador de tastets.

### Proves i límits

- PHP: executar php -l dels dos PHP, web/tests/public_tastets_read_only_test.php i web/tests/public_tastets_original_parity_test.php.
- Node: executar node web/tests/public_tastets_images_contract_test.cjs i web/tests/public_tastets_gate_test.cjs.
- Navegador WEB-DEV: provar clic al fons/text/imatge de diverses targetes, navegació independent del link al curs, Tab/Enter i focus, hover del botó sense efectes externs, imatge fallida amb fallback i fitxa horitzontal en mòbil.
- Comprovar el formulari GET sense afirmar que es pot completar l'alta: abans d'activar el writer UC-108, validar schema MySQL real, idempotència, outbox, identificació i Moodle/Secretaria. El POST 503 s'ha mantingut.

**Estats diferenciats:** el codi i els tests són fitxers preparats a GitHub; HTML real, MySQL i desplegament FTP no han estat comprovats des d'aquesta sessió. No activar UC-108 al servidor amb aquesta revisió.

## Revisió posterior — estructura original del curs i retirada de l'avís (03/11/2026)

**Origen:** la responsable indica que la fitxa del curs relacionat a WEB-DEV no té l'estètica original i que el text d'«Entorn de proves» no existia a la pàgina.

**Causa:** #1498 va reproduir una fitxa de dues columnes simplificada amb un enllaç nou «Informació del curs» i sense el text de tutors ni l'overlay «Mostra’n un resum» que tenia original/web/Curs.php::mostrarCursBescanviaInscripcio(1200). El missatge sota el CTA era una advertència introduïda pel desenvolupament sobre l'alta UC-108 no habilitada, no contingut del CMS.

**Correcció:** es retira el missatge i el CSS corresponent, sense modificar l'enllaç GET al formulari. Es recuperen l'ordre i els elements de Curs::mostrarCursBescanviaInscripcio(1200): títol, hores, nivells, descripció curta, «El pot/poden tutoritzar» quan els registres de honoraris/personal ho acrediten, fotografia i overlay «Mostra’n un resum». Els tutors són opcionals i es consulten només en el detall; no s'inventen. En escriptori, el botó i la fotografia obren el resum genèric de cursos (mateix mòdul que CDD); en mòbil la fotografia continua enllaçant al curs. Els enllaços són locals i funcionen com a fallback sense JS. Es manté el shell i CSP acotada.

**Límits:** la pàgina de tastets no torna a importar per PHP PublicPrismaSummary, per evitar el fatal del FTP anterior. El resum s'obre via AJAX només després del clic. No s'han restaurat badges de preus, promocions o acreditacions sense dades verificades, ni es crida el constructor de curs legacy amb dependències econòmiques.

**Inscripcions:** web/public/ajax/enviarInscripcioTastet.php conserva 503 UC108_BACKEND_NOT_RELEASED. Ocultar l'avís de la fitxa no habilita el POST ni una inscripció efectiva. La reactivació real depèn de UC-108 amb MySQL, idempotència, notificacions i campus validats.

### FTP d'aquesta correcció

| Repositori GitHub | Destí WEB-DEV |
|---|---|
| web/app/inc/PublicTastetsOriginalLayout.php | htdocs/app/inc/PublicTastetsOriginalLayout.php |
| web/app/inc/PublicTastetsReadOnlyPage.php | htdocs/app/inc/PublicTastetsReadOnlyPage.php |
| web/public/css1619773569/tastets-compat.css | htdocs/public/css1619773569/tastets-compat.css |
| web/public/js1619773569/prisma-resum.js | htdocs/public/js1619773569/prisma-resum.js |

Dependències per a la previsualització que ja han de formar part del release WEB: app/inc/PublicPrismaSummary.php, public/css1619773569/prisma-resum.css, public/ajax/mostrar_tastet.php. Si en falta alguna, desplegar la versió concordant de main; no és un include requerit per obrir el llistat o la fitxa de tastets.

### QA pendent en WEB-DEV

Comprovar php -l i el test pure renderer; regressions Node del modal compartit i tastets; navegador real amb hover de fotografia, modal, tecla Enter, tancament, reproducció diferida, vista mòbil, tutors existents/inexistents i no presència de l'avís. Inscripció final i execució HTTP/MySQL no verificades. Aquest canvi és de maquetació i lectura, no de negoci fiscal ni cutover UC-108.
