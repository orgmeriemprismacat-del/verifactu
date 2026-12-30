# Configuració SIF

> **UC-1764 · estat 16/11/2026:** implementació integrada al repositori via #1768/#1777/#1781/#1782; **flag de runtime i secrets no verificats a PAY-DEV**. Només `SIF_ENV=development` amb opció activa; mai assumir que `main` activa OTP. [Diagnòstic read-only de schema](../database/diagnostics/2026_11_16_uc1764_payment_access_schema_readonly.sql) i [runbook DEV](../../documentacio/07-operacio-i-desplegaments/PAY-ACCESS-OTP-DEV-2026-11-14.md). L'ampliació d'auditoria en aquesta PR no canvia SMTP, import ni cobrament.


## UC-1764 · Accés al pagament CURS amb codi temporal (DEV candidat 14/11/2026)

**Configuració proposada, no activada a `main`:** [fitxa funcional](../../documentacio/04-casos-us/UC-1764/README.md), [contracte API](../../documentacio/03-contractes-i-integracions/PAY-ACCESS-OTP-CONTRACTE-2026-11-14.md), [runbook](../../documentacio/07-operacio-i-desplegaments/PAY-ACCESS-OTP-DEV-2026-11-14.md). La branca `feat/payment-access-otp-uc1764-20261114` fa `assertEnabled()` només amb **`SIF_ENV=development`** i **`SIF_PAYMENT_ACCESS_OTP_ENABLED=1`**; tots els altres entorns estan restringits pel mateix codi. Inicialment deixar flag **0** fins a comprovar físicament DDL, secrets, SMTP QA, mirrored checkout i E2E.

| Variable | Contracte de la branca candidata |
| --- | --- |
| `SIF_PAYMENT_ACCESS_OTP_ENABLED` | 0 per defecte; 1 només amb GO DEV i circuit CURS canònic |
| `SIF_PAYMENT_ACCESS_OTP_SECRET` | Secret independent de mínim 32 caràcters, privat, per HMAC del codi; mai al repositori |
| `UC014_COURSE_CHECKOUT_HMAC_SECRET` | HMAC existent que firma el token CURS `v1.*`; preservar i no confondre amb secret OTP |
| `SIF_DEV_SMTP_TEST_RECIPIENT` | Bústia QA necessària per als fluxos DEV que segueixen el gate general SIF (inclòs el candidat UC-1764); cap destinatari real. **Excepció acotada:** els avisos interns AEAT en DEV utilitzen `WEB_DEV_SMTP_MODE=redirect` i `WEB_DEV_SMTP_TEST_RECIPIENT`, segons [DEC-AEAT-INCIDENT-WEB-QA-2026-11-16-01](../../00-control/01-governanca/DEC-AEAT-INCIDENT-WEB-QA-2026-11-16-01.md). |
| `SIF_ENV` | Només `development` admet l'opció candidata |
| `SIF_DB_DSN`, `SIF_LEGACY_DB_DSN` | SIF amb les 3 taules; WEB llegida amb permisos mínims |
| `SIF_REDSYS_COURSE_CUTOVER_ENABLED`, `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED` | Checkout CURS SIF canònic necessari per no fer bypass OTP |
| `SIF_PAYMENT_LINK_REVOCATION_ENABLED` | Quan 1, control de bloqueig `payment_link_source_block` també s'aplica a l'accés |
| `SIF_PAY_WEB_ROOT` | Ruta privada del checkout desplegat, amb manifest sincronitzat |
| `SIF_INTERNAL_API_*` | Credencials servidor-servidor existents per a `READ/SET/REVOKE` de contactes, amb rol específic |
 
**Correu:** perfil existent `WEB.params/autentificacioPagament` i `NotificationPhpMailerTransport`, enviament sota demanda, **sense** nou cron/worker ni `notification_outbox`. `RECIPIENT_EMAIL_SNAPSHOT` és la destinació prevista; `SMTP_DESTINATION_EMAIL` la destinació efectiva QA de DEV. El perfil de resguard de pagament existent **no** es duplica per OTP. **No es comprova Moodle ni NIF censal** per enviar un codi.

**Drift conegut:** revisar si la BD creada manualment conté `payment_access_challenge.SMTP_DESTINATION_EMAIL`. La migració candidata ha evolucionat; no reexecutar un SQL `CREATE TABLE IF NOT EXISTS` com si actualitzés columnes. Veure [diccionari](../../documentacio/05-bases-de-dades/PAYMENT-ACCESS-OTP-UC1764-2026-11-14.md).



## Rebut manual ordinari UC-002 → UC-047 → UC-058 (candidata #1331, OFF)

El connector **no** obre un endpoint nou de notificacions. Després del COMMIT del `register.php` HMAC canònic i d'una projecció WEB `PROJECTED`, el servei `Uc002OrdinaryManualReceiptPostcommitRuntime` pot reprendre el resum versionat UC-047 i la cua privada UC-058 **sense SMTP inline ni un segon cobrament**. A més dels pilots `SIF_UC002_ORDINARY_CORE_ENABLED` i `SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED`, exigeix simultàniament aquests flags independents, tots **OFF per defecte**:

