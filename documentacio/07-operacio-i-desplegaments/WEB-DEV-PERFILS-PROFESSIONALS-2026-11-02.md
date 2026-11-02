# WEB-DEV — Recuperació fidel de /perfils-professionals · 02/11/2026

**Estat:** correcció preparada a [PR #1461](https://github.com/orgmeriemprismacat-del/verifactu/pull/1461), basada en la #1445 (ambdues DRAFT). La responsable informa que el 503 inicial ja està resolt però la pàgina visible no s'assembla a l'original. **No s'ha desplegat aquesta nova correcció, ni s'ha validat en navegador.**

## Font funcional i visual

- Pàgina: `original/web/pagina_perfils.php`, JS `original/web/js1619773569/mostrarPerfils.min.js`.
- Contingut editorial: `original/web/ajax/mostrar_pagina_perfils.php`, taules `amigable/pagina/contingut` al mateix WEB de l'entorn.
- Cursos, títols i requisits per perfil: `original/web/ajax/mostrar_tots_perfils.php` + `original/web/CursActual.php::mostrarCursPerfil()`.
- Històric: `original/web/ajax/mostrar_cursos_perfil_anteriors.php`, incloent font addicional `gtafs_subv` de perfil 7.
- FAQ: `original/web/ajax/mostrar_preguntes_frequents_perfils.php`, `faq.TIPUS=3`, `APARTAT IS NULL`.
- CSS original **sense modificacions**: `original/web/css1619773569/perfils.min.css` → `web/public/css1619773569/perfils.min.css`.
- Capçalera i peu: `PublicPrismaShell` reutilitza el menú original compartit.

## Correcció visual / funcional incorporada

1. El CMS determina l'ordre i els contenidors `#perfils`, `#accord`, `#cursos-perfil-anteriors` i `#modificacio`. No es fabriquen seccions noves quan no existeix un placeholder, i es detecta l'absència del placeholder principal. S'utilitza el sanititzador compartit `PublicCddCmsLayout` del **main actual** per conservar classes, estils i enllaços editorials segurs. En una branca antiga sense aquest fitxer, la sanitització genèrica és més restrictiva.
2. Les targetes restauren `curs-perfil-container`, `curs-perfil`, `event-schedule`, `prisma-perfil-overlay`, `prisma-perfil-middle`, `cnt-icona-titol`, color per `perfils_list.NCURT`, caràtula `ID_IMG_PERFIL`, hores **de l'edició** i nivells de `filtres/nivells`. No es posa com a durada el mínim d'hores per acreditar el perfil.
3. `Mostra'n un tastet`: recuperat el botó i el clic de portada en ordinador, amb un adaptador mínim `prisma-perfils.js` que delega el modal al resum genèric `prisma-resum.js` / `PublicPrismaSummary`. En mòbil la portada continua sent un enllaç a la fitxa. CSP de vídeo restringida a `www.youtube-nocookie.com`.
4. FAQ original amb panells Bootstrap col·lapsats, navegables per teclat i alternativa sense Bootstrap. Les respostes continuen venint de `faq` i es sanititzen.
5. Any escolar: de setembre a desembre només el vigent (si hi ha registres), més l'anterior fins al límit de `params.DATAF_MAX_PERFILS_ANY_ANTERIOR`; juny-agost permet els dos. Si el vigent és buit, recupera l'anterior. Els **pendents explícits** a `informacio.ID_PERFILS_PENDENT` compten com a dades vigents i no transformen aprovacions anteriors.
6. Històric i data `Darrera actualització` amb format llarg català com l'original; enllaços interns WEB sense passar per WWW. Els detalls `/perfils-professionals/{slug}` continuen sota el seu gate independent.

## Prerequisits i proves

La PR #1461 **depèn de #1445**, i per al render complet exigeix fitxers del `main` més recent: `PublicPrismaShell.php`, `PublicCddCmsLayout.php`, `PublicGenericContentPage.php`, `PublicPrismaSummary.php`, `public/ajax/mostrar_tastet.php`, `public/js1619773569/prisma-resum.js` i la capçalera compartida. No desplegar un checkout antic de la branca sense reconciliar amb `main`.

Proves preparades:
- `php web/tests/public_profiles_original_layout_test.php`: fixture del CMS, targetes, anys, estats, FAQ, enllaços i controls.
- `node web/tests/public_profiles_original_parity_no_db.cjs`: compara el CSS original byte a byte, classes i sintaxi JS.
- `php web/tests/public_profiles_page_test.php` i `node web/tests/public_profiles_gate_test.cjs`: regressió #1445.
- `php -l` de `PublicProfilesReadOnlyPage.php`, `PublicProfilesOriginalLayout.php` i fitxers actualitzats.
- Diagnòstics SELECT-only en `web_dev` a `web/database/diagnostics/web_dev_profiles_readonly_preflight_2026_11_02.sql`.
- Validació visual responsive 390 px / 768 px / 1440 px, targetes, horaris, imatges HTTP 200, accordion, modal tastet, vídeos, enllaços d'edicions i mateixa capçalera que `/qui-som`.

**Evidència real en aquesta sessió:** contrast del codi original, `main` i branques GitHub; comprovació lèxica de parèntesis/cometes PHP i parseig JS en V8. **No s'ha executat php -l, suite PHP amb DOM/MySQL, SQL contra la BD, GET HTTP a WEB-DEV ni comparació visual de navegador**. Les URLs web estan bloquejades per al lector extern.

## FTP acotat un cop validades dependències, dades i proves

DocumentRoot WEB: `htdocs/public/`:
- `web/app/inc/PublicProfilesReadOnlyPage.php` → `htdocs/app/inc/PublicProfilesReadOnlyPage.php`.
- `web/app/inc/PublicProfilesOriginalLayout.php` → `htdocs/app/inc/PublicProfilesOriginalLayout.php`.
- `web/public/css1619773569/perfils.min.css` → `htdocs/public/css1619773569/perfils.min.css`.
- `web/public/js1619773569/prisma-perfils.js` → `htdocs/public/js1619773569/prisma-perfils.js`.

**No repujar la WEB sencera**, ni substituir la plantilla de capçalera d'una altra PR. Comprovar primer que les dependències actuals de `main` són al hosting i que `WEB_CATALOG_READ_ONLY_ENABLED=1` si es vol obrir el resum genèric. El gate `WEB_PROFILES_READ_ONLY_ENABLED` es conserva; no modificar altres flags ni BD. Backup FTP, deploy petit i rollback si GET/JS falla. Sense PAY, SIF, pagaments, Redsys, AEAT, SMTP ni canvi de dades.

**NO-GO de merge/FTP automàtic:** la revisió es manté DRAFT fins a proves funcionals i comparació visual real, sense atribuir desplegament per haver creat una PR.
