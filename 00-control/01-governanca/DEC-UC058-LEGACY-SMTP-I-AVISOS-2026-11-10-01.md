# DEC-UC058-LEGACY-SMTP-I-AVISOS-2026-11-10-01 — Autenticació DB de pagament i pluralitat d'avisos

**Data:** 10/11/2026
**Estat de decisió:** ACORDADA expressament per la responsable, amb la petició de recuperar l'SMTP original de BD i, després d'aclarir que faltaven els avisos interns i de pagament denegat, l'ordre explícita «doncs fes». Manté vigents les polítiques de no enviament directe dins el callback, no reemissió fiscal i redirecció DEV obligatòria a QA. Els correus de depuració que enviaven DNI/identificadors abans del pagament s'exclouen per seguretat.
**Estat de lliurament:** DOCUMENTAT i IMPLEMENTAT EN BRANCA pel lector SMTP CURS DEV, la producció de múltiples avisos de pagament acceptat/denegat, el compositor i consumidor privat idempotents, el diagnòstic i les proves sintètiques. NO EXECUTADES les suites PHP/MySQL/SMTP; NO VALIDAT WEB_DEV.params real ni hosting, NO DESPLEGAT. Cap cron ni mode ENQUEUE/SMTP activat.

## Evidència del codi original

`original/web/realitzaPagamentAutomatic.php`:
- Línies aproximades 446–460 i 840–855: `SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)`, `TIPUS='autentificacioPagament'`, `VALOR=username|password|nameUser`.
- `original/web/MailSMTPComvive.php`: SMTP host `prisma.cat`, port `587`, STARTTLS, `Username`/`Password` proporcionats a la crida i `From`/Reply-To derivats de l'autenticador.
- En cobrament acceptat: `Mail` natiu a `gestio@prisma.cat` i `suport.informatic@prisma.cat` amb resum intern; `MailSMTPComvive` a `resguard.gestio@formacio.prisma.cat` i a l'email del comprador amb confirmació de matrícula; `MailSMTPComvive` addicional a `secretaria@prisma.cat` si la matrícula era `M` i el saldo esdevé zero. A més, envia un correu de diagnòstic previ (fins i tot abans de confirmar pagament) i un d'error en exceptions; aquests dos són mala pràctica per a una migració segura, no s'han de copiar literalment.
- En denegació: `Mail` a Gestió i `MailSMTPComvive` a resguard intern i comprador, amb missatge de denegació independent. Una denegació **no crea CHARGE ni factura fiscal**.

## Correcció tècnica proposta, acotada a PAY-DEV

El codi canònic `sif/scripts/process-course-notification-outbox.php` només consulta avui `SIF_SMTP_*` en `buildMailer()`, mentre WEB-DEV conserva la taula `params` del sistema original quan la BD s'ha migrat íntegra. El preflight `PostPaymentPipelineInspector` declarava `smtp_settings_present=false` basant-se exclusivament en variables d'entorn; per això podia donar un fals negatiu respecte a la configuració original.

El nou `CoursePaymentLegacySmtpProfile` consulta **exclusivament amb PDO preparat, readonly** la font `web_dev.params` per al perfil de pagament vigent. Exigeix una sola fila activa, `VALOR` amb tres parts, compte SMTP vàlid, contrasenya no buida i nom. Confirma `DATABASE()=web_dev` per impedir una lectura accidental de la BD productiva. Sense fila, dues files vigents, esquema absent, format incorrecte o font equivocada: fail-closed; mai canvia un `SENDING`, no fa fallback silenciós a un altre usuari. Host `prisma.cat:587`/TLS com a l'original.

El worker privat recupera aquesta configuració **només després del CHARGE/ALTA/PDF prevalidats i abans del claim SMTP**; la redirecció de DEV a `SIF_DEV_SMTP_TEST_RECIPIENT` es manté obligatòria. El nou preflight informa de `smtp_credentials_source=WEB_PARAMS_AUTENTIFICACIO_PAGAMENT`, `smtp_settings_present` i `smtp_transport_verified=false`, sense exposar compte, clau o `VALOR`. PRE/PROD mantenen temporalment l'origen `SIF_SMTP_*` aprovat, sense canvis de transport.

**No s'han activat tasques ni SMTP.** La inspecció WEB_DEV real de `params` encara està pendent. El DEV no pot enviar cap correu si el perfil original no existeix o no és únic.

## Paritat de múltiples avisos: pendent i no confondre amb la configuració SMTP

La font d'autenticació d'un correu i **quants missatges funcionals genera un cobrament** són dues responsabilitats diferents. `CoursePaymentNotificationService` escriu una sola notificació fiscal per `DS_ORDER`, amb destinatari de facturació confirmat a PAY i adjunt PDF després d'AEAT ACCEPTED + document READY.

Per recuperar Gestió, Suport i resguard intern, cal definir **notificacions/outbox separades** amb idempotència per `DS_ORDER + tipus + destinatari`, font autoritzada i plantilles pròpies, no `addBCC()` al correu fiscal ni un `Mail()` directe des del callback. En DEV totes han d'anar **exclusivament** a la bústia QA, amb metadades que distingeixin el destinatari original; evitar dades personals excessives al diagnòstic. El canvi `M→1` amb deute liquidat ha de basar-se en evidència postcommit i no s'ha d'inferir d'un snapshot canviant. Denegacions bancàries són un tipus d'esdeveniment separat.

