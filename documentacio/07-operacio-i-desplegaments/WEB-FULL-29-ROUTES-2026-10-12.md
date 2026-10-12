# WEB completa — 29 destinacions PHP de WWW (12/10/2026)

## Estat i decisió tècnica

Incidència [#688](https://github.com/orgmeriemprismacat-del/verifactu/issues/688), després de la release parcial [#661](https://github.com/orgmeriemprismacat-del/verifactu/pull/661).

**NO-GO de substitució completa WWW, PAY, PRE i PROD.** No es pot inferir cobertura WEB completa de l'inventari del checkout. Els 29 destins de la revisió original queden enumerats amb la font exacta (blob Git) a [`web/config/full-web-route-dispositions.json`](../../web/config/full-web-route-dispositions.json).

Els 24 destins de contingut **requereixen recuperació, inspecció del JS/AJAX/CSS, canvi d'URLs de producció i proves**. Aquest document no aprova la seva recuperació com a còpia literal. Els 3 destins `pagina_confirmacio_inscripcio.php`, `pagina_pagament.php` i `pagina_efectuar_pagament.php` **no** poden tornar a WWW amb el codi antic; cal decidir compatibilitat segura a PAY o retirada explícita amb gestió dels intents històrics, GET/POST i callbacks. Els 2 sense font (`pagina_autor.php` i `pagina_tallers.php`) necessiten reconstrucció funcional o retirada SEO revisada.

## Protecció aplicable immediatament

`web/.htaccess` tenia `ErrorDocument 404 /pagina.php`, però `pagina.php` falta a la release WEB. Es canvia a `/errors/404.html`, resposta estàtica sense scripts, formularis, dependències, dades ni URLs productives. L'HTML s'afegeix al manifest de paquet. És una **correcció de fallback**, no una substitució del contingut real de `pagina.php` ni una solució dels 29 destins.

## Verificació reproduïble

```sh
node web/tests/web_full_release_route_plan_test.cjs
node web/tests/web_full_release_route_plan_test.cjs --require-full-web-ready
node web/tests/web_release_route_coverage.cjs --require-all-php-rewrite-targets
```

La primera ordre comprova l'inventari i la inclusió del fallback estàtic; les altres dues han de continuar fallant mentre faltin destins o proves. No considerar una resposta HTTP 404 del fallback com una pàgina funcional.

## Pendents per GO

1. Revisar cadascuna de les 24 pàgines de contingut i els seus recursos, amb proves de navegador i origen per entorn.
2. Substituir/retirar les 3 pantalles de cobrament després de verificar compatibilitat de tokens, ordres antigues i callbacks tardans, sense REDSYS legacy.
3. Decidir i documentar les 2 rutes sense font segons SEO, navegació i contingut.
4. Després de la implementació, reconciliar el pla i el manifest amb el nou main, construir el paquet, validar hashes, DNS/TLS, grants BD, Apache i E2E DEV.

**Aprovació:** només la correcció defensiva del 404 i la classificació tècnica. **Decisions funcionals de redirecció/retirada:** pendents, no inventades. Cap FTP, SQL, emissió o activació real autoritzats.


## 12/10 — Primer lot recuperat en codi amb gate tancat

S'han **preparat (no activat)** `pagina.php` i `pagina_nofollow.php`, 3 CSS d'origen conservat i un JS nou amb peticions WEB de lectura (header/footer); el JS legacy no es promociona perquè feia GET mutador al butlletí i crides a PRODUCCIÓ. `PublicGenericContentPage` fa lectura CMS amb consulta preparada (URL, pàgina activa, contingut, imatge), rebutja ambigüitat, limita les rutes, saneja HTML i retorna 404/503 reals quan no hi ha dades o aprovació. No s'executa `Page.php` antic (errors d'imatge i condicions). No es recuperen els imports antics de `parametres_connexio.php`.

**Activació deliberadament bloquejada:** `SIF_ENV=development`, `Host=web-dev.prisma.cat` i `WEB_GENERIC_PAGES_ENABLED=1` són necessaris simultàniament; sense aquests retorna 503 sense accedir a BD. No habilitar el flag abans d'E2E. No es pot activar a PRE ni PROD amb aquesta implementació. Les entrades encara són de **codi preparat**, no de release web funcional.

**Pendent abans de GO:** dades CMS i plantilla real de cada ruta, FAQ/FISS (AJAX no promoguts), imatges, JSON-LD, qualitat de HTML després de sanejament, consentiment de WWW, compatibilitat d'enllaços i Bootstrap/header, proves HTML i HTTP amb host/flag, verificació de CSS/fonts. La navegació de capçalera legacy utilitza atributs inline que la CSP estricta bloqueja: cal substituir-la per gestors locals. El butlletí GET queda inactiu en aquest JS; mai no s'hauria d'habilitar com a efecte lateral accidental.

Execució reproduïble:
```sh
php -l web/inc/PublicGenericContentPage.php
php -l web/pagina.php
php -l web/pagina_nofollow.php
node --check web/js1619773569/mostrarPagina.min.js
node web/tests/web_full_release_route_plan_test.cjs
node web/tests/web_release_route_coverage.cjs
```

**Estat:** fonts al Git de la PR; no hi ha proves PHP/MySQL/Apache/navegador executades ni autorització FTP.


### Conciliació del manifest fiscal amb main

El 12/10, després d'afegir les pàgines DEV, main ha incorporat la migració i els repositoris del bloqueig bilateral de pagament SIF. S'inclouen com a **fonts empaquetades, no executades**: `database/migrations/2026_10_12_000006_create_enrollment_payment_flow_lock.sql`, `src/Repository/EnrollmentPaymentFlowLockRepository.php`, `src/Repository/InvoiceBeforePaymentRedsysGuardRepository.php`. Cal repetir `--require-complete` i verificar que no hi ha altres omissions amb cada nou main. Sense accés executiu al hosting ni autorització SQL.


