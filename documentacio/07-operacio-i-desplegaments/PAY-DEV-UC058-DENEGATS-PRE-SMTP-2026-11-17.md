# PAY-DEV · UC-058 · Avisos Redsys denegats bloquejats abans d'SMTP (17/11/2026)

## Evidència real i estat

- DS_ORDER: 842212755186; CURS; Redsys ERROR, resposta 9915, SIGNATURE_VALID=1.
- Outbox: COURSE_TPV_DENEGAT_GESTIO, COURSE_TPV_DENEGAT_RESGUARD i COURSE_TPV_DENEGAT_COMPRADOR, els tres FAILED.
- Delivery journal: ATTEMPT_NO=1, STATUS=FAILED, ERROR_CODE=PRE_SEND_CONFLICT; no autoritza afirmar que hi hagi hagut acceptació SMTP.
- El cron existent funciona fins a la fase de preparació, però descarta FAILED en l'escaneig ordinari. No és una incidència de l'AEAT, del PDF ni d'un CHARGE.

El motiu intern exacte de la preparació encara no està identificat en l'evidència de l'entorn. **No afirmar que sigui SMTP, la clau WEB o el template sense una comprovació**.

## Fitxers necessaris, distingir els dos arbres FTP

El worker s'executa a PAY-DEV amb el codi privatiu de SIF:

- sif/scripts/cron/correus-pagaments-denegats.php (àlies existent)
- sif/scripts/comvive-postpayment-denied-mail.php
- sif/src/Service/RedsysDeniedPaymentPreSendRecovery.php (nou)
- sif/src/Service/PrivatePaymentNotificationWorker.php
- sif/src/Service/PostPaymentCronResultRecorder.php
- sif/src/Service/CourseLegacyNoticeComposer.php
- sif/src/Service/RedsysDeniedPaymentRetryLink.php
- sif/src/Service/OriginalPaymentMailTemplate.php
- sif/src/Service/RedsysDeniedPaymentNoticeEvidence.php, RedsysDeniedPaymentNoticePolicy.php, i altres dependències del mateix release revisat.

Les plantilles WEB originals són una **còpia privada diferent** de les classes SIF i no estan llistades en sifFiles del manifest de SIF. S'han de comprovar en el directori físic PAY:

- sif/private/checkout-release/templates/dades/pagaments/missatgeTextManeresPagar.php
- sif/private/checkout-release/templates/dades/pagaments/missatgeTextManeresPagar2.php
- sif/private/checkout-release/inc/GroupedPaymentAccessToken.php i GroupedPaymentTokenPolicy.php (PACK/GRUP)
- SIF_PAY_WEB_ROOT i OPcache: comprovar el path real de la còpia privada abans de copiar res.

