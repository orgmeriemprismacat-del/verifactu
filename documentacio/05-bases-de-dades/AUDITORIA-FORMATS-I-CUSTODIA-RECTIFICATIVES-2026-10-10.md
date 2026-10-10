# Auditoria transversal: PDF, XML, QR i custòdia d'ordinàries/rectificatives

**Data:** 10/10/2026. **Estat:** auditoria del tall històric de `main` consultat en la PR #518; **PROPOSTA, NO IMPLEMENTADA NI AUTORITZADA PER A PROD**. La integració documental no verifica el desplegament actual ni aplica cap migració.

## Decisions de disseny que proposem validar

1. Conservar els tres recursos documentals: PDF llegible, PNG QR derivat, XML estructurat **amb finalitat explícita**. El QR incorporat al PDF és obligació del SIF; guardar també el PNG per reutilització és una política interna, no un segon requisit legal automàtic.
2. Distingir **XML de registre de facturació AEAT** (registres d'alta/anul·lació i evidències dels intents; no és la factura electrònica) d'**XML de factura electrònica** (p. ex. Facturae, segons destinatari/contracte i versió). No generar un XML sense declarar-ne el format i el contracte.
3. Les factures ordinàries i rectificatives han de quedar agrupades físicament, sota `private/documents/invoices/` i `private/documents/rectifications/`, amb `UUID`, any i versions immutables. Mantenir `historical-invoices/` i `factures/` llegats fins inventariar-los.
4. Classificar per `factura.TIPUS_FACTURA` i el vincle real `factura_rectificacio`, **no per sèrie ni per un camp del client**. Cal distingir R1/R3/R4 i la modalitat I/S de la mera devolució econòmica. La política d'abast de R2/R5/F3 s'audita per separat; una carpeta no decideix cap tipus fiscal.

## Matriu de contrast de l'implementat

| Component/font | Troballa comprovada | Acció necessària |
|---|---|---|
| `sif/src/Repository/DocumentJobRepository.php` | La cua accepta `PDF`, `XML`, `QR`. | Definir propòsit i format de cada tipus, contracte de cua i idempotència. |
| `sif/src/Service/VerifactuFiscalPdfRenderer.php` | Renderitza només `PDF`, genera QR PNG intern però no el persisteix com a recurs independent. | Renderitzadors separats, QR comú derivat del mateix snapshot i metadades. |
| `sif/scripts/run-document-worker.php` a `main` | S'instancia només el renderer PDF. | Implementar dispatcher/renderers XML facturae i QR o workers tipificats. |
| PR #517 (draft) | Filtre de reclamació `PDF` al worker PDF. | Útil com a contenció, **no** com a arquitectura final multiformat; validar primer. |
| `sif/src/Aeat/XmlCodec.php` | Genera XML SOAP de registres fiscals per a l'AEAT. | Mantenir en el circuit fiscal/evidència, no tractar-lo com XML de factura destinatari. |
| `sif/src/Aeat/EvidenceStore.php`, `factura_registres.XML_PAYLOAD` | Provisions de payload/evidència dels intents fiscals. | Identificar versió, origen, hash i relació registral sense confondre-les amb `factura_documents`. |
| `sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql` | Defineix `electronic_invoice_delivery` amb format, document i evidència. | Integrar un generador de factura electrònica compatible abans d'habilitar entregues. |
| `sif/src/Service/FiscalDocumentJobProcessor.php` | Genera claus `factures/<uuid>/<tipus>/<versió>-<uuid_job>.<ext>`, sense discriminar rectificatives. | Política de rutes per tipus fiscal; no fer `rename` de documents custodiats. |
| `sif/src/Repository/InvoiceDocumentSnapshotRepository.php` | Verifica el hash del snapshot i inclou `invoice.type` però no hidrata explícitament el vincle de factures rectificades ni les dades I/S. | Ampliar snapshot immutable i comprovacions fiscals de la rectificativa. |
| `sif/src/Service/VerifactuFiscalPdfRenderer.php` | Capçalera genèrica `Factura`, sense presentar explícitament dades de rectificació; revisar a més el desglossament d'IVA i mencions especials del PDF ordinari. | Bloqueig funcional/fiscal: plantilla ordinària i rectificativa diferenciades, totes les dades reglamentàries i excepcions revisades. |
| `sif/src/Repository/DocumentRepository.php` | Registra `TIPUS`, ruta, hash i estat, però no emplena `STORAGE_REF`, `DOCUMENT_VERSION`, `QR_URL`, `QR_DATA_HASH`, `VERIFACTU_TEXT` existents a l'esquema. | Completar contracte de metadades i tests del registre immutable. |
| `sif/src/Service/HistoricalInvoiceDocumentCustodyService.php` | Custòdia PDF/XML originals a `historical-invoices/`. | Preservar aquest espai: no regenerar ni reclassificar històrics automàticament. |
| `documentacio-pendent-validacio/04-estat-final/05-model-bd-sif.md` | Declara `factura_documents = PDF/XML/QR immutable`. | Diferenciar explícitament tipus físic, funció, format XML, prova i estat de disponibilitat. |
| `documentacio-pendent-validacio/06-fitxes-funcionals/uc-080.md` | Fitxa estructurada però marcada `NOT_COMPLETE`; associa accés documental i traçabilitat. | Revisar UC-080 amb format, destinatari, autenticació, autorització i registre d'accés. |

## Estructura candidata (no desplegar ni migrar encara)

```text
private/
  documents/
    invoices/
      <any>/<uuid_factura>/
        pdf/<generator_version>-<document_job_uuid>.pdf
        qr/<generator_version>-<document_job_uuid>.png
        electronic-invoice/<format>/<version>/<document_job_uuid>.xml
    rectifications/
      <any>/<uuid_rectificativa>/
        pdf/...
        qr/...
        electronic-invoice/<format>/<version>/...
    historical-invoices/                    # preservar rutes existents
    factures/                               # compatibilitat només durant migració
  aeat-evidence/
    ...                                     # XML requests/responses per intent, separat
```

`<any>` denota l'any, no un nom literal de carpeta. El QR del PDF i el PNG independent han de tenir **exactament el mateix payload URL**; registrar els hashes dels dos artefactes. L'XML AEAT es deriva del registre fiscal versionat, no del document PDF ni de dades vives.

## Rectificatives: controls nous exigits

- Detectar `R*` i carregar la vinculació a les factures rectificades, data/número i motiu, segons excepcions legals.
- Reproduir en PDF el caràcter rectificatiu, imports correctes, imports rectificats o diferències segons mode `S`/`I`, així com base/IVA i referència a originals; acordar mapper coherent amb XML AEAT.
- Impedir que una devolució de diners per si sola generi, reemeti o alteri una factura rectificativa sense decisió fiscal.
- No substituir el PDF original immutable; la rectificativa és una altra factura amb UUID/numeració propis.

## Migració i seguretat

1. Inventari previ per DEV/TEST/PRE de `factura_documents.PATH_FITXER/STORAGE_REF/HASH_FITXER`, `document_job.STORAGE_KEY` i bytes accessibles. No executar SQL destructiu ni moure fitxers.
2. Dissenyar classificació determinista amb dades fiscals fiables (tipus de factura i relacions rectificatives).
3. Preferir aplicar les rutes noves **només a documents nous**. Les rutes existents romanen vàlides; migració històrica només sota procés verificat amb hashes, backup/restauració i auditories.
4. `factura_documents.TIPUS = XML` és insuficient per diferenciar XML AEAT, Facturae o altres formats. Proposar camp compatible i/o tipologia explícita de `DOCUMENT_FORMAT`, `FORMAT_VERSION`, `SOURCE_RECORD_ID` segons el contracte final i adaptar idempotència a `(UUID_FACTURA, document_type, format_code, generator_version)`.
5. La descàrrega autenticada de documents no ha d'exposar XML intern AEAT al destinatari; autoritzacions per tipus de document i finalitat.
6. Tests sintètics a `sif_test` (mai a `factures`): F1/rectificativa I/rectificativa S, XML AEAT vs facturae, QR identitat, MIME, permisos, hash, seguretat de rutes, retries, idempotència, accés denegat, regressió de històrics.

## Fonts normatives a contrastar
- [AEAT: registre alta](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/registros-facturacion-alta.html)
- [AEAT: QR, representació i finalitat](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/posibilidad-remision-informacion-factura-parte-receptor.html)
- [AEAT: rectificació substitució/diferències](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html)
- [BOE: RD 1619/2012, art. 15](https://www.boe.es/eli/es/rd/2012/11/30/1619)
- [Facturae: formats publicats](https://www.facturae.gob.es/formato/ultima-version)

**Límits de l'auditoria:** inspecció estàtica del repositori (codi/docs); no s'ha interrogat cap BD d'entorn ni comprovat contingut de carpetes del FTP. No s'han executat proves integrades, no s'ha validat una factura rectificativa real ni s'ha transmès res a l'AEAT. La prova PASS del 10/10 només acredita el gate sintètic PDF/QR/custòdia.
