# Integració WEB/PAY · PACK, HASH original i correus — 05/11/2026

**Objectiu:** integrar coherentment els canvis preparats a les PR #1557, #1563, #1564 i #1566 en una única branca candidata, a partir de `main@90f8f4ecb5b61dd425a83ca3ec3144ca64864fb1`. **No implica cap merge automàtic, cap canvi a MySQL ni publicació FTP.**

## Contracte funcional obligatori
- Alta PACK des de WEB: evitar `ReferenceError: codiPostal is not defined`, AJAX/handlers duplicats i reintents després d'un resultat incert. No generar una segona matrícula/IDPAG.
- Redirecció de confirmació: `https://pay-dev.prisma.cat/packs/confirmacio/HASH` **sense `#`**, segons `original/web/js1619773569/mostrarInscripcioPack.min.js`. Token v2 associat a `ID_INSC`, verificat per `PackConfirmationToken::decode`, vigència actual de 24 h.
- Correu de pagament: `https://pay-dev.prisma.cat/pagaments/HASH` **sense `#`**, segons `original/web/ajax/enviarInscripcioPack.php`. Token identificador d'`IDPAG`; ha de permetre tornar a l'operació original sense fer una altra alta. El format V1 Base64 pot incloure `+`, `/`, `=`; el nou gp2, si s'activa, té límit temporal.
- PAY: el gateway deixa la URL de HASH visible i associa una cookie privada HttpOnly a un selector opac `view` per al lector AJAX. No passar el token a `?keyEncr=`. El token valida accés però no acredita cap pagament ni autoritza automàticament un càrrec.
- Correus WEB (CURS, USOC, PACK, TALLER, BESCANVIA): canviar les adreces `inscripcions@prisma.cat` → `inscripcions@formacio.prisma.cat` i `resguard.secretaria@prisma.cat` → `resguard.secretaria@formacio.prisma.cat`. **Conservar exactament** `autentificacioInscripcioCopiaInscripcions`, `$usernameInsc` i `$passwordInsc` del missatge curt. `WEB_DEV_SMTP_MODE=redirect` envia al destinatari de proves i afegeix `[DEV · ...]` a l'assumpte; verificar permisos SMTP d'alias abans del GO.
- PAY operatiu: `SIF_PAY_WEB_ROOT` ha d'apuntar al checkout privat real i els fitxers han d'existir fora de `public`. Els marcadors de log segurs diferencien root/fitxer/excepció, però no solucionen per si sols un release incomplet.

## Proves de codi i regressió
Proves independents del servidor (executar quan hi hagi runtime Node/PHP a una màquina de QA, sense credencials de producció):
```bash
node web/tests/uc015_pack_submit_retry_guard_no_db.cjs
node web/tests/uc015_pack_enrollment_writer_contract.cjs
node web/tests/web_enrollment_mail_formacio_no_db.cjs
node sif/tests/run-pay-private-checkout-diagnostics-static.cjs
php sif/tests/run-pay-original-hash-routes-no-db.php
php sif/tests/run-pay-domain-tests.php
php -l web/public/ajax/enviarInscripcioPack.php
php -l web/public/pagina_confirmacio_grup_automatic.php
php -l web/public/pagina_pagament_grup_automatic.php
php -l sif/src/Http/PayBrowserPrivacy.php
php -l sif/public/pay-web.php
```
No confondre la verificació estàtica efectuada amb aquests tests natius/HTTP: encara no hi ha evidència de totes les execucions reals.

## Evidències WEB-DEV existents
El primer PACK comunicat té `IDPAG=2000001`, files `ID=125216` IA novembre 2026 per 90,00 € i `ID=125217` TSA desembre 2026 per 70,00 €, cadascuna amb `PAGAMENT=0.00`. Dos rebuts `uc107_enrollment_receipt` en `COMMITTED`, `ID_INSC` respectivament 125216 i 125217. La traçabilitat econòmica `PACK_BASE/PACK_DISCOUNT/PACK_TOTAL` continua a `OBSERVACIONS` per al lector SIF; no modificar aquest contracte mentre el consumidor hi depengui. **No repetir la inscripció** per provar la redirecció.

## Ordre de desplegament i GO/NO-GO
1. Revisar la PR consolidada contra `main`; resoldre/revisar els tests, permisos `send-as`, bundles i manifest de release. Si `main` avança, comprovar divergències abans de fusionar. No tornar a fusionar les quatre PR components per separat.
2. Preparar un paquet PAY-DEV coherent amb `sif/scripts/build-pay-dev-overlay.cjs` i el manifest actual; comprovar `SIF_PAY_WEB_ROOT`, `pagina_confirmacio_grup_automatic.php`, `pagina_pagament_grup_automatic.php`, classes/JS/gateway i permís de lectura, sense publicar secrets. El diagnòstic root/fitxer del gateway ajuda a orientar el 503.
3. Desplegar a DEV els fitxers PAY/WEB de la mateixa revisió de codi i invalidar caché JS. Verificar al navegador que `mostrarInscripcioPack.min.js` ja duu `safe-retry-20261105-path`, no `issuer-feedback-20261103`.
4. Reobrir **l'enllaç de pagament original** `/pagaments/HASH` enviat a la bústia de proves i confirmar que resol `IDPAG=2000001`, 160,00 € pendent, sense crear inscripcions, resguard o càrrec nous. El token V1 Base64 amb slash ha de conservar-se complet després de les regles Apache; no convertir `/` a `%2F` a cegues.
5. Amb dades sintètiques i autorització separada, provar un PACK nou end-to-end: 1 sol POST, 2 matrícules, 1 IDPAG, 2 rebuts COMMITTED, total exacte i instantània de descompte, confirmació `/packs/confirmacio/HASH` i correu `/pagaments/HASH`. Capturar pantalla i HAR **sense tokens ni PII**; comprovar duplicats, recuperació RID i cancel·lació de reintents insegurs.
6. Només després validar Redsys en sandbox, callback, DS_ORDER idempotent i factura/assignacions SIF; la matrícula no acredita cobrament. A DEV, SMTP només a la bústia de proves. El reenviament de correu s'ha de fer en flux controlat sense crear cap nova matrícula.

## Riscos i limitacions
- El HASH com a sufix de path és una credencial de consulta que pot quedar en access logs, historial i proxies; `no-referrer`, `no-store`, `noindex`, HTTPS i política de custòdia d'access logs obligatòries. No copiar-lo en issues, captures o logs d'aplicació.
- La URL de confirmació v2 té TTL de 24 hores; el link de pagament és separat. Si el sistema migra de V1 a gp2, cal política de renovació del token per recuperar deutes pendents després de 30 dies.
- Cap PR modifica l'import 160 € ni els registres del PACK existent. **Pendent:** proves natiu PHP, HTTP/FTP, SMTP real de prova, integració MySQL8, Redsys i SIF. Fins llavors l'estat és candidat a revisió, NO-GO de desplegament a producció.
