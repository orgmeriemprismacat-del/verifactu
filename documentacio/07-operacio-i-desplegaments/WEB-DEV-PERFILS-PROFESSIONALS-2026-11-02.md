## 04/11/2026 — HTTP 200 buit a `/ajax/mostrar_tastet.php` en perfils professionals

Diagnòstic real aportat per la responsable al navegador: per al curs **AGC** `http=200`, `modalHTML=false`, `jsCarregat=true`. Posteriorment informa que el cos de la resposta és buit. Al codi de GitHub, `PublicPrismaSummary::respondHtml()` sempre emet el modal o un error tipificat, de manera que un 200 amb cos buit no coincideix amb el seu contracte.

**Discrepància comprovada:** la ruta de compatibilitat `Curs::crearTastet()` és condicionada per `dispositiu=ordinador`. La portada té fallback que envia aquest paràmetre; el controlador JS de perfils demana `scope=profile` però no `dispositiu`. Si el servidor executa el camí legacy, pot retornar exactament HTTP 200 amb cos buit. Falta comprovar en el servidor si és un fitxer antic/OPcache, un `HTTP_HOST` imprevist o un altre problema de desplegament.

**Correcció:** `web/public/ajax/mostrar_tastet.php` continua sent l'únic punt d'entrada i `PublicPrismaSummary` l'únic generador del modal en DEV. Les peticions amb un `scope` reconegut i `SIF_ENV=development` es deriven obligatòriament al controlador únic, fins i tot si el `HTTP_HOST` difereix: el mateix `PublicPrismaSummary::assertAllowed()` manté les restriccions exactes d'host i bandera i retornarà un error si no s'aproven. S'emet el marcador **`X-Prisma-Summary-Dispatch: shared`** en la resposta. El fallback legacy de producció/PRE i els seus requisits històrics es conserven.

**Desplegament únic obligatori per a aquesta reparació:** `web/public/ajax/mostrar_tastet.php` → `htdocs/public/ajax/mostrar_tastet.php`. Confirmar que al Network inspector la petició `?codi=AGC&tipus=0&scope=profile` retorna `X-Prisma-Summary-Dispatch: shared` i conté `div.prisma-summary-modal`, o que informa un error HTTP/diagnòstic tipificat. Si continua HTTP 200 buit **sense la capçalera**, el servidor no està executant aquesta versió del punt d'entrada (verificar ruta FTP, còpies i OPcache). No indicar que el problema és de dades sense aquesta comprovació.

Sense modificació de la BD, CSS, flags o altres rutes PAY/SIF. Proves de PHP/MySQL/HTTP al hosting pendents.

## 03/11/2026 — Tastet de perfils professionals

Una captura real de `/perfils-professionals` mostra que «Mostra'n un tastet» no obre el resum, i els missatges d'error es reparteixen entre l'àrea de text i la caràtula, desplaçant el botó.

**Causa de codi comprovada:** el catàleg de perfils havia recuperat el contracte original (`perfils + informacio`, sense edició necessàriament oberta), però el controlador de resum `PublicPrismaSummary` només acceptava `curs.ESTAT='1'` i exigia `WEB_CATALOG_READ_ONLY_ENABLED`. Aquestes portes no coincideixen amb les del llistat de perfils. No hi ha accés HTTP directe al servidor per acreditar quin error exacte retornava.

**Solució:** mode explícit `scope=profile` dins el mateix `PublicPrismaSummary`. Conserva `SIF_ENV=development`, host `web-dev.prisma.cat` i exigeix `WEB_PROFILES_READ_ONLY_ENABLED=1`, sense activar ni alterar el catàleg. Abans de mostrar dades confirma que el codi apareix com a acreditat a `perfils` de l'any actual/anterior o com a pendent explícit a `informacio.ID_PERFILS_PENDENT` d'una edició publicada i no anul·lada/pendent. Cap curs privat, cap promoció d'acreditacions d'un any antic, cap preu/facturació ni inscripció. La maquetació segueix a càrrec del modal compartit.

`prisma-resum.js` ara col·loca el missatge d'error **fora** de `.curs-perfil-container`, evita una tercera columna dins de la caràtula i pot indicar HTTP + motiu predefinit procedent del header de DEV. `prisma-perfils.js` ja no duplica l'error del controlador compartit. La pàgina carrega les versions `prisma-resum.js?ver=4` i `prisma-perfils.js?ver=2` per invalidar la cache antiga. **No es modifica el CSS original.**

