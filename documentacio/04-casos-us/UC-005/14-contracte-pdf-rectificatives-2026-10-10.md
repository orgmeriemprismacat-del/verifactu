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

## Addenda d'auditoria de codi — coherència real de snapshots, BD i XML AEAT

**Troballa causal:** a `InvoiceRepository::recordPayload()` el bloc `rectification` no s'escriu directament a `PAYLOAD_JSON.rectification`. La font immutabilitzada és `PAYLOAD_JSON.fiscal_snapshot.invoice.rectification`, creada per `FiscalSnapshotFactory::freeze()`. Per tant el renderer inicial de la PR #523 hauria rebutjat rectificatives reals encara que el hash del registre fos correcte.

**Correcció feta a la PR #523:**

1. `InvoiceDocumentSnapshotRepository::loadFrozen()` valida primer el hash SHA-256 del registre, després projecta `fiscal_snapshot.invoice.rectification` al model de renderitzat. És una projecció en memòria: **no s'actualitza el registre fiscal, la hash chain ni el PDF original**.
2. Contrasta `TIPUS_FACTURA` amb el tipus de `PAYLOAD_JSON`, i `factura_rectificacio` amb motiu, mode, UUID, número i data de les factures originals. Si falten vincles, hi ha dates diferents o es detecten contradiccions: ERROR, no es produeix PDF.
3. `VerifactuFiscalPdfRenderer` comprova `TipoFactura`, `TipoRectificativa` (I/S), llistat `FacturasRectificadas` i, si és S, `ImporteRectificacion.BaseRectificada/CuotaRectificada` amb els imports originals congelats. Si és I, no admet el bloc propi de substitució.
4. El renderer agrupa bases i quotes per règim, percentatge i causa fiscal segons les línies del payload congelat; valida en cèntims que els grups sumin exactament els totals, inclosos imports negatius.
5. Proves afegides a `sif/tests/Unit/VerifactuFiscalPdfRendererTest.php` i `sif/tests/Integration/ManualRectificationAeatMappingTest.php`. **No executades** en aquesta sessió: manca el codi complet muntat i un MySQL de test connectable. La comprovació de delimitadors de fitxers PHP és orientativa i **no equival a php -l ni a un test PASS**.

### Bloqueig fiscal pendent: semàntica dels imports en substitució

L'actual prova `ManualRectificationAeatMappingTest::testSubstitutionIncludesAmountsFromImmutableOriginalAeatSnapshot` treballa amb una entrada `SUBSTITUCIO` d'import **-121.00**, base **-100.00** i quota **-21.00**. Això **no acredita** que el mode S enviï correctament els valors rectificats en tots els escenaris. Cal establir, per cada cas PrisMa, si les dades d'entrada signifiquen **nou import correcte**, **variació** o **import de devolució econòmica**, sense confondre conceptes. Fins completar els mapatges i proves fiscals de R1/R3/R4, el document PDF S i el seu desglossament segueixen sota **NO-GO funcional**, encara que les comprovacions tècniques siguin correctes. No fer un canvi automàtic de signe, no convertir S a I implícitament i no associar un moviment bancari a una rectificativa per deducció.

### Altres criteris de bloqueig abans de PROD

- Domicili fiscal de l'emissor i altres dades/mencions obligatòries segons destinatari, tipus de factura i règim; actualment la configuració del renderer és bàsica.
- Revisió visual de salts de pàgina, base/IVA, exempcions i llegendes QR al tFPDF del servidor.
- Proves de múltiples tipus de gravamen i rectificatives multi-factura, inclosa comparació amb XML AEAT.
- `SIF_ENV=test` i BD exclusiva `sif_test` en executar `sif/tests/run-tests.php`: aquest runner trunca dades de prova i **no** s'ha d'executar sobre DEV, PRE ni PROD.
- No integrar simultàniament amb PR #517 (worker PDF) ni PR #518 (arquitectura documental) sense fer el contrast de fitxers i regressions.

### Nota de regressió: múltiples tipus d'IVA

El PDF ja no presenta `iva_pct` de la capçalera com si fos el tipus únic aplicable a totes les línies. En lloc d'això, el desglossament fiscal immutable agrupa els imports per tipus (p. ex., 21% i 10%) i comprova base/quota totals en cèntims. S'ha incorporat el test `testShowsSeparate21And10PercentTaxGroups` i un altre que exigeix rebutjar una quota de línies inconsistent amb el total. Tests preparats, encara no executats en el runtime PHP real.

**Atenció:** el camp global `IVA_REGIM` encara s'ha de validar si en un futur hi ha factures mixtes amb exempcions i operacions subjectes simultànies. Aquesta PR no dona per coberts automàticament tots els desglossaments complexos; el criteri final d'agrupació s'ha de contrastar amb el model AEAT i el reglament de facturació.
