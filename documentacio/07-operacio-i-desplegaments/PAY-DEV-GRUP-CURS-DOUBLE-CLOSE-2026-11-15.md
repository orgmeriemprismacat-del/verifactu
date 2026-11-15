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
