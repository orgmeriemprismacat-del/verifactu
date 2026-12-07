## WEB-DEV · Lateral del resum original complet (17/11/2026)

Restaurada la **composició funcional** de l'original `Curs::crearTastet()`: botó «Inscripció» (navegació condicionada a una edició pública futura), «Regala aquest curs» (no subvencionat), «Durada», «Nivells» apilats, «Preu» (rang orientatiu llegit de tarifes vigents o «Consulta preus»), i «Edicions amb perfil» amb `+ info`. No es mostra l'antiga fila sintètica «Perfils: ...» en CURS; els packs conserven el seu model sense accions de CURS. CSS compartit `prisma-resum.css?ver=7` i marcador AJAX `20261117-original-sidebar`. Les pàgines de destí validen novament disponibilitat, imports i permisos: el resum no inicia cap cobrament.

[Decisió i límits](../00-control/01-governanca/DEC-WEB-RESUM-LATERAL-ORIGINAL-2026-11-17-02.md) · [Proves i guia FTP](../documentacio/07-operacio-i-desplegaments/WEB-DEV-RESUM-LATERAL-ORIGINAL-2026-11-17.md). Mantenir separat «integrat a GitHub» de «comprovat al WEB-DEV».

---

> **PRE (17/11/2026):** [paritat funcional DEV, BDs pròpies i correus als destinataris originals](../documentacio/07-operacio-i-desplegaments/PRE-PARITAT-DEV-CORREU-DESTINATARIS-2026-11-17.md). `SIF_ENV=preproduction`, `sif_pre`/`web_pre`/`intra_pre`, sense bústia QA; DEV conserva QA. Les exclusions històriques de PRE dels fluxos ampliats queden superades només en aquest abast. Gates particulars i transport bancari/AEAT de proves preservats. Codi candidat; hosting i desplegament pendents.

## WEB-DEV · Recuperació HTML fidel del resum original (17/11/2026)

La correcció de paritat parcial de la PR #1868 s'ha ampliat al **DOM real de `crearTastet()`**: paràgraf original `p.modal-descripcio-curta` per a textos simples (sense invalidar contingut editorial amb múltiples blocs), columnes `d-flex flex-row` 8/4, portada gran existent al WEB amb fallback a imatge de perfil, player 16:9, separador visible també a 784px, tancament fosc i franja `Més informació` blau pàl·lid. L'únic CSS `prisma-resum.css?ver=6` és compartit per curs, pack, CDD, perfils i tastets. HTML d'AJAX identificable amb `data-summary-build="20261117-original-dom"`. No s'activen ni preus ni botons antics d'inscripció/regal.

[Decisió](../00-control/01-governanca/DEC-WEB-RESUM-HTML-ORIGINAL-2026-11-17-01.md) · [Proves i FTP](../documentacio/07-operacio-i-desplegaments/WEB-DEV-RESUM-HTML-ORIGINAL-2026-11-17.md). Distingir integració a GitHub de prova HTTP, comparació visual real i desplegament.

---

## WEB-DEV · «Mostrar un resum» amb paritat visual original (16/11/2026)

La captura de referència del resum de curs confirma que cal mantenir el **modal original de PrisMa**: vídeo/caràtula superior, dues columnes 8/4, botó de tancament fosc i peu blau clar «Més informació». La recuperació anterior de #1583 estava integrada però no tenia validació visual/FTP acreditada. El renderitzador únic `app/inc/PublicPrismaSummary.php` ara inclou CSS crític de presentació dins de la resposta AJAX i només accepta `videos.CARATULA` quan existeix al WEB; `public/css1619773569/prisma-resum.css` té les mateixes regles. Tots els consumidors WEB-DEV carreguen CSS **v5**; perfils corregeix també JS a **v6**. La resposta es pot identificar amb `data-summary-build="20261116-parity"`.

**Decisió:** [DEC-WEB-RESUM-PARITAT-VISUAL-2026-11-16-01](../00-control/01-governanca/DEC-WEB-RESUM-PARITAT-VISUAL-2026-11-16-01.md) · **QA/FTP:** [WEB-DEV-RESUM-VISUAL-ORIGINAL-2026-11-16](../documentacio/07-operacio-i-desplegaments/WEB-DEV-RESUM-VISUAL-ORIGINAL-2026-11-16.md). Encara no hi ha verificació PHP/MySQL/navegador/FTP. No s'introdueixen preus ni inscripcions, i PRE/PROD no es modifiquen.

