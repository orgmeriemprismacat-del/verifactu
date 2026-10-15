# UC-015 — Partició d'un únic rebut PACK entre diversos destinataris fiscals

Data: 12/10/2026. Contractes aprovats: DEC-PAY-BILLING-CONFIRM-2026-10-12-01 i DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01.

**Estat: model pur implementat / NO connectat / NO-GO**. Aquest treball no modifica la liquidació efectiva i no permet activar cap nou checkout. Relacionat amb #778 i #782.

## Per què no s'ha connectat directament al worker

`SharedSifReceiptRoutePreparationService::participantsAndRecipient` i `SharedReceiptDistributionCoordinator::route` imposen un destinatari fiscal únic. `SharedCommercialInvoiceCoverageRepository::lockCoverage` també rebutja factures amb receptors diferents; `InvoiceService::settleSharedConfirmedReceipt` construeix un màxim d'una F1 nova i `commercial_operation.UUID_FACTURA` és un punter únic. Passar un pla multireceptor directament a aquesta API, o repetir `issueInvoice` fora d'una única transacció, seria insegur.

## Implementat en aquesta branca

`sif/src/Service/PackMultiRecipientReceiptPartitionPlanner.php` és un planificador **sense efectes**. Requereix una única `UUID_OPERATION`, `IDPAG`, `DS_ORDER` i import de rebut exacte, i una llista de buckets que **un adaptador SIF sota locks** haurà d'haver reconstruït i reconciliat. Cada bucket identifica inscripció, línia comercial, destinatari fiscal, import pendent, factura existent (si escau), estat fiscal i ordre d'emissió. La marca `LOCKED_RECONCILED` és un precondició contractual, **no** acredita per si mateixa que s'hagin pres locks.

Resultat: assignacions per ordre global numèric d'inscripció; imports per factura F1 existent; imports per destinatari que necessiten F1 nova; claus d'idempotència deterministes per operació + ordre + destinatari, sense NIF visible; una única quantitat de cobrament proposada; quadratura exacta en cèntims. El pla rebutja REVIEW, rectificatives, identitats fiscals inconsistents, duplicats, dates/ordres d'emissió inexistents, import excessiu i més de dos decimals.

Proves escrites: `sif/tests/Unit/PackMultiRecipientReceiptPartitionPlannerTest.php` (8 escenaris), runner `php sif/tests/run-pack-multi-recipient-no-db.php`. No s'han executat en CI/servidor/MySQL. No hi ha migració ni secrets nous.

## Contracte pendent abans de connectar el camí de producció

1. **Lector transaccional SIF:** reconciliar `commercial_operation_line`, `operation_line_invoice_link`, `factura_linia`, `factura`, `factura_rectificacio`, tots els `payment_allocation`, moviments/compensacions i titularitats originals. Retornar buckets de saldo real sota els mateixos locks de Redsys/operació i verificar la identitat del destinatari fiscal de cada línia. Rebutjar qualsevol família incompleta.
2. **Confirmació PACK multireceptor PAY:** mostrar/editables les dades de tots els destinataris de les futures factures, no substituir-les per un receptor fictici únic; vincular el snapshot complet al pagador declarat del canal, import, inscripcions, versió del deute i token de curta durada. SIF ha de revalidar la declaració sense confiar en el navegador.
3. **Executor únic en `TransactionRunner`:** després de notificar Redsys VALIDATED i verificar l'intent immutable, crear dins d'una sola transacció N factures fiscals necessàries amb numeració central, cadena fiscal, lines/rels i lligams comercials; conservar factures prèvies; després registrar exactament un `CHARGE`, N `payment_allocation` per factura i moviments de fons per inscripció. Tot error ha de revertir completament; no crear F1 en una transacció i CHARGE en una altra.
4. **Model de links:** adaptar la política de `commercial_operation.UUID_FACTURA` (actualment una factura principal) i consultes de cobertura/worker/projecció a N factures relacionades per línia. La font ha de ser `operation_line_invoice_link` + relacions immutables verificades, sense descartar factures addicionals.
5. **Propietat econòmica:** el pagador declarat al PAY no demostra propietat del compte. Preservar origen de rebut, participacions per `ID_INSC` i titularitat de cada assignació, amb comprovació de font externa autenticada on sigui exigible.
6. **Idempotència completa:** clau per F1 nova derivada de DS_ORDER + receptor; la transacció de cobrament manté `PAYMENT|REDSYS|ORDER`; callbacks antics/tardans, reintents i `REVIEW` no poden crear noves F1 ni reinterpretar lots originals.
7. **Outbox, PDF/QR i AEAT:** un sol outbox transaccional per rebut que referenciï totes les factures, amb custòdia de PDF/QR i enviament AEAT per cada F1, sense correus ni projecció WEB dins de la transacció.
8. **Gates DEV/TEST:** incloure 2 i 3 destinataris, 1 F1 existent + 2 noves, rebut parcial, dues connexions MySQL 8 amb mateix DS_ORDER, rollback en segona F1, conflicte de NIF, canvi de pagador a escola, baixa/deute original, devolució i callbacks tardans. Integrar amb Redsys TEST, PDF/QR/AEAT i validació via FTP/navegador/phpMyAdmin. Cap GO PRE/PROD fins a evidències completes.

