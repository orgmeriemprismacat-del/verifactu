# PAY-DEV · Error 1501 del formulari de pagament PACK / GRUP (14/11/2026)

**Abast:** només el lector d'entrada de pagament `/ajax/mostrar_pagina_pagament_grup_automatic.php?view=...`. El missatge `Error 1501` és un *fallback visual* del PHP `missatgeError('1501')`, no és un codi de Redsys, factura o liquidació.

## Traça de codi
- La ruta `/pagaments/<bearer>` del router `sif/public/pay-web.php` carrega `pagina_pagament_grup_automatic.php` des de `SIF_PAY_WEB_ROOT`; el JS `mostrarPagamentGrupAutomatic.min.js` sol·licita després el lector AJAX amb un `view` opac.
- `PayBrowserPrivacy::exchange` posa el bearer original a una cookie `HttpOnly`, limitada al path exacte de l'AJAX; el query `view` NO és el token. Les peticions de navegador no certifiquen cobrament.
- El lector autentica la cookie via `PayBrowserAccess::token`, connecta a **WEB** des de PAY per `PayCheckoutWebDatabaseEnvironment` (en DEV, `web_dev`), llegeix la clau vigent `WEB.params.TIPUS=keyEncriptar`, valida token `gp2` o V1 i carrega `PagamentGrupAutomatic(IDPAG)`.
- `PagamentGrupAutomatic` pot rebutjar l'alta si no hi ha un IDPAG coherent, tipus/estat/docència inconsistents, totals/recepcions no vàlids o una consulta SQL falla. Un 1501 no és evidència que s'hagi cobrat o que no hi hagi matrícula.

## Diagnòstic segur integrat
El `catch (Throwable)` ara emet `X-Prisma-Pay-Group-Trace: <16 hex>` a la **resposta AJAX** i grava una única línia privada:

```text
PAY_GROUP_VIEW_1501 trace=<id opac> stage=<fase fixa> reason=<motiu de llista tancada> class=<tipus PHP>
```

Fases: `ACCESS_TOKEN`, `WEB_DB_CONNECT`, `ENCRYPTION_KEY_READ`, `TOKEN_DECODE`, `ENROLLMENT_SCOPE`, `VIEW_RENDER`. Causes conegudes codificades: `KEY_NOT_UNIQUE_OR_MISSING`, `KEY_QUERY_FAILED`, `LEGACY_LINK_DISABLED`, `TOKEN_INVALID`, `GROUP_SCOPE_NOT_FOUND`, `PACK_SCOPE_NOT_FOUND`, `GROUP_BALANCE_INVALID`, `MYSQL_ERRNO_...` i `UNCLASSIFIED`.

**No imprimir** token, URL amb bearer, IDPAG, DNI, dades fiscals, `params.VALOR`, contrasenyes, SQL ni missatges bruts d'excepció. La referència opaca només correlaciona un registre privat; no concedeix accés, no és identificador de pagament i no prova una transacció.

La semàntica HTTP de denegació es conserva: token invàlid **400**, altres errors **503** (o 404 quan correspongui). La pàgina/plantilla d'error 1501 es conserva; no s'ha obert cap accés a Redsys ni s'han manipulat matrícules.

## Ordre operatiu a PAY-DEV
1. **Sense POST de cobrament:** comprovar que el fitxer WEB i el mirall privat de PAY són byte a byte idèntics a `main`; el SHA-256 de l'entrada `ajax/mostrar_pagina_pagament_grup_automatic.php` de `sif/private/checkout-release/release-manifest.json` ha de coincidir. Comprovar `php -l` i `node sif/tests/run-pay-group-1501-diagnostics-no-db.cjs` abans del FTP.
2. Publicar **selectivament** el lector al `SIF_PAY_WEB_ROOT/ajax/` efectiu de PAY-DEV, a més de la còpia WEB quan es desplegui el seu canal; no assumir que publicar només `web/public/` modifica el checkout privat. No publicar `release-manifest.json` a `htdocs/public/`.
3. En una finestra del navegador, obrir només **una vegada** el mateix enllaç de consulta del pagament (GET, sense donar dades de targeta ni enviar un intent a Redsys). Obrir DevTools → Network → `mostrar_pagina_pagament_grup_automatic.php?view=...` → Response Headers i copiar **només** `X-Prisma-Pay-Group-Trace` i el HTTP status. El `view` i el bearer no són necessaris per diagnosticar-ho.
4. Buscar a **logs PHP privats de PAY-DEV** `PAY_GROUP_VIEW_1501 trace=<referència>` i comprovar `stage`, `reason`, `class` i, opcionalment, `sqlstate`. Compartir només aquests camps despersonalitzats. Sense aquesta traça no és rigorós afirmar quina de les diverses causes ha fallat.
5. Comprovar per phpMyAdmin la unicitat del `keyEncriptar` a **web_dev** sense veure'n el valor:

```sql
SELECT COUNT(*) AS claus_actives
FROM params
WHERE TIPUS = 'keyEncriptar'
  AND DATAI <= CURRENT_TIMESTAMP
  AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP);
```

