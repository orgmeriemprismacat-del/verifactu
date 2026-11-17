# DEC-SIF-PACK-MAIL-AEAT-GATE-2026-11-17-01 — Mateix control de registre AEAT que CURS per als correus de PACK

- **ID:** DEC-SIF-PACK-MAIL-AEAT-GATE-2026-11-17-01
- **Data:** 17/11/2026
- **Estat:** ACORDADA per la responsable del projecte, en sol·licitar expressament aplicar a PACK el control de CURS després de detectar un correu de PACK amb factura encara no registrada a l'AEAT.
- **Abast:** UC-015 / UC-058 (PACK), notificacions `PACK_PAYMENT_CONFIRMED`, `PACK_RECEIPT_CONFIRMED` i `RECIPIENT_SCOPED_RECEIPT_CONFIRMED` quan el seu origen és PACK. No canvia el correu de resguard de GRUP sense factures adjuntes.
- **Estat de lliurament:** DOCUMENTAT i IMPLEMENTAT EN BRANCA. Prova local de política/PDO sintètic, però sense validació de MySQL8/SMTP/AEAT TEST/PAY-DEV i sense desplegament.

## Problema i decisió

CURS ja posposa la confirmació fiscal fins que `factura.ESTAT_AEAT` és `ACCEPTED` o `ACCEPTED_WITH_ERRORS`, amb PDF custodiat i integritat verificada (`CoursePaymentFiscalMailAttachment`). A PACK, els dos compositors de correus podien adjuntar un PDF `READY` sense verificar aquell estat AEAT.

**S'adopta el mateix requisit de registre AEAT per a PACK, abans de preparar l'adjunt i abans de reclamar l'enviament SMTP.** En un rebut PACK amb diverses factures s'han de verificar **totes**. El fet que un dels PDF existeixi no habilita el correu si alguna factura és pendent o rebutjada.

| Estat `ESTAT_AEAT` | Acció del correu PACK |
| --- | --- |
| `ACCEPTED` | Continuar, subjecte a validació destinatari i PDF |
| `ACCEPTED_WITH_ERRORS` | Continuar com CURS; subsanació fiscal independent pendent |
| `PENDING`, `QUEUED`, `RETRY`, `PROCESSING` | `WAIT_AEAT`, notificació PENDING, sense SMTP |
| `REJECTED`, `REVIEW`, `DEAD_LETTER`, `ERROR`, `NO_VERIFACTU`, indeterminat | `REVIEW_AEAT`, notificació PENDING, sense SMTP |

El worker posposa `WAIT_AEAT` 2 minuts i `REVIEW_AEAT` 5 minuts per no monopolitzar els 20 primers elements de la cua. `WAIT_DOCUMENT` manté l'ajornament d'1 minut. Cap ajornament es considera una acceptació AEAT; abans de qualsevol SMTP, el compositor es reexecuta amb els estats actuals.

La comprovació és de **només lectura** i reutilitza les mateixes classificacions `CoursePaymentFiscalMailAttachment::isAeatRegistered()` i `::aeatHoldReason()` de CURS. Conserva la validació del destinatari fiscal, l'autenticitat del PDF privat i la idempotència de l'outbox. No emet factures, no modifica `fiscal_queue`, no envia a l'AEAT, no crea cobraments i no reobre notificacions `SENT`.

**Abast límit:** un missatge històric `PACK_PAYMENT_CONFIRMED` sense cap UUID de factura continua essent un rebut sense adjunt i no afirma que una factura estigui registrada; no s'inventa una factura només per exigir el control. Els missatges `RECIPIENT_SCOPED_RECEIPT_CONFIRMED` de GRUP continuen el contracte específic preexistent.

## Alternatives i riscos

- **Rebut immediat i factura en correu posterior:** no seleccionat en aquesta intervenció perquè requereix separar i versionar plantilles, outbox i idempotència. Pot ser una decisió funcional posterior.
- **Bloquejar també la facturació o el cobrament si AEAT falla:** descartat; el control només és per a **l'email amb factura**.
- **Risc operatiu:** mentre el worker AEAT estigui desactivat o falli, els correus de PACK amb factura romandran pendents. Cal revisar el lot20 separadament; aquest canvi no l'activa.
- **Acceptació amb errors:** s'admet només perquè segueix exactament CURS; la gestió d'incidències/subsanació no es tanca amb el correu.

## Verificació i desplegament

- Test PHP sense BD: `php sif/tests/run-pack-mail-aeat-gate-no-db.php`, amb FakePDO, estats AEAT i múltiples factures, fallades de consulta, registres inconsistents i comprovació de connexions als dos compositors.
- QA pendent a PAY-DEV/AEAT TEST: emissió PACK amb PDF READY i AEAT PENDING (no SMTP); ACCEPTED (únic correu); REJECTED (no SMTP); dues factures amb una pendent (no SMTP); canvi a ACCEPTED (un sol enviament); reintents simultanis sense dobles lliuraments; GRUP sense regressió.
- **NO-GO PRE/PROD** fins a prova funcional d'entorn, revisió de les dependències i desplegament autoritzat. Sense migracions o activació automàtica de flags.