**Ajust de fail-closed:** `/preguntes-frequents`, `/activitats-formacio-interes-serveis-socials` i `/app/reglets-cuisenaire` retornen 503 explícit encara que el flag DEV s'habiliti, fins que es recuperin FAQ/FISS i l'aplicació incrustada. No s'accepta una pàgina visualment incompleta amb HTTP 200. Afegida prova PHP del sanejador sense BD: `php web/tests/public_generic_content_page_test.php`. No s'ha executat aquí.

## 12/10 — Reparació del subarbre CMS, FAQ/FISS i recursos

**Correcció aplicada en codi:** les pàgines genèriques no injecten més `ajax/mostrar_header_2.php` ni `ajax/mostrar_footer_2.php`: aquests fragments incorporaven formularis i comportament legacy incompatibles amb la CSP. El layout s'emet al servidor amb navegació local, sense scripts, formularis, píxels o analítica. La regla CSP continua restrictiva, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Cache-Control: no-store` i `X-Robots-Tag: noindex`.

`PublicGenericContentSections.php` afegeix dues seccions **exclusivament read-only**. FAQ consulta `faq` amb `TIPUS=1`, `CURS='TOTS'`, `APARTAT=0 OR IS NULL` (tipus real INT segons `web/database/bootstrap/web_dev_2026-10-10.sql`), ordena i presenta `details/summary` sense JavaScript, sanejant respostes. FISS llegeix cursos públics i actius amb camp FISS, agrega per curs i autoritza únicament enllaços locals `/cursos/...`. Amb zero registres, sobreabundància, fila invàlida o error de base de dades retorna 503: **no es presumeix que `web_dev` contingui dades**.

`/app/reglets-cuisenaire` continua 503 deliberat: no hi ha encara una aplicació recuperada i auditada. Altres pàgines genèriques depenen de la mateixa validació del contingut CMS i no es publiquen sense revisar-lo.

**Dependències CSS:** `estructura.min.css` importa `variables.min.css`, que faltava a `web/`. Recuperat de `codi-drive/web-actual` amb blob Git **`3f005e3d619c1e3f4487f9e5046b27e2476b973e`**, idèntic a `original/web`. La release empaqueta ara 4 CSS del subarbre i comprova que els `@import` existents siguin locals i inclosos. Retirat el JS temporal `mostrarPagina.min.js`, que ja no es carrega.

**Proves noves / reproducció:**
```sh
php -l web/inc/PublicGenericContentPage.php
php -l web/inc/PublicGenericContentSections.php
php web/tests/public_generic_content_page_test.php
php web/tests/public_generic_content_sections_test.php
node web/tests/public_generic_gate_test.cjs
node web/tests/web_full_release_route_plan_test.cjs
```
El test local realitzat en PHP 8.4 d'una còpia amb blob **idèntic** de `PublicGenericContentSections.php` ha superat `php -l` i 8 comprovacions pures de FISS (cap MySQL). La màquina de comprovació no disposa d'`ext-dom` ni `mysqli`; **no s'han executat** el sanejador real, el lector de BD, la suite HTTP/Apache ni el navegador contra `web_dev`. Els scripts versionats exigeixen les extensions i el hosting adequats. No etiquetar-los PASS fins a executar-los.

**Manifest SIF:** actualitzat de manera no executiva per incorporar canvis recents de lock de pagament, PACK/GRUP i custòdia PDF. És inventari, no evidència de paquet construït. Cap migració aplicada. **Estat: codi preparat, bandera OFF, DEV no verificat, WWW completa NO-GO.**


### Reconciliació final de fonts i límits de l'evidència

La branca ha estat reconciliada amb **main@c61321332eba1bd2f145e83494b2ac7982475e13** mitjançant el merge de codi `8cc923bcb449cc50dc887fd2d030dce8a078af2a`, preservant les proves i les llibreries de privadesa PAY aprovades a main. L'inventari resultant preveu **717 fonts SIF, 89 fonts PAY i 599 fonts WEB de runtime** (1.405 destins de manifest, no recompte de fitxers físics del ZIP). Auditoria de l'arbre Git de la branca: **0 fonts manifestades absents, 0 PHP/SQL fiscals nous omesos i 0 destins WEB repetits**, arbres no truncats. Això no és una reconstrucció `--require-complete` ni un PASS del paquet físic.

El lector FAQ/FISS ara està codificat i exposat **només rere el triple gate de WEB-DEV**. L'endpoint intern de l'aplicació reglets segueix 503. L'script SQL read-only `web/database/diagnostics/WEB_GENERIC_FAQ_FISS_DEV_READ_ONLY.sql` permet contrastar les dades reals quan s'autoritzi accés al servidor. No s'han donat per passades les proves amb `web_dev`, `ext-dom`, Apache, navegador ni l'E2E. **`WEB_GENERIC_PAGES_ENABLED` roman OFF a la configuració de desplegament; PRE i PROD queden bloquejats per codi.**

**Fonts de veritat:** PR #697, incidència #688, manifest actual del HEAD de la branca i `WEB-GENERIC-CODE-STAGING-2026-10-12.json`. Les mencions històriques anteriors a 702 o 712 fonts SIF corresponen a snapshots previs i no s'han d'utilitzar per desplegar.

 
## 12/10 — Contacte, recuperació read-only a DEV (sense activació)

`pagina_contacte.php` és ara una tercera destinació **preparada en codi**, no una ruta publicada. L'origen històric carregava gtag, jQuery/CDN i `mostrarContacte.min.js`; aquests recursos no es promocionen. El nou `PublicContactPage.php` és de lectura exclusiva sobre una única fila activa de `web_dev.contacte`, mostra adreça, codi postal, població, telèfons, email i horaris com a text escapat. Sense mapa incrustat, formularis, píxels ni JS. Dades absents, duplicades o malformades donen HTTP 503; mètodes no segurs 405; rutes alienes 404.

**Gate independent OFF**: `SIF_ENV=development` + `HTTP_HOST=web-dev.prisma.cat` + `WEB_CONTACT_READ_ONLY_ENABLED=1`. Amb qualsevol altra combinació respon 503 sense accedir a BD. Es mantenen el noindex, la CSP i els recursos locals. El flag no s'ha d'activar abans de comprovar la fila de contacte, l'adaptador DB, el renderitzat, recursos CSS, navegació, accesibilitat i l'E2E HTTP des del navegador. La versió de lectura no acredita la funcionalitat d'un possible formulari de contacte antic; no és un GO de WWW.