El resultat correcte és **1**. Això no verifica que el token s'hagi xifrat amb el mateix secret ni que PAY connecti correctament a la mateixa base; el log d'execució és necessari.

6. Si el lector arriba a `ENROLLMENT_SCOPE`, la conciliació s'ha de fer per **IDPAG intern verificat** sobre `inscripcions` i `respGrups`, sense divulgar identitats o relacions amb altres alumnes. No generar nou IDPAG ni reactivar cap enllaç només perquè s'ha rebut 1501.

## Tests i límits
- Regressió nova de fonts i miralls `sif/tests/run-pay-group-1501-diagnostics-no-db.cjs`: **22/22 comprovacions PASS** en un executor V8 amb `fs/crypto` simulats, comparant els SHA-256 exactes; no Node/PHP natius ni hosting.
- `php -l`, test Node natiu, integració MySQL/PAY-DEV, token real i cobrament **PENDENTS** fins a verificació d'entorn.
- Error original reportat sense `X-Prisma-Pay-Group-Trace`: no es pot reconstruir de forma fiable una causa concreta a partir del simple codi 1501.


## Actualització: traça real i revisió d'un error SQL heretat (14/11/2026 23:37:39 Europe/Madrid)

L'error reproduït a PAY-DEV té l'única línia privada:

```text
PAY_GROUP_VIEW_1501 trace=20a376c029c30cd1 stage=ENROLLMENT_SCOPE reason=UNCLASSIFIED class=Error
```

**Observat:** el token ha superat `TOKEN_DECODE`, el lector ha iniciat el constructor de `PagamentGrupAutomatic` i s'ha produït un `Error` PHP (no un `mysqli_sql_exception` ni una denegació explícita 400 del token). No hi ha evidència que Redsys hagi rebut un POST.

**Defecte verificable independentment de la traça:** `PagamentGrupAutomatic` crea `Edicio`, el qual instància `Curs` per generar la fitxa del curs. A `Curs.php`, quan `params.TIPUS='dies-inscriu-cursos'` no retorna cap regla útil, la variable `$dates` és buida i la consulta posterior genera `AND ()` (SQL sintàcticament invàlid). El camí preexistent ja té un `else` per consultar edicions futures si el primer SELECT no té resultats. S'evita exclusivament el SQL malformat fixant `$dates = '0=1'` si no hi ha regles; el SELECT no pot retornar fila, de manera que continua pel **mateix camí alternatiu existent**. No substitueix la validació comercial/IDPAG de SIF, no obre el pagament ni manipula factures. No s'ha pogut provar que el problema de dades del 1501 concret sigui aquest cas.

Per localitzar qualsevol altra causa en lloc de tornar a registrar `UNCLASSIFIED`, la traça privada afegeix només `site=<basename permès|OTHER> line=<número>` i classifica `Error` amb codis fixos (`LEGACY_PREPARE_FALSE`, `UNDEFINED_FUNCTION`, `MISSING_CLASS`, `MISSING_DEPENDENCY`, `UNDEFINED_METHOD`). **Mai** registrar `getMessage()`, `getFile()` complet, arguments, URL, token, IDPAG ni dades d'alumnes.

La còpia canònica `web/app/Curs.php` i la còpia executada `sif/private/checkout-release/Curs.php` són idèntiques, com també les dues còpies del lector AJAX. Els seus SHA-256 s'han actualitzat al `release-manifest.json` privat, sense tocar cap altra entrada.

### Comprovació del paràmetre d'obertura sense dades personals

Des de phpMyAdmin, en `web_dev`, comprovar únicament els recomptes, sense consultar `VALOR`:

```sql
SELECT
    COUNT(*) AS total_dies_inscripcio,
    SUM(CASE WHEN DATAI <= CURRENT_TIME
        AND (DATAF IS NULL OR DATAF >= CURRENT_TIME)
        THEN 1 ELSE 0 END) AS segons_filtre_legacy,
    SUM(CASE WHEN DATAI <= CURRENT_TIMESTAMP
        AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)
        THEN 1 ELSE 0 END) AS segons_filtre_datetime
FROM params
WHERE TIPUS = 'dies-inscriu-cursos';
```

Si `segons_filtre_legacy=0`, el codi antic podia arribar a `AND ()`; això no exclou altres causes perquè la construcció de `$dates` també filtra el format dels valors. Cal interpretar els recomptes sense assumir que són una prova E2E.

**Desplegament selectiu PAY-DEV (FTP):** `SIF_PAY_WEB_ROOT/ajax/mostrar_pagina_pagament_grup_automatic.php` i `SIF_PAY_WEB_ROOT/Curs.php` des dels miralls de `sif/private/checkout-release/`. Actualitzar també WEB només segons el procés habitual del canal. No copiar el manifest a un DocumentRoot públic. `php -l` i `node sif/tests/run-pay-group-1501-diagnostics-no-db.cjs` al checkout; **32/32 comprovacions de contracte PASS en V8 sintètic**, sense lints natius ni proves HTTP. En tornar a fer un GET del mateix enllaç sense pagar, recuperar `X-Prisma-Pay-Group-Trace` i el `PAY_GROUP_VIEW_1501` privat si continua el 503. No fer cap nova alta, intent Redsys o reenviament automàtic.
