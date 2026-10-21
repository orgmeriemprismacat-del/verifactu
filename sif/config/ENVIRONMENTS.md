# Entorns SIF · DEV / TEST / PRE / PROD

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

### INTRANET

- DEV: BD `intra_dev` → PAY-DEV, BD `sif_dev`.
- PRE: BD `intra_pre` → PAY-PRE, BD `sif_pre`.
- PROD: BD `intranet_prisma` → PAY-PROD, BD `factures`.

La documentació prèvia descriu `intranet-pre.prisma.cat` amb selecció de rol DEV/PRE. Això és una **ruta/selecció funcional** i no determina automàticament quina de les BDs `intra_dev` o `intra_pre` obre el servidor: aquesta correspondència s'ha de verificar per configuració real abans de fer E2E o desplegar. La resolució de l'endpoint SIF s'ha de fer al servidor, mai a partir d'un valor lliure aportat pel navegador.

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

No guardar valors reals a Git, Trello o documentació. Per cada entorn crear un `private/config/runtime-secrets.ini` propi.

Plantilles de referència:

- `environments/development.runtime-secrets.example.ini`
- `environments/test.runtime-secrets.example.ini`
- `environments/preproduction.runtime-secrets.example.ini`
- `environments/production.runtime-secrets.example.ini`

Cada entorn ha de tenir claus HMAC, sessions, paths, logs i credencials pròpies.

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


## UC-101 · Gate PAY d'origen i runtime privat (candidata no desplegada, 20/10/2026)

A més del mapa de BD anterior, el codi de checkout candidat de la PR #1187
ha d'exigir que HTTP_HOST correspongui a SIF_ENV **a cada petició que passi per
public/pay-web.php**. Host PAY creuat, port, sufix no esperat o entorn desconegut:
421 sense cookie ni redirect, abans de recuperar cap token. La verificació DNS/TLS
i la configuració real del reverse proxy no estan acreditades pel guard PHP.

El DocumentRoot HTTP ha de continuar sent public/ i SIF_PAY_WEB_ROOT ha de
ser un directori privat existent i **absolut, ni igual, ni descendent, ni
avantpassat** de public/. El codi compara paths reals (també symlinks); si falla,
checkout 503 i preflight NO-GO. En PAY-DEV pla, el checkout ha d'estar a
htdocs/private/checkout-release/, germà de public/, mai a htdocs/ ni public/.

