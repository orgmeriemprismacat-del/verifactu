# PAY-DEV · QR tributari en blau i fidelitat visual a la plantilla

## Comparació amb el PDF real A2026/002922

La previsualització real de PAY-DEV tenia el QR negre sense requadre, les dues fitxes amb cantonades quadrades, la capçalera sense línia blava inferior, els títols de secció massa foscos i els conceptes sense jerarquia respecte de la maqueta aprovada.

## Correccions d'aquesta PR

- El QR fiscal original es continua generant amb el mateix URL AEAT i nivell d'error M. Només en la presentació PDF de PrisMa es transforma el raster binari blanc/negre a fons blanc i blau fosc `#22488C` (contrast aproximat 8,85:1). Quatre mòduls de marge blanc originals intactes.
- `PrismaFiscalBlueQrPng` usa una conversió pura PHP de PNG grayscale 8-bit filtres 0 a RGB, conservant tots els píxels/mòduls; rebutja chunks desconeguts, CRC erroni o colors intermedis. No depèn de GD, Imagick ni xarxa. No substitueix la matriu fiscal ni altera el registre ALTA.
- Nou `PrismaTfpdfCanvas` dibuixa cantonades arrodonides reals en tFPDF; els estils CSS sols no funcionaven en aquest motor.
- Recuperada la línia inferior blava de la capçalera, QR dins de targeta amb contorn suau, targetes d'emissor/destinatari i capçaleres de la taula arrodonides, títols de secció en blau i curs en negreta. Cap valor fiscal ni denominació de l'emissor es canvien.

## Límit de les dades reals

El PDF existent té com a identificació fiscal d'emissor congelada `Associacio PrisMa`. Per això a `EMISSOR` surt exactament aquest valor, encara que el peu institucional mostri la denominació corporativa completa. Per a futures factures cal corregir el snapshot d'emissor abans de l'emissió: la maquetació no pot reescriure el registre fiscal congelat.

Les dates d'operació també procedeixen del snapshot ALTA; no es pot inventar una data de la maqueta si no consta en la factura real.

## Validació

1. Executar `php -l` a `PrismaFiscalBlueQrPng.php`, `PrismaTfpdfCanvas.php`, `PrismaBrandedTfpdfInvoiceLayout.php`, `TfpdfPdfEngine.php` i als nous tests.
2. Executar `php sif/tests/run-uc004-prisma-blue-qr-no-db.php` (paritat pixel a pixel, marges blancs, CRC, manifest).
3. Desplegar sobre PAY-DEV, mantenint el worker documental OFF, i executar `htdocs/scripts/comvive-uc004-preview-a2026-002922.php`, que no modifica factures ni PDF READY.
4. Recuperar el JSON i el PDF de la vista prèvia privada; comprovar capçaleres, contingut, QR de 35 mm, marges, i llegir òpticament el QR final amb un lector independent (idealment l'app AEAT) per confirmar la mateixa URL fiscal.
5. Si hi ha error, restaurar només els fitxers PHP anteriors dels serveis i conservar intacte el document original i el seu HASH.

## Evidència local

El QR original de la previsualització facilitada per l'usuària, exportat amb 424 × 424 píxels, s'ha comprovat en negre i recolorit a `#22488C` amb un lector QR independent: les dues lectures han retornat la mateixa URL (115 caràcters). Aquesta prova òptica NO substitueix la lectura del nou PDF generat per Comvive.

## No inclòs

No s'ha generat un nou logotip transparent ni s'han modificat les dades d'emissor del SIF. No s'ha retocat el formulari intranet, AEAT, Redsys, SMTP ni cap factura emesa.