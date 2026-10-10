# PDF, QR i custòdia: desplegament FTP a PAY (10/10/2026)

## Situació contrastada

- L'arrel accessible per FTP és `sif/` i **no** es pot crear `../private/`.
- Existeixen motors empaquetats, sense instal·lació de binaris del servidor: `sif/vendor/phpqrcode/` (QR) i `sif/vendor/tfpdf/` (PDF).
- Els errors anteriors de `qrencode binary is not available` i `Dompdf is not available` no requereixen instal·lar cap paquet del sistema si es despleguen els vendors i es configuren els motors `php` i `tfpdf`.
- Confirmació funcional de la responsable (10/10/2026): l'única superfície URL pública a DEV és `pay-dev.prisma.cat/public`, que exposa `sif/public/`, i `sif/private/` no és accessible directament per HTTP. Cal contrastar en el runtime la resolució de `$_SERVER['DOCUMENT_ROOT']`: el prefix URL `/public` per si sol no acredita el document root físic.

## Distribució acordada: `sif/private/` per a custòdia i `sif/public/` per a endpoints

```text
sif/                         <- arrel FTP (no necessàriament arrel pública)
  config/
  private/
    config/
      runtime-secrets.ini     <- fora de Git i fora de HTTP
      runtime-verification.token
    documents/                <- custòdia; fora de HTTP
  public/                     <- ÚNICA arrel HTTP
    maintenance/
      verifactu-document-runtime.php
  src/
  vendor/
    phpqrcode/
    tfpdf/
```

A `private/config/runtime-secrets.ini` (no al repositori):

```ini
SIF_DOCUMENT_ROOT="private/documents"
SIF_QR_ENCODER="php"
SIF_PDF_ENGINE="tfpdf"
SIF_VERIFACTU_QR_SIZE_MM="35"
```

`SIF_DOCUMENT_ROOT` és relativa a `sif/` per la resolució de `sif/config/sif.php`. Cal crear físicament `sif/private/documents` i que PHP hi pugui escriure.

**Aquesta és la distribució decidida.** Abans d'activar-la cal confirmar en el servidor la separació HTTP real i l'absència d'alias/rutes alternatives: el nom `private` no és una protecció per si mateix. Si el document root físic efectiu és `sif/` encara que l'aplicació entri per `/public`, el verificador actual pot rebutjar correctament aquesta ruta; cal resoldre la discrepància de desplegament sense desactivar el control.

## Comprovació excepcional si el document root HTTP real fos `sif/`

En aquest cas, `sif/private/documents` continua estant **dins** de l'arrel HTTP i el verificador l'ha de rebutjar. No s'ha de canviar el verificador perquè accepti aquest cas, ni declarar la custòdia certificada només afegint `.htaccess`.

Opcions d'arquitectura:
1. **Preferent**: canviar la configuració de document root del domini perquè apunti a `sif/public/`, sense pujar res per sobre de l'arrel FTP. Requereix que el panell del hosting permeti canviar el document root.
2. **Si el document root no és configurable**: cal una solució de protecció de la capa HTTP explícitament compatible amb el servidor, amb prova externa de denegació i revisió de seguretat abans de canviar la política del verificador. Un simple fitxer `.htaccess` no és evidència suficient si no sabem que Apache el processa. **No activar custòdia fiscal** en aquesta situació.

Cal verificar també que `private/config/runtime-secrets.ini`, el token de verificació, els certificats i el codi intern no siguin accessibles per HTTP; res d'això ha de donar resposta amb contingut.

## Prova operativa FTP + navegador

1. Confirmar quin directori serveix realment HTTPS per `pay.prisma.cat`; no deduir-ho del nom de l'FTP.
2. Desplegar les fonts `vendor/phpqrcode`, `vendor/tfpdf`, `src`, `config` i `public/maintenance` que corresponen **al mateix commit**.
3. Preparar les variables indicades al fitxer privat i un token aleatori de 32+ caràcters en `private/config/runtime-verification.token` (mai en Git).
4. Executar l'endpoint temporal HTTPS de verificació i, si cal, completar la decodificació amb `jsQR` local al navegador.
5. Conservar la sortida JSON sense secrets i identificar entorn, data i commit. Un `PASS` del gate sintètic no acredita encara un flux de factura real, permisos de descàrrega ni restauració.
6. Retirar endpoint i token després de les proves.

**Prohibit:** solucionar el bloqueig amb `SIF_DOCUMENT_ROOT="public/documents"`, `SIF_DOCUMENT_ROOT="private/documents"` sota un document root `sif/` sense aïllament HTTP acreditat, o eliminant `assertStorageIsPrivate()`.

## Criteri de tancament

- PDF real i QR real codificat i descodificat sense dependències de servidor;
- PDF amb QR 30–40 mm, etiqueta i llegenda;
- document fiscal guardat immutablament, relectura i SHA-256 verificat;
- arrel de custòdia no accessible per HTTP, demostrada al desplegament;
- comprovació de descàrrega només per endpoint autoritzat;
- evidència del commit i entorn; sense confondre test sintètic amb validació de producció.

## Correcció de referències del desplegament pla

La font operativa [`sif/config/ENVIRONMENTS.md`](../../sif/config/ENVIRONMENTS.md) ja especifica que PAY-DEV a Comvive mapeja `sif/` (repositori) a `htdocs/` (FTP), i el document root físic és `/furanet/sites/pay-dev.prisma.cat/web/htdocs/public`. En conseqüència, **no s'ha de desplegar `htdocs/sif/`**. Els exemples `sif/private/...` d'aquest document són rutes **del repositori**, corresponents a `htdocs/private/...` en el servidor pla. L'entrada pública `/public` es refereix al directori publicat, no implica necessàriament una segona carpeta pública. La separació efectiva s'ha documentat per DEV; revisar l'entorn real per TEST, PRE i PROD.
