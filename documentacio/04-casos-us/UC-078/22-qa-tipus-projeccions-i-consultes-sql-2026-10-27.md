# UC-078/22 — QA composta: projeccions tipades, SQL documental i auditoria fail-closed

**Tall:** 27/10/2026. **Branca de proves:** `qa/uc078-uc080-1288-composed-20261027` (TEST-ONLY, mai candidat de deploy); `main@85f5205795b3e4051810d6a3d2fc499ae1733cfb` continua separat. [Evidència executada i SHA](../../05-proves-i-evidencies/UC-078/2026-10-27-qa-conjunta-projeccions-writer-sql-131.json).

> **ESTAT VIGENT I SUPERADA PER AQUEST TALL la conclusió funcional del dossier [21](21-composicio-escriptor-auditoria-2026-10-27.md):** els **418 PASS** del gate anterior corresponien a polítiques/repositoris antics, i el **22/22** del writer després de corregir-lo s'havia executat aïlladament. Ara hi ha **131/131 PASS executats junts** sobre la **política UC-078 actual, servei/consulta documental UC-080 actual, writer d'auditoria corregit i fixture PDO de QA actualitzada**, amb **18/18 `php -l` PASS**. No equivaleix a executar el gate sencer de 16+ runners ni a sumar `418+131`. Cal conservar el resultat històric sense atribuir-lo al nou SHA.

## Fonts i propietaris sense sobreescriptura

