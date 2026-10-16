# UC-112 · PACK: reús estricte i guarda del saldo abans de Redsys — PR #856

**Data:** 16/10/2026. **Main auditat:** `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. **Estat:** correcció en branca #856, proves offline PASS; **sense merge ni GO**.

## Contracte implementat

La creació PACK pot llegir una intenció ja lligada a una operació o pendent, i retornar-la mitjançant `RedsysPackPaymentIntentService::existingIntentResult()`, sense cridar una altra vegada el creador genèric. Abans de retornar termes TPV, comprova snapshot congelat, `IDPAG`, ordre, import/terminal, absència de notificació i estat `PENDING`.

L'`EXPIRES_AT` existent no buit s'interpreta en UTC amb format estricte `Y-m-d H:i:s` i `format() === raw`; data impossible, vençuda o interpretació dependent del host → 409 i conciliació. Es preserva `NULL` històric, sense aprovar TTL obligatori nou ni crear factures o cobraments addicionals.

**Commits:**
- `051e3844566846fb663d182475d3dab3d032be40`: control temporal UTC i calendari estricte del reús PACK.
- `5456c16d6b4d67e6f1219fefd15e32870e6e9044`: restaura sobre aquesta branca `PackSharedProjectedBalanceGuard::assertMatches`, que ja existia a main i impedeix obrir Redsys quan la projecció de pagaments WEB no concorda amb la cobertura fiscal SIF bloquejada. Aquesta protecció complementa, no substitueix, el fail-closed de receptors fiscals que ja desenvolupa #856.

**SHA de fitxer final verificat amb `git hash-object`:** `sif/src/Service/RedsysPackPaymentIntentService.php@52026958cc6abf18fa700fb06b5d6ecad875ad71`.

## Proves executades i límits

PHP 8.4.24 sobre el blob final de #856 amb `sif/tests/run-uc112-pack-intent-reuse-probe.php` (test a #935): **8 PASS / 0 FAIL** en UTC, Europe/Madrid i Asia/Tokyo; lint PHP PASS. Inclou data impossible, fus horari, futur, passat, `NULL`, `REVIEW`, snapshot divergent, notificació existent. El cas positiu confirma també els camps de resposta que utilitza PAY.

Les proves invoquen `existingIntentResult()` via Reflection amb PDO simulat i auxiliar de consulta de notificacions aïllat. **No s'ha executat** `create()` complet, consentiment fiscal multireceptor, lock MySQL real, Redsys signat, factura, worker, outbox, AEAT, DEV/PRE/PROD. Cap flag o desplegament autoritzat.

**Dependències:** PR #856 és l'únic propietari del fitxer de producció en aquest tall; no duplicar la implementació a #935. Les restriccions fiscals multireceptor de #856 continuen sent gates independents. Guard genèric de caducitat #875 integrat; contracte `DS_ORDER` #960 pendent en una PR separada; UC-115 aforament real ajornat en compres ordinàries sense límit, sense afectar aquest control bancari.

Històric preservat, sense canviar `original/`, `codi-drive/`, ni aprovar una nova política fiscal. Vegeu el dossier i l'evidència específica PACK a PR #935.