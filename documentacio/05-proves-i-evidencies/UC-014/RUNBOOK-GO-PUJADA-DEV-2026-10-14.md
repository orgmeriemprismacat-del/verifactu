## Diagnòstic ampliat de credencials i entorns (15/10/2026)

Després de la nova correcció, `sif/config/sif.php` rebutja a **DEV, PRE i PROD** qualsevol connexió fiscal sense les credencials completes o amb el nom de BD d'un altre entorn; l'antic fallback `sif_test` queda només per a `test` o `local`. Per als lectors WEB/INTRA que estiguin configurats, també verifica el nom de BD i que cada base física utilitzi una contrasenya pròpia.

Al navegador, després de publicar el `main` nou i usar el token de `https://pay-dev.prisma.cat/api/dev-course-preflight.php`, revisa:

- `database_config_loadable` i `configuration_error_code`: si no carrega, el codi és segur i no conté contrasenyes;
- `sif_dev_connects`, `web_dev_connects` i `sif_and_web_passwords_distinct` per a l'alta de CURS;
- `intra_dev_connects`, `three_database_passwords_distinct` i `GO_INTRANET_DB_READ_DEV` per a proves que necessitin la connexió INTRA, sense bloquejar CURS si INTRA està pendent;
- `GO_INTERNAL_SIF_SMOKE_DEV` per confirmar que WEB i SIF estan preparats per a proves internes de només lectura.

Cap prova pot suplantar una BD absent amb les credencials d'una altra. **No posis contrasenyes al navegador, al repositori ni al xat.** Els secrets només van al fitxer privat de l'host PAY/WEB corresponent.

---

## Confirmació de contrasenyes diferents per BD (15/10/2026)

**Cada BD té una contrasenya pròpia**, i cada host carrega la seva configuració privada. No existeix cap contrasenya universal de DEV/PRE/PROD.

En el panell privat de **WEB-DEV**: `WEB_DB_NAME=web_dev` es connecta amb `WEB_DB_USER` i `WEB_DB_PASSWORD` de **web_dev**.

En el fitxer **PAY-DEV** `htdocs/private/config/runtime-secrets.ini` hi ha **tres jocs independents**:

```ini
; SIF fiscal, BD sif_dev
SIF_DB_DSN="mysql:host=<host-sif>;dbname=sif_dev;charset=utf8mb4"
SIF_DB_USER="<usuari-sif-dev>"
SIF_DB_PASSWORD="<contrasenya-exclusiva-sif_dev>"

; Lectura WEB, BD web_dev (pot tenir un usuari de lectura propi)
SIF_LEGACY_DB_DSN="mysql:host=<host-web>;dbname=web_dev;charset=utf8mb4"
SIF_LEGACY_DB_USER="<usuari-lector-web-dev>"
SIF_LEGACY_DB_PASSWORD="<contrasenya-exclusiva-web_dev-reader>"

; Lectura Intranet, BD intra_dev
SIF_LEGACY_INTRANET_DB_DSN="mysql:host=<host-intra>;dbname=intra_dev;charset=utf8mb4"
SIF_LEGACY_INTRANET_DB_USER="<usuari-lector-intra-dev>"
SIF_LEGACY_INTRANET_DB_PASSWORD="<contrasenya-exclusiva-intra_dev-reader>"
```

A PRE i PROD s'emplenen **altres fitxers privats**, amb les credencials corresponents a `sif_pre/web_pre/intra_pre` i `factures/gestio/intranet_prisma` respectivament. Els marcadors són només orientatius: no copiar literalment contrasenyes ni revelar-les al xat, GitHub o al navegador.

El diagnòstic WEB informa `web_dev_password_configured`. El PAY carrega el seu fitxer privat abans de consultar les variables i informa `sif_dev_password_configured`, `web_dev_reader_password_configured`, `intra_dev_reader_password_configured`, `sif_and_web_passwords_distinct`, `three_database_passwords_distinct` i el resultat de connectivitat, **sense exposar secrets**. Per a la prova CURS es requereix SIF i WEB correctes; la connexió intranet és informativa i s'ha de validar abans de provar funcionalitats d'intranet. No assumir `GO` si falla qualsevol connexió requerida.

---

## Activació de proves WEB-DEV — 15/10/2026

La responsable ha sol·licitat **activar el circuit nou per fer proves**. Des de la branca d'activació, quan el servidor és `SIF_ENV=development` i `WEB_DB_NAME=web_dev`:

