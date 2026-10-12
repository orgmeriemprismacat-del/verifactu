# UC-006 / UC-014 — No deixar passar un enllaç de curs revocat a WEB/PAY

**Data:** 2026-10-12. **PR:** #747 (DRAFT). **Estat:** Codi de prevenció preparat; NO-GO PRE/PROD, cap E2E acreditat.

## Problema verificat

El checkout de curs tenia un guard de revocació a SIF quan preparava una intenció Redsys, però la WEB podia mostrar el formulari d'un `IDPAG` antic i el servei de consulta d'estat podia respondre `PENDING` sense mirar si la intenció ja era `CANCELLED` o `REVIEW`. Aquest estat de pantalla no equival a un cobrament real i crea confusió després d'una baixa/canvi.

## Implementació en branca

1. `sif/public/api/redsys/payment-link/status.php`: endpoint **POST intern signat**, només rol `PAYMENT_CHANNEL`; rep `id_insc` i `idpag` enters positius. Comprova `payment_link_source_block` per l'origen CURS/USOC i retorna exclusivament `ok`, `blocked`, `id_insc`, `idpag`. No retorna saldo, factures, DNI, dades bancàries o un token de cobrament.
2. `web/SifPaymentLinkStatusClient.php`: crida HTTPS signada (HMAC), exigeix origen canònic `SIF_REDSYS_EXPECTED_PAY_HOST`, TLS verificat, codi HTTP 200, identitat exacta i `blocked` booleà. Resposta incompleta, 500, timeout, rol incorrecte, base de dades sense migració o flag inactiu al SIF: **no s'autoritza el checkout**.
3. `web/PagamentCursAutomatic.php`: quan el flag està actiu, consulta l'autorització del curs original **abans de mostrar/emetre el formulari**. Si el tall canònic SIF no està habilitat, bloqueja la via legacy en lloc de permetre un bypass.
4. `web/pagina_efectuar_pagament_automatic.php`: repeteix la consulta després de validar el POST i **abans** de crear una nova intenció Redsys o emetre HTML de pagament. El SIF ja torna a comprovar la revocació sota locks en la seva transacció de creació. El token HMAC vell de navegador no pot anul·lar aquest control.
5. `sif/src/Service/RedsysCoursePaymentStatusService.php`: `CANCELLED` sense notificació → `CANCELLED`; `CANCELLED` amb notificació → `REVIEW`; `REVIEW` preexistent o notificació en REVIEW → `REVIEW`; altres estats no pendents desconeguts sense notificació → `REVIEW`, no `PENDING`.
6. Tres noves proves d'integració escrites al test `RedsysCoursePaymentStatusServiceTest` i cinc tests purs de lectura amb PDO simulat a `RedsysCancelledCourseStatusReadOnlyTest`. **Cap execució d'aquestes vuit proves acreditada**.

## Garanties i límits

- Revocar un enllaç **no canvia el deute del curs original** ni escriu cap factura, `CHARGE`, devolució, compensació o rectificativa.
- Un pagament físic confirmat a Redsys després de revocar un intent no es descarta: callback signat → `REVIEW` i conciliació, sense crear automàticament un altre cobrament/factura.
- `blocked=false` és només una comprovació de l'enllaç, **no una autorització de facturació ni saldo**.
- El cobrament nou de deute que subsisteixi després d'una baixa segueix pendent de dissenyar una autorització fiscal nova; no reutilitzar l'`IDPAG` com a credencial, ni modificar la inscripció original.
- Les vies de grup amb canvi de pagador PARTICULARS→ESCOLA no estan cobertes: cal transacció conjunta i criteri fiscal sobre les factures anteriors.
- Només DEV/TEST amb `SIF_PAYMENT_LINK_REVOCATION_ENABLED=1` a WEB i SIF, després d'aplicar les migracions correctes. El flag no es pot desactivar després de bloquejar enllaços sense protegir el tall: això podria reobrir-los.
- Cal comprovar el retorn de Redsys i els callbacks amb dues sessions MySQL, i verificar que la càrrega de la WEB no crea un `DS_ORDER` si la consulta de revocació falla.

## Inventari i evidència pendent

El manifest `sif/config/pay-domain-deployment.json` conté el nou endpoint PAY i `SifPaymentLinkStatusClient.php` a WEB; `sif/config/pay-web-dependencies.json` inclou el nou client. `sif/config/sif.php` registra el path signat `payment_link_status_signed_path`. El build FTP i el seu inventari de hashes s'han de regenerar i verificar abans de carregar-lo.

**No s'ha executat** PHP lint sobre tots els bytes de GitHub, prova de client HTTPS, proves noves, MySQL 8, callback real, navegador, FTP ni desplegament. NO-GO PRE/PROD.

Fonts: decisió `DEC-UC006-BAIXA-DEUTE-ENLLAC-2026-10-12-01`, PR #747, issue #741, #702, PR #713 (confirmació dades de facturació), #719 (projecció WEB).
