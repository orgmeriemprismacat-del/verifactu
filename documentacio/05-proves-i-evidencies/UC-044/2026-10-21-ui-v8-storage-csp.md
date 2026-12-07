# UC-044 · Evidència de regressions UI i recuperació — 21/10/2026

**Font contrastada:** PR #930 (`audit/uc044-fact-rels-readonly-20261015`). Abast limitat al codi JS real i a l'HTML/PHP de la pàgina d'operador.

## Fitxers i blobs exactes executats/comprovats

- `intranet/js/facturacio-relacions.js`: blob Git `eaa0038683c644af75d0b0156d31d7ed49615b10`.
- `intranet/tests/uc044-ui-state.test.cjs`: blob Git `c35efc697172288ec9f546124d4da379b1920950`.
- `intranet/facturacio-relacions.php`: blob Git `2f39622d65a3b2b27a50bc7b6efcc5fca335987d`.
- Regressió prèvia del defecte: JS blob `33053208757154387112602eea23053732c4e1d5` executat amb `sessionStorage.setItem` llençant `SecurityError`: enviava `action=confirm` malgrat no desar la comanda. **Defecte reproduït** en V8, no HTTP real.

## Execució real d'aquesta revisió (V8, DOM/fetch simulats)

S'ha llegit el JS, la pàgina PHP i el runner CJS exactes del connector GitHub, i s'ha executat el runner en un context V8 aïllat amb adaptadors de `fs.readFileSync`, `vm.runInNewContext`, `assert` i simulació de DOM/fetch/`sessionStorage`. El runner del repositori i els seus 10 escenaris són el que realment s'ha executat; no s'ha copiat ni inventat el resultat d'una execució Node en un checkout.

```text
[PASS] preview_requires_human_acknowledgement
[PASS] untrusted_source_is_text_not_html
[PASS] editing_a_preview_invalidates_confirmation
[PASS] lost_response_preserves_exact_command_and_locks_new_work
[PASS] reload_restores_the_same_pending_command
[PASS] recorded_conflict_requires_a_new_preview
[PASS] storage_exception_blocks_confirm_before_network
[PASS] storage_silent_drop_blocks_confirm_before_network
[PASS] operator_page_denies_clickjacking_and_cross_origin_resources
[PASS] server_outage_never_claims_success
{"suite":"UC044_UI_V8_DOM_DOUBLE","passed":10,"failed":0,"browser_executed":false}
```

**RESULTAT:** 10 PASS, 0 FAIL (execució V8 amb dobles). Aquesta evidència no acredita Node des del CLI del repositori, sessió real, cookies, HTTPS, HMAC, CSRF al hosting ni navegació real. El control de CSP és estàtic sobre el codi PHP, no una lectura de capçalera HTTP. La pàgina permet `frame-ancestors 'self'` / `X-Frame-Options: SAMEORIGIN` per compatibilitat amb eventual emmarcat de la mateixa intranet i denega marcs externs. El bloqueig de confirmació verifica el roundtrip a `sessionStorage` *abans* de `fetch`.

## Estat de la resta de proves

- Runner de manteniment PDO sintètic (`sif/tests/run-uc044-maintenance-no-db.php`): **43 escenaris versionats, NO EXECUTATS en aquesta revisió**.
- Smoke de política (`sif/tests/run-uc044-policy-smoke-no-db.php`): **9 escenaris versionats amb política V2; NO EXECUTATS en aquesta revisió**. El log anterior de 8 PASS pertanyia a la política V1 i no prova V2.
- MySQL real, locks, GRANT per columna, HTTP, hosting i proves E2E: **NO EXECUTAT**, expressament diferit.
- GitHub Actions històric: workflows `failure` amb 0 steps; no interpretar-ho com FAIL PHP/JS real.

**Cap migració, flag, desplegament, FTP ni dada real modificats per aquesta comprovació.**
