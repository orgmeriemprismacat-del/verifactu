# UC-020b · Retorn del formulari WEB quan la matrícula és provisional

**Data:** 17/10/2026 · **PR #973:** DRAFT, no integrat. **Main JS de referència:** blob `feb655868026c16d1d29bd3666fc05ff3e924fd9`.

## Correcció funcional

El Javascript canònic de WEB `mostrarInscripcions.min.js` esperava exclusivament un `uc107v2...` a la resposta de `enviarInscripcio.php`: una resposta JSON de matrícula pendent hauria acabat al modal d'error o, amb una validació més permissiva, podria provocar un upload llegat o una redirecció PAY. Ara el handler de resposta d'aquesta pàgina interpreta primer l'objecte JSON provisional **abans** del token de confirmació.

Per acceptar-lo exigeix `ok===true`, `status in {PENDING_SIF,SIF_OPERATION_STAGED}`, identificador d'inscripció enter positiu, `paymentEnabled===false`, `placeReserved===false`, `sifCaseCreated===false`, `notificationSent===false`. Quan és un estat vàlid:

- tanca els modals de càrrega/duplicats,
- mostra el modal de sol·licitud pendent amb `.text` (sense HTML interpretat, causa personal o URL),
- indica expressament que no hi ha plaça, factura o pagament, i que Secretaria farà la comprovació de documentació per canal privat,
- fa `return` **abans d'enviar cap arxiu al legacy `enviarImatgeCarnetInscripcio.php`**, d'emetre credencial de pagament o de fer `window.location.replace` a PAY.

Una resposta JSON inesperada es considera no verificada i es mostra un error genèric, sense intentar cap checkout. Els `uc107v2...` ordinaris continuen exactament al codi que ja hi havia a `main`. Aquest lot no toca els controladors d'altres UC ni aprova formats fiscals.

## Evidència i límits

`web/js1619773569/mostrarInscripcions.min.js` de branca SHA `ffd2c49eb62608b0c530be3a4227c9dbb2c60d31`; comprovació per eliminació d'un únic bloc mostra que el resultat és **byte a byte main**. Un nou `web/tests/uc020b_pending_ui_static.php` comprova els controls i l'ordre (blob `33a5c3a5efded9335e0b2d4b6866319a2017091c`). Comprovació estàtica feta directament sobre el text GitHub: `PENDING_SIF` abans de la pujada antiga, `window.location.replace` només dins de la via de confirmació UC107. **El runner PHP nou no s'ha executat al checkout complet; no s'atribueix PASS.**

**Pendent:** prova real de navegador/AJAX, escenaris amb modal present i formularis diversos, política de consentiment, la creació autoritzada de cas/grant a SIF i el payment fence global. Sense DDL, flag, SMTP, E2E o deploy. La UC completa continua PARCIAL.
