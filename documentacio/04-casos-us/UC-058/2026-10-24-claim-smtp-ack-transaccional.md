# UC-058 · ACK transaccional de la reclamació i confirmació d'SMTP

**Data:** 24/10/2026. **Abast:** `NotificationOutboxDeliveryService` compartit per notificacions CURS i rebut manual; no canvia la identitat del CHARGE, F1 o missatges.

## Defecte identificat
El servei d'outbox feia `PDO::beginTransaction()` i **13** `PDO::commit()` en `claim()`, `cancelPending()` i `complete()` sense comprovar-ne el valor retornat. En particular, el COMMIT que deixa el missatge `SENDING` podia retornar `false`, però `claim()` encara concedia `should_send=true`: un worker podia començar un SMTP sense que la reclamació exclusiva hagués quedat confirmada al SIF. Un resultat dubtós no s'ha de convertir en permís de reenviament.

## Correcció
- Els tres `BEGIN` passen per `beginConfirmed()`, que exigeix `true`, neteja best-effort d'una possible transacció encara oberta i falla tancat quan és incert.
- Els **13** `COMMIT` passen per `commitConfirmed()`: només retornen estats com `should_send=true`, `SENT`, `CANCELLED` o completion `FAILED` si el COMMIT ha retornat `true`.
- `false`/excepció en COMMIT no és una denegació segura ni una confirmació: es marca com a **ambigu** i requereix inspeccionar el missatge i intent original. Les barreres existents `SENDING` (revisió, sense reintent automàtic) i les postcondicions pre-SMTP continuen vigents.
- El worker UC-002/058 rep una excepció de reclamació abans del transport i **no** ha d'enviar SMTP. Si SMTP ja s'ha acceptat però l'ACK de `complete()` és ambigu, retorna `ACCEPTED_UNRECORDED_REVIEW`, no una autorització per repetir el correu.
- La cancel·lació d'un missatge pendent també només declara èxit amb COMMIT acreditat.

## Proves preparades i límits
`sif/tests/run-uc058-delivery-transaction-ack-pure.php` cobreix `BEGIN` i `COMMIT` amb retorn `false` i excepció mitjançant PDO fake, més un control estàtic de les 16 rutes transaccionals. **Versionat, no executat** en aquest tall d'acord amb l'ajornament de validació conjunta #1239. Les proves natives PHP, dues sessions MySQL8, SMTP i E2E són necessàries en fase d'acceptació.

No modifica `503/410`, flags OFF, DDL, FTP, AEAT ni executa cap cobrament, emissió o enviament real. Compatible amb el contracte d'outbox i el canvi de rebut canònic de primera F1 (#1282).
