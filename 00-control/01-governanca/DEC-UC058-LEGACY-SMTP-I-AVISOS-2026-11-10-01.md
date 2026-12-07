# DEC-UC058-LEGACY-SMTP-I-AVISOS-2026-11-10-01 — Autenticació DB de pagament i pluralitat d'avisos

> **Àmbit PRE (17/11/2026): SUPERADA PARCIALMENT PER** [DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01](DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01.md) només l’exclusió de PRE i la seva redirecció QA. PRE conserva identitat i BDs pròpies, amb destinataris originals. Es mantenen els permisos, la idempotència, els requisits particulars i els pendents de validació funcional/fiscal o de contingut sensible. No acredita desplegament.

**Data:** 10/11/2026
**Estat de decisió:** ACORDADA expressament per la responsable, amb la petició de recuperar l'SMTP original de BD i, després d'aclarir que faltaven els avisos interns i de pagament denegat, l'ordre explícita «doncs fes». Manté vigents les polítiques de no enviament directe dins el callback, no reemissió fiscal i redirecció DEV obligatòria a QA. Els correus de depuració que enviaven DNI/identificadors abans del pagament s'exclouen per seguretat.
**Estat de lliurament:** DOCUMENTAT i IMPLEMENTAT EN BRANCA pel lector SMTP CURS DEV, la producció de múltiples avisos de pagament acceptat/denegat, el compositor i consumidor privat idempotents, el diagnòstic i les proves sintètiques. NO EXECUTADES les suites PHP/MySQL/SMTP; NO VALIDAT WEB_DEV.params real ni hosting, NO DESPLEGAT. Cap cron ni mode ENQUEUE/SMTP activat.

## Evidència del codi original

`original/web/realitzaPagamentAutomatic.php`:
- Línies aproximades 446–460 i 840–855: `SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)`, `TIPUS='autentificacioPagament'`, `VALOR=username|password|nameUser`.
- `original/web/MailSMTPComvive.php`: SMTP host `prisma.cat`, port `587`, STARTTLS, `Username`/`Password` proporcionats a la crida i `From`/Reply-To derivats de l'autenticador.
- En cobrament acceptat: `Mail` natiu a `gestio@prisma.cat` i `suport.informatic@prisma.cat` amb resum intern; `MailSMTPComvive` a `resguard.gestio@formacio.prisma.cat` i a l'email del comprador amb confirmació de matrícula; `MailSMTPComvive` addicional a `secretaria@prisma.cat` si la matrícula era `M` i el saldo esdevé zero. A més, envia un correu de diagnòstic previ (fins i tot abans de confirmar pagament) i un d'error en exceptions; aquests dos són mala pràctica per a una migració segura, no s'han de copiar literalment.
- En denegació: `Mail` a Gestió i `MailSMTPComvive` a resguard intern i comprador, amb missatge de denegació independent. Una denegació **no crea CHARGE ni factura fiscal**.

## Correcció tècnica implementada en branca, acotada a PAY-DEV

El codi canònic `sif/scripts/process-course-notification-outbox.php` només consulta avui `SIF_SMTP_*` en `buildMailer()`, mentre WEB-DEV conserva la taula `params` del sistema original quan la BD s'ha migrat íntegra. El preflight `PostPaymentPipelineInspector` declarava `smtp_settings_present=false` basant-se exclusivament en variables d'entorn; per això podia donar un fals negatiu respecte a la configuració original.

El nou `CoursePaymentLegacySmtpProfile` consulta **exclusivament amb PDO preparat, readonly** la font `web_dev.params` per al perfil de pagament vigent. Exigeix una sola fila activa, `VALOR` amb tres parts, compte SMTP vàlid, contrasenya no buida i nom. Confirma `DATABASE()=web_dev` per impedir una lectura accidental de la BD productiva. Sense fila, dues files vigents, esquema absent, format incorrecte o font equivocada: fail-closed; mai canvia un `SENDING`, no fa fallback silenciós a un altre usuari. Host `prisma.cat:587`/TLS com a l'original.

El worker privat recupera aquesta configuració **només després del CHARGE/ALTA/PDF prevalidats i abans del claim SMTP**; la redirecció de DEV a `SIF_DEV_SMTP_TEST_RECIPIENT` es manté obligatòria. El nou preflight informa de `smtp_credentials_source=WEB_PARAMS_AUTENTIFICACIO_PAGAMENT`, `smtp_settings_present` i `smtp_transport_verified=false`, sense exposar compte, clau o `VALOR`. PRE/PROD mantenen temporalment l'origen `SIF_SMTP_*` aprovat, sense canvis de transport.

**No s'han activat tasques ni SMTP.** La inspecció WEB_DEV real de `params` encara està pendent. El DEV no pot enviar cap correu si el perfil original no existeix o no és únic.

## Paritat de múltiples avisos: implementació i límits

La font d'autenticació d'un correu i **quants missatges funcionals genera un cobrament** són dues responsabilitats diferents. `CoursePaymentNotificationService` escriu una sola notificació fiscal per `DS_ORDER`, amb destinatari de facturació confirmat a PAY i adjunt PDF després d'AEAT ACCEPTED + document READY.

