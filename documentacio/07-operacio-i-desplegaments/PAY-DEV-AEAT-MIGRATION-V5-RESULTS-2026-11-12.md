# PAY-DEV / sif_dev — resultat V5 i decisió operativa de no execució

**Data:** 2026-11-12, 19:11:57.718096 UTC. **Origen:** resultats dels quatre SELECT del diagnòstic `sif/database/diagnostics/2026_11_12_aeat_uc010_uc087_v5_readonly.sql`, aportats per l'operadora des de phpMyAdmin. **Cap DDL/DML autoritzat o executat per aquesta evidència.** No és una prova amb BD descartable.

## Identitat, MySQL i visibilitat dels triggers

| Clau | Valor |
| --- | --- |
| Diagnòstic | `SIF_DEV_V5_READ_ONLY` |
| Schema / guard | `sif_dev` / `TARGET_OK` |
| MySQL | `8.0.40` |
| `CURRENT_USER()` / `USER()` | `sif_env_dev@localhost` / `sif_env_dev@localhost` |
| `@@GLOBAL.log_bin` | `1` |
| `@@GLOBAL.log_bin_trust_function_creators` | `0` |
| Triggers visibles a tot l'esquema | `0` |
| Triggers UC010 visibles | `0/16` |

MySQL condiciona la visibilitat de triggers al privilegi `TRIGGER`. El resultat V5, considerat aïlladament, només acreditava zero triggers visibles. La comprovació de grants posterior (a continuació) **confirma que el compte té privilegi TRIGGER** i permet concloure'n l'absència física.

Amb `log_bin=1` i `log_bin_trust_function_creators=0`, una creació de triggers pot requerir privilegis administratius addicionals i un actor autoritzat. Evitar alterar el mode global o assignar `root` com a DEFINER permanent; decidir un compte definer de mínims permisos i verificar offline les funcions i excepcions del codi del SIF; les proves funcionals MySQL8 aïllades resten no acreditades per la prohibició de crear noves bases de dades.

L'avís `#1287` sobre `log_bin_trust_function_creators` és una advertència de depreciació, no un error de la consulta V5. No canvia les dades ni autoritza a modificar la variable.

## Verificació posterior de permisos: absència UC010 confirmada

Després de la V5, l'operadora ha executat `SHOW GRANTS FOR CURRENT_USER()` com el mateix `sif_env_dev@localhost`:

```sql
GRANT USAGE ON *.* TO \`sif_env_dev\`@\`localhost\`
GRANT ALL PRIVILEGES ON \`sif_dev\`.* TO \`sif_env_dev\`@\`localhost\`
```

`ALL PRIVILEGES` a nivell de BD inclou el privilegi `TRIGGER`. Com que a V5 `information_schema.TRIGGERS` retorna **0 de tot l'esquema**, l'explicació "falten permisos de lectura" queda descartada: **els 16 triggers UC010 no estan instal·lats a `sif_dev`**. No es pot inferir la causa històrica ni atribuir execucions a les migracions originals.

`ALL PRIVILEGES ON sif_dev.*` no dóna `SUPER` global. El servidor continua amb `log_bin=1` i `log_bin_trust_function_creators=0`: crear triggers amb aquest compte pot fallar per les restriccions de binary logging, tot i que pugui consultar-los i tenir `TRIGGER`. L'actor privilegiat i el `DEFINER` permanent queden pendents; la prova funcional en MySQL8 aïllat no es farà sense canviar expressament la restricció de no crear cap BD. **No és permís per executar res a DEV.**

S'ha preparat el [manifest versionat dels 16 triggers i el procediment de recuperació](PAY-DEV-UC010-TRIGGER-RECOVERY-MANIFEST-2026-11-12.md). **Encara no és un script executable ni s'ha instal·lat cap trigger.**

## UC087 — ampliació de NIF_CIF acadèmic

