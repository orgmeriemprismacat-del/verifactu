# PAY-DEV: confirmacions originals de pagament i còpia obligatòria a resguard

Data: 13/11/2026 · UC-058 (CURS, PACK, GRUP i rebut de destinatari fiscal independent).

## Diagnosi del problema

El codi original `original/web/realitzaPagamentAutomatic.php`,
`realitzaPagamentPackAutomatic.php` i `realitzaPagamentGrupAutomatic.php`
enviava el **mateix missatge** de confirmació al comprador/responsable i
a `resguard.gestio@formacio.prisma.cat`, amb l'assumpte
`Confirmació matrícula <títol> | <comanda> | <data>` i el
`MailSMTPComvive.php` original. Incloïa salutació `Benvolgut/da`,
títol de matrícula, el requadre de dades de comanda, informació
del campus i signatura corporativa.

La implementació inicial de SIF havia substituït aquests missatges per
frases genèriques de rebut i NO enviava còpia dins del worker únic.
La còpia de curs s'havia previst en el circuit separat
`COURSE_TPV_RESGUARD`, que no és acceptable com a única garantia
per a un correu de pagament.

## Solució

- `OriginalPaymentMailTemplate`: recupera les parts de la redacció i
  presentació corporativa originals, mantenint el requadre blau, salutació,
  estructura de matrícula, informació general del campus, dades reals del
  cobrament, referència de la factura i signatura. El títol i l'ID de
  comanda provenen de l'outbox fiscal confirmat, no del callback.
- Les dates exactes d'edició de curs i la data de pagament **no estaven
  congelades en tots els missatges històrics** de l'outbox. Per tant, el
  remitent no les inventa: el nou assumpte conserva
  `Confirmació matrícula <títol> | <comanda>` quan no disposa de
  data fiscal validada. Per recuperar literalment aquestes dates caldrà
  incorporar-les al snapshot immutable en una revisió separada.
- CURS: `process-course-notification-outbox.php` fa un ÚNIC enviament SMTP
  `PHPMailer::send()` amb el destinatari fiscal i, quan el runtime ho
  autoritza, `PHPMailer::addBCC(resguard...)`. El mateix PDF immutable
  adjunt viatja a l'arxiu i al destinatari.
- PACK i GRUP: `NotificationMailComposer` recupera la redacció
  adequada i marca explícitament `archive_payment_copy=true`.
  `NotificationPhpMailerTransport` afegeix la còpia oculta dins del
  MATEIX SMTP. La propietat es revisa abans i després de l'outbox claim.
- GRUP manté el seu criteri de privadesa: **no adjunta les factures
  particulars dels participants al responsable**.
- Rebuts `RECIPIENT_SCOPED_RECEIPT_CONFIRMED`: mantenen els seus
  controls fiscals i també passen per l'arxiu BCC.
- Les notificacions de regal, UC049, Secretaria, Suport o pagaments
  denegats **no** hereten artificialment el BCC del rebut confirmat.
  La lògica de denegats s'ha de revisar a part si es necessita unificar.
- `COURSE_TPV_RESGUARD` acceptat de l'antic worker no s'ha d'enviar
  si el correu fiscal ja porta BCC, per evitar duplicats.
  Les files històriques pendents queden per revisar sense reenviament.

## Ampliació 13/11: dades originals de CURS, PACK i GRUP

La presentació de la PR #1754 es completa ara amb informació acadèmica
provinent de **l'snapshot signat i immutable** del checkout que va generar
l'operació fiscal i el cobrament, sense reinterpretar la fitxa mutable de WEB
durant l'enviament SMTP:

- **CURS**: dates reals `DATAI` i `DATAF` de l'edició al cos de la
  confirmació, en català; el títol i la comanda continuen congelats.
- **PACK**: llista completa dels cursos de l'snapshot, amb títol i,
  quan són vàlides, dates d'inici/fi per a cada curs. No es presenta una
  llista parcial com si fos el pack complet.
- **GRUP**: títol i dates només quan coincideixen en tots els
  participants de l'snapshot confirmat. Mai noms/factures de tercers.
- **Saludacions**: PACK obté `NOM` de la mateixa inscripció amb email
  confirmat; GRUP obté `NOM` del responsable de `respGrups`,
  verificat per `IDPAG` i el hash del correu de l'outbox.
- **Idempotència**: `mail_details` és un camp addicional dels nous
  outboxes. En replays d'un registre antic que no el tenia, es manté
  la forma antiga sense alterar `PAYLOAD_JSON`, `SENT` o l'enviament.
  Les dates absents d'un registre antic no es poden inventar.

