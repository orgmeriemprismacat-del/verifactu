# UC-002 / UC-015 / UC-016 / UC-023 — registre econòmic i facturació per cobrament confirmat

**Decisió transversal vigent: 2026-10-11. Estat: NO-GO E2E.**

La decisió fiscal acordada preval sobre qualsevol especificació anterior que obligui a facturar el preu complet d'un curs/pack/grup per defecte, o que bloquegi diverses factures per una mateixa inscripció. Vegeu PR #622 (política UC-023) i PR #627 (atribució econòmica). Quan una norma requereix facturar abans de cobrar, s'ha d'emetre legalment la factura prèvia i atribuir els cobraments a aquesta.

## 1. Distingir quatre imports, sense confondre'ls

- **Obligació comercial**: total contractual i descompte fixos, inclòs Alumne PrisMa + fraccionament.
- **Cobrament real**: import efectivament rebut i confirmat. Un `payment_transaction` per moviment real, reintents idempotents i sense inventar ingressos.
- **Cobertura fiscal ja emesa**: import de factures vigents que cobreix aquesta obligació, i saldo no cobrat de cada factura; `fact_rels` pot relacionar moltes factures amb una inscripció.
- **Import pendent de facturar**: part del cobrament actual que no està coberta per cap factura fiscal prèvia. Es factura ara segons el règim fiscal autoritzat; el deute que encara no s'ha cobrat no es factura automàticament pel simple inici/final acadèmic quan no hi ha obligació legal de fer-ho.

## 2. Enrutament de cada rebut confirmat (obligatori)

Dins d'una transacció SIF: bloquejar obligació, rebuts, factures, `payment_allocation`, `enrollment_fund_movement`, relacions fiscals i clau idempotent del rebut. Classificar la legalitat d'emissió abans del cobrament segons destinatari i exempció.

1. Si tot el rebut té cobertura en **factures ja emeses**, registrar-ne **només** el `CHARGE` i les assignacions; no emetre una factura.
2. Si no té cap cobertura: **una nova factura només per l'import rebut**. La factura fiscal té UUID/numero/registre VERI*FACTU/document PDF+QR, i la mateixa inscripció pot tornar a aparèixer en factures posteriors.
3. Si una part està coberta i una altra no: assignar la part coberta a factures existents i emetre una nova factura **només per la diferència no facturada**. Cap doble facturació.
4. Si el destinatari obliga a una factura anterior, o hi ha anticips/correccions/rectificacions dubtosos: no emitir tard i sense evidència; passar a revisió/conciliació, mantenint la traça del cobrament quan legalment sigui procedent.
5. Cada notificació Redsys duplicada o reintent de treballador ha de retornar el mateix conjunt `UUID_PAYMENT` i factures. No es reemeten imports per un replay.
6. Si la prestació comença o finalitza sense cobrament nou, mantenir deute/venciment/reclamació, estat acadèmic independent. No inventar factures automàticament quan no les exigeixi la normativa.

