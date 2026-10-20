# UC-002 — Resposta HTTP ambigua i bloqueig de reintents a la UI (20/10/2026)

**Abast:** mateixa candidata propietària #903, sobre `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Sense canvis a nucli fiscal, schema, flags ni propietaris #929/#1167/#1130. Els 503/410 continuen vigents.

## Defecte revisat

El SIF pot arribar a confirmar un `CHARGE` encara que el navegador rebi un timeout o una resposta incompleta. `SifPaymentCommandResult` ja retorna `recovery_required=true` i `mutation_performed=null` quan l'acusament és ambigu (inclòs `ISSUE_AND_PAY` després de l'enduriment recent), però la UI de `intranet/js/alumnes-pagaments.js` tractava qualsevol error `fail()` com «no s'ha pogut registrar» i tornava a permetre submit.

**Regla aplicada a la UI preparada:** quan l'error és explícitament ambigu o no hi ha resposta HTTP, 502/504 o altre error de servidor potencialment posterior al dispatch, el mateix formulari entra en `sif-recovery-required`, deshabilita els controls, mostra l'identificador original de comanda amb `sifEscape` i exigeix conciliació al SIF. No genera `command_id` nou ni reintenta diners. La barrera 503 amb `status=UNAVAILABLE`, els 422 de validació, 403 de permís i el `200` de derivació legítima no s'equiparen a un CHARGE ambigu. Qualsevol resposta `recovery_required=true` pren prioritat, independentment de l'HTTP.

Aquest bloqueig és **del formulari actual**, no una garantia persistent entre navegacions; la identitat i l'idempotència autoritatives continuen al SIF. La pantalla resta darrere el 503 incondicional, no s'ha activat cap UX de cobrament real. No es modifica el circuit `ISSUE_AND_PAY` ni `UC-023`.

## Fitxers i proves

- Adaptat: `intranet/js/alumnes-pagaments.js`.
- Nou: `intranet/tests/uc002-ambiguous-payment-ui.test.cjs`, `documentacio/04-casos-us/UC-002/2026-10-20-ambiguous-payment-ui-recovery.md`.
- Adaptats: runner de la UC i el README del dossier.

**Proves a executar sobre el checkout de la branca:** `node --check intranet/js/alumnes-pagaments.js`, `node intranet/tests/uc002-ambiguous-payment-ui.test.cjs`, `bash intranet/tests/run-uc002-tombstones.sh`. El test inclou 11 casos de classificació (timeout/502/504/500, 503 abans de despatx, 422, 403 i altres) i 6 controls estàtics de la UI. Cap test és un E2E ni activa un POST.
**NO EXECUTAT:** navegador real, HTTP autenticat després del 503, MySQL8, concurrència, SMTP, entorns PRE/PROD, AEAT i desplegament. **SUPERADA PARCIALMENT** la manca d'aturada de la UI després de resultat ambigu; el NO-GO operatiu es manté.
