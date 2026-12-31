# Entorns SIF · DEV / TEST / PRE / PROD

> **PRE · ampliació aprovada 17/11/2026:** [paritat funcional DEV amb BDs PRE i correus als destinataris originals](../../documentacio/07-operacio-i-desplegaments/PRE-PARITAT-DEV-CORREU-DESTINATARIS-2026-11-17.md). `SIF_ENV=preproduction`, `sif_pre`/`web_pre`/`intra_pre`, Redsys i AEAT de proves. **SUPERADES PARCIALMENT PER [DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01](../../00-control/01-governanca/DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01.md)** les exclusions PRE dels fluxos funcionals ampliats; PROD continua amb els seus gates. Les notes anteriors següents es conserven com a antecedent. Preparació en branca, hosting pendent de verificació.

> **UC-1764 · política d'entorns (14/11/2026):** mòdul de codi temporal de pagament **només CURS/DEV** a la candidata. Requereix `SIF_PAYMENT_ACCESS_OTP_ENABLED=1` **i** `SIF_ENV=development` més secrets, SMTP a bústia QA, taules SIF i checkout canònic amb mirrors alineats. **No habilitar en TEST, PRE ni PROD** sense canvis aprovats de disseny, proves i release; la branca actual els bloqueja. **No hi ha taules noves WEB ni INTRANET.** [Runbook](../../documentacio/07-operacio-i-desplegaments/PAY-ACCESS-OTP-DEV-2026-11-14.md) · [config completa](README.md) · [API](../../documentacio/03-contractes-i-integracions/PAY-ACCESS-OTP-CONTRACTE-2026-11-14.md).


**Precisió WEB PROD futura:** la promoció serà `web_pre` → `web`, **DDL-only**, després de validar físicament PRE; no és una còpia de registres de prova, ni un clon `web` → `web_pre`. El traspàs de registres productius de `gestio` és un pas posterior independent. Fins al cutover, l'aplicació WEB PROD continua connectada a `gestio`, i PAY/SIF PROD a `factures`. [Runbook](../../documentacio/05-bases-de-dades/TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md).


**Esquema WEB/INTRA nou (10/10/2026):** `web_dev`, `web_pre`, `intra_dev`, `intra_pre` mantenen els noms i **poden inicialitzar-se en InnoDB/utf8mb4** seguint [arquitectura objectiu](../../documentacio/05-bases-de-dades/ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md). Els noms fiscals SIF no canvien; `factures` segueix sent BD SIF PROD i `gestio` continua sent la WEB actual fins a un cutover autoritzat. La futura BD WEB PROD rebrà el nom **`web`** (encara no creada), no `gestio_next`. [Pla de transició `gestio` → `web`](../../documentacio/05-bases-de-dades/TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md). Els nous bridges no s'activen simplement per crear-ne les taules.


**Inicialització de WEB i INTRANET (confirmació 10/10/2026):** l'equip informa que `web_dev`, `web_pre`, `intra_dev` i `intra_pre` estan buides. Els dumps de només estructura de `gestio` (80 taules) i `intranet_prisma` (14 taules) ja permeten generar SQL de bootstrap sense dades per a DEV/PRE. Veure [guia de bootstrap](../../documentacio/05-bases-de-dades/BOOTSTRAP-WEB-INTRANET-DEV-PRE-2026-10-10.md). **No s'ha importat cap SQL al servidor**; una BD buida de taules o sense dades no està preparada per a E2E fins a afegir fixtures sintètiques i verificar connexions.


Aquest document fixa la topologia operativa del SIF i la seva relació amb web i intranet. No conté secrets reals.

## Matriu d'entorns

| Entorn | SIF_ENV | Domini SIF | Base de dades | Ús |
| --- | --- | --- | --- | --- |
| DEV | `development` | `pay-dev.prisma.cat` | `sif_dev` | desenvolupament i integració funcional |
| TEST | `test` | `pay-test.prisma.cat` | `sif_test` | proves automatitzades/destructives i E2E tècnics |
| PRE | `preproduction` | `pay-pre.prisma.cat` | `sif_pre` | candidat a producció i evidència |
| PROD | `production` | `pay.prisma.cat` | `factures` | ús real; BD física productiva del SIF |

