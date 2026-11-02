# WEB-DEV · Separació física public/app/vendor — PR #1439

**Data:** 30/10/2026. **Branca:** `feature/web-dev-public-private-layout-20261030`.
**Decisió:** [DEC-WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30-01](../../00-control/01-governanca/DEC-WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30-01.md).
**Seguiment:** #1437; nomenclatura `Uc*` ajornada a #1438; recursos i rutes #688.

La responsable ja ha configurat el DocumentRoot de WEB-DEV a `htdocs/public/`
i ha instal·lat SIF a PAY-DEV. Aquesta feina continua la mateixa PR #1439;
no reinstal·la SIF, no fusiona a main ni transfereix fitxers al hosting.

**Actualització posterior de fonts i recursos:** la responsable ha aportat el
consumidor original `mailing/subscripcio.php` a `main@c42655dd4` i indica que
pujarà `img/` directament al hosting. **SUPERADES** les notes històriques de font
absent i de necessitat de rebre les imatges d'aquest document. La compleció del
codi es verifica independentment dels recursos que ella conservarà/copiarà a
`htdocs/public/img/`, amb favicon a `htdocs/public/favicon.ico`. Es respecten els
noms i subdirectoris existents. No cal duplicar aquí les imatges per adaptar el
codi; això no acredita que el hosting ja les serveixi.

## Implementació física

```text
web/                         # També estructura física del paquet WEB htdocs/
  public/                    # Únic DocumentRoot: PHP reals, AJAX i CSS/JS
    .htaccess
    index.php
    pagina.php
    pagina_*.php
    ajax/
    css1619773569/
    js1619773569/
  app/                       # Classes, lògica i vistes internes
    PrismaWebLayout.php
    inc/
    checkout-support/
    templates/
    scripts/
  vendor/
    dompdf/                  # Composer i dependències intactes
    phpmailer/
```

`private/config/` correspon a secrets locals del hosting, fora de Git i de
`public/`; aquest paquet no els genera ni substitueix. El procés PHP WEB conserva
el contracte `SIF_ENV`, `WEB_DB_*`, SMTP i altres variables ja existents. Els logs
interns queden fora del DocumentRoot. Els permisos i directoris de runtime els
ha de contrastar l'operadora al hosting; cap prova local n'acredita la preparació.

**SUPERADA** l'estratègia provisional `_web-entrypoint.php` de la primera versió
de #1439: s'han retirat l'adaptador i les seves proves. Les pàgines i AJAX són
les implementacions reals a `public/`, sense còpies a `app/index.php` o `app/ajax/`.
La correcció dels includes no afegeix routing ni canvia CWD, `include_path`,
`DOCUMENT_ROOT` o `SCRIPT_FILENAME`.

Els requires/includes usen `PrismaWebLayout::path()` amb IDs interns revisats.
El helper privat separa classes/templates, assets i biblioteques; rebutja camins
absoluts, traversal i stream wrappers. Les inclusions mantenen l'abast i la
semàntica `include`/`require`/`*_once`. També s'han ancorat lectures JSON-LD,
escriptures de targetes REGAL, logs, càrrega de plantilles i comprovacions CLI.

## Compatibilitat PAY i coordinació

El manifest canònic manté IDs lògics històrics. El mateix builder resol les fonts
reals de `web/public`, `web/app` i `web/vendor`. Per a WEB les distribueix al seu
destí físic; per a PAY conserva la projecció **privada** plana sota
`private/checkout-release/` que el router SIF existent espera. Aquest és l'únic
fallback de layout del helper: mateixa implementació i bytes, sense segon router.
Els retorns/lectors exclusius PAY continuen exclosos del públic WEB.

No es fusionen #1409 o #1426 senceres. De #1426@`60b900fd6b1cea69e49a1e2ccf4fabb590f2a439`
s'incorporen selectivament el transport GRUP POST/CSRF/origen i les seves proves,
les dependències del manifest i la decisió/pins UC090 ja aprovats. El builder
canònic i l'auditor d'includes reconeixen les fonts reubicades. Es conserven les
identitats SMTP diferenciades i les exclusions d'endpoints PAY.

La construcció completa ha detectat dos errors de sintaxi preexistents de SIF:
una barra de namespace duplicada i un parèntesi sobrer. S'han corregit exclusivament
els tokens de parseig a `RedsysGroupInvoiceService` i
`LateDiscountFamilyFiscalAllocationJournal`, amb procedència i pin corregit.
No s'ha canviat la lògica econòmica ni el SIF instal·lat.

