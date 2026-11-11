# PAY-DEV — Corba més suau i bloc FACTURA compacte (UC004)

## Objectiu i font de la decisió

La usuària ha mostrat el PDF real de la factura `A2026/002922`, on la corba del fons travessava visualment el rètol `FACTURA`. Ha demanat que es corregeixin **a la vegada la corba i el bloc central**. Cal conservar el disseny existent, sense modificar dades fiscals, QR ni el resum.

## Canvis implementats

- **Corba:** la primitiva `PrismaTfpdfCanvas::fillCurvedHeaderAccent()` passa d'una forma amb inici a x=108 mm (més del 50% de l'A4) a una corba Bézier convexa que no excedeix x=75 mm de control i arrenca a x=72 mm. Ocupa aproximadament el primer 34% del full; queda íntegrament a l'esquerra de `FACTURA`, que ara comença a x=84 mm. Acaba a y=47 mm o a 7 mm del separador si aquest fos més alt. Cap triangle ni diagonal abrupta.
- **Color:** una capa suau `#EEF3FB` (`RGB 238,243,251`) sobre el fons `#F8FAFD` (`RGB 248,250,253`). La línia inferior continua travessant tot l'A4.
- **Logotip:** exactament el PNG transparent de PrisMa a `htdocs/resources/branding/logo_prisma_sense_subtitol.png`, mida màxima 52 mm. No es retalla, no es recrea, i no es pinta cap barra vertical addicional.
- **Columna FACTURA:** x=84 mm, amplada 62 mm, alineació esquerra comuna entre rètol, número i dates. En F1 el rètol arrodonit passa de 62 a 47 mm, alçada 7,8 mm, color `RGB 230,237,249`. Títol F1 11,1 pt, número 13,8 pt amb reducció segura per a sèries llargues, dates 8,7 pt amb espaiat de 1,2 mm.
- **Altres tipus:** F2 i rectificatives mantenen amplada de rètol 62 mm i reducció de lletra si el títol és massa llarg; no es trunquen identitats fiscals.
- **QR fiscal:** mateix contingut, mida real regulada entre 30 i 40 mm, color blau fosc verificable i requisits de marge blanc. La corba mai el toca.

## Fora d'abast

El cos de la factura, les targetes d'emissor i destinatari, conceptes i descomptes, imports, IVA, peus i documents `READY` romanen sense canvis. No es crea una nova data d'operació si no consta al registre ALTA congelat. Les proves no alteren AEAT, Redsys ni la base de dades.

## Desplegament per FTP a PAY-DEV

1. Fer còpia de seguretat dels dos fitxers PHP actuals.
2. Actualitzar `htdocs/src/Service/PrismaBrandedTfpdfInvoiceLayout.php` amb `sif/src/Service/PrismaBrandedTfpdfInvoiceLayout.php` de `main`.
3. Actualitzar `htdocs/src/Service/PrismaTfpdfCanvas.php` amb `sif/src/Service/PrismaTfpdfCanvas.php` de `main`.
4. No tocar logotip PNG, fonts Roboto, configuració QR ni workers documentals.
5. Executar a Comvive **una sola vegada** `htdocs/scripts/comvive-uc004-preview-a2026-002922.php` sense arguments. Recuperar el JSON `htdocs/private/logs/uc004-fiscal-pdf-preview-last.json` i la vista prèvia PDF indicada sota `htdocs/private/previews/uc004/`.
6. Revisar capçalera real, espais, QR escanejable i text íntegre. Si el resultat no agrada o hi ha algun error, **restaurar tots dos PHP** per FTP. Cap factura ja emesa ni PDF READY es reescriu.

## Validació

Regressions no-DB `run-uc004-approved-print-layout-no-db.php`, `run-uc004-hybrid-option-a-no-db.php` i `run-uc004-proportional-spacing-no-db.php` adaptades. Comprovació geomètrica interna de corba i tres columnes. Falten validacions del renderitzat tFPDF real i lectura òptica de l'últim PDF de PAY-DEV abans de donar el resultat estètic per definitiu.