---

## Inscripcions · SMTP de WEB.params unificat amb CURS (13/11/2026)

**CURS, PACK, GRUP, afiliats USOC, TALLER i BESCANVIA** consulten `WEB.params` amb `TIPUS='autentificacioInscripcioCopiaInscripcionsFormacio'` per autenticar el correu curt i `TIPUS='autentificacioInscripcio'` per als altres avisos. Transport original `MailSMTPComvive`, sense credencials `WEB_SMTP_*` ni `SIF_SMTP_*`. Els avisos interns d'inscripció i de resguard són `@formacio.prisma.cat`, també en GRUP; la persona responsable i cada alumne conserven les seves notificacions. A DEV, `WEB_DEV_SMTP_MODE=redirect` només redirigeix **destinataris** a QA, no altera la credencial ni el From. **No repetir una inscripció per provar el correu.** [Decisió canònica](../00-control/01-governanca/DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01.md). Codi **integrat a main per PR #1748 (595cac7e)**; verificació de PHP/DB/SMTP/FTP a WEB-DEV encara pendent.

**Compatibilitat mysqli dels altres escriptors:** USOC/Afiliat, TALLER i BESCANVIA també buiden els resultats de les dues SELECT `WEB.params`, eliminen `fetch()` després d'INSERT i BESCANVIA utilitza la propietat `num_rows`, no el mètode inexistent. Regressió: `web/tests/web_enrollment_auxiliary_mysql_smtp_hygiene_no_db.cjs`. Els fluxos de pagament, els destinataris i les plantilles no es modifiquen.

---

## Contacte · Mail.php natiu per als dos tiquets (03/11/2026)

**Canvi aprovat 04/11/2026:** l'emissor actual de confirmació és `no-reply@formacio.prisma.cat`, no el de l'arxiu original `no-reply@prisma.cat`. [Decisió](../00-control/01-governanca/DEC-WEB-CONTACTE-FROM-FORMACIO-2026-11-04-01.md).

La responsable ha confirmat el transport original del formulari: `codi-drive/web-actual/ajax/enviarConsulta.php` empra **`Mail.php` i `mb_send_mail()`**, no PHPMailer ni autenticació llegida de `params`. `app/inc/PublicContactSubmission.php` ara prepara dos missatges amb `Mail::addHeaders()`, `addSubject()`, `addTo()` i `addMissatgeTiquet()`, i `Mail::sendMessage()` retorna un booleà. Confirmació: From `no-reply@formacio.prisma.cat`, Reply-To Secretaria; avís intern: From Secretaria, Reply-To visitant (sense suplantar el domini extern). El cos reprodueix el tiquet i les 24–48 hores del sistema anterior, amb text HTML escapat.

A **WEB-DEV** es manté `WEB_DEV_SMTP_MODE` com a nom compatible, però Contacte admet **només** `mock` (sense enviar) o `redirect` (enviament per PHP mail a `WEB_DEV_SMTP_TEST_RECIPIENT`, tant To com Reply-To). `sink` queda deshabilitat **només per Contacte** perquè PHP mail no ofereix el sink SMTP loopback; la resta de pantalles SMTP segueixen intactes. Contacte **no llegeix** `WEB_SMTP_USERNAME`, `WEB_SMTP_PASSWORD`, `WEB_SMTP_FROM_EMAIL`, `WEB_SMTP_FROM_NAME` ni `WEB_CONTACT_TO_EMAIL` i no consulta `params`. El lliurament en `redirect` depèn de la configuració real del servei de correu del hosting i no està acreditat.

[Decisió](../00-control/01-governanca/DEC-WEB-CONTACTE-MAIL-NATIU-2026-11-03-02.md) · Proves offline: `php web/tests/public_contact_mail_identity_no_db.php`. Només pujar `web/app/inc/PublicContactSubmission.php` i `web/app/Mail.php` quan es desplegui; HTTP/FTP i enviament real a QA pendents. **SUPERADA la indicació de transport de l'apartat següent sobre Contacte SMTP**, que es conserva com a antecedent documental.

---

## Contacte · SMTP amb identitats per missatge (03/11/2026)

