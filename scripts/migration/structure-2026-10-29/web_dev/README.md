# WEB · estructura preparada, sense càrrega de dades

Aquest directori concreta els canvis respecte de `web_dev (5).sql`, SHA256
`a2eed15fd013794088d3e9ed2e48a5c954c445c6b4de94606876d5e55bd0f4f3`:
**21 taules noves, 9 camps nous, ampliació guardada de DNI, 8 triggers, 2 índexs
en taules existents i el CHECK separat d'IDPAG**. Les dues FK són internes a les
taules noves. El detall de tipus, defaults, nul·labilitat i collation és a
[`manifest.json`](manifest.json); els objectes s'enumeren a
[`SCHEMA_DIFF.md`](SCHEMA_DIFF.md).

És una continuació de la PR #1410. No és una certificació de migració de dades,
del hosting ni del funcionament WEB→PAY/SIF. Es conserven explícitament les
dependències pendents de model de `subscriptors` i de cutover dels callbacks
legacy que encara accedeixen a `factures`.

| Fitxer | Ús |
| --- | --- |
| `00_prepostflight_readonly.sql` | Catàleg físic abans/després, només SELECT, phpMyAdmin. |
| `01_new_tables_SOURCE_ONLY.sql` | 21 CREATE canònics amb PK, índexs, CHECK i dues FK. |
| `02_existing_table_columns_SOURCE_ONLY.sql` | 4 operacions: camps USOC, document d'alumne i snapshot d'outbox. |
| `03_immutable_triggers_SOURCE_ONLY.sql` | 8 triggers que impedeixen UPDATE/DELETE de snapshots/historial. |
| `04_uc091_index_SOURCE_ONLY.sql` | Índex no únic de consulta de trams GRUP. |
| `05_idpag_singleton_check_SOURCE_ONLY.sql` | CHECK `ID=1`; no toca `LAST_IDPAG` ni insereix cap fila. |
| `06_idpag_prepostflight_readonly.sql` | Metadades i dos recomptes agregats del singleton IDPAG. |
| `build_package.py` | Només checkout complet: regenera/verifica exports sense connectar a MySQL. |
| `verify_lab.py` | Només checkout complet: prova MySQL sobre esquemes nous `migration_lab_*`, amb dades sintètiques. |

Els SQL `SOURCE_ONLY` són extractes llegibles dels SQL canònics, amb SHA d'origen.
**No s'han d'importar directament**: el simple `IF NOT EXISTS` no valida una taula
preexistent, i diversos ALTER no són idempotents per si mateixos. L'aplicació
reproduïble fa servir els executors de la candidata, que executen els originals
fixats pel contracte, sense escriure al ledger de migracions.

El ZIP descarregable conté els executors i SQL necessaris per aplicar estructura.
No conté els dumps, els generadors de desenvolupament ni `verify_lab.py`. Dins
el directori descomprimit es comprova amb
`python3 scripts/migration/structure-2026-10-29/verify_release.py --root .`.

## Ordre del procediment estructural

1. Verificar els SHA del paquet, dels SQL originals i del contracte. Tornar a
   obtenir el catàleg físic actual: el dump identifica una foto, no l'estat actual
   d'un hosting. Preparar còpia privada i finestra de manteniment.
2. Generar el pla amb `additive_schema_runner.py --domain web --mode plan`.
   Guardar-lo fora del repositori. `PENDING` permet proposar el canvi;
   `ALREADY_PRESENT` exigeix equivalència física; qualsevol `REVIEW` atura el lot.
   Els casos parcials, divergents i índexs equivalents amb un altre nom requereixen
   revisió explícita, sense sobreescriptura automàtica.
3. Revisar privilegis DBA per als triggers i l'índex UC091; les taules amb
   collation heretada i els triggers també comparen el context MySQL. Aplicar el
   pla exacte amb el mateix runner i conservar el seu postflight. MySQL DDL fa
   commit implícit: no simular rollback global d'un lot DDL. Si un lot s'interromp,
   regenerar el pla contra l'estat real abans de reprendre'l.
