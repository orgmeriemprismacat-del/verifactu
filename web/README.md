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
