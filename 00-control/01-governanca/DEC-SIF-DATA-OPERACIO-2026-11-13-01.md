# DEC-SIF-DATA-OPERACIO-2026-11-13-01 — Persistència i origen de la data d'operació

**Data:** 2026-11-13  
**Estat:** ACORDADA com a correcció tècnica per indicació expressa de la responsable («fes»), després de revisar la manca de persistència de `factura.DATA_OPERACIO`.  
**Validació fiscal:** **PENDENT VALIDACIÓ FISCAL** per a la qualificació de prestacions en curs/posteriors, factures manuals i supòsits particulars; aquesta correcció no substitueix la decisió fiscal aplicable.  
**Decisions anteriors preservades:** DEC-FRAC-2026-10-11-01/02/05/06, UC-023, UC-014; cap decisió superada.

## Problema verificat a `main`

La base `factura` ja tenia `DATA_OPERACIO DATETIME NULL`; `InvoiceRepository::insertInvoice()` ometia la columna. El snapshot fiscal podia contenir `invoice.operation_date` i el `FiscalMapper` podia remetre `FechaOperacion`, però el PDF reconstruït des de la base de dades en llegia `null`. Els cobraments Redsys sí conserven `payment_transaction.DATA_MOVIMENT`, calculat preferentment amb la data i hora signades pel proveïdor.

## Contracte tècnic aprovat

1. La data d'operació forma part del **snapshot fiscal immutable** i de la mateixa transacció d'emissió `factura` + registre fiscal + `fiscal_queue` + relacions. `factura.DATA_OPERACIO` desa el mateix dia de `invoice.operation_date` del snapshot congelat, a les 00:00:00 per compatibilitat amb la columna `DATETIME`, mai un input mutable separat ni la data del worker.
2. Quan el **planificador canònic del cobrament CURS** ha qualificat un cobrament validat com a `ADVANCE`, l'emissor pren el dia de `DS_DATE/DS_HOUR` de l'envolupant Redsys comprovada per signatura i vinculada al `DS_ORDER`; no utilitza `CREATED_AT` del callback com a prova substitutiva.
3. Per a la **primera fracció MANUAL** d'UC-023, la classificació `ADVANCE` només pot provenir del `fiscal_classification` del contracte/tributació congelada al SIF i confirmada pel preflight i l'emissor sota locks. `operation_date` pren el dia del rebut de banc/comptabilitat independent verificat; aquesta dada es revalida amb l'evidència bloquejada just abans de la numeració fiscal. `POST_SERVICE` no reutilitza la data bancària com a data de prestació. El payload manual ordinari no accepta cap data de formulari amb autoritat fiscal implícita.
4. Per a `INSTALLMENT_INVOICE`, `FULL_PAYMENT_INVOICE` i altres prestacions no qualificades com a bestreta, el cobrament **no s'equipara automàticament** a la data del servei. La data d'inici del curs tampoc no acredita la data efectiva de prestació. Una data expressa de l'operació en un flux manual requereix validació i font justificable.
5. Es permet `null` quan no s'ha acreditat una data diferenciada, sense inventar-ne cap. Una data aportada ha de ser `YYYY-MM-DD`, calendàriament possible i no posterior a la data real d'emissió `Europe/Madrid`; dades invàlides impedeixen el segellat. La data de cobrament independent continua a `payment_transaction.DATA_MOVIMENT`.
6. **Relació entre factures fraccionades:** cada factura conserva el seu UUID i import de cobertura en `commercial_course_invoice_coverage`, la seva vinculació amb inscripció/IDPAG/DS_ORDER a `fact_rels` i la seva imputació econòmica a `payment_allocation`. `commercial_operation.UUID_FACTURA` pot ser la primera factura heretada, no una clau única per a tota la família. Les fraccions no formen `FacturasRectificadas` ni es modifiquen les factures ja emeses. Quan existeix una factura completa, els cobraments s'hi imputen sense nova factura.

## Alternatives descartades

- Escriure retroactivament `DATA_OPERACIO` en factures segellades sense comparar snapshot, XML i recepció AEAT.
- Inferir `FechaOperacion` de `DATAI` del curs o de `DATA_MOVIMENT` per a qualsevol fracció posterior a l'inici.
- Vincular fraccions com a rectificacions fiscals o reutilitzar `fact_rels.FACTURA_RELACIONADA` (ID històric WEB) com a UUID SIF.
- Regenerar un hash o una factura en el worker per emplenar una data absent.

## Evidència, comprovacions i publicació

**Àmbit tècnic:** `sif/src/Service/InvoiceOperationDate.php`, `sif/src/Aeat/FiscalSnapshotFactory.php`, `sif/src/Repository/InvoiceRepository.php`, `sif/src/Service/RedsysCourseInvoiceService.php`, `sif/src/Service/ManualCourseInvoicePayloadBuilder.php`, `intranet/public/js/alumnes-factura.js`; scripts de regressió `sif/tests/run-uc023-operation-date-and-family-no-db.php` i `intranet/tests/uc023-invoice-family-operation-date.test.cjs`.

**Font normativa:** art. 6.1.i del RD 1619/2012 (factura completa), que exigeix indicar la data de l'operació o del cobrament anticipat quan sigui diferent de l'expedició, i documentació AEAT de contingut de registre VERI*FACTU.  
- https://www.boe.es/eli/es/rd/2012/11/30/1619  
- https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/contenido-registro-facturacion-alta_.html

**Estats separats:** DOCUMENTAT a la PR; IMPLEMENTAT en branca; PROVAT només en les suites realment executades i registrades a la PR; VERIFICACIÓ MySQL/HTTP/AEAT/PDF i desplegament **pendents** fins a obtenir evidència de DEV/TEST. No s'aplica cap migració ni backfill de factures històriques.

**Acceptació:** factura de bestreta amb rebut signat del dia anterior → `DATA_OPERACIO` a SIF, al snapshot/AEAT i al model PDF; factura del mateix dia → data interna conservada; factura sense evidència de data de prestació → no imputar-hi el dia del cobrament; dues fraccions → dos UUID de factura amb mateixa matrícula i imports disjunts; una factura total anterior → només cobraments assignats; reintent `DS_ORDER` → cap nova factura ni data nova.

**Pendent fiscal/operatiu:** revisar individualment les factures ja segellades amb `DATA_OPERACIO IS NULL` i `FechaOperacion` existent o absent, incloent l'estat de remissió real a AEAT; decidir subsanació cas per cas. No executar `UPDATE` massius ni modificacions de documents immutables.
