# DEC-WEB-PAY-URL-HASH-REUTILITZABLE-2026-11-04-02

**Data:** 04/11/2026. **Responsable:** decisió expressa a la conversa WEB-DEV PACK. **Estat:** ACORDADA; implementada en branques, sense desplegament ni prova HTTP.

## Objectiu funcional
L'enllaç de pagament ha de continuar incorporant un **HASH reutilitzable i copiable**, com altres canals, perquè es pugui reprendre el pagament sense crear una segona matrícula.

## Distingir dues capacitats
- **Confirmació de la inscripció PACK:** `/packs/confirmacio/#v2.<token>`, sense token en la ruta HTTP; `PackConfirmationToken` té TTL de **24 hores**. No és un enllaç de pagament permanent.
- **Pagament posterior:** `/pagaments/#<payment-token>` (generat i inclòs en el correu), vinculat al mateix IDPAG. És el que ha de conservar-se per tornar a pagar després de la inscripció. El format legacy actual és indefinit **mentre estigui acceptat**, però es pot restringir en un futur cutover. El format gp2 habilitable té màxim 30 dies: aleshores caldrà reemissió autenticada per continuar el mateix IDPAG. No prometre accés literalment il·limitat ni donar permís de càrrec pel fet de posseir un token.

## Implementació de transport
- El JS d'alta PACK de la PR #1557 torna a fer `window.location.replace('/packs/confirmacio/#v2...')`, com CURS/TALLER.
- Per a `/packs/confirmacio/#v2...`, el PHP del PAY manté el seu guard d'origen, cookie HttpOnly i 303. En lloc de navegar fent el POST, l'HTML fa `fetch()` de mateix origen i espera la resposta per AJAX. El fragment es conserva copiable en la barra mentre sigui vigent.
- Per a `/pagaments/#...`, `pay-browser-privacy.js` fa el mateix intercanvi amb `fetch()` de mateix origen. Recull de la resposta 303 l'únic selector `?view=<opaque>`, fa `history.replaceState` amb `?view=<opaque>#<token>` i conserva el HASH. El consumidor AJAX no llegeix fins que s'ha creat la cookie vinculada al nou selector.
- Les cookies segueixen sent Secure, HttpOnly i SameSite=Strict. El token no s'envia a GET, logs del servidor, query ni referer. No s'alteren les claus, el desxifrat, l'autorització bancària ni el SIF.
- La reobertura de l'enllaç de `/pagaments/#...` en un altre dispositiu inicia un nou intercanvi de cookie sense alta acadèmica, sense reservar IDPAG i sense iniciar cobrament fins a confirmació fiscal/operativa. Un token caducat o invàlid no pot reutilitzar una cookie antiga per saltar el gate d'accés.

## Acceptació pendent
1. Proves natives JS + navegador real amb `#` present després de l'intercanvi; copiat i obert en navegador privat, en una altra pestanya i després de netejar cookies.
2. Verificar que el selector nou `view` coincideix amb la cookie, i que el fragment no apareix al Request URL de GET ni als logs.
3. Provar 400, 403, 500/503, token modificat, GET sense hash i token gp2 caducat; sense reenvair matrícula ni pagament.
4. Confirmar `SIF_PAY_WEB_ROOT`, recursos i scripts al runtime privat del PAY-DEV. L'error `El servei de pagament no està disponible temporalment` és un bloqueig d'entorn independent (#1564).
5. Revisar CSP/no-referrer i l'absència de tercers scripts/no analytics al PAY. Un bearer visible al fragment segueix essent secret: no compartir captures, incloure'l en formularis o publicar-lo a webs externes.
6. Quan s'activi gp2 de 30 dies, implementar una renovació segura vinculada a IDPAG i a la identitat abans d'expirar, sense incrementar el nombre d'inscripcions.

**No alterar**: dades `inscripcions`, UC107, numèrics IDPAG, factura, Redsys, AEAT, SMTP. Cap prova HTTP/FTP/QA del hosting autoritzada per aquesta PR.