- El validador de preu autoritatiu UC-014 està **ON per defecte** si `WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED` no està configurat o és `1`.
- La vista fictícia de saldo de 35,00 € està **ON per defecte** a DEV si `WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED` no està configurat o és `1`.
- `WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED=0` desactiva immediatament el validador nou i retorna a l'alta legacy amb el control AP anterior. `WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED=0` oculta la simulació.
- A PRE/PROD, la política anterior de preus continua requerint `WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED=1` explícit; la vista de saldo fictici **mai** apareix fora de DEV.
- El saldo real segueix impedit al navegador i al servidor. Les promocions només es poden confirmar si existeix evidència fiscal WEB–SIF i `WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED=1`; no s'habilita automàticament. `SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED`, `SIF_REDSYS_COURSE_CUTOVER_ENABLED` i `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED` **no s'activen**.

**Sense Bash:** després de penjar el nou `main` per FTP, obre `https://web-dev.prisma.cat/ajax/dev-course-preflight.php` i introdueix el token privat de DEV. Els camps `new_pricing_effectively_enabled` i `credit_preview_effectively_enabled` han de ser `true`. Per provar l'alta normal també cal `GO_NORMAL_ENROLLMENT_SMOKE_DEV=true`; sense aquest gate no facis cap prova amb efectes.

Aquesta activació és **de codi a DEV**, no un desplegament ni una configuració efectiva de Comvive des d'aquest xat. Si a Comvive encara està configurat el flag `=0`, cal canviar-lo a `=1` o retirar-lo al panell privat del servidor; si no, la configuració explícita continua guanyant.

---

## Revisió del paquet FTP de `main` — 14/10/2026

**No s'ha de copiar l'arrel sencera del repositori** al DocumentRoot amb FileZilla. `original/`, `codi-drive/`, `documentacio/`, `00-control/`, `.github/`, `tests/` i dumps SQL no són pàgines a publicar. La WEB i PAY tenen arbres i hosts diferents, tal com recull `AGENTS.md`.

Durant la revisió del manifest de `sif/scripts/build-pay-dev-overlay.cjs` es van detectar **84 fitxers de SIF runtime** (57 PHP de src, 4 endpoints i 23 migracions versionades) que el manifest no incloïa. La PR de correcció els afegeix a `sif/config/pay-domain-deployment.json`, així com les dependències UC-014 que faltaven per al paquet FTP. **Això corregeix l'inventari, no executa cap migració sobre `sif_dev` o `web_dev`.**

**SUPERADA PER la decisió DEC-UC014-PAY-PHPMAILER-2026-10-14-04:** el worker `sif/scripts/process-course-notification-outbox.php` ja **no** carrega PHPMailer des de WEB ni de `private/checkout-release/`. PAY manté una còpia pròpia byte a byte amb `web/vendor/phpmailer/` sota `sif/vendor/phpmailer/`, inclosa la llicència, i la publica al servidor com `htdocs/vendor/phpmailer/` (fora de `htdocs/public`). `sif/scripts/preflight-uc014-dev.php` comprova aquesta ruta del PAY i les **nou taules SIF essencials** abans dels gates de proves de notificacions.

**Ordre mínim abans de la pujada:**
1. Confirmar que es descarrega el `main` amb la correcció del manifest i del worker, no una còpia ZIP antiga. Fer backup de WEB-DEV i PAY-DEV.
2. Publicar `web/` com a codi WEB del seu entorn; els dependències/fitxers del PAY privat van sota `htdocs/private/checkout-release/`. Publicar `sif/src`, `sif/config` (sense sobreescriure secrets), `sif/scripts` i `sif/public` segons l'arrel plana documentada. No crear `htdocs/public/public` ni `htdocs/sif`.
3. NO pujar `sif/database`, `web/database` ni dumps SQL al DocumentRoot. Les migracions s'apliquen per separat via administrador BD i amb backup, mai per simple FTP.
4. **Sense Bash:** pujar els dos diagnòstics autenticats i obtenir els JSON al navegador. Comprovar `sif_course_mailer_ftp_dependencies_present=true`, les nou `sif_table_*` i els `GO_*` pertinents. En cas de qualsevol `false` crític, no provar Redsys ni alta real.
5. Els flags nous WEB/SIF segueixen OFF fins verificar la base, el callback, l'SMTP QA i el sandbox. Després de proves, retirar els endpoints temporals i tokens.

