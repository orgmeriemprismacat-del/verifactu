# Evidència local sintètica — PR #683 · Lectura òptica del QR del PDF final

**Data:** 2026-10-12  
**Branca:** `fix/pdf-qr-final-readback-2026-10-12`  
**Tipus:** Smoke local independent de PDF rasteritzat i imatges incrustades. **NO és execució del renderer PHP/tFPDF del SIF**.  
**Estat de producció:** NO-GO fins CI real i E2E en PRE amb PDF fiscal renderitzat i custodiat.

## Procediment verificat

PDFs sintètics creats amb ReportLab 4.4.9, QR amb correcció M i URL HTTPS percent-encoded (número amb `À`). Cap registre fiscal, cap MySQL, cap HTTP AEAT. `pdfinfo`/ `pdfimages -list` (Poppler 25.06.0) inspeccionen el PDF; `pdfimages -png` extreu imatges; `pdftoppm -f/-l -r 300 -gray -png` rasteritza les pàgines. `pyzbar` amb `libzbar` descodifica **la imatge extreta i els píxels rasteritzats**. URL comparada exactament i dimensions de la imatge decodificada calculades amb x-ppi i y-ppi (`width*25.4/ppi`).

**Nota sobre el lector:** aquí s'ha utilitzat `pyzbar/libzbar`, no el binari `zbarimg` que invoca el PHP de la PR; per tant valida el mètode òptic, **no l'execució de la implementació PHP ni la instal·lació del hosting**.

## Resultats

| Escenari | Resultat esperat | Observat | Mesura o causa |
| --- | --- | --- | --- |
| F1, 1 pàgina, UTF-8 | PASS | PASS | 35,06 mm, QR pàgina 1 |
| R1 per diferències, 1 pàgina | PASS | PASS | 35,06 mm, QR pàgina 1 |
| R1 per substitució, 1 pàgina | PASS | PASS | 35,06 mm, QR pàgina 1 |
| R1 multipàgina | PASS | PASS | 34,97 mm, QR pàgina 2 de 2 |
| QR de 20 mm + imatge aliena de 35 mm | FAIL | FAIL | `QR_PHYSICAL_SIZE_MISMATCH` |
| Dos QR fiscals idèntics | FAIL | FAIL | `EMBEDDED_QR_COUNT_NOT_ONE` |

6/6 resultats previstos. La prova negativa de 20 mm acredita per què no basta trobar **qualsevol imatge** de mida correcta en el PDF: cal associar la mesura amb **l'objecte QR efectivament descodificat**.

## SHA-256 dels PDFs sintètics (efímerament generats; no són factures)

| Cas | SHA-256 PDF |
| --- | --- |
| F1 | `81570ae9c59102e92f88bd33b8f7331bcf21061362565c3a0296cd552838e6c2` |
| R1-I | `ce36794c23892b153846b03905afcd77089a1b9454811ecc073859926baaf2aa` |
| R1-S | `93a976253a10cfeb8933cc675886b6bca80507c54c525707f1724a056eda3dff` |
| multipàgina | `e463210547f877877747c3a15d738b403689535c4a0e4800828b3d2e8d4c978b` |
| QR erroni de mida | `f575b4ac0981db6a52545dfb0bf0011daa6ee2cd364cf393ce47faeb001c4f51` |
| QR duplicat | `c284ed13163921119983f5eb65e89308b6de08bbaf8f2ab1dc8db56b6a6d02cf` |

## Gates no superats

1. **PHP real:** `php sif/tests/run-pdf-fiscal-unit.php` i `php sif/tests/run-tests.php` sobre el HEAD de la PR, incloent `PdfQrReadbackVerifierTest` i `VerifactuDocumentRuntimeVerifierTest`.
2. **Runtime real tFPDF:** render del SIF de F1, R1-I, R1-S i multipàgina, llegit amb `zbarimg` contra URL fiscal congelada.
3. **Custòdia:** comparar SHA de PDF generat, emmagatzemat immutable i reobert després de l'escriptura.
4. **Hosting:** disponibilitat i permisos de `pdfinfo`, `pdfimages`, `pdftoppm` i `zbarimg` en PRE; si manquen, no inferir PASS.
5. **Actions:** workflow runs consultats per la PR registren `conclusion=failure` però els jobs inspeccionats tenen `steps=null` i logs absents. No són evidència de regressió funcional ni d'execució de proves.

**Distinció:** òptica sintètica externa PASS; PHP de la branca **NO EXECUTAT**; PDF de PRE **NO VERIFICAT**; **NO-GO de desplegament**.