4. Fer la fase **separada** de `prepare_idpag_sequence_schema.py`. Requereix
   tots els writers IDPAG de WEB/INTRANET/importació aturats, sessió autocommit i
   lock de l'assignador. Comprova estructura, zero o una fila `ID=1`, invariància
   de les files i CHECK efectiu. No reconcilia el highwater ni reserva identificadors.
5. Executar de nou els SELECT de postflight i regenerar plans: els 34 passos han
   de ser `ALREADY_PRESENT`, el singleton també, i el replay ha d'aplicar zero
   operacions. Conservar els informes privats. Només després començar la fase
   separada de dades amb els seus propis plans i reconciliació.

L'encàrrec actual **prohibeix executar SQL a les BD reals** `web_dev`, `gestio_dev`,
`intra_dev`, `sif_dev` i producció. Els exemples següents són només per al
laboratori descartable; l'aplicació controlada a DEV és una etapa posterior.

```bash
# Només des d'un checkout complet del repositori:
python3 scripts/migration/structure-2026-10-29/web_dev/build_package.py --check

# PyMySQL instal·lat; socket privat d'un MySQL local de laboratori.
# L'esquema indicat ja ha de contenir la reconstrucció de DDL del dump, sense dades.
export PRISMA_MIGRATION_DB_SOCKET=/ruta/privada/mysql-lab.sock
LAB_SCHEMA=migration_lab_web_structure_review
PRIVATE_PLAN=/ruta/privada/web-structure-plan.json

python3 scripts/migration/4bd-2026-10-29/additive_schema_runner.py \
  --domain web --mode plan --schema "$LAB_SCHEMA" --private-plan "$PRIVATE_PLAN"

PRISMA_MIGRATION_DDL_APPROVED=YES PRISMA_MIGRATION_DBA_APPROVED=YES \
python3 scripts/migration/4bd-2026-10-29/additive_schema_runner.py \
  --domain web --mode apply --schema "$LAB_SCHEMA" --private-plan "$PRIVATE_PLAN" \
  --confirm APPLY_REVIEWED_ADDITIVE_DDL

PRIVATE_IDPAG_PLAN=/ruta/privada/web-idpag-schema-plan.json
python3 scripts/migration/4bd-2026-10-29/prepare_idpag_sequence_schema.py \
  --mode plan --schema "$LAB_SCHEMA" --private-plan "$PRIVATE_IDPAG_PLAN"

PRISMA_MIGRATION_IDPAG_WRITERS_QUIESCED=YES \
python3 scripts/migration/4bd-2026-10-29/prepare_idpag_sequence_schema.py \
  --mode apply --schema "$LAB_SCHEMA" --private-plan "$PRIVATE_IDPAG_PLAN" \
  --confirm APPLY_REVIEWED_IDPAG_SINGLETON_CHECK
```

## Límits i preservació

- `DNI` conserva qualsevol amplada superior a 30 i els seus atributs; no es canvia
  l'equivalència de la identitat existent. Les noves dades documentals queden NULL.
- `USOC_PAYMENT_MODEL` i les proves de contracte/autorització queden NULL per a
  l'històric; no es dedueixen de `TIPUS_DESC` ni de l'import.
- Els snapshots nous no s'omplen amb una reconstrucció de preus, consentiments o
  condicions passades. Cap migració de dades ni seed forma part d'aquest lot.
- IDPAG compartit en GRUP no es converteix en UNIQUE. No es creen FK entre BD.
- No es crea `factures` a WEB; no s'inclou el seed de
  `2026_10_14_idpag_sequence.sql`, ni el reconciliador highwater, ni migracions
  obsoletes UC106. Cap factura, cobrament, registre AEAT o hash fiscal nou.

Per repetir la prova real des del checkout complet, conservar el dump fora de
Git i executar:

```bash
python3 scripts/migration/structure-2026-10-29/web_dev/verify_lab.py \
  --dump '/ruta/privada/web_dev (5).sql' \
  --socket /ruta/privada/mysql-lab.sock \
  --report /ruta/privada/web-structure-evidence.json
```

El test verifica el SHA abans de llegir el DDL, crea únicament esquemes
`migration_lab_web_structure_*`, no importa cap fila original i no fa
DROP/TRUNCATE. Els esquemes resten al contenidor de laboratori fins que es retiri
el contenidor propi. L'evidència pública agrega resultats sense persones ni secrets.
