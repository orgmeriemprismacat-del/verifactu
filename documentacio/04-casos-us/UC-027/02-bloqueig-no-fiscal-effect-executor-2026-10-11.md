# UC-027/072 — guard actiu de NO_FISCAL_EFFECT a l'executor (11/10/2026)

Aquesta integració és **parcial de la PR #516**. El servei `EnrollmentCancellationExecutionService::assertFiscalEvidence()` ara consulta `CancellationNoFiscalEffectEvidenceGuard` — incorporat prèviament a `main` via PR #591 — en lloc d'acceptar qualsevol esdeveniment `FISCAL_CORRECTION_CLASSIFIED` de la mateixa factura.

## Contracte corregit
- Amb una factura emesa, `NO_FISCAL_EFFECT` exigeix una decisió **explícita** `NO_FISCAL_EFFECT` de UC-074, vinculada a la factura original, amb política, motiu i fingerprint presents. Classificacions `RECTIFICATION`, informació buida o contradictòria provoquen **409 abans de registrar diners i abans de l'avanç acadèmic**.
- Amb cap factura emesa es manté la ruta separada ja existent. Amb més d'una factura s'exigeix conciliació explícita.
- Les rutes `RECTIFICATION_COMPLETED`, imports i estat de reemborsament **no es modifiquen** en aquesta PR. No s'autoritza cap nova R, I/S, R sobre R, subsanació o retorn bancari.

## Bloquejos que es mantenen
1. El productor UC-074 encara no aporta una decisió `NO_FISCAL_EFFECT` amb procedència verificable, de manera que determinades baixes facturades fallaran de forma deliberada amb 409. Mostrar-les en revisió manual, no ignorar el bloqueig.
2. `source_fingerprint` només s'exigeix com a camp: **no es recalcula contra l'original sota lock**.
3. `RECTIFICATION_COMPLETED` continua necessitant l'enllaç entre classificació, R emesa i causalitat econòmica/fiscal real. Aquesta és la resta pendent de la #516.
4. Proves unitàries dels guards disponibles, runner `sif/tests/run-cancellation-no-fiscal-effect-pure.php`; nou contracte estructural `sif/tests/run-uc027-runtime-no-effect-wiring.php`. **Cap prova del HEAD/MySQL/preproducció s'ha executat o certificat des d'aquesta integració.**
5. No desplegar ni executar devolucions fins completar proves MySQL descartables de baixa sense cobrament, R aprovada, USOC/PACK/GRUP, retenció parcial, retorn extern confirmat, permisos, idempotència i auditories.

Integrar a `main` no és desplegar a `sif_pre` o `factures`. Per a les versions reals cal aprovació funcional i proves E2E.