Els dos commits concurrents de prototip `1f633dd98`/`57b5215cc` de la mateixa
PR s'han reconciliat preservant-ne els pares Git i el patch exacte a l'evidència.
El seu compilador/bootstrap de CWD queda superat: no es distribueix ni es manté
una segona via activa al costat dels includes explícits.

## Apache i rutes

`public/.htaccess` conserva les rutes CURS, PACK, GRUP, REGAL, USOC, TALLER i els
altres continguts, els redireccionaments WEB-DEV→PAY-DEV, PRE→PRE i PROD→PROD,
i el cos POST. Corregeix els escapes de la protecció GRUP i preserva l'URL
virtual antiga `/app/reglets-cuisenaire` sense donar accés a cap fitxer d'`app/`.
Els directoris interns i les evidències `ajax/carnets`/`ajax/resguards` es deneguen.
La restricció DEV dels callbacks V1 CURS/REGAL de #1409/#1426 es conserva; no afecta
el callback canònic de SIF. Les quatre destinacions antigues absents de #688
continuen deliberadament bloquejades amb 404; no se'n recupera codi antic.

## Construcció i verificació locals

Des de l'arrel del checkout, amb PHP 8.2+, Node i Python disponibles:

```powershell
php web/tests/public-runtime-paths-no-db.php
php web/tests/release_dependency_runtime_test.php
node web/tests/audit-public-private-layout-no-db.cjs
node web/tests/public-htaccess-docroot-no-db.cjs
node web/tests/public-private-release-layout-no-db.cjs
node sif/scripts/build-web-pay-ftp.cjs .codex-temp/web-dev-public-candidate
node web/tools/verify-web-dev-public-staging.cjs .codex-temp/web-dev-public-candidate
node web/tests/verify-web-dev-public-staging-no-db.cjs .codex-temp/web-dev-public-candidate
```

El destí ha de ser nou i el checkout net per al verificador final. `build-web-pay-ftp`
reutilitza el builder d'overlay amb `--web-public-layout --require-complete`;
no hi ha un segon builder. Els inventaris inclouen hashes i l'estat inactiu.
L'informe d'evidència de la mateixa data registra les ordres exactes executades,
resultats, eines, límits i qualsevol fallada prèvia separada.

[Evidència versionada de validació](../05-proves-i-evidencies/WEB-DEV-2026-10-30/validation-summary.json):
488 PHP de runtime sense errors de sintaxi; 31 casos de resolució/render de fonts
reals amb 1.420 includes literals presents; 1.224 assercions Apache/TLS locals;
77 proves PHP de domini PAY; 16 suites PHP focalitzades; 39 renders de plantilles
en DEV/PRE/PROD i 40 fixtures de seguretat del builder. Les metadades/BD d'aquests
renders són sintètiques. PDF i MIME s'han generat realment en memòria, també sobre
les còpies WEB i PAY del paquet de prova, sense enviament ni connexió externa.
La verificació final del paquet exigeix un commit net i rebutja fitxers aliens,
classes/JSON/SQL públics, symlinks, bytes alterats i fonts reetiquetades.

## Continuació de recursos i frontera PAY (30/10/2026)

Després de l'ordre de continuar s'han recuperat les tres fonts TTF originals
amb hash de l'URL original, família, blob Git i SHA-256; els bytes de vendor
continuen intactes. CSS REGAL usa aquests TTF al WEB del mateix entorn, sense
alternatives OTF inexistents. [Procedència](../05-proves-i-evidencies/WEB-DEV-2026-10-30/recovered-fonts.json).
L'inventari vigent té **40 literals absents: 39 imatges i favicon**. Els sis
pendents resolts són tres TTF recuperats i tres referències OTF alternatives
retirades; no s'han inventat imatges ni formats de font.

Els retorns/estat/JS de receptor UC088 es conserven exclusivament a PAY privat.
Apache també els denega si es copia per error el source `public/` sencer.
La prova real d'Apache/TLS amb xarxa desactivada arriba a **1.824 PASS**;
les classes compartides de receptor continuen al paquet WEB.

