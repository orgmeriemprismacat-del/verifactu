# UC-002 — Porta executable d'acceptació del desenvolupament

**Tall:** 23/10/2026. **Branca:** #1218, candidata d'integració DRAFT. **Main, #903 i entorns operatius no modificats per aquest runner. NO-GO.**

**Actualització després del merge #1231:** el catàleg vigent inclou **13 PHP + 11 Node = 24 suites**, no 18. S'han afegit sis tests de Consulta alumne i composició del modal/notes; cap endpoint ni permís s'ha obert. Runner `run-uc002-acceptance-gate.php@63201568afc657a837e09c2d8a4642ad15cac00a`, self-test `run-uc002-acceptance-gate-selftest.php@18b9cd14b07a5758fc1ec672dda83b0b3b45c193`. L’autoprova vigent també exigeix per nom els sis tests incorporats i rebutja duplicats al catàleg. **Encara no s’ha executat nativament**. Els **6/6 PASS** documentats a continuació són evidència històrica dels blobs anteriors (catàleg de 18), **NO** prova d'execució del HEAD de 24. Execució conjunta, MySQL8 i HTTP continuen AJORNATS a #1239.

## Execució conjunta verificable

`php sif/tests/run-uc002-acceptance-gate.php --offline` executa obligatòriament **24 suites del repositori** (13 PHP i 11 Node), aturant-se a la primera fallada, a un runner absent, a un fitxer symlink o a Node no disponible.

1. Les **13 suites PHP** inclouen l'autoprova del gate, l'ACK postcommit, l'origen del rebut, l'historial de CHARGE, DATA PAG, replay/àlies, el projector WEB amb PDO simulat, la CLI de recuperació, el compositor PAY, la seva CLI i les barreres de release.
2. Les **11 suites Node reals versionades** d'`intranet/tests` són `uc002-ambiguous-payment-ui.test.cjs`, `uc002-confirmed-browser-ack.test.cjs`, `uc002-inflight-reopen.test.cjs`, `uc002-invoice-journal-reload.test.cjs` i `uc002-note-editor-modal-offline.test.cjs`. S'hi afegeixen `uc002-consulta-alumne-minimal-bridge.test.cjs`, `uc002-existing-search-shortcut.test.cjs`, `uc002-legacy-modal-guard.test.cjs`, `uc002-legacy-modal-ui.test.cjs`, `uc002-composed-release-fences.test.cjs` i `uc002-note-editor-composition.test.cjs`, per cobrir #1231 i el modal compost. Comproven l'ACK de navegador, idempotència en recàrrega i la separació dels canvis de notes; **no són navegador, xarxa, Redsys ni E2E**.
3. Si totes les 24 suites passen, el resultat és **`OFFLINE_PASS_MYSQL_PENDING`**, no un GO. Si falla una, retorna `NO_GO_TEST_FAILURE` i codi no zero. L'objecte de resultat sempre conté `deploy_allowed=false`, `production_authorized=false`, `mysql_tested=false` (en mode offline) i `http_tested=false`.

`--list` presenta totes les suites sense executar-les. La CLI usa vectors de processos PHP/Node sense shell interpolation ni arguments de fitxers aportats per l'usuari.

## Porta MySQL destructiva separada

`php sif/tests/run-uc002-acceptance-gate.php --mysql-test` només entra al mode destructiu quan es compleixen **totes** aquestes condicions: `SIF_ENV=test`, `UC002_ALLOW_DESTRUCTIVE_MYSQL_TESTS=1`, extensions `pdo_mysql`, `mbstring`, `openssl`, DSN local `mysql:host=localhost|127.0.0.1;dbname=sif_test*` i **24/24 suites offline PASS**. Aleshores executa `run-uc002-reconciled-receipts-mysql.php`, que invoca `TestDatabase::fresh()` i pot aplicar migracions i `TRUNCATE` **només al test local autoritzat**. No s'ha executat aquest mode en aquesta sessió, ni s'han modificat BD de l'usuari.

Encara que passés, el resultat seria `MYSQL_FIXTURES_PASS_HTTP_PENDING`, amb `deploy_allowed=false`: l'acceptació HTTP, CSRF, HMAC, rols, navegació, COMMIT ambigu i FTP continuaria pendent.

## Evidència executable aïllada (històrica: no confondre amb les 24 suites actuals)

S'ha executat **PHP 8.4.24 + Node 22** sobre els dos fitxers exactes de GitHub (SHA verificat amb `git hash-object`):
- `sif/tests/run-uc002-acceptance-gate.php` blob `61f31e22a8c8bb0660d40815b2d9a2564b947483`: `php -l` PASS.
- `sif/tests/run-uc002-acceptance-gate-selftest.php` blob `603b648328ddef86bc91ad7614c08e94e8a0ff56`: `php -l` PASS i **6/6 proves natives PASS**. Tres casos de contracte CLI (llistat, MySQL denegat i argument invàlid) + simulació històrica de 18 suites que passen, fallada forçada de la 5a suite PHP i fallada de la 2a suite Node. Les suites sintètiques només validen **l'orquestració i el fail-closed**, no el desenvolupament fiscal.
- Execució real del `--offline` en el checkout local incomplet: el self-test passa i la suite PHP següent falta, per la qual cosa retorna `NO_GO_TEST_FAILURE`; aquesta negativa és correcta, no una regressió SIF demostrada.

El runner s'ha publicat a #1218, no #903, per evitar duplicar els fronts propietaris. **No hi ha execució nativa conjunta de les 24 suites vigents del repositori** ni MySQL8/HTTP al HEAD actual. Es conserva la decisió de no retirar 503/410 ni flags OFF, no fer merge a main i no autoritzar cobraments amb proves només pures.

Per tancar l'acceptació: checkout complet, 24 suites reals PASS, fixture MySQL local autoritzada, dues sessions, postcommit WEB, resposta perduda/relectura, ACL/CSRF/HMAC i navegador en DEV. Només després d'aquestes evidències pot revisar-se el cutover.