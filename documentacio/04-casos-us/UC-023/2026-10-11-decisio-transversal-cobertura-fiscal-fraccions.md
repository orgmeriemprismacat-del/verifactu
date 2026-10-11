# Decisió transversal: factura per cobrament confirmat, fins que ja estigui cobert

**Data:** 2026-10-11. **Prioritats:** worker/anticipaments, Redsys, packs-grups-manuals, devolucions/rectificatives. **Estat:** NO-GO.

## Regla funcional, amb excepcions

Una inscripció pot tenir N cobraments i N factures. Per cada cobrament confirmat, el SIF ha de comprovar les factures **efectivament emeses i vàlides** que cobreixen l'obligació: assigna la part del rebut encara pendent de cobrar en aquestes factures i emet una nova factura només per la part del rebut que NO té cobertura fiscal. Si existeix una factura prèvia completa, no es torna a facturar cada fracció; si existeixen només factures parcials ja cobrades, no impedeixen una nova factura pel nou rebut.

L'import comercial total (`commercial_operation.NET_AMOUNT` / `inscripcions.A_PAGAR`) no equival a `factura.TOTAL`: la factura d'una fracció pot ser menor. Descomptes aprovats (inclòs Alumne PrisMa) han de quadrar entre tots els documents, sense descomptar dues vegades ni crear imports ficticis.

La regla d'emetre factura quan es cobra **no pot ajornar una emissió exigida per la llei abans del cobrament**: validar destinatari empresa/professional, administració o altra obligació prèvia. El curs exempt Art. 20.Uno.9 LIVA pot ser diferent d'altres productes E1. Quan s'emet factura d'ensenyament exempt: imprimir la menció expressa de l'article al PDF, a més del desglossament fiscal AEAT E1.

No emetre factures automàticament per inici o final de curs quan no correspon legalment i no hi ha cobrament. Conservar el saldo deutor, venciment, morositat, reclamació i el progrés acadèmic independent.

### Contracte pur ja afegit a aquesta PR

`ConfirmedReceiptInvoiceRoutingPolicy::plan(contractTotal, paidBefore, receiptAmount, issuedCoverage, idpag, receiptReference, fiscalTiming)`

- `issuedCoverage`: cada factura vigent amb UUID, ordre fiscal validat, **import de cobertura atribuït a aquesta obligació** i cobrament previ atribuït a aquesta obligació. No passar-hi el total d'una factura de grup si només cobreix una part del grup.
- `fiscalTiming = ON_RECEIPT`: retorna l'assignació a factures anteriors + la part nova que cal facturar, exacta a cèntims.
- `fiscalTiming = PREINVOICE_REQUIRED`: rebutja import sense cobertura anterior; requereix circuit legal de factura prèvia i conciliació.
- `paidBefore` ha de quadrar amb les imputacions històriques; si hi ha devolucions/canvis/rectificacions pendents de consolidació, bloquejar fins que s'hagin resolt els saldos de la família fiscal.
- Cap fila d'aquesta política no autoritza emetre o escriure a BD; només `InvoiceService` + `PaymentService` + worker idempotent poden persistir.

## Auditoria de bloquejos a main

| Punt | Condició vigent incompatible | Acció segura |
| --- | --- | --- |
| `InvoiceService::assertCommercialCoverageAvailable` | Rebutja qualsevol factura posterior al mateix origen comercial, fins i tot si la primera només cobria una fracció | Substituir prohibició binària per verificació transaccional de cobertura **per import, font, destinatari i família fiscal**; conservar bloqueig contra sobrecobertura |
| `CommercialOperationRepository::linkInvoice` | `UUID_FACTURA` singular per operació | Conservar com a referència històrica inicial, però establir un model d'associació 1:N verificable, sense sobreescriure-la |
| `PackPaymentCommercialStager::stage` | Compara `NET_AMOUNT` comercial amb `expectedAmount` de cobrament | Separar total comercial de cada fracció, congelar snapshot i dates |
| `PackEnrollmentFundAllocationService` | Exigeix `factura.TOTAL === payment.IMPORT` i assignació completa de totes les línies | Permetre línies/fraccions de les factures **actualment emeses**, amb percentatges/cèntims reals de cada rebut |
| `CourseEnrollmentFundAllocationService` | A main exigeix factura total igual a rebut | Fix parcial en PR #622, però falta worker + model 1:N |
| `ManualInstallmentPaymentPayloadBuilder` | Té un únic `id_insc`, i el bloc `allocations` apunta a una sola factura | API multipatró amb particions per cada inscripció/factura/línia i titular, sense inventar `CHARGE` |
| `PaymentRepository::assertInstallmentAllocationsAllowed` | Fa servir `inscription_id` global per totes les assignacions | Validar cada partició contra la cobertura/propietat corresponent |
| `VerifactuFiscalPdfRenderer::taxMetadata` | Pot mostrar `E1` sense la cita literal 20.Uno.9 | Mostrar referència educativa explícita quan la classificació congelada confirmi que és ensenyament exempt; no posar 20.Uno.9 genèric per tota E1 |
| `enrollment_fund_movement` | Relaciona diners amb inscripcions i factures, però no acredita sempre el titular jurídic | Persistència immutable separada de titular, fonament i document justificatiu |
| `RedsysCourse/Pack/GroupPaymentIntentService` | Algunes vies fan servir instantània de pagament total/UUID intent únic | Permetre successius DS_ORDER per una mateixa obligació amb control de saldo SIF |