La paritat funcional d'avisos **està implementada en codi en aquesta branca**, però no provada ni desplegada. No afirmar que s'hagin enviat missatges reals, ni que el text HTML sigui idèntic al template original. L'enllaç de reintent en pagaments denegats no es reconstrueix a partir d'URL encriptades antigues: queda pendent integrar-lo amb un generador signat canònic abans d'afegir-lo al correu.

## Implementació de la distribució original (DEV only)

El planificador privat `CourseLegacyNoticeOutboxPlanner` consulta només testimonis **ja persistits**:
- **Aprovat:** `COURSE_PAYMENT_CONFIRMED` existent, notificación Redsys signada `VALIDATED` (resposta 0–99), `CHARGE CONFIRMED`, `course_payment_fiscal_link`, `payment_allocation` i factura `ISSUED`. Revalida el destinatari fiscal original via `CoursePaymentBillingRecipient`; no crea un altre correu fiscal al comprador, que ja l'obté pel canal canònic amb PDF.
- **Denegat:** `redsys_notifications.STATUS='ERROR'`, signatura vàlida, resposta almenys 100, intent original `CURS` i import coincident, sense `payment_transaction` ni enllaç fiscal per aquesta comanda. No crea factura ni CHARGE. El comprador es resol a partir de `inscription.CORREU` congelat en la intenció original; cap lectura del correu acadèmic mutable.
- **Morositat:** el codi `COURSE_TPV_MOROSITAT` només es prepara si la matrícula original tenia `INSC CURS='M'` i el snapshot de cobrament confirma `PAID` amb `remaining_after=0.00`.
- **Missatges independents:** `COURSE_TPV_GESTIO`, `COURSE_TPV_SUPORT`, `COURSE_TPV_RESGUARD`, `COURSE_TPV_MOROSITAT` condicional, i `COURSE_TPV_DENEGAT_{GESTIO,RESGUARD,COMPRADOR}`. Cada un té clau `NOTIFY|COURSE_LEGACY|<template>|ORDER:<DS_ORDER>` i `RECIPIENT_HASH` verificat. Els avisos interns no adjunten el PDF fiscal, reservat al destinatari de facturació.
- **Execució:** `comvive-course-legacy-notice-plan.php` i `comvive-course-legacy-notice-mail.php` només PHP CLI, privat PAY-DEV, separats del worker bancari. El primer és INSPECT sense escriptures si no existeix `SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED=1`; el segon no envia fins a `SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED=1` i compleix el gate genèric de QA. Tots dos tenen logs reduïts a `htdocs/private/logs/course-legacy-notice-{plan,mail}-last.json`.
- **No històric automàtic:** `SIF_COURSE_LEGACY_NOTICES_START_AT='YYYY-MM-DD HH:MM:SS'` és obligatori i s'ha de fixar explícitament després d'apagar les fonts originals paral·leles, per evitar nous correus de comandes que WEB ja hagués notificat. La selecció és limitada, avança després de les comandes completes i mai canvia `SENT`/`SENDING` a `PENDING`.
- **SMTP:** el transport reutilitza `NotificationPhpMailerTransport` i `NotificationOutboxDeliveryService`, amb el compte `web_dev.params.autentificacioPagament`. El worker genèric PACK/GRUP/REGAL **no pot reclamar** les plantilles CURS noves perquè requereixen un scope explícit separat. Tots els correus DEV van únicament a `SIF_DEV_SMTP_TEST_RECIPIENT` i els assumpte distingixen el rol original.

`PostPaymentPipelineInspector` mostra per DS_ORDER `legacy_internal_mail.statuses` i les dues flags DEV; no confirma l'enviament fins que el transport i l'outbox consten `SENT`. L'error de SMTP ambigu es manté com a `SENDING` per revisió, sense reintent automàtic.

## Controls abans del GO

- Verificar exclusivament a `WEB_DEV` l'existència de `params` i una sola fila activa `TIPUS=autentificacioPagament`, sense imprimir `VALOR`.
- Executar `php -l` de les classes i el worker, `php sif/tests/run-uc058-legacy-web-params-smtp-no-db.php`, `php sif/tests/run-uc014-postpayment-pipeline-offline.php`, les suites UC-058 i el preflight Comvive.
- Provar correu només després de AEAT TEST ACCEPTED + PDF READY + verificació destinatari; únicament a bústia QA.
- No tocar Redsys, crear altres CHARGE, reemetre factures ni reproduir correus d'error amb DNI o credencials.

## Traçabilitat

Codi: `sif/src/Service/CoursePaymentLegacySmtpProfile.php`, `sif/scripts/process-course-notification-outbox.php`, `sif/src/Service/PostPaymentPipelineInspector.php`; manifest PAY i test sintètic `sif/tests/run-uc058-legacy-web-params-smtp-no-db.php`. Referència immutable: `original/web/realitzaPagamentAutomatic.php`, `original/web/MailSMTPComvive.php`, i decisió transversal `DEC-DEV-MAIL-REDIRECT-2026-10-26-01`.
