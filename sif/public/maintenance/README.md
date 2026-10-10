# Verificador temporal PDF + QR VERI*FACTU via FTP

Aquest directori conté eines temporals de verificació operativa. No són endpoints de negoci.

## Ús sense SSH

1. Desplegar els fitxers del SIF per FTP.
2. Crear per FTP una carpeta de documents fora del webroot. Amb el suport de ruta relativa del SIF, la configuració recomanada és `SIF_DOCUMENT_ROOT="../private/documents"`. Després crear `sif/private/config/runtime-verification.token` amb una cadena aleatòria d'almenys 32 caràcters.
3. Obrir per HTTPS `maintenance/verifactu-document-runtime.php` sota el document root del SIF.
4. Introduir el token i executar.
5. Guardar la sortida JSON del resultat com a evidència.
6. Si el resultat és `PASS`, comprovar que `runtime-verification.token` ha desaparegut. Si no, eliminar-lo manualment per FTP.
7. Eliminar també del servidor `maintenance/verifactu-document-runtime.php` quan la verificació ja no sigui necessària.

## Què comprova

- URL QR VERI*FACTU per HTTPS;
- UTF-8 + percent-encoding RFC3986;
- correcció d'errors M;
- mida QR dins 30–40 mm;
- generació PNG QR real amb encoder PHP inclòs al repositori, sense `qrencode` obligatori;
- decodificació exacta del payload amb `zbarimg` si existeix o amb `jsQR` local al navegador;
- generació PDF real amb tFPDF + DejaVu Sans inclosos al repositori, sense Composer ni Dompdf obligatoris;
- storage documental fora del document root HTTP;
- escriptura, relectura i SHA-256 coincidents;
- eliminació del fitxer sintètic de prova.

La prova usa dades sintètiques. No consulta alumnes ni factures reals i no mostra secrets ni rutes físiques.
