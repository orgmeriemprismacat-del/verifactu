# UC-018 — configuració i prova de confirmació segura del bescanvi

Seguiment #1916/#722/#2009; compatible amb #2011. El token de confirmació només permet visualitzar un resguard, no autoritza una inscripció ni un cobrament.

## Configuració privada abans de desplegar WEB/PAY

- Cada entorn necessita un valor **diferent** de 32 bytes aleatoris codificats en 64 caràcters hexadecimals: `SIF_GIFT_REDEMPTION_CONFIRMATION_SECRET`. WEB i PAY **del mateix entorn** han de compartir-lo; el valor no es versiona, no es mostra ni es posa en JS o URL. Generar en un context privat amb `bin2hex(random_bytes(32))`. No utilitzar cap clau AEAT/Redsys/OTP/HMAC existent.
- `SIF_ENV` ha de coincidir exactament: development, test, preproduction o production. PAY carrega les variables des del runtime privat existent. WEB ha de rebre la mateixa clau i entorn en el procés PHP, fora del DocumentRoot; no assumir que el fitxer de PAY configura WEB. Les plantilles únicament contenen un placeholder comentat.
- Desplegar els fitxers WEB/PAY coordinadament, amb el manifest i el JavaScript de versió giftconf2. No activar ni desplegar si falta clau, OpenSSL AES-256-GCM, paritat o comprovació HTTP. `assertConfigured()` falla abans de crear la inscripció.
- Validesa tècnica del token de lectura: 900 segons, no modifica la caducitat del regal. No reintroduir el CBC. La recuperació d'una confirmació caducada (via procediment autoritzat de suport o reemissió segura) és pendent; no tornar a consumir el regal. El bearer no és d'un sol ús dins del TTL; la cookie de transport sí que s'expira al primer AJAX.

## Evidència local 27/11/2026

PHP 8.4.24 CLI + OpenSSL: `php -l` dels dos fitxers i `php web/tests/gift_redemption_confirmation_token_no_db.php`, **15 PASS / 0 FAIL**, sobre còpies exactes verificades amb `git hash-object`: classe `91403664f7882696527a2327fafa01052f3caada`, test `ca9659d3ee713f78062131d7a06cbc40bb26e7fa`. Cobertura round-trip, TTL, nonce aleatori, manipulació nonce/tag/ciphertext, entorn/clau, CBC, format i clau absent. No prova navegador, MySQL ni hosting.

## Checklist DEV/PRE

1. Validar existència, longitud i paritat de clau sense imprimir-la; validar host, entorn, TLS i OpenSSL.
2. Bescanviar un regal de prova pagat al SIF amb FACT_REL=0. Una inscripció i consum; cap nova factura/cobrament.
3. Veure confirmació mitjançant fragment → POST same-origin → cookie HttpOnly → URL neta amb view; cap token a logs, referer o AJAX URL. Intentar path antic, token alterat, caducat, clau absent, altre entorn.
4. Comprovar reintent/recuperació i separació d'errors SMTP (front pendent #722). Verificar no doble matrícula.
5. Conservar gates de cutover i flags existents; cap autorització de FTP, DDL, activació o producció en aquesta documentació.
