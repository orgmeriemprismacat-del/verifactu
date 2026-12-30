# DEC-UC107-ENLLAC-DEV-2026-12-30-01

Meriem ha demanat el 30/12/2026 recuperar les altes WEB DEV, els enllaços i els intents bloquejats, integrar a main i conservar el mode transitori sense activar flags. Incident 4ba2dbf76a46a7de, IDPAG_RESERVED, sense commit. El log antic no identifica quin requisit ha fallat.

## Implementació

CURS i USOC comproven la configuració abans del rebut, diari i reserva. Es conserva ci2 amb OTP quan està configurat. En desenvolupament amb web_dev i OTP desactivat, la decisió tècnica és un localitzador ct1 signat amb una clau derivada de keyEncriptar, específic de DEV i sense permís de cobrament. Es transporta per fragment i cookie. PAY comprova la signatura, el pagador, l’abast únic i la revocació abans de mostrar el pagament. El checkout conserva les seves validacions. No hi ha emissió ct1 si cal OTP, recuperació històrica, hi ha un tall parcial de Redsys o el bloqueig d'escriptura exigeix el circuit canònic absent. Sense canvis de flags, endpoints bancaris ni permisos. PRE manté ci2 i PROD el circuit existent. Es descarten relaxar OTP i publicar l’IDPAG sense signatura. Complement a #2214 limitat al DEV transitori.

## Desplegament per FTP

1. Primer PAY DEV, sota sif/private/checkout-release del repositori. Actualitzar CourseCheckoutToken.php, ajax/mostrar_pagina_pagament_automatic.php, ajax/enviarInscripcio.php, ajax/enviarInscripcioAfiliat.php, inc/Uc107CourseFailureDiagnostic.php i release-manifest.json. Mantenir el frontal pay-web.php de main.
2. WEB DEV, sota web. Actualitzar app/CourseCheckoutToken.php, app/inc/Uc107CourseFailureDiagnostic.php, public/ajax/enviarInscripcio.php, public/ajax/enviarInscripcioAfiliat.php, public/ajax/mostrar_pagina_pagament_automatic.php, public/js1619773569/mostrarInscripcions.min.js i public/pagina_inscripcions.php.
3. Verificar configuració coherent entre hosts i la mateixa BD web_dev. Provar alta, correu i obertura a PAY DEV sense cursar una ordre. Comprovar duplicat i replay. Un 503 CURS_PAYMENT_LINK_UNAVAILABLE és anterior a la reserva.

## Conciliació

[SQL privat](../../web/database/diagnostics/UC107_DEV_PAYMENT_LINK_RECONCILE.sql) només per a personal autoritzat, en sessió nova a web_dev. No publicar-lo al servidor. Executar primer només el SELECT inicial. L’hora del log és CET i el diari usa UTC_TIMESTAMP. L’hora sola no vincula un intent. Cal identificar unívocament rebut i intent amb evidència privada del log anterior a SMTP, absència de correu, matrícula i activitat PAY. Sense aquesta prova, mantenir la revisió. Amb prova, completar les entrades del bloc d’operador per a un únic cas i executar-lo sencer. Verificar RECONCILED=1 i RELEASED=1. Conservar diari UC106 original per auditoria i resolució al rebut. Cap reutilització d’IDPAG. El primer enviament amb la clau retirada només neteja aquella clau de la pestanya. Cal un nou enviament explícit.

## Verificació

PHP 8.3 WASM, diagnòstics i proves locals d’enllaços, JavaScript Node per a duplicats, retirada i traspàs al formulari de PAY. Sense execució MySQL, SMTP, TPV, FTP ni validació real a DEV.