Verificar presència i correspondència amb les versions de GitHub (i manifest privat quan s'escaigui). No publicar WEB cap a un path SIF diferent, no copiar un paquet sencer a cegues i no crear carpetes htdocs/htdocs ni public/public.

## Configuració exigida

- Només SIF_ENV=development, BD sif_dev, WEB web_dev.
- Una única tasca Comvive: scripts/cron/correus-pagaments-denegats.php. No programar també scripts/comvive-postpayment-denied-mail.php.
- SIF_COURSE_LEGACY_NOTICES_START_AT amb cutoff vàlid.
- SIF_PAYMENT_DENIED_NOTICE_ENQUEUE_DEV_ENABLED=1.
- SIF_PAYMENT_DENIED_NOTICE_SMTP_DEV_ENABLED=1 i SIF_NOTIFICATION_SMTP_ENABLED=1.
- SIF_DEV_SMTP_TEST_RECIPIENT de QA vàlid i política WEB_DEV_SMTP_MODE/WEB_DEV_SMTP_TEST_RECIPIENT coherent. Només QA, mai alumne real a DEV.
- Credencials originals de WEB params llegibles per al worker, i dependències PHPMailer presents.

## Com funciona la recuperació després de la correcció

El cron continua preparant fins a 20 avisos Redsys denegats per cicle. Just abans de la selecció de PENDING, examina com a màxim 20 avisos FAILED amb historial exclusivament PRE_SEND_CONFLICT; exigeix menys de tres intents, revalida el correu (prova bancària immutable, destinatari original, URL real), i reencua **la mateixa** notificació de manera atòmica si encara és segura. Després el mateix worker fa el claim normal i intenta l'SMTP. Una fallada d'aquesta prevalidació **no** reencua res.

No es recuperen SENDING, resultats amb dubte d'SMTP o errors de transport, fins i tot si es repeteix el cron. Tampoc no es modifica la intenció Redsys ni es crea un pagament o factura.

## Diagnòstic visible després de desplegar

Comprovar el JSON privat habitual postpayment-denied-mail-last.json o l'àlies correus-pagaments-denegats-last.json, amb:

- pre_send_recovered: avisos elegibles que s'han recuperat de forma segura.
- pre_send_blocked: avisos de prep falla o evidència ambigua.
- reason: motiu tipificat i sense dades personals. Exemples: PAY_PRIVATE_MAIL_TEMPLATE_MISSING, PAY_PRIVATE_MAIL_TEMPLATE_STALE, PAY_PRIVATE_ACCESS_CODEC_MISSING, WEB_PAYMENT_KEY_UNAVAILABLE, SOURCE_GUARD_UNAVAILABLE, RETRY_SOURCE_NOT_PAYABLE, PHP_RELEASE_MISMATCH, DENIED_BANK_OR_IDENTITY_REVIEW, PRE_SEND_CONFLICT_REVIEW.

Amb la consulta següent, només de lectura:

~~~sql
SELECT
    o.TEMPLATE_CODE, o.STATUS AS ESTAT_CORREU,
    a.ATTEMPT_NO, a.STATUS AS ESTAT_ENVIAMENT,
    a.ERROR_CODE, a.STARTED_AT, a.FINISHED_AT
FROM notification_outbox o
LEFT JOIN notification_delivery_attempt a
    ON a.UUID_NOTIFICATION = o.UUID_NOTIFICATION
WHERE o.CORRELATION_ID = 'REDSYS|842212755186'
ORDER BY o.TEMPLATE_CODE, a.ATTEMPT_NO DESC;
~~~

Acceptació: els tres rols poden arribar a SENT només quan l'SMTP de QA retorni acceptació; contrastar llavors la bústia QA i que no hi hagi avisos duplicats. SENT **no acredita** arribada a la safata d'entrada. Si l'error no és tècnicament recuperable, el worker conserva FAILED i un reason explícit; no fer UPDATE manual sense revisar l'auditoria i la dependència.


## Defectes confirmats per revisió del codi (18/11)

1. **Longitud de la clau WEB per CURS.** El generador de correu denegat rebutjava tota keyEncriptar de menys de 8 bytes. El lector real de CURS i CoursePaymentContinuationLink ja admeten la clau legacy fins i tot de 6 bytes. Si la clau activa de web_dev és curta, això genera PRE_SEND_CONFLICT per a COMPRADOR i RESGUARD abans de contactar amb SMTP. Ara CURS utilitza la clau original sense una longitud mínima inventada i continua rebutjant clau buida/blanca o de més de 512 bytes. Els codecs GP2 de PACK/GRUP mantenen la seva exigència pròpia de 32 bytes. **La longitud efectiva al servidor no s'ha llegit**, per tant això és un defecte confirmat de codi però la causa exacta de la comanda resta per validar.

2. **Dependència incorrecta a Gestió.** El missatge intern de Gestió no mostra el botó de pagament, però la composició preparava igualment l'enllaç i carregava la plantilla de transferència; una fallada comuna d'aquests recursos podia marcar FAILED tots tres avisos. Ara GESTIO no construeix URL ni carrega la plantilla del comprador, mantenint la identitat bancària i el subjecte originals.

3. **ERROR_CODE massa genèric.** El worker escrivia només PRE_SEND_CONFLICT sense indicar la validació responsable. La PR afegeix codis segurs i un inspector de només lectura, sense alterar les dades fiscals ni enviar cap correu. Si el problema persisteix, el resultat delimita si és clau, plantilla, BD, prova signada o URL.

### Diagnòstic de només lectura

Per comprovar la **longitud**, sense recuperar ni mostrar la clau real, a web_dev:

~~~sql
SELECT COUNT(*) AS claus_actives,
       MIN(CHAR_LENGTH(VALOR)) AS longitud_min,
       MAX(CHAR_LENGTH(VALOR)) AS longitud_max
FROM params
WHERE TIPUS = 'keyEncriptar'
  AND DATAI <= CURRENT_TIMESTAMP
  AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP);
