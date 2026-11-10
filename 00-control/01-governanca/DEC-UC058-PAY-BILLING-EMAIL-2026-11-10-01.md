# DEC-UC058-PAY-BILLING-EMAIL-2026-11-10-01 — Correu destinatari de confirmació de pagament CURS

**Data:** 10/11/2026. **Estat:** ACORDADA EXPRESSAMENT per la responsable: «però el correu electronic que s'ha d'agafar es el que posem a la confirmacio de dades de facturacio». **Àmbit:** UC-014/058, els avisos de cobrament CURS i els USOC_ALUMNE que consumeixen el mateix outbox. Cap canvi als formularis acadèmics, emissors fiscals, imports ni al protocol de Redsys.

## Evidència i problema

En PAY-DEV es van processar dues intencions signades amb rebuts SIF confirmats i factures ja emeses: CURS 375760856418 (80,00 EUR, factura A2026/002923) i CURS 622133539556 (180,00 EUR, factura A2026/002922). Les dues feines Redsys van acabar en INCIDENT, després del commit econòmic, amb `Invalid course notification recipient`. A WEB `inscripcions.CORREU` existeix per ambdues matrícules però el snapshot SIF no conté `inscription.CORREU`. La intenció guarda la confirmació fiscal feta per PAY a `confirmed_billing.email`, validada per `CourseBillingConfirmationPolicy`. El productor de l'outbox usava acadèmic `CORREU` i el consumidor SMTP tornava a consultar el contacte acadèmic mutable.

## Decisió

1. El destinatari del **missatge de confirmació d'un cobrament de curs** és exclusivament el **correu introduït i validat a la confirmació de dades de facturació PAY**. És diferent del correu de la matrícula acadèmica. Tampoc es deriva de la titularitat del mitjà de pagament Redsys, ni s'endevina a partir d'un email comptable o de Secretaria.
2. El productor `CoursePaymentNotificationService` obté el correu de `redsys_payment_intent.SNAPSHOT_JSON → confirmed_billing.email` (snapshot immutabilitzat al checkout) i en desa només el SHA-256 normalitzat a `notification_outbox`. La càrrega econòmica ja ha estat confirmada; no es modifica la factura ni es requereix SMTP dins la transacció fiscal.
3. El consumidor `process-course-notification-outbox.php` rellegeix **aquest mateix correu de la intenció SIF** abans de preparar SMTP i després del claim transaccional. Verifica `DS_ORDER`, `SOURCE_TYPE`, `SOURCE_ID`, `IDPAG` i el hash `RECIPIENT_HASH`. No llegeix `WEB.inscripcions.CORREU` ni accepta adreces lliures del navegador/worker. Conservar totes les barreres de comprovació `CONFIRMED CHARGE`, enllaç fiscal immutable, versió de plantilla, redirecció SMTP DEV i bloqueig de `SENDING` ambigu.
4. Nou marcador de procedència de destinatari: `FROZEN_PAY_BILLING_EMAIL_HASH`. Les notificacions històriques encara `PENDING` amb marcador `LEGACY_INSCRIPTION_EMAIL_HASH` queden bloquejades per conciliació; **no** es redirigeixen silenciosament, no es modifiquen correus `SENT` ni es reenvia correu dubtós. `RECIPIENT_TYPE=ALUMNE` roman de moment com a codi de compatibilitat del template CURS: **no autoritza** usar el mail acadèmic.
5. Les dues feines `INCIDENT` ja tenen factures vàlides SIF i càrrecs confirmats. Aquest canvi de destinatari **NO** toca les files `redsys_callback_queue`, no emet F1, no reintenta Redsys, no envia SMTP ni desmarca incidències. Cal una **recuperació postcommit idempotent i limitada a l'outbox** després d'inspecció separada; una inserció de notificació no substitueix la gestió auditable de la incidència.
6. PACK, GRUP, REGAL i enviaments acadèmics d'inscripció no entren en aquest canvi; la seva propietat del destinatari té regles pròpies.

## Alternatives descartades i justificació

- Capturar `WEB.inscripcions.CORREU` perquè existeix: és un destinatari diferent de l'escollit a la confirmació fiscal i pot canviar després del rebut.
- Fer fallback a qualsevol email acadèmic quan manca el fiscal: podria enviar una factura a la persona incorrecta.
- Escriure `confirmed_billing` des del navegador ara o modificar snapshots ja signats: viola el contracte immutable del TPV i la integritat del registre.
- Posar incidències a `QUEUED` o emetre nous cobraments/F1 per un error SMTP: crea riscos de duplicat econòmic i d'auditoria.
- Actualitzar directament un outbox històric amb un nou destinatari: trenca el seu hash i la idempotència.

## Implementació, proves i estats

- Fitxers: `sif/src/Service/CoursePaymentBillingRecipient.php` (nou), `CoursePaymentNotificationService.php`, `sif/scripts/process-course-notification-outbox.php`, manifest i proves de regressió.
- Tests versionats: `sif/tests/run-uc058-frozen-billing-email-no-db.php` amb PDO sintètic i `sif/tests/run-uc058-replay-pure.php`. **Verificació local executada:** `php -l` PASS sobre el fitxer `CoursePaymentBillingRecipient.php` amb el mateix SHA Git que la branca (`b3e8e0a0e03dc1f1c3c29f17f54a1820f836263d`) i 13/13 casos PHP amb PDO fals PASS/0 FAIL (còpia de classe exacta, `SifException` de prova). No és execució del runner complet versionat ni de l'E2E. Cap MySQL/SMTP/FTP o fiscal real s'ha d'inferir.
- Documentat/implementat en branca PR pendent; integració a `main` només si passa revisió. Desplegament, recuperació de les 2 incidències, acceptació AEAT, PDF/QR i enviament de correus **PENDENTS**.