El mateix builder registra `webPublicAssetsComplete`, `webMissingPublicAssetPaths`,
`webPublicAssetScope=STATIC_PUBLIC_LITERAL_ASSETS_ONLY` i
`webDynamicAssetsVerified=false`. L'informe queda fora dels arbres del hosting.
`node web/tools/inspect-public-assets.cjs --require-complete` audita els literals.
Afegir `--require-public-assets` a `build-web-pay-ftp.cjs` exigeix que no en falti cap
i rebutja la construcció abans de crear sortida. El mode candidata de codi continua
construint amb el pendent explícit. L'informe està lligat per hash i es recalcula
al verificador independent; recursos dinàmics i hosting sempre requereixen proves
separades. No és un segon generador.

La revisió d'orígens completa també 69 correccions a classes/templates/CSS:
recursos i navegació WEB, signatures de correu i l'acció POST REGAL al PAY
configurat. Conserva els camps, imports, identitats SMTP i guards de negoci.
**52 renders DEV/PRE/PROD PASS**, **35 casos de recursos PASS**, **77 PAY PASS**;
inspector de dependències amb 1.681 operacions i zero imports pendents.
[Evidència de la continuació](../05-proves-i-evidencies/WEB-DEV-2026-10-30/continuation-validation.json).

**SUPERADA aquesta fotografia dels dos fluxos legacy per la continuació següent:**
el correu públic d'evidència queda retirat per la quarantena UC111 aprovada; el
request del butlletí usa POST i el WEB configurat i es bloqueja abans d'IO si
falta el consumidor original. Aquesta era la fotografia anterior a l'aportació
de `original/web/mailing/`; queda superada per la revisió posterior. Els originals
d'imatges/favicon són al hosting de la WEB actual i els gestionarà directament la
responsable, sense exigir-ne còpia local per acabar l'adaptació del codi.

## Límit real de recursos i hosting

L'auditoria inicial de #688 identificava 46 literals absents. Després de la
recuperació selectiva anterior en queden **40**: 39 imatges i favicon.
No hi ha fonts exactes dels 40 restants als dos arbres legacy revisats; no s'han
substituït per gràfics antics amb noms diferents. La llista és conservadora:
inclou fonts condicionals/antigues i PAY, i no equival a 40 peticions fallides de
cada pàgina. Els recursos externs i els noms d'imatge provinents de BD són una
comprovació separada. Cal inventari de recursos existent al hosting i comparació
de hashes per completar la WEB visual; no inventar-ne contingut ni copiar carpetes
legacy en bloc. La release local de **codi** no certifica una WWW completa.

[Llista dels recursos absents amb els seus consumidors](../05-proves-i-evidencies/WEB-DEV-2026-10-30/missing-public-assets.json).
El JSON de procedència de biblioteques del navegador queda a
`web/config/pay-vendors.json`, exclusivament al repositori; no es distribueix sota
`public/`. Els JSON interns de Composer queden privats a `vendor/`.

Queden pendents al hosting: PHP/extensió/configuració efectiva, DocumentRoot i
permisos, recursos originals, esquema i dades MySQL, sessions/cookies reals,
comunicació autenticada WEB↔PAY i fluxos E2E autoritzats. Les proves Apache locals
usen handlers sintètics; les proves de classes/includes/PDF/MIME executen codi real
sense connectar a MySQL, SMTP, Redsys o AEAT. No s'ha executat SQL, modificat dades,
enviat correus, canviat flags ni desplegat.

## FileZilla: contingut exacte de la candidata

Quan la candidata de codi estigui verificada,
la correspondència és **contingut de `web-dev/htdocs/` generat → `htdocs/` de
`web-dev.prisma.cat`**: `public/`, `app/` i `vendor/` com a germanes. Activar la
visualització de fitxers ocults per copiar `.htaccess`; mai crear `public/public/`.
No pujar `pay-dev/`, `configuration/`, inventaris, tests, SQL ni el repositori sencer.
No sobreescriure `private/config/`, secrets o flags del hosting; no tornar a pujar
el SIF ja instal·lat. Els recursos originals es poden conservar/copiar directament
al hosting; no cal incloure'ls en el ZIP de codi. Cal validar-ne les URLs i el
servidor abans de considerar operativa la WEB o activar cap operació.

**Estats:** migració de codi implementada en branca i verificada localment amb
les evidències indicades; hosting/desplegament pendents. La compleció de
l'adaptació de codi no requereix rebre els recursos de #688 que la responsable
pujarà directament. No implica WEB operativa al hosting ni integració a main,
que no s'ha autoritzat en aquest encàrrec.


