# UC-028 — Comunicació de la devolució registrada

## Regla i abast

La comunicació confirma el registre d'un retorn extern ja acreditat i persistit.
No ordena transferències, no registra un altre REFUND, no emet factures ni
rectificatives i no modifica el llegat. Aplica el flux «Devolució» recuperat de
`documentacio-pendent-validacio/03-canvis-pendents/04-fluxos-facturacio.md`, la
fitxa UC028 i la separació econòmica/fiscal de l'UML històric, revalidats sobre
main `ebc252d5fbe687741405b14262c1feddb821b272`.

**SUPERADA PARCIALMENT PER aquest desenvolupament** la manca de notificació
general descrita al dossier 01: el nou workflow disposa d'encolament, plantilla,
consumidor privat i recuperació. No supera les dependències de comunicació dels
processos de baixa/canvi/USOC ni acredita SMTP, contactes reals o hosting.

La confirmació econòmica acaba primer. L'acció auditada `queue_refund_notice`
executa després `RefundRegistrationNotificationService::queue()` dins d'una
nova transacció del gateway, amb el cas `COMPLETED` i identitat de servidor. Una
fallada de contacte/outbox conserva el retorn econòmic i permet reprendre només
la comunicació. No hi ha cap crida al banc en aquest recorregut.

## Components i rutes

| Peça | Contracte |
| --- | --- |
| `sif/src/Service/RefundRegistrationNotificationContactSource.php` | Resol el contacte de l'evidència signada o del mapa privat verificat. |
| `sif/src/Service/RefundRegistrationNotificationService.php` | Rellegix el REFUND confirmat, importa només dades de comunicació necessàries i encola amb K estable. |
| `sif/src/Service/RefundRegistrationNotificationComposer.php` | Rellegix el journal, el pagament i la procedència amb locks, comprova les empremtes de fonts consumides, reconstrueix el missatge i tanca la lectura abans de claim/SMTP. |
| `sif/src/Service/RefundRegistrationNotificationWorker.php` | Selecciona exclusivament `REFUND_REGISTERED/UC028-v1`; claim, transport i recuperació. |
| `sif/scripts/run-refund-notifications.php` | Consumidor CLI privat; consulta sense mutació per defecte i enviament només explícit. |
| `sif/config/refund-notification-contacts.example.json` | Esquema buit, sense contactes actius ni dades personals. |

La plantilla està implementada al compositor; no requereix importar `Template.php`
del llegat. Les versions revalidades `original/intranet/Template.php`
(`d808303992d2ce84977463ed4575b82623406f88`) i
`codi-drive/intranet-actual/Template.php`
(`381fbd3dbe87a3c1e7d4668691b756b53abb24d5`) no aporten una plantilla específica de
devolució que s'hagi de promocionar.

No es modifiquen `NotificationMailComposer`, `PrivatePaymentNotificationWorker`
ni els workers de curs/WEB. El worker privat compartit selecciona una llista
explícita de plantilles admeses (`7c5b8dbb3f89ab4e141bddcb6d840426d504022b`) i el
worker CURS selecciona `COURSE_PAYMENT_CONFIRMED`: cap dels dos reclama la
plantilla nova i la converteix en una fallada per template desconegut.

## Destinatari autoritzat i contacte pendent

La primera font és `case.evidence.notification = {email,evidence_ref}`, que
forma part de l'evidència externa signada. El servidor no obté l'adreça del
navegador, del receptor fiscal ni de l'alumne per deducció.

Si aquest camp és `null`, es pot resoldre un contacte del mapa privat indicat per
`SIF_REFUND_NOTIFICATION_CONTACTS_FILE`, llegit a
`config.refund_registration.notification_contacts_file`. El mapa és prova de
contacte per a la comunicació; **no és una comprovació bancària ni canvia el
beneficiari del retorn**. El mapa concreta tècnicament el requisit existent de
destinatari verificat dins de l'encàrrec de completar UC028; no introdueix una
nova regla de titularitat bancària.

Esquema d'una entrada, amb dades sintètiques i desactivada:

