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

MySQL condiciona la visibilitat de triggers al privilegi `TRIGGER`. El resultat del compte de runtime no prova per si sol l'absència absoluta dels triggers: obtenir `SHOW GRANTS FOR CURRENT_USER()` i, si cal, contrast amb un compte administratiu mitjançant metadades **sense executar cap CREATE/DROP**. Si es manté l'històric `GRANT ALL PRIVILEGES ON sif_dev.*`, la hipòtesi de triggers absents és especialment forta, però no s'ha d'inferir un grant actual del resultat V5.

Amb `log_bin=1` i `log_bin_trust_function_creators=0`, una creació de triggers pot requerir privilegis administratius addicionals i un actor autoritzat. Evitar alterar el mode global o assignar `root` com a DEFINER permanent; decidir un compte definer de mínims permisos, provar en MySQL8 aïllat i verificar funcions i excepcions del codi del SIF abans de l'operació.

L'avís `#1287` sobre `log_bin_trust_function_creators` és una advertència de depreciació, no un error de la consulta V5. No canvia les dades ni autoritza a modificar la variable.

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

A MySQL 8.0, passar de `VARCHAR(20)` a `VARCHAR(30)` amb `utf8mb4` manté la representació d'una longitud de camp d'un byte (80 a 120 bytes màxims); normalment admet `ALGORITHM=INPLACE, LOCK=NONE`, a verificar en una rèplica/fixture representativa. **No executar sobre sif_dev sense còpia restaurable, prova completa, actor i finestra aprovats.** No alterar `factura.BILLING_NIF_CIF`, ni validar IDs acadèmics ampliant restriccions fiscals.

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

- `SHOW GRANTS FOR CURRENT_USER();` des del mateix compte `sif_env_dev@localhost`. Copiar la resposta sense credencials. Comprovar privilegi `TRIGGER` actual. En cas de dubte, contrastar els metadades de triggers amb compte autoritzat.
- Preparar en MySQL8 descartable les 16 definicions canòniques UC010 amb l'actor/DEFINER de mínims permisos; provar amb DML reversible i interrompudes de DDL. L'inventari GitHub de triggers no substitueix aquestes proves.
- Preparar i provar l'ampliació UC087 sobre clon representatiu, amb verificació de definició, possibles índexs/FKs, pre/post recomptes i integritat, i límits de concurrència.
- Completar conciliació de les 85 SQL i seed amb proves de definicions i efectes, no emplenar artificialment el ledger.
- Després de verificar tot l'anterior, decidir explícitament una finestra de manteniment i ordre d'execució. **Fins llavors: NO-GO a `sif_dev`, preflight AEAT i worker intactes, PR #1724 Draft.**

**No executat:** DDL, seed, triggers, MySQL8 descartable, `run-migrations.php`, permisos `root`, activació AEAT, correus, fusió a `main`.
