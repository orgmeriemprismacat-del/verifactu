# Verificador temporal PDF + QR VERI*FACTU via FTP

Aquest directori conté eines temporals de verificació operativa. No són endpoints de negoci.

## Ús sense SSH

1. Desplegar els fitxers del SIF per FTP.
2. Crear per FTP una carpeta de documents fora del webroot. Amb el suport de ruta relativa del SIF, la configuració recomanada és `SIF_DOCUMENT_ROOT="private/documents"`. Després crear `private/config/runtime-verification.token` amb una cadena aleatòria d'almenys 32 caràcters.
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
- descodificació exacta del QR **del PDF final** després de rasteritzar-ne totes les pàgines amb `pdftoppm`, utilitzant `zbarimg`; un decoder absent o `decode=null` és NO-GO;
- generació PDF real amb tFPDF + DejaVu Sans inclosos al repositori, sense Composer ni Dompdf obligatoris;
- comprovació òptica del PDF final amb `pdfinfo`, `pdfimages`, `pdftoppm` i `zbarimg`, amb mesura real 30–40 mm, URL idèntica i pàgina del QR;
- storage documental fora del document root HTTP;
- escriptura, relectura i SHA-256 coincidents;
- eliminació del fitxer sintètic de prova.

La prova usa dades sintètiques. No consulta alumnes ni factures reals i no mostra secrets ni rutes físiques.

## Limitació important de hosting FTP

### Inventari per FTP (sense credencials ni dependències)

Copiar temporalment `sif/scripts/probe-pdf-readback-tools.php` a
`htdocs/public/maintenance/probe-pdf-readback-tools.php` de PAY-DEV. Obrir
`https://pay-dev.prisma.cat/maintenance/probe-pdf-readback-tools.php`, guardar
el JSON i eliminar la còpia HTTP per FTP. L'eina no carrega secrets, BD ni
factures. `TOOLS_PRESENT_NOT_VERIFIED` només acredita presència i permisos;
cal executar el lector per acreditar una prova. `NOT_VERIFIED` identifica
les eines o funcions absents. Les rutes comprovades són `/usr/bin/`.

### Matriu real reproduïble (CLI local o entorn de verificació)

`php sif/scripts/verify-pdf-qr-matrix.php /ruta/privada/nova`

Executa F1, R1-I, R1-S i F1 de 100 línies amb tFPDF i Dompdf reals. Escriu
cada PDF amb `PrivateDocumentWriter`, el rellegeix amb `PrivateDocumentStore`
i passa aquests bytes al `PdfQrReadbackVerifier`. Conserva els PDF sintètics
i `evidence.json` fora de `public/`: URL exacta amb `À` codificada, mida,
SHA-256 generat/escrit/rellegit, pàgina del QR i rebuig d'una URL diferent.
Requereix PHP DOM/GD/mbstring, Poppler i zbarimg. Per un altre autoload de
Dompdf, definir `SIF_MATRIX_DOMPDF_AUTOLOAD`. No emet factures, no consulta
BD ni AEAT i no substitueix la verificació del hosting o del worker SQL.

### PDF custodiat al hosting: verificació local acordada el 12/10/2026

No demanar instal·lacions al proveïdor. Descarregar per FTP el PDF original
de `private/documents/` i verificar-lo localment, sense regenerar-lo.
Al mateix directori del PDF, preparar `manifest.json` amb una llista
`documents`; cada entrada requereix `file` (nom de fitxer), `sha256` i
`bytes` registrats a la custòdia SIF, `expected_url` derivada del snapshot
fiscal immutable i `qr_size_mm` (35). No copiar l'URL esperada del QR llegit
ni substituir el hash esperat pel hash calculat sobre la descàrrega.

Executar `php sif/scripts/verify-custodied-pdf-qr.php manifest.json` en
l'entorn local que té Poppler/zbarimg. El lector no modifica el PDF:
compara mida/hash de la descàrrega amb SIF, rasteritza totes les pàgines,
compara l'URL exacta i mesura la imatge del QR. Retorna JSON i codi 0
només si passen totes les entrades. El PASS acredita els bytes aportats
contra les metadades aportades, no autentica per si mateix aquestes
metadades ni acredita eines instal·lades al hosting.

La verificació anterior amb `jsQR` sobre el PNG original podia marcar PASS sense haver descodificat el QR del PDF. **Aquest PASS ja no és acceptable.** Sense Poppler i `zbarimg` executables, el gate falla i conserva el token; no és un error fiscal ni una prova passada. Cal validar les eines al hosting o executar el mateix PDF final en un entorn de verificació independent, conservant SHA-256 i evidència reproduïble. Les mostres F1 i R1 de `verify-fiscal-pdf-synthetic.php` no acrediten lectura òptica per si soles.

### Preparar mostres al hosting quan encara no hi ha factures

Només en DEV/TEST/PRE, amb SIF i les seves dependències PHP ja desplegats:

1. Pujar per FTP el fitxer revisat `verify-fiscal-pdf-synthetic.php` d'aquest
   directori a `htdocs/public/maintenance/verify-fiscal-pdf-synthetic.php`.
2. Confirmar `SIF_DOCUMENT_ROOT="private/documents"` i crear aquesta carpeta
   com a germana de `public/`, mai dins del webroot. El servidor ha de poder
   escriure-hi. L'emissor fiscal i l'adreça han d'estar configurats al SIF.
3. Crear `htdocs/private/config/runtime-verification.token` amb una cadena
   aleatòria d'almenys 32 caràcters. No posar secrets a la URL.
4. Obrir `https://pay-dev.prisma.cat/maintenance/verify-fiscal-pdf-synthetic.php`.
   Escollir F1 i marcar «Guardar PDF i manifest en custòdia privada».
   Introduir el token i generar. Repetir per R1-I, R1-S i F1-MULTI,
   amb un token nou a cada execució.
5. Per FTP, descarregar les quatre carpetes noves
   `private/documents/runtime-checks/pdf-qr-<identificador>/` completes.
   Cadascuna conté un PDF sintètic i `manifest.json`, amb URL esperada,
   mida del QR, mida del PDF i SHA-256 de custòdia calculats al servidor.
   El PDF descarregat pel navegador és exactament el PDF rellegit de custòdia.
6. Verificar aquí cada carpeta amb `verify-custodied-pdf-qr.php`. El manifest
   marca explícitament lectura òptica pendent; el generador no necessita
   Poppler ni zbarimg. No tocar-ne els bytes ni tornar a generar el PDF.
7. Retirar l'endpoint i qualsevol token residual per FTP; conservar les
   carpetes de mostres fins a completar i guardar l'evidència.

Aquesta prova no usa MySQL, no crea factures fiscals ni cues i no envia res
a AEAT. Prova generació i custòdia al runtime on s'executa. El recorregut
SQL emissió→cua→worker→READY té evidència local separada del 14/10;
aquestes mostres no acrediten el worker SQL del hosting.
