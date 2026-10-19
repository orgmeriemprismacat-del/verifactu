# UC-112/62 · Reemissió USOC amb retirada verificada i absència de callback tardà

> **ENDURIMENT D'EVIDÈNCIA · 19/10/2026:** a més d'identificadors i estat, el guard comprova `SNAPSHOT_SHA256` amb el JSON bancari original, `BANK_EVIDENCE_SHA256` hexadecimal de 64 caràcters, `BANK_REFERENCE` i `VERIFIED_BY` no buits, i `BANK_VERIFIED_AT` exacta UTC **posterior o igual a l'expiració original i no futura**. Una fila d'auditoria sintètica sense prova completa no permet una nova `DS_ORDER`. El test PDO de retirada s'amplia amb 7 mutacions negatives sobre aquests camps. Codi implementat a la candidata, **PHP complet/MySQL/Redsys no executats en aquest tall**.

**Data:** 19/10/2026 · **Propietat:** candidat d'integració [#1181](https://github.com/orgmeriemprismacat-del/verifactu/pull/1181), amb fonts de #1096/#1098, sense fer merge a main.

## Defecte funcional

La retirada legítima `VerifiedIntentRetirementService::retire()` escriu una traça immutable a `redsys_verified_intent_retirement`, posa l'intent antic `CANCELLED` i deixa l'operació comercial en `READY_FOR_PAYMENT` amb `UUID_INTENT=NULL`. Aquest estat permet a l'alumne iniciar un nou checkout, però abans la via USOC només comprovava el valor de STATUS i els punters comercials. No verificava que hi hagués una retirada real **ni que, després de la retirada, hagués arribat un callback signat, pagament, claim o treball de cua de l'ordre antiga**.

## Codi adaptat i integrat només en candidata

El checkout especialitzat `RedsysCoursePaymentIntentService::createUsocIntent()`, després del lock existent de matrícula/operació i abans de revisar l'UUID o crear una ordre, crida `assertUsocVerifiedRetirementStillUnpaid()` **només** per a `STATUS=READY_FOR_PAYMENT`. El guard:

1. Requereix una transacció activa, operació i pagador identificats.
2. Llegeix `redsys_verified_intent_retirement` per UUID d'operació i `SOURCE_TYPE='USOC_ALUMNE'`, en ordre estable i amb `FOR UPDATE`. Si el registre és absent o la taula no està disponible, **no presumeix impagament**.
3. Compara **cada** entrada de la retirada amb `UUID_INTENT`, `DS_ORDER`, `IDPAG`, `SOURCE_ID`, `SOURCE_TYPE` de la intenció bancària original, rellegida amb lock. Ha de continuar en `CANCELLED`; un estat `PENDING` o identitat divergent és un conflicte.
4. Invoca la nova frontera de `RedsysPaymentIntentService::assertNoBankEvidenceForRetiredCourseOrder()`, que reutilitza el mateix guard privat de cinc fonts (`redsys_signed_callback_evidence`, `redsys_notifications`, `payment_transaction`, `payment_external_receipt_claim`, `redsys_callback_queue`). Exigeix SQL i font consistents per **totes** les ordres retirades, inclosa una segona retirada si n'hi ha.
5. Si qualsevol font indica un cobrament tardà o una consulta falla, retorna error/conflicte sense obrir una nova ordre i obliga a conciliació.

El guard nou del genèric està separat per l'estat esperat: `PENDING` per a reús de la mateixa ordre, `CANCELLED` per a verificar una ordre **retirada** abans de reemissió. La validació original de la fila bloquejada i el mateix algoritme de custòdia es mantenen. No es duplica SQL fiscal, no s'inventa cap prova bancària i no es crea cap registre de retirada nou. La primera compra USOC en `READY_FOR_INVOICE` segueix el flux normal.

## Regressions i límits

Ampliat el runner original `run-uc112-specialized-bank-reuse-no-db.php` amb PDO sintètic que pot retornar registre de retirada i fila antiga bloquejada. Escenaris: prova correcta, absència de registre, cadascuna de les cinc fonts tardanes, error en ledger i en `payment_transaction`, discrepància en camps immutables, fila bancària no cancel·lada, transacció inexistent, dues ordres retirades amb claim només a la segona, i neteja/restauració del cas vàlid; més control d'ordre de la crida al guard.

**PASS només a nivell de revisió de fonts:** el codi proposat inclou les lectures sota lock i reutilitza el control genèric existent. **NO EXECUTAT en aquest tall:** runner PHP complet sobre checkout íntegre, MySQL8 concurrència, Redsys real, recuperació/CHARGE/factura, AEAT/PDF/SMTP o DEV/PRE. No és un GO operatiu.

**Decisions vigents:** `DEC-UC112-RENEWAL-2026-10-16-01` exigeix banc tancat definitivament, impagat i prova auditada per a una nova ordre; UC-106 conserva la matrícula, UC-115 places PAUSADA. Cap merge, migració, DDL, flags, FTP, operació bancària o desplegament.
