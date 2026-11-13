# PAY-DEV · UC-014: sincronitzar el retorn CURS al checkout privat (13/11/2026)

## Incidència i causa verificada

La UX de retorn CURS «Estem confirmant el teu pagament» s'havia integrat a `web/public/` a la PR #1723, però les còpies versionades de `sif/private/checkout-release/` seguien antigues. El router `sif/public/pay-web.php` executa les plantilles de la ruta privada indicada a `SIF_PAY_WEB_ROOT`. La captura de PAY-DEV continuava mostrant «Pagament en processament». La responsable confirma que WEB-DEV ja està actualitzat.

**No era un error de l'estat SIF, ni cal repetir el pagament:** el PHP privat carregava la plantilla i el JavaScript antics.

## Correcció de codi i procedència

Es copien **exactament els mateixos bytes**, sense reimplementar la lògica, dels fonts canònics a la còpia privada:

| Font canònic WEB | Destinació versionada PAY privada |
| --- | --- |
| `web/public/respostaOkPagamentAutomatic.php` | `sif/private/checkout-release/respostaOkPagamentAutomatic.php` |
| `web/public/respostaKoPagamentAutomatic.php` | `sif/private/checkout-release/respostaKoPagamentAutomatic.php` |
| `web/public/js1619773569/pay-course-return.js` | `sif/private/checkout-release/js1619773569/pay-course-return.js` |
| `web/public/css1619773569/mostrarRespostaOkPagamentAutomatic.min.css` | `sif/private/checkout-release/css1619773569/mostrarRespostaOkPagamentAutomatic.min.css` |
| `web/public/css1619773569/mostrarRespostaKoPagamentAutomatic.min.css` | `sif/private/checkout-release/css1619773569/mostrarRespostaKoPagamentAutomatic.min.css` |

Els cinc hashes s'actualitzen també a `sif/private/checkout-release/release-manifest.json`, sense canviar les altres 942 entrades. El test `web/tests/pay_course_return_frontend_test.cjs` comprova paritat binària i hashes per aquests cinc recursos; així la propera modificació de WEB sense copiar a PAY fallarà el test.

**Important:** la manifestació privada global era anterior i es van observar hashes antics fins i tot en fitxers no modificats en aquesta incidència (p. ex. `inc/PayCourseReturnContext.php`). Aquesta PR **no certifica** l'ajust de les 947 entrades ni l'estat de GO de tota la release. Cal regenerar/validar el paquet complet amb el builder canònic abans de considerar aquest `release-manifest.json` una garantia d'integritat general.

## Publicació física pendent

La carpeta GitHub `sif/private/checkout-release/` és una **còpia versionada**, no implica que els fitxers hagin estat transferits a Comvive. El runtime esperat al servidor PAY-DEV és `htdocs/private/checkout-release/` sota l'arrel de PAY, configurat per `SIF_PAY_WEB_ROOT`. No fer servir `htdocs/public/` per als PHP/JS privats.

Quan l'operador actualitzi PAY-DEV, comprovar:
1. A la mateixa sessió de retorn, el títol inicial és «Estem confirmant el teu pagament» i el PHP carrega `pay-course-return.js?ver=2`.
2. El JavaScript privat conté `STOP_MS = 120000` i únicament consulta per GET l'endpoint d'estat PAY. El cobrament no es repeteix.
3. Quan el servei retorna `CONFIRMED`, apareix «El pagament s’ha registrat correctament»; `REVIEW/REJECTED/CANCELLED` romanen diferenciats.
4. Si es manté la pantalla antiga, verificar el valor **real** de `SIF_PAY_WEB_ROOT` i OPcache (no exposar secrets ni dades de sessió). WEB-DEV actualitzat per si sol no resol PAY.
5. No pujar una còpia completa ni substituir de manera indiscriminada la configuració del hosting, `.htaccess`, creds, cues o factures.

**Estat:** correcció selectiva en codi, sense FTP, HTTP live, MySQL, Redsys o AEAT executats per aquest document.
