# UC-088/16 — Projecció inequívoca de cobraments SIF a línies comercials (23/10/2026)

**Base:** `main@c93dc4a40ee109f51be5fca9a50ab543662e6cc3`. **Origen:** PR propietària #856. **DEC-UC088:** cada UUID_PAYMENT/CHARGE correspon a un receptor fiscal; diferents receptors requereixen pagaments separats.

## Defecte i esquema real
La taula SIF `payment_allocation` té `UUID_PAYMENT`, `UUID_FACTURA`, `IMPORT_ASSIGNAT`, `TIPUS_ASSIGNACIO`, però **NO** identifica la línia comercial `UUID_LINE`. L'associació fiscal està a `operation_line_invoice_link` (enllaç de `UUID_LINE` a `FACTURA_LINE_ID`); la línia fiscal té `UUID_FACTURA`. Una factura pot abastar **diverses línies comercials**. No seria correcte atribuir un cobrament parcial d'una factura multilínia a una matrícula arbitrària, ni repartir-lo proporcionalment.

La nova classe pura `sif/src/Service/PackRecipientHistoricalAllocationProjection.php` accepta una família completa de línies d'enllaç fiscal `{uuid_factura, uuid_line, linked_amount}` i les assignacions històriques de cobrament `{uuid_payment,uuid_factura,amount}`, obtingudes **en el futur** d'una lectura íntegra i bloquejada del SIF, amb estats fiscals, bancaris i titularitat verificats. **Només** transforma una assignació al `uuid_line` quan aquella factura està vinculada a **exactament una línia comercial**. Si té dues línies, retorna 409 i exigeix un ledger autoritatiu d'atribució d'import per matrícula; no s'inventen cèntims.

## Controls
- UUID canònics, import EUR exactament a 2 decimals, límit 4000 enllaços/assignacions i cobertura positiva.
- Rebuig de duplicats `invoice+line` i `payment+invoice`, referències a factures que no pertanyen a la família i suma de cobraments que supera l'import fiscal vinculat a la línia.
- Ordenació determinista de `uuid_payment,uuid_factura` i preservació exacta de l'import; cada resultat afegeix `uuid_line` sense canviar cap registre original.
- Factures sense cobrament previ poden aparèixer en els enllaços, però una factura multilínia encara necessita atribució especial abans de processar un rebut.
- **No comprova per si sola** que els arrays siguin exhaustius o de procedència SIF, ni valida el receptor del CHARGE, l'estat signat Redsys, la rectificació, el dret fiscal o l'assignació de titularitat econòmica. Tot això continua pendent de l'adaptador read-only del ledger de fraccions successives i els guards existents. No crear cap DS_ORDER ni UUID_PAYMENT en aquest projector.

## Proves
- `sif/tests/run-uc088-historical-allocation-projection-no-db.php`: runner natiu PHP preparat amb cobraments parcials repartits entre dues factures d'una sola línia, imports exactes, ordres independents, negatives de factura multilínia, cobertura excedida, duplicats, identitats invàlides, imports negatius/float/subcèntims i família absent.
- `sif/tests/run-uc088-historical-allocation-projection-static.cjs`: **19/19 comprovacions estàtiques PASS**, amb 5 blobs exactes de GitHub (classe/test, `PaymentRepository` i `OperationLineInvoiceLinkRepository`) en V8 aïllat.
- **No executat:** runner PHP natiu en checkout complet, MySQL8 amb `FOR UPDATE`, test de concurrència, Redsys, HTTP/HMAC, PDF/QR/AEAT/SMTP, DEV/PRE. Una còpia temporal incompleta no s'ha utilitzat com a evidència nativa.

**Integració:** promoció selectiva de 3 fitxers del front #856; no es fusiona la branca antiga completa ni s'activa el worker bancari. Global UC088/UC087 continua PARCIAL/NO-GO fins a ledger complet i escriptors bancaris per receptor amb idempotència. Sense flags, DDL, FTP ni dades reals.