**Fitxers PHP per desplegar:** `web/app/inc/PublicPrismaSummary.php`, `web/app/inc/PublicProfilesOriginalLayout.php`.
**Fitxers JS per desplegar:** `web/public/js1619773569/prisma-resum.js`, `web/public/js1619773569/prisma-perfils.js`.
**Prerequisit:** `web/public/ajax/mostrar_tastet.php` ja ha d'encaminar WEB-DEV a `PublicPrismaSummary::respondHtml()` (es conserva); `WEB_PROFILES_READ_ONLY_ENABLED=1` ja està habilitat si es veu la pàgina. No cal activar `WEB_CATALOG_READ_ONLY_ENABLED`.

**Validacions:** `php -l` dels dos PHP; `php web/tests/public_prisma_summary_test.php`; `node web/tests/public_prisma_summary_contract_test.cjs`; `node web/tests/public_profiles_summary_feedback_test.cjs`; comprovació visual de botó/imatge i modal a 390/768/1440 px; GET a `/ajax/mostrar_tastet.php?codi=CODI_REAL&tipus=0&scope=profile`. Sense accés a MySQL/HTTP del hosting en aquesta sessió; no atribuir PASS a un desplegament només per la fusió GitHub.

## 03/11/2026 — Llistat buit després de recuperar el CMS

Incidència comunicada: «El llistat de cursos per perfil encara no està verificat en aquest entorn de proves». El controlador anterior retornava `[]` tant si la consulta de `UNION ALL` no trobava res com si MySQL llançava `mysqli_sql_exception`. La consulta també exigia una edició `curs.ESTAT = '1'` vinculada per hores/GTAF, condició addicional que el llistat original `mostrar_tots_perfils.php` no tenia i que podia eliminar tots els perfils acreditats.

Reparació: lectura **obligatòria** d'acreditacions confirmades de `perfils + perfils_list + informacio + amigable` per any escolar, segons el criteri original. L'error SQL ja no es converteix en llistat buit. Lectura **separada** dels pendents explícits amb edició publicada de l'any vigent, que no pot fer desaparèixer els confirmats si encara falla la seva migració. L'error dels pendents es registra amb `WEB_PROFILES_PENDING_QUERY_FAILED` i s'avisa visualment de la cobertura parcial. Zero registres de les consultes resoltes produeix un missatge diferent: «No consten cursos amb perfils registrats...».

Cap dada fiscal ni acreditació inferida. No s'ha canviat cap BD ni flag. S'han afegit comprovacions estructurals i SQL SELECT-only per comparar els registres de `perfils` amb el subconjunt filtrat abans per edicions. **Pendent** executar els SELECT a `web_dev` i validar PHP/MySQL/HTTP/visual al hosting; fins llavors no s'afirma que els cursos hagin reaparegut en línia.

## 03/11/2026 — Segona revisió del 503 persistent

La pàgina continua mostrant WEB_PROFILES_UNAVAILABLE en WEB-DEV, de manera que la reparació prèvia de l'ORDER BY no ha demostrat resoldre el problema. S'ha identificat que la consulta acadèmica rebutja **zero resultats** amb 503 i que el CMS rebutja els casos de **zero o diversos registres actius**. També es llançava una excepció si faltava el placeholder `#perfils` o si una fila històrica tenia un URL invàlid.

La reparació és conservadora: si el conjunt acadèmic és buit o la consulta acadèmica falla, no s'inventen acreditacions i es conserva el CMS amb un missatge d'estat al lloc del llistat. Si falta el registre CMS, es renderitza exclusivament un esquelet explícitament marcat com a incomplet (mai presentat com a contingut editorial migrat). Amb diversos registres CMS es llegeix l'últim modificat i es registra l'anomalia, pendent de conciliació. Un bloc de FAQ/històric o una fila de render incorrecta ja no es converteix en un 503 global. Els errors bloquejants mantenen HTTP 503 però indiquen una fase fixa de desenvolupament `WEB_PROFILES_UNAVAILABLE_PROFILES`, `_CMS` o `_HTML`, sense dades SQL ni dades personals.

**Pendent per verificar:** la font real de dades i CMS de `web_dev`; PHP runtime, MySQL/HTTP i visual de la pàgina després del FTP. No es modifica cap BD, cap flag, ni PAY/SIF.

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