Tests incorporats però no declarats PASS fins a executar-los a l'entorn adequat: `php -l web/inc/PublicContactPage.php`, `php web/tests/public_contact_page_test.php`, `node web/tests/public_contact_gate_test.cjs` i `node web/tests/web_full_release_route_plan_test.cjs`. La release completa continua NO-GO.

 
## 12/10 — Catàlegs CDD i subvencionats en staging defensiu (5/29)

Preparats en codi (no activats) `/competencia-digital` → `pagina_cdd.php` i `/cursos-subvencionats` → `pagina_cursos_subvencionats.php`, reutilitzant el lector `PublicCatalogReadOnlyPage.php`. Les condicions `i.ESTAT=1`, `c.PUBLIC=1`, `c.ESTAT='1'`, `c.CDD<>0` per CDD i `i.TIPUS_CURS='S'` per subvencions provenen dels AJAX històrics inspeccionats; no es promociona cap AJAX antic. La consulta de cursos agrupa per curs/URL/any escolar, limita 100 resultats i només admet URLs locals `/cursos/...`. Les preguntes freqüents són `faq.TIPUS=4` (CDD) o `5` (subvencionats), lectures sense escriptures i respostes HTML sanejades.

**Punts que NO acrediten paritat funcional:** selecció de cursos per any escolar històric (inclou la dependència `params.DATAF_MAX_CDD_ANY_ANTERIOR`), missatge especial legacy «Actualment no tenim cap curs subvencionat disponible», imatges, formatació de targetes i FAQ; `web_dev` real podria estar buit. Sense dades o amb més de 100 cursos, el candidat falla tancat (503), no presenta una llista inventada. No és acceptable publicar-lo com a substitut complet de WWW sense una decisió funcional i E2E.

**Gate OFF** per defecte i independent dels altres: `SIF_ENV=development`, `HTTP_HOST=web-dev.prisma.cat` i `WEB_CATALOG_READ_ONLY_ENABLED=1` simultàniament; PRE/PROD bloquejats. CSP estricta, noindex, cap script, formulari, cookie nova, seguiment de tercers o ruta Redsys. Tests afegits en codi: `php web/tests/public_catalog_page_test.php` i `node web/tests/public_catalog_gate_test.cjs` (+ `php -l` de 3 fitxers). No s'han executat contra dades/Apache/hosting; cap FTP ni SQL. **5 de 29 PHP preparats però desactivats, 24 encara absents, 0 rutes noves acreditades. NO-GO WEB completa.**

 
## 12/10 — Equip docent i autors: llistats públics read-only (7/29)

Preparats, **sense activar ni publicar**, `pagina_docents.php` i `pagina_autors.php` amb el lector `PublicPeopleListPage.php`. La lectura de `web_dev.personal` i `web_dev.honoraris` replica la selecció general de persones actives i perfils `tutor` / `autor` o `duo`, filtrant cursos de prova i registres no actius. Usa `EXISTS` perquè una persona amb diversos cursos no aparegui duplicada. Es llegeixen i s'emeten **nom i cognoms exclusivament**; mai DNI, IBAN, imports, correus o telèfons. No s'han incorporat ni els AJAX, ni els JS de consentiment antic, ni GTM ni recursos de producció.

**Paritat incompleta:** s'han evitat els enllaços a fitxes individuals `/docents/(...)` i `/autors/(...)`, ja que els PHP de detall segueixen sense recuperar i crear-los ara faria enllaços trencats. La llista d'autors legacy excloïa dues identitats concretes; la regla de negoci i la seva justificació s'han de validar abans d'activar, no copiar cadenes personals sense autorització. Falten fotografies públiques, CSS específic, SEO/meta, consistència de noms en les dades, i validació d'accessibilitat. Si no hi ha registres elegibles, retorna 503 en lloc d'una pàgina aparentment completa.

**Gate independent OFF** `WEB_PEOPLE_LIST_ENABLED=1`, `SIF_ENV=development`, `HTTP_HOST=web-dev.prisma.cat`; cap PRE ni PROD. Proves PHP pures i 14 casos de gates incorporats al workflow, no declarats PASS fins a executar. Cap SQL executat ni FTP. **7 PHP del lot inicial preparats però desactivats, 22 absents i 0 rutes noves provades en entorn real. La WEB completa continua NO-GO.**

## 12/10 — Perfils professionals: llistat read-only sota gate (8/29)

La branca #697 incorpora `pagina_perfils.php` i `PublicProfilesReadOnlyPage.php`, només com a **candidat de codi** per a `/perfils-professionals`. Consulta exclusiva de lectura (`perfils`, `perfils_list`, `informacio`, `amigable`, `curs`) i exigeix **edició activa i pública**; enllaços només locals `/cursos/...`, textos escapats i llistat per curs escolar/perfil. No s'incorporen AJAX, analítica, formularis, pagaments o recursos remots de la pàgina legacy.

Gate propi `WEB_PROFILES_READ_ONLY_ENABLED=1`, únicament `SIF_ENV=development` i host exacte `web-dev.prisma.cat`; **OFF per defecte**. En PRE/PROD sempre 503. No s'activa ni es desplega. Queden pendents paritat de tall acadèmic (`params.DATAF_MAX_PERFILS_ANY_ANTERIOR`), FAQ tipus 3, CSS/targetes històriques i fitxes individuals, així com MySQL `web_dev`, HTTP/Apache, navegador/accessibilitat i FTP. Tests de PHP pur, gate i lint versionats; cap execució contra BD ni servidor acreditada.

**Estat acumulat: 8/29 destinacions amb codi preparat desactivat; 21/29 sense PHP; 0 E2E nous acreditats. WEB completa NO-GO.**

## 12/10 — Cursos d'estiu i sortejos: recuperació controlada (11/29)

