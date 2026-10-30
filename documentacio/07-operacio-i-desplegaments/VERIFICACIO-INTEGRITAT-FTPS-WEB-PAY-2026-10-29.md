# WEB-DEV / PAY-DEV-SIF — paquet FTPS reproduïble i gates de release (29/10/2026)

**Punt de partida auditat:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. PR #1404 **MERGED** (19 dependències UC028/007), no repetides. Correccions en PR #1409 **DRAFT**. Cap desplegament, DDL, Redsys, SMTP, AEAT, flags o workers executats.

## Abast: només compra WEB→PAY/SIF

CURS, PACK i GRUP amb matrícula, preu/descompte, IDPAG, consentiment fiscal, intent Redsys, callback SIF, cua, factura, hash, PDF/QR, AEAT TEST preparat i projecció/recuperació. **No és una acceptació funcional**: s'han de contrastar els esquemes, permisos, quotes i flags reals de DEV. Intranet queda fora. Els canvis UC090 de postpagament tenen un perímetre diferent i no entren automàticament.

## Inventari contrastat de Git

- Arbre WEB: **1.369 fitxers Git**, sense symlinks; fonts declarades WEB presents.
- Arbre SIF: **3.315 fitxers Git**, sense symlinks; fonts declarades PAY presents.
- Manifest PAY base 1.337; ampliacions UC091 i UC053 composades amb deduplicació; manifest WEB 141 + 756 de runtime després de sis dependències afegides.
- Composició estàtica prevista: **888 fitxers WEB** i **2.254 fitxers PAY** (3.143 destinacions de codi inclosa la plantilla de configuració); 0 col·lisions, 0 fonts absents, 0 dependències PAY/WEB declarades pendents, 0 lectors privats de retorn GRUP promocionats públicament.
- No és un recompte de fitxers copiats: només una simulació d'inventaris sobre SHA de Git.
- Sis fonts WEB incorporades al manifest: els quatre AJAX de formulari GRUP (`mostrar_pagina_descompte_grup.php`, `mosrar_cursos_descompte_grup.php`, `mostrar_formulari_dades_contacte.php`, `mostrar_formulari_inscripcions_grup.php`), `css1619773569/descompte-grup.min.css` i `regal/dompdf/vendor/dompdf/php-font-lib/src/FontLib/Table/Type/prep.php`.
- Les 166 fonts crítiques UC090 presents a main però no aprovades per aquesta release es classifiquen i comproven amb **SHA Git blob individual**: 118 serveis, 22 API, 26 SQL. `sif/config/pay-release-isolated-uc090.json` és un **denylist exacte i versionat**, no un patró comodí; noves dependències no inventariades fan fallar el builder. No s'envia cap fitxer d'aquesta llista al PAY-DEV.
- Migracions: **119 SQL SIF versionats** en carpeta privada PAY i **26 SQL WEB** en `offline-migrations/web` de revisió local, mai al DocumentRoot. Els **26 SQL UC090** continuen al repo i fora del paquet; el catàleg de lectura els mostra com `UC090_ISOLATED_NOT_PART_OF_PAY_RELEASE`. No s'ha aplicat res al hosting.

## Seguretat dels callbacks DEV

WEB-DEV i el dispatcher PAY-DEV retornen **503 sense ACK** davant els callbacks V1 `realitzaPagamentAutomatic.php` i `realitzaPagamentRegalAutomatic.php`, que encara contenen escriptures legacy. Això no afecta `/api/redsys/callback.php` canònic, els hosts de producció ni les bústies de revisió històrica de GRUP i TALLER. És obligatori inventariar i reconciliar intents V1 realment pendents abans de qualsevol activació: el 503 evita falses confirmacions, no constitueix custòdia de notificacions. En DEV, Redsys TEST ha d'apuntar al receptor SIF canònic, no als V1.

La ruta amigable GRUP `/descompte-curs-grup/...` conserva el rewriter a `pagina_descompte_grup.php`; l'accés directe al PHP es bloqueja amb `THE_REQUEST`. El registre històric de 5 rutes pendents del 12/10 es conserva, però el gate de release reconeix **4 pendents sense codi + 1 GRUP integrat UC118/091 sense E2E/activació**. No s'obren rutes antigues.

**Pendent de revisar abans d'activar:** els quatre AJAX GRUP existents poden transmetre dades de contacte en GET i manipulen estat de sessió. Promoure la dependència perquè el formulari no quedi trencat **no certifica la seva privadesa, CSRF ni semàntica de recuperació**. Cal validació específica del front acadèmic abans de proves amb dades reals.

