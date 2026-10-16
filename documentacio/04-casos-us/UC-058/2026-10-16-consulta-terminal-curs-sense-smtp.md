# UC-058 → UC-014 · Consulta CLI terminal de notificacions CURS sense SMTP

**Tall auditat:** `main@ec5b776ce2a7c9146a2577744c2adc0c705aa092` després de les fusions #949/#835/#838/#875/#909. **Estat del canvi:** BRANCA; no integrat fins a fusió expressa. Cap test ni desplegament executat en aquesta continuació per indicació de la responsable.

## Invariant i problema concret

La PR #909 està integrada a main i deixa correctament els errors de configuració SMTP o de plantilla **abans** del claim de PENDING. El seu dossier mantenia un límit conegut: invocar el worker privat amb un UUID d'un missatge ja `SENT` podia fallar en preparar SMTP sense poder retornar `ALREADY_SENT`, tot i que no hi ha res a enviar. També obria la connexió WEB i carregava el vendor PHPMailer per a aquesta consulta.

El canvi proposat **no reobre el cobrament, la factura o el mateix correu**. Reutilitza `loadCourseNotification` (validació de plantilla, tipus, factura i pagament) i observa `STATUS` de la fila SIF. Si és `SENT`, `SENDING`, `FAILED` o `CANCELLED`, imprimeix només `uuid_notification`, `status` i un codi de motiu estàtic i surt sense preparar WEB/SMTP, sense `claim()` i sense `send()`.

Els estats terminals corresponen als motius existents del servei `NotificationOutboxDeliveryService::claim`: `ALREADY_SENT`, `AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW`, `FAILED_REQUIRES_REVIEW` i `CANCELLED_OBSOLETE`. Un estat desconegut rebutja l'operació sense efectes. `SENDING` ambigu i `FAILED` continuen exigint revisió, **mai** reenviament automàtic.

## Circuit PENDING preservat i concurrència

L'elecció automàtica encara selecciona únicament `PENDING` vençut i plantilla `COURSE_PAYMENT_CONFIRMED`. Un UUID explícit en `PENDING` obre WEB, verifica destinatari i hash, comprova el sink DEV, exigeix els fitxers propis PHPMailer i prepara el missatge HTML/text abans de `claim`; només un `claim` amb `should_send=true` pot arribar a `mail->send()`. Aquest `claim` torna a revisar i bloquejar la fila SIF amb la lògica UC-111 actual. Una transició concurrent cap a `SENT/SENDING` entre la lectura inicial i `claim` queda subjecta al bloqueig ja existent i no autoritza un segon enviament.

Una lectura terminal sense bloqueig és només un **estat informatiu al moment de la consulta**; no substitueix conciliació SMTP ni una prova de recepció de correu. La connexió SIF continua sent necessària; no s'exposa ruta pública HTTP, ni tokens, ni PII.

## Procedència i fitxers

| Fitxer | Classificació |
| --- | --- |
| `sif/scripts/process-course-notification-outbox.php` | Adaptat en branca des del blob main `ed68b2143cd2d897332975106e3012a74baa1c1e` integrat per #909. |
| `sif/tests/Contract/uc058-course-preclaim-pure.php` | Adaptat en branca des de `6fcb6fa10509336f8f73653d06d7fdbb62dd6db8`; afegeix comprovacions d'ordre sense substituir proves de BD/SMTP. |
| `NotificationOutboxDeliveryService` | Ja integrat; immutable en aquest lot, conserva lock i journal UC-111. |
| `#902` PACK/REGAL i `#882` GRUP | Fronts propis; no es toquen. |
| `original/` i `codi-drive/` | Fonts històriques, sense modificacions ni restauració de `MailSMTPComvive`. |

## Decisions i verificació

Aplica `DEC-GOV-2026-10-11-01`, la decisió del vendor propi PAY `DEC-UC014-PAY-PHPMAILER-2026-10-14-04` i la separació de transport de `DEC-UC014-REDSYS-EMAIL-WEB-2026-10-14-03`. No crea una regla de negoci fiscal/comercial.

**Revisió estàtica:** ordre SIF → terminal → WEB → sink DEV → PHPMailer → render → claim → send comprovat als fitxers modificats. **Proves disponibles, NO EXECUTADES per ajornament exprés:** `php -l sif/scripts/process-course-notification-outbox.php`; `php sif/tests/Contract/uc058-course-preclaim-pure.php`; prova amb UUID `SENT` i credencials SMTP absents; PENDING amb plantilla invàlida, dues instàncies, timeout/correspondència amb journal, entrega a bústia QA, i tests MySQL d'outbox. No inferir PASS d'execució d'una comprovació estàtica.

**Operació:** NO desplegat, cap FTP, flag, migració, enviament SMTP, Redsys o AEAT. La UC-058/UC-014 no es pot tancar només amb aquesta correcció; els pendents de configuració i d'evidència d'entorn segueixen en NO-GO.
