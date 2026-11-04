# UC-011 · Pas d'execució: preparar i assajar el prefix canònic 8 després de GATE5

**Tall:** 04/11/2026 · **Branca funcional:** PR #1515 reconciliada amb PR #1410/C40 (merge 47e99215ccbc; NO-GO d'FTP/SQL).
**Estat:** `PREFLIGHT_SQL_OPERADOR_FAVORABLE / MANIFEST_CLI_I_LAB_PENDENTS / NO-GO_DEV_EXECUTE`.
Aquesta guia no crea taules, no reemet factures, no mou diners, no crea AEAT, no escriu al ledger i **no aprova el desplegament**.

## 1. Resultats ja acreditats per l'operador a sif_dev

- GATE 0: MySQL 8.0.40, 63.977 factures `HISTORICAL/MIGRACIO` i 63.977 vincles/orígens/UUID únics; cap de les anomalies agregades comprovades.
- GATE 1: `historical_invoice_legacy_coverage` absent i sense entrada al ledger, 8/8 entrades inicials pendents, 13/13 controls de pre-backfill a zero, 143/143 rectificatives històriques ja presents amb almenys un original.
- GATE 2: dos únics `factura` qualificats, cap col·lisió de constraints, `TRIGGER` directe d'esquema visible **només per al compte de phpMyAdmin**, sis taules existents InnoDB i dues deute absents.
- GATE 3: columna/índex `ACTIVE_UNIQUE_GUARD` i tres CHECK UC010 preexistents malgrat ledger pendent; les altres tres columnes posteriors absents. Vuit controls de dades a zero.
- GATE 4: estat inicial del recuperador: `sif_version=0`, `sif_version_activation=0`, `usoc_lifecycle_execution=0`, singleton únic `ID=1/pointer=NULL/lock=0`. Cap trigger retornat a les quatre taules.
- GATE 5: **ledger 58/0/0**, 7 definicions base sense divergències, expressió nativa de `ACTIVE_UNIQUE_GUARD` exacta, **quatre CHECK natius exactes**, 13 columnes predecessores sense absències.

La suma dels controls **no** certifica els 58 SHA *per fila*, el `DEFINER/SQL_MODE` del futur executor, la resta de restriccions/índexs, ni cap prova de replay i interrupció. Resultat: **permet avançar a planificació CLI, no aplicar DDL/DML**.

## 2. Font privada disponible per generar el pla offline

L'exportació de biblioteca **`sif_dev (5).zip`**, del 28/10, ha estat materialitzada només en un entorn privat de treball i verificada per SHA-256; el seu resum coincideix amb la font fixada al contracte `scripts/migration/4bd-2026-10-29/source_snapshots_2026_10_29.json`.

- SHA-256 verificat: `09ad0d97dfbe7ee9396a08a0eb82b5a1adf2743ec8973942dcbaddfca4ec43e9`.
- No incorporar el ZIP ni el contingut SQL al repositori, a webroot o a cap log. L'exportació és **històrica**: és vàlida per al **pla offline pinat**, però no prova que `sif_dev` no hagi canviat després.
- Preparació actual: **58 migracions històriques registrades i 90 pendents canòniques** (88 originals i 2 extensions); el prefix d'interès són **només les 8 primeres**.

## 3. Preparar el manifest amb el codi EXISTENT, sense BD

Sobre un **checkout íntegre de la branca exacta #1515**, preferiblement en un equip local segur, amb Python >= 3.11 i els fitxers privats **fora del checkout**:

```sh
python3 scripts/migration/4bd-2026-10-29/sif_dev/prepare_pending_migrations.py \
  --checkout . \
  --sif-dump "/private/uc011/sif_dev (5).zip" \
  --out-manifest /private/uc011/output/sif-plan-c38-uc011.json

sha256sum /private/uc011/output/sif-plan-c38-uc011.json

php sif/scripts/plan-structure-migrations.php \
  --reviewed-plan=/private/uc011/output/sif-plan-c38-uc011.json \
  --expected-plan-sha256=SHA256_REAL_DEL_FITXER
```

Substituir les rutes **per rutes absolutes privades reals** i el SHA pel valor calculat. El preparador pot retornar **exit 2 amb `PREPARED_ONLY_NOT_APPLIED`** quan existeixen migracions `requires_review`; això és una classificació de revisió, **no autorització**. Si retorna exit 3 o un error `NO-GO`, aturar. El planificador PHP offline retorna **exit 1 amb `OFFLINE_REVIEW_ONLY`** per disseny; exit 2 és bloqueig.

**Important:** no editar l'arxiu JSON generat per fer-lo aprovar. Revisar la llista de 8 fitxers i efectes del prefix i conservar el SHA original.

## 4. Pla viu de només lectura, amb el compte REAL del runner

