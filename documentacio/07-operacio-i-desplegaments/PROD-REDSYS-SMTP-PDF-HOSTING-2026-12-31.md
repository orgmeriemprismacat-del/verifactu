# Comprovació posterior a la pujada FTP — Redsys, SMTP i PDF PROD

Meriem confirma la pujada del codi del PR #3027 i demana comprovar i corregir la preparació PROD. Cap pagament, flag, correu, document fiscal o migració. AEAT/QR/Google Calendar fora d'abast.

## Evidència externa (31/12/2026)

Peticions GET/HEAD sense tokens, ordres, POST, cookies d'usuari ni dades fiscals. Els dominis PAY, WEB i INTRANET responen 200; TLS verificat pel client. La portada PAY retornava una pàgina de benvinguda de 67 bytes amb el nom de domini. El GET a `https://pay.prisma.cat/api/redsys/callback.php` retornava 404 «File not found.» en comptes del 405 + Allow: POST que retorna el PHP canònic abans de carregar runtime/BD. També retornaven 404 les rutes PAY /pagaments/ i /pagamentReceptor/. Les proves HTTP passen pel transport de xarxa disponible; cal confirmar des del hosting. No assumeixen que el domini no tingui el codi en disc. Bloqueig de publicació/ruta NO acreditat com resolt: verificar DocumentRoot `htdocs/public` i aquests tres fitxers:

- `htdocs/public/.htaccess` (font `sif/public/.htaccess`).
- `htdocs/public/pay-web.php` (font `sif/public/pay-web.php`).
- `htdocs/public/api/redsys/callback.php` (font `sif/public/api/redsys/callback.php`).

No posar private, vendor, config, scripts, src ni documents dins DocumentRoot. Revisar la instal·lació/virtualhost al panell Comvive; no substituir el codi del callback per una ruta artificial per aconseguir 405. No provar POST amb signatures inventades.

## Correcció de codi

Els checkouts PACK/GRUP verificats que creen intents SIF llegien `SIF_REDSYS_MERCHANT_KEY` però combinaven el codi de comerç/terminal `REDSYS_*` (amb terminal per defecte 1). REGAL SIF signava amb el conjunt legacy, malgrat el callback natiu. Ara tot el trio canònic `SIF_REDSYS_MERCHANT_CODE`, `SIF_REDSYS_MERCHANT_KEY`, `SIF_REDSYS_TERMINAL` es valida abans de reservar un intent, juntament amb el host esperat. PACK/GRUP qualifica l'OpenSSL V1 amb el guard local existent; REGAL comprova AES V2. Mateixes versions de signatures, fonts econòmiques, import, política d'entorn i gates. Els checkouts genuïnament legacy separats i l'excepció CURS DEV no es modifiquen. No es canvien fitxers de codi ni inventari INTRANET.

## Un informe privat per verificar al hosting PAY PROD

Promoció selectiva dels fitxers modificats:

| Host | Origen | Destí |
|---|---|---|
| WEB | web/public/pagina_efectuar_pagament_grup_automatic.php | DocumentRoot WEB/pagina_efectuar_pagament_grup_automatic.php |
| WEB | web/public/pagina_efectuar_pagament_regal_sif.php | DocumentRoot WEB/pagina_efectuar_pagament_regal_sif.php |
| PAY | sif/private/checkout-release/pagina_efectuar_pagament_grup_automatic.php | htdocs/private/checkout-release/pagina_efectuar_pagament_grup_automatic.php |
| PAY | sif/private/checkout-release/pagina_efectuar_pagament_regal_sif.php | htdocs/private/checkout-release/pagina_efectuar_pagament_regal_sif.php |
| PAY | sif/private/checkout-release/release-manifest.json | htdocs/private/checkout-release/release-manifest.json |
| PAY | sif/scripts/comvive-production-services-readiness.php | htdocs/scripts/comvive-production-services-readiness.php |

El cron privat de PAY ha d'executar **una vegada** el fitxer htdocs/scripts/comvive-production-services-readiness.php amb l'intèrpret PHP 8.2+ que ja utilitza el hosting. Cap argument ni flag; no executar workers reals. Informe `htdocs/private/logs/production-services-readiness-last.json` (fallback `htdocs/private/production-services-readiness-last.json`, també stdout). Només aquest JSON es desa; les consultes de perfils WEB són limitades i en transacció READ ONLY i rollback. No mostra VALOR, adreces, contrasenyes, identificadors d'alumnes ni claus.

