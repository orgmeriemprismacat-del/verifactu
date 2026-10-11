# UC-005 — Import facial rectificatiu, efecte fiscal net i diners

> **Port selectiu (11/10/2026):** s'integren exclusivament la calculadora aritmètica i les seves proves pures. `RectificationCommandService::preview` i les proves MySQL de la PR #556 **no** s'han integrat aquí. La calculadora no habilita rectificatives, cap pagament ni devolucions.


**Data:** 2026-10-11. **Estat:** política aritmètica implementada en una classe pura i proves escrites. **No integrada** encara als executors, lectures de deute, UI o exportacions. No autoritza emissió AEAT ni R sobre R.

## Tres imports diferents

1. **Total facial de la factura rectificativa:** `totals.total` de la R; en I és el delta i en S és el total final corregit.
2. **Efecte fiscal net:** `RectificationFiscalEffectCalculator::effect(mode, total_R, originalTotalImmutable)`. En I = total_R; en S = total_R - total original rectificat. L'original ha de venir del registre fiscal immutable, no de l'import pagat.
3. **Diners a retornar, compensar o mantenir com a saldo:** exclusivament del dret comercial/documentat i dels cobraments externs confirmats amb la seva provenance. Mai es deriven automàticament d'1 o 2.

| Cas sintètic | Original fiscal | R I | R S facial | Efecte fiscal net | Retorn bancari |
|---|---:|---:|---:|---:|---|
| Rectificar F1 150 a 120 | 150 | -30 | 120 | -30 | No es dedueix |
| Rectificar F1 150 a 0 | 150 | -150 | 0 | -150 | No es dedueix |
| Rectificar R prèvia -1000 a -800 | -1000 | +200 | -800 | +200 | No es dedueix |
| Receptor incorrecte, sense canvi d'import | 150 | No decidir només per import | 150 | 0 | No es dedueix |
| Duplicat de CHARGE amb F1 correcta | 150 | Cap R per duplicat | Cap R | 0 | Duplicat a reconciliar |

`RectificationFiscalEffectCalculator` treballa només amb strings monetaris de precisió exacta (cèntims), sense floats; exigeix total original en S i **no** el calcula a partir de `payment_transaction`. La nova classe no crea devolucions ni altera `factura`.

## Bloquejos comprovats a main

- `RectificationCommandService::prepare` rebutja qualsevol S facial negativa. La FAQ oficial AEAT mostra una R4 S amb total negatiu al rectificar una R negativa; el bloqueig universal no és una descripció completa de normativa.
- `FiscalRectificationTypeCompatibility::assertCompatible` rebutja qualsevol R com a factura d'origen: **R sobre R no executable** per aquesta via. Per permetre casos validats cal un nou contracte UC-074 amb cadena fiscal immutable, motiu legal i proves completes.
- `ManualRectificationPayloadBuilder::fiscalTotals` rebutja total final 0. La classe de càlcul aritmètic admet 0, però **això no habilita S=0** al builder/AEAT.
- `UsocCancellationExecutionService` continua remetent diferències negatives I i no transmet `source_enrollment_id` a `ManualRefundService`. El ledger per pagador i les proves bancàries continuen bloquejades. PR #545/#550 tracta el filtre de fonts.
- L'orquestració USOC no és atòmica entre dos pagadors: `InvoiceService` usa `TransactionRunner::run`, que obre una transacció pròpia incondicional. No embolicar tot el cicle dins `beginTransaction` sense redissenyar la transacció/recovery; requereix saga amb checkpoints i idempotència.

## Proves i abast

Executar `php sif/tests/run-uc005-fiscal-guards-unit.php`: inclou nou test pur per I, S, R negativa sobre R, S=0 aritmètic, precisió i errors. **No** equival a regressions de MySQL, XSD/XML, PDF/QR, família fiscal ni AEAT TEST. No habilitar la classificació fiscal R→R, S negativa o S=0 en producció sense aquestes proves i el contracte funcional complet.

Font: [AEAT — Procediments de facturació VERI*FACTU](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html), rectificació per substitució, opció 1, i exemples de rectificació de R prèvia.

## Addenda: integració de lectura UC-005 en aquesta branca

`RectificationCommandService::preview` retorna `fiscal_effect` independent de `totals.total`: per I informa el delta del payload; per S només calcula `final-original` si troba `ImporteTotal` a l'alta AEAT immutable. Quan falta aquesta prova, `amount=null` i `source=IMMUTABLE_ORIGINAL_UNAVAILABLE`: no mostra un import fals. El camp `refund_amount` és sempre `null` i no autoritza moviments econòmics. Proves d'integració escrites per preview I i S (sense executar sobre `sif_test`). L'emissió fiscal i les proves E2E continuen NO-GO.
