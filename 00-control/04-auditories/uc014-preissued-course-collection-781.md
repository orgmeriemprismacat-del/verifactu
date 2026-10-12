# UC-014 · Cobrar una factura CURS emesa abans del cobrament

Data: 2026-10-12. Incidència #781; PR #784.

## Diagnòstic

- `RedsysCoursePaymentIntentService::lockAndAssertUnclaimed` rebutjava totes les files d'`invoice_before_payment_coverage`, també quan corresponien a la mateixa factura F1 emesa que s'havia de cobrar.
- `RedsysCourseSettlementHandler::selectReceiptPlan` ja llegeix `fact_rels`, comprova factura emesa, rectificatives, línies i `payment_allocation` i calcula la ruta `INVOICE_COLLECTION`.
- `CoursePaymentCommercialStager::stage` rebutja `commercial_operation.UUID_FACTURA` no buit. **No és equivalent** a tenir una factura preemesa: una operació de checkout nova per cobrar una factura anterior no ha de posseir aquella factura fiscal. Aquest control no s'elimina.
- `RedsysCourseSettlementHandler::linkCommercialPaymentEvent` ja fa `return` si `collectionOnly`: no sobreescriu el vincle fiscal original.

## Canvi limitat de la PR

Sota el lock d'inscripció, el checkout ordinari CURS pot passar un únic claim `invoice_before_payment_coverage` només si l'UUID apunta a una F1/serie A emesa, no rectificada i amb `fact_rels` INSCRIPCIO/ORIGIN de la mateixa matrícula. No amplia el camí USOC. El worker fiscal continua tenint l'última paraula sobre cobertura, saldo i cobrament.

## Proves i bloquejos abans de merge

1. Comprovar `php -l` i proves pures UC-014 i Redsys Course.
2. MySQL 8: factura F1 preemesa amb deute complet/parcial, rectificada, no vinculada, amb cobertura ambigua i saldo zero.
3. Callback repetit, `DS_ORDER` repetit i dues sessions concurrents: zero factures noves i un sol CHARGE efectiu.
4. Confirmar que `commercial_operation.UUID_FACTURA` queda buit en la nova operació de cobrament i que el treballador fa el vincle de `payment_allocation` amb la factura original.
5. E2E PAY → confirmació de dades fiscals → Redsys → SIF → WEB i rebuig d'enllaç revocat.

**NO-GO**: sense execució PHP/MySQL ni E2E real no es declara integrada ni apta per producció. No suavitzar el guard de l'operació comercial per resoldre el cobrament preemès.

## Preparació per pujar el codi

La porta de creació d'intenció és conservadora: un sol claim, F1 sèrie A, ISSUED, sense rectificativa, relació INSCRIPCIO/ORIGIN exacta i absència de relacions a altres inscripcions o fonts. Si no pot acreditar-ho, REVIEW/conflicte i cap redirecció Redsys.

**Codi preparat a la branca; no GO operatiu ni desplegament sense validar.** Per pujar la release cal revisar el diff, incloure la dependència i esquema del registre de cobertura, i només després executar la bateria de verificacions en DEV/TEST/PRE. Cap migració de dades productives ni activació automàtica en aquesta PR.

## 2026-10-12 · Planificació fiscal compartida (PR #803)

S'ha extret `CourseReceiptCoveragePlanner::selectReceiptPlan()` de `RedsysCourseSettlementHandler`. El worker conserva un delegador i la preparació CURS crida el mateix planificador abans de crear l'ordre Redsys, sota el bloqueig de matrícula i la transacció SIF. El planificador valida relacions, estat fiscal, línies de factura, imports, assignacions i ruta `ConfirmedReceiptInvoiceRoutingPolicy`. El preflight usa una referència interna no facturable; el worker torna a calcular el pla amb el `DS_ORDER` real una vegada validat el callback.

**Pendents de revisió abans de merge:** concordança entre `balance['paid_cents']` (fons per matrícula) i suma d'assignacions `payment_allocation` de les factures, operacions amb múltiples cobertures, saldo històric no migrat, convivència amb USE/USOC, i compatibilitat de la consulta SQL amb esquema MySQL 8. Aquesta refactorització no equival a proves d'entorn ni habilita l'ús en producció.