S'han creat **notificacions/outbox separades** amb idempotència per `DS_ORDER + plantilla + destinatari`, font signada i plantilles pròpies, sense `addBCC()` al correu fiscal ni crides `Mail()` des del callback. En DEV tots els missatges van **exclusivament** a la bústia QA i els assumpte identifiquen el rol original, sense publicar contrasenyes o PII al diagnòstic. El canvi `M→1` només es notifica amb evidència congelada de saldo liquidat i les denegacions bancàries són un esdeveniment independent sense efecte fiscal.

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

## Auditoria de compatibilitat (continuació 10/11/2026)

La revisió posterior a la implementació ha detectat i corregit aquestes condicions de seguretat:

- **Tall temporal doble**: l'avís canònic i la intenció Redsys han d'haver-se creat **tots dos** després de `SIF_COURSE_LEGACY_NOTICES_START_AT`. Una recuperació tardana d'UC-058 d'una comanda antiga no habilita notificacions de Gestió/Suport que l'original podria haver enviat.
- **Evidència econòmica completa**: `DS_ORDER` i `IDPAG` del `CHARGE` han de coincidir amb la intenció i la notificació signada, amb import positiu i idèntic entre snapshot, banc i CHARGE. La prova es repeteix abans del transport SMTP.
- **Scope del worker**: `PrivatePaymentNotificationWorker` conserva la llista genèrica de PACK/GRUP/REGAL i només admet la llista completa de set codis de CURS amb una configuració explícita. La classe mateixa, no només el llançador, exigeix DEV, `SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED=1`, SMTP global habilitat i QA vàlid.
- **NO-GO de lote**: un candidat invàlid produeix `status=REVIEW_REQUIRED` i `ok=false`, sense falsejar una tramesa correcta. Errors de transacció/COMMIT no es classifiquen com a simples candidats ignorats.
- **Diagnòstic Comvive sense efectes**: `scripts/comvive-course-legacy-notice-preflight.php` verifica, sense cap mutació ni socket SMTP, la sintaxi PHP dels fitxers desplegats, el perfil original actiu a `web_dev.params`, vuit taules SIF, destinatari QA i flags/cutoff. L'informe sanejat és `htdocs/private/logs/course-legacy-notice-preflight-last.json`; `PREFLIGHT_READY_NO_SEND` no acredita lliurament.
- **Regressions connectades**: el contracte UC-058 de propietat dels consumidors s'ha adaptat per comprovar el scoped worker sense relaxar la regla que el genèric no pot enviar `COURSE_PAYMENT_CONFIRMED`. Els tests sintètics i la prova estàtica del preflight estan inclosos a `run-uc058-implementation-offline.php`. **Pendents d'execució real.**

Els tres crons originals de postpagament AEAT TEST/PDF/correu fiscal queden independents. El nou paquet no autoritza CAP canvi a PRE/PROD ni posa en servei aquests nous missatges.

## Coteig dels textos amb el PHP original (pendent de paritat funcional)

**La paritat de quantitat/destinataris NO implica paritat dels textos.** Abans de la posada en servei, cal conservar el sentit de cada plantilla original. No s'han alterat les plantilles que ara estan en branca en aquesta revisió:

| Missatge | Original | Implementació actual / diferència |
| --- | --- | --- |
| Gestió i Suport (acceptat) | Assumpte TPV amb referències de curs/comanda i resum intern, DNI, nom, resultat bancari i import | Assumpte amb rol/comanda i resum de cobrament/factura; omet dades personals no imprescindibles |
| Resguard intern (acceptat) | Còpia de la confirmació completa de matrícula | Avís intern abreujat, sense calendari/campus ni PDF; no és una còpia textual |
| Comprador (acceptat) | Confirmació de matrícula, requadre de comanda, dates de curs, fraccionament, accés al campus i promocions condicionals | Un únic correu canònic de pagament/factura amb PDF fiscal després d'AEAT i custòdia; no reprodueix el contingut acadèmic de l'original |
| Secretaria (morositat liquidada) | Resum amb alumne, curs, import, comanda i dates | Avís breu de liquidació, sense l'antic resum complet |
| Gestió (denegat) | Assumpte i dades internes, resultat/causa bancària | Resum segur sense dades personals ni diagnòstic bancari detallat |
| Resguard i comprador (denegat) | Text amb reintent de targeta, pagament per transferència i URL de pagament generada per l'antic sistema | Avís simplificat; deliberadament no fabrica una URL de pagament a partir de tokens sense validar |
| Signatura HTML SMTP | Peu Departament de Formació, xarxes socials i avís de privacitat de `MailSMTPComvive.php` | El transport nou no reprodueix encara aquest peu; cal revisar-lo abans de reusar literalment un avís legal antic |