~~~

Amb el fitxer nou desplegat a PAY-DEV, es pot executar per CLI en el gestor de crons Comvive (sense activar cap SMTP ni canviar estats):

~~~text
php htdocs/scripts/diagnose-denied-payment-mail-preflight.php 842212755186
~~~

Sense argument inspecciona fins a 20 avisos denegats FAILED recents; amb el número comprova només aquella comanda. El JSON només mostra els tipus d'avís i motius classificats (READ_ONLY_NO_SMTP). Si mostra READY_NO_SMTP per als tres, les validacions de composició passen **ara**, però cal provar el worker SMTP i comprovar el ledger després de publicar. Si mostra PAY_PRIVATE_MAIL_TEMPLATE_MISSING o PAY_PRIVATE_MAIL_TEMPLATE_STALE, falta sincronitzar la còpia privada de PAY. Si mostra WEB_PAYMENT_KEY_MISSING_OR_MULTIPLE, revisar la fila activa a web_dev, no copiar ni regenerar cap secret.

El script només està preparat al repositori: no s'ha executat al servidor i no és una verificació de desplegament.

## Límits

Aquest canvi de GitHub no fa FTP ni activa el cron i no ha comprovat el hosting; encara cal prova amb MySQL8/PAY-DEV/SMTP QA. No afecta PRE ni PROD ni el reintent de checkout que es treballa a la PR #1928.


## Auditoria de compatibilitat transversal keyEncriptar (18/11)

La revisió del codi principal i dels miralls WEB/PAY ha distingit els usos de la clau legacy dels nous secrets:
- CURS, PackConfirmationToken V2 i confirmació UC118 ja utilitzen keyEncriptar sense mínim de 8 bytes. La PR #1894 havia corregit CoursePaymentContinuationLink i l'accés documental per correu.
- En RedsysDeniedPaymentRetryLink quedava l'exigència antiga de 8 bytes; eliminada per a les URLs del format que accepta el lector WEB.
- PACK/GRUP: el worker negatiu **no pot generar gp2 incondicionalment** amb la clau legacy de 6 bytes si la web conserva el cutover OFF. Ara segueix GroupedPaymentTokenPolicy::cutoverEnabled(): OFF → token V1 via Uc118GroupLegacyConfirmationEncoder, ON → gp2 via GroupedPaymentAccessToken amb mínim de 32 bytes i expiració. Cap fallback V1 si gp2 és obligatori. No canviar el flag ni inventar una clau per fer que funcioni l'SMTP.
- Els avisos de Gestió no generen URLs que no mostren. Els correus del comprador/Resguard han de contenir el mateix enllaç segur revalidat, amb les instruccions bancàries originals.
- L'auditoria automatitzada sif/tests/run-uc058-key-encriptar-repository-audit-no-db.php analitza les fonts PHP actives de WEB, PAY, Intranet i portals, buscant prohibicions de 8 bytes aplicades a keyEncriptar i contrastant els codecs legacy/GP2. S'incorpora al gate offline UC058. No altera res.
- Les restriccions de 16/32 bytes d'OTP, claus HMAC noves i GP2 quan el cutover és ON **no són la clau de pagament legacy V1** i no s'han d'eliminar.

Per comprovar després de publicar al mateix servidor PAY-DEV:
~~~text
php htdocs/tests/run-uc058-denied-retry-link-no-db.php
php htdocs/tests/run-uc058-key-encriptar-repository-audit-no-db.php
php htdocs/scripts/diagnose-denied-payment-mail-preflight.php 842212755186
~~~
La segona prova necessita tenir les carpetes de codi WEB/PAY/Intranet presents en una mateixa còpia local de Git (no només el FTP selectiu PAY), perquè és una auditoria de fonts del repositori. No programar aquestes proves com a crons de producció. La tercera és diagnòstic **sense SMTP**, no certifica enviament. El worker Comvive real és només scripts/cron/correus-pagaments-denegats.php.

La clau curta continua sent un deute de seguretat que requereix una migració versionada de secrets en el futur; no s'ha de rotar manualment sense compatibilitat de tots els enllaços vigents.
