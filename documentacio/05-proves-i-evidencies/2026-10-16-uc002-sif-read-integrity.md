# UC-002 — Lectura SIF íntegra, reclamacions i UI fail-closed (16/10/2026)

**Abast**: única branca `fix/uc002-confirmed-workspace-projection-20261015`, PR #903, sense merge ni desplegament. Codi executat només offline sobre PHP 8.4.24 i V8 aïllat. No hi ha prova de transacció MySQL, HTTP, navegador, SMTP, AEAT o PRE/PROD.

## Contraproves del defecte anterior

La classe de workspace podia tractar l'absència de `view.payments` com una cronologia buida. Una factura CURS amb total 100.00, sense cap camp `payments` i amb import 25.00 produïa `REGISTER_PAYMENT, mutation_allowed=true`. També, `relations=[PACK, RECLAMACIO]` sense marca `is_claim` produïa `flow_variant=PACK` i preparava `REGISTER_PAYMENT` en lloc de derivar a UC-024. Aquests són dos errors reproduïts amb la classe real del blob anterior de la PR.

## Correcció integrada exclusivament en branca

- `projectInvoiceView()` ara calcula `read_integrity` a partir de camps indispensables (`payments`, `lines`, `relations`, `invoice.totals.total`) i marca com a no fiables les files malformades, `ESTAT` buit, moviment confirmat amb tipus no identificat, import no atribuït, zero o net de devolucions negatiu.
- Una vista no íntegra es pot mostrar per revisar cronologia, però `decide()` retorna `REVIEW_SIF_SNAPSHOT`, `mutation_allowed=false`, abans de preparar cap pagament o compensació. `buildPaymentPayload()` rebutja decisions diferents de `REGISTER_PAYMENT`.
- `flowVariant()` dóna prioritat a `RECLAMACIO/CLAIM` sobre PACK, GRUP, empresa, etc., i el tipus fiscal consulta la unió conservadora de relacions directes i resoltes. Una reclamació no es desvia mai al registre genèric quan coexisteixen orígens especials.
- El JavaScript prepara un avís visible, desactiva el botó de cobrament quan `read_integrity!==true` i impedeix l'AJAX en aquesta situació. És un segon guard de presentació; l'autoritat de servidor es manté intacta.
- L'overpayment històric es continua mostrant i deriva a UC-104; un rebut extern ambigu amb referència coincident segueix la ruta específica de conflictes sense reobrir diners.

## Proves amb execució acreditada

| Comprovació | Estat i resultat |
| --- | --- |
| `php -l` helper + quatre tests | PASS, PHP 8.4.24 |
| `uc002-confirmed-projection-test.php` | 60 PASS / 0 FAIL |
| `uc002-enrollment-attribution-test.php` | 56 PASS / 0 FAIL |
| `uc002-multi-enrollment-full-payment-test.php` | 42 PASS / 0 FAIL |
| `uc002-sif-read-integrity-test.php` | 28 PASS / 0 FAIL |
| Total de les quatre suites | **186 PASS / 0 FAIL** |
| `bash -n intranet/tests/run-uc002-tombstones.sh` | PASS; runner complet NO EXECUTAT |
| JS publicat: compilació del fitxer amb V8 i renderer/guard sense DOM | PASS; 3 casos del renderer + 1 cas de bloqueig d'AJAX |
| `node --check intranet/tests/uc002-read-integrity-ui.test.cjs` | PASS; test complet contra el JS publicat encara NO EXECUTAT com a script Node |

**Blobs publicats confrontats amb fitxers realment executats:**
- helper `intranet/SifPaymentWorkspace.php`: `d0c3bba438d30ba74ce44fd7eb41210688fd3692`;
- test SIF `intranet/tests/uc002-sif-read-integrity-test.php`: `3a6b7b4663a1dd227a1b0e3269d93069df4a958c`;
- runner `intranet/tests/run-uc002-tombstones.sh`: `09f67fe824fc554f60a99d4cb0c5dddd848e367e`;
- JS `intranet/js/alumnes-pagaments.js`: `981079fced0db1b724772fca487211c56c48e36e`;
- test UI `intranet/tests/uc002-read-integrity-ui.test.cjs`: `9a11869bf48c7c38f62327ef59b1b937e21938cd`.