**Evidència limitada:** inventari comparat amb l'arbre GitHub del `main` revisat sense fitxers runtime SIF declarats pendents. `php -l`, les comprovacions del release empaquetat, fitxers FTP reals i integració de servidor encara requereixen resultat del procés de desplegament; no es pot prometre absència de tots els errors d'execució només per inspecció de GitHub.

---

# UC-014 — Proves sense Bash: Redsys centralitzat i correus reals redirigits (14/10/2026)

**Objectiu:** fer proves des de navegador/FTP/panell de hosting, sense SSH ni Bash. **No és** un GO de diners reals ni de facturació productiva.


### PHPMailer propi a PAY (independent de WEB)

Per a PAY-DEV, el conjunt de cinc fitxers del repositori es copia tal qual:

```text
sif/vendor/phpmailer/LICENSE                 → htdocs/vendor/phpmailer/LICENSE
sif/vendor/phpmailer/src/Exception.php      → htdocs/vendor/phpmailer/src/Exception.php
sif/vendor/phpmailer/src/OAuthTokenProvider.php → htdocs/vendor/phpmailer/src/OAuthTokenProvider.php
sif/vendor/phpmailer/src/PHPMailer.php      → htdocs/vendor/phpmailer/src/PHPMailer.php
sif/vendor/phpmailer/src/SMTP.php           → htdocs/vendor/phpmailer/src/SMTP.php
```

No s'ha de copiar PHPMailer a `htdocs/public/`; el worker de notificacions de CURS fa `require_once` únicament de `htdocs/vendor/phpmailer/src`. La WEB continua disposant de la seva pròpia còpia `web/vendor/phpmailer/` per a les seves pàgines, sense canviar-ne el funcionament. Les versions són idèntiques en aquest tall i els tests en comproven la igualtat de bytes. En actualitzacions futures s'han de revisar i actualitzar conjuntament.

## Les URL de Redsys
L'únic selector actiu de redirecció WEB/PAY és `web/inc/CourseRedsysGatewayGuard.php`, que tria per `SIF_ENV`. S'hi mantenen anotades les dues URL oficials:
- **Proves DEV/TEST/PRE**: `https://sis-t.redsys.es:25443/sis/realizarPago`
- **Producció (preservada al codi, no habilitada a DEV)**: `https://sis.redsys.es/sis/realizarPago`

El selector comprova també els valors opcionals `REDSYS_GATEWAY_URL` i `SIF_REDSYS_PAYMENT_URL` si són configurats i els rebutja si no coincideixen amb l'entorn. Ja no hi ha fallback silenciós de PACK/GRUP al gateway productiu; CURS, PACK/GRUP, REGAL legacy, REGAL SIF i TALLER utilitzen el selector comú. **Això unifica la URL de redirecció; el SIF segueix sent l'autoritat de l'intent, l'import, DS_ORDER, callback, pagament, document i conciliació quan cada circuit té el seu cutover SIF habilitat i verificat. No vol dir que els cinc circuits estiguin tots migrats al SIF:** TALLER encara és un circuit legacy de sandbox.

## Correus reals, només a la bústia de proves
A `web-dev.prisma.cat`:
```dotenv
SIF_ENV=development
WEB_DEV_SMTP_MODE=redirect
WEB_DEV_SMTP_TEST_RECIPIENT=EL_TEU_CORREU_DE_PROVES
```
A `pay-dev.prisma.cat`, per als correus de confirmació de pagament de CURS del worker SIF:
```dotenv
SIF_ENV=development
SIF_DEV_SMTP_TEST_RECIPIENT=EL_TEU_CORREU_DE_PROVES
```
El correu de proves l'has de configurar tu amb una adreça vàlida sota configuració **privada** del hosting (no al GitHub). El mode `redirect` envia amb l'SMTP existent, canvia **només la destinació** a la bústia de proves, prefixa l'assumpte amb `DEV` i afegeix el destinatari original al cos per a comprovació. No envia cap còpia ni reply-to a l'alumne; en DEV l'absència d'una adreça de prova falla abans de reservar IDPAG. **No provar amb dades personals reals d'alumnes**. El primer correu intern segueix abans de l'INSERT; l'alumne només després. Una fallada SMTP no justifica repetir cobraments.

