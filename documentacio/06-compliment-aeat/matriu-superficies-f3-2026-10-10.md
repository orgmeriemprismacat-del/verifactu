# Matriu contrastada de superfícies fiscals — exclusió de F3

> **Integració documental de la PR #484 (2026-10-10).** Informe basat en el tall històric indicat. Aquesta PR no integra ni executa la prova PHP F3 proposada a #484, no comprova BD i no habilita producció.\n\n**Decisió:** `DEC-AEAT-F3-2026-10-04` · **Tall executable:** `main@476b604988b4fdc2a8746ac665202b57bf342d1c` · **Revisió:** 2026-10-10.

**Abast:** revisió dirigida de fitxers i classes disponibles al repositori per justificar l'exclusió de F3 i la decisió de **no moure codi arbitràriament** de `codi-drive/` a `web/` o `intranet/`. Una revisió dirigida no és una cerca exhaustiva de totes les 16.000+ rutes del repositori ni un contrast del desplegament productiu.

## 1. Superfícies i evidència de codi

| Superfície / responsabilitat | Font i SHA de blob | Contracte observat | Decisió F3 |
| --- | --- | --- | --- |
| Frontera fiscal compartida SIF | `sif/src/Service/InvoicePayloadValidator.php` · `859ba071b1d32778ec251367f38b1e083d04d967` | `validate()` rebutja `type=F3`, abans de la llista F1/F2/R1..R5 | **Mantindre** al SIF; no habilitar F3 |
| Emissió central | `sif/src/Service/InvoiceService.php` · `4aeade7dd04290d1cb8fd815e40679f7f05cb52d` | `issueInvoice()` invoca `$this->validator->validate($payload)` abans de crear la factura | Cap còpia del validador a canals |
| API d'emissió | `sif/public/api/factures/issue.php` · `cc3d2cbb112459745ab16c2b3775b39fa5d22a11` | Instancia `InvoiceService` amb `InvoicePayloadValidator` | No ampliar API ni exposar F3 |
| Curs llegat → SIF | `sif/src/Service/LegacyCourseInvoicePayloadBuilder.php` · `dafb388f9d987c49bf3ef5b4d123d8465f4a35b2` | Assigna explícitament `type=F1` | Sense canvi |
| Regal llegat → SIF | `sif/src/Service/LegacyGiftInvoicePayloadBuilder.php` · `9c27bf1fb0999a286c79386c76b28399a4b71ea0` | Assigna `type=F1` | Sense canvi |
| Grup llegat → SIF | `sif/src/Service/LegacyGroupInvoicePayloadBuilder.php` · `b7e01963387bf44e6a3c8a8701a56909e2ca2672` | Assigna `type=F1` | Sense canvi |
| Pack llegat → SIF | `sif/src/Service/LegacyPackInvoicePayloadBuilder.php` · `5f689163db94e9653c3c13a8c557143f6d2eb32c` | Assigna `type=F1` | Sense canvi |
| USOC llegat → SIF | `sif/src/Service/LegacyUsocInvoicePayloadBuilder.php` · `e0f4fb142a21d06d6687ab9d54ad3071ab70e5e1` | Assigna `type=F1` en dos constructors observats | Sense canvi |
| Factura abans de cobrar | `sif/src/Service/InvoiceBeforePaymentServerPayloadAssembler.php` · `35b808f24dcd74948a10af263a43fa040633e739` | Assigna `type=F1` | Sense canvi |
| Emissió manual | `sif/src/Service/ManualInvoicePayloadBuilder.php` · `faad458e9ca4a68e1eea6856c9de1abb0812a645` i `ManualInvoiceService.php` · `6b89e24ed5209782f3b8e96087a8a161ae233c04` | `type` explícit admès com a *input* (per defecte F1); el servei delega a `InvoiceService` central | **Testar rebuig F3**; no convertir l'input en selector F3 |
| Importació històrica | `sif/src/Service/HistoricalInvoicePayloadBuilder.php` · `e130b4920164b1f1f543d5cf2a1de9b752ec1a61` | Normalitza tipus i només admet F1/F2/R1..R5 | Sense conversió automàtica de tipus llegat |
| Auditoria de BD fiscal | `sif/src/Service/InvoiceTypeCoverageAuditService.php` · `4785d63f0af0902ba25b4e6764e7bc4fd2533b3f` | Compta `factura.TIPUS_FACTURA` i detecta F3 en només lectura | Execució en BD autoritativa pendent |
| Auditoria CLI | `sif/scripts/audit-f3-scope.php` · `e2dd699ce5ee29a36ec80128fa12f0ff733ea093` | Exporta recompte JSON; exit 0 absent, 2 detectat, 1 error | No substitueix revisió de factures llegades |
| Preflight CLI | `sif/scripts/preflight-aeat-worker.php` · `e90824edf6c8d5787c58956077bd8858fcf97ae1` | Consulta auditor F3 i genera alerta si hi ha discrepància | Ja implementat |
| Worker d'enviament a AEAT | `sif/scripts/run-aeat-worker.php` · `0c672b13edff11e6296d120f5fa5ebf88ef0e8a5` | A `main` no comprova schema/F3 abans de crear `SerialWorker` | **PR #313** DRAFT; no declarar gate complet |
| Preflight d'operacions AEAT | `sif/public/api/aeat/operations.php` · `e2308f9a613177ac17e45f42e8d4417064d8c89a` | `preflight` crida només `AeatPreflight::check()` | **PR #324** DRAFT; dependent de #313 |
| Pàgina de consulta intranet | `intranet/alumnes-factura.php` · `97ce48992fe4a09a783cab3248e2b7ba24ef2ab2` | Consulta de factures SIF, no constructor F3 al fitxer PHP inspeccionat | Conservar a `intranet/`; no traslladar |
| Accions llegades d'edició/anul·lació | `intranet/ajax/alumnes/guardarDadesFactura_Factures.php` · `20548601e3e226e056567daea0d6f6125ac2d7e2`; `anularFactura_Factures.php` · `291830a5443da1c4bafbd10c6ff6bd4a5e0b79e6` | Deneguen edició/anul·lació directa i dirigeixen al circuit SIF | Conservar a `intranet/`, sense moure còpies |
| Contracte web examinat | `web/Uc108AtomicEnrollment.php` · `37bb090c854dd3427bda6579e513a9531dae5b83` | No s'ha observat assignació de tipus F3 en aquest fitxer | Revisió no exhaustiva de tot web/ecommerce |