## Request del butlletí i via privada de titulació recent

[Validació de la continuació](../05-proves-i-evidencies/WEB-DEV-2026-10-30/legacy-flow-adaptation-validation.json).
El butlletí té 40 casos PHP i 1.312 comprovacions de 31 bundles/32 callers;
cap dada personal va al query de la petició. Els callers usen POST i el resultat
és una sol·licitud pendent, no una subscripció activa. La GET antiga de
`ajax/mailingNou.php` retorna 405; canvi registrat amb tots els callers migrats
i cache invalidada, mantenint els prefixes de versions de privadesa anteriors.
La fotografia de la prova anterior bloquejava el consumidor absent. **SUPERADA**
per l'aportació i revisió posterior de `original/web/mailing/subscripcio.php`:
[procedència i contracte original](../05-proves-i-evidencies/WEB-DEV-2026-10-30/newsletter-original-provenance.json).
`mailing` continua sent l'únic master; no es promocionen l'administració, dades,
preferències o motor d'enviaments del directori antic.

`node web/tools/inspect-web-runtime-integrations.cjs` informa de la dependència
externa. El mateix builder admet `--require-integration-sources`, que falla abans
de crear sortida mentre falti `public/mailing/subscripcio.php`. L'informe
`web-runtime-integrations-report.json` queda fora dels arbres del hosting i és
recalculat al verificador. La presència del fitxer no implica confirmació
operativa; no es genera cap handler fictici ni segona llista de subscripció.
Amb el consumidor canònic revisat, el gate de fonts pot passar independentment
del gate opcional d'imatges. Els camps `handlerSemanticsVerified=false` d'aquest
inspector indiquen que **l'inspector de presència** no executa la confirmació ni
verifica la BD; no són un nou informe que declari absent el codi revisat.

### Confirmació adaptada i estat privat

[Validació actual del consumidor original](../05-proves-i-evidencies/WEB-DEV-2026-10-30/newsletter-confirmation-validation.json):
**224/224** proves de confirmació i **44/44** de petició amb handlers reals i
dobles de BD/correu, dos processos concurrents i filesystem local; **1.312**
comprovacions frontend, **11** del guard de transport i **31** de paths runtime.
La revisió independent repeteix les 224 comprovacions de confirmació.
Apache/TLS real amb xarxa desactivada passa **2.169** assercions, inclosa la
denegació de qualsevol ruta `mailing/` llevat del consumidor exacte revisat.
L'allowlist i el manifest no incorporen admin, dades, uploads, configuració antiga
o SQL de WEB. La prova del paquet comprova els bytes i les dependències privades.

El [registre separat de suites històriques](../05-proves-i-evidencies/WEB-DEV-2026-10-30/historical-suite-results.json)
conserva tres fallades d'assercions antigues de ledger/rutes/comparació de còpies
legacy, presents abans d'aquesta continuació. No s'han relaxat per obtenir PASS
ni es declara verda tota la suite del repositori. La verificació del paquet net
final i els seus hashes es lliuren vinculats al commit exacte amb el ZIP.

La pàgina real és `public/mailing/subscripcio.php`; `NewsletterConfirmation` i
`NewsletterConfirmationCapability` queden a `app/inc/`. Obrir un enllaç nou
mostra la petició, sense BD ni correu. Confirmar requereix POST i CSRF en una
sessió pròpia amb cookie Secure/HttpOnly/SameSite=Lax limitada a `/mailing/`.
Les respostes són no-store/no-referrer/noindex i no carreguen tercers. Els
enllaços antics `mail=` només indiquen com demanar-ne un de nou.

La petició genera una capacitat aleatòria de 32 bytes; l'URL conté el token,
sense correu. Validesa tècnica: **24 hores**, un sol ús i una sola generació
vigent per adreça normalitzada. Una petició posterior invalida l'anterior.
Els tokens utilitzats o anteriors no poden tornar a inserir l'adreça, tampoc
després d'una baixa. No s'afegeix una nova llista, taula o política de consentiment.
El lookup i l'INSERT preparats continuen sobre `mailing(mail)`; si ja existeix,
no es duplica ni s'envien les notificacions de nova alta. Les dues notificacions
conserven el remitent de confirmació `atencio.usuari@formacio.prisma.cat`, separat
del remitent de petició `atencio.usuari@prisma.cat`, i es preparen després de
desar l'alta i consumir la capacitat. No es presumeix lliurament SMTP.