El controlador `app/inc/PublicContactSubmission.php` prepara **dues capçaleres diferents** segons el contracte original de `codi-drive/web-actual/ajax/enviarConsulta.php`: confirmació des de `no-reply@prisma.cat` a l'usuari (Reply-To Secretaria) i notificació a Secretaria des de `secretaria@prisma.cat` (Reply-To visitant; no falsejar el From extern). Les variables `WEB_SMTP_FROM_EMAIL`, `WEB_SMTP_FROM_NAME` i `WEB_CONTACT_TO_EMAIL` **no governen cap d'aquests missatges**. `WEB_SMTP_USERNAME`/`WEB_SMTP_PASSWORD` són només del transport; la credencial SMTP ha de tenir autorització per usar els From configurats a la funcionalitat. `WEB_DEV_SMTP_MODE=mock` no envia; `sink` només loopback; `redirect` redirigeix tots dos a `WEB_DEV_SMTP_TEST_RECIPIENT` sense enviament als destinataris reals.

[Decisió](../00-control/01-governanca/DEC-WEB-CONTACTE-IDENTITATS-SMTP-2026-11-03-01.md) · Prova offline: `php web/tests/public_contact_smtp_identity_no_db.php`. Cap configuració SMTP, FTP ni PRE/PROD activada; prova real d'autenticació, SPF/DKIM/DMARC i lliurament pendent.

---

## WEB-DEV · Paginació del catàleg de portada sense sessió (03/11/2026)

A `/ajax/mostrar_bloc_cursos.php`, el llistat es reconstrueix en cada petició a partir dels mateixos filtres; abans, a partir de la pàgina 2, `unserialize($_SESSION['llistatCursos'])` podia retornar `false` i causar un fatal. Ara cap pàgina depèn d'un objecte serialitzat en `PHPSESSID`. L'ordre aleatori de cada visita es calcula de manera estable a partir d'una llavor sense dades personals enviada per `mostrarHome.min.js`; els navegadors amb JS anterior reben un ordre fix de compatibilitat. L'ordenació alfabètica, l'elecció de filtres i els criteris d'inscripció es conserven. Els índexs de pàgina fora de rang es limiten a pàgines vàlides. No canvia cap taula ni el flux PAY/SIF.

**Proves i desplegament:** `web/tests/public_home_pagination_no_db_test.php` i `web/tests/public_home_courses_ajax_test.cjs`. FTP només de `public/ajax/mostrar_bloc_cursos.php`, `app/LlistatCursos.php`, `public/js1619773569/mostrarHome.min.js` i `public/index.php`; no es pugen els tests. Comprovació real de MySQL, navegador i hosting pendent.

## WEB-DEV · Fitxes de curs: títol mòbil i vídeo després del clic (03/11/2026)

El curs conserva el comportament original: al mòbil, vídeo primer si existeix i imatge del curs si no; a escriptori, banner i vídeo a «Descripció». La caràtula es mostra abans de l'iframe i la seva càrrega només s'inicia en fer clic a la fitxa de curs (PACK/TASTET sense canvis). A amplades petites, el títol i «Curs en línia» tenen una jerarquia més moderada; la barra inferior conserva intactes les seves zones tàctils, amb espai per al desplaçament. El reproductor diferit requereix un nou JS i l'actualització dels controladors de vídeo existents. **No és un desplegament FTP ni una prova HTTP.** [Decisió](../00-control/01-governanca/DEC-WEB-CURS-MOBIL-UX-2026-11-03-02.md) · [Fitxers, proves i desplegament](../documentacio/07-operacio-i-desplegaments/WEB-DEV-CURS-MOBIL-UX-VIDEO-DIFERIT-2026-11-03.md).

## WEB · Modes del saldo al formulari de curs (03/11/2026)

La variable privada del procés PHP `WEB_CREDIT_BALANCE_MODE` admet exclusivament
`off`, `simulation` o `real`. En absència de la variable nova, el gate
històric `WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED` conserva el comportament
anterior a DEV **només amb el host i la BD WEB-DEV vàlids**. Una cadena buida o valor desconegut explícit falla tancat.

* `off`: cap mòdul de saldo.
* `simulation`: mostra només a WEB-DEV els 35,00 € **ficticis** de previsualització
  quan `SIF_ENV=development`, `WEB_DB_NAME=web_dev` i
  `HTTP_HOST=web-dev.prisma.cat` coincideixen exactament.
  Mai a PRE/PROD, ni consumeix crèdit, ni activa pagaments.
  A partir de la prova WEB-DEV del 06/11/2026, la targeta inclou el camp
  `Saldo fictici disponible per a la prova`: 35,00 € inicials **editables**
  directament al formulari (0–100.000 €; 2 decimals). En canviar-lo,
  recalcula la previsualització de l'import aplicable i del pendent amb
  targeta. No té relació amb el DNI introduït; no consulta SIF ni envia
  aquesta xifra al servidor de cobrament. Per formalitzar una inscripció,
  cal desmarcar el saldo simulat.