- `SIF_UC002_ORDINARY_POSTCOMMIT_NOTICE_ENABLED=0` (nova connexió ordinària).
- `SIF_UC002_MANUAL_RECEIPT_NOTICE_ENABLED=0` (autorització existent del rebut manual).
- `SIF_UC002_AFTERCOMMIT_SUMMARY_ENABLED=0` (gate UC-047 exclusiu d'UC-002; no altera el gate UC-023).
- `SIF_UC047_WEB_WRITE_ENABLED=0` (writer WEB del resum versionat, credencial pròpia).

Els valors de les configuracions privades de cada entorn s'han de revisar separadament abans de qualsevol activació. La cua només confirma un missatge `PENDING`/reutilitzat: `SENT` pot denotar acceptació SMTP prèvia, **no** lliurament a la bústia. El transport manté opt-in SMTP separat i exclusivament DEV amb destinatari sink. Prohibida l'activació per navegador, fins i tot quan una PR es pugui fusionar. Dossier: [UC-058, rebut ordinari postcommit](../../documentacio/04-casos-us/UC-058/2026-10-26-uc002-ordinary-postcommit-outbox.md). **No PHP/MySQL/HTTP/SMTP executat (#1239), sense merge ni desplegament.**



> **Bases de dades (confirmació 10/10/2026):** [Bases de dades WEB/INTRANET/SIF confirmades](../../documentacio/05-bases-de-dades/CATALEG-DEV-TEST-PRE-2026-10-10.md). PAY = `sif_dev`/`sif_test`/`sif_pre`/`factures`; WEB = `web_dev`/`web_pre`/`gestio`; INTRANET = `intra_dev`/`intra_pre`/`intranet_prisma`. WEB i INTRANET **no tenen un esquema TEST independent confirmat**. Aquesta informació és de nomenclatura, no acredita el desplegament ni la configuració efectiva.

## Abast

Aquest README és el catàleg de configuració versionada del SIF. Les **variables i contractes** es documenten aquí, però els **valors secrets o específics d'entorn no es guarden al repositori**.

Per a WWW/PAY, `pay-web-routes.php` defineix les rutes exposades i
`pay-web-dependencies.php` les dependències mínimes comprovades pel preflight.
`pay-domain*.example.ini` i `apache-pay-vhost.example.conf` són plantilles de
referència, no configuracions activades. Apache i `httpd` designen el mateix
servidor web; el fitxer `.conf` no instal·la cap programa.
`pay-domain-deployment.json` enumera fonts per generar un paquet opcional DEV;
no es carrega durant les peticions HTTP.
Vegeu el [procediment PAY-DEV](../../documentacio/07-operacio-i-desplegaments/DESPLEGAMENT-PAY-DEV-2026-10-11.md).

Famílies que s'han de mantenir documentades a mesura que creix el projecte:

- connexions BD;
- HMAC i APIs internes;
- Redsys;
- AEAT/certificat;
- documents;
- rols i permisos;
- feature flags;
- cues/workers;
- integracions legacy;
- configuració específica de UC.

Una variable documentada no acredita que estigui configurada en preproducció o producció.

## Identitat fiscal: emissor versus productor del SIF

- `SIF_ISSUER_NIF` / `SIF_ISSUER_NAME`: obligat tributari que emet les factures, **Associació PrisMa (G17881988)**.
- Dades postals fiscals de l'emissor congelades en cada factura nova: `SIF_ISSUER_ADDRESS`, `SIF_ISSUER_POSTAL_CODE`, `SIF_ISSUER_CITY`, `SIF_ISSUER_PROVINCE` (opcional segons domicili), `SIF_ISSUER_COUNTRY`. Han d'estar informades a `private/config/runtime-secrets.ini` amb el domicili fiscal correcte i verificat, **mai amb un domicili inventat o dades del destinatari**. La capa de snapshot les copia en emetre la factura; en entorns qualificats PRE/PROD, la manca de carrer, codi postal, ciutat o país **bloqueja la mateixa emissió fiscal** (no només el PDF). El renderer PDF també les llegeix del snapshot immutable i falla tancat davant d'un document històric sense aquestes dades. El codi versionat no ha de contenir dades personals de contacte de la responsable.
- Els ALTA antics no inclouen necessàriament aquestes dades a `fiscal_snapshot.issuer`. **No modificar ni rehashar registres antics** per afegir-les. Cal política separada de custòdia/reproducció dels documents històrics; aquest canvi només garanteix les factures emeses després de la configuració.

- `SIF_AEAT_SYSTEM_PRODUCER_NIF` / `SIF_AEAT_SYSTEM_PRODUCER_NAME`: entitat productora del programa de facturació, **Associació PrisMa (G17881988)**, atès que el SIF es desenvolupa internament per a ús propi. La condició de productora i la subscripció de la declaració responsable corresponen a l'entitat, subjectes a confirmació formal abans de signar.
- La responsable tècnica del desenvolupament pot identificar-se a la documentació i al vistiplau tècnic, però **no s'ha d'introduir el seu NIF personal** en cap d'aquests camps només pel fet d'haver programat el sistema.
- La titularitat del certificat d'autenticació davant l'AEAT és una qüestió diferenciada de la identitat del productor. La declaració responsable segueix sent un **esborrany, NO SUSCRIURE** fins a completar els controls de conformitat i representació.

Aquesta correspondència està documentada a `documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md`. Si canvia l'entitat productora o l'emissor, cal revisar conjuntament configuració fiscal, XML i declaració responsable abans del desplegament.

## Entorns i càrrega de secrets

### UC-010 · lectura temporal de PAY-DEV sense CLI (03/11/2026)

El diagnòstic manual **no desplegable automàticament** de `sif/tools/uc010-dev-readiness.php` requereix la variable privada `SIF_UC010_DEV_EXPECTED_SERVER_UUID` (UUID de `SELECT @@server_uuid` verificat prèviament a la connexió MySQL `sif_dev`). Es llegeix del procés/INI privat amb el carregador de secrets canònic; no es desa al repositori, no s'utilitza com a credencial i **no** es deriva de l'host web o de l'usuari del navegador. La seva absència o discrepància impedeix el diagnòstic. No existeix un valor per defecte.

A més cal un token efímer aleatori de 32–256 caràcters a `htdocs/private/config/uc010-readiness.token`, creat només durant una prova manual autoritzada. L'eina es copia provisionalment a `htdocs/public/uc010-dev-readiness.php` i es retira, juntament amb el token, immediatament després. Continua obligatori `SIF_ENV=development`, `dbname=sif_dev` i `SIF_VERSION_ACTIVATION_ENABLED=0`. **No habilitar activació, migració, AEAT o pagaments** per executar el diagnòstic. [Guia i límits de la UC-010](../../documentacio/04-casos-us/UC-010/2026-11-03-paydev-readonly-check.md).


La topologia DEV/TEST/PRE/PROD, els dominis i el runbook de desplegament són a [ENVIRONMENTS.md](ENVIRONMENTS.md).

`sif.php` carrega centralment `load-runtime-secrets.php` abans de llegir qualsevol variable. Això fa que els endpoints HTTP, els scripts CLI i els workers puguin compartir el mateix fitxer privat `private/config/runtime-secrets.ini` quan el hosting no injecta variables globals.

Ordre de resolució del fitxer privat:

1. `SIF_RUNTIME_SECRETS_FILE`, si s'ha configurat externament;
2. `private/config/runtime-secrets.ini` relatiu a l'arrel desplegada.

L'absència del fitxer és tolerada per entorns locals/test; els fluxos sensibles continuen fallant tancats si els valors obligatoris no estan disponibles.


## Consulta interna de factures — UC-007

**Integració verificada · 28/10/2026:** #1395 fusionada a `94a80d08f6ea42491c2eeb2452df22e2c1f03a6f`. [DESENVOLUPAMENT COMPLET del recorregut intern DEV/TEST](../../documentacio/04-casos-us/UC-007/2026-10-28-integracio-main.md). **SUPERADA PARCIALMENT PER aquesta nota** la qualificació de candidata/main pendent del paràgraf següent, conservat com a fotografia de preparació. Les regles de configuració, flags OFF, placeholders i límits dels preflights romanen vigents; cap configuració efectiva, pin de release o activació autoritzat per aquest merge.

**Compleció del 28/10/2026, en candidata #1395:** [exemple acotat de configuració](environments/uc007-query.runtime.example.ini), amb flags OFF, pins/rols buits i claus actuals de consulta; no es carreguen ni activen els seus valors. Substitueix només les addicions UC007 dels exemples antics #219, sense editar els quatre exemples del front #995 ni inventar retenció de nonces. El [preflight Intranet](../../intranet/preflight-uc007-invoice-query.php) usa únicament variables del procés i gates canònics; el preflight SIF del primer lot continua separat. Cap dels dos aprova release, configuració d'HTTP, dades o desplegament. [Dossier, rutes i límits DEV/TEST/HISTORY](../../documentacio/04-casos-us/UC-007/2026-10-28-desenvolupament-complet.md). La certificació formal a main resta pendent d'integració autoritzada.

La consulta HTTP de factures és **fail-closed**. Sense aquestes variables no s'ha d'activar el pont de la intranet.

### SIF / pay.prisma.cat

- `SIF_INTERNAL_API_KEY_ID`: identificador de la clau HMAC.
- `SIF_INTERNAL_API_SECRET`: secret llarg aleatori compartit només entre els dos servidors PHP.
- `SIF_INTERNAL_API_MAX_SKEW`: desviació màxima de rellotge en segons; default 300.
- `SIF_INTERNAL_API_SIGNED_PATH`: path canònic que entra a la signatura; default `/api/factures/query.php`.
- `SIF_INTERNAL_DOCUMENT_SIGNED_PATH`: path canònic de la descàrrega; default `/api/documents/download.php`.
- `SIF_DOCUMENT_ROOT`: directori privat real dels documents; ha d'estar fora del webroot.
- `SIF_DOCUMENT_MAX_BYTES`: mida màxima servida; default 20 MiB.
- `SIF_INVOICE_FULL_READ_ROLES`: rols interns, separats per comes, amb projecció completa.
- `SIF_INVOICE_MINIMAL_READ_ROLES`: rols interns, separats per comes, amb projecció mínima.
- `SIF_INVOICE_QUERY_MAX_RESULTS`: màxim de resultats per cerca; default 50, límit absolut 100.

**No hi ha rols per defecte:** si les llistes són buides, la consulta queda denegada.

### Intranet

- `SIF_UC007_QUERY_ENABLED=1`: permet el pont UC-007, juntament amb els guards de canal, sessió, permisos i destí. Absent/0, el proxy `sifFactures.php` respon HTTP 200 amb `FEATURE_DISABLED` abans del context; això no habilita la pàgina canònica: `alumnes-factura.php` retorna 503 si no es compleixen `SIF_UC001_INVOICE_PAGE_ENABLED=1`, `SIF_UC007_QUERY_ENABLED=1`, pins i dependències de `Uc001InvoicePageCutoverGate`.
- `SIF_INTERNAL_API_URL`: URL server-to-server de `sif/public/api/factures/query.php`.
- `SIF_INTERNAL_API_KEY_ID`: mateix key id.
- `SIF_INTERNAL_API_SECRET`: mateix secret.
- `SIF_INTERNAL_API_SIGNED_PATH`: mateix path canònic.
- `SIF_UC080_DOCUMENT_ENABLED=1`: permet el proxy segur de descàrrega documental, amb els seus guards d'identitat i canal. Absent/0, `sifDocument.php` retorna 503 abans de carregar sessió o client; no recupera el PDF llegat.
- `SIF_INTERNAL_DOCUMENT_API_URL`: URL server-to-server de `sif/public/api/documents/download.php`.
- `SIF_INTERNAL_DOCUMENT_SIGNED_PATH`: mateix path canònic de document; default `/api/documents/download.php`.

El secret no s'envia al navegador. `ajax/alumnes/sifFactures.php` refresca la sessió des de BD, extreu actor/rol al servidor i `SifInternalApiClient` crea la signatura HMAC.

- `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1`: els callers vigents de `SifLegacyInvoiceMutationGuard` exigeixen protecció i consulta preparades. Un flag absent/OFF o una consulta no fiable produeix 503; cobertura SIF identificada produeix 409. OFF no autoritza un bypass, i aquest flag no restaura els mutadors ni generadors retirats amb 410.
- `INTRANET_ALLOWED_ORIGINS`: orígens permesos, separats per `;` o `,`, per a operacions llegades sensibles. Default actual: `https://intranet.prisma.cat`.

**Revalidació UC-007 · 28/10/2026, main `ebc252d5fbe687741405b14262c1feddb821b272`:** SUPERADES PER les regles anteriors les descripcions històriques «absent/0 … la pantalla conserva el fallback llegat» i del bloqueig legacy com a protecció optativa. Es conserva el seu antecedent al blob `12e1227ae8d36d538bf042053d8c198db122fafe`. Un marcador del proxy, els gates de la pàgina i el guard d'una mutació són fronteres diferents. [Recorregut, preflight optatiu i límits](../../documentacio/04-casos-us/UC-007/2026-10-28-auditoria-consolidacio.md). No s'ha canviat configuració efectiva, flag o pin.

## Rotació

Per rotar la clau sense exposar-la al repositori: actualitzar variables d'entorn als dos servidors dins la mateixa finestra de desplegament. No guardar secrets en PHP, Git, SQL de negoci, Trello ni documentació.


## Ordre recomanat d'activació

**Antecedent conservat; SUPERAT com a procediment suficient per la revalidació UC-007 del 28/10/2026:** els passos següents no inclouen tots els pins, guards ni autoritzacions vigents i no autoritzen activar res. La preparació/validació s'ha de separar de l'activació expressament aprovada; mantenir #444/#1376/#696 segons els seus ajornaments. El preflight nou només inventaria prerequisits i sempre informa `safe_to_deploy=false`.

1. Configurar secrets HMAC i rols al SIF, mantenint `SIF_UC007_QUERY_ENABLED=0` a la intranet.
2. Verificar connectivitat server-to-server i migració `internal_api_request` en preproducció.
3. Activar `SIF_UC007_QUERY_ENABLED=1` i validar consulta read-only.
4. Activar `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1` per evitar regeneració/edició llegada de factures SIF.
5. Configurar `SIF_DOCUMENT_ROOT` privat i, només quan els bytes/hash siguin correctes, activar `SIF_UC080_DOCUMENT_ENABLED=1`.
6. Mantenir secrets i paths físics fora del repositori i fora del navegador.


## PDF fiscal + QR VERI*FACTU + custòdia privada

El generador documental fiscal és server-side i treballa exclusivament a partir del snapshot fiscal immutable verificat abans de renderitzar.

### Decisió de directoris i URL pública (10/10/2026)

La responsable confirma que el runtime privat no és servible per HTTP: només `public/` exposa els endpoints. En PAY-DEV pla, `sif/` al repositori correspon a l'arrel FTP `htdocs/`: `sif/private/` → `htdocs/private/` i `sif/public/` → `htdocs/public/`. **No** crear `htdocs/sif/`, `htdocs/public/public/` ni sortir de l'arrel FTP. Els PDFs, secrets, certificats i evidències privades van a `private/`; els PDFs es lliuren només mitjançant endpoints autoritzats a `public/`, mai amb URL directa. El nom `/public` a una URL no és la prova del DocumentRoot; la matriu de desplegament de [ENVIRONMENTS.md](ENVIRONMENTS.md) ja documenta que PAY-DEV usa `htdocs/public` com a DocumentRoot físic. Verificar separadament TEST, PRE i PROD.

### Variables

- `SIF_DOCUMENT_ROOT`: directori privat dels PDFs/QR; **fora del document root web** i amb permisos del procés PHP/worker. En desplegaments FTP es pot informar com a ruta relativa a l'arrel del SIF; recomanat a PAY pla: `private/documents` (resolt com a germà de `public/` dins l'arrel FTP).
- `SIF_DOCUMENT_MAX_BYTES`: límit màxim de bytes per document; default 20 MiB.
- `SIF_DOCUMENT_GENERATOR_VERSION`: versió funcional del generador. Canviar-la quan canviï el layout o contracte documental.
- `SIF_VERIFACTU_QR_BASE_URL`: URL de coteig AEAT. Per defecte:
  - no producció: `https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR`;
  - producció: `https://www2.agenciatributaria.gob.es/wlpl/TIKE-CONT/ValidarQR`.
- `SIF_VERIFACTU_QR_SPEC_VERSION`: versió de l'especificació documentada; default `0.5.0`.
- `SIF_VERIFACTU_QR_SIZE_MM`: mida física del QR al PDF; default **35 mm**, i el renderer rebutja valors fora de **30–40 mm**.
- `SIF_QR_ENCODER`: `php|cli|auto`; default **`php`**. El mode `php` usa el generador inclòs a `sif/vendor/phpqrcode` i no necessita cap binari del servidor.
- `SIF_QR_PHP_LIBRARY`: override opcional del fitxer PHP QR; per defecte `sif/vendor/phpqrcode/phpqrcode.php`.
- `SIF_QRENCODE_BINARY`: executable opcional `qrencode`; només s'utilitza amb `SIF_QR_ENCODER=cli` o, si existeix, amb `auto`.
- `SIF_ZBARIMG_BINARY`: decodificador òptic CLI independent. **Obligatori per al PASS de QR del PDF final**; el fallback del PNG amb `jsQR` no acredita el PDF.
- `SIF_PDFINFO_BINARY`, `SIF_PDFTOPPM_BINARY`, `SIF_PDFIMAGES_BINARY`: eines Poppler per comptar pàgines, rasteritzar **el PDF final** a 300 DPI i mesurar la mida física real del QR (30–40 mm). Si algun binari no existeix, el gate retorna FAIL/NO VERIFICAT.
- Regla aprovada: [DEC-DOC-2026-10-12-01](../../00-control/01-governanca/DEC-PDF-QR-FINAL-2026-10-12.md). `decode=null` mai és PASS. Les proves de rectificativa i multipàgina sobre el motor real continuen requerint evidència de PRE.
- `SIF_PDF_ENGINE`: `tfpdf|dompdf|auto`; default **`tfpdf`**. El mode `tfpdf` usa el motor inclòs a `sif/vendor/tfpdf` amb fonts DejaVu Sans Unicode i no necessita Composer ni Dompdf al servidor.
- `SIF_TFPDF_LIBRARY`: override opcional del fitxer `tfpdf.php`; per defecte `sif/vendor/tfpdf/tfpdf.php`.
- `SIF_TFPDF_FONT_DIRECTORY`: override opcional de `font/unifont`; per defecte `sif/vendor/tfpdf/font/unifont`.
- `SIF_DOMPDF_AUTOLOAD`: autoload opcional de Dompdf; només s'utilitza amb `SIF_PDF_ENGINE=dompdf` o com a primera opció amb `auto`.

### Contracte del QR

- URL construïda amb `http_build_query(..., PHP_QUERY_RFC3986)`.
- Text UTF-8 vàlid i percent-encoding RFC3986.
- Nivell de correcció d'errors: **M**.
- Mida PDF: **35 mm** per defecte.
- Text immediat associat: **`QR tributario:`**.
- Llegenda: **`VERI*FACTU`**.
- La prova de round-trip exigeix que la URL decodificada coincideixi byte a byte amb la URL generada.

### Custòdia

`PrivateDocumentWriter` publica de forma immutable, amb fitxer temporal `0600`, directori privat `0700`, publicació atòmica i relectura final. El SHA-256 que retorna el writer és el calculat **després de re-llegir el fitxer publicat**. Si la relectura, mida o hash no coincideixen, el job falla.

### Execució

Processar un job documental:

```bash
php sif/scripts/run-document-worker.php
```

Gate de runtime abans d'activar el worker en preproducció/producció:

```bash
php sif/scripts/verify-verifactu-document-runtime.php
```

Aquest gate comprova:
1. construcció de la URL VERI*FACTU amb UTF-8;
2. generació QR PNG real amb nivell M;
3. lectura del QR del PDF final amb Poppler i `zbarimg`; el PNG original llegit amb `jsQR` no substitueix aquesta prova;
4. coincidència exacta URL generada = URL decodificada;
5. generació PDF real amb el motor configurat; per defecte tFPDF pur PHP amb font Unicode inclosa;
6. QR a 35 mm, text `QR tributario:` i llegenda `VERI*FACTU`.

**No declarar el bloc tancat en un entorn si el gate real no passa en aquell mateix entorn.**

**Hosting sense Poppler/zbarimg:** el verificador HTTP/CLI no pot passar la lectura òptica en aquest servidor. Això no impedeix al worker generar i custodiar el PDF: `run-document-worker.php` usa el renderer PHP i `PrivateDocumentWriter`, sense executar aquestes eines. Segons DEC-QR-LOCAL-2026-10-12-01, la verificació es fa localment sobre els mateixos PDF descarregats de custòdia, amb URL, mida i SHA-256 contrastats amb SIF. Cal superar aquest control abans del GO; no convertir l'absència del lector en un PASS. El PASS del 10/10 només llegia el PNG original i no tanca el gate del PDF final. Procediment: `sif/public/maintenance/README.md`.


### Execució sense SSH: FTP + navegador

Quan no hi ha accés SSH al servidor, es pot executar el mateix gate des d'un endpoint HTTP temporal i protegit:

1. Pujar per FTP el desplegament que inclogui `sif/public/maintenance/verifactu-document-runtime.php` i les classes del SIF associades.
2. Crear per FTP `private/documents/` a l'arrel de PAY, germana de `public/`, i posar `SIF_DOCUMENT_ROOT="private/documents"` a `private/config/runtime-secrets.ini`. Després crear `private/config/runtime-verification.token` amb una cadena aleatòria d'almenys 32 caràcters. `sif/private/` és runtime privat, està ignorat per Git i **no s'ha de versionar**.
3. Obrir per HTTPS l'endpoint `maintenance/verifactu-document-runtime.php` sota el document root del SIF.
4. Introduir el token i executar el gate.
5. Un `PASS` acredita en aquell runtime:
   - URL QR HTTPS amb UTF-8/RFC3986;
   - QR real nivell M generat sense dependència obligatòria de `qrencode`;
   - decodificació exacta QR → URL;
   - mida QR configurada dins 30–40 mm;
   - generació PDF real;
   - storage documental resolt fora de `sif/public`;
   - escriptura, relectura i SHA-256 coincidents;
   - eliminació del fitxer de prova no fiscal.
6. En un `PASS`, l'endpoint intenta eliminar automàticament `runtime-verification.token`. Després cal eliminar també l'endpoint temporal del servidor quan ja no sigui necessari.
7. En un `FAIL`, el token es conserva. Sense Poppler/zbarimg no hi ha PASS òptic HTTP: utilitzar el procediment local acordat, conservant els bytes exactes i les metadades de custòdia.

El verificador exigeix HTTPS, no s'executa amb GET, envia `no-store`, no mostra credencials ni paths físics i només utilitza una prova sintètica sense dades d'alumnes ni factures reals.

El gate HTTP i el gate CLI comparteixen `VerifactuDocumentRuntimeVerifier`, de manera que validen el mateix contracte funcional.

## Canvi de curs — UC-071

La previsualització del canvi de curs és server-to-server, signada amb HMAC i queda desactivada fins que els flags s'activen explícitament.

### SIF / pay.prisma.cat

- `SIF_COURSE_CHANGE_PREVIEW_ROLES`: rols autoritzats. Si no s'informa, reutilitza `SIF_INVOICE_FULL_READ_ROLES`; ambdues buides impliquen denegació.
- `SIF_INTERNAL_COURSE_CHANGE_SIGNED_PATH`: path canònic HMAC; default `/api/course-changes/preview.php`.

### Intranet

- `SIF_COURSE_CHANGE_UI_ENABLED=1`: activa el mòdul JS UC-071.
- `SIF_COURSE_CHANGE_API_URL`: URL HTTPS server-to-server del preview SIF.
- `SIF_INTERNAL_COURSE_CHANGE_SIGNED_PATH`: mateix path canònic configurat al SIF.
- `SIF_COURSE_CHANGE_PREVIEW_ENFORCED=1`: abans d'executar el canvi llegat, recalcula el preu estàndard al servidor, rellegeix origen/pagat i torna a validar la decisió al SIF.

El preview no emet rectificatives, no registra cobraments i no executa devolucions. La confirmació final continua sotmesa a POST, CSRF, same-origin, permisos i guards de lifecycle de l'endpoint actual.


## Redsys PACK — UC-015

El checkout PACK és fail-closed i no reutilitza imports, titular, correu ni endpoint Redsys aportats pel navegador com a dades autoritatives.

### Web / ecommerce

- `SIF_REDSYS_INTENT_API_URL`: endpoint HTTPS server-to-server de creació d'intencions Redsys.
- `SIF_INTERNAL_REDSYS_INTENT_SIGNED_PATH`: path canònic HMAC de la creació d'intenció.
- `SIF_INTERNAL_API_KEY_ID` / `SIF_INTERNAL_API_SECRET`: credencial HMAC compartida.
- `SIF_REDSYS_INTENT_ACTOR_ID`: actor tècnic del checkout.
- `SIF_REDSYS_INTENT_ACTOR_ROLES`: rols signats; no hi ha fallback permissiu.
- `SIF_REDSYS_CALLBACK_URL`: MerchantURL HTTPS del callback SIF.
- `SIF_REDSYS_PAYMENT_URL`: URL del formulari Redsys. Només s'accepten:
  - producció: `https://sis.redsys.es/sis/realizarPago`;
  - preproducció/sandbox: `https://sis-t.redsys.es:25443/sis/realizarPago`.
- `REDSYS_MERCHANT_CODE`: FUC.
- `REDSYS_TERMINAL`: terminal.
- `SIF_REDSYS_MERCHANT_KEY`: secret Redsys; mai al repositori.

`preflight-redsys-pack.php` comprova URL de callback, API d'intenció, endpoint de pagament Redsys, rols, secrets, connectivitat i taules necessàries. L'endpoint de pagament només és vàlid si coincideix exactament amb una de les dues URLs admeses.

### Evidència

- **Acceptació productiva de preproducció:** després que el callback i `process-redsys-callback-queue.php` hagin processat el `DS_ORDER`, executar `php sif/scripts/verify-redsys-pack-preproduction.php <DS_ORDER> --verify-evidence`. L'orquestrador combina preflight PACK, preflight de cua, preview read-only i verificació persistent completa.
- **Diagnòstic manual:** `php sif/scripts/verify-redsys-pack-preproduction.php <DS_ORDER> --execute [--sync-legacy]` usa el processor manual PACK. És útil per diagnòstic controlat, però no substitueix l'evidència de callback/cua/worker.
- `php sif/scripts/verify-redsys-pack-evidence.php <DS_ORDER>`: verificació read-only directa de la cadena persistent completa UC-015.
- En producció el verificador d'evidència queda bloquejat per defecte; només es pot habilitar explícitament amb `SIF_UC015_EVIDENCE_ALLOW_PRODUCTION=1`.
- La sortida d'evidència no inclou PII, signatures ni snapshots comercials complets.


### Frontera pública d'alta PACK

- `WEB_ALLOWED_ORIGINS`: orígens web autoritzats per a mutacions públiques AJAX, separats per `;` o `,`.
- Default UC-015: `https://www.prisma.cat;https://prisma.cat`.
- `enviarInscripcioPack.php` exigeix POST, `X-Requested-With: XMLHttpRequest`, allowlist d'origen/referer i conserva també la comprovació `Sec-Fetch-Site` com a defensa addicional.
- Aquest control redueix CSRF cross-site i peticions directes no-AJAX; no substitueix rate limiting o controls anti-bot.


## Promoció docent novell — UC-111

UC-111 té dues fronteres diferents a la intranet i s'han de configurar totes dues en preproducció.

### SIF / pay.prisma.cat

Variables obligatòries o bloquejants:

- `SIF_ENV=preproduction`: entorn SIF de preproducció.
- `SIF_DB_DSN`, `SIF_DB_USER`, `SIF_DB_PASSWORD`: BD SIF de preproducció.
- `SIF_LEGACY_DB_DSN`, `SIF_LEGACY_DB_USER`, `SIF_LEGACY_DB_PASSWORD`: lectura controlada de la BD legacy necessària per projectar la decisió docent novell.
- `SIF_NOVICE_PROMO_WRAP_KEY_HEX`: clau de wrapping AES de **32 bytes codificada com 64 caràcters hexadecimals**. Secret; no guardar-la a Git, Trello ni documentació.
- `SIF_NOVICE_PROMO_KEY_VERSION`: versió lògica de la clau; permet rotació i traçabilitat.
- `SIF_NOVICE_PROMOTION_MANAGE_ROLES`: rols interns autoritzats a projectar decisions. Sense rols configurats, l'API falla tancada.
- `SIF_INTERNAL_API_KEY_ID` i `SIF_INTERNAL_API_SECRET`: credencial HMAC compartida amb la intranet.
- `SIF_INTERNAL_API_MAX_SKEW`: desviació màxima admesa del rellotge.
- `SIF_INTERNAL_NOVICE_PROMOTION_SIGNED_PATH`: path canònic signat; default `/api/novice-promotion/manage.php`.

L'endpoint `sif/public/api/novice-promotion/manage.php` exigeix POST, autenticació HMAC, actor/rols signats i un rol inclòs a `SIF_NOVICE_PROMOTION_MANAGE_ROLES`.

### Intranet

#### Consulta / Modifica alumne · lectura del dret

- `SIF_NOVICE_PROMOTION_UI_ENABLED=1`: activa la targeta «Promoció docent novell». Per defecte queda desactivada.
- `SIF_APP_ROOT`: ruta local al desplegament del codi SIF que conté `src/autoload.php` i `config/sif.php`.
- Les variables `SIF_DB_*` han de ser accessibles des del procés PHP de la intranet perquè el bridge actual obre la BD SIF per construir el read model.

**Arquitectura actual:** aquesta consulta no usa l'API HMAC; el bridge de la intranet carrega el SIF localment amb `SIF_APP_ROOT`. Si el servidor de la intranet no té aquest codi o no pot connectar a la BD SIF, l'endpoint respon fail-closed amb `PROMOTION_SUMMARY_UNAVAILABLE`.

Controls ja implementats: sessió intranet, permís de visualització de `/alumnes/mostrar-alumne/`, POST, same-origin/XHR, CSRF, feature flag i resposta `no-store`.

#### Validar docent novell · projecció de la decisió

- `SIF_INTERNAL_NOVICE_PROMOTION_URL`: URL HTTPS server-to-server de `/api/novice-promotion/manage.php`.
- `SIF_INTERNAL_NOVICE_PROMOTION_SIGNED_PATH`: mateix path canònic configurat al SIF.
- `SIF_INTERNAL_API_KEY_ID` i `SIF_INTERNAL_API_SECRET`: mateix parell HMAC que al SIF.
- `INTRANET_ALLOWED_ORIGINS`: allowlist per a les mutacions sensibles de la intranet.
- `SIF_INTERNAL_API_ALLOW_HTTP=1` només és acceptable per localhost/127.0.0.1/::1 en desenvolupament local; no usar-lo per preproducció.

La identitat i els rols no els envia el navegador: `SifAuthenticatedActor` els deriva de la sessió i `SifInternalNovicePromotionClient` els signa server-side.

### Ordre recomanat d'activació UC-111 en preproducció

1. Aplicar migracions SIF a la BD de preproducció i executar la suite en una BD `sif_test*` separada.
2. Configurar `SIF_NOVICE_PROMO_WRAP_KEY_HEX`, versió de clau, HMAC i rols al SIF.
3. Configurar a la intranet `SIF_APP_ROOT` + accés read-only/necessari a la BD SIF i mantenir `SIF_NOVICE_PROMOTION_UI_ENABLED=0`.
4. Verificar server-to-server `SIF_INTERNAL_NOVICE_PROMOTION_URL` amb HMAC i una decisió sintètica/controlada.
5. Activar `SIF_NOVICE_PROMOTION_UI_ENABLED=1` només en preproducció.
6. Verificar amb usuari autoritzat i usuari sense permís: lectura, POST directe, CSRF incorrecte i same-origin.
7. Executar el cas 50 € + 70 € + callback/reintent duplicat amb dades sintètiques.
8. Verificar a Consulta / Modifica alumne el saldo i historial i confirmar que el JSON no conté token, ciphertext ni identificadors interns innecessaris.
9. Guardar commit, versions PHP/MySQL, captures anonimitzades, log de proves i resultat GO/NO-GO abans de qualsevol activació de producció.

## Redsys CURS — UC-014 / UC-020

El checkout de curs amb Alumne PrisMa reutilitza el tall Redsys de CURS i ha de quedar preparat abans d'activar el cutover. El codi de pagament actiu genera peticions amb `Ds_SignatureVersion=HMAC_SHA512_V2`; `HMAC_SHA256_V1` només es manté al validador com a compatibilitat per notificacions iniciades amb la versió antiga.

### Web / pay.prisma.cat

- `REDSYS_MERCHANT_CODE`: FUC del comerç.
- `REDSYS_TERMINAL`: terminal Redsys.
- `REDSYS_MERCHANT_KEY`: clau de signatura del terminal; secret d'entorn, mai al repositori.
- `REDSYS_GATEWAY_URL`: URL HTTPS del TPV Redsys utilitzada pel checkout de curs.
- `SIF_REDSYS_CALLBACK_URL`: MerchantURL HTTPS del callback SIF.
- `SIF_REDSYS_COURSE_CUTOVER_ENABLED=1`: envia el flux CURS al callback/intenció SIF.
- `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1`: confirma que no queden callbacks llegats de curs pendents abans de retirar el receptor antic.
- `SIF_INTERNAL_API_BASE_URL`: base HTTPS de l'API server-to-server del SIF.
- `SIF_INTERNAL_API_KEY_ID` / `SIF_INTERNAL_API_SECRET`: credencial HMAC compartida amb el SIF.

### SIF

- `SIF_REDSYS_MERCHANT_KEY`: mateixa clau de terminal que utilitza el bridge de pagament.
- `SIF_REDSYS_MERCHANT_CODE`: mateix FUC; si no s'informa, `sif.php` pot llegir `REDSYS_MERCHANT_CODE`.
- `SIF_INTERNAL_REDSYS_COURSE_INTENT_SIGNED_PATH`: default `/api/redsys/course-intent.php`.
- `SIF_INTERNAL_REDSYS_COURSE_STATUS_SIGNED_PATH`: default `/api/redsys/course-status.php`.

`preflight-redsys-course.php` falla tancat si falten claus/codis/terminal, si bridge i SIF no coincideixen, si les URLs server-to-server/callback/gateway no són HTTPS, si el cutover s'activa sense drain confirmat o si falten BD/taules/endpoints/workers necessaris.

### Diagnòstic PAY-DEV per FTP/navegador (UC-014)

L'endpoint temporal `sif/public/api/dev-course-preflight.php` importa primer `sif/config/load-runtime-secrets.php`, perquè `SIF_ENV` i `SIF_DEV_PREFLIGHT_TOKEN` puguin ser configurats a `private/config/runtime-secrets.ini` del PAY-DEV pla. Manté el control d'host exacte, l'entorn DEV, el token privat i l'autenticació POST; un GET correcte només mostra el formulari, no executa la comprovació. Aquest import evita perdre el canvi provat per FTP en el següent desplegament de `main`.

El `sif/scripts/preflight-uc014-dev.php` és un preflight **de només lectura** i no és una autorització de cobrament. El gate de Redsys accepta la URL de proves configurada en **qualsevol dels dos orígens legítims del selector WEB/PAY**:

- `SIF_REDSYS_PAYMENT_URL="https://sis-t.redsys.es:25443/sis/realizarPago"` a l'INI privat de PAY (`SIF_*` és carregat per `load-runtime-secrets.php`); o
- `REDSYS_GATEWAY_URL` ja injectada al procés PHP del hosting, amb la mateixa URL oficial.

Cal almenys un origen explícit per superar el preflight. Si tots dos existeixen, **tots dos** han de coincidir amb l'URL de proves; un valor real/productiu en qualsevol origen retorna FAIL. Es continua exigint `SIF_REDSYS_EXPECTED_GATEWAY_HOST="sis-t.redsys.es"` i la MerchantURL PAY-DEV correcta. Aquesta lectura no canvia `CourseRedsysGatewayGuard`, ni carrega `REDSYS_*` des de l'INI, ni autoritza el cutover.

El diagnòstic PHPMailer comprova separadament `Exception.php`, `PHPMailer.php` i `SMTP.php` a `htdocs/vendor/phpmailer/src/` (PAY-DEV pla, fora de `htdocs/public/`). Les comprovacions publiquen únicament booleans; no exposen paths absoluts, credencials, claus ni adreces.

**SMTP amb diversos remitents:** `SIF_DEV_SMTP_TEST_RECIPIENT` és només la bústia de destinació QA en DEV, no el compte autenticat ni el `From` de tots els missatges. Els treballadors SIF existents encara consumeixen camps globals `SIF_SMTP_*`; aquest preflight no acredita perfils d'emissió diferenciats (Formació, Facturació/Administració, Secretaria, grups WEB). No usar un `SIF_SMTP_FROM_EMAIL` universal per donar el gate per superat ni activar notificacions reals fins a verificar el remitent autoritzat per cada circuit. Les credencials SMTP no són valors públics ni es versionen.


### Signatura i callback

- Les peticions noves de curs es generen amb `HMAC_SHA512_V2`.
- El callback SIF exigeix `SIF_REDSYS_MERCHANT_CODE`, valida signatura abans de qualsevol efecte i compara ordre, import, moneda i terminal amb la intenció persistent.
- `PAYLOAD_HASH` de la notificació és SHA-256 sobre el valor exacte de `Ds_MerchantParameters` rebut i signat; no sobre el JSON descodificat.
- No registrar ni exposar `REDSYS_MERCHANT_KEY`, signatures completes ni payloads sensibles a documentació, Trello o logs de suport.

### Gate UC-020

Abans de considerar desplegat el flux Alumne PrisMa cal conservar evidència de:

1. `preflight-redsys-course.php` sense checks fallits a preproducció;
2. alta AP amb import server-authoritative;
3. creació d'intenció CURS;
4. notificació Redsys signada `HMAC_SHA512_V2`;
5. callback → cua → worker;
6. cobrament/factura/sync legacy/outbox coherents;
7. callback duplicat idempotent;
8. cap fallback llegat inesperat després del cutover.

## Transport AEAT TEST / PROD i porta de release

L'enviament VERI*FACTU queda separat en dos objectius canònics i **no s'admeten endpoints arbitraris**:

- TEST: `https://prewww1.aeat.es/wlpl/TIKE-CONT/ws/SistemaFacturacion/VerifactuSOAP`
- PROD: `https://www1.agenciatributaria.gob.es/wlpl/TIKE-CONT/ws/SistemaFacturacion/VerifactuSOAP`

Variables:

- `SIF_AEAT_TRANSPORT_MODE=test|production`: objectiu explícit del transport.
- `SIF_AEAT_ENDPOINT`: ha de coincidir exactament amb l'endpoint canònic del mode.
- `SIF_AEAT_PRODUCTION_ENABLED=1`: habilitació explícita de producció. Absent o diferent d'1, PROD queda tancat.
- `SIF_AEAT_RELEASE_ID`: identificador auditable de la release autoritzada, per exemple `REL-20261004-d3fcc829`.
- `SIF_AEAT_RELEASE_GATE_FILE`: fitxer JSON privat, fora de `sif/`, no symlink i amb permisos privats en sistemes POSIX.
- `SIF_AEAT_CA_FILE`: CA opcional per cURL quan sigui necessària.

El fitxer privat ha de seguir `config/aeat-production-release.example.json` i contenir exactament una aprovació de producció coherent amb `release_id`, entorn i endpoint. No conté secrets, però es tracta com a material privat de release perquè és una autorització operativa.

### TEST

Requisits mínims:

```text
SIF_ENV=preproduction
SIF_AEAT_TRANSPORT_MODE=test
SIF_AEAT_ENDPOINT=https://prewww1.aeat.es/wlpl/TIKE-CONT/ws/SistemaFacturacion/VerifactuSOAP
```

Execució:

```text
php sif/scripts/preflight-aeat-worker.php
php sif/scripts/run-aeat-worker.php --send-test
```

### PROD

PROD queda bloquejat fins que tots aquests punts siguin certs alhora:

1. `SIF_ENV=production`.
2. `SIF_AEAT_TRANSPORT_MODE=production`.
3. `SIF_AEAT_ENDPOINT` coincideix exactament amb l'endpoint productiu.
4. `SIF_AEAT_PRODUCTION_ENABLED=1`.
5. `SIF_AEAT_RELEASE_ID` és vàlid.
6. `SIF_AEAT_RELEASE_GATE_FILE` existeix, és privat, és fora del codi i aprova el mateix `release_id` i endpoint.
7. el preflight AEAT és verd i no hi ha alertes de cua bloquejants;
8. la BD SIF no conté cap factura `F3` mentre sigui vigent `DEC-AEAT-F3-2026-10-04`. Si `f3_count > 0`, el preflight afegeix `F3_OUT_OF_DECLARED_SCOPE` i bloqueja l'arrencada del worker.

Execució:

```text
php sif/scripts/preflight-aeat-worker.php
php sif/scripts/run-aeat-worker.php --send-production
```

El worker valida la porta abans d'arrencar i `SoapTransport` la torna a validar abans de construir un transport productiu. Això evita que una crida directa al transport pugui saltar-se la decisió de release. El `release_id` queda registrat dins l'evidència de cada intent productiu.



### Guard de cobertura F3

`preflight-aeat-worker.php` executa també `InvoiceTypeCoverageAuditService` en mode només lectura. La sortida inclou `invoice_type_scope` amb recompte per `TIPUS_FACTURA`, `f3_count` i `f3_absent`. Aquest control no implementa F3: comprova que la BD real continua sent coherent amb la decisió documental que F3 queda fora d'abast.

Si algun dia PrisMa decideix incorporar F3, no s'ha de desactivar simplement aquesta alerta. Cal reobrir la decisió d'abast, implementar el procediment, actualitzar proves/documentació i substituir el guard per la nova política de versió.

## Governança de versió i declaració — UC-010

UC-010 és **fail-closed**. El repositori pot contenir el codi del circuit, però cap versió queda activable fins que el runtime observat, els rols i l'emmagatzematge privat de declaracions estiguin configurats explícitament.

### Variables de runtime

- `SIF_VERSION_READ_ROLES`: rols que poden consultar runtime, candidates, declaracions i historial.
- `SIF_VERSION_MANAGE_ROLES`: rols que poden registrar la candidata observada, aprovar/vincular la declaració i registrar l'activació. Els rols de gestió també poden llegir.
- `SIF_RUNTIME_GIT_REVISION`: SHA-1 de 40 caràcters **declarada pel runtime/deploy**. No es dedueix de la branca Git remota ni prova per si sola quins bytes s'han desplegat; aquesta acreditació física correspon a `ARTIFACT_HASH`.
- `SIF_RELEASE_MANIFEST_PATH`: JSON privat de manifest de release, **fora de tot l'arbre del release `sif/`**. El manifest congela `git_revision`, `artifact_hash` i el mapa path relatiu governat → SHA-256 dels bytes desplegats.
- `SIF_DECLARATION_ROOT`: directori privat que conté els documents de declaració responsable. La UI només referencia un `STORAGE_KEY`; no publica ni serveix el document.
- `SIF_VERSION_ACTIVATION_ENABLED=1`: gate explícit d'activació. Per defecte és 0.
- `SIF_VERSION_REQUIRE_BACKUP_EVIDENCE`: per defecte 1. Si és 1, l'activació exigeix una evidència UC-85 del mateix entorn amb estat/integritat satisfactoris i evidència mínima completa (hash, scope, RPO/RTO i finalització).
- `SIF_VERSION_REQUIRE_MAKER_CHECKER`: per defecte 0. Si és 1, l'actor que activa no pot coincidir amb `APPROVED_BY` de la declaració vinculada.
- `SIF_PANEL_VERSIONS_PATH`: path del panell al SIF; default `/sif/versions/`.
- `SIF_INTRANET_BASE_URL` al **servidor PAY** permet un override HTTPS de retorn, validat per host i arrel d'entorn exactes. Defaults: DEV `https://intranet-dev.prisma.cat`, PRE `https://intranet-pre.prisma.cat`, PROD `https://intranet.prisma.cat`. Els overrides antics amb `/intranet-dev` o `/intranet-pre` han de fallar explícitament; no fer fallback a PRE/PROD.
- A la **intranet**, `SIF_PANEL_VERSIONS_URL` apunta al PAY del mateix entorn (DEV `https://pay-dev.prisma.cat/sif/versions/`, PRE `https://pay-pre.prisma.cat/sif/versions/`). DEV i PRE són **vhosts diferents** i no han de compartir cookies, sessions, credencials o configuració. Verificació HTTP encara pendent. [Decisió vigent](../../00-control/01-governanca/DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02.md).

### Variables d'E2E UC-010

- `SIF_E2E_VERSION_PANEL_URL`: URL HTTPS del panell UC-010 de `test`/preproducció.
- `SIF_E2E_VERSION_EXPECTED_HOST`: host esperat exacte del panell; és obligatori tant en `test` com en preproducció i ha de ser diferent de `SIF_PRODUCTION_HOST` (default `pay.prisma.cat`).
- `SIF_E2E_VERSION_ACTOR_ID`: actor sintètic del launch read-only; default `uc010-e2e-reader`.
- `SIF_E2E_VERSION_READ_ROLE`: rol de lectura a usar al launch; si és buit s'agafa el primer `SIF_VERSION_READ_ROLES`.
- `SIF_UC010_E2E_MUTATION_ENABLED=1`: gate explícit per executar el flux backend que crea/reutilitza candidata, declaració i activació a `test`/preproducció.
- `SIF_UC010_E2E_EXPECTED_DB`: nom exacte retornat per `SELECT DATABASE()`; és obligatori en mode `--execute` i ha de coincidir abans de qualsevol mutació.
- `SIF_UC010_E2E_MANAGE_ROLE`: rol manage explícit per l'E2E controlat; si és buit s'usa el primer configurat.
- `SIF_UC010_E2E_APPROVER_ID` / `SIF_UC010_E2E_ACTIVATOR_ID`: actors sintètics auditables del flux controlat; per defecte són diferents.

### Contracte

1. `build-release-manifest.php` usa `ReleaseManifestBuilder` per generar un manifest determinista dels roots governats (`src`, `public`, `config`, `scripts`, `database/migrations`, `database/seeds`, `resources`). Tots són obligatoris: si en falta un, no es genera el manifest. i hi incorpora la `SIF_RUNTIME_GIT_REVISION` declarada. El build falla si la SHA no és vàlida, si el destí és dins del release o si detecta un symlink.
2. `RuntimeVersionInspector` verifica físicament cada hash, comprova que la `git_revision` del manifest coincideix amb `SIF_RUNTIME_GIT_REVISION`, calcula `ARTIFACT_HASH`, calcula `CONFIG_HASH` en memòria i valida els ledgers complets de migracions i seeds. `MigrationRunner` conserva `sif_seed_migration` amb SHA-256 i rebutja seeds aplicats que hagin canviat o desaparegut.
3. `registerCurrentRuntime` **no accepta hashes del navegador**: registra exclusivament els valors observats pel servidor.
4. La declaració només es vincula si el fitxer existeix sota `SIF_DECLARATION_ROOT`; el SHA-256 es calcula sobre els bytes reals. Una vegada aprovada, la fila és append-only: triggers SQL bloquegen `UPDATE` i `DELETE`; una nova aprovació/correcció crea una nova fila.
5. L'activació no desplega codi. Primer exigeix que la candidata coincideixi amb el runtime ja desplegat i verificat; després serialitza la decisió amb `sif_version_state` i escriu `sif_version_activation`. Hi ha proves preparades de concurrència amb dos processos/connexions MySQL; no s'han executat en aquesta consolidació. El rellotge autoritatiu d'UC-010 és MySQL (`NOW(6)`): alta de versió, aprovació, activació, journal i events mantenen un ordre temporal verificable encara que PHP i MySQL tinguin timezones de procés diferents.
6. Cap canvi de versió modifica factures, registres fiscals, pagaments o cues existents. Un tall incompatible s'ha de resoldre amb els UC de desplegament/reconciliació corresponents.
7. Després d'una activació controlada en `test`/`preproduction`, `verify-version-governance-preproduction.php UUID_VERSION` encadena el preflight tècnic i `verify-version-governance-evidence.php` en mode estrictament read-only i retorna un únic JSON d'evidència amb `production_authorized=false`.

### Procediment E2E UC-010

1. Generar el manifest real post-deploy amb `build-release-manifest.php`.
2. Executar `preflight-version-governance.php` i corregir qualsevol check fallit.
3. Executar `e2e-version-panel.php` per validar HMAC, 303, cookie, sessió, CSRF, runtime/list i logout sense mutacions.
4. Preparar una declaració física de prova sota `SIF_DECLARATION_ROOT` i, si s'exigeix, una evidència UC-85 vàlida.
5. Fer primer dry-run: `php sif/scripts/e2e-version-governance-preproduction.php VERSION_CODE DECL_VERSION STORAGE_KEY RUN_ID [BACKUP_UUID]`.
6. Només en entorn controlat, configurar també `SIF_UC010_E2E_EXPECTED_DB` amb el nom exacte de la BD, habilitar `SIF_UC010_E2E_MUTATION_ENABLED=1` i repetir amb `--execute`. El script compara `SELECT DATABASE()` abans d'escriure. El flux és idempotent per `RUN_ID` i verifica candidat → declaració → preflight → activació → replay → evidència.
7. Executar `php sif/scripts/verify-version-governance-preproduction.php UUID_VERSION` i conservar el JSON final agregat.

Cap dels scripts UC-010 autoritza producció; els dos E2E rebutgen entorns fora de `test`/`preproduction`.

El fingerprint de configuració és funcional: les claus sensibles es redueixen a presència `SET/EMPTY`, de manera que una rotació del valor secret no canvia `CONFIG_HASH`, però passar de configurat a buit sí. **No es persisteix ni es retorna la configuració canònica**. També s'exclouen `runtime_git_revision`, `release_manifest_path` i `activation_enabled`, perquè són metadades/gates del procés d'evidència; Git i artefacte tenen camps propis i activar/desactivar temporalment el gate no ha de convertir-se en drift de la candidata.



## Pagament fraccionat intranet — UC-023

### SIF / pay.prisma.cat

- `SIF_INTERNAL_INSTALLMENT_SIGNED_PATH`: default `/api/payments/installment.php`.
- `SIF_INSTALLMENT_PAYMENT_WRITE_ROLES`: rols autoritzats; buit = fail-closed.
- `SIF_INTERNAL_PAYMENT_SIGNED_PATH`: path signat del registre genèric de pagaments (default `/api/payments/register.php`).
- `SIF_PAYMENT_WRITE_ROLES`: rols del registre genèric; buit = fail-closed.
- `SIF_INTERNAL_API_KEY_ID`, `SIF_INTERNAL_API_SECRET`, `SIF_INTERNAL_API_MAX_SKEW`: autenticació HMAC compartida.

### Intranet

- `SIF_INTERNAL_INSTALLMENT_URL`: URL HTTPS server-to-server del nou endpoint.
- `SIF_INTERNAL_INSTALLMENT_SIGNED_PATH`: mateix path canònic del SIF.
- `SIF_INSTALLMENT_PAYMENT_ENFORCED=1`: activa la derivació real del cobrament a UC-023. Sense el flag, es conserva temporalment el fallback llegat, però la mutació ja exigeix POST, CSRF, same-origin i permís.

### Evidència i desplegament

1. Configurar HMAC i rols als dos servidors.
2. Validar connectivitat i `internal_api_request` a `sif_test*`/preproducció.
3. Executar `preview-manual-installment.php` amb `--operation-id`, `--reference` o `--ds-order` quan pertoqui.
4. Executar el cobrament controlat amb `process-manual-installment.php` o el pont intranet.
5. Conservar sortida read-only de `verify-manual-installment-evidence.php`.
6. Activar `SIF_INSTALLMENT_PAYMENT_ENFORCED=1` només després de validar fracció parcial, reintent, complet, inscripció aliena, sobrepagament i reconciliació cross-channel.
7. Retirar el fallback llegat quan l'E2E sigui estable.

En producció el verificador d'evidència queda bloquejat excepte amb `SIF_UC023_EVIDENCE_ALLOW_PRODUCTION=1` explícit.

## Mapper fiscal AEAT central

La construcció de camps nadius AEAT està centralitzada i és **server-owned**:

1. el flux comercial (curs, pack, regal, grup, USOC, Redsys, intranet o factura abans de cobrar) lliura només dades de negoci/fiscals normalitzades;
2. `FiscalSnapshotFactory` congela un `fiscal_snapshot` immutable dins de la transacció d'emissió;
3. `FiscalMapper` és l'única peça autoritzada a construir `aeat_header` i `aeat_fields` a partir d'aquest snapshot;
4. `RecordFactory` completa encadenament, timestamp i huella, i `XmlCodec` valida contra els XSD AEAT versionats;
5. `factura_registres.PAYLOAD_JSON` conserva `fiscal_snapshot`, `fiscal_snapshot_sha256` i el registre `aeat` congelat que entra a la cua.

Els endpoints i builders **no poden enviar** `aeat_fields`, `aeat_header` ni `aeat`; aquestes claus es rebutgen abans de l'emissió.

El mapper valida, com a mínim:

- `Desglose` agrupat per impost/règim/qualificació, amb màxim de 12 detalls;
- operacions exemptes `E1...E8`, subjectes `S1/S2` i no subjectes `N1/N2`;
- coherència de base i quota entre línies i totals del snapshot;
- data d'operació i dates de factures rectificades;
- rectificatives `R1...R5`, modalitat incremental (`I`) o substitutiva (`S`), identitat de les factures rectificades i imports originals exigits en substitució;
- identitat de l'emissor i del sistema informàtic.

En `PREPROD/PREPRODUCTION/PROD/PRODUCTION` són obligatoris:
`SIF_ISSUER_NIF`, `SIF_ISSUER_NAME`, `SIF_AEAT_SYSTEM_NAME`,
`SIF_AEAT_SYSTEM_ID`, `SIF_AEAT_SYSTEM_VERSION` i
`SIF_AEAT_INSTALLATION_ID`. El NIF placeholder `G00000000` queda bloquejat.
Si productor i emissor no són la mateixa identitat, configurar també
`SIF_AEAT_SYSTEM_PRODUCER_NIF` i `SIF_AEAT_SYSTEM_PRODUCER_NAME`.

## Mostrar alumne · read model econòmic — UC-042

La UI econòmica de `/alumnes/mostrar-alumne/` reutilitza exclusivament el read model canònic `POST /api/students/economics.php` i el proxy intranet `ajax/alumnes/sifSituacioEconomica.php`.

### SIF / pay.prisma.cat

- `SIF_STUDENT_ECONOMIC_FULL_READ_ROLES`: rols amb projecció econòmica completa.
- `SIF_STUDENT_ECONOMIC_MINIMAL_READ_ROLES`: rols amb projecció mínima.
- `SIF_STUDENT_ECONOMIC_MAX_ENROLLMENTS`: límit d'inscripcions agregades per persona.
- `SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH`: path HMAC canònic; default `/api/students/economics.php`.

### Intranet

- `SIF_STUDENT_ECONOMIC_READ_ENABLED=1`: habilita el proxy server-to-server de lectura econòmica.
- `SIF_UC042_ECONOMIC_UI_ENABLED=1`: carrega el panell econòmic a Mostrar alumne.
- `SIF_STUDENT_ECONOMIC_API_URL`: URL HTTPS server-to-server de `/api/students/economics.php`.
- `SIF_INTERNAL_API_KEY_ID` / `SIF_INTERNAL_API_SECRET`: credencial HMAC compartida.

Per activar la UI en un entorn cal habilitar **tant** el read boundary com el flag de presentació. Si el read boundary està desactivat o no disponible, la UI falla tancada i no ha de reactivar l'edició d'`A_PAGAR`, `PAGAMENT`, `IDPAG` o `FACTURA_RELACIONADA` com a fallback.


## UC-013 — autorització de baixes USOC i registres de devolució (11/10/2026)

**Totes les escriptures queden desactivades per defecte.** La consulta de proposta fiscal `cancellation_fiscal_proposal` requereix `SIF_USOC_MANAGE_ROLES`, però no necessita habilitar l'execució de la baixa ni els moviments de diners.

| Variable PAY/SIF | Predeterminat | Requisit |
|---|---|---|
| `SIF_USOC_MANAGE_ROLES` | buit | Gestió, consulta i proposta USOC |
| `SIF_USOC_CANCELLATION_EXECUTION_ENABLED` | `0` | Ha de ser `1` per executar una baixa |
| `SIF_USOC_CANCELLATION_WRITE_ROLES` | buit | Rol autenticat addicional per executar baixes |
| `SIF_USOC_REFUND_REGISTRATION_ENABLED` | `0` | Ha de ser `1` quan algun pagador té `economic_action=REFUND` |
| `SIF_USOC_REFUND_WRITE_ROLES` | buit | Rol autenticat addicional per registrar REFUND |
| `SIF_UC005_RECTIFICATION_ENABLED` / `SIF_RECTIFICATION_WRITE_ROLES` | `0` / buit | Permís fiscal independent si `fiscal_action=RECTIFY` |
| `SIF_UC074_CLASSIFICATION_ENABLED` / `SIF_UC074_CLASSIFICATION_WRITE_ROLES` | `0` / buit | Aprovació humana prèvia de cada classificació R |

Les dues factures d'alumne i entitat es tracten separadament i cap registre `payment_transaction(REFUND)` equival a una transferència bancària confirmada. La petició USOC ha d'utilitzar imports **com a cadenes decimals exactes** (per exemple `"75.00"` i `"-25.00"`); el servei rebutja decimals de tres xifres, `float` JSON, exponents i quantitats fora de `DECIMAL(12,2)`. No convertir imports al navegador amb `float` abans d'enviar-los.

Abans de marcar qualsevol flag amb `1`: validar HMAC, assignació explícita de rols, funcionalitat intranet/CSRF, migració de l'índex d'auditoria UC-074, writer de procedència UC-006 (ja present a `main`, històricament #545), proves MySQL 8 a `sif_test`, classificació AEAT TEST i evidència bancària externa. **No activar a PROD ni PRE en l'estat actual de la PR #557.**

Per provar les garanties que no necessiten MySQL: `php sif/tests/run-uc013-usoc-s-mode-no-db.php` i `php sif/tests/run-uc013-permissions-no-db.php`; el runner complet `php sif/tests/run-tests.php` és destructiu i només s'executa sobre una instància local aïllada `sif_test*`. Aquests comandos s'han documentat però **no s'han executat al checkout del HEAD**.


## UC-002/UC-006 — entrada de devolucions amb procedència (11/10/2026)

- L'endpoint HMAC genèric `/api/payments/register.php` **rebutja `movement_type=REFUND`** perquè no disposa de la comprovació de titular/inscripció ni del writer `REFUND_EXIT` per a aquesta acció. No fer servir `SIF_PAYMENT_WRITE_ROLES` per autoritzar devolucions econòmiques; aquest rol cobreix la resta de registres de pagament.
- `sif/scripts/process-manual-refund.php` i `preview-manual-refund.php` continuen reservats a entorns no productius. Exigeixen `--source-enrollment-id=ID`, import decimal literal de dos decimals com a màxim, clau idempotent vàlida i referència de retorn. El script de procés escriu `payment_transaction` i `REFUND_EXIT` amb procedència a través del servei UC-006 i la PR #545. Cap `float` al parser CLI.
- `ManualRefundActionService` (camí auditat `LINK_REFUND`) exigeix també origen explícit; en absència registra un intent `REQUESTED` i `FAILED`, però cap pagament. El builder intern manté tipus fix `INVOICE_REFUND`, identificador enter d'inscripció i límit de clau idempotent de 120 caràcters.
- **Pendent de disseny funcional:** una API específica de devolucions per a la intranet amb autorització econòmica diferenciada, justificació de beneficiari, conciliació de banc/PSP, idempotència i tractament separat de rectificació fiscal. No habilitar ara una entrada HTTP que salti aquestes garanties. Les factures compartides amb diverses inscripcions necessiten assignació explícita de propietari/import; no repartir automàticament el refund per la simple existència d'un `IDPAG`.
- Encara existeix el mètode de baix nivell `ManualRefundService` amb contracte històric sense `source_enrollment_id`, utilitzat per tests legacy: **no usar-lo com a caller públic** sense passar abans pel guard auditat amb procedència. Queda pendent inventari exhaustiu de tots els seus usos abans de garantir traçabilitat universal.

Els canvis són de repositori/PR; cap test PHP/MySQL o AEAT TEST s'ha executat amb PASS al checkout del HEAD i cap funció s'ha desplegat a PRE/PROD.


### Estat de la revisió i PR candidata (11/10/2026)

Els canvis de l'àrea USOC i devolucions estan reagrupats a **PR #608** (branca `sync/uc013-uc006-main-2026-10-11`) contra `main`. Les PR antigues #545 i #557 estan tancades; #608 conserva les 38 modificacions funcionals i els tests. Aquest document enumera variables futures, **no acredita** que s'hagin habilitat ni que hi hagi validació MySQL/AEAT o un deploy real. Els flags de baixa/REFUND es mantenen apagats fins a signoff.


### CUR-010 · Coordinador PAY via HMAC (27/12/2026)

[Decisió i instruccions FTP](../../00-control/01-governanca/DEC-CUR010-PAY-HMAC-2026-12-27-01.md). INTRANET no requereix accés a l’arrel privada de PAY per desar Estat dels cursos. Codi selectiu de PAY en `src/cur010-release/`, fora del DocumentRoot, amb la mateixa configuració HMAC i connexions centrals. Sense nous flags ni credencials, proves físiques pendents.


### CUR-010 · Coordinador INTRA i API econòmica SIF (28/12/2026)

**SUPERADA** la composició de PAY via mirall de la nota anterior. [Decisió i desplegament](../../00-control/01-governanca/DEC-CUR010-INTRA-ECONOMIC-HMAC-2026-12-28-01.md). Sense còpia de codi INTRA a SIF ni callback invers. Els rebuts econòmics i de lifecycle SIF mantenen el lock MySQL global comprovat des d'ambdós canals; WEB/Moodle/SMTP es gestionen des d'INTRANET. Cap credencial/flag nou ni DDL, acceptació física pendent.

### CUR-010 · admissió PHP sense rutines SQL

[Decisió i runbook DEV](../../00-control/01-governanca/DEC-CUR010-PHP-RETIRADA-SQL-2026-12-28-01.md). Els consumidors PHP ja no consulten les funcions SQL del 25/12. Els candidats històrics no són prerequisit de la nova ruta; calen les taules auxiliars. [Acord posterior DEV](../../00-control/01-governanca/DEC-CUR010-AJORNAMENT-ACREDITACIO-DEV-2026-12-28-01.md): s’ajorna l’acreditació d'escriptors com a requisit de l'anul·lació DEV, sense retirar els leases ni markers. La qualificació operativa es manté com a revisió futura. No executar els DROP automàticament ni prendre l'absència de triggers com a garantia de concurrència.