El runtime necessita `htdocs/private/newsletter-confirmations/<SIF_ENV>/`, fora
del DocumentRoot real, amb directoris de capacitats **0700** i fitxers **0600**.
PHP pot crear-los si els pares ho permeten, o l'operadora pot preparar el
subdirectori perquè PHP hi escrigui mantenint els altres pares privats de només
lectura. No s'han de donar permisos d'escriptura pública ni modificar secrets de
`private/config/`. Un camí insegur, symlink o ubicació sota el DocumentRoot real
es rebutja abans de BD/correu. Aquest estat temporal **no s'inclou al ZIP**.

La mateixa instància de store privat serialitza per correu les peticions i
confirmacions. Desa `committing` abans de qualsevol possible escriptura; una
resposta de BD amb resultat ambigu queda bloquejada i exigeix un enllaç nou.
Només un error anterior a executar l'INSERT pot permetre el reintent del mateix
token. El lock de filesystem **no** serialitza altres hosts ni writers legacy
que no comparteixen aquest store, ni substitueix un índex únic de la BD.

La neteja preparada és `php app/scripts/prune-newsletter-confirmations.php`
des d'`htdocs/`, amb el mateix usuari del procés PHP i `SIF_ENV`. El manteniment
diari elimina estat/correus de capacitats caducades sota lock; conserva els inodes
dels locks i només mostra comptadors. És CLI, sense BD/correu. No s'ha activat cap
scheduler al hosting. La previsualització GET no executa la neteja.

### Esquema real i diagnòstic de només metadades

La [revisió dels sis esquemes versionats](../05-proves-i-evidencies/WEB-DEV-2026-10-30/newsletter-schema-review.json)
troba `mailing.mail VARCHAR(100)`, clau primària `id` autoincremental i cap índex
únic per correu. No hi ha DDL de `subscriptors`, tot i que el writer original
insereix `CORREU` i `CURRENT_DATE` a `DATA`. No es dedueix que aquesta taula falti
al hosting ni que calgui substituir-la. Les entrades es limiten a 100 caràcters
per evitar truncament de la identitat.

El [preflight preparat](../../web/database/diagnostics/UC125_NEWSLETTER_SCHEMA_PREFLIGHT_READ_ONLY.sql)
només consulta metadades: columnes, valors per defecte, motors, índexs i noms de
triggers; no retorna files de subscriptors. **No s'ha executat**. El candidat
separat a `web/database/schema-candidates/uc125_subscription_request_ledger_mysql8_candidate.sql`
és **PROPOSAT**, només per una absència comprovada de la taula a WEB DEV/PRE.
Els tipus/motor proposats no són DDL original recuperat ni aprovació de migració.
No altera `mailing`, taules existents o baselines, ni forma part del ZIP o del
runtime. Les 31 comprovacions estàtiques són sobre aquests límits de codi SQL;
no acrediten compatibilitat física o execució MySQL.

El resguard de titulació recent és **UC111**, no UC116. El source de quarantena
503 de #878 s'ha promocionat selectivament; no s'activa pujada pública. La WEB
mostra documentació pendent i la via autenticada del campus, sense selector ni
lectura/POST del fitxer, ni habilitar pagament per aquesta branca. Sense origen
privat vàlid/flag ja existent, només mostra instruccions i Secretaria, sense
inventar un campus productiu per a DEV/PRE. El portal conserva UC106, HMAC i gates
existents; s'han corregit els camins canonical/app/flat i la càrrega de URLs abans
de construir una sessió nova. Les proves de pàgina/AJAX són amb Moodle/mysqli
sintètics; cap upload, DB o correu reals.

El portal necessita el component privat existent de vuit fonts descrit a
`intranet-alumne/config/uc106-channel-module.json` i `intranet-alumne/README.md`.
La candidata WEB generada **no** és aquell component: exclou `CourseCheckoutToken`
perquè és PAY-only. El checkout privat PAY preserva aquesta dependència; no cal
copiar tota WEB ni exposar classes per resoldre-la. El delta de portal queda al
repositori i no s'inclou en el ZIP de WEB; configurar/verificar/desplegar el portal
continua sent una operació separada. No s'ha reinstal·lat SIF ni canviat cap flag.
