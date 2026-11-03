## WEB-DEV · Fitxes de curs: títol mòbil i vídeo després del clic (03/11/2026)

El curs conserva el comportament original: al mòbil, vídeo primer si existeix i imatge del curs si no; a escriptori, banner i vídeo a «Descripció». La caràtula es mostra abans de l'iframe i la seva càrrega només s'inicia en fer clic a la fitxa de curs (PACK/TASTET sense canvis). A amplades petites, el títol i «Curs en línia» tenen una jerarquia més moderada; la barra inferior conserva intactes les seves zones tàctils, amb espai per al desplaçament. El reproductor diferit requereix un nou JS i l'actualització dels controladors de vídeo existents. **No és un desplegament FTP ni una prova HTTP.** [Decisió](../00-control/01-governanca/DEC-WEB-CURS-MOBIL-UX-2026-11-03-02.md) · [Fitxers, proves i desplegament](../documentacio/07-operacio-i-desplegaments/WEB-DEV-CURS-MOBIL-UX-VIDEO-DIFERIT-2026-11-03.md).

## WEB-DEV · CSS optimitzat en les entrades WEB principals (03/11/2026)

**Actualització que substitueix l'estat «bundles no activats» de l'auditoria inicial:** el codi de la PR #1489 ara enllaça `prisma-core-legacy.bundle.css?ver=20261103a` a portada, llistat de cursos, llistat de packs, detall de curs, detall de pack, shell compartit, contacte i renderitzadors CMS/acreditació auditats. El core no conté `@import` i manté les regles legacy en el mateix ordre. Header, media responsive, footer i CSS de pàgina s'han declarat al `<head>` a les cinc entrades principals; s'ha eliminat el preload de `404.min.css` en aquestes pàgines i s'han unificat versions d'assets compartits.

**Això no activa el Bootstrap 4.5.0 oficial:** el seu CSS intacte, els overrides i el bundle candidat continuen preparats per a A/B. El wrapper `estructura.min.css` es manté de compatibilitat per les plantilles no revisades. Codi verificat estàticament, amb tests PHP/Node afegits però execució des de checkout, navegador/HTTP, FTP i comparativa Lighthouse pendents. No afirmar paritat mòbil ni millora SEO mesurada.

[Decisió](../00-control/01-governanca/DEC-WEB-CSS-RENDIMENT-SEO-2026-11-03-03.md) · [Pla de validació/FTP/rollback](../documentacio/07-operacio-i-desplegaments/WEB-CSS-RENDIMENT-SEO-2026-11-03.md).

## WEB-DEV · Auditoria de rendiment CSS i SEO (03/11/2026)

La separació de Bootstrap i estils propis **no exigeix** descarregar cada font CSS per separat: el navegador pot rebre un bundle de core cacheable, i cada pàgina només els seus CSS específics. L'auditoria de les plantilles ha detectat el wrapper d'`@import`, injectat tardà de capçalera/peu mitjançant JS, precarrega de CSS 404 en pàgines normals i versions de caché divergents (`?ver=6.4`, `6.3`, `5.5`, sense versió). `.htaccess` declara un mes de caché i DEFLATE per CSS, però el hosting no ha estat verificat.

La versió **legacy compilada ja està referenciada al codi PHP de la PR** (`public/css1619773569/prisma-core-legacy.bundle.css?ver=20261103a`), però no fusionada ni desplegada. La versió **Bootstrap oficial** continua exclusivament com a candidata A/B (`prisma-core-bootstrap45-preview.bundle.css`). Es regeneren amb `node web/tools/build-prisma-css.mjs --write` al checkout local/Codex; el hosting FTP només rep fitxers estàtics. Integritat estàtica contrastada; **sense mesures HTTP/Lighthouse ni proves visuals**.

[Auditoria, estimacions i priorització](../documentacio/05-proves-i-evidencies/WEB-CSS-CARREGA-SEO-2026-11-03.md).