Preparats a WEB-DEV i **desactivats** els tres PHP següents:

- `pagina_cursos_nomes_edicions_estiu.php` → `/cursos-exclusius-estiu`, amb `PublicSummerCatalogPage` (mode `exclusive`). És una aproximació restrictiva de futures edicions públiques 07/08 sense edicions no estivals del mateix curs/any, **no és paritat** de `Curs::__esCursPerNomesEstiu()`.
- `pagina_cursos_escola_estiu.php` → `/cursos-estiu`, amb `PublicSummerCatalogPage` (mode `summer`): edicions 06/07/08, `PUBLIC=1`, `ESTAT=1`, `DATAI>=CURRENT_DATE()`. Cap promesa d'inscripcions obertes, ni reproducció del calendari `dies-inscriu-cursos`.
- `pagina_sortejos.php` → `/sortejos`, amb `PublicContestsReadOnlyPage`: CMS públic i historial FAQ (`TIPUS=6`, `APARTAT IS NULL`, `CURS='TOTS'`) amb sanejador HTML preexistent. No interpreta codi antic de concursos com a sorteigs vigents; no incorpora formularis ni continguts de xarxes externes.

Els dos flags nous són **independents i OFF per defecte**: `WEB_SUMMER_CATALOG_READ_ONLY_ENABLED` i `WEB_CONTESTS_READ_ONLY_ENABLED`. Cal `SIF_ENV=development` i host exacte `web-dev.prisma.cat`. Fora d'aquests límits, HTTP 503 per codi abans de qualsevol consulta; POST retorna 405. El contingut sense fonts publicables o sense files vàlides falla tancat; no es construeixen pàgines buides inventades.

No s'han recuperat les dependències AJAX/JS, analítica de tercers, pagaments antics o efectes laterals. Pendents: proves PHP pur i gates (ara només versionades), comprovació MySQL real, reconstrucció visual/SEO/URL, classificació d'estiu i talls d'inscripció, comprovació de sorteigs vigents per procediment autoritzat, i E2E d'Apache/navegador per FTP. Cap desplegament ni activació acreditats.

**Total ara: 11 PHP preparats i apagats, 18 absents, 0 rutes noves acreditades E2E; NO-GO WEB completa/PRE/PROD.**

## 12/10 — Trobades en línia read-only; jornades en decisió (13/29)

Recuperades **sense activar** `pagina_trobades.php` i `pagina_trobada.php` mitjançant `PublicMeetingsReadOnlyPage` i el gate independent `WEB_MEETINGS_READ_ONLY_ENABLED=1` (OFF per defecte, només `SIF_ENV=development` + `web-dev.prisma.cat`). La consulta de lectura a `trobades`/ `amigable` mostra únicament títol, data i URL pública autoritzada. El detall requereix slug local exacte, no exposa DNI de ponents, codis promocionals, mailing, documents privats ni vídeos. La paritat de textos, cursos relacionats, imatges, SEO i navegació resta pendent. Cap formulari ni escriptura SQL es recupera.

Investigació addicional de `pagina_jornades.php`: al codi de referència el constructor `Jornades` llança sempre l'excepció 302 i el PHP `ajax/mostrar_pagina_jornades.php` té comentada la construcció del contingut. No hi ha pàgina funcional completa per recuperar literalment. **Decisió pendent de reconstruir o retirar amb revisió SEO**, sense forçar una redirecció inventada.

Proves PHP pur/gates/manifest/CI afegides en codi, però sense execució acreditada contra PHP real de servidor, `web_dev`, Apache, navegador o FTP.

**Estat: 13/29 preparades desactivades, 16/29 absents, 0 E2E; NO-GO WEB completa.**

## 12/10 — Fitxes CDD, perfils i tutor read-only: 16/29

Aquesta branca prepara `pagina_curs_cdd.php`, `pagina_perfil.php` i `pagina_tutor.php` sense activar-los. `PublicAccreditationDetailPage` recupera selectivament l'enllaç legacy `/competencia-digital/:slug` i `/perfils-professionals/:slug` vers `/cursos/:slug`: consulta `informacio`, `amigable`, `curs`, `perfils` i `perfils_list`, només sobre cursos/edicions públics i actius. No promet la paritat dels historials GTAF, cursos tancats, acreditacions anteriors o tota la informació legal de cada edició. Mostra títol/any escolar/edició/perfil, escapats, i únicament URL local de curs.

`PublicTutorDetailPage` reprodueix una fitxa mínima de docent actiu utilitzant només `personal.NOM` i `COGNOMS`; un `EXISTS` amb `honoraris` verifica la condició de tutor. Cap identificador personal, IBAN, dades de contacte, curriculum, fotografia ni fitxa privada es mostra al navegador. És una versió deliberadament incompleta del detall original que requereix paritat de continguts públics i criteris d'autorització abans de publicar.

Flags independents `WEB_ACCREDITATION_DETAIL_ENABLED=1` i `WEB_TUTOR_DETAIL_READ_ONLY_ENABLED=1`: **OFF per defecte**; codi limita a `SIF_ENV=development` i host exacte `web-dev.prisma.cat`. Sense AJAX, JS legacy, cookies, pagaments, escrits SQL ni URLs externes. `pagina_autor.php` continua pendent de decisió de reconstrucció/retirada, perquè no hi ha font legacy original. Els tests PHP purs, gates i workflow estan preparats en codi, **no hi ha execució acreditada contra PHP/MySQL/Apache/HTTP/FTP real**.

**16/29 PHP preparats desactivats, 13 absents, 0 noves rutes E2E acreditades. WEB completa NO-GO.**

## 12/10 — Tastets llistat i fitxa: read-only amb gate independent (18/29)

Preparats `pagina_tastets.php` i `pagina_tastet.php` sota `PublicTastetsReadOnlyPage.php`. El codi no assumeix que hi ha taula `tastets`; revisades les classes originals `Tastets` i `Tastet`, les dades vénen de `reptes` (estat actiu) i `amigable`. El llistat mostra exclusivament títols i rutes /tastets locals; el detall mostra el títol i enllaç de retorn. `SHORT_DESC` i `PRESENTACIO` són **identificadors de registres en `textos`**, no HTML directe: no es mostren ni s'inventa contingut fins a una adaptació del lector de text verificat.