- Release: integritat canònica de la còpia privada, hashes de fitxers de codi per contrastar amb Git.
- Redsys: callback file, trio canònic, gateway i callback exactes, prerequisits V1/V2, GET de callback esperant 405/Allow POST, connexió TLS al banc sense cap HTTP ni paràmetre de pagament.
- SMTP: PHPMailer i TLS, ajustos runtime de CURS, perfils originals WEB params a la connexió definida al runtime PAY, EHLO/STARTTLS/QUIT als dos hosts corporatius fixos. Sense AUTH ni enviament. No prova credencial efectiva Comvive o acceptació de missatges.
- PDF: factory real de l'engine fiscal, recursos necessaris per l'engine tFPDF, comprovació del directori privat de custòdia. Sense render/fitxer fiscal ni reservat de feina.
- Informe false per qualsevol precondició necessària absent. El JSON no concedeix autorització de producció ni acredita connexió SMTP des dels altres hosts WEB/INTRANET. Mantenir gates i recursos aprovats.

## Evidència local

PHP 8.3 WASM: UC016 47/47 i 24/24, Redsys gateway 23/23, FAC036, UC004 25/25, diagnòstic 10 proves no xarxa/BD; Node UC016 origin wiring 15/15, identitat i paritat WEB/PAY. Lint dels PHP modificats. Els dos tests de wiring UC016 tenien literals obsolets del layout i del text d'error; s'han actualitzat a la ruta/helper i missatge real sense relaxar inhibicions. No s'ha executat el nou cron a PROD ni provat cap transacció/SMTP autenticat/PDF fiscal localment.

## Revalidació posterior a la pujada completa (31/12/2026)

La responsable confirma que ja ha penjat tots els fitxers. S'ha repetit el control extern amb peticions GET/HEAD sense POST, paràmetres bancaris, tokens o credencials. Mostra rebuda a les 06:08 UTC, sobre el codi revisat de `main` `9f0f721168f098380ec2e3c89765d33048e5a11e` (inclou PR #3031).

| Comprovació | Resultat extern |
|---|---|
| PAY, WEB, INTRANET — portada HTTPS | HTTP 200; TLS verificat |
| PAY `/api/redsys/callback.php` — GET sense ordre | **HTTP 405, Allow: POST**; Cache-Control privat/no-store |
| PAY `/pagaments/`, `/robots.txt` | HTTP 200 |
| PAY `/private/checkout-release/release-manifest.json` | HEAD 404 |
| PAY `/private/documents/` | HEAD 404 |
| PAY `/vendor/phpmailer/src/PHPMailer.php` | HEAD 404 |
| PAY `/scripts/comvive-production-services-readiness.php` | HEAD 404 |
| PAY `/config/sif.php` | HEAD 404 |

El bloqueig públic HTTP 404 anterior del callback queda **resolt segons la resposta observada**. No cal modificar DocumentRoot o rutes a partir de l'evidència anterior. Això no acredita una notificació POST signada, configuració/credencial bancària, una connexió de sortida del hosting o la identitat de tots els fitxers privats. La resposta negativa dels cinc paths comprova només el perímetre públic observat.

Repetides 14 suites focals locals sense BD o xarxa de negoci: identitat i paritat de mirall, UC016 15/15 + 47/47 + 24/24, UC088, Redsys gateway 23/23, UC1764 precedència, diagnòstic 10/10, MailConfig global i release (13 hashes), UC058 perfils WEB, cron scopes, FAC036 i UC004 25/25. Totes han finalitzat correctament; no s'han detectat noves correccions de codi d'aquests circuits. Les proves de perfils són sintètiques, no els perfils reals del hosting.

