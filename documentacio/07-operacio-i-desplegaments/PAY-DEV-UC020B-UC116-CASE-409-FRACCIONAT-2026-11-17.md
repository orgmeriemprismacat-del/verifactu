# WEB/PAY-DEV · UC020b/UC116: 409 al registre d'expedient documental (17/11/2026)

## Incidència real
- WEB-DEV (17/11/2026, 16:39:01 Europe/Madrid): `UC020B_EVIDENCE_FAILURE ref=eee066cee14b1d20 phase=UC116_CASE reason=UC116_INTERNAL_REQUEST_REJECTED http=503`.
- PAY-DEV (mateix segon): `UC116_ENROLLMENT_FAILURE ref=a01cbc248214f8ef phase=UC020B_CASE_REGISTRATION reason=STATE_CONFLICT http=409`.
- El WEB ja ha comprovat l'origen, el fitxer, la matrícula pendent i la confirmació de l'operació SIF. El servei WEB converteix qualsevol HTTP diferent de 200 a `UC116_INTERNAL_REQUEST_REJECTED` 503. **No acredita ni descarta** que hi hagi expedient UC116 o grant parcials. La custòdia `READY` no s'ha confirmat.

## Defecte concret localitzat al codi de main
La decisió `DEC-UC020B-FRACCIONAMENT-2026-11-17-01` i la PR #1890 fan vinculant la preferència de fraccionament dins del `QUOTE_FINGERPRINT`:
- El writer WEB grava `inscripcions.FRACCIONAT=1` i incorpora `fractionated=1` al fingerprint.
- `SensitiveDiscountPendingCommercialStager` llegeix `FRACCIONAT` i comprova el fingerprint. D'aquí que el primer staging SIF pugui donar resultat positiu.
- En canvi, `Uc020bEnrollmentEvidenceBridge::verifyOriginalWebReceipt()` tornava a llegir la matrícula **sense** `FRACCIONAT`. `SensitiveDiscountPendingReceiptIntegrity::assertMatches()` interpreta l'absència com a 0 per retrocompatibilitat, recalcula un hash de pagament únic i llança `SifException::conflict('UC020b provisional WEB receipt commitment changed.')`.

Aquesta discrepància és un **defecte reproduïble per lectura de codi** quan la matrícula de l'intent és fraccionada. **Encara no s'ha contrastat l'ID_INSC ni `FRACCIONAT` de l'operació real del log**; per això el seu 409 no es pot atribuir de manera definitiva al defecte.

## Correcció proposada
1. Afegir `FRACCIONAT` **només** a la SELECT relectora `FOR SHARE` de `Uc020bEnrollmentEvidenceBridge.php`. No crear ni alterar registres; conservar el hash original per no fraccionats i la verificació rígida per fraccionats.
2. Afegir una regressió al runner pur de fingerprints que comprovi també el cablejat SQL del bridge.
3. Classificar els conflictes SIF UC020b coneguts en codis fixos **exclusivament al log privat PAY-DEV**. S'hi distingiran especialment `UC020B_WEB_RECEIPT_COMMITMENT_MISMATCH`, `UC020B_DUPLICATE_DOCUMENTARY_CASE` i `UC020B_CASE_IDEMPOTENCY_CONFLICT`; el JSON extern, HMAC, ACL i HTTP originals no canvien.

## Validació amb només lectura (abans de cap reintent)

Identificar l'`idInsc` del JSON ja rebut a `ajax/enviarInscripcio.php`, **sense reenviar el POST**. Substituir `125000` per aquest identificador real en cadascun dels dos servidors. No compartir identitats, tokens ni dades personals.

Al servidor WEB / `web_dev`:

```sql
SELECT i.ID AS ID_INSC, i.IDPAG, i.FRACCIONAT,
       i.TIPUS_DESC, i.VALID_DESC, i.PAGAMENT,
       i.GENERAT, COUNT(r.ID_INSC) AS REBUTS_UC020B
FROM inscripcions i
LEFT JOIN uc020b_pending_enrollment_request r ON r.ID_INSC=i.ID
WHERE i.ID=125000
GROUP BY i.ID,i.IDPAG,i.FRACCIONAT,i.TIPUS_DESC,i.VALID_DESC,i.PAGAMENT,i.GENERAT;
```

Al servidor PAY / `sif_dev`:

```sql
SELECT o.SOURCE_ID AS ID_INSC, o.STATUS AS ESTAT_OPERACIO,
       JSON_UNQUOTE(JSON_EXTRACT(o.PRICE_SNAPSHOT_JSON, '$.fractionated')) AS FRACCIONAT_SIF,
       COUNT(DISTINCT v.UUID_VALIDATION) AS TOTAL_EXPEDIENTS,
       COUNT(DISTINCT e.UUID_VALIDATION) AS TOTAL_EVIDENCIES_READY_OR_OTHER
FROM commercial_operation o
LEFT JOIN discount_validation v ON v.UUID_OPERATION=o.UUID_OPERATION
LEFT JOIN discount_evidence e ON e.UUID_VALIDATION=v.UUID_VALIDATION
WHERE o.SOURCE_TYPE='INSCRIPCIO' AND o.SOURCE_ID='125000'
GROUP BY o.UUID_OPERATION,o.SOURCE_ID,o.STATUS,o.PRICE_SNAPSHOT_JSON;
```

**Interpretació:** si `FRACCIONAT=1` i el snapshot SIF inclou `true`, la regressió de relectura és una causa coherent i el canvi de SELECT la corregeix. Si `FRACCIONAT=0` o hi ha expedients previs / estats canviats, investigar el nou codi privat de conflicte i reconciliar sense duplicar.

## Límits, desplegament i acceptació
- **Branca candidata:** `fix/uc020b-uc116-fraccions-receipt-409-20261117`, sense fusió ni FTP automàtic.
- Només promoure després de revisió i proves sobre mateix commit els fitxers PAY `htdocs/src/Service/Uc020bEnrollmentEvidenceBridge.php` i `htdocs/src/Http/Uc116EnrollmentFailureDiagnostic.php`; els tests i aquest runbook no es publiquen.
- Abans de reintentar: verificar en WEB i SIF el mateix ID, el rebut, l'operació i si existeixen cas/grant/evidència. No crear un segon token, matrícula o expedient per superar el 409; no suprimir cap prova.
- El reintent controlat, si és segur, empra la **mateixa** matrícula i la capacitat original vigent, sense tornar a fer l'alta. Confirmar `PENDING`, grant `SUBMIT_EVIDENCE` i després custòdia `READY` amb SHA-256. Provar un curs fraccionat i un de pagament únic amb dades sintètiques, i comprovar el comportament de denegació d'una preferència alterada.
- Aquest canvi no habilita cobrament, factura, SMTP, AEAT, PRE ni PROD. Ni la fusió de GitHub ni els tests purs són prova d'HTTP/MySQL/FTP en hosting.

**Decisió existent respectada:** [DEC-UC020B-FRACCIONAMENT-2026-11-17-01](../../00-control/01-governanca/DEC-UC020B-FRACCIONAMENT-2026-11-17-01.md). No es pren cap regla fiscal nova.
