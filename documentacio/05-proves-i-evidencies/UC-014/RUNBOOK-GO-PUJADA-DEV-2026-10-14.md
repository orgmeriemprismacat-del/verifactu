# UC-014 — GO de publicació **a DEV per fer proves**, separat de producció

**Data:** 14/10/2026. **Abast:** WEB-DEV (`web-dev.prisma.cat`, `web_dev`) + PAY-DEV (`pay-dev.prisma.cat`, `sif_dev`). NO autoritza canviar `web_pre`, `gestio`, `web` PROD ni `factures` PROD. El GO d'aquest runbook és **per carregar el codi de prova**; els passos HTTP de cobrament només s'autoritzen després de superar els gates. No s'han executat probes sobre el hosting des d'aquest repositori.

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
WEB_DEV_SMTP_MODE=mock
WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED=0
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

Les credencials de BD, claus HMAC i Redsys **van en configuració privada del hosting**; no posar-les en fitxers públics ni compartir-les en evidències. `WEB_DEV_SMTP_MODE=mock` fa que les crides internes/posteriors existeixin en el mateix ordre, però no envia cap missatge real ni afirma lliurament. Opcionalment `sink` redirigeix **només** a `127.0.0.1:1025` per capturar correus amb un servei local. No canviar a SMTP PrisMa en DEV.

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
2. **Alta normal sense Redsys:** després del preflight verd, activar **només** `WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED=1` a WEB-DEV, amb `WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED=0`. Fer una inscripció de dades sintètiques sense descompte promocional; comprovar `inscripcions.IDPAG` únic per operació, `A_PAGAR` coherent i que el mock SMTP no hagi enviat cap correu.
3. **Preu manipulat i reintents:** provar un POST amb preu inferior i observar HTTP 409 **abans** de reservar nou IDPAG. Doble POST i timeout són encara escenaris de regressió **no certificats**: no assumir que l'alta és idempotent. Reconciliar manualment abans de reintentar qualsevol prova amb efecte.
4. **Promoció única:** només després de validar InnoDB, migracions, snapshot i lector SIF, provar un codi i dos intents de consum; assegurar `USED` i alta/snapshot atòmics. No activar ACUM=1, ni un codi amb ús real preexistent.
5. **Pagament i factura:** només després del preflight SIF, configuració Redsys test i prova controlada de callback, worker i sortida SMTP. Fer primer intents amb sandbox i no utilitzar targetes reals. El preflight SIF curs anterior `preflight-redsys-course.php` estava limitat a TEST/PRE; no interpretar la seva negativa a DEV com una fallada de pagament sense adaptar la política d'entorn.

## 5. Rollback

Apagar els flags WEB/SIF que s'hagin activat, deixar `WEB_DEV_SMTP_MODE=mock` i Redsys al sandbox, restaurar les còpies prèvies dels fitxers afectats i comprovar que `web_dev` i `sif_dev` es mantenen íntegres. Les migracions additives poden deixar instal·lades, però no eliminar taules amb instantànies ja referenciades per factures ni retallar el comptador d'`IDPAG`. Cap pas d'aquest runbook toca PRE o PROD.

**Estat al GitHub:** preparat per a proves per fases; **l'execució dels preflights sobre el hosting i els resultats HTTP/SMTP/Redsys encara s'han de registrar.** Només les respostes del servidor poden establir un GO de funcionament, no la mera fusió d'una PR.
