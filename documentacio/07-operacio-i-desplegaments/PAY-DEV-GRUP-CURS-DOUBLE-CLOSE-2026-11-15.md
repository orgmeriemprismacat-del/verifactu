# PAY-DEV · GRUP 1501 a `ConnexioBBDD_PreparedStatment.php:274` (15/11/2026)

## Evidència aportada i límit

Log de PAY-DEV, 15/11/2026 21:04:08 (Europe/Madrid):
`PAY_GROUP_VIEW_1501 trace=1686036b7d54929f stage=ENROLLMENT_SCOPE reason=UNCLASSIFIED site=ConnexioBBDD_PreparedStatment.php line=274 class=Error`.

La línia 274 del wrapper WEB/PAY és `$this->sentencia->close();`. No és una denegació de Redsys ni un resultat de pagament. El log no exposa el missatge PHP complet o la pila i, per tant, no prova per si sol quina crida del constructor el va activar.

La responsable ha validat, sobre `web_dev`, sis regles actives `dies-inscriu-cursos`: totes sis passen el mateix filtre `CURRENT_TIME`, totes tenen un separador `|`, hores numèriques i dies enters. La manca de regles no explica l'incident actual; tampoc no certifica el valor del `WEB_DB_NAME` resolt realment per PAY-DEV.

## Defecte de codi verificat

`PagamentGrupAutomatic::__construct()` pot crear `Edicio`, que crea `Curs`. En `Curs::__construct()`:
- En la consulta principal d'edicions, si no es troba una edició elegible, s'entra a la consulta alternativa.
- La sentència de la consulta alternativa es tanca amb `$connexio->closeStmt()` abans de comprovar `$this->estat`.
- Quan tampoc no hi ha edició alternativa elegible, l'`else` interior de l'estat tornava a executar **un segon `$connexio->closeStmt()` sobre la mateixa sentència**. Pot provocar `Error: mysqli_stmt object is already closed` al wrapper, exactament a la línia 274.

Correcció mínima: eliminar **només** aquest tancament redundant de l'`else` interior de `Curs.php`. Conservar el tancament de la consulta alternativa i el tancament de la branca exterior `informacio` sense files; no fer que una edició tancada es consideri oberta. No canviar `ConnexioBBDDSTMT::closeStmt()` de manera global ni ignorar silenciosament errors de DB.

## Arxius, proves i desplegament

- `web/app/Curs.php`, font canònica WEB.
- `sif/private/checkout-release/Curs.php`, font executada des del checkout privat PAY.
- `sif/private/checkout-release/release-manifest.json`, només el SHA-256 de `Curs.php`.
- `sif/tests/run-pay-curs-double-close-no-db.cjs`, contracte de fonts/mirall/hash i absència del doble tancament.

Proves indicades: `php -l web/app/Curs.php`, `php -l sif/private/checkout-release/Curs.php`, `node sif/tests/run-pay-curs-double-close-no-db.cjs`, `node sif/tests/run-pay-group-1501-diagnostics-no-db.cjs` i posterior acceptació **GET, sense pagament** amb el mateix enllaç existent. Cal confirmar que `SIF_PAY_WEB_ROOT` apunti al checkout privat real i que el fitxer desplegat coincideixi; pujar a WEB no actualitza per si sol PAY. Mirall habitual PAY-DEV, condicionat al `SIF_PAY_WEB_ROOT` efectiu: `/furanet/sites/pay-dev.prisma.cat/web/htdocs/private/checkout-release/Curs.php`.

`WEB_PRIVATE_LOG_UNAVAILABLE` és separat: verificar que `logsWeb/error-log-web.txt` es troba fora de `public/` i que el directori privat efectiu és escrivible per PHP, sense exposar la ruta ni donar permisos universals.

## Abast i estats