## Comprovacions locals exigides, mai amb consola al hosting

Amb un checkout **net** del commit de la PR i Node, PHP CLI i Python 3 disponibles en una màquina de desenvolupament:

```bash
node sif/tests/uc090-release-isolation-no-db.cjs
node sif/tests/release-runtime-inventory-no-db.cjs
node scripts/audit-web-pay-sif-migration-catalog.cjs --full --web-pay-only
node web/tools/prepare-full-web-staging-audit.cjs
node web/tests/web_full_release_route_plan_test.cjs
node web/tests/pay_domain_release_safety_test.cjs
node sif/tests/verify-web-pay-ftp-bundle-no-db.cjs

node sif/scripts/build-web-pay-ftp.cjs .codex-temp/web-pay-ftp-20261029
node sif/scripts/verify-web-pay-ftp-bundle.cjs .codex-temp/web-pay-ftp-20261029
python3 sif/scripts/create-web-pay-ftp-zip.py .codex-temp/web-pay-ftp-20261029 /tmp/web-pay-dev-20261029.zip
```

El builder obliga els inspectors PHP de checkout i SIF, el gate WEB i els hashes dels SQL. El verificador revisa hashes de **tots** els fitxers (també inventaris i exemples), absències, fitxers inesperats, symlinks, destinacions, fonts, secret leaks i inspectors. El ZIP és ordenat, amb temps fix i permisos constants; l'script el reobre, verifica CRC i SHA-256 i crea `.zip.sha256`. El directori de sortida ha de ser nou; no es sobreescriu cap ZIP existent. Verificar també la còpia del ZIP extreta en un altre directori.

**Encara NO s'ha executat la construcció sobre el repo real, ni s'ha generat el ZIP real.** Les 10 fixtures sintètiques d'integritat s'han executat en un entorn de prova aïllat; la parse V8 de les fonts JS s'ha comprovat separadament. Aquests controls no certifiquen el servidor PHP, MySQL ni les transaccions.

## Continuació: ZIP independent i pla de transferència per fitxer (29/10/2026)

El generador incorpora ara un **segon control independent del ZIP** amb
`sif/scripts/verify-web-pay-ftp-zip.py`. Comprova el `.zip.sha256`, tots els
SHA-256 descomprimits, el mapa font→destí, els indicadors de no-activació, rutes
segures, membres únics i ordenats, permisos regulars i timestamp determinista.
El generador esborra el ZIP i checksum finals si el control falla, per evitar
que un fitxer parcial sembli transferible. Els hashes **no són una signatura
criptogràfica de procedència**; és imprescindible partir del commit Git revisat.

**Verificació posterior a crear el ZIP (ordinador de desenvolupament, mai hosting):**

```bash
node sif/tests/prepare-web-pay-ftp-transfer-plan-no-db.cjs
python3 sif/tests/verify-web-pay-ftp-zip-no-db.py
python3 sif/scripts/verify-web-pay-ftp-zip.py /tmp/web-pay-dev-20261029.zip
python3 sif/scripts/verify-web-pay-ftp-zip.py /tmp/web-pay-dev-20261029.zip --extract-to /tmp/web-pay-dev-verified-20261029
```

L'extracció opcional exigeix un directori **nou**, reexecuta el verificador Node
del paquet extret i no deixa una extracció parcial si falla. No traslladar
aquesta extracció al servidor ni executar-hi Node/PHP CLI, ja que Comvive
només ofereix FTPS en aquest flux.

El builder genera automàticament `inventory/transfer-plan.json` a partir
dels fitxers realment copiats i llurs SHA-256. Separa WEB i PAY, documenta
rutes relatives, mida, tipus, còpia de seguretat prèvia i comparació després
de copiar. Inclou els sis fitxers privats generats (cinc `.htaccess` i el
`release-manifest.json`) i **no inclou** els inventaris, exemples de
configuració, SQL WEB offline, claus ni altres dades privades preexistents.
No és un client FTP ni autoritza cap transferència; `uploadAuthorized=false`
per fitxer, `deploymentAuthorized=false` global i
`web.documentRootPhysicallyConfirmed=false` fins a obtenir evidència
de la configuració del hosting. `private/documents`, certificats, logs i
`runtime-secrets.ini` preexistents s'han de preservar sense sync destructiu.