## Inventari WEB per preparar les proves

S'ha afegit `web/database/diagnostics/2026_10_12_pack_multirecipient_inventory_readonly.sql` per identificar, en una còpia DEV amb phpMyAdmin, conjunts PACK amb múltiples NIF declarats, pagaments parcials o factures relacionades. Les consultes són només SELECT i no mostren DNI ni dades personals de línia, però els totals WEB continuen sent projeccions històriques: **no són prova de saldo real ni destinatari fiscal SIF**. Aquest SQL no s'ha executat.

**No s'ha retirat cap guard de receptor únic del circuit actiu.** Quan hi hagi un PACK de destinataris diferents, continua en revisió, no es força el cobrament.

Referències: #713, #741, #778, #782, #797, #798.


## Fase 2 — lector SIF bloquejat i contracte de resultat (implementats; NO connectats)

Classes noves:
- sif/src/Repository/PackMultiRecipientLockedCoverageRepository.php — lector SIF de només lectura, transacció oberta, FOR UPDATE sobre intent i notificació Redsys, operació, parts comercials, línies, factures F1 i relacions. Comprova import exacte, signatura Redsys, estat fiscal, rectificacions, cadena fiscal i orígens històrics orfes. Reutilitza SharedReceiptFundCoverageRepository per a conciliació amb pagaments confirmats i lots de titularitat.
- sif/src/Service/PackMultiRecipientLockedPreflightService.php — executa aquest lector sota TransactionRunner i allibera els locks en acabar. El resultat és només una vista temporal; l'executor definitiu ha de tornar a bloquejar i rellegir abans de qualsevol emissió.
- sif/src/Service/PackMultiRecipientAtomicResultGuard.php — comprovació pura del resultat econòmic, que haurà de garantir N factures requerides, 1 CHARGE per DS_ORDER, imports assignats per factura i lots per inscripció. No escriu a MySQL.
- sif/database/diagnostics/2026_10_12_pack_multi_recipient_locked_preflight_readonly.sql — inventari aggregate-only per phpMyAdmin DEV/TEST; no executat.
- .github/workflows/uc015-pack-multi-recipient-preflight.yml — prepara lint de PHP i proves pures. Aquests tests NO acrediten encara MySQL/Redsys/AEAT.
- Manifest SIF actualitzat amb els nous components i flag SIF_PACK_MULTI_RECIPIENT_PLAN_ENABLED=0 en els quatre entorns exemple. Aquest flag només podria activar la prevalidació de lectura a sif_dev/sif_test, no una liquidació.

**Bloqueig de modelatge:** el lector exigeix per cada línia una part fiscal comercial BILLING_RECIPIENT immutabilitzada en SIF. El PackPaymentCommercialStager actual registra una part PAYER per a PACK homogeni. No convertir PAYER en destinatari fiscal ni acreditar propietat bancària per inferència; cal staging multipartit real amb confirmació editable separada per receptor.

**Bloqueig de liquidació:** InvoiceService::settleSharedConfirmedReceipt encara assumeix un únic receptor fiscal i una única nova F1. Falta la implementació transaccional completa que creï N F1 amb numeració i cadena fiscal centrals, registri 1 CHARGE, N assignacions i lots, publiqui l'outbox de totes les factures i faci ROLLBACK si falla la segona F1. El nou guard de resultat no és l'executor.

No s'ha modificat el worker ni el checkout productius. Falten php -l, execució de tests pures, MySQL8, dues sessions, Redsys TEST i E2E PDF/QR/AEAT. No desplegar per FTP ni activar funcionalitats en PRE/PROD.


## Fase 3 — test MySQL de rebuig segur, pendent d'execució

Fitxers: sif/tests/Integration/PackMultiRecipientLockedPreflightMysqlTest.php
i runner php sif/tests/run-pack-multi-recipient-mysql.php.

L'entorn local sif_test* es recrea només a través del guard TestDatabase::fresh.
El test crea el PACK comercial corrent, amb una única part fiscal PAYER,
un intent SIF i una notificació signada de prova. Verifica que el lector
multireceptor REBUTJA aquest cas (409) i que no s'han creat factura, CHARGE,
payment_allocation, moviments de fons ni cua AEAT. La suite de CI només
comprova la sintaxi d'aquest fixture; no el fa córrer.

No s'ha executat cap test MySQL ni s'ha pujat codi per FTP. No executar aquest
fixture destructiu sobre sif_dev, PRE, PROD o qualsevol BD del servidor.

Falten els tests positius d'un staging amb múltiples parts BILLING_RECIPIENT,
N F1 dins d'un únic COMMIT, rollback íntegre quan falla la segona F1,
reintents Redsys amb dues connexions MySQL, outbox i PDF/QR/AEAT. El preflight
torna el pla després d'alliberar els locks, per tant l'executor futur HA DE
repetir tota la relectura dins de la mateixa transacció d'emissió i executar
PackMultiRecipientAtomicResultGuard abans del COMMIT. No s'ha escrit aquest
executor fiscal encara; els guards actuals de main continuen vigents.