```json
{
  "schema": "UC028_VERIFIED_CONTACTS_V1",
  "contacts": [
    {
      "active": false,
      "beneficiary_type": "ENTITY",
      "beneficiary_ref": "ENTITY-EXAMPLE-1",
      "email": "contact@example.invalid",
      "evidence_ref": "CONTACT:EXAMPLE-1",
      "verified_by": "operator-example",
      "verified_at": "2026-10-28 09:00:00"
    }
  ]
}
```

`beneficiary_type` admet `PERSON` o `ENTITY`; `beneficiary_ref` ha de coincidir
exactament amb el beneficiari acreditat del cas. Una entrada activa exigeix
adreça única vàlida, referència privada de la comprovació de contacte, identitat
de qui la va fer i data real `Y-m-d H:i:s` en Europe/Madrid, sense dates futures.
Les referències i l'actor són text opac Unicode, amb les mateixes longituds del
contracte signat: identitat/actor fins a 120 caràcters i prova fins a 160, sense
controls ni espais als extrems. No s'interpreten com a URL ni s'obren com a
camí de fitxer. No s'hi copien documents ni s'admeten capçaleres injectades o
adreces múltiples. Dues entrades actives per al mateix beneficiari produeixen conflicte.

El fitxer JSON és privat, màxim 1 MiB i mode 0600, fora de DocumentRoot, sense
symlinks de fitxer o directoris. Reutilitza la custòdia de
`RefundRegistrationEvidenceSource`; no executa PHP del fitxer. L'exemple
versionat conté `contacts: []`. No s'ha escrit ni activat cap mapa real.

Recuperació concreta d'un `CONTACT_REQUIRED`:

1. El personal habilitat verifica el contacte del beneficiari i conserva la
   prova privada segons el procediment operatiu.
2. Quan estigui autoritzat, configura l'entrada corresponent al mapa privat;
   no modifica el justificant bancari immutable.
3. Repeteix l'acció `queue_refund_notice` amb el mateix `case_id` des del canal
   autoritzat. No repeteix `confirm_refund` ni l'ordre bancària.
4. El servidor rellegeix cas, REFUND i contacte i crea/reutilitza la notificació.

Si el contacte no existeix o està desactivat, retorna `CONTACT_REQUIRED` sense
outbox. Si ja hi ha una notificació per al cas/REFUND, un altre destinatari no
crea una segona notificació: el cas requereix revisió. Una revocació posterior
al mapa privat impedeix enviar una fila encara pendent. La reactivació del
mateix contacte/evidència original permet reprendre-la; no es reescriu la fila
immutable per dirigir-la a una altra persona.

## Persistència i privacitat

L'encolament rellegeix `payment_transaction` amb lock i exigeix `REFUND`,
`CONFIRMED`, import exacte i la K econòmica del resultat quan hi consta. Usa
`NotificationOutboxRepository` existent i no introdueix migració.

La K és `UC028|NOTICE|sha256(case_id|uuid_payment|recipient_hash)`. La correlació
és el cas, independent del REQUEST_ID de cada reintent. La transacció bloqueja
també la cerca de notificacions del mateix cas/moviment per impedir que un
canvi de contacte en generi una altra. La identitat i el terminal de l'acció
romanen a l'auditoria del gateway del workflow.

El payload privat conté cas, UUID_PAYMENT, import, divisa, data, empremtes
d'evidència/beneficiari i contacte acreditat. L'adreça és necessària per al
transport; els resultats públics i els logs no la retornen. No hi ha noms de
participants, compte bancari, document d'identitat, assignacions o contingut
del justificant. `UUID_FACTURA` és nul perquè el retorn pot tenir N factures.

El correu mostra només import, data i referència del registre de devolució. No
adjunta factura/PDF ni mostra factures, noms o dades d'altres participants.
La plantilla no promet un document fiscal ni converteix SMTP en prova bancària.

## Consumidor i recuperació del transport

Consulta privada, sense claim ni escriptures:

```sh
php sif/scripts/run-refund-notifications.php --dry-run --limit=25
php sif/scripts/run-refund-notifications.php --dry-run --uuid=UUID_NOTIFICACIO
```

