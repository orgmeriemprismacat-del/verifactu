# DEC-WEB-CONTACTE-AJAX-POST-2026-11-02-01 — AJAX POST i modals de /contacte

> **02/01/2027 — SUPERADA PARCIALMENT PER [DEC-WEB-PUBLIC-PROD-2027-01-02-01](DEC-WEB-PUBLIC-PROD-2027-01-02-01.md)** la limitació anterior a DEV/PRE, només en el perímetre WEB públic exprés de la nova decisió. Conservar les validacions de negoci/dades, els límits PAY/SIF i els estats de desplegament independents.

**Data:** 2026-11-02  
**Estat:** ACORDADA expressament per la responsable.  
**Origen de la decisió:** «jo feia que quan acabes es mostres un modal […] jo feia una peticio ajax i un get. es pot fer igual amb un post i ja esta».  
**Abast:** exclusivament `https://web-dev.prisma.cat/contacte` i el seu formulari; no modifica altres pàgines, PAY/SIF, la base de dades o serveis SMTP.

## Context i regla funcional

El contingut visual de `/contacte` es va restaurar a #1452, però l'ús de `POST/Redirect/GET` afegia una navegació i feia visible el modal només després de recarregar la pàgina. El comportament original de PrisMa mostrava el modal sense navegació després d'una sol·licitud AJAX.

**Regla aprovada:**

- L'enviament des de navegador amb JavaScript utilitza `fetch` amb **POST** `application/x-www-form-urlencoded` a `/contacte`, `credentials: same-origin`, `X-Requested-With: XMLHttpRequest` i `Accept: application/json`.
- El mateix controlador, sota negociació explícita, retorna JSON mínim `{ok, code, message, csrf_token?}` i estats HTTP correctes; mai retorna dades personals ni redirecciona en aquest cas.
- Un èxit obre el **modal original** `#modalSuccess`. Els errors obren `#modalErrors`, sense esborrar els camps ni modificar l'URL. El text s'insereix amb `textContent`, sense interpretar HTML.
- El botó queda temporalment desactivat durant la petició i es reactiva en acabar; s'eviten dos POST per doble clic.
- En completar correctament un AJAX POST, el servidor gira el CSRF i retorna un nou token per al formulari que continua obert. La limitació de 30 segons i totes les comprovacions de seguretat continuen igual. En fallada posterior al consum de token, el servidor pot lliurar-ne un de nou sense eliminar el límit temporal.
- Si el navegador no té JavaScript, es conserva l'enviament tradicional **POST → 303 → GET** amb el missatge de la sessió, com a alternativa accessible.
- El **GET és només de visualització**; l'antic `ajax/enviarConsulta.php?apartats=...` amb dades personals en query string no es reactiva.

## Límits obligatoris

Es conserven `SIF_ENV=development`, host exacte, `WEB_CONTACT_READ_ONLY_ENABLED`, `WEB_CONTACT_FORM_ENABLED`, `WEB_DEV_SMTP_MODE`, la comprovació estricta d'`Origin` i `Sec-Fetch-Site`, CSRF, honeypot, validació PHP, `Referrer-Policy: same-origin`, cookies `SameSite=Strict`, la CSP i la política de Font Awesome acordada.

`WEB_DEV_SMTP_MODE=mock` **no envia cap correu**: el modal informa que ha estat una validació de prova. Els modes `sink` i `redirect` necessiten un transport de proves autoritzat i no queden activats per aquesta decisió. No es modifica cap credencial ni el desplegament de PRE/PROD.

## Traçabilitat i evidències

- PHP: `web/app/inc/PublicContactPage.php` — discriminació AJAX, resposta JSON, codi HTTP i rotació CSRF; fallback PRG.
- JS: `web/public/js1619773569/contacte-form.js` — fetch POST, modals, validacions, doble clic i gestió d'errors.
- Proves: `web/tests/public_contact_ajax_post_no_db.cjs` (8 escenaris PHP sense BD/SMTP), `web/tests/public_contact_ajax_dom_no_db.cjs` (simulació del navegador amb fetch/mock), `web/tests/public_contact_page_test.php` i comprovació estàtica `public_contact_recovery_static_no_db.cjs`.
- Base documental: `documentacio/05-proves-i-evidencies/WEB-CONTACTE-PARITAT-ORIGINAL-2026-11-02.md`; correcció d'origen anterior: #1454.

**Estat de lliurament:** DOCUMENTAT i IMPLEMENTAT a branca; el JS ha passat simulació V8 de modal, CSRF, gestió d'errors, no navegació i doble enviament; les proves PHP nadiues, HTTP/Apache, MySQL, SMTP, navegadors desktop/mòbil i FTP queden pendents de verificació. No confondre un merge a `main` amb desplegament.

## Actualització del transport (03/11/2026)

**SUPERADA PARCIALMENT PER [DEC-WEB-CONTACTE-MAIL-NATIU-2026-11-03-02](DEC-WEB-CONTACTE-MAIL-NATIU-2026-11-03-02.md)** exclusivament la referència a sink/SMTP al formulari de Contacte. La ruta POST/CSRF, modals, política de seguretat i modes mock/redirect de proves es conserven; el transport concret de Contacte torna a ser `Mail.php` i `mb_send_mail()`.

## Alternatives

Descartat continuar enviant dades per GET (exposició a URL, historial i registres). Descartat fer un segon GET després del POST només per mostrar el modal. Descartat eliminar el PRG de navegadors sense JavaScript, perquè preserva la compatibilitat sense reactivar l'endpoint antic.
