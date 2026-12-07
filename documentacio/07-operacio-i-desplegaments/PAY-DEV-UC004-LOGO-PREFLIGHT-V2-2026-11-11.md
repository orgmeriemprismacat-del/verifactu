# PAY-DEV — diagnòstic V2 de logotip per a la previsualització UC004

## Evidència rebuda (11/11/2026)

- La captura de FileZilla mostra `/resources/branding/logo_prisma_sense_subtitol.png` (PNG d'aproximadament 671 KB) al servidor PAY-DEV.
- També mostra `logo-factura.png` (guionet) i `logo_factura.png_2026-11-11_16-33` (versió anterior reanomenada): **NO** hi apareix `logo_factura.png` amb el nom original exacte.
- El JSON de Comvive V1 dona `logo_prisma_png_ready:false`, sense informar del motiu. Roboto Regular i Bold estan disponibles.
- L'asset aprovat aportat per l'usuària és PNG RGBA 1983 × 793, 671.697 bytes, SHA-256 `d439346a8f6b8b75e296dce9be90e0bc03ab91af007e33bdc2d12ff4705e3ea2`.

## Hipòtesis verificables

1. El Comvive continua executant `comvive-uc004-fiscal-pdf-preview.php` antic, que busca `logo_factura.png` en lloc de `logo_prisma_sense_subtitol.png`. V1 no ho diferencia.
2. La carpeta `/resources/branding` visible a FileZilla no correspon al mateix arrel de fitxers que veu el PHP executat, o els fitxers no són llegibles per l'usuari PHP.
3. El PNG pujat difereix de l'original aprovat o `getimagesize()` no pot reconèixer-lo.

No afirmar cap de les tres hipòtesis com a fet fins a veure el JSON V2.

## Solució prudent

- Recuperar l'antic `logo_factura.png` a partir de `logo_factura.png_2026-11-11_16-33`, **fent-ne una còpia** (sense esborrar la còpia de seguretat). No substituir-lo pel nou logotip: el codi històric pot requerir l'original.
- Conservar `logo_prisma_sense_subtitol.png` exactament com l'usuària l'ha pujat; no alterar els seus bytes.
- Desplegar exclusivament el nou `sif/scripts/comvive-uc004-fiscal-pdf-preview.php` a `htdocs/scripts/comvive-uc004-fiscal-pdf-preview.php`.
- Executar amb «Ejecutar un archivo PHP» el wrapper existent `htdocs/scripts/comvive-uc004-preview-a2026-002922.php`, sense arguments.
- Descarregar `htdocs/private/logs/uc004-fiscal-pdf-preview-last.json`.
- **Comprovar que `diagnostic_version` sigui `UC004_FISCAL_PDF_PREVIEW_DEV_V2_LOGO`**. Si continua V1, Comvive no ha executat el PHP nou: revisar quin directori/configuració de desplegament s'està executant.
- Consultar el nou objecte `logo_diagnostics`: existència exacta, legibilitat, symlink/canonical, mida, MIME, dimensions, RGBA, hash de l'asset original, i presència del fitxer històric en la variant guionet/guió baix.
- Si la prova completa és correcta, generarà una previsualització a `private/previews/uc004/`. No reemet cap factura, no modifica BD ni documents READY, no envia AEAT ni correus.

## Canvi de seguretat

L'script no publica fitxers ni dades sensibles: el report es manté sota private/logs, no inclou rutes absolutes, credencials, dades bancàries, imatges ni hash complet. Es manté el bloqueig quan l'asset no compleix els requisits.