Els SHA són de **blobs** en el tall de codi revisat i no constitueixen hash del fitxer desplegat. La revisió del JS `intranet/js/alumnes-factura.js` identifica les accions de consulta i rectificació, però no acredita el funcionament de tota la UI amb dades reals.

## 2. Distincions funcionals obligatòries

- **F1**: factura ordinària/completa en els constructors habituals del SIF. **F2**: el validador l'admet i el constructor manual permet rebre `type` explícit; això **no prova** un flux productiu de simplificades.
- **F3**: canje de factures simplificades ja emeses i declarades; **fora d'abast**, sense DTO/selector ni substitució camuflada com F1/R*.
- **R5**: rectificativa d'una simplificada; no és el mateix procediment F3. **Una còpia/reimpressió PDF no equival a una factura de canje**.
- Si es detecta una petició de canje, **bloquejar i escalar**; no emetre F1/R* automàticament per evadir l'exclusió.

Fonts: [AEAT, FAQ procediments de facturació](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html) i [RD 1619/2012, art. 15.6](https://www.boe.es/buscar/doc.php?id=BOE-A-2012-14696).

## 3. Què es trasllada / què es conserva

| Origen | Destinació | Decisió |
| --- | --- | --- |
| `documentacio-pendent-validacio/01-compliment-aeat/abast-tipus-factura-aeat.md` | `documentacio/06-compliment-aeat/abast-tipus-factura-aeat.md` | **Promoció revisada**, històric preservat i enllaçat |
| `documentacio-pendent-validacio/09-evidencies/AEAT-F3/README.md` | `documentacio/05-proves-i-evidencies/AEAT-F3/README.md` | **Promoció revisada**, històric preservat i enllaçat |
| Declaració interna d'abast F3 | `documentacio/06-compliment-aeat/declaracio-interna-abast-f3-2026-10-10.md` | **Nova**, esborrany per validació i signatura |
| `codi-drive/` (fonts llegades de contrast) | — | **Conservar**, no moure en bloc ni inventar una implementació F3 |
| `sif/`, `web/`, `intranet/` | Sense nou destí executable | **Conservar els propietaris canònics**; només nova regressió de test central |
| Rectificatives/subsanacions i UC-009 | PR #313/#324 i dossiers de la UC | **No duplicar** el hardening pendent en aquest lot |

## 4. Proves reproduïbles i criteris de tancament

El test de política es pot executar en un checkout local amb PHP, sense MySQL. El runner està proposat a la PR #484 (`sif/tests/run-f3-no-db.php`), **no integrat en aquest lot només documental**. Un cop incorporat i validat, les comandes reproduïbles seran:

```bash
php -l sif/tests/Unit/InvoicePayloadValidatorTest.php
php sif/tests/run-f3-no-db.php
```

**Estat HISTÒRIC a la PR #484 (no repetit en aquesta integració):** `php -l` del runner F3, copiat amb SHA exacte, **PASS** en PHP 8.4; regressió funcional i resta de suites **NO EXECUTADES** al HEAD de la PR en aquest entorn. El runner global `php sif/tests/run-tests.php` necessita `pdo_mysql`, `mbstring` i la BD aïllada `sif_test*`. Els workflows del HEAD anterior van acabar en `failure` amb passos buits; això és **sense resultat de prova**, no un test funcional fallit ni superat.

**Per tancar la certificació de l'absència de F3**: resultat read-only sobre BD autoritativa, contrast del registre històric, confirmació formal de l'entitat i prova dels gates worker/API. **No signar** la declaració responsable del SIF només amb aquest expedient.