**Pendent de tancar:** rebre/revisar `production-services-readiness-last.json` del cron privat ja lliurat (PR #3031). Sense l'informe no es poden acreditar els prerequisits criptogràfics i configuració efectiva Redsys, STARTTLS de PAY, SMTP i els perfils WEB, ni el motor fiscal PDF, assets i arrel de custòdia real. Els controls locals no impliquen autorització d'activació, prova de lliurament SMTP o render d'una factura. No es demana una nova pujada de codi, no es canvien flags, no s'executen migracions, pagaments o enviaments.

## Primer informe real del cron i diagnòstic V2 (31/12/2026)

Informe adjunt de PAY PROD amb `timestamp_utc=2026-12-31T06:12:01+00:00`: `scope=PAY_PROD_SERVICES_READINESS_V1`, `ok=false`, `environment_verified=false`, seccions release/Redsys/SMTP/PDF i hashes buides, `report_written_to=PRIVATE_LOGS`. El fitxer i l'execució del cron estan acreditats; els serveis NO s'han arribat a comprovar. Meriem confirma que al runtime privat de PAY PROD hi ha `SIF_ENV="production"`. No inferim quin fitxer ha llegit el cron ni modifiquem la identitat de PAY o cap gate per fer passar la comprovació.

El diagnòstic V2 del mateix script registra abans/després del bootstrap:
- `ini_source` (EXPLICIT, APPLICATION_DEFAULT, PARENT_DEFAULT, AMBIGUOUS_DEFAULT o NONE), estat de lectura i presència dels candidats per defecte segons la mateixa precedència que el carregador real.
- `ini_environment`, `process_environment_before`, `process_environment_after` i `config_environment` amb etiquetes tancades; no hi ha paths absoluts, contingut INI, adreces, secrets ni valors desconeguts recuperables.
- marcador d'inicialització, PHP/SAPI i hashes únicament de codi de bootstrap (mai del runtime privat).
- codis diferenciats `RUNTIME_ENVIRONMENT_MISSING`, `RUNTIME_ENVIRONMENT_NOT_PRODUCTION`, `RUNTIME_INI_ENVIRONMENT_NOT_APPLIED`, `CONFIG_ENVIRONMENT_MISMATCH`, o error fix de bootstrap (INI ambigu/invàlid/il·legible). Es mantenen exactes la doble comprovació PROD i la denegació de les connexions en cas de discrepància; cap assignació d'entorn ni relaxació de gates.

**Única pujada necessària:** `sif/scripts/comvive-production-services-readiness.php` → `htdocs/scripts/comvive-production-services-readiness.php`. Tornar a executar aquest diagnòstic puntual, no els workers de `scripts/cron/`; el JSON conserva el mateix nom i ubicació privada i ara ha de dur `scope=PAY_PROD_SERVICES_READINESS_V2`. El fix no pressuposa que el runtime sigui erroni. Si l'INI indica production però no s'aplica, contrastarem els hashes del carregador i configuració desplegats per determinar el punt real. Si la selecció explícita és diferent o manca l'INI, corregir només la ruta/configuració de cron que la responsable acrediti; mai forçar `putenv('SIF_ENV=production')` ni copiar secrets entre hosts.

22 comprovacions focals locals PASS amb PHP 8.3 WASM, incloent la lectura del carregador real amb INI sintètic, ambigüitat, override explícit absent, discrepàncies, redacció de valors i absència de probes fora de PROD. Lint PHP PASS; encara no s'ha executat V2 al hosting. Cap pagament, enviament, document fiscal, escriptura de negoci, migració o flag.

## Informes reals V2 i diagnòstic de sintaxi V3 (31/12/2026)

- 06:37:01 UTC: `APPLICATION_DEFAULT`, `READABLE_INI`, entorn declarat/importat/configurat `development`, `RUNTIME_ENVIRONMENT_NOT_PRODUCTION`. El carregador es va inicialitzar; no es va provar cap servei.
- 06:42:01 UTC: el mateix origen i hashes de codi, però `INVALID_INI`, `RUNTIME_INI_INVALID`, entorn no importat. No es pot determinar el contingut o la causa exacta de l'error sense el número de línia. No es modifica el runtime ni s'eludeix la comprovació.
- V3 captura únicament el número de línia numèric del parser PHP (`environment.ini_parse_error_line`, `null` si PHP no el proporciona), mai el missatge complet, el path o les dades privades. Restaura el gestor d'errors anterior i evita inicialitzar la configuració si l'INI és invàlid, ambigu o il·legible. 26 proves locals PASS i lint PASS; el hosting encara ha d'executar V3.
- Pujar només `sif/scripts/comvive-production-services-readiness.php` a `htdocs/scripts/` i repetir el cron puntual. Si torna `RUNTIME_INI_INVALID`, revisar la línia indicada i l'anterior al fitxer privat original, sense compartir-ne secrets. El JSON manté ubicació i nom (`PAY_PROD_SERVICES_READINESS_V3`). Les comprovacions reals de Redsys, SMTP i PDF continuen pendents. Cap flag, migració, pagament o enviament.

## Informe V3 després de corregir l'INI i diagnòstic V4 (31/12/2026)

06:49:01 UTC: `ini_parse_error_line=86`. 06:51:02 UTC: `READABLE_INI`, entorn declarat/importat `production`, carregador inicialitzat; `BOOTSTRAP_NOT_READY`, configuració no disponible al report, sense resultats de serveis. Els hashes del config i loader corresponen al codi local amb CRLF; autoload coincideix byte a byte. El report V3 no identifica el Throwable, ni permet distingir la càrrega de configuració d'un error posterior; no s'assumeix la causa concreta.

V4 diferencia `RUNTIME_INI`, `AUTOLOAD`, `CONFIG` i `SERVICE_CHECKS`; retorna exclusivament codis fixos dels guards reals (credencials/BD, flags, retry/backoff o dependència absent) i fitxer/línia de codi pertanyents a una llista tancada. Comprova la sintaxi dels cinc paràmetres fiscals/retorn sense imprimir valors; inclou hashes/presència de les dues dependències de configuració. Descripcions arbitràries d'excepcions, traces, secrets i paths absoluts romanen ocults. No modifica `config/sif.php`, els guards, el runtime ni cap flag. 34 proves locals PASS, incloses excepcions generades pel config real amb credencials sintètiques sense PDO ni serveis, i lint PASS. Pujar únicament el mateix diagnòstic privat a PAY PROD i executar-lo (`PAY_PROD_SERVICES_READINESS_V4`). Verificació real de serveis pendent; cap pagament, enviament, migració o activació.

## Primera comprovació completa al servidor i correccions V5 (31/12/2026)

07:02:01 UTC: `SIF_DB_WRONG_ENVIRONMENT_DB`; 07:04:01 UTC: `SIF_DB_WRONG_ENVIRONMENT_LEGACY_INTRANET_DB`; 07:06:02 UTC: runtime/config `production`, `environment_verified=true`, `stage=COMPLETE`, `ok=false`, autorització PROD false. Les validacions de configuració ja passen i no s'han canviat les fronteres de BD. El report no acredita una connexió de totes tres BD.

- Redsys: tots els checks del report PASS (presència configuració, cripto local V1/V2, GET callback 405 Allow POST, TLS bancari). No s'ha autenticat una transacció amb el banc ni validat una notificació POST real.
- Checkout: arrel privada trobada, integritat exacta FAIL. Els hashes del CURS, GRUP, REGAL i manifest observats corresponen a la revisió anterior `69facd25985a` amb CRLF; CURS encara coincideix amb codi actual normalitzant només els salts de línia, GRUP/REGAL/manifest no. Receptor no coincideix amb els bytes actuals ni els CRLF equivalents. També callback, config/loader, layout tFPDF i engine coincideixen amb codi actual traspassat a CRLF. Per restaurar la integritat cal la release privada **completa de main, bytes originals LF i transferència binària**, incloent recursos/manifest; no recalcular el manifest a partir del servidor ni acceptar arbitràriament CRLF. Conservar fitxers de runtime privat fora de la release. No eliminar fitxers del hosting per inferència.
- SMTP: PHPMailer i STARTTLS a Workspace i Comvive PASS. `scripts/process-course-notification-outbox.php` manca en ruta canònica, exigida pel wrapper de cron; pujar des de `sif/scripts/` a `htdocs/scripts/` (no és la ruta del cron programat). Config SMTP SIF i 4 perfils de WEB no acreditats, no inferir si és falta de configuració, connexió, autorització o valors. V5 informa camps de presència/validesa i estat del lector/perfil sense exposar adreces, credencials, VALOR o errors PDO. Workspace usa relay TLS sense AUTH si el remitent corporatiu aprovat és del domini prisma.cat; Comvive requereix compte del domini formacio.prisma.cat i clau pròpia. No seleccionar un remitent nou ni activar flags.
- PDF: motor configurat tFPDF, logo i arrel de custòdia PASS; engine fiscal FAIL i Roboto Regular/Bold no llegibles. Pujar a `htdocs/private/assets/fonts/` els TTF Roboto originals per al disseny fiscal (recurs privat no versionat), comprovar `htdocs/vendor/tfpdf/tfpdf.php` i `htdocs/vendor/tfpdf/font/unifont/{ttfonts.php,DejaVuSans.ttf,DejaVuSans-Bold.ttf}` o les rutes equivalents explícites del runtime. V5 comprova cada dependència i extensions DOM/mbstring/zlib. No renderitza un document.

V5 (`PAY_PROD_SERVICES_READINESS_V5`) també exigeix la presència real del consumidor de CURS en `ok`, manté la verificació de bytes exacta i separa errors del lector WEB dels perfils absents/duplicats/mal formats. Reporta comptadors d'integritat sense noms inesperats. 44 comprovacions locals PASS amb PHP WASM i lint PASS, sense BD real, banc, SMTP auth/enviament, PDF, migracions o flags. Tornar a pujar només el diagnòstic modificat i els recursos de desplegament indicats; repetir un únic cron privat. No cal executar cap worker ni activar cap flag. NO GO fins a resoldre els prerequisits pendents.
