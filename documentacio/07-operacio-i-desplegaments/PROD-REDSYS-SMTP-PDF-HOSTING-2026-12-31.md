# Comprovació posterior a la pujada FTP — Redsys, SMTP i PDF PROD

Meriem confirma la pujada del codi del PR #3027 i demana comprovar i corregir la preparació PROD. Cap pagament, flag, correu, document fiscal o migració. AEAT/QR/Google Calendar fora d'abast.

## Evidència externa (31/12/2026)

Peticions GET/HEAD sense tokens, ordres, POST, cookies d'usuari ni dades fiscals. Els dominis PAY, WEB i INTRANET responen 200; TLS verificat pel client. La portada PAY retornava una pàgina de benvinguda de 67 bytes amb el nom de domini. El GET a `https://pay.prisma.cat/api/redsys/callback.php` retornava 404 «File not found.» en comptes del 405 + Allow: POST que retorna el PHP canònic abans de carregar runtime/BD. També retornaven 404 les rutes PAY /pagaments/ i /pagamentReceptor/. Les proves HTTP passen pel transport de xarxa disponible; cal confirmar des del hosting. No assumeixen que el domini no tingui el codi en disc. Bloqueig de publicació/ruta NO acreditat com resolt: verificar DocumentRoot `htdocs/public` i aquests tres fitxers:

- `htdocs/public/.htaccess` (font `sif/public/.htaccess`).
- `htdocs/public/pay-web.php` (font `sif/public/pay-web.php`).
- `htdocs/public/api/redsys/callback.php` (font `sif/public/api/redsys/callback.php`).

No posar private, vendor, config, scripts, src ni documents dins DocumentRoot. Revisar la instal·lació/virtualhost al panell Comvive; no substituir el codi del callback per una ruta artificial per aconseguir 405. No provar POST amb signatures inventades.

## Correcció de codi

Els checkouts PACK/GRUP verificats que creen intents SIF llegien `SIF_REDSYS_MERCHANT_KEY` però combinaven el codi de comerç/terminal `REDSYS_*` (amb terminal per defecte 1). REGAL SIF signava amb el conjunt legacy, malgrat el callback natiu. Ara tot el trio canònic `SIF_REDSYS_MERCHANT_CODE`, `SIF_REDSYS_MERCHANT_KEY`, `SIF_REDSYS_TERMINAL` es valida abans de reservar un intent, juntament amb el host esperat. PACK/GRUP qualifica l'OpenSSL V1 amb el guard local existent; REGAL comprova AES V2. Mateixes versions de signatures, fonts econòmiques, import, política d'entorn i gates. Els checkouts genuïnament legacy separats i l'excepció CURS DEV no es modifiquen. No es canvien fitxers de codi ni inventari INTRANET.

## Un informe privat per verificar al hosting PAY PROD

Promoció selectiva dels fitxers modificats:

| Host | Origen | Destí |
|---|---|---|
| WEB | web/public/pagina_efectuar_pagament_grup_automatic.php | DocumentRoot WEB/pagina_efectuar_pagament_grup_automatic.php |
| WEB | web/public/pagina_efectuar_pagament_regal_sif.php | DocumentRoot WEB/pagina_efectuar_pagament_regal_sif.php |
| PAY | sif/private/checkout-release/pagina_efectuar_pagament_grup_automatic.php | htdocs/private/checkout-release/pagina_efectuar_pagament_grup_automatic.php |
| PAY | sif/private/checkout-release/pagina_efectuar_pagament_regal_sif.php | htdocs/private/checkout-release/pagina_efectuar_pagament_regal_sif.php |
| PAY | sif/private/checkout-release/release-manifest.json | htdocs/private/checkout-release/release-manifest.json |
| PAY | sif/scripts/comvive-production-services-readiness.php | htdocs/scripts/comvive-production-services-readiness.php |

El cron privat de PAY ha d'executar **una vegada** el fitxer htdocs/scripts/comvive-production-services-readiness.php amb l'intèrpret PHP 8.2+ que ja utilitza el hosting. Cap argument ni flag; no executar workers reals. Informe `htdocs/private/logs/production-services-readiness-last.json` (fallback `htdocs/private/production-services-readiness-last.json`, també stdout). Només aquest JSON es desa; les consultes de perfils WEB són limitades i en transacció READ ONLY i rollback. No mostra VALOR, adreces, contrasenyes, identificadors d'alumnes ni claus.

- Release: integritat canònica de la còpia privada, hashes de fitxers de codi per contrastar amb Git.
- Redsys: callback file, trio canònic, gateway i callback exactes, prerequisits V1/V2, GET de callback esperant 405/Allow POST, connexió TLS al banc sense cap HTTP ni paràmetre de pagament.
- SMTP: PHPMailer i TLS, ajustos runtime de CURS, perfils originals WEB params a la connexió definida al runtime PAY, EHLO/STARTTLS/QUIT als dos hosts corporatius fixos. Sense AUTH ni enviament. No prova credencial efectiva Comvive o acceptació de missatges.
- PDF: factory real de l'engine fiscal, recursos necessaris per l'engine tFPDF, comprovació del directori privat de custòdia. Sense render/fitxer fiscal ni reservat de feina.
- Informe false per qualsevol precondició necessària absent. El JSON no concedeix autorització de producció ni acredita connexió SMTP des dels altres hosts WEB/INTRANET. Mantenir gates i recursos aprovats.

## Evidència local

PHP 8.3 WASM: UC016 47/47 i 24/24, Redsys gateway 23/23, FAC036, UC004 25/25, diagnòstic 10 proves no xarxa/BD; Node UC016 origin wiring 15/15, identitat i paritat WEB/PAY. Lint dels PHP modificats. Els dos tests de wiring UC016 tenien literals obsolets del layout i del text d'error; s'han actualitzat a la ruta/helper i missatge real sense relaxar inhibicions. No s'ha executat el nou cron a PROD ni provat cap transacció/SMTP autenticat/PDF fiscal localment.