El flag `WEB_TASTETS_READ_ONLY_ENABLED=1` és OFF per defecte i exigeix `SIF_ENV=development` + `web-dev.prisma.cat`; PRE/PROD sempre 503. No es recuperen sessions, vídeo, promocions, mailing, formularis o inscripcions. S'afegeixen test pur de renderització, gates PHP/Node, checklist de manifests i passos CI; no són execucions acreditades a BD/hosting.

Pendents la reconstrucció funcional de presentació i textos de `textos`, CSS, publicació SEO, dades `web_dev`, validació PHP, HTTP/Apache, navegador i FTP. **18/29 PHP preparats però apagats, 11 absents, 0 rutes noves E2E. NO-GO WEB completa.**

### 12/10 — correcció de consistència de les fitxes recentment preparades

A `PublicAccreditationDetailPage`, la relació entre `perfils` i `curs` comprova ara també **`p.hores = c.HORES`**, com l'origen AJAX d'acreditacions, per evitar atribuir un perfil a una edició amb una durada diferent. L'`ORDER BY` especifica `c.CURS_ESCOLAR / c.ANY / c.MES` sense ambigüitat a les consultes amb dues taules de curs escolar.

A `PublicTutorDetailPage` s'alineen els filtres bàsics de `honoraris` amb `PublicPeopleListPage`: exclusió de documents sentinella `0,1,X`, patró de document controlat i exclusió dels codis de prova amb `0`, a més del rol tutor/ESTAT/PROVA/JOR. **No es publica el DNI**; es fa servir només al servidor en `EXISTS`. Cal revisar en dades reals si les regles històriques d'exclusió segueixen vigents. Cap gate activat ni prova real de BD acreditada.

## 12/10 — Descomptes informatius vs. transaccionals (20/29)

`pagina_descomptes.php` i `pagina_descomptes_usoc.php` preparats únicament com a informació estàtica limitada, amb `PublicDiscountInformationPage.php`. Recuperen **les categories existents al codi públic legacy**, no l'oferta econòmica: no es publiquen percentatges, imports, dates de vigència, descomptes garantits ni promeses de recalcul automàtic. El text avisa que la informació és orientativa i que condicions i preu els ha de validar el circuit de contractació vigent. La CSS és local, sense analítica, dependències de tercers, formularis, AJAX, càlculs, sessions, escrits SQL o pagaments.

Gate `WEB_DISCOUNT_INFO_ENABLED=1`, **OFF per defecte**, només `SIF_ENV=development` i `web-dev.prisma.cat`. PRE/PROD retornen 503. Tests PHP/Node de renderització i gates, manifest i workflow preparats en font però no executats contra PHP/Apache/HTTP/hosting real.

**IMPORTANT:** `pagina_descompte_amic.php` i `pagina_descompte_grup.php` NO s'han recuperat. La revisió del legacy mostra un procés transaccional (formularis, dades personals, imports, inscripció i comunicacions) amb AJAX d'enviament. Acció inventariada: `REPLACE_WITH_SIF_SAFE_FLOW_OR_EXPLICIT_RETIRE`, no copia literal. El contracte d'import, descompte, grup, beneficiaris i confirmació ha de passar pel circuit canònic SIF/PAY i per decisions aprovades a GitHub. Cal garantir procedència de dades, consentiment, idempotència, inscripció i factura/cobrament abans de GO.

**Total: 20 de 29 PHP preparats amb gates OFF, 9 absents, cap E2E acreditat; WEB completa NO-GO.**

### Correcció post-auditoria de navegació de descomptes

Retirats del nou renderer informatiu els enllaços actius a `/descompte-amic` i `/descompte-curs-grup`: aquests processos transaccionals encara estan absents de la release i no s'han de presentar com si funcionessin. Es conserva només l'enllaç informatiu local a `/descomptes-usoc`, també darrere del mateix gate DEV/OFF. Test de no regressió incorporat; cap canvi a flags ni desplegament.

## 12/10 — Contractes pendents per a les 9 destinacions encara absents

Les **9 rutes restants no són fitxers perduts per recuperar amb una còpia literal**. S'han inventariat al contracte `web/config/full-web-remaining-route-blockers.json` amb estat `PENDING`, sense promoure-les al manifest ni declarar-los prova E2E.

| Bloc | PHP | Decisió pendent |
| --- | --- | --- |
| PAY legacy | `pagina_confirmacio_inscripcio.php`, `pagina_pagament.php`, `pagina_efectuar_pagament.php` | Adaptador segur de compatibilitat o retirada explícita, sense reactivació de Redsys/AEAT legacy |
| Descomptes transaccionals | `pagina_descompte_amic.php`, `pagina_descompte_grup.php` | Reimplementació SIF/PAY validada o retirada SEO acordada, sense AJAX ni preus del navegador |
| Contingut sense font o trencat | `pagina_autor.php`, `pagina_jornada.php`, `pagina_jornades.php`, `pagina_tallers.php` | Reconstrucció funcional basada en dades públiques aprovades o retirada SEO revisada |

Nova auditoria de `pagina_jornada.php`: el constructor de `Jornada.php` de referència és **buit**; `Jornades.php` llança excepció codi **302**. Hi ha una taula històrica `jornades`, però cap prova que el circuit antic sigui publicable o que el slug i estat actual siguin vàlids. `pagina_jornada.php` passa a `FUNCTIONAL_DECISION_REBUILD_OR_RETIRE`. No s'inventa una redirecció de SEO.