## WEB-DEV · Bootstrap 4.5.0 oficial separat dels estils de PrisMa — candidata de QA (03/11/2026)

La branca de la PR #1489 incorpora `public/css1619773569/vendor/bootstrap-4.5.0.min.css` (upstream intacte + llicència), `prisma-bootstrap-4.5-overrides.css` (diferències pròpies), `prisma-estructura.css` (7.075 caràcters originals) i la candidata `estructura-bootstrap45-preview.css`. `estructura.min.css` es manté com a carregador **estable** del fork històric més el CSS propi: és una separació segura, però encara NO una migració de runtime al vendor oficial. L'equivalència d'aquest segon camí exigeix QA visual i funcional abans de substituir l'entrada estable.

Comprovador incorporat (pendent d'execució des d'un checkout): `node web/tools/check-bootstrap45-css-split.mjs`.

[Decisió](../00-control/01-governanca/DEC-WEB-CSS-BOOTSTRAP45-OFICIAL-2026-11-03-02.md) · [Protocol de prova a WEB-DEV](../documentacio/07-operacio-i-desplegaments/WEB-CSS-BOOTSTRAP45-OFICIAL-PREVIEW-2026-11-03.md).

## WEB-DEV · Separació del CSS Bootstrap 4 de PrisMa (03/11/2026)

S'extreu el Bootstrap 4 històric personalitzat d'`estructura.min.css` a `public/css1619773569/bootstrap4-prisma-legacy.min.css`. Es preserva el CSS propi de PrisMa i l'ordre de càrrega mitjançant `@import`; `variables.min.css` incorpora 19 tokens semàntics `--prisma-*` i àlies compatibles. Això **no** equival a adoptar Bootstrap 4 oficial sense personalitzacions, ni a migrar a 5.3/6. La paritat estructural està contrastada estàticament; QA visual, HTTP, FTP i publicació segueixen pendents.

[Decisió](../00-control/01-governanca/DEC-WEB-CSS-BOOTSTRAP4-SEPARACIO-2026-11-03-01.md) · [Ordre FTP, proves i rollback](../documentacio/07-operacio-i-desplegaments/WEB-CSS-SEPARACIO-2026-11-03.md) · [Comparació oficial Bootstrap 4.3.1–4.6.2, canvis de PrisMa i riscos](../documentacio/05-proves-i-evidencies/WEB-CSS-COMPARATIVA-BOOTSTRAP4-OFICIAL-2026-11-03.md).


## WEB-DEV · Perfils professionals amb maquetació original (02/11/2026)

La pàgina `/perfils-professionals` conserva el contingut del CMS, el CSS i les
targetes originals, el canvi d'any escolar, les preguntes freqüents i l'històric.
El botó «Mostra'n un tastet» reutilitza `PublicPrismaSummary` i
`prisma-resum.js`; el menú continua sent `PublicPrismaShell`.
S'integra selectivament el lector de perfils acreditats i pendents procedent
de #1445, **sense** integrar els altres canvis del catàleg d'aquella PR.
Aquesta integració és de codi: no acredita dades, execució PHP/MySQL ni FTP.
[Procediment i validacions](../documentacio/07-operacio-i-desplegaments/WEB-DEV-PERFILS-PROFESSIONALS-2026-11-02.md).

## WEB-DEV · Recuperació de Tastets originals (02/11/2026)

El llistat /tastets i la fitxa /tastets/{slug} recuperen el disseny basat en Tastets/Tastet originals: titular gratuït, banner, text, blocs amb foto i curs relacionat. La classe de dades és app/inc/PublicTastetsReadOnlyPage.php i el renderer visual és app/inc/PublicTastetsOriginalLayout.php. Cal copiar els tres CSS restaurats de public/css1619773569/. La presentació continua estrictament **read-only**: UC-108 no habilita inscripcions ni mailing. Proves d'entorn i FTP pendents. [Traçabilitat, dades i FTP](../documentacio/07-operacio-i-desplegaments/WEB-DEV-TASTETS-PARITAT-2026-11-02.md).