`local` es conserva només per compatibilitat amb eines locals existents.

## Bases de dades dels tres sistemes (confirmació de propietat, 10/10/2026)

| Sistema | DEV | TEST | PRE | PROD |
| --- | --- | --- | --- | --- |
| PAY/SIF | `sif_dev` | `sif_test` | `sif_pre` | `factures` |
| WEB/ecommerce | `web_dev` | **sense BD WEB TEST confirmada** | `web_pre` | `gestio` |
| INTRANET | `intra_dev` | **sense BD INTRANET TEST confirmada** | `intra_pre` | `intranet_prisma` |

Aquests són els **noms físics comunicats per la responsable del projecte**, no una comprovació de connexions al hosting ni una acreditació que s'hagin aplicat totes les migracions. El nom `factures` aquí és la **BD PAY/SIF de producció**; no s'ha de confondre amb la taula legacy `gestio.factures` de WEB.

L'entorn `sif_test` és exclusiu del SIF. Les BDs locals com `sif_legacy_test` i `sif_legacy_intranet_test` dels tests aïllats són **fixtures tècniques**, no entorns WEB/INTRANET TEST oficials. Una prova integrada no pot connectar `sif_test` a `gestio` o `intranet_prisma` ni escriure sobre dades productives. Si cal fer E2E amb legacy a TEST, crear prèviament fixtures independents i documentar-ne els noms, els permisos i l'aïllament.

## Canals

### WEB

- DEV: `web-dev.prisma.cat` (BD `web_dev`) → `pay-dev.prisma.cat` (BD `sif_dev`).
- PRE: `web-pre.prisma.cat` (BD `web_pre`) → `pay-pre.prisma.cat` (BD `sif_pre`).
- PROD: `prisma.cat` (BD `gestio`) → `pay.prisma.cat` (BD `factures`).

### INTRANET — dominis independents a l'arrel (decisió vigent 30/10/2026)

| Entorn | URL base canònica | BD INTRA | Enllaç SIF |
| --- | --- | --- | --- |
| DEV | `https://intranet-dev.prisma.cat/` | `intra_dev` | PAY-DEV, `sif_dev` |
| PRE | `https://intranet-pre.prisma.cat/` | `intra_pre` | PAY-PRE, `sif_pre` |
| PROD | `https://intranet.prisma.cat/` | `intranet_prisma` | PAY-PROD, `factures` |

La topologia compartida `intranet-pre.prisma.cat/intranet-dev/` o `/intranet-pre/` és **superada**.
El validador SIF `IncidentIntranetUrl::forEnvironment()` exigeix el host HTTPS exacte, arrel i cap prefix heretat.
L'override privat `SIF_INTRANET_BASE_URL` ha de coincidir amb l'entorn; un valor antic és rebutjat,
sense redirecció ni fallback creuat. DEV requereix `DocumentRoot=intranet/public/` a la instal·lació pròpia;
PRE ha de tenir el seu propi vhost i webroot físic verificat (no inferir-lo del codi DEV).

