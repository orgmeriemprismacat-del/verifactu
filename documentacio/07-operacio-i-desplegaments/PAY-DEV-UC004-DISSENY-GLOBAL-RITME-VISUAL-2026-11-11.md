# UC004 · Revisió global de la coherència visual de la factura

## Referència gràfica

El PDF real A2026/002922, generat abans dels darrers canvis, s'ha comparat amb la maqueta aprovada `prisma_factura_automatica_disseny.png`. La petició actual és unificar proporcions i tipografies, no crear una altra plantilla diferent. El logotip és el PNG de PrisMa aportat per l'usuària, sense substituir ni manipular els píxels.

## Única font PHP modificada

`sif/src/Service/PrismaBrandedTfpdfInvoiceLayout.php`. No s'han modificat ni les factures existents ni `VerifactuFiscalPdfRenderer`, `InvoiceService`, QR encoder, AEAT o la custòdia `READY`.

## Escala visual establerta

- **Identitat:** barra blau prima (x=14 mm) i logotip oficial a x=17 mm (52 mm d'amplada). El conjunt es percep com una única unitat; el fitxer transparent no es retalla ni es redibuixa.
- **Capçalera:** bloc FACTURA desplaçat a x=81,5 mm, amb títol blau 12 pt per F1, número 11 pt i dates amb espaiat uniforme; el QR blau real manté 30–40 mm i el seu marc original. La capçalera continua adaptant-se a la mida configurada de QR.
- **Fitxes:** títols EMISSOR/DESTINATARI 8,5 pt, noms fiscals en negreta 9,2 pt i NIF/adreces 8,5 pt. Les dues fitxes mesuren el contingut amb el mateix interlineat de 5,1 mm; separació nom/NIF 1,3 mm i almenys 4,2 mm sota la darrera línia. Les dades del nom continuen sent les del registre fiscal congelat.
- **Seccions:** títols 10,5 pt en blau, amb 3,7 mm abans de la capçalera de la taula, mantenint intactes els 11 mm i el padding intern de la fila de títols.
- **Imports:** base imposable i IVA a 8,5 pt, `TOTAL FACTURA` a 10,6 pt. Els imports i les bases continuen sense cap càlcul addicional al renderer.
- **Exempció:** capçalera 8,7 pt i text legal 8 pt, interlineat 4,5 mm. L'alçada és dinàmica per al text íntegre i es preserven els marges, amb padding inferior real.
- **Peu:** denominació institucional a 7,1 pt i domicili a 6,9 pt per millorar-ne la lectura sense alterar les dades identificatives congelades al bloc emissor.

## Proves i riscos

Les comprovacions de codi validen l'escala de tipografies, les mesures i que les dades, import, QR i PDF READY no s'han modificat. Està pendent la validació nativa PHP/tFPDF al servidor Comvive i el PDF real, en particular quan l'emissor o destinatari ocupa diverses línies, quan els conceptes són llargs i quan l'exempció ocupa més línies. No donar la maquetació per aprovada abans d'inspeccionar el PDF real.

## Desplegament i reversió

Guardar una còpia de l'actual `htdocs/src/Service/PrismaBrandedTfpdfInvoiceLayout.php`. Substituir **únicament** aquest fitxer per la versió `sif/src/Service/PrismaBrandedTfpdfInvoiceLayout.php` de `main` via FTP. No pujar de nou el PNG de PrisMa ni les fonts Roboto ni canviar la configuració QR. Mantenir el worker ordinari sense reprocessar documents. Executar només `htdocs/scripts/comvive-uc004-preview-a2026-002922.php` sense arguments, recuperar el PDF privat de `private/previews/uc004/` i comparar-lo amb la maqueta i el PDF anterior. Si hi ha errors, restaurar el PHP antic per FTP; no moure factures originals ni alterar PDFs READY.