# UC004 · Padding de la capçalera de la taula de conceptes

## Canvi visual sol·licitat

La captura de la factura A2026/002922 mostra els textos `CONCEPTE | Q. | PREU | IMPORT` massa ajustats dins de la franja blava-gris. No cal canviar la capçalera general de la factura ni tornar a generar el logotip.

## Ajustos concrets al renderitzador tFPDF

- `PrismaBrandedTfpdfInvoiceLayout::tableHeader()` reserva 11 mm d'altura (abans 8 mm), 2,5 mm verticals tant a dalt com a baix i manté les cantonades arrodonides i el color corporatiu.
- El concepte conserva el marge esquerre de 5 mm.
- La columna IMPORT queda a 4 mm del marge dret del fons de la taula, i el valor real de `tableRow()` acaba en aquesta mateixa posició: cap valor fiscal desplaçat ni recàlcul.
- Les delimitacions de columna segueixen sent: `CONCEPTE` x=19–115 mm, `Q.` x=115–133 mm, `PREU` x=133–164 mm, `IMPORT` x=164–192 mm (el requadre acaba a x=196 mm).
- L'encapçalament verifica l'espai abans de dibuixar-se, per evitar tall vertical al final de pàgina.

## Fitxer PHP per a prova manual

Origen `sif/src/Service/PrismaBrandedTfpdfInvoiceLayout.php` de `main`, destí FTP `htdocs/src/Service/PrismaBrandedTfpdfInvoiceLayout.php`. Guardar una còpia del PHP anterior. No cal modificar fonts, imatges, configuració ni altres serveis.

Executar una sola vegada `htdocs/scripts/comvive-uc004-preview-a2026-002922.php`. Revisar `private/logs/uc004-fiscal-pdf-preview-last.json` i descarregar el PDF privat resultant. Mantenir el worker ordinari apagat durant la revisió visual. Si falla, restaurar el PHP anterior per FTP.

## Integritat i validació

Només canvien `tableHeader()` i l'amplada de la cel·la final a `tableRow()` per preservar alineació. El codi anterior a `tableHeader()` i posterior a `tableRow()` és idèntic a main. No afecta dades, AEAT, Redsys, número de factura ni custòdia READY.

El test `sif/tests/run-uc004-approved-print-layout-no-db.php` inclou les noves coordenades i paddings; el PDF de Comvive continua requerint revisió visual després del desplegament.