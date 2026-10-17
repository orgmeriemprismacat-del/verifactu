# UC-016 · Paquet executable PAY-DEV del retorn GRUP · 17/10/2026

## Context

Després de les fusions a main [#902](https://github.com/orgmeriemprismacat-del/verifactu/pull/902), [#1041](https://github.com/orgmeriemprismacat-del/verifactu/pull/1041) i [#1002](https://github.com/orgmeriemprismacat-del/verifactu/pull/1002), el codi del retorn GRUP ja existeix, però al tall `main@907d07c1ca3dad0d71f5679bde8fe27ccdd70424` **no consten** en el manifest PAY els tres PHP SIF ni les dependències WEB del retorn. El constructor `build-pay-dev-overlay.cjs` només copia les rutes explícites; el generador rebutjaria els nous PHP SIF obligatoris i, sense correcció, la pàgina de retorn no disposaria del client, la sessió privada ni l'AJAX. Addicionalment, `pay-web-dependencies.php` acceptava únicament extensió PHP encara que el JSON contenia el JS de retorn CURS. Cal una correcció de composició, no una modificació de la regla de cobrament.

## Correccions de codi

- `sif/config/pay-domain-deployment.json`: afegir exactament `public/api/redsys/group-status.php`, `src/Service/RedsysGroupPaymentStatusPolicy.php`, `src/Service/RedsysGroupPaymentStatusService.php` i `webRuntimeFiles` `inc/RedsysGroupIntentSourceIdGuard.php`. Es mantenen totes les entrades existents de worker, outbox, SMTP i CURS.
- `sif/config/pay-web-dependencies.json`: afegir exactament els cinc paths del retorn grup: guard de SOURCE_ID, `PayGroupReturnContext`, `PayGroupStatusClient`, AJAX d'estat i JS de retorn.
- `sif/config/pay-web-dependencies.php`: conservar l'allowlist de PHP i **acceptar només** els dos JS de retorn PAY coneguts (CURS i GRUP), rebutjant qualsevol JS no auditat. Això resol la incompatibilitat preexistent al preflight.
- `sif/scripts/build-pay-dev-overlay.cjs`: copiar els retorns GRUP en `pay-dev/htdocs/private/checkout-release/` si la dependència està declarada; **no** copiar el JS ni l'AJAX privat a `web-dev/htdocs/` ni al DocumentRoot HTTP de PAY. El guard del checkout va al runtime WEB/PAY de la release perquè el formulari PAY el necessita.
- `web/tests/pay_domain_release_safety_test.cjs`: actualitzar el fixture perquè conté els dos retorns autoritzats i verificar explícitament que els fitxers privats GRUP no apareixen a les carpetes públiques.

## Proves i gates de codi

- Runners nous `sif/tests/run-pay-web-dependencies-parser-test.php` (10 casos de parser, amb fixtures temporals sense secrets) i `sif/tests/run-uc016-group-return-release-contract.php` (contracte read-only de paths, rutes i assignació PAY-only).
- El workflow existent `.github/workflows/pay-domain-tests.yml` executa aquests runners, els seus `php -l`, `node --check` del builder i la regressió real del builder amb fonts sintètiques.
- Validacions **estàtiques realment executades contra blobs de la branca: 15/15 PASS** (manifest: 891 SIF, 124 WEB i 646 runtime, sense duplicats; 72 dependències; cada nou path declarat i sense exposició WEB).
- **NO executat** en aquesta sessió: Node builder/fixtures real, PHP CLI, CI amb passos, MySQL8, PDF/QR, AEAT, Redsys sandbox, navegador real, FTPS o entorn Comvive. No presentar comprovacions estructurals com a PASS de PHP/Node/E2E.

## Decisions i dependències

Es mantenen `DEC-INT-PACK-GRUP-2026-10-12-01`, `DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01` i `DEC-PAY-BILLING-CONFIRM-2026-10-12-01` del registre canònic. Consulta d'estat és read-only i no implica assentament econòmic ni un nou cobrament. No es modifica `original/`, `codi-drive/`, credencials, certificats, flags, runtime real, DDL ni dades.

## Criteri de tancament

**IMPLEMENTAT a la candidata**, amb regressions preparades. Cal executar primer els runners PHP/Node i `node sif/scripts/build-pay-dev-overlay.cjs <destí-nou> --require-complete` sobre el mateix SHA, inspeccionar els reports, i només després validar físicament PAY-DEV/WEB-DEV amb les BDs corresponents. Fins a tenir evidència d'entorn i intervenció de la responsable, **NO-GO de desplegament**, tot i que el codi es pugui integrar a main.
