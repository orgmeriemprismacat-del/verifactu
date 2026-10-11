# PAY — evidència local de privadesa

Data: 12/10/2026 Europe/Madrid. DEC-PAY-PRIVACY-2026-10-12-01.
Baseline main: `5dd50b55f2926b7142ef2780cd04bfedf3c3749b`.
Entorn: PHP 8.3.6 CLI/servidor local, Node 24.19.0; dades sintètiques.
Cap connexió a BD real, Redsys o AEAT; cap desplegament/activació.

| Execució | Resultat | Abast |
| --- | --- | --- |
| `node web/tests/pay_browser_privacy_contract_test.cjs` | PASS | 18 plantilles sense carregadors remots; JS, sanejament, exchange i vendors exactes |
| `node web/tests/pay_domain_frontend_test.cjs` | PASS | Regressió de frontend WEB amb dobles DOM/AJAX |
| `PHP_BINARY=php node web/tests/pay_domain_http_test.cjs` | PASS | 39 renders PHP DEV/PRE/PROD i transport existent, inclosos PACK/tastets |
| `PHP_BINARY=php node web/tests/pay_browser_privacy_http_test.cjs` | PASS | Set fronteres, cookies/303, selectors multi-tab, replay, origin guards, queries i retorns |
| `PayWebRouterTest` + `PayCheckoutRemoteScriptAuditTest` | 6 PASS | Rutes/allowlists i nou contracte de scripts locals |
| `PayCheckoutRemoteScriptAudit::inspect` sobre `web/` | PASS, 18 plantilles | Preflight literal de scripts; no certifica recursos dinàmics/CSP efectiva |
| `php -l` | 63 fitxers PASS | PHP local, incloent fonts auxiliars; no suite completa |
| `pay_browser_network_test.cjs` | BLOQUEJAT abans de launch | Playwright 1.62.1 sense executable Chromium |

Els tests HTTP no emeten ni cobren factures i no autentiquen un banc: proven
transport amb tokens sintètics. Els tests de cookies distingeixen el selector
públic del bearer HttpOnly i recuperen dos enllaços simultanis amb cookies
compartides sense creuar dades. El servei de negoci/criptografia antiga no
queda qualificat per aquests PASS. No sumar els casos solapats com a suite total.

Chromium: la instal·lació retorna `End of central directory record signature
not found`; descàrrega truncada. El runner de navegador confirma l'absència
d'executable. No afirmar PASS de navegador, peticions realment bloquejades,
render SVG/AJAX, modal Bootstrap, mobile, CSP efectiva Apache o hosting.
Fixture de navegador preparada: intercepta tota la xarxa, usa una plantilla
PHP i bundles/venders reals amb AJAX sintètic; injecta canaris externs per
provar la CSP. Fins i tot quan passi, no equivaldrà a un E2E del hosting.

Vendor Git blobs comprovats byte a byte contra les versions oficials:

- jQuery 3.5.1: `b0614034ad3a95e4ae9f53c2b015eeb3e8d68bde`.
- Bootstrap 4.5.0: `3ecf55f28bd98f8b6f25512d7e9a91bc4a60204e`.
- Font Awesome Free 7.3.1: `bb7d01ab1d8886945432eeb8ca989ae679c2d35a`.

SHA-256, fonts i llicències a `web/js1619773569/pay-vendors.json`.
Font Awesome complet pesa aproximadament 1,7 MB sense comprimir; rendiment,
compressió i eventual subset local requereixen mesura de navegador.

Pendents: promoció gp2/TTL/legacy/cutover de #271, producers PAY amb fragment,
logs, tokens caducats/alterats en negoci, navegador real, Apache, release íntegra,
E2E econòmica i verificació DEV/PRE. #612 es reconcilia per ús local de SVG+JS,
sense portar el seu Kit remot a PAY. No s'ha fusionat cap de les dues.
