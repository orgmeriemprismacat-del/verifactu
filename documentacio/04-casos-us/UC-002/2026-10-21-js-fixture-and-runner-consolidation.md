# UC-002 — Execució de 10 suites UI canòniques i reparació de dobles de test

**Data:** 21/10/2026. **Branca propietària:** #903 (`fix/uc002-confirmed-workspace-projection-20261015`). **Baseline de codi anterior a la continuació:** `#903@f1a1eb995d8617f8dcaec37c62bbf838f41f7bd9` i `main@63f92dfe6c2729b8c673183febbf61f670a03aad`. Sense noves decisions de negoci o fiscals. Les decisions vigents, AGENTS.md i el registre canònic continuen prevalents.

## Problema real dels tests

Dos tests del render canònic s'havien quedat desalineats de la funció actual:
- `uc002-special-family-ui.test.cjs` compilava `renderWorkspace()` sense injectar la dependència global `sifUc002ExistingCommand()`. El test avortava amb `ReferenceError` abans de validar la primera família fiscal.
- `uc002-read-integrity-ui.test.cjs` també ometia el helper del fence, i feia servir un doble de formulari sense `.data()` per a la comprovació del CSRF/recuperació. Els acusaments de cobrament positius eren incomplets per al contracte actual (faltaven `uuid_payment`, `recovery_required` i `mutation_performed`), i el doble de `.data()` podia substituir `command_id` en modificar l'indicador `sif-sending`. La cadena de warning esperada també era obsoleta.

Aquests problemes són **defectes dels tests/fixtures**, no evidència que el renderer productiu faci una petició o pagament indegut. No s'ha desactivat cap assertion d'ACL, CSRF, font fiscal, integritat, ACK o idempotència per fer-los passar.

## Correccions publicades dins #903

- `intranet/tests/uc002-special-family-ui.test.cjs@8df3f387aaa5994330832174de592dfe51702ba1`: fixture read-only retorna `null` en no tenir cap comandament pendent.
- `intranet/tests/uc002-read-integrity-ui.test.cjs@5e05c5d0dedc39fc908ec73e0ec08ee4874a89e3`: fixtures amb globals i mètodes necessaris; els guards `sifUc002HasConfirmedPaymentAck`, `sifUc002DefinitiveNoMutation` i `sifUc002HoldUnknownPayment` s'extreuen del JS real; ACK positius són complets, `.data()` no confon flags amb `command`.
- `intranet/tests/run-uc002-tombstones.sh@fdcb88d4de458c5d3e82e7ecb6f453aaed15626e`: **afegeix al runner les tres suites que faltaven**, `uc002-read-integrity-ui.test.cjs`, `uc002-special-family-ui.test.cjs` i `uc002-legacy-modal-ui.test.cjs`, amb `node --check` i `node` per a cadascuna. El runner ja cridava les set altres suites; conserva tots els PHP/410 anteriors.

## Prova de les 10 suites realment executades

S'han recuperat de GitHub els fitxers canònics sencers (tests, `intranet/js/alumnes-pagaments.js@bf479a0a841d88f1368c23dcfa6e539b1101d0ce`, modal `intranet/js/uc002-legacy-modal-consumer.js@65e60443fed1b31f1ea66bdd9adf375216f8615f` i el controlador PHP estàtic). S'han executat **els 10 fitxers de test reals** amb V8 en un contenidor de codi que simula només `require('fs'/'path'/'vm'/'assert/strict')` i `process.stdout.write`, i injecta aquests continguts remots byte-idèntics. No s'han reescrit les assercions; només les importacions del runtime són adaptades. No és una sessió Node CLI ni un navegador, de manera que la paritat semàntica dels adaptadors Node no queda certificada.

| Suite | PASS | FAIL |
| --- | ---: | ---: |
| uc002-confirmed-browser-ack.test.cjs | 24 | 0 |
| uc002-ambiguous-payment-ui.test.cjs | 33 | 0 |
| uc002-inflight-reopen.test.cjs | 30 | 0 |
| uc002-business-date-zone.test.cjs | 6 | 0 |
| uc002-missing-csrf-preflight.test.cjs | 9 | 0 |
| uc002-money-view-exact.test.cjs | 19 | 0 |
| uc002-read-integrity-ui.test.cjs | 17 | 0 |
| uc002-special-family-ui.test.cjs | 11 | 0 |
| uc002-search-incomplete-ui.test.cjs | 10 | 0 |
| uc002-legacy-modal-ui.test.cjs | 12 | 0 |
| **Total** | **171** | **0** |

Registre de SHA i resums de totes les execucions: [log versionat](../../05-proves-i-evidencies/UC-002/2026-10-21-10-suites-browser-v8-171.log). La consulta posterior al runner comprova que **les 10 suites són referenciades** a `run-uc002-tombstones.sh`, sense activar cap entrypoint.

## Distinció essencial d'evidència

**PASS acreditat**: 171 assercions dels 10 scripts canònics, amb els seus mòduls de Node substituïts per un harness V8 restringit, sense xarxa, dades, SMTP ni factures. En el primer tall RED, els dos tests de renderer fallaven per un `ReferenceError` de fixture; el test de lectura també fallava amb `.data()` absent, ACK incomplet i `command` corromput pel doble. Reexecució final GREEN 10/10 suites.

**NO EXECUTAT**: `node` natiu sobre el checkout íntegre, `bash intranet/tests/run-uc002-tombstones.sh`, altres proves PHP del checkout, MySQL8/InnoDB, HMAC/CSRF/sessions, navegador/DOM real, workers/SMTP, AEAT o DEV/PRE/PROD. No s'ha fet cap asserció sobre les credencials reals ni la font bancària independent. Aquesta prova no autoritza retirar els HTTP 503 ni els GET 410.

**Estat d'integració:** #903 conserva el cobrament manual/enriquiment WEB en branca. #929 continua propietari de F1 MANUAL/primera fracció i de l'evidència bancària real; #1167/#1130 modal i notes, #969/#946 notificacions/projecció. DEC-UC088 requereix un sol receptor fiscal per CHARGE i guard del propietari SIF. Cap merge, desplegament, FTP, DDL/migració, flags, pagament o factura real. **UC-002 global PARCIAL / NO-GO.**
