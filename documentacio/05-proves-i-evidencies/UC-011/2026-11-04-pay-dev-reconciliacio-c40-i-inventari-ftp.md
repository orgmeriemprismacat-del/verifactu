# UC-011 · PAY-DEV: conciliació exacta del runtime, manifest i paquet FTP selectiu

**Tall operatiu:** 04/11/2026. **Procedència:** reports privats de cron només lectura de Comvive (UTC 12:16 i 12:34), branca estructural #1410 / C40, PR #1515. **Git source pin:** `47e99215ccbcc387315777c301fd79f6d40eca54`. **Estat:** `CODE_RECONCILED / FTP_NOT_APPLIED / CLI_PLAN_NOT_RUN / MYSQL_LAB_NOT_RUN / NO_GO_SCHEMA`.

## 1. Què s'ha acreditat i què no

- Comvive: PHP CLI 8.4.27 amb PDO MySQL, scripts `scripts/plan-structure-migrations.php` i `scripts/apply-structure-migration-prefix.php` **EXACT** segons Git blob de PR #1515.
- Inventari: 39 entrades, **15 EXACT / 19 MISSING / 5 DIFFERENT** respecte a PR #1515; els 5 `DIFFERENT` són exactament els blobs de `main`, no proves de corrupció local.
- SQL: **145/145** fitxers actuals a PAY-DEV exactes als del Git de `main`; la font reconciliada incorpora **3 SQL nous** i en té **148**. Cap diferència de contingut entre els 145 comuns.
- Manifest local: JSON vàlid, `sifFiles=1508`; omet 21 dependències que el nou contracte necessita. A la font reconciliada són **1529** entrades `sifFiles`, zero duplicats, preservant totes les 1508 de la base més 21 noves; `webFiles=150` i `webRuntimeFiles=787` de la base C40.
- Git merge: de 116 fitxers de PR #1515, 115 paths sense interferència amb C40; un únic conflicte de manifest resolt per unió controlada; commit de conciliació `47e99215ccbc...`, PR #1515 mergeable i DRAFT.
- **Cap cron ha consultat BD, llegit secrets, executat SQL o aplicat migracions.** Aquest full no és permís per a canvis SIF.

## 2. Fitxers físics a reconciliar en paquet d'origen fixat

Totes les rutes són **relatives a `sif/` del repositori** i al `htdocs/` pla de PAY-DEV. No copiar `sif/` com a subcarpeta de `htdocs`.

### 19 fitxers absents al servidor (afegir)

| Ruta relativa PAY-DEV (sota `htdocs/`) | Git blob SHA-1 esperat |
|---|---|
| `src/Database/DirectTriggerMetadataVisibility.php` | `90138723e70275938db8b43508291ec565868759` |
| `src/Database/HistoricalInvoiceIdentityMigrationRecoveryGuard.php` | `25ae8a19f36464bda91b9a0d252a5ffb917fd5ce` |
| `src/Database/MigrationReadOnlyPdo.php` | `d9b20a665972abf0f0ba0b160d9c262ec3226887` |
| `src/Database/SifBaselineCheckContractManifest.php` | `0783c2a54c69807560ed00d75f30a4c73c56f23f` |
| `src/Database/SifBaselineCheckReconciliationGuard.php` | `3d324d4f6a956447f629108dac3bb9201795f1d6` |
| `src/Database/SifUnregisteredDashboardSchemaGuard.php` | `3d20ed92879c271119bd82d76ff2059fabfbc3f8` |
| `src/Database/StructureAdditivePrefixGuard.php` | `2fb42a59b86a47d6cbbcf92d276c714c2756bd30` |
| `src/Database/StructureCanonicalCreateContract.php` | `a71ffe9908f632d64fdd5a075266bf5e8c81a275` |
| `src/Database/StructureCheckTransitionGuard.php` | `b88e9c951ac61cf13d869ec874b4bfc3bcc18e8f` |
| `src/Database/StructureIntermediatePrefixGuard.php` | `1a93d2db72a3423b04c8104bd0a76d667cb9020f` |
| `src/Database/StructureMigrationPlan.php` | `e908740dece73f1591b33213a6c3347bf7a209d7` |
| `src/Database/StructureRemainingPrefixGuard.php` | `60c60d20c490066df09088e5e45541782c60853d` |
| `src/Database/Uc010GovernancePrefixRecoveryGuard.php` | `bb9acf74a4e9d36a0f9ccd54ce2b08980e201fc8` |
| `src/Database/Uc090ReviewerActionCapacityMigrationGuard.php` | `31ba3f4b665fa1dee9523a4f68f7ee85f3a97e72` |
| `src/Database/UsocFundScopeMigrationGuard.php` | `f66b84455961fd699e40586354c05a532686460b` |
| `src/Database/sif-baseline-check-contracts.json` | `f5a155d014a2e66ed6149866e94fda183b123102` |
| `src/Database/structure-canonical-parent-contracts.json` | `ef2822d3118f01ee074eb94b7f639fece21dc92a` |
| `src/Database/structure-intermediate-prefix-contracts.json` | `0b011bfe5a7e66aadf6755dfbce40acdac7d0ca1` |
| `src/Database/structure-remaining-prefix-contracts.json` | `8011fe3d016f1a0dc4a47b39d7f94e79f64e19f8` |