| Metadada / agregat | Valor observat |
| --- | --- |
| Taula / columna | `commercial_operation_party.NIF_CIF` |
| Definició | `VARCHAR(20)`, `NULL`, `utf8mb4_unicode_ci`, InnoDB |
| `COLUMN_DEFAULT` | `NULL` |
| `COLUMN_COMMENT`, `EXTRA` | Buits, segons la sortida de la consulta |
| `width_screening` | `UC087_METADATA_COMPATIBLE_NOT_DDL_AUTHORIZATION` |
| Files totals | **118489** |
| Files amb NIF_CIF | **118435** |
| Files amb NIF_CIF NULL | **54** |
| Longitud màxima existent | **10 caràcters** |
| Files amb més de 20 caràcters | **0** |

La candidata històrica **no executada** `2026_10_26_000002_uc087_academic_participant_capacity.sql` està preparada per ampliar a mínim `VARCHAR(30)`. Aquesta lectura és compatible amb les seves precondicions, però no acredita el comportament del DDL ni els efectes integrals de les 85 migracions pendents.

A MySQL 8.0, passar de `VARCHAR(20)` a `VARCHAR(30)` amb `utf8mb4` manté la representació d'una longitud de camp d'un byte (80 a 120 bytes màxims); normalment admet `ALGORITHM=INPLACE, LOCK=NONE`, a verificar en una rèplica/fixture representativa. **No executar sobre sif_dev sense còpia restaurable, revisió d'impacte, acceptació de les proves no realitzades, actor i finestra aprovats.** No alterar `factura.BILLING_NIF_CIF`, ni validar IDs acadèmics ampliant restriccions fiscals.

## UC090 — amplada ja satisfeta

`uc090_postpayment_reviewer_grant.ACTION_CODE` observat `VARCHAR(40) NOT NULL`, `utf8mb4_unicode_ci`, `COLUMN_DEFAULT=NULL`; `UC090_WIDTH_SATISFIED_METADATA_ONLY`. El nou SQL de la PR preveu `DO 0` en un estat equivalent. No autoritza registrar com a executat el fitxer ni garanteix equivalència de tota la restricció `CHECK`.

## UC010 i seed — situació inicial

| Taula / condició | Files |
| --- | ---: |
| `sif_schema_migration` | 60 |
| `sif_seed_migration` | 0 |
| `sif_version` | 0 |
| `sif_declaration` | 0 |
| `sif_version_activation` | 0 |
| `sif_version_state` | 1 |
| `sif_version_state` ID=1, LOCK_VERSION=0, punter NULL | 1 |

Aquesta evidència acredita únicament que l'estat de governança UC010 és inicial i coherent. **El seed fiscal canònic és un procés separat**, i la presència de `fiscal_chain_state` i de la cua de factures exigeix verificar la cadena abans de qualsevol execució/registre; aquesta V5 no recalcula ni valida la cadena fiscal.

## Estat i següent fase (sense bypass)

- Grants del mateix compte **VERIFICATS**: `ALL PRIVILEGES ON sif_dev.*` inclou `TRIGGER`, i V5 retorna 0 triggers. A partir d'aquí, cal verificar la seqüència d'instal·lació i els requisits de `DEFINER`/binlog sense modificar DEV.
- **Restricció posterior de l'usuària: no crear més BD de proves**. Les 16 definicions UC010 es prepararan i revisaran amb tests estàtics/offline i preflight de lectura sobre `sif_dev`. Les proves DML en base descartable i les interrupcions simulades del DDL queden pendents, no substituïdes per proves sobre DEV.
- Per UC087, preparar anàlisi d'impacte i prova de compatibilitat sense crear un clon. Abans de qualsevol `ALTER` real sobre `sif_dev` cal aprovació separada, còpia restaurable i finestra amb control de bloquejos. No executar `ALTER` ara.
- Completar conciliació de les 85 SQL i seed amb proves de definicions i efectes, no emplenar artificialment el ledger.
- Després de verificar tot l'anterior, decidir explícitament una finestra de manteniment i ordre d'execució. **Fins llavors: NO-GO a `sif_dev`, preflight AEAT i worker intactes, PR #1724 Draft.**

**No executat:** DDL, seed, triggers, MySQL8 descartable, `run-migrations.php`, permisos `root`, activació AEAT, correus, fusió a `main`.
