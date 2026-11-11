# PAY-DEV · Proporcions i paddings coherents a la factura fiscal PrisMa

## Referència i abast

S'ha revisat visualment el PDF real de la factura ja emesa A2026/002922 en relació amb la maqueta original escollida per PrisMa. En aquella previsualització, la capçalera de 61 mm no s'adaptava al QR de 30 mm, les fitxes tenien interlineats/buits desiguals, el resum tenia menys marge superior que inferior i la nota d'IVA excessiu espai a sota.

Els canvis són **exclusivament de presentació** al renderitzador `sif/src/Service/PrismaBrandedTfpdfInvoiceLayout.php`. No alteren dades de factura, quantitats, impostos, identificacions fiscals congelades, numeració, AEAT, Redsys, SMTP, treballadors de cues ni documents READY.

## Mesures A4 acordades

- Capçalera: el separador inferior se situa a `midaQR + 24,5 mm`: QR de 30 -> 54,5 mm; QR de 35 -> 59,5 mm; QR de 40 -> 64,5 mm. Fons i barra blava vertical s'hi adapten, mantenint proporcions.
- QR: el mateix SVG/raster fiscal de l'AEAT, amb mòduls blau fosc sobre blanc, conserva la dimensió oficial 30–40 mm i el marge blanc. Requadre i llegendes queden com a mínim a 4 mm del separador.
- Targetes EMISSOR/DESTINATARI: comencen 10,5 mm després del separador. Marges horitzontals de 5 mm, etiqueta a +4,8 mm, nom fiscal en negreta a +14 mm, interlineat de 4,6 mm i 1 mm entre nom i NIF. Alçada mínima 39 mm i creixement segons les línies reals (també amb denominacions llargues).
- Entre targetes i detall: 9 mm, perquè les línies no s'amunteguin.
- Resum d'import: requadre lateral de 84 × 36 mm, marge superior 4 mm, espaiats regulars base/IVA, separador a 21,7 mm i total a 24 mm; marge inferior pràctic 4–5 mm. Els imports impresos i la base imposable venen del snapshot immutabilitzat, sense càlculs nous.
- Exempció d'IVA: marges laterals 5 mm, títol a +3,8 mm, text a +10,8 mm, interlineat 4,1 mm i espai inferior de 4,6 mm. El requadre creix amb les línies; l'algorisme existent evita tallar-lo abans d'una nova pàgina.

## Control de regressions

1. Execució del test offline `sif/tests/run-uc004-approved-print-layout-no-db.php` que comprova paddings i geometria.
2. Execució de `sif/tests/run-uc004-proportional-spacing-no-db.php` amb 30, 35 i 40 mm; sense base de dades.
3. Revisar els casos d'emissor de nom llarg, destinatari amb província, més línies de concepte i nota legal llarga.
4. Generar **només la previsualització DEV** de A2026/002922, sense reemetre factura, i comprovar visualment que no hi ha desbordaments ni alteració de contingut o del QR.
5. Aquestes proves no estan executades contra Comvive en el moment d'autoritzar la integració de codi. La revisió del PDF real és imprescindible per donar el disseny per definitiu.

## Pujada FTP de PAY-DEV

Guardar còpia del fitxer anterior `htdocs/src/Service/PrismaBrandedTfpdfInvoiceLayout.php`; pujar des de `main/sif/src/Service/PrismaBrandedTfpdfInvoiceLayout.php` a aquesta mateixa destinació. **Només aquest PHP**; no canviar fonts, logotip, configuració del QR ni el motor de PDF.

Executar des de Comvive sense arguments `htdocs/scripts/comvive-uc004-preview-a2026-002922.php`, descarregar el JSON `htdocs/private/logs/uc004-fiscal-pdf-preview-last.json` i el PDF privat indicat. Mantenir el worker documental ordinari sense noves publicacions fins a revisar el resultat. Si falla, restaurar per FTP el PHP anterior de la còpia de seguretat. La factura original i els bytes READY no s'han modificat.
