# UC004 · Logotip PrisMa compacte i separació de capçalera a tota l'amplada

## Problema reproduït a la previsualització fiscal

La captura de PAY-DEV mostra una barra vertical blava que té l'alçada de tota la capçalera i no de «PrisMa», i un separador inferior que acaba als marges de contingut (x=14..196 mm) mentre el fons gris ocupa tota la pàgina. Això crea un tall visual incongruent.

## Correcció exacta

- El logotip original, aportat per PrisMa, segueix sent `htdocs/resources/branding/logo_prisma_sense_subtitol.png` sense modificació de bytes, retall ni canvi d'escala (amplada màxima de 52 mm).
- La barra es calcula a partir de les dimensions de la imatge, no de `headerBottom`: la zona de tinta visible del PNG original ocupa aproximadament un 84% de l'alçada amb transparències i la barra utilitza un **90% de l'alçada del logo**, centrada verticalment. Això li deixa una mica de marge per sobre i sota de les lletres sense sortir exageradament alta.
- La barra segueix a x=14 mm, amb amplada 1,15 mm; el PNG es col·loca a x=16 mm (marge horitzontal visual d'aproximadament 1,8 mm entre la barra i la primera tinta).
- El fons gris `Rect(0,0,210,headerBottom)` **acaba exactament** on es dibuixa el separador blau `Line(0,headerBottom,210,headerBottom)`; tota la línia travessa l'A4 de punta a punta, sense marges laterals tallats ni una franja grisa sobrant sota el separador.
- `headerBottom` continua adaptant-se al QR fiscal de mida 30–40 mm. No es modifica ni el QR real ni la seva correcció d'errors, i el cos de la factura comença a la mateixa posició relativa.

## Què no s'ha canviat

Només es modifiquen `header()` (aquests dos elements) i proves/documentació. La resta de `PrismaBrandedTfpdfInvoiceLayout.php` és idèntica a `main` abans de la PR. No es toquen fonts Roboto, imatges, dades d'emissor/destinatari, dates, conceptes, imports, IVA, XML/AEAT, Redsys, cues ni documents fiscals `READY`.

## Desplegament FTP segur a PAY-DEV

1. Fer una còpia de l'actual `htdocs/src/Service/PrismaBrandedTfpdfInvoiceLayout.php`.
2. Pujar únicament `sif/src/Service/PrismaBrandedTfpdfInvoiceLayout.php` de `main` a aquesta mateixa ruta.
3. No modificar el logo, les fonts Roboto ni el fitxer de configuració.
4. Executar a Comvive una sola vegada `htdocs/scripts/comvive-uc004-preview-a2026-002922.php` sense arguments. Descarregar el report privat `htdocs/private/logs/uc004-fiscal-pdf-preview-last.json` i el PDF que s'hi indiqui.
5. Comparar la capçalera amb la captura aprovada: barra proporcionada al logo, línia de costat a costat, fons uniforme. Validar que el QR segueix escanejable i no afecta el contingut fiscal. Mantenir el worker documental ordinari desactivat durant la revisió.
6. Si hi ha error de render, restaurar el PHP anterior per FTP. GitHub manté una branca `backup/uc004-before-logo-divider-20261111` amb el commit anterior al merge.

## Proves

Les proves offline `run-uc004-approved-print-layout-no-db.php` i `run-uc004-proportional-spacing-no-db.php` contenen comprovacions de geometria i de no regressió a QR de 30, 35 i 40 mm. La representació PHP real de Comvive i l'aspecte visual final continuen pendents de validació al servidor. Cap factura nova és necessària.