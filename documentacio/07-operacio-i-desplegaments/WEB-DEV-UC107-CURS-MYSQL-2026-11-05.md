# WEB-DEV CURS: fallada MySQL despres de reservar IDPAG (05/11/2026)

**Estat:** correcció de codi fusionada a `main` per [PR #1587](https://github.com/orgmeriemprismacat-del/verifactu/pull/1587), squash `accfbc5a28d4f4f638697421d1f726e449e2df0d`. **No desplegada ni validada a WEB-DEV**; cap reparació de dades, conciliació UC106/UC107, SMTP, MySQL E2E ni HTTP real executats.

## Evidencies comunicades

- Les quatre taules UC107/UC106 necessaries de web_dev existeixen i son InnoDB.
- TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT i USOC_PAYMENT_MODEL existeixen i admeten NULL. No prova que totes les altres columnes i restriccions siguin compatibles.
- L'intent CURS observat queda en ID_RESERVED, amb IDPAG reservat i cap fila inscripcions amb aquell IDPAG.
- El diari independent UC106 queda REVIEW_REQUIRED amb ERROR_KIND mysqli_sql_exception i cap ID_INSC.
- La resposta posterior UC107_ATTEMPT_REVIEW_REQUIRED es un bloqueig intencionat del rebut sense reconciliar, no un nou error SQL.
- El writer conte 27 placeholders i 27 tipus de bind per a 28 columnes de l'INSERT, ja que DATA_INSC es una expressio SQL; no hi ha desajust en el recompte.
- El codi original ja feia servir CURRENT_TIME; MySQL converteix TIME a DATETIME usant la data de la sessio. No s'ha demostrat que sigui la causa.

## Preflight i instrumentacio sense filtracions

El fitxer web/database/diagnostics/UC107_COURSE_INSERT_PREFLIGHT_READ_ONLY_20261105.sql consulta mode SQL,
columnes absents de l'INSERT, tipus/obligatorietat/AUTO_INCREMENT i existencia de triggers. No llegeix identitats.

El PHP modificat registra nomes UC107_SQL_FAILURE amb stage fix, errno numeric i sqlstate de cinc caracters
si l'excepcio original es mysqli_sql_exception. No registra consulta SQL, cos POST, DNI, email, requestToken,
REQUEST_HASH ni altres secrets. No canvia la resposta HTTP, els errors comercials ni cap regla fiscal.

## Revisió de codi i correccions candidates (05/11/2026)

**Defecte localitzat:** la lectura precommit de `params` reutilitzava un mateix
`mysqli_stmt` per a `autentificacioInscripcioCopiaInscripcions` i
`autentificacioInscripcio` després d'un únic `fetch()`, sense buidar el resultat.
Els resultats dels SELECT preparats són no-bufferitzats per defecte i la
segona execució sobre la connexió ocupada pot ocasionar `Commands out of sync`.
El mateix patró reapareixia al postcommit en el ramal opcional `dadesMailFEUSOC`.

**Pedaç:** `store_result()` just després de cada SELECT i `free_result()`
abans de reexecutar la sentència. Es conserven exactament els noms de `params`,
les identitats SMTP, l'ordre de correus i els receptors acordats.
Això elimina un risc del codi, però sense errno original encara no demostra
que fos la causa única de `mysqli_sql_exception` a DEV.

**Sortida HTTP:** algunes classes incloses emeten espais/salts de línia fora
de `<?php` abans de la resposta. El controlador CURS ara inicia `ob_start()`
abans d'incloure-les per no fixar HTTP 200 abans del `http_response_code(409)`
d'UC107, amb un callback `trim()` sobre la resposta final per suprimir espais
al voltant del token V2 o text d'error. El contingut opac del token no es toca.

**Altres punts observats, NO modificats en aquest lot:**
- `TELEFON` passa per un tipus `d` a `bind_param` malgrat ser `VARCHAR(20)`;
  revisar possible pèrdua de zeros inicials, preferiblement en PR pròpia.
- `ORDER BY ?` de la consulta d'alertes no ordena per la columna esperada;
  revisar el criteri funcional original sense canviar el selector en calent.
- `CURRENT_TIME` es converteix de TIME a DATETIME amb la data actual segons
  el manual MySQL 8.0; no assumir un error de data sense SQLSTATE.

**Validació executada:** 62 comprovacions de contracte i model sobre els
fitxers exactes de la branca, amb V8 i emulació de `require`/`fs` del test CJS.
PASS. **NO equival** a una execució Node nativa, una prova PHP native, MySQL
o una prova HTTP/SMTP contra DEV. Tests versionats:
`web/tests/uc107_course_sql_failure_diagnostics_no_db.cjs` i
`web/tests/uc107_course_mysqli_reexecution_guard_no_db.cjs`.

## Desplegament selectiu WEB-DEV (pendent, sense connexió FTP de l'agent)

**Un únic fitxer executable** passa de `web/public/ajax/enviarInscripcio.php`
(repositori, `main` al squash indicat) a
`web-dev/htdocs/public/ajax/enviarInscripcio.php`
(DocumentRoot WEB-DEV `htdocs/public/`, segons `web/README.md`).
No carregar `database/`, `tests/`, documentació, secrets ni carpeta sencera.
Cap altre PHP ni JS no ha canviat per aquest fix; PACK no es toca.

**Seqüència de l'operador amb accés local i FTP:**
1. A la còpia local: `git switch main` i `git pull origin main`;
   comprovar que el HEAD inclou `accfbc5a28d4f4f638697421d1f726e449e2df0d`.
2. Executar `php -l web/public/ajax/enviarInscripcio.php` localment amb PHP
   compatible; la prova aïllada del callback de buffer PASS en PHP 8.4,
   però el fitxer complet no s'ha pogut validar en aquest torn.
3. Fer còpia de seguretat local del PHP que hi ha al FTP, fora del
   DocumentRoot; no deixar còpies `.bak` ni `.old` públicament accessibles.
4. Sobreescriure NOMÉS `htdocs/public/ajax/enviarInscripcio.php` via FTP.
5. Com a smoke sense dades ni efectes de negoci, GET
   `https://web-dev.prisma.cat/ajax/enviarInscripcio.php` ha de retornar
   HTTP 405 i un cos `Error: mètode no permès.` sense prefix d'espais;
   pot existir una capa proxy, per això verificar headers de resposta.
6. No fer POST de curs mentre els rebuts `ID_RESERVED` o el diari
   `REVIEW_REQUIRED` estiguin pendents; desplegar PHP no els canvia.
7. Quan el procediment de conciliació auditat s'hagi completat, fer proves
   funcionals DEV amb dades sintètiques i comprovar logs, token V2,
   HTTP 409/200, no duplicats, SMTP i absència de regressions al PACK.
8. Davant d'una regressió, restaurar el PHP anterior des de la còpia local;
   no manipular matrícules, journals ni IDPAG per reparar-ho.

**Controls GitHub:** 62 comprovacions de contracte V8 sobre el PHP de la PR
PASS i prova aïllada de `ob_start` amb PHP 8.4 PASS; els workflows GitHub
visibles estan en failure amb jobs sense `steps` o `logs_url`, i no poden
considerar-se verificacions superades. No inferir cap prova HTTP real.
## Recuperacio

1. No fer mes POST del formulari ni crear un requestToken nou mentre hi hagi un rebut pendent.
2. Preservar el rebut UC107, el journal UC106, el comptador i les evidencies. No fer DELETE/UPDATE manual.
3. Verificar totes les matricules de la mateixa clau academica (incloent altres IDPAG) i les notificacions ja intentades.
4. Identificar la sentència fallida amb errno/sqlstate/fase o logs interns preexistents, i corregir-la.
5. Reconciliar el resultat amb un procediment d'operador auditat. El reconciliador CLI existent denega
   commit-abort si detecta evidencia UC106 STARTED o REVIEW_REQUIRED: no eludir aquest control.
6. Només llavors fer una prova autoritzada DEV amb dades sintetiques i sense afectar PACK.

## Abast i validacio

- Runtime: web/public/ajax/enviarInscripcio.php, cap altra ruta de matricula.
- Prova preparada: node web/tests/uc107_course_sql_failure_diagnostics_no_db.cjs
- PHP lint pendent: php -l web/public/ajax/enviarInscripcio.php
- Pendents: execucio Node/PHP nativa, MySQL 8 real, HTTP, SMTP, E2E i desplegament.
- PR historica #1561 conserva el diagnostic anterior i continua sense merge; no fusionar dues versions del mateix handler.
