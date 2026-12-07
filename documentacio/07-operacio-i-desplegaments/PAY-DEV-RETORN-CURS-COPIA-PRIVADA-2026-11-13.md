# PAY-DEV · retorn CURS: corregir el checkout privat desfasat (13/11/2026)

**Abast:** UC-014, només pantalla de retorn de cobrament CURS. Continuació tècnica de [DEC-UC014-PAY-RETORN-CONFIRMAT-UX-2026-11-12-01](../../00-control/01-governanca/DEC-UC014-PAY-RETORN-CONFIRMAT-UX-2026-11-12-01.md). No és cap nova decisió fiscal, monetària o sobre enviament de correus.

## Causa observada

L'actualització de text i vista s'havia fet a `web/public/`, però les **còpies versionades** de `sif/private/checkout-release/` no s'havien actualitzat. En concret, `sif/private/checkout-release/js1619773569/pay-course-return.js` encara mostrava literalment «Cobrament d’aquest intent confirmat»; l'entrada PHP encara feia referència a `pay-course-return.js?ver=1`. Una publicació només dels paths de `web/public/` deixa PAY-DEV amb els fitxers PHP/JS antics si `SIF_PAY_WEB_ROOT` continua apuntant al checkout privat del servidor.

`sif/public/pay-web.php` llegeix la ruta `SIF_PAY_WEB_ROOT` i executa els fitxers de retorn des d'allà, no des del directori WEB. `pay-course-return.js` també se serveix a través del router PAY. El CSS al document de retorn s'enllaça a `PrismaPayUrls::webBase()` (en DEV, `web-dev.prisma.cat`), però igualment conservem les còpies CSS privades com a rèplica versionada per coherència del paquet.

## Fitxers sincronitzats byte a byte amb el codi canònic

| Origen canònic | Destí versionat (checkout privat) |
| --- | --- |
| `web/public/respostaOkPagamentAutomatic.php` | `sif/private/checkout-release/respostaOkPagamentAutomatic.php` |
| `web/public/respostaKoPagamentAutomatic.php` | `sif/private/checkout-release/respostaKoPagamentAutomatic.php` |
| `web/public/js1619773569/pay-course-return.js` | `sif/private/checkout-release/js1619773569/pay-course-return.js` |
| `web/public/css1619773569/mostrarRespostaOkPagamentAutomatic.min.css` | `sif/private/checkout-release/css1619773569/mostrarRespostaOkPagamentAutomatic.min.css` |
| `web/public/css1619773569/mostrarRespostaKoPagamentAutomatic.min.css` | `sif/private/checkout-release/css1619773569/mostrarRespostaKoPagamentAutomatic.min.css` |

Els cinc `sha256` corresponents de `sif/private/checkout-release/release-manifest.json` s'han refrescat per reflectir els bytes actuals d'aquestes cinc entrades. **La resta de les 942 entrades del manifest històric no s'han verificat ni reconstruït**: aquest ajust parcial no el converteix en una certificació integral de la release.

La prova de regressió és `node sif/tests/pay-course-return-private-mirror-no-db.cjs`. Compara els bytes de cada parella, cinc hashes al manifest i el contracte de confirmació. No consulta DB, Redsys, SMTP ni AEAT. La igualtat de blobs GitHub dels cinc parells s'ha comprovat en preparar la PR; no afirmar que s'ha executat la prova Node ni fet E2E sense evidència posterior.

## Publicació FTP controlada

**PAY-DEV (arrel `/furanet/sites/pay-dev.prisma.cat/web/htdocs/`):**

- `sif/private/checkout-release/respostaOkPagamentAutomatic.php` → `htdocs/private/checkout-release/respostaOkPagamentAutomatic.php`
- `sif/private/checkout-release/respostaKoPagamentAutomatic.php` → `htdocs/private/checkout-release/respostaKoPagamentAutomatic.php`
- `sif/private/checkout-release/js1619773569/pay-course-return.js` → `htdocs/private/checkout-release/js1619773569/pay-course-return.js`

**WEB-DEV:** els fitxers CSS d'origen `web/public/css1619773569/mostrarResposta*PagamentAutomatic.min.css` han d'estar a `htdocs/public/css1619773569/` del servidor **WEB**, perquè les pàgines PAY els carreguen del domini WEB. Si ja s'han publicat des de WEB, cal comprovar que els bytes actuals són els que s'han revisat; no tornar a carregar-los de PAY com a via de solucionar l'estil.

Actualitzar `release-manifest.json` del checkout privat només si s'utilitza com a inventari manual d'aquests cinc fitxers; no substituir un manifest de desplegament de tot el SIF ni reclamar que 947/947 entrades són vàlides. **No modificar** `SIF_PAY_WEB_ROOT`, configuracions secrets, `public/.htaccess`, cues, BD, workers o flags.

## Comprovacions funcionals després de FTP

1. En la mateixa sessió de pagament, obrir `/respostaOkPagamentAutomatic.php?view=...`, que ha de començar amb «Estem confirmant el teu pagament», mai amb l'antic text tècnic.
2. Inspeccionar `https://pay-dev.prisma.cat/js1619773569/pay-course-return.js?ver=2`: ha de contenir `El pagament s’ha registrat correctament` i no `Cobrament d’aquest intent confirmat`. Fer també una recàrrega sense memòria cau.
3. Amb confirmació real `CONFIRMED` del SIF, verificar icona d'èxit i text clar; quan és `PENDING`/`PROCESSING`, ha de consultar sense nova operació monetària.
4. Amb `REVIEW`, sessió caducada o resposta 503, **no** s'ha d'afirmar cobrament fet. La visualització no confirma ni el PDF ni l'SMTP.
5. Si continua apareixent la versió antiga, revisar el valor efectiu de `SIF_PAY_WEB_ROOT`, la ruta real resolta per `pay-web.php` i els bytes desplegats; no iniciar una segona prova de pagament abans de conciliar la primera.

**Estat:** codi i documentació preparats en GitHub. El merge no fa FTP i, sense lectura de l'hosting, la publicació efectiva i la prova de navegador continuen pendents.
