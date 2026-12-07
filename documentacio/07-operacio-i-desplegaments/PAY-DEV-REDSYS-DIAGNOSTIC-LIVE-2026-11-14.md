# Redsys DEV: prova excepcional amb passarel·la real sense regressions del checkout

Data: 14/11/2026. Revisió del merge `e50b5dfc` respecte al checkout OTP integrat per PR #1768.

## Decisió i prioritat
- **Preservar la implementació existent del pagament**: curs/fraccionament, verificació OTP amb correu sota demanda, contacte alternatiu, dades fiscals revisades, cues/worker, callbacks i idempotència; conservar també la neteja de cookies de PAY que evita HTTP 431.
- **No convertir el TEST global en LIVE**: el commit de revisió havia modificat només la còpia privada `CourseRedsysGatewayGuard::TEST_URL` perquè fos `sis.redsys.es`, mentre que el font original de WEB encara feia servir `sis-t.redsys.es:25443`. Això generava divergència de codi i permetia pagaments reals per defecte.
- **No ometre `assertTrusted`**: la branca recent tenia un `if` en el PAY privat que saltava els controls de host/URL quan `SIF_REDSYS_DIAGNOSTIC_LIVE=1`. L'opció LIVE és temporal, només per CURS en DEV i amb comprovacions explícites.
- L'HTML independent `redsys_sandbox_prova_independent.html` continua allowlisted al PAY-DEV, sense cap canvi en aquest commit. El logo de factura nou també es conserva.

## Comportament resultant

| Context | Flag `SIF_REDSYS_DIAGNOSTIC_LIVE` | Passarel·la per CURS | CSP |
| --- | --- | --- | --- |
| development | absent/0 | `https://sis-t.redsys.es:25443/sis/realizarPago` | només sandbox |
| development | 1 | `https://sis.redsys.es/sis/realizarPago` | només live |
| test / preproduction | qualsevol | sandbox | només sandbox |
| production | qualsevol | live | només live |

La funció habitual `CourseRedsysGatewayGuard::expected()` conserva sempre el sandbox per DEV/TEST/PRE. **Només** `forCourseCheckout()` pot optar a la destinació LIVE en DEV, amb aquestes comprovacions:

1. `SIF_ENV=development` i `SIF_REDSYS_DIAGNOSTIC_LIVE=1`, configurats *fora de Git*.
2. `SIF_REDSYS_EXPECTED_GATEWAY_HOST=sis.redsys.es` exactament.
3. `REDSYS_GATEWAY_URL` i `SIF_REDSYS_PAYMENT_URL`, **si estan configurades**, han de ser exactament l'URL de producció.
4. Si falta o no coincideix qualsevol precondició, retorna error i **no inicia la passarel·la**.
5. L'usuari de Secretaria ha de comprovar independentment l'alta de comerciant/terminal i **l'ús de credencials reals**, el callback i que no hi ha ordres o cobraments pendents de reconciliar.

**AVÍS: quan s'activa el flag LIVE en PAY-DEV, Redsys pot efectuar CÀRRECS REALS.** No utilitzar dades ni targetes de prova assumint que la passarel·la és sandbox. L'opció no activa Redsys per si sola: continuen vigents els flags de cutover, el control fiscal, el checkout OTP si està activat i la política d'autenticació del SIF.

## Abast del canvi al codi
- Font canònic `web/app/inc/CourseRedsysGatewayGuard.php`, mirall `sif/private/checkout-release/inc/CourseRedsysGatewayGuard.php`.
- `web/public/pagina_efectuar_pagament_automatic.php` i el mirall privat `sif/private/checkout-release/pagina_efectuar_pagament_automatic.php`.
- `sif/src/Http/PayBrowserPrivacy.php` (CSP). **Es preserva el codi de neteja de cookies**.
- `sif/private/checkout-release/release-manifest.json` (hashes regenerats dels miralls), **sense migracions SQL ni canvis en workers/callbacks/OTP**.
- Test pur sense DB `sif/tests/run-uc1764-redsys-gateway-precedence-no-db.php`.

## Proves obligatòries abans d'activar l'excepció LIVE en DEV
1. `php -l` de les classes i pàgines modificades i executar el test pur de passarel·la/CSP.
2. Amb flag OFF, CURS DEV va al sandbox i la CSP només permet sandbox.
3. Amb flag ON, el host esperat o URL configurada discordants **bloquegen** l'obertura del TPV (sense crear càrrec); amb configuració compatible la destinació és live i la CSP ho permet.
4. TEST/PRE continuen sandbox; PROD continua live.
5. Curs fraccionat, OTP, centre pagador, confirmació fiscal i `DS_ORDER` no canvien ni reemeten factures.
6. Confirmar estats abans de repetir pagaments, especialment si el Redsys anterior retorna error o fa timeout.

Un commit GitHub i un `php -l` no acrediten que això s'hagi desplegat per FTP ni provat contra un TPV real. El flag queda **OFF per defecte**.