## Sense terminal: dues pàgines de diagnòstic autenticades
Afegeix al panell de variables privades un token aleatori llarg (almenys 32 caràcters) per a cada host, amb valors diferents:
```dotenv
WEB_DEV_PREFLIGHT_TOKEN=UN_TOKEN_ALEATORI_LLARG
SIF_DEV_PREFLIGHT_TOKEN=UN_ALTRE_TOKEN_ALEATORI_LLARG
```
Puja les pàgines de diagnòstic amb FTP i visita:
- **WEB:** `https://web-dev.prisma.cat/ajax/dev-course-preflight.php`
- **PAY/SIF:** `https://pay-dev.prisma.cat/api/dev-course-preflight.php`

La pàgina només mostra un formulari que accepta el token per **POST**, no per URL; és només de lectura. Mostra el resultat JSON de les comprovacions de BD, motors, configuració i gates. No exposa contrasenyes ni claus. Cal retirar aquests **dos endpoints temporals** del DocumentRoot un cop finalitzades les proves. Tenen restricció estricta a `SIF_ENV=development` i al host DEV corresponent.

Els scripts CLI subjacents continuen existint, però **no has de tenir accés a Bash per utilitzar aquests dos diagnòstics**.

## Què significa GO?
- **GO-PUJADA-DEV:** es pot copiar el codi als hosts DEV després de còpia dels fitxers i comprovació de l'entorn. Encara no és un resultat verificat d'execució en el teu hosting.
- **GO-INSCRIPCIÓ-DEV:** només si el diagnòstic WEB indica `GO_NORMAL_ENROLLMENT_SMOKE_DEV=true`; prova amb registre sintètic, correus de proves i comprovació de persistència d'IDPAG.
- **GO-PAGAMENT-TEST:** requereix validació addicional de Redsys sandbox, callback/worker, SIF i facturació; el gate `GO_REDSYS_SANDBOX_CONFIGURATION_ONLY` no és una garantia de cobrament E2E.
- **NO-GO** de saldo real i producció mentre no hi hagi validació fiscal/econòmica i proves.