| Front | HEAD fixat | Responsabilitat i estat |
| --- | --- | --- |
| [UC-078 #1362](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362) | `690a33ea313c9cb64645524cfaa2aabf298b6ce6` | **NOMÉS BRANCA**: `ResolvedDocumentAuthorizationPolicy.php@4044d82d5f908e7110de404be353c1b9c7ea6cdc` restringeix PDF-only, coherència `UUID_FACTURA`, precedència scope i projeccions `FULL` de tipus **string**, mai objects/arrays; runner nou `run-uc078-scope-projection-types-no-db.php@4590bb72`. |
| [UC-080 #1363](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363) | `c59f94993fd35f0f6da94bdedf992274f023f700` | **NOMÉS BRANCA**: `DocumentAccessRepository.php@45ffbc09e0d3c5e518c1aa51fa06996f7fbc1834` comprova `prepare/execute` del SELECT; `InvoiceDocumentAccessService.php@f3f1336b53dc20e07c6dce94b9486878f5b4deba` exigeix `PDO::ERRMODE_EXCEPTION`; `SifAuditEventRepository.php@cca82bdd98446bf54a005ee8e1d1217145fab189` rebutja `prepare/execute=false` (503). Audit/claim HMAC i endpoint continuen propietaris d'UC-080. |
| [QA UC-078 #1288](https://github.com/orgmeriemprismacat-del/verifactu/pull/1288) | `cf83a7342489aebb0f5b21fe64afca345a5ce0a9` | **NOMÉS BRANCA**: 11 fitxers QA originals i workflow amb 18 runners; 428 commits de divergència amb main; no cherry-pick de commits històrics, només composició byte-idèntica dels seus blobs, sense modificar-los. |

**Comparació de procedència de fitxers (últim inventari):** 14 paths de #1362, 30 de #1363 i 11 de #1288, **55 paths únics / zero col·lisions**, importats al snapshot QA; scripts, dossier i evidències exclusius de QA es distingeixen d'aquests. `original/` i `codi-drive/` no modificats; el ledger, hash, render PDF/QR, worker i tombstone legacy 410 no han estat reimplementats.

## Defectes i correccions reals de les branques, sense duplicació

**D4 UC-078 — projeccions coercibles:** la política de #1362 tractava `(string)$scope['invoices'][$uuid]` o `(string)$scope['projection']` com un privilegi `FULL`. Un objecte que implementa `__toString(): 'FULL'` el podia obtenir; un objecte que llença o un array causava excepció/avís. **Baseline 14/20 PASS, 6 FAIL esperats**; la propietària #1362 aplica ara `is_string($projection)` abans de comparar i manté `FULL` legítim (incloent lowercase), `MINIMAL`, UUID i PDF-only. No acredita exploit HTTP: els scopes de l'actor autenticat es deriven del servidor.

**UC-080 — SQL i auditoria:** els SELECTs que retornen `prepare=false` o `execute=false` no poden semblar un `404` ni fer decidir permisos amb dades incompletes. `DocumentAccessRepository` denega `503`; `InvoiceDocumentAccessService` exigeix PDO estricte abans de consultar. El writer transversal `SifAuditEventRepository` també exigeix INSERT realment acceptat i mai pot retornar fals èxit quan `execute=false`. Els dos fronts mantenen els seus PRs independents i no es fusionen aquí.

**Fix exclusiu de QA:** el smoke `sif/tests/run-uc078-uc080-compose-smoke-no-db.php@2e58a5016e2222f9f031fc481b1cff34537978bc` tenia un fake PDO de la versió prèvia que no implementava `getAttribute(PDO::ATTR_ERRMODE)`. El nou servei UC-080 el rebutjava abans de provar l'accés; s'ha corregit **només el double** perquè exposi `PDO::ERRMODE_EXCEPTION` i s'han afegit negatius `ERRMODE_SILENT`, `prepare=false` i `execute=false` documentals. És **20/20 PASS** sobre el servei/repositori reals del nou HEAD; cap codi de producció s'ha alterat a la branca QA.

## Proves executades ara sobre el nou conjunt

PHP CLI **8.4.24**, subset local `/mnt/data/uc078-next`; els fitxers font i tests reals s'han confrontat amb els **SHA Git exactes** inclosos a [l'evidència JSON](../../05-proves-i-evidencies/UC-078/2026-10-27-qa-conjunta-projeccions-writer-sql-131.json). **Només els dos mètodes necessaris d'`InvoiceReadRepository` s'han representat en un facade de fixture; no és el lector complet**. PDO no és MySQL ni SQLite, no hi ha HTTP real en aquestes set suites.

| Runner executable | PASS | FAIL |
| --- | ---: | ---: |
| `run-uc078-recipient-pdf-only-no-db.php` | 16 | 0 |
| `run-uc078-document-invoice-binding-no-db.php` | 20 | 0 |
| `run-uc078-invoice-scope-aliases-no-db.php` | 18 | 0 |
| `run-uc078-download-scope-no-db.php` | 15 | 0 |
| `run-uc078-scope-projection-types-no-db.php` | 20 | 0 |
| `run-uc080-sif-audit-writer-no-db.php` | 22 | 0 |
| `run-uc078-uc080-compose-smoke-no-db.php` | 20 | 0 |
| **TOTAL exactament reexecutat al mateix tall** | **131** | **0** |
| `php -l` als 18 PHP del subconjunt, incloent facade parcial de lectura | **18** | **0** |

**Gate publicat però més ampli que aquesta execució:** `sif/tests/run-uc078-uc080-composition-gate.sh@60320e97dbec9eea5a4f4e5d2c798dd1980d1c8c` inclou `--php-only` amb les regressions no-DB pròpies UC-078/080, i `--full` amb els **18 runners originals de la #1288 + Node natiu**. La cobertura del gate `uc078-uc080-gate-coverage.test.cjs@0bad7e1dc0ec3d01eaddc84abea363d43c70135d` ha superat **12/12** controls en V8 sobre un FS de només lectura amb blobs GitHub; els scripts originals de #1288 han donat **40/40 estàtics i 6/6 mutacions** en una reproducció de V8, **no** en un checkout Node natiu. El resultat anterior **418/418** es preserva com a històric per altres blobs: **no se suma a 131 ni s'atribueix al SHA actual**.

## Pendent de validació per declarar UC acabada

- Executar **`bash sif/tests/run-uc078-uc080-composition-gate.sh --full` en checkout privat complet** amb PHP 8.4 i Node 22; recollir logs, versions i exact SHA, verificar 18 suites originals, tests Node i regresions UC-078/080 sense mocks de mètodes del lector.
- Provar **MySQL8 real** en entorn de TEST autoritzat: error mode de PDO, `SELECT` fallit, INSERT d'auditoria fallit, autocommit/rollback real, anti-replay i concurrència. No utilitzar BD operativa ni fer DDL sense autorització.
- Verificar signatura HMAC i disponibilitat de PDF custodiat a **PAY-DEV/TEST** amb URL/secret/ACL de l'entorn, permisos del root privat, `SIF_UC080_DOCUMENT_ENABLED` sota control (sense activar-lo implícitament) i no exposar PDF abans de `READY/ARCHIVED`.
- Verificar òpticament el **QR dins el PDF fiscal final**, no PNG de prova; escenaris alumne/empresa i representació fiscal. No enviar dades a AEAT/SMTP des d'aquesta QA.
- Mantindre el crash físic del PDF **#696 AJORNAT EXPRESSAMENT**.
- **ESTAT:** IMPLEMENTAT en branques propietàries; QA parcial PASS; **NO integrat a main, NO MySQL/HTTP d'entorn, NO desplegat**. **NO-GO de merge, FTP, migracions, activació de flags ni release** sense autorització separada.