**La coincidència del codi no acredita encara** la separació real de cookies/sessions,
configuració PHP/Apache, secrets ni credencials de cada host. Acreditar-la al servidor abans de desplegar.
[Decisió vigent](../../00-control/01-governanca/DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02.md).
[Seguiment d'accés](https://github.com/orgmeriemprismacat-del/verifactu/issues/1576).

**Font detallada i estat d'inventari:** [Catàleg de BD i esquema](../../documentacio/05-bases-de-dades/CATALEG-DEV-TEST-PRE-2026-10-10.md).

## Estructura de desplegament PAY

**Decisió de custòdia (10/10/2026):** es manté l'espai privat dins de l'arrel FTP del desplegament i fora de `public/`: en PAY-DEV pla `htdocs/private/documents/` és el destí de `SIF_DOCUMENT_ROOT="private/documents"`, amb secrets a `htdocs/private/config/`. Només els endpoints de `htdocs/public/` són destinats a HTTP. Cap factura fiscal s'ha de copiar a `public/`; l'accés es fa mitjançant l'endpoint autenticat que llegeix i verifica el document privat. La ruta URL `/public` no determina per si mateixa el DocumentRoot del servidor: en PAY-DEV ja consta a continuació el DocumentRoot físic `htdocs/public`, però TEST/PRE/PROD s'han de contrastar individualment. [Runbook PDF/QR/custòdia](../../documentacio/05-bases-de-dades/PAY-PDF-QR-CUSTODIA-FTP-2026-10-10.md).


La documentació inicial fixava un desplegament amb `sif/` com a subcarpeta. **PAY-DEV de Comvive utilitza una arrel plana**, confirmada el 10/10/2026: `/furanet/sites/pay-dev.prisma.cat/web/htdocs/public` és el DocumentRoot, i `config/`, `src/`, `private/`, `database/`, `scripts/` són germanes de `public/` dins `htdocs/`. No s'ha d'afegir `htdocs/sif/` ni moure el DocumentRoot.

Correspondència de publicació des del repositori:

- `sif/config/` → `htdocs/config/`;
- `sif/src/` → `htdocs/src/`;
- `sif/database/` → `htdocs/database/`;
- `sif/resources/` → `htdocs/resources/`;
- `sif/scripts/` → `htdocs/scripts/`;
- **contingut** de `sif/public/` → **contingut** de `htdocs/public/`, sense crear `public/public/`;
- `sif/public/sif/` → `htdocs/public/sif/` (panell HTTP, no arrel PHP).

El diagnòstic temporal es versiona explícitament a [`sif/tools/aeat-check.php`](../tools/aeat-check.php), però **NO forma part del desplegament automàtic de `sif/public/`**. Per executar-lo cal copiar-lo de manera controlada a `htdocs/public/aeat-check.php`, crear un token nou a `htdocs/private/config/aeat-check.token`, i eliminar-los tots dos després de la prova. L'antic `sif/tools/aeat-web-preflight.example.php` queda com a plantilla històrica, no com a font del desplegament. El fitxer local `htdocs/public/aeat-check.php` és un diagnòstic temporal de PAY-DEV, no el directori de l'aplicació. Cal comparar abans de sobreescriure fitxers ja desplegats. El certificat, l'INI privat i les evidències no es versionen ni es copien a `public/`.

També es conserva la topologia alternativa amb carpeta `sif/` que poden utilitzar altres entorns. Per cada entorn **amb desplegament imbricat**:

```text
<arrel-entorn>/
├── sif/                     # arbre complet sif/ del repositori
│   ├── public/              # DocumentRoot HTTP
│   ├── src/
│   ├── config/
│   ├── database/
│   ├── scripts/
│   └── ...
└── private/
    ├── config/
    │   └── runtime-secrets.ini
    ├── certificates/
    ├── documents/
    ├── logs/
    └── aeat-evidence/
```

En la topologia imbricada, el DocumentRoot és `<arrel-entorn>/sif/public/`. En **PAY-DEV pla**, és `<htdocs>/public/`. Els endpoints utilitzen imports relatius `dirname(__DIR__, N)` i exigeixen que `src/` i `config/` siguin germans de `public/` en tots dos casos.

`sif/config/load-runtime-secrets.php` detecta els dos esquemes privats (`<htdocs>/private/config/runtime-secrets.ini` en pla; `<arrel-entorn>/private/config/runtime-secrets.ini` en imbricat) i rebutja fitxers ambigus. `sif/config/sif.php` el carrega abans de construir la configuració perquè funcioni tant en CLI com en endpoints HTTP.

## Secrets/configuració

### Connexió WEB del checkout privat PAY

El checkout legacy executat per `sif/public/pay-web.php` consulta la BD WEB mitjançant
`WebDatabaseConfig::read()`, que espera `WEB_DB_HOST`, `WEB_DB_NAME`,
`WEB_DB_USER`, `WEB_DB_PASSWORD` i opcionalment `WEB_DB_PORT` (3306 per defecte).
El carregador privat de PAY **no** importa `WEB_DB_*` genèrics: per a un
desplegament només per FTP, cal configurar **al fitxer privat de PAY**
`private/config/runtime-secrets.ini` aquests alias específics:

```ini
SIF_PAY_WEB_DB_HOST="<host-mysql-de-web_dev>"
SIF_PAY_WEB_DB_NAME="web_dev"
SIF_PAY_WEB_DB_USER="<usuari-mysql-exclusiu-checkout>"
SIF_PAY_WEB_DB_PASSWORD="<contrasenya-privada>"
SIF_PAY_WEB_DB_PORT="3306"
```

`PayCheckoutWebDatabaseEnvironment::apply()` només els tradueix a `WEB_DB_*`
dins les rutes PHP del checkout, mai per servir JS ni per als processos WEB de
l'altre host. Si ja existeixen variables `WEB_DB_*` al procés PHP, continuen
sent vàlides; qualsevol conflicte amb els alias privats fa fallar tancat.
La BD queda fixada per entorn (`web_dev`, `web_pre`, `gestio`/`web`
només després del cutover autoritzat). Per TEST, només fixtures a loopback.

No deduir credencials de `SIF_DB_*` ni heretar les de
`SIF_LEGACY_DB_*`: aquest últim és el lector del nucli SIF i pot tenir
privilegis diferents. Assignar al checkout els permisos mínims necessaris
sobre **la BD WEB del mateix entorn**. No publicar cap secret al repositori
ni a `public/`. El canvi de codi per si sol **no acredita** la connexió MySQL,
les taules de matrícula, l'FTP ni el pagament Redsys. Davant
`WEB_DATABASE_CONFIGURATION_INVALID`, comprovar nom, presència i
importació de credencials abans de diagnosticar errors SQL.


No guardar valors reals a Git, Trello o documentació. Per cada entorn crear un `private/config/runtime-secrets.ini` propi.

Plantilles de referència:

- `environments/development.runtime-secrets.example.ini`
- `environments/test.runtime-secrets.example.ini`
- `environments/preproduction.runtime-secrets.example.ini`
- `environments/production.runtime-secrets.example.ini`

Cada entorn ha de tenir claus HMAC, sessions, paths, logs i credencials pròpies.

### Què cal emplenar (i què no) de la plantilla runtime de PAY-DEV

La plantilla `sif/config/environments/development.runtime-secrets.example.ini` és **inventari i guia**, no un fitxer de configuració actiu ni una llista de valors obligatoris. Només cal fusionar al `htdocs/private/config/runtime-secrets.ini` els valors que consumeix el flux que realment s'està desplegant; mantenir els flags i els secrets previs. Les línies que comencen per `;` són exemples comentats i no tenen efecte.

| Variable | Ús real / decisió per al PAY-DEV |
| --- | --- |
| `SIF_SMTP_HOST/PORT/USERNAME/PASSWORD/ENCRYPTION` | Exclusivament transport de **workers privats SIF**, no escullen un dels transports WEB. Els workers CURS, rebut privat, UC111 i USOC consulten un mateix conjunt global. **No emplenar ni activar** si no hi ha compte SMTP autoritzat per a aquests fluxos; si cadascun necessita un compte diferent cal canviar explícitament l'arquitectura i els tests, no inventar valors. |
| `SIF_SMTP_FROM_EMAIL/FROM_NAME/REPLY_TO` | Identitat autoritzada per al compte SMTP del worker, no remitent universal de WEB. No donar per fet `secretaria@prisma.cat` per a tots els missatges. |
| `SIF_DEV_SMTP_TEST_RECIPIENT` | A **development**, un correu vàlid activa `SIF_NOTIFICATION_SMTP_ENABLED=1` des del carregador general; protegeix els workers que utilitzen aquest gate. **Excepció específica:** `comvive-aeat-incident-mail.php` usa en DEV `WEB_DEV_SMTP_MODE=redirect` + `WEB_DEV_SMTP_TEST_RECIPIENT` i el seu flag `SIF_AEAT_INCIDENT_MAIL_ENABLED=1`, **sense requerir aquesta variable SIF** ni activar els altres workers. No hi ha fallback a destinataris originals. [Decisió](../../00-control/01-governanca/DEC-AEAT-INCIDENT-WEB-QA-2026-11-16-01.md). |
| `GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL` | **Ometre** si `GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT` no és `1`. Si s'aprova el drenatge V1, definir una data final real `YYYY-MM-DD` en `Europe/Madrid`, sense inventar-la. |
| `GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST` | **Ometre** fora del drenatge V1 aprovat. Si s'utilitza, valors `SHA-256` hex de 64 dígits dels tokens històrics exactes auditats; llista separada per comes. Mai tokens en clar. |
| `WEB_UC020B_PENDING_CATALOG_JSON` | **Opcional al runtime WEB-DEV**, no cal a PAY: sense variable, la política DEV fa servir tipus 5, 6, 7 i 8 amb `TOTS`, però continua exigint tarifa real i flags d'activació. Només afegir un mapa JSON per restringir més els cursos. |
| `WEB_UC020B_SIF_STAGE_ROLES` | **Retirada**; el client WEB utilitza el rol tècnic fix `WEB_PENDING_OPERATOR`. No configurar-la. El SIF manté `SIF_UC020B_WEB_STAGE_ROLES_JSON` i els seus gates propis. |
| `PRISMA_CAMPUS_EXPECTED_ORIGIN` | Només quan el flux que la consumeix es desplega: origen HTTPS exacte del Campus (protocol + host i port si escau), verificat en l'entorn. No suposar cap host per omissió. |
| `UC107_CONFIRMATION_RECOVERY_STAFF_ROLES` | Per a la recuperació autenticada UC107, valors acordats `secretaria,administrador,developer,superadmin`, només si `UC107_CONFIRMATION_RECOVERY_ENABLED=1`. El rol es valida al client WEB i al receptor signat PAY: cal coherència als dos entorns. |
| `SIF_AEAT_WSDL` | **No necessària per a l'enviament actual**: `SoapTransport` empra cURL i els esquemes versionats localment. `AeatPreflight` manté `wsdl_https` només com a diagnòstic exclòs dels checks requerits. Deixar-la sense configurar si no es necessita el diagnòstic històric. |
| `SIF_AEAT_XSD_PATH` | **No necessària per a l'enviament actual**: `AeatPreflight` comprova els XSD empaquetats a `sif/resources/aeat/` i `SchemaManifest`. El `xsd_readable` per al path personalitzat només és diagnòstic opcional. |
| `SIF_LEGACY_RECOVERY_EXPECTED_HOST` | `pay-dev.prisma.cat` és correcte per a la ruta interna de preview a DEV. El codi exigeix aquest host exactament quan s'activa. |
| `SIF_LEGACY_RECOVERY_READ_ROLES` | **`""` (buit) mentre la preview estigui OFF**; així no hi ha rols autoritzats. Si s'activa, cal aprovar rols HMAC de lectura de conciliació, no heretar-los d'UC107. |
| `SIF_INTERNAL_LEGACY_RECOVERY_SIGNED_PATH` | Ruta exacta `/api/payments/legacy-recovery-preview.php`; ja té aquest valor per defecte al codi i no necessita cap secret ni una altra ruta inventada. |

La preview de recuperació V1 continua limitada a POST intern signat, `SIF_ENV=development`, `SIF_LEGACY_RECOVERY_PREVIEW_ENABLED=1`, `pay-dev.prisma.cat` i un rol HMAC explícit. És només lectura: mai autoritza un cobrament ni reemet una factura. Les credencials `WEB_DB_*` no s'importen arbitràriament del privat PAY: s'utilitzen aliases `SIF_PAY_WEB_DB_*` específics o configuració de procés segons el flux, amb usuaris separats de `SIF_DB_*`.

**Càrrega del runtime privat PAY (09/11/2026):** `sif/config/load-runtime-secrets.php` importa `SIF_*`, les quatre claus REDSYS legacy autoritzades (`REDSYS_MERCHANT_CODE`, `REDSYS_MERCHANT_KEY`, `REDSYS_TERMINAL`, `REDSYS_GATEWAY_URL`) i els noms de projecte `GROUPED_PAYMENT_*`, `WEB_*` (excepte `WEB_DB_*` i `WEB_RUNTIME_SECRETS_LOADED`), `PRISMA_CAMPUS_*` i `UCnnn_*` (amb sufix numèric de tres dígits i opcional lletra). Això dona cobertura a `GROUPED_PAYMENT_LEGACY_TOKEN_*`, `WEB_UC020B_*`, `PRISMA_CAMPUS_EXPECTED_ORIGIN` i `UC107_CONFIRMATION_RECOVERY_STAFF_ROLES` sense obrir un import arbitrari de `PATH`, `PHP_*` o altres variables de sistema. Els valors amb salts de línia o NUL es rebutgen. El carregador WEB, a `web/app/inc/WebRuntimeSecrets.php`, reconeix també `PRISMA_CAMPUS_*` i `UCnnn_*`; manté la seva exclusió de credencials `SIF_DB_*`.

Els checkouts que obren una ordre SIF (CURS amb cutover, PACK/GRUP verificats, multireceptor i REGAL SIF) exigeixen `SIF_REDSYS_MERCHANT_CODE`, `SIF_REDSYS_MERCHANT_KEY` i `SIF_REDSYS_TERMINAL` coherents amb el callback signat. Els checkouts genuïnament legacy separats llegeixen les variables `REDSYS_*`; no barregem la identitat SIF amb el terminal legacy ni en deduïm un per defecte. En DEV els dos conjunts han de representar el mateix TPV de proves autoritzat, i no s'han de confondre amb les credencials de producció. El fitxer `runtime-secrets.ini` és privat per host i mai s'ha de commitar.

**Credencials MySQL: separació obligatòria per base de dades i entorn.** Els noms de
variable es repeteixen a les plantilles DEV/TEST/PRE/PROD perquè cada host carrega
**el seu propi fitxer privat**, no perquè comparteixi la contrasenya. No copiar
ni inferir `WEB_DB_PASSWORD` de `SIF_DB_PASSWORD`; cadascun prové de la
credencial del seu usuari de MySQL i base de dades.

| Entorn | SIF: `SIF_DB_*` | WEB llegida per SIF: `SIF_LEGACY_DB_*` | INTRANET llegida per SIF: `SIF_LEGACY_INTRANET_DB_*` |
| --- | --- | --- | --- |
| DEV | `sif_dev` | `web_dev` | `intra_dev` |
| TEST | `sif_test` | fixtures WEB TEST independents | fixtures INTRA TEST independents |
| PRE | `sif_pre` | `web_pre` | `intra_pre` |
| PROD | `factures` | `gestio` (fins al tall autoritzat a `web`) | `intranet_prisma` |

A WEB es configura **per separat** `WEB_DB_HOST`, `WEB_DB_NAME`,
`WEB_DB_USER` i `WEB_DB_PASSWORD` al procés PHP de cada host WEB.
PAY pot connectar a la mateixa BD WEB amb un usuari propi de lectura
(`SIF_LEGACY_DB_USER/PASSWORD`), que no cal que sigui el de WEB. En canvi,
la BD fiscal `sif_dev` no reutilitza la contrasenya de `web_dev`.
La intranet legacy que consumeix un fitxer privat `parametres-connexio-web.php`
requereix també credencials específiques de la seva destinació; no copiar-hi
la contrasenya del SIF. No s'han incorporat contrasenyes reals al repositori.

Els preflights HTTP tokenitzats de WEB i PAY poden indicar si aquestes
configuracions són presents i, a PAY-DEV, si les contrasenyes per a les bases
físiques SIF i WEB són diferents; **mai no n'imprimeixen els valors**.
Les connexions a cada servidor real continuen pendents de verificació després
del desplegament FTP.


## Frontera d'entorn estricta per a les credencials (15/10/2026)

La política `sif/config/SifDatabaseCredentialBoundary.php` s'executa quan es llegeix `sif/config/sif.php`. **DEV, PRE i PROD ja no poden heretar el DSN `sif_test` ni l'usuari de proves per omissió.** Aquests entorns exigeixen el DSN, l'usuari i la contrasenya fiscal de la seva BD real; quan els lectors WEB/INTRA s'utilitzen, també exigeixen els seus propis tres camps.

- SIF: DEV `sif_dev`; PRE `sif_pre`; PROD `factures`.
- Lector WEB: DEV `web_dev`; PRE `web_pre`; PROD `gestio`, i `web` només quan es produeixi el tall de dades aprovat.
- Lector INTRANET: DEV `intra_dev`; PRE `intra_pre`; PROD `intranet_prisma`.
- TEST preserva fixtures aïllats i rebutja noms físics de DEV/PRE/PROD; `local` es manté per a l'entorn de desenvolupament local i les proves de codi.

La política rebutja una mateixa contrasenya utilitzada per a dues **BD físiques diferents** en la configuració SIF. No compara la contrasenya de `WEB_DB_PASSWORD` del procés PHP WEB amb la de `SIF_LEGACY_DB_PASSWORD`: totes dues poden apuntar a `web_dev` mitjançant usuaris diferents, i no s'han de reutilitzar ni derivar automàticament.

Si s'incompleix alguna regla, el SIF falla **abans d'obrir PDO** amb un codi genèric de frontera. A DEV, la pàgina de diagnòstic autenticada exposa `configuration_error_code` només si és un codi d'error conegut i sense dades personals ni secrets, així com `GO_INTRANET_DB_READ_DEV` per a la lectura opcional de `intra_dev`. Per a la prova exclusiva de CURS WEB/SIF no cal fer dependència de l'INTRA completa. No es modifiquen automàticament les contrasenyes del hosting.

**Compatibilitat:** els accessos legacy de `intranet/LegacyConnexioWeb.php` continuen requerint el seu fitxer privat `parametres-connexio-web.php` del servidor, que no es guarda al repositori; no s'ha de substituir pel password fiscal SIF. Aquest canal no es declara validat a PRE/PROD per la mera existència de la classe.

## Usuaris MySQL

Separar, quan el hosting ho permeti:

- **runtime**: ús normal de l'aplicació; sense DDL;
- **migrator**: només per executar migracions controlades.

A DEV:

- runtime → només `sif_dev`;
- migrator → només `sif_dev`.

Cap credencial DEV/TEST/PRE ha de tenir permisos sobre la BD SIF productiva `factures`, ni sobre `gestio` o `intranet_prisma` per executar escriptures de prova.

Vegeu `sif/database/permissions/development.sql.example` i les plantilles `environments/*.runtime-secrets.example.ini`. No copiar les contrasenyes ni els GRANTs entre entorns.

## Migracions

`sif/scripts/run-migrations.php` admet només CLI i:

- `development`;
- `local`;
- `test`;
- `preproduction`.

`production` queda bloquejat expressament. El desplegament productiu necessita un procediment específic amb còpia/restauració verificada, evidència PRE i GO/NO-GO.

No modificar ni renombrar migracions ja registrades a `sif_schema_migration`. El ledger valida nom i SHA-256.

## Primera inicialització PAY-DEV

1. Crear usuari runtime i, si és possible, usuari migrador per `sif_dev`.
2. Crear `private/config/runtime-secrets.ini` a PAY-DEV.
3. Confirmar la topologia de cada host sense alterar el DocumentRoot existent (PAY-DEV: `htdocs/public/`).
4. Verificar que `private/`, `sif/`, logs i certificats no són accessibles per HTTP.
5. Desplegar el commit candidat.
6. Executar amb la identitat de migració:
   `php sif/scripts/run-migrations.php`.
7. Verificar `sif_schema_migration` i la reexecució idempotent.
8. Executar `php sif/scripts/preflight-sif.php`.
9. Canviar a credencial runtime si el migrador era separat.
10. Fer smoke `web_dev → sif_dev` (web-dev → pay-dev), amb la BD WEB verificada.
11. Fer smoke `intra_dev → sif_dev` (intranet DEV → pay-dev), amb la BD INTRANET verificada.
12. Confirmar absència d'escriptures a TEST/PRE/PROD.

## Promoció

```text
branca/commit
    ↓
DEV
    ↓
TEST
    ↓
PRE
    ↓
GO/NO-GO + evidència
    ↓
PROD
```

PRE no és un lloc de desenvolupament continu: ha de representar el candidat que es vol promoure a producció.

## UC-047 — escriptor de resum WEB independent

La sincronització versionada `SIF → WEB` s'ha integrat al worker Redsys amb una **via separada i desactivada per defecte**. `SIF_UC047_WEB_WRITE_ENABLED` ha de continuar absent o `0` fins a les proves/autorització de cutover conjunta. En aquest estat no es crea la connexió nova ni es canvia el comportament històric del worker.

Quan es validi explícitament en DEV/TEST/PRE, el servei `Uc047LegacyWebWriterConnection` exigeix un compte MySQL WEB diferent del lector amb:
- `SIF_UC047_WEB_WRITE_ENABLED=1`;
- `SIF_UC047_WEB_WRITE_DSN` (el mateix esquema WEB que el lector del mateix entorn, no l'esquema SIF);
- `SIF_UC047_WEB_WRITE_USER` (identitat diferent del lector);
- `SIF_UC047_WEB_WRITE_PASSWORD` (secret privat, mai versionat).

El servei bloqueja producció i entorns desconeguts, confronta `DATABASE()`, exigeix transaccions i evita compartir PDO amb SIF/WEB reader. Un error després de COMMIT fiscal significa recuperació/REVIEW de projecció, **mai un segon CHARGE o F1**. La CLI d'UC-047 no s'ha d'executar automàticament sense consentiment operatiu. Les proves MySQL8, dues sessions, HMAC/HTTP i worker real continuen ajornades segons #1239. Mai publicar contrasenyes, DSN reals, documents bancaris o dades d'alumnes.


## UC-008 · Comprovació d'accions incertes (implementació local, OFF per defecte)

Decisió funcional [DEC-UC008-RECOVERY-BINDING-2026-10-26](../../00-control/01-governanca/DEC-UC008-RECOVERY-BINDING-PROPOSADA-2026-10-26.md),
aprovada per desenvolupar/provar en local, sense activació al hosting.
`SIF_UC008_ATOMIC_RECOVERY_ENABLED` absent o diferent de `1` conserva el camí
anterior. Amb `1`, només s'admet `SIF_ENV=test` sobre BD real `sif_test*`, o
`development/dev` sobre BD real `sif_dev`; PRE/PROD es rebutgen. Els tests
activen la flag únicament dins de fixtures/contenidors efímers. No s'ha afegit
a cap configuració efectiva o plantilla d'activació.

La migració additiva `2026_10_26_000001_add_atomic_incident_commands.sql` és
codi candidat i només s'ha aplicat a MySQL sintètic local. No és la proposta
antiga de taula de #1176: hi ha actor mutex, reserva mínima i binding append-only,
amb OPEN sense incident_id previ. No activar la flag sense esquema InnoDB i
permisos correctes. Aquest mode no importa ni habilita
`SIF_UC008_DURABLE_PREPARE_ENABLED`; ambdues flags iguals a 1 es rebutgen; tots dos fronts s'han de reconciliar abans
d'una futura composició operativa. Retenció/revisió productives i desplegament
continuen pendents i no es dedueixen de la implementació local.