El PHP privat de SIF força la redirecció DEV independentment de
`WEB_DEV_SMTP_MODE`: el worker CURS fa `addAddress` exclusivament
a `SIF_DEV_SMTP_TEST_RECIPIENT` quan `SIF_ENV=development`, i
`NotificationPhpMailerTransport` substitueix el destinatari de PACK/GRUP
pel mateix destinatari QA. Els valors `mock`, `sink` i `redirect`
de `WEB_DEV_SMTP_MODE` són del *mailer WEB antic*, no del worker
postpagament del SIF. No s'afegeix cap mode d'enviament directe al client
en DEV.

Prova local sense servidor/SMTP:
`php sif/tests/run-uc058-original-mail-details-no-db.php`.
Aquest test queda dins `run-uc058-implementation-offline.php`.
No substitueix una verificació a Comvive de recepció real i BCC.

## Reproducció de la signatura corporativa i coherència HTML

La signatura SIF de \`OriginalPaymentMailTemplate\` s'ha restaurat segons
la implementació original de \`sif/private/checkout-release/MailSMTPComvive.php\`:

- Els cinc enllaços socials tornen a utilitzar les imatges PNG
  \`https://www.prisma.cat/img/social/firma/{instagram,youtube,facebook,x,tiktok}.png\`,
  amb \`alt\` descriptiu i altura de 28 px, en comptes de la llista de
  paraules «Instagram · YouTube · ...».
- Nom de departament, raó social, telèfons, web i l'avís corporatiu
  llarg recuperen l'estructura habitual. Els enllaços i els assets
  parteixen de rutes de codi fixes; no s'introdueixen URLs de l'outbox.
- La signatura continua dins del **mateix HTML i del mateix contenidor**
  tipogràfic que el cos del missatge; desapareix la redefinició
  separada de font a 13 px. Només la lletra legal es manté petita.
- El worker de CURS conserva el seu banner DEV dins de \`<body>\`.
  Per a PACK/GRUP, \`NotificationPhpMailerTransport::withDevBanner()\`
  també hi insereix el banner **després de l'obertura de \`<body>\`**,
  no abans del DOCTYPE. No es trenquen així la capçalera HTML ni
  les estètiques del client de correu.
- La mida/visibilitat de les icones remotes pot dependre de la política
  del lector de correu de carregar imatges externes; si no les carrega,
  queda disponible l'atribut \`alt\`.
- No s'ha modificat la política de QA, l'adreça BCC,
  la custòdia dels PDF, els hash, ni l'estat de \`notification_outbox\`.

Comprovació pura (sense SMTP):
\`php sif/tests/run-uc058-original-corporate-signature-no-db.php\`.
Inclosa també a \`run-uc058-implementation-offline.php\`.
La verificació final exigeix un correu nou rebut a QA i, quan estigui
autoritzat, la còpia del mateix missatge a resguard.

## CURS: còpia original íntegra del 2026 amb dades fiscals (correcció)

La redacció reconstruïda inicialment per la PR #1754 **no reproduïa la
confirmació de matrícula del codi original**. La referència correcta és
\`original/web/realitzaPagamentAutomatic.php\`, especialment el bloc de
\`textDadesAccesCampus\` i la plantilla
\`original/web/templates/dades/pagaments/dadesComanda.php\`.

La confirmació nova de CURS recupera ara:

1. El paràgraf inicial, amb títol i dates de l'edició en català
   (\`1 de desembre del 2026\` al \`22 de desembre del 2026\`).
2. Requadre de l'original, en el mateix ordre: N. de comanda, concepte,
   correu electrònic autoritzat, import, resultat, **data i hora**.
   S'afegeix la referència de **factura** sense retirar cap camp anterior.
3. El llistat d'accés al campus dels alumnes que cursen per primera
   vegada i dels que ja tenen usuari. Quan l'operació signada és
   anterior a l'inici del curs, es restauren literalment les instruccions
   de **dos dies laborables abans**, la ruta **«Els meus cursos»** i
   l'avís de quan quedarà plenament activa l'aula.
4. L'assumpte recupera \`Confirmació matrícula | DS_ORDER | data\`,
   amb data obtinguda del banc (no del cron). El PDF fiscal verificat
   continua adjunt al mateix SMTP amb BCC a resguard segons política.
5. Fraccionament: les quantitats indicades són les del cobrament
   confirmat i la projecció congelada, mai el saldo mutable posterior.

**Font de veritat temporal:** \`CoursePaymentMailEvidence\` consulta
\`redsys_payment_intent.SNAPSHOT_JSON\` (signat/validat en el procés
de compra), \`payment_transaction\` amb \`CHARGE CONFIRMED\` i
\`redsys_notifications\` validada; utilitza
\`ConfirmedRedsysReceiptDate\` per comprovar la data/hora real signada
(\`Ds_Date\`, \`Ds_Hour\`) contra \`DATA_MOVIMENT\`. Cap dada es
construeix amb \`now()\` ni rellegint \`WEB.curs\`.

Això també corregeix els **PENDING antics** que no tenien
\`mail_details\`: s'enriqueix una còpia en memòria amb la mateixa
informació immutable del primer intent. No es modifica la fila original.
El worker torna a validar aquesta evidència després de \`claim\`, abans
d'obrir el transport SMTP. Si el banc o les dates de l'intent no es
poden demostrar, el correu es reté amb un error preenviament; no
s'enviarà una confirmació incompleta ni s'inventarà la data.

Les condicions de campus es determinen **a la data del pagament**,
no a la data del cron. Si el cobrament és posterior a l'inici, no
s'envia cap promesa obsoleta d'obertura futura. No es reprodueixen
promocions novell ni enllaços de pagament fraccionat que requereixin
secrets, concessions o tokens no presents a l'outbox confirmat.

Proves preparades (només offline, cap SMTP):
\`php sif/tests/run-uc058-original-course-full-template-no-db.php\`,
integrades al runner general \`run-uc058-implementation-offline.php\`.
Revisar també una recepció real a la bústia QA i, quan correspongui,
la còpia BCC a resguard. \`SENT\` no es reenvia automàticament.

## Còpia real en cada entorn

En **producció**, el BCC de pagament confirmat a
`resguard.gestio@formacio.prisma.cat` és automàtic i obligatori,
sense cap nou cron ni cap adreça introduïda per la persona usuària.

En **DEV/TEST/PRE**, per la política d'enviament de proves, el
destinatari client continua redirigit a `SIF_DEV_SMTP_TEST_RECIPIENT`
a DEV i el BCC a la bústia real del resguard es manté desactivat
per defecte. Per autoritzar expressament el resguard REAL en un
entorn de proves, configurar al seu runtime privat:

    SIF_POSTPAYMENT_RESGUARD_NONPROD_ENABLED="1"

Aquesta opció envia dades de prova a la bústia interna real. S'ha d'activar
només quan l'equip autoritza la custòdia d'aquests missatges de prova.
No desviar factures de tercers sense autorització.

**Comproveu també** el worker SMTP existent: a PAY-DEV el correu de curs
només pot enviar a QA amb `SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED=1`,
`SIF_DEV_SMTP_TEST_RECIPIENT` vàlid, `web_dev.params` amb
`autentificacioPagament` vigent, `CHARGE CONFIRMED`,
factura AEAT `ACCEPTED` o `ACCEPTED_WITH_ERRORS` (PR #1751),
PDF READY + hash i contacte fiscal autoritzat.

## Evidència i idempotència

- Un sol email a nivell de SMTP (destinatari + BCC): evita un
  segon worker que podria duplicar el comprador o desincronitzar el
  resguard del PDF de l'alumne.
- La còpia es prepara **abans** de fer `claim` a l'outbox.
- L'estat `SENT` requereix confirmació del servidor SMTP;
  no prova el lliurament final a la safata del resguard.
- El resultat de CURS indica `archive_copy_with_smtp=true` només
  després de l'ACK SMTP si hi havia còpia BCC.
- El log privat `postpayment-course-mail-last.json` agrega
  `worker_result.mail.archive_copy_with_smtp`, sense cap NIF,
  nom o correu real.
- Per PACK i GRUP, `postpayment-receipt-mail-last.json` publica
  `worker_result.archive_copies`: nombre d'emails amb BCC incorporat
  al mateix enviament SMTP acceptat (no és confirmació de lliurament final).
- Un intent en estat `SENDING`/SMTP ambigu mai es reintenta
  automàticament. Les notificacions `SENT` no es reenvien.
- Cap canvi a Redsys, factura, registre AEAT, hash, numeració, PDF
  o taules de BD. Sense DDL.

## Comandes Comvive (sense paràmetres)

    php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-postpayment-course-mail.php > /dev/null
    php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-postpayment-receipt-mail.php > /dev/null

Aquests dos crons continuen amb `* * * * *`. No afegir un worker nou
per a resguard. Les proves s'han de fer amb una notificació nova
pendents de prova; els missatges `SENT` previs no es reenvien.

## Criteri d'acceptació a PAY-DEV

1. Publicar tots els fitxers del manifest de manera coherent.
2. Amb una matrícula de CURS nova i una de PACK/GRUP amb rebut
   confirmat, comparar el contingut i assumpte a la bústia QA amb
   el PHP original.
3. Activar el flag de còpia real en DEV només si s'autoritza
   expressament; confirmar el BCC i l'adjunt a resguard.
4. Inspeccionar `notification_outbox.STATUS=SENT`,
   `postpayment-course-mail-last.json` i
   `postpayment-receipt-mail-last.json`.
5. Comprovar que no surt cap segona notificació `COURSE_TPV_RESGUARD`
   per al mateix cobrament amb el BCC habilitat.
6. No donar per validat el circuit de producció fins al test SMTP
   real i la revisió dels destinataris originals.
