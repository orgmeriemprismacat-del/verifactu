# UC-015 — Confirmació per rebut de PACK amb SIF atòmic

Estat: **correcció proposada a PR #776, pendent de proves integrades i fusió**. Incidència #745; relacionat #679 i #701.

## Invariant transaccional

El cobrament PACK en mode `SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1` només està autoritzat a DEV/TEST. La notificació `notification_outbox` queda persistida dins el mateix COMMIT SIF que CHARGE/atribucions i, quan correspon, factura. Si l'encuament falla, el primer rebut fa rollback de l'emissió i del moviment econòmic. En replay no es creen nous CHARGE/factures: es valida el rebut original i s'assegura la presència idempotent de l'outbox.

`idempotency_key=NOTIFY|PACK_RECEIPT_CONFIRMED|ORDER:<DS_ORDER>`. Una entrada per rebut; vinculació `UUID_PAYMENT` i correlació `REDSYS|<DS_ORDER>`.

## Contracte del missatge

`PACK_RECEIPT_CONFIRMED/v1` és un **avís de rebut confirmat**, no un justificant de pagament total del PACK. Inclou el `receipt_amount` que quadra amb el CHARGE, identificadors de pack i inscripcions, `DS_ORDER`, `UUID_PAYMENT`, i `invoice_allocations` amb UUID factura, número visible i import assignat. Per un sol rebut repartit en diverses factures **no s'ha d'afirmar que només hi ha una factura**. El destinatari deriva de la font congelada del PACK, no del navegador. El processament d'email és separat, mai SMTP dins del COMMIT.

**Pendent:** verificar que el renderer/sender coneix aquesta nova plantilla i tracta factures múltiples i parcials; no activar correus si no s'ha verificat. Mantenir `PACK_PAYMENT_CONFIRMED/v1` legacy sense afirmar que una fracció liquida tot el PACK.

## Proves de tancament

- 80 + 130, replay: 2 CHARGE i 2 notificacions, cap duplicat per ordre.
- Preemesa i rebut mixt amb 2 factures (assignacions quadren exactament en cèntims).
- Injecció de conflicte en inserir l'outbox: rollback del primer CHARGE/factura, conservant el missatge preexistent.
- Simular caiguda després del COMMIT SIF i abans de la projecció WEB; reexecució idempotent sense correu/CHARGE duplicat.
- Proves MySQL `sif_test*`, runner Redsys real, contracte de plantilla i entrega SMTP controlada. Flag OFF fora d'un test explícit. PRE/PROD NO-GO.

Aquest document no equival a una decisió d'activar el nou circuit ni a evidència d'execució E2E.
