# DEC-UC014-RETOUR-CURS-AUTOESTAT-2026-11-12-01 — Retorn de pagament CURS amb consulta d'estat amable

**Data:** 12/11/2026  
**Aprovació:** expressa de la responsable («sí jo faria això perquè ara queda molt raro… anem preguntant l'estat?»), després de la proposta d'espera tranquil·la i consulta automàtica del cobrament.  
**Estat de decisió:** ACORDADA.  
**Abast:** UC-014/UC-063, retorns CURS PAY respostaOkPagamentAutomatic.php i respostaKoPagamentAutomatic.php. No és una decisió fiscal o d'assentament econòmic. És complementària a DEC-UC014-PAY-RETORN-CONFIRMAT-UX-2026-11-12-01, ja vigent a main: se'n conserven el text i el criteri de confirmació.

## Problema i alternatives

El retorn existent mostrava «Pagament en processament» i «La notificació s'està processant», duplicava l'avís de no pagar i presentava «Contacta amb secretaria» immediatament encara que l'únic problema fos esperar el worker. Feia sis lectures automàtiques abans d'exigir un clic. Es descarta mostrar URLOK/URLKO com a confirmació, esperar el PDF o l'AEAT per confirmar un cobrament, sondejar sense límit, o tornar a executar el checkout per refrescar.

## Regla aprovada

1. Inicialment es mostra **«Estem confirmant el teu pagament»**, indicador neutre i **«No cal que facis res ni que tornis a pagar»**. No hi ha contacte amb Secretaria durant l'espera ordinària.
2. Només es consulta, per GET de lectura, l'endpoint PAY ja existent /ajax/consultar_estat_pagament_curs.php amb selector opac de sessió i proteccions d'origen vigents. No hi ha cap nou POST de pagament, intenció o factura.
3. PENDING i PROCESSING mostren una espera amable i es reconsulten cada 3–8 segons. Després de 30 segons: **«Encara estem comprovant el pagament»**. Als 120 segons o 24 lectures, s'atura només el polling automàtic i es mostra el botó manual i el contacte. Mai no s'atura el worker ni s'anul·la l'intent.
4. Només CONFIRMED del lector canònic mostra el títol vigent de main **«El pagament s’ha registrat correctament»**, amb el seu text sobre *aquest cobrament*, fraccionament i advertiment separat de PDF/correu. La marca visual d'èxit apareix només en aquest estat. No es promet PDF disponible, SMTP lliurat, AEAT completada o curs totalment pagat.
5. REVIEW, REJECTED i CANCELLED mantenen missatges diferenciats, accés a Secretaria i cap instrucció per pagar de nou sense revisar. REVIEW conserva reconsulta manual. Errors temporals permeten tornar a consultar sense considerar fracassat el cobrament; una sessió caducada s'explica.
6. El polling es pausa en pestanya oculta; en tornar de l'historial del navegador es consulta una altra vegada sense cap POST. Es manté el resultat dins la mateixa pantalla.
7. Es conserva sense canvis funcionals la confirmació aprovada al document DEC-UC014-PAY-RETORN-CONFIRMAT-UX-2026-11-12-01. Només canvia l'espera del retorn CURS; els controladors grup, PACK i receptor i el nucli fiscal no canvien. La compatibilitat històrica groupview preserva la presentació anterior.

## Traçabilitat i límits

- Implementació: web/public/js1619773569/pay-course-return.js; web/public/respostaOkPagamentAutomatic.php i respostaKoPagamentAutomatic.php; CSS d'ambdues pantalles.
- Cobertura adaptada: web/tests/pay_course_return_frontend_test.cjs i web/tests/pay_course_return_browser_test.py.
- Prova local de l'algoritme amb Node/VM: estats, polling, límit, canvi automàtic, errors, sense segon POST. No és prova E2E de PAY-DEV.
- **Lliurament:** DOCUMENTAT i IMPLEMENTAT EN BRANCA. Proves del repositori completes, navegador real, hosting FTP, MySQL, Redsys i desplegament **pendents**. No es declara integrat a main ni operatiu a DEV.

## Sincronització de la còpia privada PAY (13/11/2026)

La confirmació d'UX integrada amb #1723 s'havia actualitzat només als fitxers canònics de `web/public/`; els corresponents `sif/private/checkout-release/` seguien amb el codi antic, que és el que executa `sif/public/pay-web.php` al `SIF_PAY_WEB_ROOT`. Per indicació expressa de la responsable, es copien els mateixos bytes dels dos PHP, el JS i els dos CSS a la còpia privada i s'actualitzen només els cinc hashes afectats al manifest. S'afegeix un test de paritat binària/hashes a la suite del retorn CURS.

**Evidència, fitxers exactes, advertiment de manifest global desfasat i procediment de publicació:** [PAY-DEV-UC014-CHECKOUT-PRIVAT-RETORN-2026-11-13](../../documentacio/07-operacio-i-desplegaments/PAY-DEV-UC014-CHECKOUT-PRIVAT-RETORN-2026-11-13.md).

Aquesta correcció no canvia el comportament econòmic ni la política acordada, no s'ha desplegat a Comvive i no certifica la integritat de tots els fitxers històrics del checkout privat.
