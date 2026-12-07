# UC004 · Capçalera híbrida PrisMa (opció A + factura existent)

## Decisió visual

La usuària ha triat la primera de tres maquetes completes com a referència, però ha demanat **adaptar-la al PDF fiscal existent**, no adoptar una plantilla sintètica que alteri el cos del document. La combinació és aproximadament 80% del renderitzador actual i 20% dels detalls més elegants de l'opció A.

## Canvis PHP (només presentació tFPDF)

- **Només el PNG real** de PrisMa aportat per l'usuària, transparent i sense subtítol, a 52 mm d'amplada, sense barra vertical pintada ni recreació. El PNG privat no es torna a publicar al repositori.
- Capçalera full-bleed amb gris pàl·lid `#F8FAFD`; la corba vectorial té ara **contrast perceptible** `RGB(232,239,250)` (`#E8EFFA`) sobre el fons, tot mantenint la paleta de les targetes. No són degradats ni ombres. És la mateixa corba Bézier de `PrismaTfpdfCanvas::fillCurvedHeaderAccent()`.
- `FACTURA` en un badge arrodonit **clarament visible** però sobri `RGB(225,234,247)`, títol principal en blau de 12,4 pt i número de factura en 14,2 pt (reducció automàtica en sèries llargues). Dates a 8,9 pt en blau gris més llegible. Cap data inventada.
- Mantingut el QR AEAT real, blau de contrast, amb mida configurada 30–40 mm, correcció M i el seu marc. La corba decorativa no afecta els píxels ni l'URL fiscal.
- Separació de la capçalera a les targetes reduïda **només de 10,5 a 8 mm**, com en la composició de la primera maqueta.
- Les targetes EMISSOR/DESTINATARI, el detall, les files i descomptes, les bases/IVA i l'exempció legal a tota l'amplada **no es canvien**.
- **Resum econòmic restaurat:** es retira expressament la banda blava interior de `TOTAL FACTURA` perquè l'usuària no la vol. El total continua destacat només en blau i negreta, sobre el requadre gris clar original. Els imports no es recalculen.
- Peu de pàgina amb l'emissor institucional complet, com abans. No usar el peu per alterar retroactivament la raó social de l'ALTA.

## Limitacions fiscals explícites

La previsualització A2026/002922 utilitza estrictament l'ALTA congelada de l'emissor i els imports, i mostra la data d'operació només quan hi consta. Les dates i quantitats sintètiques de la maqueta no són dades a importar. No s'afegeix text d'exempció diferent al que el SIF valida per E1. No es modifica `factura`, `factura_registres`, PDF READY, AEAT, Redsys ni cues.

## Pujar per FTP a PAY-DEV

1. Fer còpia de seguretat dels dos PHP actuals.
2. Substituir `sif/src/Service/PrismaTfpdfCanvas.php` → `htdocs/src/Service/PrismaTfpdfCanvas.php`.
3. Substituir `sif/src/Service/PrismaBrandedTfpdfInvoiceLayout.php` → `htdocs/src/Service/PrismaBrandedTfpdfInvoiceLayout.php`.
4. No tocar el PNG `htdocs/resources/branding/logo_prisma_sense_subtitol.png`, les fonts Roboto, la configuració QR ni cap script d'emissió.
5. Executar des de Comvive **només una vegada** `htdocs/scripts/comvive-uc004-preview-a2026-002922.php` sense arguments. Llegir `private/logs/uc004-fiscal-pdf-preview-last.json` i inspeccionar el PDF privat generat. Confirmar que QR 30 mm es pot escanejar, que cap text queda tallat i que el cos és coherent amb l'opció A.
6. Si falla la prova o el resultat no agrada, restaurar **tots dos PHP previs** per FTP. No tocar factures emeses ni documents READY.

## Proves

Es mantenen i s'actualitzen els tests no-DB existents: `run-uc004-approved-print-layout-no-db.php`, `run-uc004-proportional-spacing-no-db.php`, `run-uc004-branded-fiscal-pdf-no-db.php`, més prova específica de la corba. Les comprovacions estàtiques no substitueixen l'execució PHP/tFPDF ni l'avaluació visual posterior a Comvive. La integració a `main` habilita la prova, **no és acceptació definitiva de la maquetació**.

## Correcció després de la prova real de 11/11/2026

La previsualització `preview-A2026-002922-6ce22f6f40adb54a.pdf` va demostrar que la corba `#F3F7FD` resultava pràcticament invisible contra `#F8FAFD`, i que el número de factura de 11,5 pt continuava sense el pes de la maqueta seleccionada. En canvi, l'única diferència molt visible era el requadre addicional del total, expressament rebutjat per l'usuària.

Aquesta iteració **no modifica `PrismaTfpdfCanvas.php` ni el seu dibuix vectorial**. Els únics canvis són al renderitzador `PrismaBrandedTfpdfInvoiceLayout.php`: corba més visible amb `RGB(232,239,250)`, badge `RGB(225,234,247)` i 9,1 mm d'altura, títol F1 12,4 pt, número 14,2 pt, dates 8,9 pt amb color secundari més contrastat i **eliminació completa de la banda interior del total**.

Per provar-ho a PAY-DEV només s'ha de substituir **un fitxer**: `htdocs/src/Service/PrismaBrandedTfpdfInvoiceLayout.php` amb el de `main/sif/src/Service/`. Conservar `PrismaTfpdfCanvas.php`, Roboto i el PNG tal com estan desplegats. Executar el wrapper de previsualització d'A2026/002922; la factura original i el READY no canvien.