Resum local reproduïble, sense dades personals, SHA-256 del fitxer `evidence/2026-10-16-uc002-read-gate-local.log`: `c4577d3ce6af21a49692db1cd1001f1986a32c1e59c80af96addfd8ea7f5ce32`.

## Descoberta del cutover encara absent a main

`intranet/js/alumnes-pagaments.js` invoca `/ajax/alumnes/buscarInfomacioPagament.php` i `/ajax/alumnes/mostrarModalInfoPag.php`, però **aquestes dues rutes no existeixen a `intranet/ajax/alumnes/`** al tall auditat. Sí que existeixen versions POST signades, però encara no promocionades, a `codi-drive/intranet-actual/ajax/alumnes/` (blobs `45761c1d984aa55f0036b48cdbe95b42cd302026` i `61a94d9c282d4b74fa2105770b3165e4028f70a9`). Versions més antigues a `original/` fan GET legacy i no es poden restaurar com a mutadors ni com a autorització. La connexió de lectura exigeix sessió, ACL `/alumnes/pagaments/`, origen/CSRF i el client HMAC cap a PAY, sense consultar ni modificar dades WEB per drecera.

El workspace continua inhabilitat explícitament per HTTP 503 a la pàgina i a `efectuarPagament.php`. El dossier i les incidències #751/#738 encara requereixen reconciliació d'entrades i consumidors, proves de sessió, permís i CSRF, base MySQL controlada, liquidació amb descomptes, recuperació post-commit i notificacions. No retirar els 503 fins a acreditar aquests controls.

**Estat: DOCUMENTAT, IMPLEMENTAT en branca, PROVAT només offline, NO VERIFICAT en servidor, NO DESPLEGAT. No hi ha GO UC-002.**

## Addenda — promoció selectiva del detall fiscal, encara inactiva

Al tall de `main` els dos endpoints encara no hi són. Aquesta mateixa PR #903 ara conté **només** `intranet/ajax/alumnes/mostrarModalInfoPag.php`, promocionat de manera selectiva de la referència `codi-drive` i endurit amb verificació de POST, sessió/ACL, CSRF, mateix origen, límit del cos JSON, UUID vàlid i contracte de lectura SIF signada. **La primera instrucció executable de la ruta és sempre HTTP 503, abans de totes les dependències i de cap efecte de servidor; no existeix flag per eludir-ho.**

S'ha incorporat `intranet/tests/uc002-detail-read-boundary-test.php`, 4 comprovacions PHP PASS: bloqueig predependències i respostes GET/POST/PUT sempre 503, `ok=false` i `mutation_performed=false`.

- PHP del lector, Git blob: `4ecae7beca0a4c583a99de6a3cb5bbe3154814a2`.
- Test del lector, Git blob: `d8274b8f94d7d56106916a79cfcf39384c80fced`.
- Runner actualitzat, Git blob: `859c48a15e3ca69c9f2fa51c1e98a9ad3e55a486`.
- **Total PHP repetit sobre els blobs canònics:** 60+56+42+28+4 = **190 PASS / 0 FAIL**, lint de 7 PHP i Bash PASS, `node --check` del CJS PASS. El CJS íntegre contra un checkout real encara no s'ha executat; sí 4 comprovacions UI directes sobre el codi JavaScript real mitjançant V8.
- Log versionat a [2026-10-16-uc002-local-gates.log](2026-10-16-uc002-local-gates.log), Git blob `881d0161c9676d3c9bd2e04c32d32c9439a42ace`, SHA-256 `9bde74322af7afeb685d7df45c512f7b8de9487b32db119d7cd09198e0940502`.

**No s'ha promocionat encara `buscarInfomacioPagament.php`** perquè integra cerques i relacions històriques WEB i requereix validació expressa de lector WEB, credencials i criteris de cerca. La pàgina i el handler de cobrament mantenen `503`; el detall preparat també. Falta provar el codi sota el 503 després d'una revisió de dependències, permisos, CSRF, HMAC, SQL i recuperació. Cap validació de hosting, cap merge ni desplegament.
