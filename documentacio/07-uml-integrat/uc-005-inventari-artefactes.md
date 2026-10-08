# UC-005 · Inventari d'artefactes, diagrames i codi

**Revalidació:** 2026-10-08  
**Branca:** `audit/uc-005-gaps-2026-10-08`  
**Base:** `main` a `8beb42d9582febcaacebf6aea1b50a69f8478c92`

## 1. Cobertura documental

| Tipus exigit | Fitxer | Estat |
|---|---|---|
| Fitxa funcional | `documentacio/06-fitxes-funcionals/uc-005.md` | EXISTEIX |
| Fitxa/UML integrada | `uc-005-rectificar-factura.md` | EXISTEIX |
| Cas d'ús ACTUAL/FINAL | `uc-005-cas-us-actual-final.md` | EXISTEIX |
| Classes ACTUAL/FINAL | `uc-005-classes-actual-final.md` | RECONCILIAT 2026-10-08 |
| Seqüències ACTUAL/FINAL | `uc-005-sequencies-actual-final.md` | RECONCILIAT 2026-10-08 |
| Activitats per superfície | `uc-005-activitats-pagines-actual-final.md` | RECONCILIAT 2026-10-08 |
| Auditoria/traçabilitat | `uc-005-auditoria-tracabilitat-2026-10-03.md` | HISTÒRIC + revalidació necessària |
| Contracte UC-074 | `uc-005-contracte-uc074.md` | VIGENT |
| Contrast AEAT | `uc-005-aeat-rectificatives-contrast-2026-10-03.md` | PARCIALMENT HISTÒRIC |
| Tancament/gates | `uc-005-tancament-auditoria-2026-10-04.md` | REVALIDAT 2026-10-08 |
| Auditoria final entregable | `uc-005-auditoria-final-2026-10-08.md` | **VIGENT / DOCUMENT PRINCIPAL D'ENTREGA** |

## 2. Codi UC-005 executable

### Command i domini

- `sif/src/Service/RectificationCommandService.php`
- `sif/src/Service/ManualRectificationService.php`
- `sif/src/Service/ManualRectificationPayloadBuilder.php`
- `sif/src/Service/FiscalCorrectionDecisionGuard.php`
- `sif/src/Service/FiscalCorrectionDecisionResolver.php`
- `sif/src/Service/FiscalCorrectionSourceFingerprint.php`
- `sif/src/Service/FiscalCorrectionSourceGuard.php`
- `sif/src/Service/FiscalRectificationTypeCompatibility.php`
- `sif/src/Service/RectificationSourceAeatSendGuard.php`
- `sif/src/Service/RectificationDecisionFingerprint.php`
- `sif/src/Service/InternalRectificationScopeResolver.php`
- `sif/src/Service/InternalFiscalCorrectionScopeResolver.php`

### Persistència

- `sif/src/Repository/ManualPaymentInvoiceRepository.php`
- `sif/src/Repository/RectificationRepository.php`
- `sif/src/Repository/InvoiceRepository.php`
- `sif/src/Repository/DocumentJobRepository.php`
- `sif/src/Repository/FiscalCorrectionDecisionRepository.php`
- `sif/src/Repository/SifAuditEventRepository.php`
- `sif/src/Repository/OperationalEventRepository.php`
- `sif/src/Repository/InvoiceReadRepository.php`

### API i intranet

- `sif/public/api/factures/rectify.php`
- `codi-drive/intranet-actual/SifRectificationAccess.php`
- `codi-drive/intranet-actual/SifInternalApiClient.php`
- `codi-drive/intranet-actual/ajax/alumnes/sifRectificarFactura.php`
- `codi-drive/intranet-actual/alumnes-factura.php`
- `codi-drive/intranet-actual/js/alumnes-factura.js`

**Eliminat del runtime:** `codi-drive/intranet-actual/js/alumnes-factura-sif.js`.

## 3. Autoritat AEAT vigent

La ruta executable de la R és:

`ManualRectificationPayloadBuilder -> InvoiceService -> InvoiceRepository -> FiscalSnapshotFactory -> Aeat\FiscalMapper -> RegistrationSnapshot -> RecordFactory`.

Fitxers:

- `sif/src/Aeat/FiscalSnapshotFactory.php`
- `sif/src/Aeat/FiscalMapper.php`
- `sif/src/Aeat/RegistrationSnapshot.php`
- `sif/src/Aeat/RecordFactory.php`
- `sif/src/Aeat/XmlCodec.php`

### Peces legacy que no són autoritat FINAL UC-005

- `sif/src/Service/AeatFiscalMapper.php`
- `sif/src/Service/AeatRectificationMapper.php`

A PR #218:
- `InvoiceService` deixa de generar `aeat_fields/aeat_header` amb el mapper legacy;
- l'endpoint UC-005 deixa de construir `AeatRectificationMapper`;
- es conserva compatibilitat estructural temporal, però la documentació FINAL no els tracta com a dependència activa.

## 4. Pipeline documental

### Encolament

`RectificationCommandService` encola de manera idempotent:

- PDF;
- XML;
- QR.

### Worker i renderers

- `sif/src/Service/FiscalDocumentJobProcessor.php`
- `sif/scripts/run-document-worker.php`
- `sif/src/Service/VerifactuFiscalDocumentRenderer.php` — afegit PR #218
- `sif/src/Service/VerifactuFiscalPdfRenderer.php`
- `sif/src/Service/VerifactuFiscalXmlRenderer.php` — afegit PR #218
- `sif/src/Service/VerifactuFiscalQrRenderer.php` — afegit PR #218
- `sif/src/Repository/InvoiceDocumentSnapshotRepository.php`
- `sif/src/Service/PrivateDocumentWriter.php`
- `sif/src/Repository/DocumentRepository.php`