### 5 fitxers ja presents que són de `main` i han de revisar-se com a lot (no substituir a cegues)

| Ruta relativa PAY-DEV | SHA actual Comvive / main | SHA de la font reconciliada |
|---|---|---|
| `src/Database/MigrationRunner.php` | `7ac19dbb2341a75bc75a53caab89ea851d954164` | `e66fba39186b25e431d7b0dd86c335ce9cb68f11` |
| `src/Database/Uc010MigrationReadinessInspector.php` | `5809595667c8f098bdde4b0167a65e2240dfb57e` | `5223da3ba51738e3ce26994778b584d658641286` |
| `src/Database/Uc010MigrationSafetyGuard.php` | `3e15b1125905c841c95fe57bc4716005ab5c06af` | `7a41ca40ca530dd42641973dd89783066a389e4b` |
| `src/Database/WebInvoiceRelationOutboxMigrationGuard.php` | `df53c9f2fd957c41245f03df56e6ac2f7c4d235a` | `5b42d5cab0177823cd851ab87944b7815294a267` |
| `src/Service/HistoricalInvoiceLegacyCoveragePreflight.php` | `220bbc054336b73483418617940f4cfccf70b803` | `d8bbd6a582d354f4a93e0d39b7b5d4fed5adcd9d` |

### 3 SQL addicionals de la font reconciliada (afegir **fitxers**, no executar SQL)

| Ruta relativa PAY-DEV | Git blob SHA-1 esperat |
|---|---|
| `database/migrations/2026_10_29_000001_reconcile_existing_dashboard_checks.sql` | `cf77f56d1a02ebee438637189f39354e4c3777a8` |
| `database/migrations/2026_10_30_000001_widen_uc090_reviewer_action_code.sql` | `94f6d538fc551eb8e1cdc830c52a2c55c526652e` |
| `database/migrations/2026_10_30_000002_reconcile_registered_baseline_checks.sql` | `35956ec69e7f90dcf42587d6049a9e2378d35cab` |

### Manifest de desplegament

- `config/pay-domain-deployment.json` → Git blob `d555d95a68670f5cc6f51414e16a1a8fac94b096` (canvi de 1508 a 1529 entrades `sifFiles`, preservant totes les existents).
- Aquest fitxer és manifest de **fitxers**, no un manifest de migracions revisades ni un permís per executar.
- Els 2 scripts CLI que figuren `EXACT` al servidor no requereixen substituir-se.
- **Total de paths a reconciliar del perímetre auditat: 28 = 19 addicions + 5 actualitzacions condicionades + 3 SQL nous + 1 manifest.** No confondre-ho amb un desplegament complet certificat: l'inventari és parcial, i cal verificar dependències addicionals abans de qualsevol cutover.

## 3. Procediment operatiu proposat, encara NO executat

1. Obtenir un checkout/pacquet **d'una única revisió fixada** (com a mínim el pin Git indicat), i validar hashes dels 28 paths localment abans de pujar. No barrejar `main`, #1410 i #1515 durant l'FTP.
2. Fer còpia privada dels cinc PHP existents i del manifest actiu, i preservar el report d'inventari i els SHA; mai pujar secrets a GitHub o webroot. Preparar manteniment curt de DEV i deixar sense escriptors el camí de canvi.
3. Afegir els 19 fitxers PHP/JSON absents i els 3 SQL nous **sense executar**. Revisar l'arbre final, permisos i els flags PHP CLI amb la tasca de Comvive.
4. Només després de validar compatibilitat, actualitzar conjuntament els cinc PHP i el manifest (revisió per fitxer, còpia reversible), evitant estat mixt. Aquesta operació requereix un procediment de desplegament acceptat; els passos d'aquest document no autoritzen automàticament l'FTP.
5. Tornar a executar un cron privat de només lectura que revisi **39 pins de l'inventari original + 3 SQL nous + el SHA del manifest**, comprovar `148` SQL canònics i absència de `MISSING`/`DIFFERENT`. Desactivar cron i eliminar el probe/JSON temporals un cop custodiades les evidències.
6. Generar en privat el manifest offline amb la font històrica pinada i comprovar els 58 SHA de ledger amb el planificador canònic; cap `--execute`. Prova MySQL8 descartable amb replay/rollback/postflight abans de deliberar GO a `sif_dev`.

## 4. Fronteres que no canvien

- `NO-GO` per DDL/DML a DEV/PRE/PROD, canvis al ledger, importació R/A, pagaments, AEAT, publicació de dades fiscals i merge a `main` fins a controls separats.
- 63.977 factures històriques existents: el prefix pretén claims tècnics, no nova emissió; 293 R, 81 A no-SL i 49 cobraments pendents són un circuit d'aprovació fiscal diferent.
- No es coneixen encara permisos **del compte efectiu de MigrationRunner** a MySQL, ni s'ha executat la prova lab; el fet de disposar de PHP CLI i `pdo_mysql` no els acredita.
- Operador, repositori i hosting s'han de mantenir deslligats en el registre d'estats: **Git reconciliat NO significa FTP desplegat ni BD migrada**.