Defecte reproductible per inspecció del flux; causalitat exacta amb la petició del hosting i HTTP encara **PENDENTS**. Aquesta candidata no modifica `params`, inscripcions, saldos, tokens, TLS, Redsys, facturació, AEAT, SMTP ni workers. No comporta autorizació de deploy a producció ni prova de pagament. S'ha de distingir codi preparat, verificació de font i acceptació real en hosting.

No altera cap decisió fiscal o funcional aprovada; respecta les regles de `AGENTS.md` i `00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md`. La reparació PACK de `Info` és separada i ja es tracta a PR #1810.

## Seguiment real 16/11/2026 — integració i bloqueig del desplegament

- **A `main`:** PR #1813 fusionada en el commit `3a6790d01d197d792b93e9537013f5323c260f7a`. Decisió aprovada `DEC-PAY-GRUP-CURS-DOUBLE-CLOSE-MAIN-2026-11-16-01` versionada i indexada.
- **Verificació 16/11/2026 amb el connector GitHub:** 24/24 comprovacions estàtiques PASS sobre les fonts actuals de `main` (miralls idèntics, estat d'edició, tancament únic, fases i seguretat del diagnòstic, hashes reals SHA-256 de dos PHP i unicitat de les seves entrades al manifest); no són proves PHP/Node natives ni HTTP.
- **`Curs.php` de WEB i checkout privat PAY:** mateix blob GitHub `2f98a65808f44af726f6f60f5500ce69a7308cb6` i SHA-256 `40f8efcc169e613379155d0c5ac22ef01d339bfd3d3f7e672aecccbdeeedfa45`.
- **Lector AJAX de GRUP:** miralls idèntics i SHA-256 `5d649e7cdc773397333d7c0bb9131e130b7507e7676a713de005f1f101cc4643`.
- **Actions:** es veuen execucions amb estat `failure`; la descàrrega de logs ha fallat (404 BlobNotFound). No comptar-les com a execució de proves ni atribuir la causa concreta del `failure` sense registre.
- **Accés operatiu:** en la sessió d'integració no hi ha cap connector FTP/SFTP ni sessió autoritzada a Comvive; el terminal de proves no resol `github.com` i no té còpia local del repositori privat. Per tant, `php -l` natiu sobre el fitxer complet, les suites Node natives, la pujada FTP, la validació del fitxer real de PAY i el GET autenticat d'acceptació **NO s'han executat**.

### Promoció pendent, només DEV i només fitxers revisats

1. Fer còpia de seguretat i confirmar el path privat de WEB-DEV on es desplega `web/app/Curs.php`; copiar-hi la font canònica exacta de `main`, mantenint l'estructura privada WEB.
2. Confirmar el valor **efectiu** de `SIF_PAY_WEB_ROOT` a PAY-DEV. Copiar `sif/private/checkout-release/Curs.php` a `SIF_PAY_WEB_ROOT/Curs.php` i `sif/private/checkout-release/release-manifest.json` a `SIF_PAY_WEB_ROOT/release-manifest.json` si l'host disposa de manifest de release. **No** pujar `Curs.php` ni el manifest a `htdocs/public/`.
3. Abans de la publicació i des d'un entorn que tingui una còpia real del repositori i PHP/Node: `php -l web/app/Curs.php`, `php -l sif/private/checkout-release/Curs.php`, `node sif/tests/run-pay-curs-double-close-no-db.cjs`, `node sif/tests/run-pay-group-1501-diagnostics-no-db.cjs`. Registrar resultats reals, no inferits.
4. Un cop publicat, confirmar byte/hashes del `Curs.php` privat, tornar a obrir **l'enllaç ORIGINAL** del pagament de prova per generar `view` nou i inspeccionar **només GET** del formulari. HTTP 200 i imports/participants coherents = vista reparada; si persisteix 503, correlacionar només el `X-Prisma-Pay-Group-Trace` amb el log `PAY_GROUP_VIEW_1501`, sense enganxar cookies ni tokens.
5. Si no hi ha evidència de la publicació FTP, d'aquesta prova GET i de l'estat previ del pagament a SIF, mantenir **NO VERIFICAT / NO DESPLEGAT**. No provar Redsys o fer POST de cobrament per resoldre un error de renderitzat.

**Pendent a hores d'ara:** accés FTP/SFTP al hosting per part de l'operador, verificació HTTP amb navegador i token de prova, i proves natives amb checkout disponible; cap d'aquests passos queda substituït pel merge a `main`.

### Porta automàtica de sintaxi i miralls al repositori

El script `node sif/tests/run-pay-group-1501-native-gate.cjs` ara executa conjuntament:
- `php -l` sobre els quatre lectors reals WEB i PAY (dos `Curs.php` i dos `mostrar_pagina_pagament_grup_automatic.php`);
- `run-pay-curs-double-close-no-db.cjs`: doble tancament, edició no elegible, mirall i SHA-256;
- `run-pay-group-1501-diagnostics-no-db.cjs`: traça 1501, status HTTP esperat, mirall del lector AJAX i hashes de la release.

El workflow `.github/workflows/pay-group-1501-no-db.yml` s'activa quan una PR o `main` modifica les fonts, el manifest o les proves afectades (també admite `workflow_dispatch`). Sense xarxa d'aplicació, secrets, base de dades ni càrrecs. **El resultat d'un workflow només pot marcar-se PASS després d'una execució real**; si GitHub Actions està bloquejat per facturació/quota, els controls queden disponibles per executar-se amb PHP 8.4 + Node 22 fora d'Actions, però no s'han d'inferir com executats.

Aquesta porta no substitueix la publicació selectiva de `SIF_PAY_WEB_ROOT` a PAY-DEV ni la prova GET amb l'enllaç original. La traça 503 i l'estat de conciliació del pagament requereixen verificació de servidor independent.

## Instrumentació de la crida real a closeStmt (16/11/2026)

**Nova evidència:** la responsable confirma que PAY-DEV ja executa el `Curs.php` corregit. El fitxer aportat, normalitzat de CRLF a LF, té el SHA-256 `40f8efcc169e613379155d0c5ac22ef01d339bfd3d3f7e672aecccbdeeedfa45` i conserva l'eliminació del segon `closeStmt()`. El manifest aportat registra aquest hash. Això descarta atribuir automàticament els nous 503 a la falta del fix #1813.

La traça del 16/11/2026 00:59:16 (`6281aea4cb4332de`) i la traça anterior apunten a `ENROLLMENT_SCOPE`, `ConnexioBBDD_PreparedStatment.php:274` i `class=Error`. El wrapper original només indica on es fa `mysqli_stmt::close()`, **no quin consumidor ha provocat l'error**. La petició posterior de les 03:03:49 (`87d60a2469d54a50`) requereix la seva pròpia línia de log; no assumir el mateix caller.

### Canvi limitat de diagnòstic

El lector `web/public/ajax/mostrar_pagina_pagament_grup_automatic.php` i el mirall `sif/private/checkout-release/ajax/mostrar_pagina_pagament_grup_automatic.php` classifiquen el missatge PHP tancat `mysqli_stmt object is already closed` amb el codi estable `MYSQLI_STMT_ALREADY_CLOSED`. Quan `getFile()` assenyala `ConnexioBBDD_PreparedStatment.php`, només inspeccionen els **noms** de les entrades `Throwable::getTrace()`, buscant l'entrada `ConnexioBBDDSTMT::closeStmt`. El log resultant afegeix `callsite=<basename autoritzat>:<línia>` o `OTHER`/`UNKNOWN`. No publica stack, arguments, excepcions en brut, SQL, DNI, IDPAG, tokens, paths absoluts ni dades financeres.

Exemple fictici, no procedent del servidor:
`PAY_GROUP_VIEW_1501 trace=... stage=ENROLLMENT_SCOPE reason=MYSQLI_STMT_ALREADY_CLOSED site=ConnexioBBDD_PreparedStatment.php line=274 callsite=Curs.php:344 class=Error`

El canvi **no** modifica `ConnexioBBDDSTMT::closeStmt()`, el constructor `Curs`, cap pagament o política de saldos. No s'atrapa ni s'ignora cap excepció: el resultat HTTP continua sent 503.

### Publicació i acceptació

1. Publicar **només** el nou lector AJAX sota `SIF_PAY_WEB_ROOT/ajax/` (còpia privat PAY), preservant la còpia canònica WEB; mantenir el manifest SHA-256 privat de la mateixa release sense ubicar-lo al DocumentRoot públic.
2. En una petició GET nova **des de l'enllaç original** (sense Redsys ni targeta), obtenir `X-Prisma-Pay-Group-Trace`. Si hi ha 503, cercar la traça en el log PHP privat i llegir els nous camps `reason`, `callsite`, `stage`, `site`, `line`.
3. Amb el caller verificat, corregir la funció concreta en una PR independent, amb proves i mirall corresponents. Evitar canviar globalment `closeStmt()` o suposar una errada de BD.
4. `WEB_PRIVATE_LOG_UNAVAILABLE` és independent i es diagnostica pels permisos del directori de logs. El `error_log` de PHP ja recull la traça resumida.

**Validació:** codi preparat en PR, source-contract offline ampliat amb 4 comprovacions. La simulació PHP 8.4 de `Error` llançat per `closeStmt()` mostra que el frame porta el fitxer i línia del caller, sense MySQL. Proves HTTP, OPcache i FTP no executades en aquest entorn. **NO afirmar que el 503 queda resolt només amb aquest diagnòstic.**

**Integració efectiva 16/11/2026:** la PR #1834 està **fusionada a `main`** amb el commit `7327302b471af6a9aea19460606bcc464d6d7dd7`. GitHub confirma que els dos lectors AJAX són idèntics (blob `6f62209ce285c7a0f737e8b9c553a07bf4c3b1d5`) i que el manifest conté una sola entrada amb el SHA-256 nou. Els tests no-DB de font estan actualitzats; **FTP PAY-DEV i GET HTTP real pendents**. Aquest canvi permet identificar el caller, però **no soluciona per si sol el 503**.

## Paritat de la pàgina pròpia de pagament GRUP/PACK (16/11/2026)

**Incidència de manteniment:** les millores de la pàgina `pagina_pagament_automatic.php` (CURS) no es repliquen automàticament a `pagina_pagament_grup_automatic.php` (GRUP/PACK). El router PAY defineix `'pagaments' => 'pagina_pagament_grup_automatic.php'` i la lectura de dades de GRUP/PACK segueix l'AJAX separat `ajax/mostrar_pagina_pagament_grup_automatic.php`; els dos recorreguts no són intercanviables.

**Canvis de pàgina i navegador, sense canvis de negoci:**

- `web/public/pagina_pagament_grup_automatic.php` i `sif/private/checkout-release/pagina_pagament_grup_automatic.php`: mateix HTML/PHP, capçalera i peu alternatius amb imatge i vincles locals, privadesa/no-store, identificació explícita `data-prisma-pay-page="grouped"`, selector de vista escapat i versió d'assets pròpia. Es preserven el CSS i JS específics de GRUP.
- `web/public/js1619773569/mostrarPagamentGrupAutomatic.min.js` i el mirall privat: quan el GET del lector falla, presentar un error accessible amb `X-Prisma-Pay-Group-Trace` validat a 16 hexadecimals i contacte amb `suport.informatic@prisma.cat`, sense inserir HTML del servidor ni tornar a fer cap POST de cobrament. No perdre el landmark `main`.
- `sif/private/checkout-release/release-manifest.json`: actualitzar exclusivament els hashes SHA-256 de `pagina_pagament_grup_automatic.php` i `js1619773569/mostrarPagamentGrupAutomatic.min.js`.
- `sif/tests/run-pay-group-page-mirror-no-db.cjs` i `sif/tests/run-pay-group-1501-native-gate.cjs`: cobertura del router, PHP/JS GROUP, miralls, manifest, error de lectura i separació dels fitxers de CURS; workflow existent amb triggers sobre aquestes rutes.

**Separació de decisions:** es respecta `DEC-PAY-SUPORT-I-CONTINUITAT-2026-11-15-01` per al contacte de suport i el no-reintent. No s'estén a GRUP/PACK el resum de tres columnes que `DEC-UC014-PAGAMENT-RESUM-VISUAL-2026-11-15-01` va aprovar **només per a CURS**, ni s'alteren imports, permisos, dades fiscals, OTP, tokens, SIF, Redsys, callbacks o correus.

**FTP DEV selectiu:** des de `main`, publicar els dos fitxers de pàgina/JS a `SIF_PAY_WEB_ROOT/pagina_pagament_grup_automatic.php` i `SIF_PAY_WEB_ROOT/js1619773569/mostrarPagamentGrupAutomatic.min.js`, sincronitzant el manifest privat de la release. Les còpies canòniques WEB es publiquen només al seu canal i ubicació corresponent. No copiar el manifest al DocumentRoot públic de PAY ni substituir `pagina_pagament_automatic.php` o el JS de CURS.

**Acceptació:** `php -l` sobre les dues pàgines GRUP, `node sif/tests/run-pay-group-page-mirror-no-db.cjs` i `node sif/tests/run-pay-group-1501-native-gate.cjs`; GET del mateix enllaç de prova i comprovació de UI, consola i `X-Prisma-Pay-Group-Trace`. **Aquesta millora de shell no soluciona per si sola el backend 503**; per fer-ho cal la nova línia `PAY_GROUP_VIEW_1501` amb `callsite` procedent del lector AJAX actualitzat (#1834). Proves natives/hosting/FTP sense acreditar fins que s'executin efectivament.

**Integració efectiva de la pàgina GRUP/PACK (16/11/2026):** la PR [#1838](https://github.com/orgmeriemprismacat-del/verifactu/pull/1838) ha quedat **fusionada a `main`** (commit `febece006adfe02d8274a0a80c1b090f65da5f9f`). Comprovació de repositori: PHP WEB/PAY amb el mateix blob GitHub `084a83e3359e8f810764a6966df305a6bc47eccc`, JS WEB/PAY amb el mateix blob `67703537226592de7f5cf16e5841495105f0f925`. Manifest privat amb SHA-256 `pagina_pagament_grup_automatic.php=f9cffdd98241612da1adfeb1dbfd7cf26230e19955ca41ab310eacd4db0053ee` i `js1619773569/mostrarPagamentGrupAutomatic.min.js=5798dd13f26f9e28316cfe0b9beeead34aa6a52dd7da5a7990fbe53f427a942d`. 21 comprovacions estàtiques sobre la branca candidata correctes. **Sense confirmació FTP/PAY-DEV ni prova HTTP; el 503 del lector backend segueix sent una incidència separada**. No s'ha modificat la pàgina de CURS.

## Recuperació acotada del 1501 confirmat al servidor (16/11/2026 11:19)

**Nova evidència real:** a les 11:19:13 i 11:19:21 de 16/11/2026, dues peticions PAY-DEV al lector GET `ajax/mostrar_pagina_pagament_grup_automatic.php` continuen retornant 503 / Error 1501. Traces opaces `5efdfd1b8542f978` i `c7effc18a82e2b58`; ambdues mostren `stage=ENROLLMENT_SCOPE reason=MYSQLI_STMT_ALREADY_CLOSED site=ConnexioBBDD_PreparedStatment.php line=274 callsite=OTHER class=Error`. Les capçaleres de política CSP duplicades i les cookies HttpOnly expirades no expliquen aquesta excepció. El `callsite=OTHER` no permet atribuir de forma demostrada el caller original a `Curs`, `Info` o cap altra classe.

**Mesura de restauració limitada:** [DEC-PAY-GRUP-READONLY-CLOSE-RECOVERY-2026-11-16-01](../../00-control/01-governanca/DEC-PAY-GRUP-READONLY-CLOSE-RECOVERY-2026-11-16-01.md). El lector GRUP/PACK, només durant la construcció i representació **GET** posterior a validar l'accés, activa `setGroupedReadOnlyDuplicateCloseRecovery(true)` i el desactiva sempre a `finally`. El wrapper compartit només absorbeix `Error: mysqli_stmt object is already closed` quan el guard és actiu: **una crida de tancament redundant sobre una sentència ja tancada no és una fallada de consulta i no muta dades**. Continua propagant qualsevol altre `Error` o excepció, especialment de preparació i execució SQL, imports o saldos. Fora d'aquest GET l'efecte és exactament l'anterior.

El primer tancament duplicat recuperat a cada GET deixa un log PHP sanititzat:
`PAY_GROUP_VIEW_ALREADY_CLOSED_STMT_RECOVERED caller=Curs.php:123`
(`Curs.php:123` és **un exemple fictici**, no un punt identificat). No registra cap ordre, PII, URL completa, query, excepció en brut ni arguments de la pila. Si es recupera l'error però hi ha un altre error real, continuarà retornant 503 amb la seva traça.

**Fitxers de la reparació (WEB/PAY):**
- `web/app/ConnexioBBDD_PreparedStatment.php` → `sif/private/checkout-release/ConnexioBBDD_PreparedStatment.php`.
- `web/public/ajax/mostrar_pagina_pagament_grup_automatic.php` → `sif/private/checkout-release/ajax/mostrar_pagina_pagament_grup_automatic.php`.
- Dues entrades SHA-256 del manifest privat.
- Test natiu no-DB `sif/tests/run-pay-group-readonly-duplicate-close-no-db.php` i contractes `run-pay-group-1501-diagnostics-no-db.cjs`, runner `run-pay-group-1501-native-gate.cjs`, workflow.

**Acceptació a PAY-DEV, sense targeta ni càrrec:** després de publicar **els dos PHP privats de PAY** (no només `Curs.php`) i el manifest, carregar una vegada l'enllaç de pagament original. Si el lector GET torna HTTP 200, contrastar curs/pack, membres, total, pagat i pendent amb l'estat real. Comprovar si existeix `PAY_GROUP_VIEW_ALREADY_CLOSED_STMT_RECOVERED` per identificar el caller que el legacy continua tancant. Si el GET continua 503, buscar `PAY_GROUP_VIEW_1501` de la nova traça i investigar el nou `reason`. No es pot afirmar que el fix funcioni a hosting només per fusionar-lo a `main`; no alterar `DS_ORDER`, SIF, Redsys o inscripcions.

**Fronteres:** només WEB-DEV / PAY-DEV; PRE/PROD no autoritzats. `WEB_PRIVATE_LOG_UNAVAILABLE` és separat. La recuperació acotada no suposa cap validació HTTP/BD/FTP ni aprovació de pagaments.

**Estat post-fusió de recuperació 16/11/2026:** PR #1840 integrada a `main` (commit `418d7a07b04fa8d894fa37b7f3e4b9ec2973683b`). PHP canònic i privat PAY idèntics per a les dues fonts afectades; manifest SHA-256 del wrapper `3b567ab117186f2a0dad03146e6aab0b5aaf00ee273fd6c71e3e7177a2c0ec85` i AJAX `2b93d1c9c14cd169ecc90f2a6abaca213cb6a50f40d00856eb8e49e4aa168875`. **No hi ha evidència encara del desplegament ni d'un HTTP 200 a PAY-DEV.** La incidència es manté oberta fins a GET funcional, sense executar Redsys.