## Invariants que hauran de passar realment

1. `sum(invoice_allocations)` per rebut = `payment_transaction.IMPORT`. Si la factura no existeix encara, la part nova s'emet **només** per l'import no cobert i el repartiment inclou el nou UUID fiscal.
2. `sum(enrollment_fund_movement.EXTERNAL_ALLOCATION)` per rebut = cobrament confirmat assignable, sense inventar drets de titularitat.
3. `sum(cobertura fiscal neta)` per obligació <= `contract_total` (tenint en compte les rectificatives com a família fiscal i no com a import pendent lliure).
4. `sum(cobrament net conciliat)` per obligació <= saldo comercial efectiu; els refunds/compensacions/canvis preserven la seva genealogia.
5. Començar o acabar un curs sense pagament no crea res per si mateix en els casos de consumidor exempt sense obligació legal; els deutes segueixen vius.
6. Rebuts diferents => identitats econòmiques diferents; mateix DS_ORDER i mateix import => replay sense reemetre; mateix DS_ORDER amb import canviat => conflicte.
7. Cada factura emesa té número fiscal, UUID, registre VERI*FACTU, PDF+QR/identitat i menció d'exempció Art. 20.Uno.9 quan correspon.
8. Devolució i rectificativa independents; traçabilitat de cada cèntim i cada origen/destí.

**Verificació requerida:** MySQL real `sif_dev`, 2 intents Redsys successius, casos mixtos, condició de carrera, PDF/QR verificat, conciliació amb `web_dev`/`gestio_dev`, i preproducció. Els tests purs no donen GO.

Normativa principal: https://www.boe.es/eli/es/rd/2012/11/30/1619/ i https://sede.agenciatributaria.gob.es/Sede/ayuda/manuales-videos-folletos/manuales-practicos/manual-iva-2026/capitulo-10-obligac-formales-suj-registro/obligaciones-materia-facturacion/obligacion-facturar.html

## Implementació concreta a la PR #622 (11/10, cap desplegament)

La primera etapa de la limitació 1:N ja està codificada **exclusivament per a una inscripció CURS amb rebut Redsys verificat**. No està encara connectada al callback/worker públic.

- Migració additiva `2026_10_11_000002_add_commercial_course_invoice_coverage.sql`: registra cada factura fiscal parcial, import exacte, matrícula i operació comercial, amb FK i clau d'idempotència fiscal. És complementària a `fact_rels` i a `payment_transaction`; **no** ha de duplicar els saldos de cobrament.
- `CommercialCourseInvoiceCoverageRepository`: bloqueja la font comercial amb `FOR UPDATE`, comprova preu immutable, història `fact_rels` + `factura`, primer vincle llegat, receptor fiscal, import acumulat i factura no rectificada. Exigeix que el rebut `DS_ORDER` coincideixi amb una notificació Redsys **VALIDATED**, signatura validada i resposta aprovada, i amb l'import exactament igual.
- `InvoiceService::issueCourseInstallmentInvoice()`: entrada interna diferenciada, dins de la transacció fiscal existent: emissió F1 per fracció, vinculació `commercial_course_invoice_coverage`, projecció immutabilitzada de la primera factura a `commercial_operation.UUID_FACTURA` i cobrament real amb `payment_allocation`. Un replay recupera el registre fiscal original.
- `CommercialOperationRepository::linkFirstInvoiceIfAbsent()`: no substitueix la referència històrica singular de la primera factura quan se n'emet una altra.
- `CommercialCourseInstallmentInvoiceCoverageTest`: prova MySQL prevista de 50 + 40, mateixa ordre repetida, intent de sobrecobrament, factura manual prèvia i absència de rebut. El runner utilitza exclusivament `sif_test*`, **no** `sif_dev`.

**Límits deliberats i NO-GO:**
1. No s'ha aplicat la migració a cap BD real. No s'ha invocat cap worker Redsys nou ni s'ha activat la web.
2. La via d'entrada actual només admet F1 de curs individual amb un rebut **Redsys** confirmat i sense cobertura en factures prèvies: la factura nova correspon íntegrament a aquell rebut. Un rebut parcialment cobert per factures anteriors segueix pendent d'una orquestració mixta de `InvoiceService` + `PaymentService`, sense crear dos `CHARGE`.
3. Packs, grups, empresa/factura anterior, transferència i manual necessiten el seu propi model de cobertura per línia/inscripció/titular i autorització. No cridar aquesta entrada per aquestes vies.
4. Històric no conciliat o factura rectificada: **bloqueig intencional**. No s'admet backfill automàtic ni alteració de factures emeses. Cal reconciliar i aprovar fiscalment.
5. La classificació del destinatari i les excepcions d'emissió anticipada han de ser comprovades **abans** que el worker triï aquesta via. El fet que hi hagi Redsys validat no prova per si sol que es pugui haver ajornat la factura.
6. DDL MySQL, proves reals i reproducció de fallades amb el mateix `DS_ORDER` encara no executades. GitHub Actions ha mostrat fallades sense passos disponibles; no són evidència verda.