La ruta de facturació de WEB→PAY ha de respectar la confirmació de dades de facturació abans del pagament (decisió documentada a #713), però **no s'implementa en aquest lot**. No s'esborren les rutes de pagaments històrics mentre existeixi drenatge pendent.

El nou control `web/tests/web_remaining_unresolved_routes_test.cjs` falla si algun dels 9 fitxers és promocionat automàticament al manifest o desapareix de l'inventari sense una actualització conscient del contracte. És un control **estàtic**, no un test de servidor. No s'activa res a DEV/PRE/PROD i no hi ha cap FTP.

**Recompte sense inflar cobertura: 20/29 en codi desactivat; 9/29 pendents de decisions/implementació; 0 E2E nous. NO-GO.**

## 12/10 — Tallers read-only reconstruïts a partir de l'esquema (21/29)

`pagina_tallers.php` no existeix a les fonts legacy revisades, però el model `InfoTaller.php` i la taula `info_taller` permeten preparar un llistat **de codi, no publicat** de tallers amb `informacio.TIPUS_CURS='T'`, `informacio.ESTAT=1`, `info_taller.ESTAT=1` i data futura. El nou `PublicWorkshopsListPage.php` emet només títol, ciutat, data i enllaç local `/tallers/:slug`. Sense imports, CTA de pagament, formulari o JS; no hi ha garantia de disponibilitat o paritat amb l'antiga pàgina de llistat.

Gate `WEB_WORKSHOPS_READ_ONLY_ENABLED=1`, **OFF** i limitat a `SIF_ENV=development` + host exacte `web-dev.prisma.cat`. S'han preparat proves pures, de gates i integració al manifest; cap prova PHP/MySQL/Apache/navegador/FTP acreditada. La ruta s'extreu del grup sense implementació però **continua NO-GO per a la WEB completa**.

Estat: **21/29 PHP preparats apagats, 8 PHP absents i cap nova ruta E2E**. El contracte pendent és `web/config/full-web-remaining-route-blockers.json`. Les explicacions anteriors de "9 pendents" són snapshots històrics.

## 12/10 — Fitxa d'autor reconstruïda només en nom públic (22/29)

S'ha preparat `pagina_autor.php` amb `PublicAuthorDetailPage.php` sense reproduir la pàgina legacy individual, que no existeix a les fonts revisades. Reutilitza la prova de membre autor/duo actiu del llistat `PublicPeopleListPage.php`, només consulta `personal.NOM/COGNOMS` i utilitza les relacions internes de `honoraris` exclusivament per `EXISTS`. No mostra DNI, contacte, informació financera, fotos ni currículum. Enllaç de retorn al llistat.

Gate `WEB_AUTHOR_DETAIL_READ_ONLY_ENABLED=1` **OFF per defecte**, només `SIF_ENV=development` i `web-dev.prisma.cat`. Pendent la decisió explícita sobre dues exclusions particulars de la llista legacy d'autors, dades d'autorització de publicació, URL/SEO individual, CSS i proves contra WEB-DEV real. No s'ha reactivat cap AJAX ni crida externa.

Tests pures i de gates versionats però **sense execució acreditada PHP/MySQL/HTTP/Apache/navegador/FTP**. Codi preparat desactivat, no publicable fins a paritat/consentiment. **22/29 PHP preparats apagats, 7 absents i 0 rutes noves amb E2E. NO-GO.**

## 12/10 — Apache fail-closed per als cinc PHP transaccionals absents

S'ha preparat una regla HTTP 404, abans de la migració WEB→PAY, que impedeix l'execució accidental dels tres PHP de pagament antic i dels dos PHP transaccionals de descomptes. La regla actua fins i tot quan es carrega un fitxer per FTP sense revisar o quan s'hi arriba amb una reescriptura interna. No modifica callbacks ni APIs SIF/PAY.

Regla: `RewriteRule ^(?:pagina_confirmacio_inscripcio|pagina_pagament|pagina_efectuar_pagament|pagina_descompte_amic|pagina_descompte_grup)\.php(?:/|$) - [R=404,END,NC]`.

La protecció **no implementa la compatibilitat**: cal conservar les decisions sobre comandes antigues, proves de reintent, idempotència, pagament i confirmació fiscal abans de retirar el bloqueig. No s'ha desplegat ni provat amb Apache real. Els tests estàtics exigeixen la regla i que els cinc PHP no s'incloguin al manifest.

**22/29 PHP preparats però desactivats; 7 absents, 0 E2E. NO-GO WEB completa.**

## 12/10 — Jornades mínimes recuperades només com a candidat OFF (24/29)

S'han afegit `pagina_jornades.php` i `pagina_jornada.php`, que reutilitzen una classe nova `PublicJornadesReadOnlyPage`, sense instanciar `Jornades` ni `Jornada` legacy (constructor que llança 302 i constructor buit). Les consultes són exclusivament de lectura a `jornades` i `amigable` amb `ESTAT=1`, data futura, data final coherent i slug local. Només es mostren títol/subtítol, data i ciutat; no es publica cap import, promoció, inscripció ni vídeo.

Gate `WEB_JORNADES_READ_ONLY_ENABLED=1`, **OFF per defecte**, només `SIF_ENV=development` i host `web-dev.prisma.cat`. **PENDENTS**: decidir si el catàleg de jornades s'ha de recuperar o retirar; validar publicació, SEO/canònics, paritat d'historial i disponibilitat; proves PHP/MySQL, Apache, navegador i FTP. Ni el flag ni la WEB completa tenen GO.

Inventari: **24/29 preparats apagats, 5/29 transaccionals absents, 0 noves E2E**.

## 12/10 — Tancar els tres accessos d'URL `*_antic` abans de PAY

L'auditoria del legacy ha confirmat que les URL `/confirmacio_antic/:token` i `/pagament_antic/:token` eren reenviades a PHP antics inexistents, fins i tot amb una referència `?key=$2` que no correspon a cap grup capturat (només hi ha `(.+)`). El JavaScript de `pagina_efectuar_pagament.php` feia AJAX GET a `ajax/efectuarPagament.php` amb `dni`, `import`, `nomTit` i altres camps a l'URL. **Cap d'aquests contractes és admissible com a credencial PAY.**

Afegit a `web/.htaccess` un bloqueig primerenc de fonts, **independent del mètode** i abans de totes les redireccions WEB→PAY:

```apache
RewriteRule ^(?:confirmacio_antic|pagament_antic|efectuarPagament_antic)(?:/|$) - [R=404,END,NC]
```

Els tres `RewriteRule` antics romanen **inalcançables i només serveixen per mantenir la comptabilitat dels 29 RewriteRule inicials**; no s'han reactivat els PHP ni els seus AJAX. El guard complementa el 404 anterior dels cinc fitxers transaccionals directes. No altera `/confirmacio`, `/pagament`, `/efectPagAuto` ni els callbacks.

Contracte de substitució **pendent d'implementació**: font servidor autoritzada per recuperar una comanda històrica, determinació fiable de titularitat/estat, no generar un nou CHARGE/DS_ORDER en GET, preservar replays i callbacks tardans, i aplicar la **confirmació de dades de facturació abans d'efectuar el pagament** (decisió #713). No convertir mai la cadena d'URL `*_antic` en token SIF validat per simple reescriptura.

El nou test estàtic `web/tests/web_legacy_payment_source_guard_test.cjs` comprova precedència i negatives sobre endpoints canònics. **No s'han executat Apache/HTTP/FTP ni E2E de pagament**; NO-GO i gates OFF, 24/29 PHP en codi, 5 transaccionals absents.

## 12/10 — Contracte de recuperació de comandes històriques V1 (sense activar PAY)

El codi antic distingeix `/confirmacio_antic/:token`, que desxifra un `inscripcions.ID` i després consulta `IDPAG`, de `/pagament_antic/:token`, que desxifra directament un `IDPAG`. Aquests identificadors no són intercanviables.

Els dos AJAX legacy utilitzaven `AES-128-CBC` i una verificació HMAC-SHA256. La tercera ruta `/efectuarPagament_antic/` enviava dades personals i import a un AJAX GET; no s'ha reactivat. Un token històric vàlid NO acredita la titularitat o estat de cobrament actual.

Afegits `web/config/legacy-payment-compatibility-matrix.json`, el test de contracte `web/tests/web_legacy_payment_migration_contract_test.cjs` i un diagnòstic exclusivament SELECT `web/database/diagnostics/WEB_LEGACY_PAYMENTS_PHP_MYADMIN_READ_ONLY.sql`. Aquest últim està pensat per phpMyAdmin sobre una còpia de la BD legacy amb `inscripcions`; no fa canvis ni recupera dades personals.

El pagament no es pot habilitar fins a una consulta backend autoritzada de la comanda històrica, una conciliació amb SIF/CHARGE/DS_ORDER, una confirmació vigent de dades de facturació (#713), i proves completes de reintents, pagats, caducats i callbacks tardans. Cap adaptador runtime nou, desplegament FTP ni E2E s'ha executat. Els bloquejos HTTP 404 segueixen vigents.

**24 PHP preparats i apagats; 5 transaccionals pendents; NO-GO WEB completa.**

## 12/10 — Prova Apache real preparada per a pagaments retirats

S'ha ampliat el test de **Apache + TLS + PHP FastCGI local** (`web/tests/pay_domain_apache_test.cjs`) amb fitxers PHP antics simulats físicament dins DocumentRoot i la resposta de les sis variants de URL `_antic`, per GET/HEAD/POST, HTTP/HTTPS i quatre hosts WEB. El contracte comprova `404`, absència de `Location` i que mai s'executen els fitxers sentinella. Les rutes canòniques PAY mantenen els asserts ja existents.

Això són **792 assercions afegides al runner** (4 hosts × 2 esquemes × 3 mètodes × 11 casos × 3 asserts), però NO executades. Els workflows de GitHub Actions de #697 d'aquest matí han acabat en `failure` abans d'assignar un runner o generar passos (`runner_id=0`, `steps=[]`), per tant no hi ha cap `PASS` Apache fins que el runner estigui operatiu. No implica un defecte demostrat del codi.

**NO-GO** funcional intacte; no s'activa cap checkout antic ni es desplega FTP.

## 12/10 — Codi inspector intern de recuperació V1

El servei `LegacyPaymentRecoveryPreviewService` accepta identificadors de servidor ENROLLMENT_ID o LEGACY_IDPAG (mai el token V1), inspecciona les files d'inscripció i comptabilitza evidències de Redsys/SIF sense retornar dades personals. L'API de personal es protegeix amb POST signat HMAC, antireplay i rols configurats de conciliació. Requereix SIF_ENV=development i SIF_LEGACY_RECOVERY_PREVIEW_ENABLED=1, OFF per defecte.

El resultat és sempre REVIEW_REQUIRED, payment_authorized=false, billing_confirmed=false i may_create_intent=false. Cap GET ni POST d'aquest inspector genera factura, Redsys, càrrec o DS_ORDER. Encara falten autenticació del titular que recupera la compra, confirmació de facturació del curs/altres canals i un enllaç de pagament real autoritzat. No s'aixequen els 404 de pagament antic ni els gates WEB.

NO-GO. Codi nou a la branca; sense FTP, PHP/MySQL/Apache E2E ni confirmació fiscal transaccional.

### Enduriment de rols V1 (no heretar permisos de cobrament)

L'inspector requereix ara `SIF_LEGACY_RECOVERY_READ_ROLES` explícit i no hereta els rols de cobrament o conciliació automàtica. Un actor amb PAY/PAYMENT_CHANNEL no obté per si sol accés al diagnòstic de comandes. Exemple d'entorn DEV amb `SIF_LEGACY_RECOVERY_PREVIEW_ENABLED=0` i rols buits, sense cap secret al repositori.

El personal ha d'autoritzar i auditar les peticions abans d'activar el diagnòstic de DEV; el flag segueix OFF per defecte i no s'ha fet cap consulta real a SIF o la BD legacy.

## 12/10 — Consulta V1 a la intranet (codi només DEV, sense cobrar)

Preparats `intranet/alumnes-recuperacio-pagaments-v1.php` i l'adaptador AJAX `intranet/ajax/alumnes/sifRecuperacioPagamentV1.php`. L'operador amb sessió i permís d'edició de pagaments pot introduir un ID d'inscripció o un IDPAG intern; no s'envien tokens històrics, imports o dades del titular des del navegador. Es crida `SifInternalApiClient::previewLegacyPaymentRecovery`, que signa POST amb HMAC/antireplay cap a l'inspector SIF i mai fa un cobrament.

**Dues barreres independents, totes dues OFF**: intranet `SIF_ENV=development`, `INTRANET_LEGACY_RECOVERY_PREVIEW_ENABLED=1`, `INTRANET_LEGACY_RECOVERY_EXPECTED_HOST` obligatori i diferent del host productiu; servidor SIF `SIF_LEGACY_RECOVERY_PREVIEW_ENABLED=1` i `SIF_LEGACY_RECOVERY_READ_ROLES` explícits. Sessió, same-origin, CSRF `legacy_recovery`, rols i HMAC validats abans de la consulta; resultats només com a evidències sense efecte fiscal. No s'ha afegit la pàgina al menú de la intranet, ni al desplegament sense autorització.

**No recupera cap pagament**, no aixeca la regla 404 de les URL antigues, ni substitueix la confirmació fiscal abans de Redsys. S'han d'executar els tests locals/CI i E2E reals i completar el cutover posterior amb revisió del comprador.


### Privadesa de resposta de la revisió V1 — 12/10

La intranet filtra la resposta signada del SIF amb `LegacyPaymentRecoveryPublicView` abans d'enviar-la al navegador. Només accepta l'estructura exacta REVIEW_REQUIRED, 11 comptadors enters i motius enumerats; rebutja camps nous o personals inesperats, import, pagament autoritzat, dades fiscals i resultats incomplets. Tests purs negatius en CI. És codi preparat, no executat en MySQL/Apache/FTP, i no aixeca cap 404 de pagament antic.

### 12/10 — Minimització addicional: no retornar IDPAG al navegador

El `LegacyPaymentRecoveryPublicView::filter` continua **validant** el `idpag` intern retornat pel SIF, però ja **no l'emet** a la resposta JSON del navegador: només retorna estat `REVIEW_REQUIRED`, flags de no cobrament, onze comptadors i motius enumerats. Així un identificador d'inscripció introduït per l'operador no revela per resposta una altra clau interna de pagament. Regressions PHP/estàtiques versionades. Cap activació ni prova E2E de HTTP/FTP.


### Enduriment d'identitat V1 i defensa de segon nivell

L'ID intern es valida com a cadena decimal canònica amb comparació lexicogràfica del límit INT32, sense `float`. El client `SifInternalApiClient::previewLegacyPaymentRecovery` torna a exigir el gate del host i l'entorn DEV abans de signar cap consulta, encara que el controlador AJAX ja l'hagi fet. Afegits tests negatius per màxim de 32 bits, zeros inicials, decimals, espais i execució sense gate. Sense activació ni prova Apache/MySQL/FTP; segueix només lectura i NO-GO.


### Comprovació estricta dels codis de revisió — 12/10

El filtre de resposta de la intranet deixa d'usar `array_unique` sobre valors encara no tipats: valida primer que tots els motius són cadenes de l'allowlist i després comprova la unicitat amb claus d'array. Així evita avisos de conversió d'arrays a text o exceptions inesperades en respostes malformades. Proves negatives addicionals per arrays anidats, duplicats, `null`, llistes amb salts d'índex, decimals i límits de comptador. La resposta continua sense `IDPAG`, dades fiscals ni autorització de pagament. Sense E2E ni desplegament FTP.


### SIF V1 host de lectura fixat a PAY-DEV

L'API signada de diagnòstic ara requereix la variable privada `SIF_LEGACY_RECOVERY_EXPECTED_HOST=pay-dev.prisma.cat` i que el host real sigui exactament aquest, a més de `SIF_ENV=development`, rol financer explícit i flag OFF per defecte. No accepta `pay.prisma.cat`, `pay-pre.prisma.cat` o dominis arbitraris encara que el flag s'activés per error. Test de contracte i exemple privat DEV actualitzats. Sense desplegament ni proves HTTP reals.


### Prova PHP executable dels gates SIF V1 (sense BD)

Afegit `web/tests/web_legacy_payment_endpoint_gate_test.cjs`, que crida el punt d'entrada PHP real amb 11 escenaris negatius sobre GET/POST, `SIF_ENV`, flag de lectura, host dev, ports i configuració errònia. Només els camins de sortida anticipada són executats; l'únic cas amb host DEV vàlid arriba a la validació de cos buit i obté 400, sense arribar a cap connexió de base de dades. Són 44 assercions de regressió preparades en el workflow PAY, no una prova E2E real ni desplegament FTP.


## 12/10 — Conciliació de V1 per inscripció, també després de baixa o moviment

La consulta original de l'inspector mirava factures i moviments només per `IDPAG`, i podia ometre cobraments manuals, factures o fons referenciats directament contra `inscripcions.ID`. L'inspector ara inclou les relacions de factura `fact_rels.SOURCE_TYPE='INSCRIPCIO'/SOURCE_ID`, transaccions de pagament que apareixen a `enrollment_fund_movement` o a assignacions de factures de la inscripció (amb `COUNT(DISTINCT UUID_PAYMENT)`), moviments de fons de la inscripció com a origen o destí, i casos de baixa de `enrollment_cancellation_case`. Els comptadors continuen exactes i només lectura, sense `float` ni PII retornada. El navegador mostra dos comptadors nous i el motiu `ENROLLMENT_LIFECYCLE_REVIEW` quan hi ha moviment o baixa. S'han actualitzat els fixtures PDO i el contracte de privadesa de la intranet per exigir exactament els 13 comptadors.

**No s'infereix deute cobrable de cap comptador.** Una baixa pot conservar obligacions del curs original, un canvi pot traslladar fons i una devolució pot requerir revisió. S'ha de fer una conciliació completa de l'operació abans d'acreditar comprador o generar enllaç nou. Aquesta revisió continua sense canviar cap estat de factura, CHARGE o DS_ORDER. No prova MySQL, Apache, Firefox/Chromium ni FTP reals.
