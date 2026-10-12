# UC-006 / UC-023 — Atribució quantitativa de cobraments compartits (2026-10-12)

**Estat:** millores addicionals sobre #664, que ja ha integrat la base #629 a main. Implementació candidata a la branca fix/uc006-shared-payment-attribution-20261012; **NO-GO** fins a proves amb MySQL 8 i verificació de desplegament. No modificar històrics, ni executar backfills automàtics.

## Decisió transversal aplicada

- Una fracció real té un únic payment_transaction.UUID_PAYMENT, fins i tot si cobreix diverses factures, cursos, packs o participants.
- payment_allocation conserva la distribució per factura. La suma de les seves files per UUID_PAYMENT ha de quadrar amb payment_transaction.IMPORT.
- enrollment_fund_movement conserva la distribució exacta per UUID_PAYMENT, UUID_FACTURA, ID_FACTURA_LINIA i ID_INSC_DESTI (o ID_INSC_ORIGEN per devolucions), sense crear un segon cobrament bancari.
- Cada parella de pagament/factura ha de quadrar: suma de payment_allocation.IMPORT_ASSIGNAT = suma de lots monetaris corresponents (EXTERNAL_ALLOCATION, COMPENSATION_ALLOCATION o REFUND_EXIT, segons tipus). Transferències internes, creació de crèdits i reversions no són ingressos nous.
- Canvi de curs i baixa reutilitzen únicament els lots de la inscripció sol·licitada. Una factura compartida que no tingui atribució completa es bloqueja amb conflicte; no es prorrateja per defecte.
- Una factura antiga es pot reconstruir només si totes les línies comercials positives corresponen a una única inscripció. Les línies negatives de descompte poden estar separades. Si hi ha més d'una inscripció o relacions contradictòries, cal reconciliació documental.
- Les factures originals i les fraccions no s'alteren arran d'una baixa, canvi de curs o rectificació; les accions econòmiques tenen moviments nous i traçables. La relació entre lots originals és rastrejable, però el graf no acredita el titular del compte ni l'origen exacte de cada cèntim en barreges.
- Les devolucions continuen subjectes a autorització funcional/fiscal independent, prova de liquidació real i comprovació del destinatari.

## Millores respecte de #664 (que ja integra selectivament #629)

1. Reutilització de lots a CourseChangeFundReconciliationService i EnrollmentCancellationFundReconciliationService; validació reforçada del tipus de pagament sota bloqueig.
2. EnrollmentFundMovementRepository::reconcileExistingPaymentAttributions() reconciliat sobre la darrera versió de main; a diferència del delta antic, verifica contra payment_allocation de BD i quadra les assignacions globals de cada UUID_PAYMENT.
3. InvoiceReadRepository::findReconciliationPayments() agrupa assignacions repetides d'un mateix pagament/factura, sense canviar findPayments() d'altres consumidors.
4. MoneyTrailGraphPolicy incorpora origin_lots_by_movement com a evidència de procedència, no de titularitat ni liquidació.
5. Imports de fraccions manuals i devolucions: formats estrictes de cèntims, sense float ni arrodoniments silenciosos.
6. Diagnòstic MySQL 8 exclusivament de lectura: sif/database/diagnostics/2026_10_12_shared_payments_and_lots_readonly.sql.
7. Regressions PHP offline per compartits, fons d'altres alumnes, falta de lot, deltes parcials, baixa, devolució, compensació, descompte separat i cross-invoice.

## PR #633 — separar

#633 transporta EnrollmentPaymentFlowLockRepository i migració per serialitzar pagament d'empresa/UC-021 i Redsys. No és una solució de l'atribució de lots; no queda fusionada per aquesta actuació. Requereix integració real de tots dos canals i proves de concurrència amb dues sessions MySQL 8.

## Gates pendents abans de fusionar/desplegar

- [ ] Lint PHP de tots els fitxers modificats i proves PHP unitàries/pures amb runner.
- [ ] Revisió de la situació GitHub Actions (no es consideren verds checks sense execució/log).
- [ ] sif_dev MySQL 8: transaccions, claus foranes, collations, bloquejos i dues connexions simultànies.
- [ ] Pagament únic compartit 80 = 50+30; dues factures 80 = 30+50; fraccions successives i repetits idempotents.
- [ ] Packs/grups amb descompte (brut + línia negativa), un sol participant històric, factura prèvia i múltiples participants.
- [ ] Canvi de curs, baixa, rectificativa, devolució parcial i completa, crèdit/compensació, replay i rollback.
- [ ] Prova E2E de factura original → cobrament → lots → moviment/rectificativa → devolució o crèdit.
- [ ] Revisió de beneficiari real de la devolució, sense inferir-lo del lot o de la factura.
- [ ] Executar SQL read-only, classificar discrepàncies abans de backfill. Cap SQL correctiu automàtic.

La traçabilitat econòmica no substitueix la validació UC-074, els permisos, ni les regles d'emissió Veri*Factu.


## Revisió posterior a #701/#707 — projecció WEB del CHARGE compartit (12/10/2026)

**Problema concret corregit en branca:** `SharedReceiptLegacyProjectionService` calculava els pagaments WEB sumant només els `enrollment_fund_movement` que trobava. Un `payment_transaction` confirmat amb dos `payment_allocation` (p. ex. 30 € + 20 €) però només el primer lot de 30 € podia donar una projecció aparentment coherent i incompleta. Això no acredita la quadratura de l'únic `UUID_PAYMENT`.

**Nou invariant implementat:** abans de cap `UPDATE inscripcions`, la projecció llegeix la família completa de factures de `commercial_operation`, totes les assignacions per `UUID_PAYMENT + UUID_FACTURA`, el total global de cadascun dels CHARGE i tots els lots amb la prova immutable `shared_receipt_fund_ownership`. `SharedReceiptLegacyLedgerPolicy` exigeix:
- rebut `CONFIRMED/CHARGE` i igualtat entre import real i totes les assignacions (sense imputacions de fora de l'obligació);
- igualtat exacta per parella `UUID_PAYMENT × UUID_FACTURA` entre `payment_allocation` i lots originals, inclosos els cobraments amb **zero lots** que abans quedaven invisibles;
- vincles fiscals reals per `factura_linia/operation_line_invoice_link/commercial_operation_line`, `ID_INSC` correcte, sense lot repetit, sense titularitat original absent ni evidència atribuïda a l'altre tipus PACK/GRUP;
- import pagat per matrícula dins el límit comercial immutable.

Si falla, `SifException(409)` abans d'escriure la projecció legacy; el callback es pot reintentar conservant el CHARGE original. **No autoritza fabricar lots, imports, documents ni propietaris**. El diagnòstic complementari és `sif/database/diagnostics/2026_10_12_shared_legacy_projection_preflight_readonly.sql` (només lectura; no executar sobre una instal·lació DEV incompleta ni deduir-ne cap GO).

**Evidència:** proves unitàries pures noves per rebut 50 = 30 + 20, manca del segon lot, lot parcial, origen fiscal/inscripció aliè, owner absent, duplicat i pagament no confirmat, incloses al runner pur. **Proves escrites però no executades** en aquesta sessió; PHP lint, MySQL, concurrència i E2E segueixen pendents. La decisió sobre el procediment d'acreditació #713 continua **PENDENT**. No activar PAY/PRE/PROD ni canviar les regles aprovades.