* `real`: mode de preparació, **encara sense consulta operativa**. El mòdul
  fictici no es mostra. La consulta d'una persona requereix identitat
  autenticada/autoritzada, un lector SIF acotat i un contracte de saldo
  aplicable; no és permès exposar `api/students/economics.php` al públic,
  ni fer una consulta només amb el DNI introduït, ni sumar crèdit monetari
  i promocional com si tinguessin el mateix règim. Fins al GO, no hi ha
  visibilitat ni consum real, encara que `real` estigui configurat.

Per a WEB-DEV: `WEB_CREDIT_BALANCE_MODE=simulation` per revisar estètica,
`off` per amagar, `real` només per provar la política *fail closed*.
Per PRE/PROD: `off` fins que l'accés autentificat i el settlement SIF siguin
desenvolupats, provats, aprovats i desplegats. La modalitat `real` no fa
cap consulta fins que hi hagi el connector corresponent i no modifica
`COURSE_CREDIT_CHECKOUT_NOT_AVAILABLE`.

Plantilla sense secrets: `config/credit-balance-modes.example.ini`.
[Decisió de modes, riscos i traçabilitat](../00-control/01-governanca/DEC-WEB-CREDIT-BALANCE-MODES-2026-11-03-01.md).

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
i `tests/` del repositori no es publiquen. Els secrets WEB poden configurar-se al procés PHP o carregar-se del fitxer privat
`htdocs/private/config/runtime-secrets.ini` mitjançant `app/PrismaWebLayout.php`.
No s'executa l'INI com a PHP ni es publica cap secret; cap flag s'activa automàticament.
El checkout privat PAY manté el carregador SIF independent.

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


## Configuració privada WEB-DEV per FTP (02/11/2026)

Si el servidor no proporciona les variables d'entorn al procés PHP, el bootstrap
`web/app/PrismaWebLayout.php` carrega ara `web/app/inc/WebRuntimeSecrets.php` i llegeix
`htdocs/private/config/runtime-secrets.ini` (el directori és germà de `public/`).
L'INI és text de configuració, no codi executable. Cap secret es puja a GitHub.
Cal transferir **tots dos PHP** actualitzats a `htdocs/app/` i `htdocs/app/inc/`;
no cal modificar `htdocs/public/ajax/dev-course-preflight.php`.

Exemple de claus (els placeholders no són valors vàlids):

```ini
SIF_ENV="development"
WEB_DB_HOST="<host-mysql>"
WEB_DB_PORT="3306"
WEB_DB_NAME="web_dev"
WEB_DB_USER="<web-dev-user>"
WEB_DB_PASSWORD="<secret-privat>"
WEB_DEV_PREFLIGHT_TOKEN="<token-aleatori-de-32-caracters-o-mes>"
WEB_DEV_SMTP_MODE="mock"
SIF_INTERNAL_API_BASE_URL="https://pay-dev.prisma.cat"
WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED="0"
SIF_AEAT_PRODUCTION_ENABLED="0"
```

El carregador importa només claus amb prefix `WEB_`, `SIF_`, `REDSYS_`
o `GROUPED_PAYMENT_`, més `UC091_GROUP_QUOTE_HMAC_SECRET` de forma explícita,
exclou les credencials de BD privades de SIF,
manté prioritat del procés PHP quan ja defineix un valor i rebutja una
identitat d'entorn o BD contradictòria. Un INI aliassat cap a `public/`
també es rebutja. Un error de parsing no mostra la ruta ni el valor secret.

Primer obrir `https://web-dev.prisma.cat/ajax/dev-course-preflight.php`.
Si l'INI s'ha llegit amb `SIF_ENV=development` i token vàlid,
ha d'aparèixer el formulari de token. El POST autenticat només llegeix
configuració i metadades; no autoritza inscripcions, SQL, Redsys, AEAT o SMTP.
Retirar l'endpoint temporal després de l'acceptació. La validació del servidor
real i la configuració de PHP/host/credencials encara són independents.