**Decisió editorial encara pendent:** mantenir el text de matrícula de WEB amb les seves dades comercials/acadèmiques congelades, però el destinatari fiscal confirmat de PAY pot ser diferent del correu d'inscripció de WEB. No es pot duplicar una factura PDF al correu acadèmic sense validar abans la política de destinataris i protecció de dades. Per als denegats, l'enllaç antic `www.prisma.cat/pagament/{hash}` no es recrearà sense el nou servei de pagament vàlid i sense canviar-ne l'autorització.

**Criteris de sortida per a les plantilles:** acordar els textos/destinataris comparant l'original, comprovar dades congelades realment disponibles en el SIF, executar rendering HTML/text i simular tots els rols a QA. No afirmar "correu igual a l'original" fins que aquest coteig passi. L'SMTP real resta OFF.

## Reconciliació de rols incomplets i prova final de procedència

El planificador ja no usa únicament l'absència de `COURSE_TPV_GESTIO` com a senyal per escanejar una comanda: verifica les tres destinacions fixes i, si l'evidència congelada correspon a morositat `M` liquidada, també Secretaria. Per als rebutjats signats comprova els tres rols; totes les comprovacions són per clau exacta/binària. Això evita abandonar un avís pendent per haver-se creat prèviament un altre del mateix `DS_ORDER`, i permet deixar fora dels lots les comandes completes. El repositori d'outbox manté la verificació de contingut de qualsevol clau reutilitzada abans del `COMMIT`.

El compositor comprova de nou abans d'SMTP les igualtats binàries de `DS_ORDER` entre banc, intenció i enllaç fiscal, així com `IDPAG` i `SOURCE_ID` de l'intent contra el `SNAPSHOT_JSON` immutable. S'han afegit regressions sense DB real per aquests casos; falta executar-les amb PHP natiu i després validar SQL/MySQL8 a DEV. **Cap SMTP, cron ni desplegament habilitats.**

## Compatibilitat explícita amb el runtime privat de WEB

La configuració dels correus de WEB **ja existia** en `web/app/inc/WebRuntimeSecrets.php` i en el bootstrap `web/private/config/web-runtime-bootstrap.php`: mode DEV `WEB_DEV_SMTP_MODE` (`mock`, `sink` o `redirect`) i bústia `WEB_DEV_SMTP_TEST_RECIPIENT`. Els mòduls de matrícula de WEB utilitzen `MailSMTPComvive.php` amb aquestes opcions i els perfils d'autenticació vigents a `web_dev.params`. **No s'ha d'inventar un segon compte SMTP per a PAY.**

El SIF disposa de `sif/config/load-runtime-secrets.php`, que pot importar les dues claus `WEB_*` del runtime PRIVAT de PAY si hi són, però no `WEB_DB_*`. El bootstrap HTTP de WEB valida el host `web-dev.prisma.cat` i **no es pot incloure** com a dependència d'un cron `pay-dev.prisma.cat`. Els processos PHP de WEB i PAY no comparteixen automàticament les variables. L'accés de PAY a la taula WEB continua emprant l'accés existent `SIF_LEGACY_DB_*` en lectura, sense duplicar contrasenyes en INI ni copiar fitxers de WEB.

El nou worker CURS tracta la política WEB com una restricció addicional **quan és present** a PAY: `mock`/ `sink` bloquegen SMTP remot, `redirect` exigeix la mateixa bústia de proves que el control SIF ja existent, i un mode inexistent a PAY no relaxa ni substitueix `SIF_DEV_SMTP_TEST_RECIPIENT`. El preflight privat mostra només el mode i el booleà de compatibilitat, mai les adreces ni les claus. Així no s'introdueixen noves variables de credencials ni es canvia el destinatari real dels correus de PAY. El correu fiscal de factura manté el seu worker canònic independent.

La verificació real de mode i compte a Comvive resta pendent; les comprovacions PHP de la branca continuen sense execució nativa. Cap SMTP ni cron s'ha activat.

## Controls abans del GO

- Verificar exclusivament a `WEB_DEV` l'existència de `params` i una sola fila activa `TIPUS=autentificacioPagament`, sense imprimir `VALOR`.
- Executar `php -l` de les classes i el worker, `php sif/tests/run-uc058-legacy-web-params-smtp-no-db.php`, `php sif/tests/run-uc014-postpayment-pipeline-offline.php`, les suites UC-058 i el preflight Comvive.
- Provar correu només després de AEAT TEST ACCEPTED + PDF READY + verificació destinatari; únicament a bústia QA.
- No tocar Redsys, crear altres CHARGE, reemetre factures ni reproduir correus d'error amb DNI o credencials.

## Traçabilitat

Codi: `sif/src/Service/CoursePaymentLegacySmtpProfile.php`, `sif/scripts/process-course-notification-outbox.php`, `sif/src/Service/PostPaymentPipelineInspector.php`; manifest PAY i test sintètic `sif/tests/run-uc058-legacy-web-params-smtp-no-db.php`. Referència immutable: `original/web/realitzaPagamentAutomatic.php`, `original/web/MailSMTPComvive.php`, i decisió transversal `DEC-DEV-MAIL-REDIRECT-2026-10-26-01`.