**Proves efectuades localment en fixtures aïllades:** 9 verificacions de
capçalera/estructura/hash del ZIP, i 5 del pla de còpia. La prova d'extracció
amb el verificador Node real i la construcció amb el checkout complet són
encara **PENDENTS**; no s'ha fet FTPS real ni s'han executat PHP, MySQL,
Redsys, SMTP o AEAT contra DEV. La publicació d'aquests scripts a la PR
no equival a `main` integrat.

## Continuació d'implementació: destination policy, ZIP i atomicitat (29/10/2026)

La branca **PR #1409** incorpora ara:
- `sif/scripts/lib/ftps-transfer-plan-policy.cjs`, invocat pel verificador
  `verify-web-pay-ftp-bundle.cjs`, per vincular cadascuna de les rutes
  `relativePathUnderHostStagingRoot` al seu destí exacte de WEB/PAY,
  SHA-256, mida, tipus, rol, origen i flags `uploadAuthorized=false`.
  Exigeix els **sis fitxers privats generats** i el contingut literal
  `Require all denied` a les cinc regles Apache.
- `verify-web-pay-ftp-zip.py` revalida per separat aquest contracte del
  fitxer `inventory/transfer-plan.json` **fins i tot sense extracció**.
  Una ruta FTPS alterada no es legitima refent `bundle-integrity.json`
  i el sidecar `.zip.sha256`.
- `build-web-pay-ftp.cjs` no crea el lliurable definitiu des del primer
  pas: utilitza un directori germà aleatori `.building-...`, executa
  inspectors/verificadors i només el publica per `rename` si tot
  ha funcionat. En un error esborra exclusivament el seu propi
  temporal. No sobreescriu un directori final existent.
- `sif/tests/ftps-transfer-plan-policy-no-db.cjs`,
  `sif/tests/build-web-pay-ftp-atomic-no-db.cjs`, i ampliació dels tests
  `verify-web-pay-ftp-bundle-no-db.cjs` i
  `verify-web-pay-ftp-zip-no-db.py` amb mutacions de rutes, permisos
  privats i inventaris resegelats.

**Comprovacions locals efectivament executades en aquesta continuació:**

- `ftps-transfer-plan-policy-no-db.cjs`: **14/14 PASS** sobre fixtures
  de Node, incloent rutes, roles, bytes, `.htaccess`, permisos i secrets.
- `prepare-web-pay-ftp-transfer-plan-no-db.cjs`: **5/5 PASS**
  sobre fixtures sintètiques.
- Validació ZIP local sobre una fixture creada amb el generador del pla:
  **ZIP coherent ACCEPTAT; ZIP amb ruta modificada i SHA refets REBUTJAT**.
  Això executa la lògica del verificador Python en una còpia local de prova,
  no és un paquet produït des del checkout Git complet de la PR.
- Sintaxi JavaScript del builder i verificadors publicats:
  comprovada per parse V8 en la branca.
- **PENDENT EXECUTAR sobre checkout real:** els tests Python nous complets,
  el test Node integrat del bundle, l'opció heavy d'atomicitat, els inspectors
  PHP reals i la construcció/ZIP final de totes les fonts.

En un **checkout íntegre i net de la PR**, aquestes ordres són locals,
sense cap connexió als servidors DEV:

```bash
node sif/tests/ftps-transfer-plan-policy-no-db.cjs
node sif/tests/verify-web-pay-ftp-bundle-no-db.cjs
node sif/tests/build-web-pay-ftp-atomic-no-db.cjs
python3 sif/tests/verify-web-pay-ftp-zip-no-db.py
# Opcional: exercita la neteja de la construcció completa amb PHP no disponible
RUN_FTP_BUILDER_FAILURE_CLEANUP_TEST=1 node sif/tests/build-web-pay-ftp-atomic-no-db.cjs
```

La manca de connexió des de l'entorn de proves a aquest GitHub privat impedeix
executar aquí el builder amb els ~3.000 fitxers de la release real.
El **NO-GO** de desplegament es manté independentment del resultat de les
fixtures. No s'ha executat FTP/FTPS, cap migració, MySQL, Redsys,
facturació, SMTP ni AEAT. El DocumentRoot físic de WEB-DEV segueix
pendent de confirmar.

## Comandament únic per construir el lliurable local (implementat, encara no executat amb checkout complet)