## WEB-DEV · Resum de cursos/packs/CDD compartit (02/11/2026)

El resum públic torna a tenir una única implementació de dades, HTML i modal per a cursos, packs i CDD: `app/inc/PublicPrismaSummary.php`, `public/js1619773569/prisma-resum.js` i `public/css1619773569/prisma-resum.css`. L'endpoint canònic continua sent `public/ajax/mostrar_tastet.php`; la ruta CDD anterior és només de compatibilitat. La resta de pantalles WEB-DEV reutilitzen el mateix mòdul sense modificar la lògica de producció.

[Decisió](../00-control/01-governanca/DEC-WEB-RESUM-COMPARTIT-2026-11-02-01.md) · [Errors revisats, dependències, QA i FTP](../documentacio/05-proves-i-evidencies/WEB-RESUM-COMPARTIT-2026-11-02.md).

## Compatibilitat de fotografies CMS — «Qui som» (02/11/2026)

El lector `app/inc/PublicGenericContentPage.php` recupera les imatges de `contingut.CONTINGUT` amb `src`, `data-src`, `srcset` i `data-srcset`, incloses les URL antigues de WWW, reescrites exclusivament a rutes d'imatges locals de WEB. No cal modificar el contingut migrat. Les fotografies del CMS han d'existir físicament a `public/img/` al servidor; el builder de codi no garanteix la còpia dels recursos originals. [Diagnòstic, verificació i proves](../documentacio/07-operacio-i-desplegaments/WEB-DEV-IMATGES-CMS-2026-11-02.md).

## Capçalera uniforme de PrisMa · 02/11/2026

La font única del menú públic és public/ajax/mostrar_header_2.php. Les quinze pàgines públiques staged Public*Page.php usen app/inc/PublicPrismaShell.php i public/js1619773569/public-prisma-shell.js en comptes de navegacions diferents. CDD reutilitza el mateix header; les pàgines legacy ja l'obtenen del mateix endpoint. Les fonts s'han afegit al manifest de la release WEB. La migració no toca PAY/SIF, dades ni gates. [Pujada i proves](../documentacio/07-operacio-i-desplegaments/WEB-DEV-CAPCALERA-COMPARTIDA-2026-11-02.md).

# WEB/ecommerce — esquema legacy i bootstrap DEV/PRE

**UC-088 · checkout PAY de fraccions per receptor:** [contracte, rutes, persistència i proves locals](../documentacio/04-casos-us/UC-088/21-completitud-implementacio-2026-10-27.md). Confirmació PACK/GRUP amb selecció/import, consentiment i retorn opac; `SIF_UC088_RECIPIENT_PAYMENTS_ENABLED` exigeix DEV/TEST i queda OFF a les plantilles. Les credencials HMAC i de Redsys continuen al servidor.

> **UC-106 · Vinculació Moodle↔WEB individual i acreditada (17/10/2026):** [contracte i migració preparada](../documentacio/04-casos-us/UC-106/17-contracte-vinculacio-moodle-web-2026-10-17.md). El valor `inscripcions.USUARI` del writer legacy prové dels dígits del document i **no prova** quin compte Moodle és propietari. El lector privat nou `inc/Uc106VerifiedCampusAccess.php` exigeix vinculació VERIFICADA per matrícula/origen/ID estable Moodle/instantànies WEB. **No** calcula cap vinculació amb DNI, username, correu o conversió de Moodle ID; no s'ha creat la taula ni verificat cap compte real. El portal denega l'accés en absència de vinculació; Secretaria manté la via autoritzada. No desplegar només el PHP sense el procés autoritzat de vinculació, DDL, grants i validació d'entorn.



Els canvis de codi de la web es fan en aquesta carpeta. `codi-drive/` i `original/`
es conserven com a referències; no són directoris de desenvolupament ni paquets
per desplegar sencers. El SIF viu a `sif/`, i cada intranet a la seva carpeta
(`intranet/`, `intranet-tutor/`, `intranet-alumne/`).