**Nota:** una prova de correu de pagament SIF exigeix que el worker estigui executant-se al PAY de proves (cron o servei del panell d'hosting); el formulari de diagnòstic no l'executa ni marca una notificació com a enviada.

---

# UC-014 — GO de publicació **a DEV per fer proves**, separat de producció

**Data:** 14/10/2026. **Abast:** WEB-DEV (`web-dev.prisma.cat`, `web_dev`) + PAY-DEV (`pay-dev.prisma.cat`, `sif_dev`). NO autoritza canviar `web_pre`, `gestio`, `web` PROD ni `factures` PROD. El GO d'aquest runbook és **per carregar el codi de prova**; els passos HTTP de cobrament només s'autoritzen després de superar els gates. No s'han executat probes sobre el hosting des d'aquest repositori.


> **Sense Bash:** els exemples de `php -l` i PHP CLI de la secció històrica següent són opcionals per a qui tingui terminal o un executor PHP administrat. Per a aquest hosting, fes servir **les dues pàgines web de diagnòstic tokenitzades** de l'apartat inicial. Cal configurar les variables privades del hosting i pujar els dos endpoints amb FTP. Els diagnòstics no fan pagaments ni envien correus; la prova real d'una alta amb correu es fa des del formulari WEB-DEV.

## 0. Preparació i reversibilitat

- Validar dominis exactes, `SIF_ENV=development` als dos hosts, `WEB_DB_NAME=web_dev`, `SIF_DB_DSN` a `sif_dev` i `SIF_LEGACY_DB_DSN` a `web_dev`. **No reutilitzar secrets de producció**.
- Fer còpia dels fitxers WEB/PAY que se substituiran, més backup coherent de `web_dev` i `sif_dev`. No sobreescriure els directoris privats `htdocs/private`, `config` de secrets ni cap dump del 13/10.
- Restringir els dominis DEV a personal de proves, i utilitzar fitxes sintètiques i correus `.test`, mai dades d'alumnes reals. Confirma l'accés del servidor a PHP 8.2+ i les extensions `mysqli`, `pdo_mysql`, `openssl`.
- La WEB pot executar les proves de formulari sense crear un cobrament: saldo en simulació i Redsys apuntant només al sandbox.

## 1. Fitxers a publicar

**A WEB-DEV, conservant l'estructura `web/` de l'aplicació** (la carpeta física exacta depèn del DocumentRoot WEB, que cal confirmar al hosting):

- `web/ajax/enviarInscripcio.php`, `web/ajax/obtenirCodisPromo.php`, `web/InscripcioCurs.php`, `web/js1619773569/mostrarInscripcions.min.js`.
- `web/inc/CourseRegistrationPriceGuard.php`, `web/inc/CourseRegistrationPromotionGuard.php`, `web/inc/CourseRedsysGatewayGuard.php`, `web/MailSMTPComvive.php`.
- `web/pagina_efectuar_pagament_automatic.php` si és la versió real que el PAY serveix en el seu front de pagament. Verificar la ruta HTTP efectiva i l'overlay actual; no pressuposis que els fitxers de `web/` i `sif/public/` són el mateix DocumentRoot.
- `web/scripts/preflight-course-dev.php` només per **CLI** (retorna 404 en HTTP); preferiblement allotjar-lo fora del DocumentRoot accessible.
- Les proves `web/tests/course_redsys_gateway_guard_test.php`, `web/tests/course_dev_smtp_mock_test.php`, `web/tests/course_registration_price_guard_test.php`, `web/tests/course_credit_preview_test.cjs`, `web/tests/course_registration_price_guard_wiring_test.cjs` són per CLI. No executar el runner MySQL destructiu a `web_dev`.

**A PAY-DEV, arrel plana** `/furanet/sites/pay-dev.prisma.cat/web/htdocs` (confirmada anteriorment per l'equip): `sif/src/Repository/LegacyCourseSnapshotRepository.php` → `htdocs/src/Repository/`; `sif/scripts/preflight-uc014-dev.php` → `htdocs/scripts/`. Els fitxers `sif/public/` s'han de desplegar al **contingut de `htdocs/public/`**, mai `htdocs/public/public/`. Els directoris `src`, `config`, `scripts` i documents fiscals es mantenen fora de `htdocs/public`.

## 2. Configuració inicial DEV **sense diners reals**

**WEB-DEV:**

```dotenv
SIF_ENV=development
WEB_DB_NAME=web_dev
WEB_DEV_SMTP_MODE=redirect
WEB_DEV_SMTP_TEST_RECIPIENT=EL_TEU_CORREU_DE_PROVES
WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED=1
WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED=0
WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED=1
SIF_AEAT_MODE=disabled
SIF_AEAT_PRODUCTION_ENABLED=0
REDSYS_GATEWAY_URL=https://sis-t.redsys.es:25443/sis/realizarPago
SIF_REDSYS_EXPECTED_GATEWAY_HOST=sis-t.redsys.es
```

**PAY-DEV:**

```dotenv
SIF_ENV=development
SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED=0
SIF_AEAT_MODE=disabled
SIF_AEAT_PRODUCTION_ENABLED=0
REDSYS_GATEWAY_URL=https://sis-t.redsys.es:25443/sis/realizarPago
SIF_REDSYS_EXPECTED_GATEWAY_HOST=sis-t.redsys.es
SIF_REDSYS_COURSE_CUTOVER_ENABLED=0
SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0
```

Les credencials de BD, claus HMAC i Redsys **van en configuració privada del hosting**; no posar-les en fitxers públics ni compartir-les en evidències. `WEB_DEV_SMTP_MODE=redirect` fa que les crides internes/posteriors s'executin en el mateix ordre **i enviïn missatges reals només a la bústia de proves configurada**. Els enviaments només consten com a lliurats si el servidor SMTP els accepta. Opcionalment `sink` redirigeix **només** a `127.0.0.1:1025` per capturar correus amb un servei local. En mode `redirect` es manté l'SMTP configurat però es reescriu l'únic destinatari amb l'adreça de proves; mai s'envia a l'alumne.

## 3. Comprovacions sense efectes (GO gradual)

Des del **PHP CLI del hosting WEB-DEV**, amb el mateix entorn/configuració que serveix el web:

```bash
php -l web/ajax/enviarInscripcio.php
php -l web/InscripcioCurs.php
php -l web/MailSMTPComvive.php
php -l web/pagina_efectuar_pagament_automatic.php
php -l web/inc/CourseRegistrationPriceGuard.php
php -l web/inc/CourseRegistrationPromotionGuard.php
php -l web/inc/CourseRedsysGatewayGuard.php
php web/tests/course_redsys_gateway_guard_test.php
php web/tests/course_dev_smtp_mock_test.php
php web/tests/course_registration_price_guard_test.php
php web/scripts/preflight-course-dev.php
```

Si la WEB està publicada **sense** la carpeta contenidora `web/`, treure `web/` dels camins dels comandos. **No executar aquests scripts des d'una URL HTTP**. Amb FTP sense terminal, configurar si escau un job PHP CLI temporal mitjançant el panell del hosting, restringit a DEV, i retirar-lo després. Els resultats JSON no contenen dades personals ni contrasenyes.

Des del **PHP CLI de PAY-DEV** (raíz plana):

```bash
php -l src/Repository/LegacyCourseSnapshotRepository.php
php -l scripts/preflight-uc014-dev.php
php scripts/preflight-uc014-dev.php
```

**Lectura dels gates:**

- `GO_UPLOAD_CODE_DEV=true` permet l'**actualització de fitxers** en el DEV adequat, però no implica cap prova de cobrament.
- `GO_NORMAL_ENROLLMENT_SMOKE_DEV=true` requereix BD WEB connectada, taules i seqüència `IDPAG` correctes, i correus de DEV aïllats.
- `GO_PROMO_SMOKE_DEV=true` exigeix a més `inscripcions`, `promocions` i `course_enrollment_pricing_snapshot` **InnoDB**, i confirmació fiscal. No activar només per aconseguir un valor `true`.
- `GO_REDSYS_SANDBOX_CONFIGURATION_ONLY=true` significa que l'endpoint apunta al sandbox i les rutes concorden. **No** certifica el callback, la factura ni el cobrament.
- El gate PAY `GO_INTERNAL_SIF_SMOKE_DEV` exigeix taules SIF, accés al WEB i cadenes fiscal/econòmica preparades.
- Els gates `GO_REAL_CREDIT_SPENDING` i `GO_PRODUCTION` continuen sempre a `false` mentre aquests recorreguts no estiguin qualificats.

Si falta `idpag_sequence`, fer backup i avaluar la migració ja integrada `web/database/migrations/2026_10_14_idpag_sequence.sql` (consolidació d'#886, checklist #887); **no inventar valors ni buidar registres**. La migració de `course_enrollment_pricing_snapshot` és additiva i només cal per a les promocions de la nova ruta. Consultar el preflight SQL read-only abans d'alterar MyISAM.

## 4. Proves funcionals, ordre recomanat

1. **WEB formulari DEV**: obrir alta normal, canviar edició, descomptes i codi; confirmar que el preu visible es recalcula. Activar la vista de saldo fictici de 35 €, provar 0 €, 20 €, 35 €, 35,01 €, imports excessius i canvis de preu. La casella de simulació marcada ha de bloquejar l'alta real; desmarcada no envia l'import fictici.
2. **Alta normal sense Redsys:** després del preflight verd, activar **només** `WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED=1` a WEB-DEV, amb `WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED=0`. Fer una inscripció de dades sintètiques sense descompte promocional; comprovar `inscripcions.IDPAG` únic per operació, `A_PAGAR` coherent i que els correus hagin arribat **només a l'adreça de proves**, mai al destinatari original.
3. **Preu manipulat i reintents:** provar un POST amb preu inferior i observar HTTP 409 **abans** de reservar nou IDPAG. Doble POST i timeout són encara escenaris de regressió **no certificats**: no assumir que l'alta és idempotent. Reconciliar manualment abans de reintentar qualsevol prova amb efecte.
4. **Promoció única:** només després de validar InnoDB, migracions, snapshot i lector SIF, provar un codi i dos intents de consum; assegurar `USED` i alta/snapshot atòmics. No activar ACUM=1, ni un codi amb ús real preexistent.
5. **Pagament i factura:** només després del preflight SIF, configuració Redsys test i prova controlada de callback, worker i sortida SMTP. Fer primer intents amb sandbox i no utilitzar targetes reals. El preflight SIF curs anterior `preflight-redsys-course.php` estava limitat a TEST/PRE; no interpretar la seva negativa a DEV com una fallada de pagament sense adaptar la política d'entorn.

## 5. Rollback

Apagar els flags WEB/SIF que s'hagin activat, mantenir `WEB_DEV_SMTP_MODE=redirect` amb `WEB_DEV_SMTP_TEST_RECIPIENT` configurat de forma privada i Redsys al sandbox, restaurar les còpies prèvies dels fitxers afectats i comprovar que `web_dev` i `sif_dev` es mantenen íntegres. Les migracions additives poden deixar instal·lades, però no eliminar taules amb instantànies ja referenciades per factures ni retallar el comptador d'`IDPAG`. Cap pas d'aquest runbook toca PRE o PROD.

**Estat al GitHub:** preparat per a proves per fases; **l'execució dels preflights sobre el hosting i els resultats HTTP/SMTP/Redsys encara s'han de registrar.** Només les respostes del servidor poden establir un GO de funcionament, no la mera fusió d'una PR.
