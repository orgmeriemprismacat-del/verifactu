## 03/11/2026 — Reparació de WEB_PROFILES_UNAVAILABLE

En WEB-DEV s'ha observat HTTP 503 `WEB_PROFILES_UNAVAILABLE`, que és l'error genèric de la càrrega de perfils (no la porta d'activació). Un defecte de codi confirmat és l'ús de `ORDER BY i.TITOL` en una consulta d'històric amb `GROUP BY c.NOM_CURS`, que pot fallar amb MySQL 8 `ONLY_FULL_GROUP_BY`. Es corregeix l'ordenació per una columna agrupada. Les seccions auxiliars FAQ, històric, params i metadades de targetes són independents; una fallada de lectura d'una secció queda registrada i no impedeix mostrar el CMS i els cursos, mentre que el CMS i la consulta principal continuen sent obligatoris. No es fabrica contingut si falta la font.

Es registren només marcadors `WEB_PROFILES_READ_FAILED stage=...` i `WEB_PROFILES_READ_STAGE_FAILED section=...`, classe i codi numèric de l'error. **No es registren dades personals ni les consultes SQL**. Si persisteix el 503, comprovar aquests marcadors al log PHP; `stage=profiles` indica la consulta principal, `stage=cms` el CMS i `stage=html` el render. No s'ha verificat encara la resposta HTTP real ni s'han fet canvis de base de dades.

# WEB-DEV — Recuperació de perfils professionals (02/11/2026)

**Aprovació funcional i d'integració:** DEC-WEB-PERFILS-ORIGINAL-MAIN-2026-11-02-01.
**Font:** original WEB, PR #1461 dependent de #1445 DRAFT.
**Abast del forward-port:** només els fitxers de la pàgina i la lectura pendent necessària; cap altre canvi de #1445.

## Elements restaurats
- HTML de `amigable/pagina/contingut` amb els quatre contenidors originals: `perfils`, `accord`, `cursos-perfil-anteriors` i `modificacio`, sense inventar textos editorials.
- CSS `perfils.min.css` exactament original i targetes estil `CursActual::mostrarCursPerfil`: caràtules `ID_IMG_PERFIL`, requisits, hores reals d'edició, nivells, etiquetes i enllaços de consulta.
- Cursos escolars amb `params.DATAF_MAX_PERFILS_ANY_ANTERIOR`: perfils pendents explícits i acreditats diferenciats; cap aprovació automàtica per ser d'un any passat.
- FAQ TIPUS 3 i secció històrica incloent el cas subvencionat de perfil 7; darrera modificació en català.
- Capçalera `PublicPrismaShell`, modals compartits `PublicPrismaSummary` i `prisma-resum.js` + `prisma-resum.css`; `prisma-perfils.js` només connecta els clics i l'accordion.
- Continua exclusivament en DEV/noindex i requereix el gate existent `WEB_PROFILES_READ_ONLY_ENABLED=1`.

## Fitxers de la release WEB
- `web/app/inc/PublicProfilesReadOnlyPage.php` → `htdocs/app/inc/PublicProfilesReadOnlyPage.php`
- `web/app/inc/PublicProfilesOriginalLayout.php` → `htdocs/app/inc/PublicProfilesOriginalLayout.php`
- `web/public/css1619773569/perfils.min.css` → `htdocs/public/css1619773569/perfils.min.css`
- `web/public/js1619773569/prisma-perfils.js` → `htdocs/public/js1619773569/prisma-perfils.js`
- Dependències **ja al main**: `PublicCddCmsLayout.php`, `PublicPrismaShell.php`, `PublicPrismaSummary.php`, `prisma-resum.js`, `prisma-resum.css`, `public/ajax/mostrar_tastet.php`, header/footer compartits.
- El manifest `sif/config/pay-domain-deployment.json` registra els tres fitxers nous. No pujar la WEB sencera, ni les carpetes privades o de proves.

## Proves i acceptació
1. `php -l web/app/inc/PublicProfilesOriginalLayout.php` i `php -l web/app/inc/PublicProfilesReadOnlyPage.php`.
2. `php web/tests/public_profiles_original_layout_test.php`, `php web/tests/public_profiles_page_test.php`, `node web/tests/public_profiles_original_parity_no_db.cjs`, `node web/tests/public_profiles_gate_test.cjs`.
3. SQL SELECT-only de `web/database/diagnostics/web_dev_profiles_readonly_preflight_2026_11_02.sql` a **web_dev**, revisar l'equivalència amb `gestio` sense sobreescriure dades.
4. GET i HEAD de la pàgina; navegació 390/768/1440 px i comparació visual amb WWW original: quatre blocs CMS, cards, imatges 200, FAQ accessible, botó resum/iframe, enllaços de curs/edicions i menú únic.
5. Els detalls `/perfils-professionals/{slug}` tenen el seu gate separat `WEB_ACCREDITATION_DETAIL_ENABLED`: comprovar-lo sense habilitar-lo automàticament.

**Proves fetes en aquesta preparació:** inspecció dels blobs a GitHub, comprovació sintàctica V8 de JavaScript i comprovació estàtica de la consulta i les dependències. **No** s'ha executat PHP real, MySQL del hosting, navegador real o FTP; cap d'aquests PASS es pot inferir de la fusió GitHub.

## Operació
Fer backup FTP selectiu. Sense activar cap flag nou: si l'actual WEB-DEV ja té `WEB_PROFILES_READ_ONLY_ENABLED=1`, mantenir-lo. El resum del curs exigeix a més `WEB_CATALOG_READ_ONLY_ENABLED=1` al DEV. Si falta, mostrar el missatge de fallada i conservar el link a la fitxa. Ni correus ni pagaments. Si apareix un error 503 o problemes de paritat visual, revertir només els fitxers publicats.