La separació de confirmacions i pagaments cap a PAY es prepara a `web/` i `sif/`.
Consulta el [runbook WWW/PAY](../documentacio/01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md)
per a les dependències de la release, configuració, proves i límits de desplegament.
El [paquet de codi del circuit principal WEB/PAY](../documentacio/07-operacio-i-desplegaments/RELEASE-WEB-PAY-DEV-2026-10-12.md)
incorpora les dependències recuperades selectivament i el nucli SIF. La comprovació
de fitxers i sintaxi és local; configuració, dades i E2E DEV continuen pendents.
Altres mòduls, campus i assets binaris requereixen el seu inventari propi.

## WEB-DEV amb DocumentRoot `htdocs/public/` — branca #1439

El codi canònic queda separat físicament: `public/` conté les pàgines i els AJAX
reals i els assets; `app/` conté classes, `inc/`, `checkout-support/`, templates i
scripts PHP privats; `vendor/` conté Dompdf i PHPMailer. Els adaptadors provisionals
`_web-entrypoint.php` queden retirats per instrucció expressa de la responsable.

Els includes resolen fitxers amb `app/PrismaWebLayout.php`, sense canviar el CWD,
`include_path` ni variables de servidor. L'única compatibilitat de layout és la
projecció plana del checkout privat PAY: el builder existent copia els mateixos
bytes canònics amb els IDs lògics que el router SIF ja espera. No s'ha de pujar
el checkout Git sencer ni reconstruir o reinstal·lar el SIF ja instal·lat.

El builder canònic `sif/scripts/build-pay-dev-overlay.cjs --web-public-layout`
prepara `web-dev/htdocs/{public,app,vendor}`; el verificador independent és
`web/tools/verify-web-dev-public-staging.cjs`. `config/`, `tools/`, `database/`
i `tests/` del repositori no es publiquen. Els secrets WEB continuen requerint
la configuració del procés PHP (`SIF_ENV`, `WEB_DB_*`, etc.); no s'afegeix cap
càrrega automàtica de secrets ni es canvia cap flag.

[Guia, proves i límits de la migració](../documentacio/07-operacio-i-desplegaments/WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30.md).
El DocumentRoot canviat és una operació comunicada per la responsable; la
verificació independent al hosting i els fluxos amb dades continuen separats.
La PR #1439 conserva les restriccions de rutes antigues i el seguiment #688.

La font `original/web/mailing/subscripcio.php` aportada posteriorment es promociona
selectivament a `public/mailing/subscripcio.php`, amb lògica a `app/inc/`: enllaç
d'un sol ús i confirmació POST explícita, conservant `mailing` com a únic master.
L'estat temporal requereix `private/newsletter-confirmations/<SIF_ENV>/` fora del
DocumentRoot, amb permisos 0700/0600 i neteja CLI documentada al runbook. La resta
de `original/web/mailing/` no és una dependència ni un paquet per publicar.
La responsable pujarà `img/` directament a `htdocs/public/img/` i favicon a
`htdocs/public/favicon.ico`; no cal rebre les imatges per completar el codi.

## Dominis i origen del helper

Confirmació de la responsable (11/10/2026): **WEB-DEV → PAY-DEV**, sense connectar
la web de desenvolupament amb el PAY de producció.

| Entorn | Pàgines, inscripcions i recursos WEB | Confirmacions i pagaments |
| --- | --- | --- |
| `development` | `https://web-dev.prisma.cat` | `https://pay-dev.prisma.cat` |
| `preproduction` | `https://web-pre.prisma.cat` | `https://pay-pre.prisma.cat` |
| `production` | `https://www.prisma.cat` | `https://pay.prisma.cat` |