S'ha afegit `sif/scripts/package-web-pay-ftps-dev.cjs`. És el punt d'entrada
de preparació **offline** per un equip amb checkout íntegre i net del commit
revisat. Exigeix Node, PHP CLI 8.2+ i Python 3; cap terminal al hosting.

```bash
git status --short
git rev-parse HEAD
node sif/scripts/package-web-pay-ftps-dev.cjs \
  --output=/tmp/prisma-web-pay-dev-revisat \
  --expect-source-commit=<SHA-EXACTE-PR-REVISADA> \
  --double-build
```

Substituir `<SHA-EXACTE-PR-REVISADA>` pel commit comprovat contra GitHub, **no**
per una branca mutable ni per `main` assumit. `--double-build` és opcional,
però recomanat: reconstrueix el paquet i compara el SHA-256 dels dos ZIPs.
Un directori existent, un checkout modificat, un SHA diferent o una prova fallida
fan avortar el procediment. La sortida definitiva només es publica després de
tots els controls, amb un nom de directori **nou**.

El resultat local és una única carpeta que conté:
- `bundle/`: fitxers físics WEB/PAY, inventaris i exemples separats.
- `web-pay-dev.zip` i `web-pay-dev.zip.sha256`: arxiu determinista verificat.
- `build-evidence.json`: commit, hash, tests executats, recompte i NO-GO.

El procediment executa gates de rutes/manifest/UC090, auditoria SQL de només
lectura, tests sintètics del transfer plan, verificació del ZIP i inspectors PHP.
El generador també invoca el nou `inspect-staged-php-syntax.php` per parsejar
**tots els PHP copiats** de WEB i PAY (incloent dependències) sense carregar-ne
cap ni fer cap connexió; desa `php-syntax-report.json` al paquet i els
verificadors Node/Python exigeixen `php_syntax_complete=true`.

Els informes només signifiquen **validació local de codi i artefactes**.
`deploymentAuthorized=false` i `readyToActivate=false` sempre;
l'FTP, els secrets efectius, les BD, les dades, Redsys, SMTP, AEAT i els
workers no s'activen mai amb aquest comandament. El ZIP verificat és
**candidat a revisió**, no un permís de transferència ni un `GO` funcional.

En les proves locals d'aquesta continuació s'han executat **4/4 casos del nou
inspector PHP**, 14/14 del policy FTPS, 5/5 del generador del pla i cinc casos
de ZIP sintètic coherents/adulterats. Encara són **PENDENTS** els tests complets
dels últims commits de la PR amb un checkout íntegre, la construcció real
d'aquesta carpeta, el test de doble construcció i les proves E2E. No es diu
que s'hagi creat el ZIP complet ni que el servidor estigui preparat.

## Procedència Git i orquestració sintètica (continuació 29/10/2026)

El `sourceCommit` i un `git status` net **no són, per si sols, suficients**
per demostrar que els bytes desplegables provenen del commit: un fitxer
ignorat, local o substituït pot quedar fora de la detecció habitual.

El nou `sif/scripts/lib/pinned-git-sources.cjs` llegeix **una sola vegada**
l'arbre de `HEAD` amb `git ls-tree -r -z`, valida fitxers regulars i
compara el hash d'objecte Git de **cada fitxer** amb els bytes que es copien.
`build-pay-dev-overlay.cjs` comprova així tot WEB/PAY i la guia de release;
`build-web-pay-ftp.cjs` aplica el mateix control als exemples, dependències
documentals i altres fonts de suport abans d'incloure-les. Una alteració fa
fallar el build; no s'inventa cap origen canònic. El SHA-256 del paquet continua
sent el control d'integritat de l'artefacte i és diferent de l'ID d'objecte Git.

Prova executable: `node sif/tests/pinned-git-sources-no-db.cjs`, amb
**7/7 PASS** en una fixture Git local (fitxer vàlid, bytes manipulats,
tracked modificat, fitxer ignorat, ruta insegura, entrada no binària i
symlink). No connecta al repositori remot ni al servidor DEV.

També s'ha afegit `sif/tests/package-web-pay-ftps-dev-orchestrator-no-db.cjs`.
Es crea un petit repositori Git local **sintètic**, amb fonts/builder/ZIP falsos
clarament identificats. **5/5 PASS local**: publicació d'una release sintètica
amb doble ZIP, desacord de hashes en la segona construcció amb neteja,
preservació d'una sortida preexistent, SHA incorrecte i checkout modificat.
Aquest test **només acredita l'orquestració**, mai el contingut real WEB/PAY.
Es manté el bloqueig de construir el paquet complet fins a disposar d'un
checkout privat íntegre i net de la PR.

