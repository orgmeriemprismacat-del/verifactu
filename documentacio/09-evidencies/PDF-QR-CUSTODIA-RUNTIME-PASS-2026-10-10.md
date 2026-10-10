# Evidència declarada: gate PDF + QR + custòdia — 2026-10-10

**Origen:** resultat complet aportat per la responsable del projecte des del verificador HTTP del servidor PAY. No s'ha reproduït aquesta execució des del connector GitHub. Entorn exacte de la sortida: no inclou camp `SIF_ENV`; el context correspon al treball sobre PAY-DEV, a confirmar amb la configuració del servidor.

**Estat:** PASS de prova sintètica a runtime, incloent confirmació de decodificació independent del navegador. No és un certificat AEAT ni un GO de producció.

- Inici: `2026-10-10T17:44:01+00:00`, confirmació navegador: `2026-10-10T17:44:02+00:00`.
- PHP `8.4.3`, SAPI `fpm-fcgi`.
- PDF: `Prisma\\Sif\\Service\\TfpdfPdfEngine`.
- QR: HTTPS, UTF-8/RFC3986, correcció M, 35 mm, etiquetes `QR tributario:` i `VERI*FACTU`.
- `zbarimg` no disponible: fallback navegador amb jsQR **PASS** i confirmació del payload.
- URL generada i decodificada coincideixen.
- Storage fora de l'arrel pública; escriptura, relectura i SHA-256 coincideixen.
- Fitxer de prova eliminat; token temporal eliminat a la confirmació del navegador.

## Empremtes facilitades

| Element | SHA-256 | Bytes |
| --- | --- | ---: |
| Payload URL QR | `3a67b3ccbb492a34cc060e21fa1c643de7f4e69823cd685d092527ca01c75752` | — |
| PNG QR | `c3162d4175708d824edd5b2727cca51c03fe1e825ee536346a5f595150762889` | 1515 |
| PDF generat | `b7798d20df7ccada41c55ab935460b8da58f3c5d88b8ccfc402dd5e88a43ffc5` | 20751 |
| Prova de custòdia | `607ab380ab0c124ab7a6fddd1855d749204191064f6df6b40c1b5f3479a01089` | 49 |

## Abast i pendents

1. Acreditar el commit exacte de codi desplegat en el moment de la prova (la sortida no l'indica).
2. Retirar manualment l'endpoint de manteniment `public/maintenance/verifactu-document-runtime.php` i els seus assets temporals quan acabin les verificacions.
3. Provar generació documental fiscal a partir d'un snapshot real controlat, descàrrega autoritzada, denegació d'accés directe i controls d'accés.
4. Validar integritat, recuperació de còpia i polítiques de retenció en PRE abans de cap autorització de PROD.

La bandera `one_time_token_removed=false` de la fase inicial descriu el pas previ al navegador; la confirmació final retorna `one_time_token_removed=true`.
