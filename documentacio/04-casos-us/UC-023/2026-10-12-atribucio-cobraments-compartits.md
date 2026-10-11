# UC-002/006/021/023 — Atribució de cobraments compartits (12/10/2026)

**Estat: IMPLEMENTACIÓ PARCIAL — FUSIÓ A MAIN AUTORITZADA COM A DESENVOLUPAMENT AMB CHECKS LIMITATS, NO-GO DE DESPLEGAMENT.** Referències #629, #633 i #655 (aquesta última ja fusionada a main). No introdueix una nova decisió fiscal. Regles funcionals: DEC-FRAC-2026-10-11-01..06.

## Invariant monetari
- Un `UUID_PAYMENT` és un cobrament confirmat real; `payment_allocation` reparteix l'import per `UUID_FACTURA`; `enrollment_fund_movement` materialitza lots quantitatius per `UUID_PAYMENT`, `UUID_FACTURA`, `ID_FACTURA_LINIA`, `ID_INSC_DESTI`, tipus i cèntims.
- La suma d'assignacions per factura i les atribucions de l'operació han de quadrar. Una factura compartida NO autoritza repartir automàticament l'import total a cada inscripció.
- En canvi, baixa o devolució només es reutilitzen lots verificats d'aquella inscripció. Si hi ha atribució parcial o discrepància, retornar conflicte 409 i obrir revisió. Una quota zero per una inscripció és legítima **només si tota la fracció està quantitativament atribuïda a altres participants**; això no equival a una manca de lots.
- Reconstrucció històrica sense prova només per factura de línia única i destinatari/inscripció únics; en factura conjunta exigir prova quantitativa de l'origen.
- Línia de rectificativa fiscal i reemborsament bancari són esdeveniments diferents. No presumir propietari del compte a partir de la factura.

## Deltas aplicats selectivament de #629
- Reutilització dels lots als conciliadors de canvi i baixa, fail-closed per factures compartides amb lots absents o incomplets; zero justificat si tots els lots són d'altres inscripcions.
- Exactitud a dos decimals als payloads manuals de fraccions/devolucions, sense arrodoniment automàtic.
- Lectura dels lots originals en el graf de procedència; diagnòstic SQL de només lectura; proves pures de regressió.

## #633 — analitzada, no activada
La PR #633 només aporta la taula i el repositori de bloqueig `enrollment_payment_flow_lock` però encara no els integra als canals UC-021 ni Redsys. Afegir la migració sense l'adquisició ordenada real dels locks NO resoldria la concurrència. Es deixa separada, pendent d'una integració amb dues connexions MySQL, sense forçar un merge.

## Connexions de codi preparades en aquesta mateixa PR
- `PaymentFundAttributionIntegrityGuard` reconcilia `SUM(payment_allocation)` i `SUM(enrollment_fund_movement)` **per `UUID_PAYMENT` i per factura**; comprova que cada lot referencia una línia real i la inscripció associada. Un únic cobrament pot contenir diverses factures, però els seus lots no poden quedar orfes o duplicats.
- `GroupConfirmedReceiptFundAttributionService` reutilitza el planificador existent, amb imports de `factura_linia` i històric confirmat, per als pagaments de grup sobre factura ja existent. La connexió en `RedsysGroupInvoiceService` s'executa abans del commit, tant a emissió inicial com a pagament següent, i audita els lots.
- `RedsysPackInvoiceService` escriu ara les assignacions de cada inscripció dins el mateix callback transaccional que la factura i el cobrament, tant per snapshot congelat com pel camí legacy. Abans hi havia una crida posterior al commit o cap crida segons el camí. Això és codi a validar, no prova E2E.
- `ManualGroupInvoiceService` i `ManualPackInvoiceService` incorporen els lots dins el callback de `issueInvoice`, amb referència de procedència `MANUAL|...|IDPAG:` i validació exacta de cèntims; no utilitzen una referència Redsys simulada. Només s'aplica al cobrament confirmat que crea la factura, no al futur circuit complet de cobrament sobre factura manual prèvia.
- `sif/tests/Unit/PaymentFundAttributionIntegrityGuardTest.php` i el runner `sif/tests/run-payment-fund-integrity-pure.php` inclouen sis escenaris de consistència. Hi ha 5 controls de guarda aïllats, en un simulador `PDO` local, **PASS**; els tests exactes publicats al GitHub i els serveis encara necessiten execució en entorn real.
- Abans de fusionar, cal verificar que els serveis `GroupConfirmedReceiptFundAttributionService`, `RedsysGroupInvoiceService` i `RedsysPackInvoiceService` funcionen amb dades reals congelades i reintents; evitar atribuir automàticament factures mixtes/compensacions no acreditades.

## Pendents BLOQUEJANTS de l'atribució completa
1. Validar el contracte ara connectat provisionalment a Redsys GRUP/PACK i als cobraments inicials manuals GRUP/PACK; completar els pagaments manuals sobre factura prèvia i els rebuts mixtos entre factures de diversos participants, encara no admesos de manera general.
2. Confirmar sota una transacció els imports immobilitzats per línia i inscripció (no imports del navegador), `SUM(payment_allocation)` per `UUID_PAYMENT` i `SUM(enrollment_fund_movement)` per factura/pagament. No crear diners per reconciliació i no duplicar lots per reintents.
3. Repassar l'atribució entre diverses factures, descomptes i destinataris diferents (USOC, grup i pack) i tractar zero acreditat separadament de manca de dades.
4. Proves reals MySQL 8 amb transaccions, replays, rollback, pagaments parcials, baixa, canvi, devolució i compensació. Sense aquesta evidència no marcar VERIFICAT ni desplegar. La fusió de desenvolupament segueix l'excepció acotada documentada a DEC-INT-ATTR-2026-10-12.
5. Validar preproducció/PDF/QR/AEAT per separat.

## Evidència
Port selectiu sobre el main del 12/10. Els tests de la PR #629 s'incorporen com a codi però en aquesta intervenció encara NO consten executats en MySQL 8 ni CI. Actions té la incidència coneguda de runners indisponibles. No qualificar-los com PASS sense una execució real.

**No s'apliquen migracions ni canvis a sif_dev/sif_pre/PROD.**


## Excepció d'integració de desenvolupament (12/10/2026)
Autoritzada la fusió de #664 amb validació alternativa parcial perquè GitHub Actions no executa els jobs (runner_id=0, steps=[]). No s'eliminen els controls fiscals ni els pendents MySQL/E2E; NO-GO de PRE/PROD. Vegeu [DEC-INT-ATTR-2026-10-12](2026-10-12-criteri-integracio-pr664-ci-indisponible.md).