`js1619773569/prisma-pay.js` és un fitxer nou propi d'aquesta separació,
introduït en aquesta tasca; no prové d'una biblioteca ni del sistema anterior.
`PrismaPay.url()` construeix URLs de PAY i `PrismaPay.webUrl()` les de la WEB
del mateix entorn. El PHP equivalent és `inc/PrismaPayUrls.php`, que llegeix
`SIF_ENV` també per als correus i els recursos HTML. Els dos s'han d'incloure
abans dels consumidors. Els bundles modificats usen `?ver=pay-2` i el helper `?ver=2`.

S'han actualitzat les peticions dels formularis, recursos, capçalera, peu, enllaços
i retorns presents en aquesta carpeta. Els AJAX transaccionals continuen dins
PAY; els d'inscripció dins WEB. El control d'origen accepta WEB-DEV/WEB-PRE i
rebutja orígens productius en aquests hosts per defecte. No s'inventa una WEB TEST:
demanar una URL pública WEB amb `SIF_ENV=test` falla explícitament.
Els dominis externs (CDN, xarxes socials i campus) mantenen la seva configuració.

Que Git mostri canvis a `codi-drive/` en aquesta tasca és esperat: el commit
`626221bd0` havia incorporat allí la primera versió per error, i el diff actual
la desfà per recuperar `626221bd0^`. No són nous canvis funcionals en aquella
carpeta. La reversió continuarà visible fins que quedi guardada en un commit.

Proves: `node web/tests/pay_domain_frontend_test.cjs` executa els vuit bundles
d'inici amb dobles de DOM/AJAX; `pay_domain_http_test.cjs` renderitza tretze
plantilles reals en DEV/PRE/PROD amb metadades i BD sintètiques.

**Ordre acordat de promoció:** quan `web_pre` estigui validada, copiar **només la seva estructura** a la futura BD `web`, sense dades de prova. Les dades necessàries es migraran després des de `gestio`, separadament i amb reconciliació. [Procediment](../documentacio/05-bases-de-dades/TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md). Cap BD nova creada ni import executat.


**Model recomanat per WEB nou (10/10/2026):** [81 taules greenfield en InnoDB i utf8mb4 per a `web_dev`/`web_pre`](../documentacio/05-bases-de-dades/ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md). Aquesta és l'opció per al codi nou; els SQL de `web/database/bootstrap/` continuen disponibles com a reproducció estricta legacy (80 taules MyISAM). **No importeu les dues variants a la mateixa BD**. Producció actual `gestio` continua intacta; la responsable ha decidit que la **futura BD productiva serà `web`**, encara no creada. [Runbook de transició i còpia de PRE](../documentacio/05-bases-de-dades/TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md).


`gestio` és la base física WEB de producció i es manté **sense canvis**.

Per als entorns buits `web_dev` i `web_pre` hi ha dos SQL de creació fidel de **80 taules legacy** a [`web/database/bootstrap/`](database/bootstrap/). Cada fitxer porta `USE` fix al seu destí, només conté DDL i es pot importar per phpMyAdmin.

**Abans d'importar:** consulta [procediment i preflight](../documentacio/05-bases-de-dades/BOOTSTRAP-WEB-INTRANET-DEV-PRE-2026-10-10.md). Sense cap còpia de dades, paràmetres, alumnes ni credencials. No migrar la fiscalitat del SIF replicant les seves taules aquí. Els canvis de bridge dependran de l'auditoria de codi PHP/JS.


## Política de privadesa PAY (candidata, NO-GO fins validar)

Les plantilles transaccionals accessibles pel router PAY no han de carregar GTM, GA4,
Ads, fonts o scripts de CDN de tercers. El codi de la WEB pública conserva el
contracte separat de consentiment. La política i els límits de la reconciliació
#666/#678 es documenten a [PAY privadesa](../00-control/01-governanca/PAY-ANALITICA-I-PRIVACITAT-2026-10-12.md)
i [reconciliació de branques](../00-control/01-governanca/PAY-PRIVACITAT-RECONCILIACIO-666-678-2026-10-12.md).
El transport legacy no demostra expiració i no està autoritzat per desplegar.
