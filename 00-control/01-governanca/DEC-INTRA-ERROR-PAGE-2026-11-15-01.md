# DEC-INTRA-ERROR-PAGE-2026-11-15-01 — Pantalla d'error de la Intranet DEV

**Data:** 15/11/2026 (Europe/Madrid). **Estat:** ACORDADA. **Aprovació:** petició expressa de la responsable en aquest xat: quan una pàgina de la intranet DEV retorni un error, no ha de quedar una pantalla negra amb una línia de text, sinó una pantalla d'error coherent amb PrisMa.

> **Aclariment explícit de la responsable (15/11/2026):** la pàgina d'error és de la **Intranet de gestió**, no del WEB públic ni de PAY. La primera proposta de targeta amb marca «PrisMa · INTRANET» i una maquetació independent queda substituïda per la **mateixa pantalla d'accés real d'INTRA DEV**: `auth-page`, `contingut auth-frame`, `card auth-card`, capçalera «ACCÉS A LA INTRANET», base de login `/assets/css/access.css` + `/css/intra-dev-access.css`, amb **el tema DEV actual** `intra-theme--dev` i `/css/intra-environments.css` de [DEC-INTRA-IDENTITAT-VISUAL-ENTORNS-2026-11-15-01](DEC-INTRA-IDENTITAT-VISUAL-ENTORNS-2026-11-15-01.md), que aplica el fons local `/assets/img/bg-login-dev.svg` i el to violeta sense cap etiqueta visual. PRE i PROD no es modifiquen. El CSS d'error únicament ajusta el contingut del missatge; no redefineix colors de marca, fons, tipografia ni botons, ni importa recursos de WEB/PAY. Aquesta pàgina no incorpora el menú intern quan no hi ha sessió vàlida. L'enllaç `/` és el login d'INTRA DEV, no el d'una altra aplicació.

> **Precisió visual expressa de la responsable (15/11/2026):** el títol principal de cada pàgina d'error ha de ser **«Error 401»**, **«Error 403»**, etc., segons el codi HTTP real; la descripció específica es mostra **immediatament a sota**. L'apartat d'origen queda identificat amb tipografia secundària i després el botó de retorn. La capçalera genèrica «ACCÉS A LA INTRANET» era apropiada per al formulari de login, però **queda substituïda** pel títol d'error en aquest component. Es conserven exactament el contenidor, la targeta i els CSS propis del login d'INTRA DEV. El títol de la pestanya també és «Error {codi} | Intranet DEV».

**Conciliació amb el `main` vigent (15/11/2026):** el shell DEV ja carrega `intra-environments.css` i afegeix `intra-theme--dev`; la pàgina d'error independent ha de carregar el mateix CSS i classe perquè, en caducar la sessió, no recuperi el fons blau/productiu. El CSS d'error continua limitat a l'ordre títol→descripció→apartat→botó, sense sobreescriure el tema ni el menú. Aquesta dependència visual està coberta per `test-intranet-error-page.php`, però el resultat al hosting encara no està acreditat.

## Problema i evidència

A `/alumnes/validar-descomptes/` i `/dades/historic/validacio-descomptes/`, els `catch` responen amb `Content-Type: text/plain`. Una denegació 401 mostra literalment «La sessió ha caducat o no està iniciada. Torna a entrar a la intranet.» sobre el fons que decideix el navegador, sense estructura HTML. La ruta alternativa de descomptes reutilitza la pàgina canònica.

## Decisió i abast del primer lliurament

- Crear un únic component de presentació `app/IntranetErrorPage.php` i full d'estils públic `public/css/intra-error.css`, reutilitzant expressament el layout i els estils d'accés de la Intranet DEV, amb només ajustos tipogràfics locals de l'avís, sense JS ni recursos externs.
- Substituir els errors text/plain **d'aquestes tres vistes** (validació original, alternativa i històric) per un HTML complet i accessible, amb informació pública, codi HTTP, missatge i enllaç fix a `/`.
- 401: «La sessió ha caducat o no està iniciada. Torna a entrar a la intranet.» i «Tornar a iniciar sessió». 403: accés no autoritzat, sense exposar rols o rutes internes. 404, 405, 429, 503: missatges neutres. Cap excepció, identificador de sessió ni secret a HTML.
- Preservar **l'estat HTTP real** 401/403/405/503 i no convertir-lo en 200; conservar `Cache-Control: no-store`, política CSP restrictiva i el log tècnic servidor existent.
- Sense tocar `inc/comprovarSessio.php`, `apartats.ROLS_VISUALITZAR/ROLS_EDITAR`, login, cookie de sessió, credencials, gateways, SIF ni endpoints JSON/AJAX. La pantalla és purament una resposta per a navegadors; **mai** una via alternativa per autenticar o autoritzar.
- El component és reutilitzable per a altres pantalles, però la substitució massiva de gestors d'errors de la resta d'INTRA queda fora del primer lliurament i requerirà auditoria individual del contracte HTTP (HTML versus API).

## Alternatives

- **Redirigir a `/` sempre:** descartat perquè amagaria al navegador el 401/403 i el motiu visible, a més de poder perdre el context.
- **Conservar text/plain:** descartat per mala experiència visual.
- **Canviar sistemes de sessió o ACL:** descartat; no són causa de la pantalla negra ni objecte d'aquesta decisió.

## Traçabilitat i acceptació

Codi: `intranet/app/IntranetErrorPage.php`, `intranet/public/css/intra-error.css`, `intranet/app/pages/alumnes-validar-descomptes.php`, `intranet/app/pages/dades-historic-validacio-descomptes.php`.

Proves: `intranet/tests/test-intranet-error-page.php`, `test-dev-validar-descomptes-entry.php`, `test-discount-history-route.php`, `test-discount-history-menu-shell.php`, `test-discount-portal-csp-http.php`.

Criteris d'acceptació: 401/403/405/503 mantenen status i HTML complet; l'enllaç torna a `/`; cap error intern exposat; paritat amb la pantalla d'accés d'INTRA DEV i estil exclusivament intern, llegible en mòbil; sessió i ACL continuen denegant; AJAX sense canvis; els fitxers CSS estan realment accessibles al DocumentRoot DEV.

**Estat de lliurament:** DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVAT LOCALMENT (PHP 8.4.24, blob `8873210fedace76df50660f6544096283decdf53` contrastat amb GitHub, 47 comprovacions de contingut/status PASS i 6 peticions HTTP loopback 401/403/404/405/429/503 correctes). Les suites completes del repositori i l'HTTP real encara són pendents. **NO VERIFICAT** en PHP 8.4/HTTP real de Comvive, cookie/caducitat, CSS carregat en navegador ni FTP. **NO DESPLEGAT**; no hi ha GO de PRE/PROD. Després de fusió i desplegament selectiu, comprovar en DEV 401 sense sessió, 403 amb rol sense READ, 405 POST, 503 controlat, la vista alternativa, i el comportament de l'API AJAX existent. Rollback: revertir els fitxers de la PR, sense canviar dades.
