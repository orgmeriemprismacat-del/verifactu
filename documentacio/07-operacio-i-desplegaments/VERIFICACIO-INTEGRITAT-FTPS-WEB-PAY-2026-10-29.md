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
