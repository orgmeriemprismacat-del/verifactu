# UC-058 · revalidació del payload JSON després del claim (26/10/2026)

## Abast i defecte localitzat

A la candidata de [PR #1221](https://github.com/orgmeriemprismacat-del/verifactu/pull/1221), `ManualCourseReceiptMailComposer::prepare` ja havia corregit l'equivalència de les claus d'un objecte JSON (dossier [ordre JSON](2026-10-26-manual-receipt-json-object-order.md)). Tanmateix, `ManualCourseReceiptDeliveryWorker::processOne` encara comparava `PAYLOAD_JSON` literalment entre la lectura anterior al `claim` i la segona lectura posterior al `claim`.

Aquesta comparació de bytes podia considerar alterat un objecte JSON que només havia canviat d'ordre de claus (o de serialització) sense canviar identitat, valors ni tipus. La branca pre-transport marcaria un `PRE_SEND_CONFLICT` i completaria l'intent com a `FAILED` sense enviament. **És un risc detectat per inspecció del codi, no una incidència reproduïda amb MySQL/SMTP.**

## Correcció dins del front propietari UC-058

Fitxer: `sif/src/Service/ManualCourseReceiptDeliveryWorker.php` · blob anterior `940c3c286b2223b1b7b97988e0027d254da45199`; blob corregit `401310e995cdb1488af4228bae70524cdf0b5256`; commit `9b573ebb98e0d4f6a46b035a55bc08cef5619a26`.

- Es mantenen **estrictament idèntics** els camps persistents `IDEMPOTENCY_KEY`, plantilla i versió, tipus de receptor, `RECIPIENT_HASH`, UUID fiscal, UUID de cobrament i correlació. No s'elimina cap comprovació d'identitat.
- L'únic camp retirat de la comparació **literal** és `PAYLOAD_JSON`. Es revalida amb `ManualCourseReceiptMailComposer::prepare` sobre la fila **postclaim**, que recarrega la font SIF/WEB i exigeix igualtat estricta de tots els camps/valors/tipus del payload després d'ordenar les claus de l'objecte pla; també valida el hash de correu.
- La comparació `$current !== $prepared` continua essent obligatòria. Qualsevol diferència semàntica o del destinatari provoca `PRE_SEND_CONFLICT` **abans** de `NotificationMailTransportInterface::send`, sense reenviament automàtic.
- `SENT`, `SENDING`, `FAILED` i `CANCELLED` continuen sense reintent automàtic. Una excepció/timeout després d'activar el transport continua essent `SENDING` ambigu i requereix conciliació.

No s'ha alterat l'emissor fiscal, la generació de CHARGE/F1, la taula outbox, el JSON persistent, la plantilla, el recipient, els flags o la implementació de recuperació. Aquesta correcció només afecta el consumidor de rebut manual en el seu mateix front. **Cap regla fiscal, de negoci o decisió nova.**

## Regressions i evidència

Nou contracte **només estructural**, sense BD: `sif/tests/Contract/uc058-manual-postclaim-json-pure.php`. Inspecciona el codi font, l'ordre `claim → reread → composer → comparació → SMTP`, els camps d'identitat preservats, la no-comparació de bytes del JSON i el tractament de `PRE_SEND_CONFLICT`. És una prova preparada, **no un PASS PHP executat**.

La inspecció independent JS/V8 sobre els blobs reals de GitHub ha donat **8/8 predicats estructurals PASS**, amb [JSON de traçabilitat](../../05-proves-i-evidencies/UC-058/2026-10-26-postclaim-json-structural-v8.json). El compositor corregit continua al blob `0668a9386cd3d069dc5485268b0dd69973e0e355`.

**NO EXECUTAT / ajornat #1239:** lint i contracte PHP del HEAD, runner `sif/tests/run-uc002-manual-notice-offline.php`, MySQL8, dues sessions/claim real, HTTP, SMTP, hosting/FTP i E2E. L'evidència estructural no prova que el worker faci un lliurament correcte.

## Acceptació funcional quan es reprenguin les proves a DEV

1. `php -l` del worker, compositor i contracte; executar `php sif/tests/Contract/uc058-manual-postclaim-json-pure.php` i `php sif/tests/run-uc002-manual-notice-offline.php` sobre el HEAD exacte.
2. MySQL8: rebut MANUAL ordinari i fracció amb `PAYLOAD_JSON` objecte reordenat, mateix esquema i tipus; el composer prepara el missatge. Verificar també reordenació equivalent entre lectura preclaim i postclaim sota una prova controlada, abans de cridar cap SMTP.
3. Mutar de manera sintètica import, `ID_INSC`, UUID o destinatari/hash entre lectures: rebutjar abans de transportar i marcar la incidència sense segon pagament/factura. Revalidar que `SENDING` ambigu mai es reenviï automàticament.
4. Només amb autorització separada, provar el transport amb bústia sink de DEV, sense afirmar lliurament a la safata final a partir de `SENT`.

## Estat i propietats separades

**DOCUMENTAT i IMPLEMENTAT EN BRANCA #1221**. **COMPROVAT:** 8/8 inspeccions estructurals; **PROVAT funcionalment / VERIFICAT amb MySQL o SMTP / DESPLEGAT:** NO. PR en estat DRAFT; no merge, FTP, DDL, flags, SMTP ni canvis a `main`. La recuperació posterior al COMMIT per `UUID_PAYMENT` via UC-023→UC-047→UC-058 segueix sent propietat de [#1218](https://github.com/orgmeriemprismacat-del/verifactu/pull/1218): no crear un segon recuperador aquí. Respectar `DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01`, `AGENTS.md`, 503/410 i l'ajornament de proves [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).
