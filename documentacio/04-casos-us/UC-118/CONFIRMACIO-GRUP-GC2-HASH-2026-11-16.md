# UC-118 · Confirmació acadèmica GRUP amb hash al path

Data: 2026-11-16. Canvi de codi en branca; no certifica el desplegament DEV/PRE/PROD ni proves HTTP/MySQL.

## Problema i solució
- Abans, el navegador feia un POST amb el bearer CBC V1 i acabava a `/descompte-curs-grup/confirmacio/?view=<selector>`, una pàgina acadèmica mínima aliena al disseny habitual.
- Les noves inscripcions generen un bearer acadèmic `gc2.<64 caràcters hexadecimals>`, amb HMAC-SHA256 derivat de la clau existent, separació de domini i nonce de 32 bytes preparat **abans** de reservar IDPAG.
- El POST de confirmació fa un 303 a `/descompte-curs-grup/confirmacio/gc2.HASH`. En aquest GET es crea una cookie `HttpOnly; Secure; SameSite=Strict` amb path restringit al lector AJAX; la pàgina només exposa un selector efímer al DOM, no el bearer.
- La confirmació es pot tornar a obrir des del path original amb el mateix hash. El selector intern `?view=...` només apareix a l'AJAX, no a l'adreça visible.
- La pàgina recupera capçalera, logotip, full d'estil de confirmació i peu de PrisMa, amb contingut injectat com a `textContent`, mai amb HTML cru.
- Es conserva la ruta antiga `descompte-amic/confirmacio` sense reactivar-la.

## Invariants acadèmics, fiscals i de pagament
- `group_enrollment_attempts.RETURN_TOKEN` és la font de veritat; el lector compara **bytes exactes** i comprova responsable `respGrups`, tots els germans `inscripcions` i estats actius. No desencripta V1 ni concedeix accés per IDPAG sol.
- L'enllaç acadèmic **no** és un rebut de pagament, una factura, ni permet obrir un checkout. Les dades de preus/descomptes i l'enllaç de pagament continuen al correu original del responsable; no s'infereix un estat fiscal.
- La invitació PAY es manté independent: `gp2` quan la política ho activa i CBC V1 com a fallback preexistent. Mai no s'utilitza `gc2` a `/pagaments/`.
- No canvien les transaccions d'alta, la reserva única d'IDPAG, l'idempotència per `REQUEST_KEY`, els reintents, els correus ni les cues SIF/AEAT.
- Els registres antics amb token CBC V1 es poden continuar llegint i els `?view` de sessions en curs continuen sent compatibles. Un reenviament idempotent retorna el token guardat; no se'n genera un de nou.

## Desplegament conjunt (WEB / PAY)
1. Publicar **conjuntament** el codi de `web/app/inc/Uc118GroupConfirmationTokenV2.php`, `web/app/DescompteGrup.php`, `web/app/inc/GroupEnrollmentConfirmation.php`, les dues pàgines, el JavaScript i la versió de l'asset. Evitar publicar primer l'emissor sense el lector i el JavaScript, perquè el checkout acadèmic quedaria interromput.
2. La ruta PAY `descompte-curs-grup/confirmacio` i el lector AJAX ja consten a `sif/config/pay-web-routes.php`; no cal modificar routing.
3. Proves locals recomanades:
   - `php web/tests/uc118_group_confirmation_v2_pure.php`
   - `php -n web/tests/uc087_group_confirmation_read_no_db.php`
   - `node web/tests/uc087_group_confirmation_browser_pure.cjs`
   - `node web/tests/uc118_group_confirmation_hash_contract_test.cjs`
   - `php web/tests/uc118_group_legacy_confirmation_encoder_pure.php`
4. Proves HTTP DEV pendents: alta nova de 3 participants, URL final `/confirmacio/gc2.HASH` sense `?view`, recàrrega, dues pestanyes, comprovació del correu i del pagament amb codi (independents), llegenda acadèmica, CBC/selector antic i negativa de token manipulat. Contrastar una sola fila `group_enrollment_attempts`, un sol IDPAG i cap factura nova en recarregar.

## Limitacions verificables
Cap prova local de fonts pot substituir la prova real amb MySQL8, navegador, servidor Apache, DEV i transports SMTP. No s'han alterat taules, cues ni dades de prova en aquest canvi.