`READY` vol dir que cas, moviment, procedència, contacte i plantilla són
coherents en aquella lectura. No acredita SMTP. El compositor usa una
transacció de lectura pròpia amb `TransactionRunner`, carrega el journal i el
pagament amb locks i executa `RefundRegistrationWorkflow::verifyCompletedResult`.
Aquest accés intern de lectura reutilitza exactament la verificació de
consulta/replay: mètode, data, identitat de retorn, banc/referència, assignacions
completes per factura i claims externs, a més de tota la procedència.
La comprovació central de fonts contrasta també `case.source_binding_hashes`, les
empremtes immutables dels vincles de productor efectivament consumits. Un
canvi posterior coherent del productor no es pot acceptar només perquè els
imports continuïn quadrant.

El compositor confronta tots els camps de la fila amb el pla reconstruït i
allibera la transacció abans que el worker reclami o enviï. Un COMMIT de lectura
no confirmat no autoritza claim ni SMTP. Després del claim es repeteix la
verificació, igualment amb lectura tancada abans de xarxa. No s'afegeix cap
writer econòmic ni es manté un lock financer mentre s'espera el transport.

**SUPERADA PER aquesta continuació**, només per al compositor propi: la
comprovació inicial limitada a journal/pagament/contacte sense revalidar la
procedència i els vincles persistits. El tall inicial i les seves proves es
conserven al commit `b75318acf7ec029c6233ea1e3042f5c1dbb68f8f`.

L'enviament requereix `--send-real`, `SIF_REFUND_NOTIFICATION_SMTP_ENABLED=1`,
`SIF_NOTIFICATION_SMTP_ENABLED=1` i els guards d'entorn existents. PRE/PROD
exigeixen també `SIF_NOTIFICATION_ALLOW_PRODUCTION=1`; DEV utilitza la bústia QA
de `SIF_DEV_SMTP_TEST_RECIPIENT`. **Tots els defaults nous continuen desactivats;
no s'han activat flags ni executat enviaments.**

El transport reutilitza `NotificationPhpMailerTransport`, les variables SMTP
canòniques (`SIF_SMTP_USERNAME`, `SIF_SMTP_ENCRYPTION`, etc.) i PHPMailer privat
de PAY. No té fallback a `mail()` ni connexió a WEB. La transacció del claim
confirma `SENDING` abans de xarxa; abans d'enviar es rellegeixen de nou fila,
cas, contacte i contingut, i s'exigeix que no hagin canviat.

| Fallada o resultat | Tractament |
| --- | --- |
| Contacte/font no verificable abans del claim | `REVIEW_REQUIRED`, fila continua PENDING; zero SMTP. |
| Empremta de productor divergent, procedència absent o ACK de la lectura no confirmat | `REVIEW_REQUIRED`, sense claim ni transport; el cas financer i UUID originals es conserven. |
| Dades canvien després del claim però abans de transport | `FAILED_PRE_SEND`, intent amb `PRE_SEND_CONFLICT`; zero SMTP. |
| Timeout/excepció de transport | `AMBIGUOUS_REVIEW`; SENDING conservat, cap reintent automàtic. |
| Acceptació SMTP i ACK del COMMIT perdut | `ACCEPTED_UNRECORDED_REVIEW`; consultar l'intent original. |
| Estat SENT preexistent | No enviar de nou. SENT acredita acceptació SMTP, no lliurament a la bústia. |

Recuperació privada d'una fallada provada **abans** de SMTP, després de reparar
la causa i amb `SIF_NOTIFICATION_RETRY_ENABLED=1` autoritzat:

```sh
php sif/scripts/run-refund-notifications.php --requeue-pre-send=UUID_NOTIFICACIO --operator=OPERADOR --reason=SOURCE_REVIEWED
```

Reutilitza `NotificationPreSendRetryService`: exigeix que tots els intents
anteriors siguin fallades `PRE_SEND_CONFLICT`, persisteix operador/motiu i torna
a PENDING. No admet un timeout ni una acceptació prèvia com a fallada segura.

Quan el proveïdor acredita acceptació d'un intent SENDING antic, després de
comprovar la prova i amb `SIF_NOTIFICATION_RECONCILE_ENABLED=1` autoritzat:

