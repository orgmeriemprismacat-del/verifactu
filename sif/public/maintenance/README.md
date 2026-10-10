# Verificador temporal PDF + QR VERI*FACTU via FTP

Aquest directori conté eines temporals de verificació operativa. No són endpoints de negoci.

## Ús sense SSH

1. Desplegar els fitxers del SIF per FTP.
2. Crear per FTP `sif/config/runtime-verification.token` amb una cadena aleatòria d'almenys 32 caràcters.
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
- generació PNG QR real;
- decodificació exacta del payload;
- generació PDF real;
- storage documental fora del document root HTTP;
- escriptura, relectura i SHA-256 coincidents;
- eliminació del fitxer sintètic de prova.

La prova usa dades sintètiques. No consulta alumnes ni factures reals i no mostra secrets ni rutes físiques.

## AEAT: certificat i secrets (PAY-DEV, sense SSH)

Per al certificat AEAT hi ha un **verificador diferent** del gate PDF/QR:
`aeat-certificate-runtime.php`. Reutilitza `AeatPreflight` i el carregador
`runtime-secrets.ini`; no fa crides AEAT ni toca la base de dades.

- **Estat:** eina temporal candidata; cal desplegament supervisat i prova real.
- **Requisit:** només entorn `development`, HTTPS i POST autenticat mitjançant
  `sif/config/runtime-verification.token` (token aleatori >=32 caràcters).
- **Execució:** POST privat a `/maintenance/aeat-certificate-runtime.php` amb
  el camp `token`. No publicar el token, el certificat ni el fitxer INI.
- **Resultat:** booleans de càrrega del certificat, OpenSSL, cURL, configuració
  fiscal, esquema i mode de proves. Un PASS no acredita acceptació d'AEAT.
- **Retirada:** eliminar el PHP temporal i comprovar retirada del token. Si
  també s'utilitza el verificador PDF/QR, **no compartir token** ni executar-los
  simultàniament; cadascun ha de tenir la seva pròpia finestra de verificació.

La plantilla anterior `sif/tools/aeat-web-preflight.example.php` continua al
repositori com a referència històrica, però pressuposa un desplegament de rutes
antic: **no utilitzar-la sense adaptar-la** a la topologia actual
`<arrel-entorn>/sif/public`.

Sense accés a executar o desplegar sobre Comvive, el repositori només pot
acreditar el codi candidat, **no el funcionament al servidor**. Comvive o una
persona amb accés operatiu haurà d'executar la prova i retornar exclusivament
l'estat dels checks, mai secrets ni rutes privades.
