# UC-082 — Test pur del replay UC082_RECHECK (21/10/2026)

**Prova executada aïlladament amb PHP 8.4.24:** **11 PASS / 0 FAIL**; `php -l` del runner PASS; codi de sortida 0. Sense dades personals, secrets, MySQL, flags, HTTP o servidor real.

## Identitat de fonts
- Branca propietària PR #992, codi revisat a `b99e223730dc9868534c6c03b7d2de99ea40fb9c`.
- `sif/tests/run-uc082-recheck-event-pure.php`, blob GitHub **`48dbcfc3beadef6adef26bf6fe0e910c92f695ca`**. El fitxer local emprat té el mateix SHA de blob calculat amb `git hash-object`; `php -l`: `No syntax errors detected`.
- `sif/src/Repository/LegacyReconciliationRunRepository.php`, blob GitHub **`bb5e571aca643db9d0eb500297bdeaa17c2ee0a1`**. L'interval de codi del mètode privat `recheckEventMatches()` revisat (1.717 caràcters des del seu PHPDoc fins després del tancament) té empremta FNV32 `a8de62ff`. El mètode carregat al test local aïllat presenta el mateix recompte i empremta; només és un contrast de bytes del fragment, no una comprovació criptogràfica del fitxer complet.
- `LegacyReconciliationBatchService::compatibleRecheckRules()` s'ha reproduït en un shim de dependència amb la semàntica V1→V2; **no s'ha carregat tot el checkout real**.

## Resultats executats
1. Event vàlid amb dos resums congelats i consulta històrica amb el resum previ: PASS.
2. Hash anterior/current alterat: PASS (rebutjat).
3. Versió anterior/current alterada o downgrade: PASS (rebutjat).
4. `repairs_executed=true` i `resolutions_preserved=false`: PASS (rebutjat).
5. UUID de run aliè: PASS (rebutjat).
6. Hash actual absent o no hexadecimal de 64 caràcters: PASS (rebutjat).

Total runner: **11 PASS / 0 FAIL**.

## Interpretació i límits
Això verifica únicament el mètode pur i la sintaxi del runner versionat. **NO EXECUTAT:** PHPUnit/contracte complet carregant tots els fitxers reals de GitHub, PDO amb SQL real, auditoria append-only sota locks, integració de #918/#926/#1027, HTTP/autenticació, Chromium, GitHub Actions amb passos PHP, MySQL/InnoDB, DEV/PRE/PROD o E2E. Els workflows consultats continuen amb `failure` i `steps=[]`, sense execució PHP acreditada.

No ha tingut lloc cap merge, desplegament, migració, FTP o activació de flags. UC-082 global: **PARCIAL / NO-GO**.
