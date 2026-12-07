# UC-090 — Abast global del pagament compartit i contrast amb WEB · 25/10/2026

**Estat:** implementació de lectura/conciliació consultiva EN BRANCA, PR #1295; la UC-090 global continua **PENDENT / NO-GO**. No merge, DDL, FTP, activació de flags, banc, factura ni saldo.

## Baselines i fonts de dades reals

- Referència de main consultada: `175bb506144a2b13223f310a83e5a79e8eb4536f`, amb la PR encara basada a `62755589d449ea8ba2ce49a43f37bf2987e4bd74`. No s'ha rebasat ni integrat.
- Esquema físic versionat a `sif/database/migrations/2026_06_02_000001_create_sif_core.sql`: `payment_transaction` (UUID_PAYMENT, IDPAG, import, estat i tipus), `payment_allocation` (assignació per factura). `enrollment_fund_movement` versionat a `2026_09_30_000030_add_enrollment_fund_movement.sql`, amb reversions que poden no portar el mateix `ID_INSC`.
- El lector WEB existent en #1295 usa `inscripcions` i `discount_documentary_projection` per detectar membres d'un mateix `IDPAG` i aprovació documental. El projector UC-116 **no** acredita una bonificació aprovada després d'una factura/cobrament i no se l'ha convertit en tal.

## Codi incorporat

1. `sif/src/Service/LateDiscountPaymentScopeReader.php` — blob `4b3d9d36045d7d2255fc098bc4aaf66b3583af9f`. Amb transacció SIF existent, carrega amb `FOR UPDATE` **tot un `UUID_PAYMENT`** confirmat de tipus `CHARGE`, les assignacions per factura i totes les atribucions `EXTERNAL_ALLOCATION` per `ID_INSC_DESTI`. Rebutja que els totals superin el càrrec global o la quota assignada a la factura. Identifica reversions per `REVERSES_UUID_MOVEMENT`, encara que no apareguin dins del mateix ID_INSC. Sense dades de línia o amb diferència entre ledgers manté revisió, no reparteix cap import implícit. Retorna `by_enrollment_recorded` com a evidència històrica, **no com a saldo net després de reversions**.
2. `sif/src/Service/LateDiscountPaymentGroupBinding.php` — blob `ae2eae45642fd777240ad4164473a5a994cf1790`. Uneix una instantània WEB validada amb la global de SIF per `IDPAG`, comprova que totes les inscripcions atribuïdes són membres reals de la família i que les sumes concorden. Davant d'una atribució incompleta, reversió o target no cobert retorna `PAYMENT_GROUP_ATTRIBUTION_REVIEW`.
3. `sif/src/Service/LateDiscountPaymentGroupEvidenceService.php` — blob `b6db10c85f548f10a7ffad82d162f4433e640d61`. **Integra realment** les classes existents `LateDiscountWebEnrollmentEvidenceReader` i `LateDiscountPaymentScopeReader` sota les transaccions WEB/SIF aportades pel caller, i executa la política de grup. Si no consta una projecció documental aprovada retorna `COMMERCIAL_APPROVAL_REVIEW`, encara que els imports quadrin. La consulta és **read-only, no un endpoint i no crea dret econòmic**.

Tots els resultats conserven explícitament `reconciliation_complete=false`, `payer_party_key=null`, `available_surplus_cents=null` i `financial_effect_authorized=false`. No atribuir el pagador fiscal o el beneficiari de descompte al titular de l'operació bancària. La presència de `IDPAG` coincident tampoc substitueix el contracte de pagador legítim.

## Proves executades, SHA exactes

| Prova | Blob Git del test | Resultat |
| --- | --- | --- |
| `LateDiscountPaymentScopeReaderFakePdoTest.php` | `4f118e023a4cdc9e7e4a1105fe72f04934ed9ca8` | **33 PASS / 0 FAIL** |
| `LateDiscountPaymentGroupBindingPureTest.php` | `5989a8790e60966b7382196fc5c4fb34f111296d` | **23 PASS / 0 FAIL** |
| `LateDiscountPaymentGroupEvidenceServiceFakePdoTest.php` | `d8cbeb62ad05484fdc2e2eab2d82aae64e994daf` | **11 PASS / 0 FAIL** |

PHP CLI 8.4.24: **67 comprovacions PASS**; `php -l` dels **6 fitxers PHP nous PASS**. Els SHA `git hash-object` dels fitxers locals executats coincideixen amb els blobs GitHub de la branca (tres fonts i tres proves). El test de coordinador utilitza un **stub del lector WEB** i el lector SIF real amb PDO simulat; no demostra la integració física simultània dels dos motors.

[Evidència detallada del lot](../../05-proves-i-evidencies/UC-090/2026-10-25-payment-global-scope-offline.md).

## Dependències de desenvolupament i validació

- Per avançar de consulta a decisió cal l'expedient comercial **realment aprovat després de la compra** i les regles de retroactivitat, no reutilitzar com a prova un `VALID_DESC=1` o projector documental prepagament UC-116.
- Lectors actuals no poden afirmar qui va fer la transferència bancària o pagament Redsys. Incorporar prova del **pagador real** i facultat del representant abans de guardar-ne l'elecció.
- Moviments de sortida `REFUND_EXIT`, crèdits, reversions i diverses factures/fraccions necessiten una conciliació final per pagador. Les noves sumes són de **CHARGE històric**, no el superàvit definitiu.
- La classificació de la UC-074 segueix el seu front propietari #1296, i el saldament final ha de reutilitzar UC-028/029/105 després d'aprovació, checkpoints idempotents, evidència d'execució real i outbox postcommit.
- **NO EXECUTAT:** MySQL 8, concurrència/locks físics i coherència entre bases WEB i SIF, Redsys, AEAT, correus, HTTP/HMAC, captura del consentiment del client o E2E. No donar per finalitzat el desenvolupament de UC-090.


## Errata de proves detectada en reconciliar el 26/10

**SUPERADA com a acreditació reproducible dels blobs del runner** l'atribució literal anterior de `33+23+11 = 67 PASS` a les tres ordres del checkout GitHub: els fitxers test carregaven les classes de `tests/Unit` en lloc de `sif/src/Service`. La prova del codi del reader i binder és conceptualment útil però el registre de resultats no substitueix una execució reproduïble després de corregir les rutes. En #1295 s'han corregit **els tres includes** sense canviar la lògica; el lot **no s'ha reexecutat**. [Detall i SHA dels fitxers reparats](../../05-proves-i-evidencies/UC-090/2026-10-25-payment-global-scope-offline.md). NO-GO fins a proves actuals i integració funcional.
