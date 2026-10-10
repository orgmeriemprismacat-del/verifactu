# UC-005 / UC-080 — Primer lot executable: PDF fiscal ordinari i rectificatiu

**Data:** 10/10/2026. **Estat:** implementat a la branca, NO verificat en runtime ni fusionat a main; sense accés a BD PAY ni servidor.

## Canvis de codi

- `sif/src/Service/VerifactuFiscalPdfRenderer.php` valida que el tipus de factura `F1/F2/R1...R5` coincideixi amb el snapshot fiscal immutable (el repositori ja verifica el hash del payload en `InvoiceDocumentSnapshotRepository`).
- Si és rectificativa, exigeix `payload.rectification` amb mode `DIFERENCIES` o `SUBSTITUCIO`, motiu i factura/es originals amb número i data. Si el snapshot porta `aeat.record.TipoRectificativa`, també contrasta `I/S`.
- El PDF inclou títol "Factura rectificativa", motiu, modalitat, originals, imports amb signe, i per substitució presenta la base/quota anterior, els imports corregits i la variació exacta sense aritmètica flotant.
- Tant els PDF ordinaris com rectificatius incorporen desglossament agregat de base imposable, quota d'IVA, règim i motiu d'exempció quan correspon.
- Els elements apareixen a `div.meta`, que és el bloc que `TfpdfPdfEngine` realment renderitza abans de la taula; afegir un `div` genèric separat no tindria cap efecte en el PDF actual.

## Proves afegides (estat: escrites, no executades)

- `sif/tests/Unit/VerifactuFiscalPdfRendererTest.php`: F1 exempt amb motiu; R1 substitució (import original i diferències exactes); R1 diferències; contradicció mode AEAT; rectificativa sense snapshot i discrepància de tipus.
- **Pendent:** `php -l` dels fitxers, execució del runner unitari i regressió tFPDF sobre un PHP amb DOM, mbstring i vendors. Les unitàries amb motor mock no demostren que el PDF imprès conté visualment tots els camps.
- **Pendent:** proves MySQL controlades a `sif_test` per verificar relació amb `factura_rectificacio`, coherència hash/BD, generació/registre, custòdia, descàrrega/denegació i absència de duplicats.

## Bloquejos abans de considerar el document fiscal conforme

1. Garantir dades completes de l'emissor (inclosa adreça fiscal si exigible) i receptor; desglossaments multicategoria i mencions especials obligatòries. El renderer actual segueix amb un conjunt de camps limitat.
2. Verificar la vinculació de `factura_rectificacio` contra el snapshot fiscal i els imports I/S a tots els casos, no només el renderitzat de les dades congelades.
3. Contrastar les causes i continguts amb el RD 1619/2012, art. 6 i 15, i les instruccions AEAT aplicables. Cap plantilla es declara fiscalment homologada per aquesta PR.
4. Implementar rendicions QR com a artefacte PNG separat i XML **de factura electrònica amb format versionat**, no confondre'l amb XML SOAP AEAT, que va al registre/custòdia d'evidències fiscals.
5. Conservar PR #517 en draft fins que el processador sigui compatible amb els tipus; la cua de rectificatives ja encola PDF/XML/QR però el worker actual de main només és PDF.
6. Separar les claus noves en `private/documents/invoices/` i `private/documents/rectifications/` després d'inventariar referències històriques `factures/`, `historical-invoices/`. No renombrar fitxers o referències fiscals existents de manera automàtica.

**Referències de contrast:** [AEAT procediments de facturació](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html), [BOE RD 1619/2012](https://www.boe.es/eli/es/rd/2012/11/30/1619), [auditoria de formats i custòdia, PR #518](https://github.com/orgmeriemprismacat-del/verifactu/pull/518).

**Decisió de seguretat:** aquestes millores queden en branca fins passar les comprovacions; no canviar el servidor FTP ni la BD de producció.