El preflight CLI de release compara amb SIF_ENV aquestes tres variables privades:
SIF_REDSYS_EXPECTED_PAY_HOST (nom PAY exacte), SIF_REDSYS_RETURN_BASE_URL
(https://HOST sense slash final) i SIF_REDSYS_CALLBACK_URL
(https://HOST/api/redsys/callback.php sense query). Si no coincideixen:
ok=false i exit 1, fins i tot sense checkout muntat. No imprimeix claus reals.

**Limitació estricta:** aquest guard PHP opera al checkout, no a totes les API
natives /api/ o als callbacks Redsys. Aquestes mantenen HMAC/signatura/rol propis;
cal verificar vhost, TLS, Apache/proxy i SIF_ENV per a **tota** l'arrel pública,
no només el router de checkout. Els tests HTTP sintètics de la PR #1187, encara
que siguin verds, no acrediten aquestes proves de hosting ni autoritzen DEV/PRE/PROD.

Dossier i evidència: documentacio/04-casos-us/UC-101/README.md.
No aplicar plantilles directament al hosting ni modificar secrets, flags o DDL
sense el procediment i l'autorització de desplegament.


## UC-101 · Frontera comuna de les API natives SIF (candidata PR #1187)

El control de host del checkout no és suficient per a les API natives.
Sense modificar serveis, permisos o lògica fiscal, la candidata UC-101
afegeix la comprovació comuna a config/load-runtime-secrets.php, punt de
càrrega de config/sif.php. Els endpoints que carreguen aquest contracte
passen per la comprovació abans d'obrir PDO, iniciar sessions del panell,
desar callbacks o executar ordres. Es manté el control d'autenticació/rol/HMAC
de cada endpoint i la validació separada de la signatura Redsys.

- El guard es calcula **després** de llegir el fitxer privat de l'entorn,
  perquè SIF_ENV pot provenir de runtime-secrets.ini en comptes del procés.
- També s'executa si no existeix fitxer privat, de manera que no s'eludeix
  per omissió. SIF_ENV absent/desconegut o HTTP_HOST incompatible: **421**,
  sense redirect, cookies ni reflectir les capçaleres de la petició.
- En CLI i phpdbg no hi ha HTTP_HOST i el guard no s'executa. Els preflights,
  migracions i workers CLI segueixen la seva política d'entorn/credencials.
- La càrrega d'un fitxer privat invàlid o no llegible encara pot fallar abans
  del guard, però no permet cap escriptura; aquesta classe d'error segueix
  bloquejant l'operació.
- Els endpoints que rebutgen el mètode HTTP o validen una sol·licitud
  malformada **abans** de carregar config/sif.php poden retornar 4xx
  específic en lloc de 421; cap operació de negoci pot ometre el gate quan
  es carrega la configuració.
- api/dev-course-preflight.php és una excepció documental: té el seu
  propi guard DEV/host/token abans d'entrar al preflight; no és una API
  de negoci genèrica.

El resultat és una barrera **en el procés PHP**, no una certificació que els
vhosts, TLS, proxy de confiança, SNI, DocumentRoot o les claus de cada servidor
real siguin correctes. Només l'evidència del hosting i les proves d'entorn
permeten continuar el procediment d'activació. No habilitar flags, canviar
secrets ni pujar codi en aquesta auditoria.

Proves de regressió: sif/tests/uc101_native_api_host_http_no_db.cjs, més el
runner existent de checkout, i el dossier documentacio/04-casos-us/UC-101/.


### UC-101 · Bloqueig físic del fitxer de secrets (candidat, no desplegat)

A més de les regles d'ubicació privada anteriors, `config/load-runtime-secrets.php`
ara comprova amb `realpath()` **abans de parse_ini_file** que el fitxer INI
existent i la seva ruta resolta no siguin `public/` ni cap descendent de
`public/`. També rebutja un enllaç simbòlic situat fora de `public/` si
apunta realment a un fitxer de dins. El codi falla amb l'error fix
`SIF_RUNTIME_SECRETS_LOCATION_UNSAFE`, sense posar ni imprimir valors privats
en aquesta excepció. Un INI fora de `public/` (inclòs un alias que hi resolgui)
continua permès. Si el fitxer no existeix, es manté el comportament de
local/TEST sense secrets, amb el gate HTTP d'host sempre aplicat.

La comprovació assumeix que el DocumentRoot previst és el directori `public/`
del mateix arbre SIF; **no valida el DocumentRoot efectiu d'Apache o d'un
reverse proxy del hosting**. Per tant, l'acceptació real de PAY requereix
encara inspeccionar la configuració del servidor, fer peticions HTTP negatives,
confirmar permisos de fitxers i efectuar el preflight específic d'entorn.

Regressió executable: `node sif/tests/uc101_private_secrets_boundary_no_db.cjs`.
Test Apache TLS sintètic optatiu (requereix Apache i mod_php disponibles,
genera certificat temporal, no canvia serveis ni secrets):
`python3 sif/tests/uc101_apache_tls_local.py`.
Test PHP HTTP amb els controladors d'emissió i callback reals copiats a una
carpeta temporal i SIF fictici sense BD:
`python3 sif/tests/uc101_native_issue_callback_local.py`.

Evidència i límits: `documentacio/05-proves-i-evidencies/UC-101/2026-10-20-uc101-runtime-secrets-and-apache-local.json`.
Les proves del repositori i del servidor real són gates separats; no s'ha
autoritzat FTP, desplegament, canvi de credencials, migracions ni flags.


## UC-101 · Errors segurs de càrrega de secrets i preflight CLI (20/10/2026)

**Candidata #1187, encara NO integrada ni desplegada.** Un INI existent
s'obre pel seu path físic real validat (realpath) i es comprova que queda
fora de public/. No es torna a obrir pel nom del symlink després de validar-lo.
Els warnings del parser INI no s'envien a stdout/stderr: un fitxer invàlid
provoca un error controlat, mai la publicació de dades privades.

El preflight php sif/scripts/preflight-pay-domain.php captura errors de
càrrega abans de revisar la release i emet **JSON fail-closed**, ok=false,
production_authorized=false, checks.runtime_secrets_loadable=false,
codi d'eixida 1 i un configuration_error_code sense rutes ni secrets:

| Codi | Causa i recuperació privada |
|---|---|
| SIF_RUNTIME_SECRETS_LOCATION_UNSAFE | Fitxer/symlink resol dins public/; traslladar-lo fora de l'arrel HTTP |
| SIF_RUNTIME_SECRETS_AMBIGUOUS | Dos emplaçaments privats candidats; deixar-ne només un o configurar explícitament el path |
| SIF_RUNTIME_SECRETS_UNREADABLE | El runtime no pot llegir l'INI; corregir els permisos del compte PHP |
| SIF_RUNTIME_SECRETS_INVALID | INI malformat; reparar-lo privadament, sense publicar el contingut |
| SIF_RUNTIME_SECRETS_LOAD_FAILED | Fallada desconeguda; revisar logs protegits amb personal autoritzat |

**Compatibilitat:** un INI inexistent es permet encara per a fixtures
locals/TEST i el preflight retorna el NO-GO dels controls ordinaris;
no és una autorització per a DEV/PRE/PROD amb credencials absents.
Workers CLI i API HTTP mantenen els seus controls independents. No es
modifica cap secret real, base de dades, bandera ni migració.

Proves locals sense MySQL ni HTTP extern:
sif/tests/uc101_preflight_config_errors_no_db.py (43 PASS, fixtures
descartables), sif/tests/run-uc101-pay-domain-preflight-no-db.php
(138 PASS, runtime deliberadament incomplet). Cal repetir-les en un
runner CI amb passos efectivament registrats abans d'integrar.