```bash
node sif/tests/pinned-git-sources-no-db.cjs
node sif/tests/package-web-pay-ftps-dev-orchestrator-no-db.cjs
```

Ni aquestes fixtures ni els verificadors de ZIP signifiquen que es pugui
desplegar, migrar o activar una operació. El DocumentRoot de WEB-DEV encara
s'ha de contrastar físicament abans de qualsevol còpia FTPS.

## Reconciliació final del gate local sobre Windows (29/10/2026)

La suite `web/tests/pay_domain_release_safety_test.cjs` original construïa
fonts sintètiques **sense repositori Git**, però el builder ara comprova
correctament cada blob contra `HEAD`. Sense adaptar aquesta suite, les
regressions positives fallaven abans de provar la seguretat de la release.
S'ha corregit la fixture per versionar i commitar explícitament les fonts
sintètiques i incloure `pinned-git-sources.cjs`, sense cap excepció al
control del runtime real. Els casos de symlinks de fixture que necessiten
privilegis de Windows queden etiquetats `skipped` en aquest sistema, mai
falsament reportats com executats; als sistemes POSIX continuen actius.
La suite **encara ha de passar sobre el checkout complet** abans de certificar
el paquet real.

El kit extern de construcció fixa el SHA de la PR i força una clonació
`core.autocrlf=false`, `core.eol=lf` i `core.longpaths=true`: els
bytes de la còpia de treball han de coincidir amb els blobs de Git també
a Windows. No relaxar l'auditoria de procedència per compensar CRLF.
Aquesta configuració de clonació s'inclou en el kit autònom de generació,
no s'ha executat sobre el hosting.

**Evidència aïllada:** s'ha executat satisfactòriament un bootstrap complet
sobre un repositori Git local sintètic (clonació sparse, SHA exacte,
execució d'un builder de fixture, comprovació de ZIP i guardes de
no-sobreescriptura) amb cinc controls; **no és una construcció del codi
canònic**, no és ni serà el paquet de desplegament WEB/PAY.

## Mapa Comvive/FTPS

| Origen del paquet | Destí físic | Política |
|---|---|---|
| `web-dev/htdocs/*` | **PENDENT** de confirmar DocumentRoot real de `web-dev.prisma.cat` | No inventar ruta ni transferir fins a confirmar-la |
| `pay-dev/htdocs/public/*` | `/furanet/sites/pay-dev.prisma.cat/web/htdocs/public/*` | Només `public/` és DocumentRoot |
| `pay-dev/htdocs/{src,config,database,scripts,vendor,resources}/*` | Carpetes germanes de `public` dins `/furanet/sites/pay-dev.prisma.cat/web/htdocs/` | Codi privat/migracions; no servir per HTTP |
| `pay-dev/htdocs/private/checkout-release/*` | Mateixa ruta relativa PAY | Checkout WEB de PAY; establir `SIF_PAY_WEB_ROOT` absolut |
| `pay-dev/htdocs/private/{config,certificates,documents,logs,aeat-evidence}` | Mateixa ruta relativa PAY | Preservar secrets, fitxers, evidències i permisos actuals |
| `offline-migrations/web/*` | Ordinador local/DBA, **NO al DocumentRoot** | SQL pendents de revisió, sense importar |
| `configuration/*`, `inventory/*`, `*.json`, `*.md` de l'arrel | Ordinador local d'operació | No copiar a WEB/PAY public |

No crear `htdocs/sif/` ni `public/public/`. FTPS en mode segur, inclosos els `.htaccess`. Registrar backup i hashes dels originals, preservar fitxers privats no gestionats pel paquet, no fer sync que esborri fitxers remots, no esborrar documents fiscals ni logs. Els exemples ara es diuen `runtime-secrets.example.ini` i `php-process.environment.example.txt`: **no són fitxers operatius, ni han d'escriure per damunt de credencials reals**.

## Configuració física encara pendent

