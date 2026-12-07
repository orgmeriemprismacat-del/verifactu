# UC-088/14 — Conciliació pura de fraccions successives per receptor fiscal (22/10/2026)

**Estat:** CODI DE CÀLCUL implementat al front propietari #856, SENSE lector SQL connectat ni cap escriptor bancari. **Decisió canònica:** `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01` i `DEC-FRAC-2026-10-11-01..06`. Mateix `IDPAG` amb múltiples inscripcions/cobraments és permès; **cada `UUID_PAYMENT/DS_ORDER` només pot imputar-se a un receptor fiscal**. Factura emesa abans del cobrament no s'ha d'emetre de nou.

## Implementació

Nova classe **pura i desconnectada** `sif/src/Service/PackRecipientSubsequentReceiptLedgerPolicy.php`, mètode `planNext(idpag,lines,invoices,charges,allocations,unsettledIntents,recipientKey,selectedIds,amount)`. **Exigeix que un adaptador SIF futur aporti la família COMPLETA de dades verificades sota locks en la mateixa transacció**; els arrays per si sols no certifiquen origen, integritat fiscal, titularitat ni HMAC. L'únic estat bancari vàlid dins `charges` és `PROCESSED`, amb un `DS_ORDER` i `UUID_PAYMENT` inequívocs.

Les comprovacions cobreixen:
- `idpag`, NIF fiscal canònic, `UUID_LINE`, `uuid_factura`, `uuid_payment`, import EUR amb dos decimals, identificadors de matrícula únics, 2..500 línies comercials `LOCKED_RECONCILED` i límits de totes les col·leccions.
- Factures prèvies vàlides no rectificades representades com a cobertura per línia `ISSUED_VALID` amb NIF explícit. El mateix `uuid_factura` no pot tenir diversos receptors; suma de factures d'una línia no pot superar el seu net original. Les factures vàlides emeses per anticipació poden estar encara sense cobrament.
- `charges` amb `status=PROCESSED`, `DS_ORDER` i `UUID_PAYMENT` únics i import positiu. Cada fila d'`allocations` ha d'enllaçar un CHARGE real amb factura/línia existent i de **mateix receptor**; no es permet una línia inventada, doble atribució `payment+invoice+line`, un CHARGE no completament assignat ni imputacions superiors a la cobertura de factura i el net comercial.
- Una sola intenció bancària encara no conciliada a `unsettledIntents` provoca conflicte 409: el càlcul de següent fracció **no** obre un segon CHARGE mentre el primer continua pendent.
- Per a la fracció següent, se seleccionen explícitament matrícules de **un sol** receptor amb saldo pendent positiu; s'ordenen canònicament i els cèntims es distribueixen sobre les inscripcions seleccionades, sense gastar el saldo d'una altra compra del mateix receptor ni del receptor B. Cada matrícula seleccionada ha de rebre cèntims positius.
- Retorna únicament `paid_before`, `selected_available_before`, `selected_remaining_after`, `recipient_remaining_after`, `previous_charge_count` i `allocations` de la proposta. **No genera DS_ORDER, UUID_PAYMENT, noves factures ni moviments de fons**.

## Exemple complet
Un `IDPAG=940` inclou matrícules 11 i 13 del receptor A (100 i 50 €) i matrícula 12 del receptor B (80 €). Una F1 d'A emesa per 40 € i una altra per 60 € cobreixen l'import original de la 11; una F1 prèvia de B per 80 € també és vàlida. Després de cobrar **40 € al receptor A** (`P1/DS_ORDER=123456789012`), es pot preparar un **segon cobrament de 30 € per A** sobre 11 sense duplicar factura, o un cobrament de 50 € de B sota un **nou** identificador bancari que haurà de reservar l'escriptor futur. Si B ja ha cobrat 20 € sota un segon UUID_PAYMENT/DS_ORDER independent, el reconciliador ho té en compte i no confon els dos receptors.

## Proves i fronteres
`sif/tests/run-uc088-pack-subsequent-recipient-ledger-no-db.php`: runner PHP amb casos positius d'històric A i A+B, diversos pagaments, seleccions reversibles i fraccions parcials; negatius de 2 receptors per CHARGE, F1 rectificada, referència desconeguda, factura que excedeix net, reutilització DS_ORDER/UUID_PAYMENT, imputació duplicada o incompleta i saldo insuficient. `sif/tests/run-uc088-pack-subsequent-ledger-static.cjs`: **32/32 controls estàtics PASS** en V8 aïllat contra el codi i el test PHP exactes del front més la política canònica de routing de factures.

**NO EXECUTATS / AJORNATS:** el runner PHP natiu amb checkout complet, MySQL8 de dues connexions/locks, lectura real de `payment_allocation` / `operation_line_invoice_link` / `factura_linia`, `redsys_notifications`/intent retirement, worker i AEAT/QR/PDF/SMTP, API HTTP HMAC i E2E DEV/PRE. La política no substitueix `ConfirmedReceiptInvoiceRoutingPolicy` en el moment d'emetre nova cobertura: aquest servei continua sent l'autoritat per decidir imputació a F1 existent o emissió del romanent.

**Bloqueig d'integració operativa:** no existeix encara l'adaptador SIF que produeixi les cinc col·leccions amb garanties transaccionals d'exhaustivitat, ni l'escriptor/worker de cobraments independents per receptor; la font d'elegibilitat fiscal i la mutació de parties segueixen pendents. El prototip de writer a #856 conserva el `409` incondicional. L'absència de qualsevol evidència requerida es tracta com a REVIEW, no com a saldo zero.

Cap nou flag activat, cap DDL/FTP/deploy, dades reals, Redsys, AEAT, factura o cobrament. **UC087/088 global PARCIAL/NO-GO.**
