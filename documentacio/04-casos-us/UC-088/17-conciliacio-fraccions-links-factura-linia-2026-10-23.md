# UC-088/17 — Connexió pura del ledger de fraccions amb assignacions reals SIF (23/10/2026)

**Base:** `main@e716fea73fd1f47aaa237a0f73f4d4a0aa347ebe`. **Procedència:** PR propietària #856, promoció selectiva de tres fitxers de codi/tests més aquesta documentació. **Decisió:** DEC-UC088, 1 receptor per `UUID_PAYMENT/DS_ORDER`; per receptors diferents, cobraments independents.

## Problema de compatibilitat
La política existent `PackRecipientSubsequentReceiptLedgerPolicy::planNext` exigeix assignacions prèvies amb `uuid_line`, però la taula real SIF `payment_allocation` només guarda la relació `UUID_PAYMENT ↔ UUID_FACTURA` i `IMPORT_ASSIGNAT`. A #1230 s'ha integrat `PackRecipientHistoricalAllocationProjection` que només pot reconstruir `uuid_line` si cada factura té una sola línia comercial associada.

## Implementació
S'afegeix **sense modificar l'API anterior** el mètode pur `PackRecipientSubsequentReceiptLedgerPolicy::planNextFromInvoiceAllocations(idpag,lines,invoices,charges,invoiceLinks,invoiceLevelAllocations,unsettledIntents,recipientKey,selectedIds,amount)`.

- Requereix les famílies **completes** de factures i enllaços comercials, 1..2000 elements, mateix nombre de files i mateix conjunt inequívoc `uuid_factura|uuid_line`.
- Comprova paritat **exacta en cèntims** entre `invoices[].covered_amount` i `invoiceLinks[].linked_amount`, sense omissions, substitucions ni duplicats.
- Projecta les assignacions SIF d'una factura a `uuid_line` mitjançant `PackRecipientHistoricalAllocationProjection::expand`. **Factura multilínia → 409**, sense distribuir imports ficticis entre inscripcions.
- Només llavors reutilitza `planNext`, que comprova històric de pagaments PROCESSATS, UUID_PAYMENT/DS_ORDER únics, receptor igual en CHARGE/F1/matrícula, assignacions de cèntims exactes i inexistència d'intents bancaris pendents.
- El resultat segueix sent una proposta pura de següent cobrament: **no genera cap DS_ORDER, UUID_PAYMENT, factura, notificació o moviment econòmic**.

Aquest mètode **no verifica per si sol** que un caller hagi llegit totes les factures, rectificatives, cobraments, rebuts de tercer i relacions sota locks SIF, ni signatures Redsys o autorització fiscal. És obligatori crear l'adaptador SQL autoritatiu i provar-lo abans de connectar un worker o obrir un checkout.

## Proves
Runner nou `sif/tests/run-uc088-subsequent-invoice-level-bridge-no-db.php`: prepara sintèticament un primer cobrament de 0,40 € de receptor A, i proposa un segon de 0,50 € a receptor B en el mateix IDPAG. Comprova saldo 0,30 € restant de B i rebuig de factura multilínia, cobertura diferent del link, assignació superior a l'import, factura desconeguda, CHARGE amb receptor incorrecte i cobrament històric incomplet.

Runner estructural `sif/tests/run-uc088-subsequent-invoice-level-bridge-static.cjs`: **16/16 comprovacions PASS** en V8 aïllat amb cinc blobs exactes de GitHub. El runner PHP natiu **NO EXECUTAT**, i tampoc MySQL8/locks/replay/HTTP/Redsys/PDF/QR/AEAT/SMTP ni DEV/PRE. No inferir PASS operatiu d'una prova de codi font.

**No-GO:** factures fiscals multilínia requereixen una distribució autoritativa per inscripció, i falta encara llegir de les taules reals del SIF tota la família i validar els drets fiscals, així com reservar i executar els cobraments independents amb idempotència. No activar flags, DDL, FTP, càrrecs, AEAT o desplegament.
