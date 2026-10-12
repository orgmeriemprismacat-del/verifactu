# DEC-PDF-QR-FINAL-2026-10-12 — La prova del QR exigeix lectura del PDF final

- **ID:** DEC-DOC-2026-10-12-01
- **Estat de decisió:** ACORDADA
- **Data:** 2026-10-12
- **Aprovació:** instrucció explícita de la responsable en la incidència «Generar el QR no acredita que es pugui llegir dins del PDF».
- **Abast:** PDF VERI*FACTU F1/F2/R1–R5, normal i multipàgina; verificació documental DEV/TEST/PRE/PROD; evidència GO/NO-GO.
- **Estat de lliurament:** DOCUMENTAT + IMPLEMENTAT EN BRANCA; proves de protocol afegides, **execució real/PRE/hosting PENDENT**; NO desplegat.

## Regla vinculant

1. Un PNG QR generat amb èxit **no** acredita la llegibilitat del QR dins del PDF. Tampoc ho acredita la seva decodificació amb `zbarimg` o `jsQR` abans d'incrustar-lo.
2. La prova positiva rasteritza **els bytes exactes del PDF final**, recorre **totes les pàgines** i decodifica el resultat amb un lector independent del generador.
3. El payload llegit ha de ser **idèntic byte a byte** a la URL fiscal esperada, sense normalitzar query strings, encoding ni caràcters UTF-8. Un `decode=null`, una lectura absent, una URL distinta, diversos QR o qualsevol error de la cadena són **FAIL/NO VERIFICAT**, mai `ok=true`.
4. La URL és HTTPS i es prova el percent-encoding RFC3986 dels caràcters no ASCII (incloent `À`). Error correction **M**.
5. La mida **real renderitzada al PDF**, calculada a partir de les dimensions d'imatge i els píxels per polzada del PDF, ha de ser entre **30 i 40 mm** i correspondre a la configuració esperada (tolerància operativa ±1,5 mm). No n'hi ha prou de mirar CSS/HTML.
6. Les rectificatives, el PDF de diverses pàgines i les pàgines sense QR han de ser coberts. Per cada PDF s'accepta **exactament un QR fiscal** coincident, a qualsevol pàgina, amb el seu número de pàgina documentat.
7. Sense eines de rasterització i lectura independents disponibles a l'entorn, el control queda **NO-GO**. No es substitueix per un PASS de PNG al navegador.
8. Els documents originals es mantenen immutables. Les proves sintètiques no creen factures ni registres AEAT. Les dades i bytes de prova romanen locals i s'esborren.

## Execució

- `PdfQrReadbackVerifier`: `pdfinfo` (pàgines), `pdfimages -list` (mida real), `pdftoppm` (render òptic 300 DPI) i `zbarimg` (descodificació). Cap lector no depèn de la sortida del codificador per decidir el resultat.
- `VerifactuDocumentRuntimeVerifier`: només `ok=true` quan s'han completat tant el PNG roundtrip com el PDF final readback, amb hash de PDF/payload vinculats. `includeBrowserArtifact` no converteix un resultat no verificat en èxit.
- El manteniment HTTP temporal conserva el token davant d'errors; no pot validar pel callback `browser-decode` antic.
- Configuració de binaris: `SIF_PDFINFO_BINARY`, `SIF_PDFTOPPM_BINARY`, `SIF_PDFIMAGES_BINARY`, `SIF_ZBARIMG_BINARY`. Els defaults a /usr/bin no acrediten disponibilitat real de hosting.

## Matriu d'evidència necessària abans de marcar VERIFICAT

| Cas | PDF real final? | Check |
| --- | --- | --- |
| F1 amb número UTF-8 / percent-encoding | Sí | PASS lector independent, hash URL, mida i pàgina |
| Rectificativa R1 per diferències | Sí | PASS + dades fiscals congelades |
| Rectificativa R1 per substitució | Sí | PASS + referència originals |
| Factura multipàgina | Sí | PASS i pàgina exacta del QR |
| URL equivocada, QR il·legible i manca de binaris | Sí / sintètic | FAIL; cap `ok=true` |
| QR fora 30–40 mm o escala real incorrecta | Sí | FAIL |
| Web FTP/hosting sense lector/rasteritzador | Sí | NO VERIFICAT; no considerar el PASS de jsQR del PNG |

Les proves unitàries amb binaris ficticis només acrediten el **protocol fail-closed**; no substitueixen l'E2E de PDF amb lector real. El manteniment de `verify-fiscal-pdf-synthetic.php` permet generar mostres F1/R1 per inspecció, però descarregar el PDF no és evidència de decodificació.

## Impacte i estat

- No modifica ni reemet factures històriques. No altera la cadena AEAT ni la numeració.
- Fins que s'aporti evidència sobre els executables i PDFs reals de PRE, l'estat segueix **PENDENT VERIFICACIÓ / NO-GO**.
- Alternatives rebutjades: confiar en `data:image/png`, `decode=null`, observar únicament la llegenda/HTML, o confirmar amb `jsQR` sobre el PNG original.
- Traçabilitat: branca `fix/pdf-qr-final-readback-2026-10-12`, `sif/src/Service/PdfQrReadbackVerifier.php`, `sif/tests/Unit/PdfQrReadbackVerifierTest.php` i `sif/tests/Unit/VerifactuDocumentRuntimeVerifierTest.php`.