```sh
php sif/scripts/run-refund-notifications.php --reconcile-accepted=UUID_NOTIFICACIO --attempt=UUID_INTENT --operator=OPERADOR --provider-ref=SMTP-REFERENCE --evidence-ref=SMTP:EVIDENCE
```

Reutilitza `NotificationManualAcceptanceReconciliationService`, amb el mateix
intent i prova positiva; no envia un segon correu. Aquestes accions validen
primer que la fila pertany a `REFUND_REGISTERED/UC028-v1` i no recuperen files
d'una altra UC. Cap d'aquestes comandes s'ha executat contra un servei real.

## Dependències preservades i proves

Dependències de main reutilitzades sense modificar:

| Fitxer | Blob main |
| --- | --- |
| `NotificationOutboxRepository.php` | `314cbff258a0d89659e1c5b122f0f1a8dc73546c` |
| `NotificationOutboxDeliveryService.php` | `2228016293eeab6b271316fb57ea45482de8ed5b` |
| `NotificationMailTransportInterface.php` | `7c84e0c7ea65c37d17a8d1983c793fe040868392` |
| `NotificationPhpMailerTransport.php` | `85d7f8b3ae4a8b3bcd82d3f661ca4714958cff10` |
| `NotificationPreSendRetryService.php` | `d0cf419abd1d9d08b7963020e1f97270ac02d8d3` |
| `NotificationManualAcceptanceReconciliationService.php` | `90bf545ba219355db3649bb5b442bf8584e75e51` |
| `NoviceSecretaryOutboxDeliveryGate.php` | `9d3d141f4bdacbeb3cd0c7f0cbfcf02aa6d7e8b1` |

El lector/verificador d'evidència, configuració, journal, SourceResolver,
procedència i helper SQL de UC028 són dependències del mateix lot de compleció.
`TransactionRunner` és el canònic, sense modificacions. Els permisos/schema d'outbox i
delivery_attempt i el paquet PHPMailer ja pertanyen a la base canònica.

**PROVAT al tall inicial:** `php sif/tests/run-uc028-refund-notification-no-db.php`,
32 PASS / 0 FAIL; lint dels set PHP propis, 7 PASS. Classes productives reals,
PDO amb estat i transport simulats, fixtures sintètiques. Comprova contacte
absent/verificat/revocat, duplicats, quantitats discordants, receptor alterat,
text Unicode verificat, controls rebutjats, privacitat, dry-run, filtre de plantilla, claim, timeout, ACK perdut i recuperació
només de comunicació. La bateria rebutja qualsevol SQL econòmic d'escriptura.

**Continuació amb verificació completa del resultat:** **40 PASS / 0 FAIL** del mateix
runner, amb el compositor, Workflow i SourceResolver productius. La fixture té ledger,
assignacions i arestes complets, llegits mitjançant el PDO simulat estricte del
nucli; només delega SELECT financers i no substitueix el guard per un booleà.
Vuit regressions noves cobreixen mapa divergent, procedència absent, ACK de
lectura perdut, metadades del retorn incoherents, assignacions absents/extres,
claims absents/aliens i canvis després del claim amb recuperació de la mateixa
notificació. El compositor intermedi que només revalidava la procedència va
reproduir **36 PASS / 4 FAIL** davant les quatre darreres regressions; no
s'atribueix aquest tall local intermedi al commit publicat anterior. Reutilitzar
la verificació completa existent corregeix els quatre casos sense duplicar el
guard ni afegir una nova acció HTTP. El transport sintètic també comprova que el PDO és fora de
transacció quan rep l'enviament. Logs i hashes de cada tall a
la [carpeta d'evidències](../../05-proves-i-evidencies/UC-028/2026-10-28-development/README.md).

**NO EXECUTAT:** MySQL i locks reals, permisos del hosting, configuració/fitxer
de contactes real, SMTP/PHPMailer en xarxa, lliurament de correu, migracions i
activació de flags. La implementació i proves simulades no acrediten aquests
estats. La publicació i el SHA final corresponen al lliurament conjunt de UC028.
