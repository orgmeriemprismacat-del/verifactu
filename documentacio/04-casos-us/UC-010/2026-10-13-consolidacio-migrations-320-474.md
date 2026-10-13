# Candidata única de migracions i governança UC-010/UC-011 — 13/10/2026

## Objectiu i font

DEC-PR-HYGIENE-2026-10-12-01, continuada per Meriem amb «continua unint prs». Reconciliació de #320 (`61186bb89038bda3b48a8bd6734c92350b100292`) i #474 (`ddd7e356e591a588ce464401b8aca7132cf40d5c`) sobre main `ee43814635cb7f3a6df43fab40d2796d96fd5c8d`.

Les dues fonts modificaven `MigrationRunner` per afegir gates diferents. Es reuneixen en un únic gestor: UC-010 abans de DDL de versions/declaracions, UC-011 abans del backfill d'identitat històrica, sense perdre el contracte TPV actual de main. **Candidata DRAFT; no s'apliquen migracions ni s'activa la governança.**

## Reconciliació

- `MigrationRunner`: conserva el baseline setembre, tipus/nullabilitat, FKs i índexs TPV de main; recupera lock de migrador per esquema, alliberament en finally, ledger de seeds i guard UC-010; incorpora el gate UC-011 abans de la mateixa execució SQL. No dues implementacions del runner.
- `HistoricalInvoiceMigrationService`: incorpora claim únic de legacy i conserva el rutatge `EMESA_ABANS_COBRAMENT`, cobertura, auditoria i proteccions actuals de main. Merge de tres vies sobre base comuna; no còpia del servei vell.
- `sif/config/sif.php`: únicament afegeix `require_maker_checker`, per defecte 0; conserva íntegra la resta de main. Cap activació de versions, flags PAY, URL o secret efectiu.
- `MigrationInfrastructureTest`: conserva proves actuals més les de lock/guard del candidat. MySQL encara pendent.
- Workflow: recupera passos/watches UC-010, manté els de guards actuals i usa dossier canònic; retira watchers de rutes documentals antigues. YAML parsejat, no Actions executades.
- README UC-010: recupera els apèndixs de la font i conserva el contingut actual, amb nota datada; vuit annexos de main tenen tot el cos font més avís històric, verificat sense substituir-los.
- Config README: contracte reconciliat sobre main; concurrència real descrita com a prova preparada, no executada.
- Runner UC-011: conserva els quatre escenaris i adapta PDO fixtures al lock/ledger comuns; usa un directori temporal amb només la migració objecte del test, més casos de lock ocupat i guards UC-010/011 junts. Cap connexió real.

Dels 67 paths de les dues fonts: **47 blobs exactes, 13 paths ja coberts per main, 7 fitxers reconciliats**. El [manifest](2026-10-13-consolidacio-migrations-320-474-manifest.json) conserva els hashes de font/main/base i la classificació. Els heads originals es preserven com a pares Git del commit candidat. La reunió no altera `original/`, `codi-drive/` o la documentació històrica pendent.

## Proves executades aquí

PHP 8.3.6 local; [log](../../05-proves-i-evidencies/2026-10-13-migrations-320-474-pure.log).

| Runner | Resultat |
|---|---|
| UC-010 guards/inspector | 29 PASS |
| Contracte TPV sobre runner real amb PDO fixtures | 7 PASS |
| UC-011 preflight | 11 PASS |
| UC-011 contracte SQL estàtic | 8 PASS |
| UC-011/UC-010 gates de migració conjunts | 7 PASS |
| Manifest/config/evidència UC-010 | 26 PASS |
| Total | **88 PASS / 0 FAIL** |

Lint: 43 PHP incloent quatre dependències actuals de main; JS syntax i YAML parse PASS. 123 blobs font/main/base i quatre dependències amb bytes locals verificats per hash Git. Les fixtures PDO no acrediten que MySQL accepti el SQL.

No executat: suites MySQL completes, tests de dos processos, preflight físic, HTTP/panell, declaracions, import històric, E2E, FTP o hosting. No connectar els runners que criden `TestDatabase::fresh()` a bases reals amb dades: no s'han executat en aquesta sessió.

## Pendents i límits

Es preserven les **12 migracions UC-010 i la migració UC-011 com a candidats no aplicats**. La 000011 UC-010 encara conté DROP/UPDATE/CREATE no atòmic; el lock serialitza migradors, però no protegeix writers externs ni fa transaccional la DDL. Cal quiescència, backup/restore, validació física/ledger i ordre sobre esquema existent abans de qualsevol aplicació. El nou ledger de seeds també exigeix cutover explícit del runner, sense atribuir-lo ja creat.

Resten preflight UC-011 amb col·lacions i dades reals, unicitat física, compatibilitat de tots els productors/imports, governança de versions/declaracions, maker-checker, overlay/panell, MySQL8/historial i proves compartides. #737 conserva els deltes històrics de #222: no se'n declara absorció ni tancament. Les decisions funcionals/fiscals existents no canvien; interpretació fiscal i circuit complet continuen **PENDENT VALIDACIÓ FISCAL** quan correspongui.

DOCUMENTAT: manifest/dossier/font. IMPLEMENTAT: candidata reconciliada. PROVAT: 88 casos locals sense BD i sintaxi acotada. VERIFICAT: integritat dels blobs i cobertura documentada. DESPLEGAT: no. No merge funcional a main, DDL, flags, pagaments o correus. Fonts es tanquen només després de rellegir candidata, cobertura i heads/branches; tancar-les no tanca les UC.


## Correcció del workflow — 13/10/2026

La primera resolució del workflow havia perdut el bloc push i part dels passos, malgrat passar el parseig YAML. Reparat en commit `30a30ba9859255ce1e6127cec723120e5e6c7d5f`; workflow final exactament igual al blob font #320 `c3b4b70de49d64defd0a5768f14f7c626917dbae`. Comprovats pull_request/push/workflow_dispatch, watchers de guard/dossier i set passos complets. **Recompte final: 47 blobs exactes, 13 paths main i set reconciliats; 58 paths de diff.** Proves PHP no repetides: només workflow i traça documental han canviat. Actions no executades ni DDL/desplegament.