**Font normativa:** art. 2 i 3 del RD 1619/2012 (https://www.boe.es/eli/es/rd/2012/11/30/1619/). Una factura de formació exempta sota l'art. 20.Uno.9 de la Llei 37/1992 ha d'incorporar la menció normativa d'exempció al document (també quan és un avançament o una factura de fracció). La clau E1 del mapping fiscal no substitueix la comprovació visual del PDF.

## 3. Reutilitzar un únic llibre econòmic

- `payment_transaction`: cobrament real, `UUID_PAYMENT`, DS_ORDER o identificador immutable de transferència.
- `payment_allocation`: import d'aquell cobrament assignat a cadascuna de les factures existents o acabades d'emetre (després de reservar el número fiscal de manera idempotent).
- `enrollment_fund_movement`: part del cobrament que correspon a cada inscripció i línia `factura_linia`, sense duplicar `CHARGE`.
- `enrollment_fund_movement_provenance`: origens i destins de transfers/devolucions/compensacions, preservant la procedència d'un cobrament.
- `factura`, `factura_linia`, `fact_rels`: cada factura pot cobrir una part de l'obligació i cada inscripció pot aparèixer en diverses factures. Per a factura manual multiinscripció, cada línia i cobertura són explícites.
- `web_dev.fact_rels` i projeccions de gestió només reflecteixen les referències. El saldo i els imports de fraccions són autoritat del SIF.

**Titularitat**: pagador, receptor fiscal, alumne i titular dels diners poden ser diferents. El planificador `EconomicPaymentDistributionPlanner` valida cèntims, quotes i evidència quan no coincideixen, però **encara no guarda** la titularitat. No inferir un dret de devolució només a partir de l'alumne o del NIF del pagador.

## 4. Integració pendent i prioritats

- [ ] P1: integrar classificació de rebut existent/no facturat/mixt als workers Redsys i transferències, emissió fiscal i `PaymentService` amb transacció i replay; no bloquejar els rebuts només perquè ja hi ha factures **parcials**.
- [ ] P2: múltiples `UUID_INTENT`/DS_ORDER per `IDPAG`, saldos SIF reals, i snapshot de contracte immutable separat de `payment.amount`.
- [ ] P3: packs, grups i manuals han de fer distribució **per rebut**, amb línies de factura proporcionals a les fraccions facturades; línies de factura per import complet **només** si la factura completa ja era legalment emesa. Els serveis `PackPaymentCommercialStager`, `PackEnrollmentFundAllocationService`, `ManualInstallmentPaymentPayloadBuilder` i `PaymentRepository::assertInstallmentAllocationsAllowed` encara exigeixen adaptacions.
- [ ] P4: devolucions, transferències, compensacions, canvis i baixes han de conservar la genealogia monetària; rectificativa i retorn són decisions independents.

## 5. Abast real d'aquesta branca

`EconomicPaymentDistributionPlanner` **només distribueix cobraments contra cobertura fiscal existent**. Si cal una factura nova, primer s'ha de planificar l'emissió de la part no coberta i crear-ne les línies fiscals pertinents; després s'utilitzen les referències reals per a l'assignació. Aquest component no emet factures, no persisteix diners ni decideix tipus rectificatiu.

La política `ConfirmedReceiptInvoiceRoutingPolicy` incorporada a PR #622 cobreix els casos d'assignació a factura prèvia, emissió de part no coberta i rebut mixt, **encara com a codi pur, no connectat**.

## Invariant fiscal per línia, corregit en aquesta branca

El paràmetre `coverage` de `EconomicPaymentDistributionPlanner` exigeix ara **`line_total` per a cada fila d'atribució**. No és suficient que cadascuna tingui una quota vàlida: si diverses inscripcions comparteixen una sola `factura_linia`, la suma de les quotes `total` ha de coincidir exactament amb el `TOTAL` immutable real de la línia i tots els `line_total` d'aquella línia han de ser idèntics.

Això evita tant una assignació incompleta (70 € declarats sobre línia fiscal de 100 €) com una duplicació (70 + 40 sobre 100 €). S'han incorporat casos de prova específica de 70 + 30 i errors. El planificador **encara no consulta** `factura_linia` a MySQL: el constructor de `coverage` haurà d'obtenir `line_total` directament de la factura immutable, no de la petició HTTP.

## 6. Proves de GO

- [ ] Rebut 50+40 per curs 90: dues factures, dos cobraments, mateixa inscripció, cap factura de 90.
- [ ] Factura empresa 90 emesa abans de pagar: dos cobraments, **una sola** factura.
- [ ] Rebut 50 on una factura prèvia té 20 pendents: assignació 20 + factura nova 30.
- [ ] Pack amb 3 fraccions, grup amb dues inscripcions i titular diferent, factura manual amb diverses inscripcions; totals per línia i titular exactes a cèntim.
- [ ] Curs completat però impagat: ni factura d'ofici ni pèrdua de deute (si legalment no és obligatòria); pagament posterior emet la part no coberta.
- [ ] Article 20.Uno.9 llegible al document d'emissió de cada factura de curs exempt; PDF+QR/XML i registre fiscal individual.
- [ ] Callback/reintent/concurrència: mateixa factura/UUID payment i cap duplicat; import diferent pel mateix DS_ORDER, 409.
- [ ] Rectificativa sense reemborsament, reemborsament sense rectificativa, compensació, canvi de curs i baixa: traça origen/destí completa.
- [ ] MySQL `sif_dev` + `web_dev` i preproducció amb evidència; permisos, rols/HMAC/certificat; sense desplegament de producció fins aprovació.

Les proves pures, sense BD, no impliquen disponibilitat del circuit operatiu.