- PHP handler, extensions mysqli/PDO MySQL, OpenSSL, mbstring, xml/dom, gd, zip, Dompdf, QR, PHPMailer i rutes de vendor reals.
- `WEB_DB_*` aplicades als processos WEB **i PAY**; `SIF_DB_*` només al loader privat PAY; `SIF_LEGACY_DB_*` apuntant a `web_dev`; comprovar `DATABASE()`, `CURRENT_USER()` i permisos via phpMyAdmin només lectura, mai cap base PROD.
- `SIF_PAY_WEB_ROOT`, sessió/cookies, CSRF, HMAC, base URLs i callbacks Redsys TEST a `https://pay-dev.prisma.cat/api/redsys/callback.php`. Verificar ingress, retorna/consulta i idempotència sense executar càrrecs.
- Certificat AEAT TEST i custòdia fora de `public`, sense enviar a AEAT fins a autorització; PDF/QR i permisos físics de `private/documents`.
- Directoris i drets de logs/evidències; planificador privat Redsys, projecció/reintents i AEAT TEST amb control de flags; **no crear endpoint públic que executi workers**.
- Migracions/ledger SIF amb hashes i esquema WEB real; cap DDL aplicat, cap pressupòsit que DEV és buit.
- Redsys/SMTP/sandbox i destinataris de proves; flags OFF fins a fase d'acceptació; compra sintètica CURS/PACK/GRUP íntegra/fraccionada, descompte i recuperació postcommit sota autorització separada.

## Restauració davant pujada parcial

Congelar modificacions i mantenir flags OFF; restaurar còpia dels fitxers reemplaçats conservant secrets/logs/documents, comparar SHA i confirmar què queda a cada host; revisar HTTP de només lectura, referències WEB→PAY i l'últim estat de les cues, **sense reemetre factures ni repetir intents de càrrec**. Les migracions MySQL són una fase posterior amb backup i procediment de restauració propi, no part del rollback de fitxers.

## Estats

| Control | Estat |
| --- | --- |
| Auditoria d'inventari Git / composició de destins | **ESTÀTICA COMPLETADA** per l'SHA indicat |
| Correccions de builders / manifests / seguretat DEV | **PUBLICADES EN PR DRAFT**, sense merge |
| Proves de parse JS i fixtures sintètiques | **PARCIALMENT EXECUTADES** |
| PHP, builder íntegre, MySQL, Apache i E2E reals | **PENDENTS** |
| Paquet FTP WEB+PAY físic i ZIP reproduïble | **NO GENERATS** |
| Preparat per transferir | **NO**, fins a gates locals i DocumentRoot WEB |
| Desplegat, DDL, flags, Redsys, SMTP, AEAT | **NO** |

## Continuació 29/10 — verificació de cobertura PHP exacta contra fitxers físics

- El verificador Node del bundle recompte **tots** els `.php` reals sota
  `web-dev/htdocs` i `pay-dev/htdocs`, incloses dependències privades PAY.
  Exigeix coincidència exacta per host amb `php-syntax-report.json`.
- El verificador Python de ZIP efectua la comprovació de forma independent,
  comparant el recompte dels membres amb l'informe empaquetat (i rebutjant
  `checked_php` no enter). Fer SHA-256 nous de tots els fitxers **no**
  converteix un informe PHP de cobertura fals en una prova.
- Regressions de fixture afegides en Node i Python: un informe que declara
  2 PHP WEB + 2 PHP PAY, quan els fitxers reals són 1 + 1, s'ha de rebutjar
  encara que l'inventari d'integritat i el checksum ZIP siguin coherents.
- **Abast de prova:** aquestes suites verifiquen el contracte sobre dades
  sintètiques; no substitueixen el parse PHP sobre el checkout real, la
  construcció íntegra del ZIP o l'acceptació de WEB/PAY al hosting.
- **Sense autorització de desplegament:** PR DRAFT / NO-GO; no FTP, DDL,
  Redsys, càrrec, factura, SMTP, AEAT o flags.


## Addenda de vigència — la UC-090 passa a inclosa (30/10/2026)

La política d'exclusió de 166 fonts descrita a l'històric d'aquest document correspon a la candidata antiga **#1409**. És **SUPERADA PER** `DEC-REL-UC090-CODI-INCLOS-2026-10-30-01` per a la candidata de tres paquets **#1426**. En aquesta darrera, les 166 fonts UC-090 passen al manifest PAY i són verificades amb pins SHA. La presència de 26 migracions SQL en ruta privada no autoritza aplicar-les. El nou gate de privadesa GRUP impedeix preparar una release si es conserva PII via GET. Consulteu la [guia conjunta actualitzada](PAQUETS-MIGRACIO-CODI-TRES-CANALS-2026-10-29.md). Aquest afegit no canvia els resultats de proves històrics ni certifica els ZIP reals.
