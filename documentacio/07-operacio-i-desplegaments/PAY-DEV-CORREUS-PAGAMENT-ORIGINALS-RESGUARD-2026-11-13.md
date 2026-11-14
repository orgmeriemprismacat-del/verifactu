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

## CURS: casuística completa de campus i recordatori de fraccionament

La confirmació de CURS respecta les condicions del codi original
\`original/web/realitzaPagamentAutomatic.php\`, amb les adaptacions
imprescindibles per a un enviament **asíncron** (mai usar l'hora del cron
per reconstruir la situació de la matrícula en el moment del cobrament):

| Moment del cobrament (Redsys signat) | Text del campus |
| --- | --- |
| Abans de l'inici | Llistat original alumnes nous/repetidors; enviament de credencials; avís dels dos dies laborables, «Els meus cursos» i data exacta d'activació |
| Des de l'inici i inscripció encara oberta | Llistat original amb «heu rebut»; accés a «Els meus cursos», sense promeses ja passades de dos dies *abans* |
| Des de l'inici, inscripció tancada, inscripció «0» | Avís original d'accés en menys de 24 hores laborables |
| Des de l'inici, inscripció tancada, matrícula ja activa | Indicacions d'ús de credencials i «Els meus cursos» |
| Finalitzat | Missatge neutre de contacte sense prometre activació futura |
| Paràmetre d'obertura històric absent/ambigu | No afirmar falsament que la matrícula encara era oberta |

L'obertura es decideix amb \`curs.DATAI\`, \`curs.DATAF\`,
\`curs.HORES\`, \`inscripcions.INSC CURS\` guardats a
\`redsys_payment_intent.SNAPSHOT_JSON\`, juntament amb la data
signada de pagament. El paràmetre original
\`WEB.params TIPUS=dies-inscriu-cursos\` es recupera amb una consulta
**read-only del rang temporal vigent el dia/hora del pagament**,
comprovant el valor \`HORES|dies\`, una sola fila i màxim 365 dies.
L'absència o ambigüitat no autoritza una afirmació positiva.

Quan hi ha pagament parcial, l'import pendent és el saldo
**congelat just després de l'operació** \`remaining_after\` i el
\`contract_total\` confirmats; apareix al requadre original. La
continuació només s'inclou si en el moment de preparar el correu
el WEB té **aquella matrícula única**, no està cancel·lada ni liquidada,
l'import pendent és coherent amb la projecció SIF i els
`enrollment_fund_movement` confirmats i atribuïts a la matrícula
encara acrediten saldo (si el SIF acredita ja un pagament complet,
una projecció WEB endarrerida no pot fer aparèixer un nou enllaç), i
\`PaymentLinkSourceBlockGuard\` no detecta anul·lació ni presa de
pagador escolar. Sense prova no s'afegeix URL; el correu de confirmació
sí que es manté.

La URL es crea de nou amb la **clau original activa de
\`WEB.params:keyEncriptar\`**, el mateix format AES-128-CBC+HMAC del
decoder \`LegacyPaymentToken\`, amb IV aleatori, i
una origin de PAY seleccionada per entorn:
\`https://pay-dev.prisma.cat/pagament/#<token-opac>\` (DEV),
\`pay-test\`, \`pay-pre\`, \`pay\`. El \`#\` és essencial: el JS
\`pay-browser-privacy.js\` transforma el fragment en la cookie
HttpOnly específica, i l'URL **no** revela el token al servidor
ni als logs del GET. **El token dóna accés a la pàgina de pagament;
no autoritza cobraments**, que han de passar pels controls reals de
WEB/PAY/SIF i Redsys. Les claus no es guarden a l'outbox ni es
registren en logs.

Abans del \`SENDING\`, el worker ha comprovat que PDF+AEAT estan
\`READY\`; només aleshores obre el WEB read-only per preparar aquesta
presentació. Després de \`claim\`, torna a comprovar fonts i
elegibilitat. Com que el token nou porta un IV aleatori, compara
el **context i la presència autoritzada** de l'enllaç, no les dues
URLs literals; envia només el primer token. No toca \`SENT\`,
cap factura, cap cobrament ni cap cua fiscal.

Prova offline nova:
\`php sif/tests/run-uc058-campus-fractions-original-no-db.php\`
(inclosa a \`run-uc058-implementation-offline.php\`).
Inclou before/start/open/closed/end, contingut original HTML i text,
fraccions amb import pendent, prova del format de token contra
AES/HMAC i negacions (liquidada, revocada, duplicada o invalidada).
Manca encara validació real de PHP CLI, MySQL i recepció SMTP a
Comvive; no donar per desplegat ni en producció.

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

## Incidència DEV 13/11: dates del curs absents en factures acceptades

- Evidència SQL reportada: `A2026/002932` i `A2026/002933` consten `ISSUED`, `ACCEPTED`, `CHARGE CONFIRMED`, PDF `READY`, Redsys `VALIDATED`, destinataris i títols reconciliats; el snapshot SIF del curs conserva `course.DATAI=2026-12-01` però **omet `course.DATAF`**. Sense la data de fi no es pot demostrar el període complet. El servidor pot tenir una versió anterior; cal verificar la publicació real.
- Causa de codi identificada a `main`: `CoursePaymentMailEvidence::forConfirmed()` rebutjava **abans del claim SMTP** qualsevol snapshot sense dates, tot i que `OriginalPaymentMailTemplate::course()` ja admet dates opcionals amb text de campus conservador.
- Correcció candidata: no rebutjar dates acadèmiques simplement absents; conservar comprovacions obligatòries d'ID, destinatari, CHARGE, Redsys signat, data/hora bancària, factura, AEAT i PDF privat. Si `mail_details` de l'outbox contradiu el snapshot, es reté com a incidència, mai s'inventa un període ni es rellegeix un WEB mutable.
- La confirmació sense dates manté títol, import, comanda, data/hora comprovada, factura i BCC del mateix SMTP si està autoritzat; no promet accés futur al campus. Les dades acadèmiques absents s'han de revisar per separat a la font WEB, sense modificar la factura ni el `SNAPSHOT_JSON` signat.
- Prova offline ampliada: `sif/tests/run-uc058-original-course-full-template-no-db.php`. No s'han executat SMTP, MySQL ni els crons del hosting. Per validar: publicar una versió coherent de la branca, observar `postpayment-course-mail-last.json` amb `mail.smtp_sent`, i verificar el rebut a QA i el BCC real només si autoritzat. No reintentar `SENT`/`SENDING` a cegues.
