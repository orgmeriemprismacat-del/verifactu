# DEC-INTRA-AVISOS-ENLLAC-PAGAMENT-CORREU-2026-11-21-06

**Data de comprovació:** 21/11/2026.
**Estat:** INCIDÈNCIA TÈCNICA CONFIRMADA; **CONTRACTE D'ENLLAÇ DURADOR PENDENT DE RESOLDRE I VALIDAR**. No s'aprova ni s'implementa aquí un nou mètode d'autenticació.
**Abast:** comunicacions de l'apartat `/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php` i la PR #1957.
**Continuïtat:** DEC-INTRA-CONSULTES-PAGAMENTS-WEB-FIRST-2026-11-20-03 i DEC-INTRA-AVISOS-CUA-INDIVIDUAL-2026-11-20-04.

## Evidència del codi vigent

- `web/app/CourseCheckoutToken.php` defineix explícitament `TTL_SECONDS = 1800` (30 minuts); `issue()` crea un HMAC que conté `IDPAG`, ID de matrícula i caducitat.
- `web/app/inc/ExistingCoursePaymentAccess.php::secretaryLink()` torna una URL de format `https://pay-<entorn>.prisma.cat/pagament/#v1.<idpag>.<matricula>.<caducitat>.<mac>`, després de verificar la unicitat d'IDPAG i les dades WEB. Aquest enllaç **pot caducar abans que l'alumne obri un correu de recordatori**.
- `web/app/inc/Uc107ConfirmationTokenV2.php` permet un token V2 de confirmació sense venciment incorporat, però la seva emissió per Secretaria passa per `intranet/app/pages/confirmacio-matricula.php` i `Uc107RecoveryPrivateClient::secretary()`, que exigeixen sessió, rol, CSRF i **verificació explícita de la identitat del destinatari**. No és un substitut automàtic per a un enllaç de recordatori massiu.
- La versió inicial de `IntranetRoutinePaymentInstructions` només comprovava el domini i no acceptava fragments, cosa que **rebutjava el format real UC-106** i admetia URLs arbitràries sota el mateix host. No era una prova de titularitat ni de durabilitat.

## Restricció implementada ara

- `IntranetPendingNoticePaymentLinkPolicy::inspect()` reconeix les formes canòniques dels enllaços UC-106 (temporal) i UC-107 (verificació individual necessària), **sense afirmar que el seu HMAC/AES és vàlid**. Rebutja altres rutes, dominis, ports, credencials, consultes i fragments inesperats.
- `IntranetPendingNoticePaymentLinkPolicy::assertEmailSafe()` **no autoritza actualment cap dels dos formats** per a un correu rutinari: no hi ha un contracte aprovat d'enllaç durador amb accés autenticat per codi. L'aplicació mai ha de deduir l'enllaç a partir d'un IDPAG o enganxar el fragment d'una sessió de Secretaria.
- `IntranetRoutinePaymentInstructions::append()` continua retornant **intacte** el missatge quan `WEB.A_PAGAR/PAGAMENT` indica import cobert, però per a `PENDING` queda bloquejat per la política d'URL. Manté la plantilla original com a base per quan s'aprovi el canal.
- `IntranetPendingNoticeOutboxPolicy` manté `HOLD_PAYMENT_LINK` i ara en precisa la causa `DURABLE_EMAIL_PAYMENT_ACCESS_NOT_APPROVED`.
- A la pantalla l'enllaç UC-106 apareix només com a **accés temporal de Secretaria per a ús immediat**. Mai s'ha d'adjuntar a un correu retardat.

## Resolució futura pendent

Cal definir i provar un enllaç de pagament apte per a correus, amb durada adequada i codi d'accés en obrir-lo, destinatari i matrícula verificats al servidor, control de revocació, cap pagament duplicat i verificació actual del saldo WEB. No reutilitzar silenciosament la confirmació UC-107 ni les claus de la intranet.

Qualsevol canvi de contracte ha de concretar qui emet el token, URL, caducitat, vincle al destinatari, codi d'accés, auditories, proves automàtiques i UX. Fins que no estigui validat, **no alliberar els HOLD_PAYMENT_LINK ni activar SMTP per a matrícules pendents**.

## Proves i estat

Proves locals PHP 8.4.24 executades sobre els blobs GitHub exactes (verificats amb `git hash-object`):
- `intra-pending-notice-payment-link-policy-no-db.php`: **33/33 PASS**;
- `intra-routine-payment-instructions-no-db.php`: **14/14 PASS**, després de corregir-ne un error de sintaxi en el propi test.

No s'ha executat MySQL, SMTP, HTTP ni un desplegament. **Documentat i implementat a la PR #1957 en branca, encara NO a main.**
