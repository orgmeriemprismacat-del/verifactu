# PAY-DEV · Paritat PACK/GRUP amb el pagament de CURS — 13/11/2026

**Objectiu:** recuperar les pàgines de PACK i GRUP, evitar SQL de metadades del CMS en URLs amb HASH i després de preparar intenció SIF, equiparar la presentació i eliminar la doble confirmació bancària. **No certifica una compra E2E ni autoritza activació.**

## Diagnòstic primer — abans de generar una altra matrícula
L'error genèric «El servei de pagament no està disponible temporalment» pot venir de sif/public/pay-web.php. Correlacionar la petició de PAY-DEV amb hora/HTTP i el log privat Apache/PHP-FPM sense copiar mai el token v2, DNI ni dades fiscals:
- HTTP 503 amb PAY_WEB_PRIVATE_CHECKOUT_ROOT_NOT_READY: verificar SIF_PAY_WEB_ROOT i la carpeta privada real (no el DocumentRoot).
- HTTP 503 amb PAY_WEB_PRIVATE_CHECKOUT_FILE_NOT_READY file=pagina_confirmacio_grup_automatic.php: manca el fitxer privat o alguna dependència aprovada de la ruta.
- HTTP 500 amb PAY checkout failure: mysqli_sql_exception … file=pagina_confirmacio_grup_automatic.php: provar revisió de metadades, BD o include PHP amb l'error numèric/SQLSTATE al log.
- Si surt el missatge però no hi ha traça, comprovar que el fitxer públic pay-web.php i el .htaccess del mateix release són efectivament al hosting.

**Important:** eliminar buscarMetaTags.php corregeix una dependència que pot donar 500, però NO resol automàticament un 503 per absència de SIF_PAY_WEB_ROOT o fitxer.

## Fitxers editats a la PR
Font canònica WEB (web/public): pagina_confirmacio_grup_automatic.php, pagina_pagament_grup_automatic.php, pagina_confirmar_facturacio_pack.php, pagina_confirmar_facturacio_grup.php, pagina_confirmar_facturacio_receptor.php, pagina_efectuar_pagament_grup_automatic.php, pagina_pagament_receptor.php, respostaPagamentPack.php, respostaOkPagamentAutomatic.php, respostaKoPagamentAutomatic.php.
JS WEB (web/public/js1619773569): pay-pack-return.js i pay-group-return.js.
Lògica WEB de seguretat: web/app/inc/GroupBillingHandoffPolicy.php.
Tots els anteriors tenen mirall privat sota sif/private/checkout-release/ (amb la mateixa ruta relativa) i han de ser byte-idèntics abans del desplegament.
Codi SIF públic/privat: sif/src/Http/PayBrowserPrivacy.php, que reconeix un sol selector view o groupview de 32 hex als retorns del banc i neteja POST/proveïdor mitjançant 303.

## Preparar paquet de release
La font operativa és WEB canònic; no generar un paquet des del mirall antic ni copiar tot el repositori o els secrets. Llegir el manifest i el procediment de release actual a sif/scripts/build-pay-dev-overlay.cjs i documentacio/07-operacio-i-desplegaments/RELEASE-WEB-PAY-DEV-2026-10-12.md. El builder ofereix --web-public-layout i genera paths pay-dev/htdocs/private/checkout-release/*, els scripts web-dev i els fitxers SIF a pay-dev/htdocs/*; no substituir fitxers que haguessin variat sense comparar SHA/backup.

Topologia PAY-DEV existent segons documentació:
- DocumentRoot: /furanet/sites/pay-dev.prisma.cat/web/htdocs/public
- PRIVAT: /furanet/sites/pay-dev.prisma.cat/web/htdocs/private/checkout-release
- SIF src: /furanet/sites/pay-dev.prisma.cat/web/htdocs/src
- SIF secrets: /furanet/sites/pay-dev.prisma.cat/web/htdocs/private/config/runtime-secrets.ini; no imprimir-ne valors.
- SIF_PAY_WEB_ROOT ha d'apuntar a la carpeta PRIVADA real i accessible pel procés PHP, mai dins de public/. El valor del manual és només exemple i s'ha de contrastar amb FTP.
- NO tocar les credencials Redsys, certificats AEAT, dades MySQL, flags de cutover, crons ni F1/CHARGE per aplicar aquest delta d'IU.

## Smoke tests i regressions mínimes
1. Executar node sif/tests/run-uc015-uc016-checkout-parity-static.cjs sobre un checkout complet coherent; PHP -l sobre PHP alterats, incloent safes de WEB i PAY. Guardar sortida+SHA del paquet.
2. GET amb URL PACK /packs/confirmacio/v2.HASH ja emès i vigent: HTML amb títol, capçalera/peu i vista AJAX (sense 500 CMS). Mateix GET sense recarregar dades d'alta. Comprovar que el HASH es manté al path, sense #.
3. GRUP /pagaments/HASH: selector opac, cookies restringides i correctes. No accés amb URL sense token, token caducat, cookie absent, cross-env ni injecció de path.
4. Primera confirmació fiscal PACK/GRUP des de WEB, POST PAY vàlid, segona confirmació fiscal PAY; verificar Origin normal i Origin:null només amb Sec-Fetch-Site:same-origin. Fer prova 403 quan fals/cross-site; 422 quan formulari vàlid però fiscal incomplet, 409 de reús/revocació; comprovar que dades/comptes no es modifiquen sense intent.
5. Pantalla de facturació amb capçalera/peu, camps fiscals, document, pagador declarat i un sol receptor real (o mode UC088 si activat amb control propi). No convertir pagador declarat en titular de targeta acreditat.
6. Botó final crea/reutilitza **un** intent SIF i mostra transport «Connectant amb el TPV segur…». Amb JS passa automàticament a Redsys TEST per POST signat; sense JS, el botó alternatiu usa les mateixes dades signades. Confirmar que no existeix «Confirmo el pagament», ni DNI/nom/email en aquest transport.
7. A l'URLOK/URLKO de GRUP, l'únic groupview es preserva en un GET net; a CURS l'únic view també. Provar que view+groupview, selectors repetits, 32 hex invàlids o camps Redsys addicionals no confereixen accés a un altre rebut.
8. Retorns PACK/GRUP amb PENDING/PROCESSING: reconsulta segura 3–8 s, missatge després de 30 s, reconsulta manual després de 120 s o 24 lectures, no generar segon pagament. Només CONFIRMED verificat pel SIF mostra cobrament registrat; REVIEW/REJECTED/CANCELLED no mostren èxit.
9. Recuperació al tornar enrere i reintents de callback: DS_ORDER idempotent, únic CHARGE, assignacions correctes. Confirmar que factura, AEAT, PDF i mail no es declaren enviats només perquè el navegador torni d'un Redsys OK.
10. Si PACK no arriba a la fitxa de pagament després d'aquest delta, revisar també la PR #1637 (identitat inscripcions.ID versus IDPAG), encara en DRAFT en el tall inicial. No aplicar manualment canvis de BD ni crear una altra inscripció per esquivar-la.

## Resultats esperats i límit
No s'ha executat accés HTTP/FTP/MySQL sobre PAY-DEV en preparar aquesta PR. Les proves de codi del repositori i l'acceptació de pagament real són independents. Qualsevol intenció PENDING antiga s'ha de conciliar amb evidència bancària/estat SIF, no eliminar-la ni renovar-la automàticament. **NO-GO per activar pagaments PACK/GRUP i per PRE/PROD** fins que els responsables revalidin contractes, dependències i comportament E2E amb proves reproduïbles.