Per tant, ja no és correcte afirmar que “no existeix worker documental”. El pendent és **E2E amb configuració/storage real**, no l'absència del worker.

## 5. Worker AEAT transversal

Existeixen:

- `sif/scripts/run-aeat-worker.php`
- `sif/scripts/preflight-aeat-worker.php`
- `sif/src/Aeat/SerialWorker.php`
- transport SOAP amb certificat;
- evidence store;
- retry/dead-letter/review;
- `RectificationSourceAeatSendGuard`: abans del transport d'una R UC-005 exigeix original AEAT acceptada/coherent i `source_fingerprint` encara vigent.

El pendent UC-005 és l'evidència E2E d'una R en TEST/preproducció.

## 6. Proves UC-005

Suite dedicada:

- `sif/tests/run-uc005-tests.php`
- `ManualRectificationServiceTest`
- `ManualRectificationAtomicityTest`
- `ManualRectificationFiscalTest`
- `ManualRectificationAeatMappingTest`
- `ManualRectificationConcurrencyTest`
- `RectificationCommandServiceTest`
- `RectificationHttpEndpointTest`
- `RectificationPreflightScriptTest`
- `RectificationIntranetProxyContractTest`
- `RectificationDecisionReadModelTest`
- `FiscalCorrectionDecisionResolverTest`
- `FiscalCorrectionUc005EndToEndTest`
- `ManualRectificationPayloadBuilderTest`
- `FiscalCorrectionDecisionGuardTest`
- `InternalFiscalCorrectionScopeResolverTest`
- `SifRectificationInputTest`
- `InternalRectificationScopeResolverTest`
- `AeatRectificationProtocolTest`
- `VerifactuFiscalDocumentRendererTest` — afegit PR #218;
- `FiscalRectificationTypeCompatibilityTest`;
- `RectificationSourceAeatSendGuardTest`;
- `FiscalQueueProcessorTest` dins la suite UC-005 per validar el hold `REVIEW` abans de transportar una R incompatible amb la font.

### Evidència

- PR #131: **57 passed, 0 failed**, inclosa concurrència multiprocés.
- Refactor UI posterior: 56/57 per test que encara apuntava al JS eliminat; el test actual ja apunta a `alumnes-factura.js`.
- PR #218: els workflows han acabat en failure **sense executar cap step ni generar logs**; aquesta execució no serveix per atribuir una regressió funcional ni per declarar verd el head final.

## 7. Correccions tècniques afegides a PR #218

1. La R ja no hereta `ANY_FACT` de l'original.
2. `year` del caller no es materialitza al payload rectificatiu.
3. `InvoiceRepository` deriva l'any per defecte del `issuedAt` de Madrid.
4. Mapping AEAT: una sola autoritat central en l'emissió.
5. Endpoint UC-005: retirada de la construcció del mapper rectificatiu legacy.
6. Documents: dispatcher PDF/XML/QR.
7. XML: serialització del snapshot `payload.aeat` immutable.
8. QR: PNG standalone amb URL AEAT i nivell M.
9. Workflow/suite UC-005: cobertura dels nous renderers.

## 8. Peces que encara falten

1. **UC-074 GENERAL:** el productor RECTIFICATION d’aprovació humana ja existeix (`FiscalCorrectionClassifier`, endpoint signat, proxy/helper intranet). Continua pendent el classificador genèric multi-via.
2. **CORRECCIÓ TOTAL ZERO:** el builder la rebutja fins que existeixi criteri fiscal.
3. **PERFILS FISCALS COMPLEXOS:** múltiples desglossaments, recàrrec i canvis de perfil continuen fail-closed.
4. **EVIDÈNCIA CI DEL HEAD FINAL:** falta una execució real, perquè els jobs de PR #218 no han arribat a iniciar steps.
5. **PREPRODUCCIÓ:** falta `UC-074 -> preview -> confirm -> R -> fiscal_queue -> AEAT TEST -> PDF/XML/QR -> consulta`.
6. **EVIDÈNCIA D'ENTORN:** storage privat, binaris, certificat, endpoint i configuració real.

## 9. Estat global

- **Documentació estructural:** COMPLETA, en procés de reconciliació final 2026-10-08.
- **Core UC-005:** IMPLEMENTAT.
- **Atomicitat/idempotència/concurrència:** IMPLEMENTADES; baseline CI verificada.
- **Any fiscal de R:** CORREGIT PR #218.
- **UI/proxy/API:** IMPLEMENTATS.
- **UC-074 consumidor:** IMPLEMENTAT.
- **UC-074 productor RECTIFICATION:** IMPLEMENTAT a PR #218; classificador genèric multi-via pendent.
- **Mapping AEAT:** centralitzat a PR #218.
- **Documents PDF/XML/QR:** implementats en codi a PR #218; E2E pendent.
- **Worker AEAT:** EXISTEIX; prova R real pendent.
- **Producció:** NO-GO fins CI executable + preproducció/E2E + validació dels perfils fiscals activats.


## 10. Scripts manuals i frontera d'entorn

- `sif/scripts/preview-manual-rectification.php`: diagnòstic read-only; no emet factura.
- `sif/scripts/process-manual-rectification.php`: **NO és una via de preproducció/producció**. Només es pot habilitar explícitament en LOCAL/DEVELOPMENT/TEST amb `SIF_UNSAFE_MANUAL_RECTIFICATION_CLI_ENABLED=1`.
- PRE/PROD han d'usar exclusivament la cadena UC-074 → endpoint UC-005 → command transaccional.

Aquesta frontera està coberta per `ManualRectificationPreviewScriptTest` i `ManualRectificationPreproductionScriptTest`, incorporats a la suite UC-005.
