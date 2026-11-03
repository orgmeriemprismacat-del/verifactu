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
