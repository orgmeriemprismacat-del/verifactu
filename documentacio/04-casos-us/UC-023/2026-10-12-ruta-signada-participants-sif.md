# UC-023 — Reconciliació del lector de parts a la ruta signada

**Estat: implementació defensiva en branca, NO-GO E2E.**

El main del 12/10/2026 ja integra SharedSifReceiptRoutePreparationService:
autentica notificació VALIDATED amb SIGNATURE_VALID, bloqueja intenció Redsys,
compara IDPAG, import, divisa, terminal, snapshot i operació, llegeix
SharedCommercialInvoiceCoverageRepository i crida SharedReceiptDistributionCoordinator.

No s'ha de duplicar amb un segon preflight més feble. L'antic candidat
SharedReceiptSifRoutePreflight de la branca experimental queda descartat.

## Delta integrat a la ruta real

S'endureix exclusivament la lectura SIF participant/recipient de
SharedSifReceiptRoutePreparationService, sota el lock existent:
- commercial_operation.SOURCE_ID ha de correspondre a IDPAG del rebut signat;
  grup IDPAG:n, pack IDPAG:n|PACK:id;
- hi ha exactament un PAYER contractual fiscal, no només un NIF únic entre
  diverses files incompatibles;
- totes les línies PRODUCT han de tenir una relació real amb
  commercial_operation_party; les de grup exigeixen PARTICIPANT i les
  de pack han de tenir el PAYER congelat;
- SNAPSHOT_JSON del SIF identifica una única inscripció per línia;
- suma NET_AMOUNT en cèntims = contract_total de l'obligació;
- receptor fiscal d'una factura prèvia = NIF normalitzat del PAYER aprovat
  pel stager, sense deduir titularitat bancària o dret a devolució.

El codi només reforça la ruta de lectura ja usada pel worker de GRUP
abans d'acceptar cobraments sobre factura completament coberta. No
activa el circuit mixt ni permet facturar la totalitat en fraccions.
Els errors de procedència/identitat s'aturen amb 409 abans de crear
assignacions noves. Això no prova que el PAYER contractual sigui titular
del compte del qual han sortit els diners.

## Proves i límits

10 regressions pures d'identitat, duplicats, imports i destinataris,
incorporades a run-shared-receipt-distribution-pure.php. No s'ha
executat PHP/MySQL ni un E2E de Redsys en aquest entorn; no s'afirma
PASS de CI si els runners tenen steps=null. No es modifica la BD.
Cal provar dades sintètiques de grup/pack, historial, reintents,
rollback i dos processos MySQL abans de PRE/PROD.