**Actualització operativa 04/11/2026 / C40:** Comvive ha acreditat una execució **PHP CLI 8.4.27** amb `pdo_mysql` mitjançant «Ejecutar un archivo PHP» de Tasques programades. No cal SSH per a aquesta via, però **això no acredita** permisos MySQL ni un runtime coherent per a la migració. Els probes privats de només lectura han detectat 19 fitxers absents, 5 PHP de `main`, 3 SQL nous pendents i un manifest local de 1508 entrades. La branca #1515 s'ha conciliat amb #1410 (commit `47e99215ccbc...`): manifest 1529, 148 SQL i 180 pins de verificació documentats al dossier `2026-11-04-pay-dev-reconciliacio-c40-i-inventari-ftp.md`. **No executar el live plan** fins a paquet FTP consistent i aprovació de l'inventari sense BD. Després, la via CLI privada autoritzada necessita el mateix checkout, `pdo_mysql` i fitxers de configuració de DEV. Opcions:

- Una tasca **cron de tipus comanda PHP CLI**, una sola vegada i amb cancel·lació després. **Mai un URL o endpoint PHP públic** que executi el runner.
- PHP CLI a l'ordinador amb connexió MySQL remota autoritzada i restringida; mai exposar MySQL o credencials només per facilitar la prova.

Quan aquesta via estigui disponible, amb `SIF_DB_DSN`, entorn no productiu i secrets als fitxers/variables privats, les ordres **de planificació, no d'execució** són:

```sh
php sif/scripts/plan-structure-migrations.php \
  --reviewed-plan=/private/uc011/output/sif-plan-c38-uc011.json \
  --expected-plan-sha256=SHA256_REAL_DEL_FITXER \
  --live-readonly --expected-schema=sif_dev \
  --expected-server-uuid=UUID_SERVIDOR_REVISAT

php sif/scripts/apply-structure-migration-prefix.php --plan \
  --reviewed-plan=/private/uc011/output/sif-plan-c38-uc011.json \
  --expected-plan-sha256=SHA256_REAL_DEL_FITXER \
  --expected-schema=sif_dev \
  --expected-server-uuid=UUID_SERVIDOR_REVISAT \
  --limit=8 \
  --out-private=/private/uc011/output/prefix8-revisio.json
```

El segon `--plan` retorna **exit 1 intencionadament** si el pla de prefix s'ha generat; **exit 2 bloqueja**. Encara NO emprar `--execute`, `--writers-quiesced` ni cap confirmació d'aplicació.

El recuperador `Uc010MigrationSafetyGuard` comprovarà els efectes UC010 ja presents; `HistoricalInvoiceIdentityMigrationRecoveryGuard` comprovarà la font immutable i el conjunt complet de claims. Les exigències d'accés `TRIGGER` pertanyen al **compte efectiu del runner**, no queden provades pel phpMyAdmin.

## 5. Laboratori descartable abans d'un canvi DEV

1. Exportar o restaurar una fotografia **fresca i consistent** de l'esquema DEV cap a una base `migration_lab_*` en un servidor MySQL 8.0.40 aïllat, sense accés a TPV, AEAT, correu, ni endpoints. El snapshot pinat de 28/10 és font històrica de preparació, no substitut automàtic d'aquesta còpia.
2. Reproduir la inspecció canònica **del mateix prefix 8**, els 58 SHA de migracions aplicades, constraints/triggers i efectes UC010/USOC/AEAT/UC012.
3. Assajar el prefix amb el `MigrationRunner` **en laboratori**, incloent interrupció/repetició. Cap `INSERT` fiscal, cap factura nova; només claims tècnics a partir dels vincles ja existents.
4. Postflight: 63.977 claims esperats si la població no ha canviat; zero fonts sense claim, zero discrepàncies literals UUID/idempotència, zero noves factures o registres AEAT, el mateix nombre de factures i el ledger amb exactament el prefix qualificat. Després repetir (idempotència/replay).
5. Preservar logs, hashes i resultats **fora de GitHub**, amb prova que els registres privats no han sortit del laboratori.

Només llavors es pot proposar un GO separat per al canvi `sif_dev`, amb còpia de seguretat, escriptors aturats, període d'execució acordat i possibilitat de STOP/revisió. **No generar ni executar ara una ordre d'aplicació DEV.**

## 6. Frontera funcional

Els 63.977 claims són referències de factures **ja presents**, no 63.977 noves factures. Les 293 rectificatives R, 81 A no-SL, 49 atribucions de cobrament, cinc dates i 81 identitats de matrícula requereixen procediment material independent. Les 121 A-SL no s'han d'importar com a compensació.

**Estat final de la guia:** `GATE5_VALIDATED_FROM_OPERATOR_OUTPUT`, `OFFLINE_ORIGINAL_SNAPSHOT_HASH_MATCH`; `CLI_PLAN_NOT_RUN`, `LIVE_RUNNER_NOT_EXECUTED`, `MYSQL_LAB_REPLAY_NOT_RUN`, `DEV_SCHEMA_NOT_MUTATED`.
