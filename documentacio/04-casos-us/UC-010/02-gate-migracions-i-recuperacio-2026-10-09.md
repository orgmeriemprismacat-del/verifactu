# UC-010 · Gate previ i pla de recuperació de migracions MySQL 8

**Data de contrast:** 2026-10-09. **Estat:** protocol documental auditat contra codi, **NO EXECUTAT** contra una BD real. **Abast:** 12 migracions `sif/database/migrations/2026_10_08_000001..000012` de la [PR #320](https://github.com/orgmeriemprismacat-del/verifactu/pull/320), anteriorment PR #212. No autoritza migracions ni desplegament productiu.

## 1. Resultat de la revisió estàtica

| Tram | Operació | Risc que cal provar |
|---|---|---|
| 000001 | Triggers d'immutabilitat de `sif_declaration` | DROP/CREATE amb DDL no atòmic; assegurar trigger després d'error |
| 000002 | Unique `UUID_VERSION` a `sif_version_activation` | Rebutjar duplicats de l'històric abans de l'ALTER |
| **000003** | DROP triggers, UPDATE estat `ACTIVE → APPROVED`, ALTER + CHECK, CREATE triggers | **CRÍTIC:** finestra sense protecció i possible aplicació parcial irreversible automàticament |
| 000004 | Trigger coherència pointer singleton | Transicions vàlides i no deixar pointer orfe |
| 000005 | State machine / immutabilitat de versió | Rebuig de salts d'estat i actualitzacions indegudes |
| 000006 | Triggers validació dels INSERT | Coexistència amb triggers previs i integritat referencial |
| 000007 | Rellotge DB `NOW(6)` i ordre temporal | Compatibilitat amb timestamps històrics i zones horàries |
| 000008 | Creació ledger SHA-256 de seeds | No reexecutar seeds existents sense semàntica comprovada |
| 000009 | Increment del `LOCK_VERSION` i moviment pointer | Detectar estats inicials inconsistents |
| 000010 | Cadena de `PREVIOUS_UUID_VERSION` | Validar historial quan existeix ACTIVE adoptada |
| **000011** | DROP trigger, UPDATE `LOCK_VERSION=0→1` en ACTIVE legacy, CREATE trigger | **CRÍTIC:** temporalment sense guard, i només és segura en el cas legacy exacte documentat |
| 000012 | Triggers anti-UPDATE/DELETE als events UC-010 | Revisar coexistència amb fluxos compartits de `sif_audit_event` i `operational_event` |

El codi `MigrationRunner::migrate()` fa `PDO::exec(file_get_contents($file))` i **només després** registra el SHA-256 a `sif_schema_migration`. Les operacions DDL de MySQL fan commits implícits: no es pot inferir rollback atòmic del fitxer. Si alguna sentència falla, el ledger pot quedar sense registrar el fitxer encara que una part del DDL o DML ja s'hagi aplicat.

## 2. Condicions obligatòries abans de qualsevol migració

1. **Només test/preproducció aïllada.** Comprovar identitat real de host, instància, port i base de dades; comparar-la amb el destí explícit i amb la llista de BD de producció. La variable `SIF_ENV` per si sola **NO** acredita que el DSN no apunti a producció.
2. **Restauració demostrada (UC-85).** Preparar snapshot físic/lògic complet, incloent dades, definicions de triggers, constraints i ledgers. Verificar restauració en una altra base aïllada, amb identificador d'evidència.
3. **Exclusivitat del writer i finestra controlada.** Desactivar només les mutacions de l'entorn de prova mentre s'apliquen migracions; no bloquejar ni alterar producció. No executar simultàniament dos `MigrationRunner` sobre la mateixa BD.
4. **Inventari immutable.** Conservar SHA dels SQL i head de la PR; no editar una migració ja aplicada (el runner ho rebutja). Si la migració es desplegà parcialment, **aturar-se**: no repetir a cegues `run-migrations.php`.
5. **Gate bloquejant.** Els SELECT següents han de documentar valors esperats i resultat real abans de donar permís d'execució.

## 3. Consultes preflight de només lectura

Executar en una **còpia MySQL 8 restaurada** que ja incorpori les taules UC-010 base (PR #139/#165), abans de les 12 migracions; no executar el bloc contra una base buida ni contra producció.

### A. Identitat i versió del motor

```sql
SELECT DATABASE() AS database_name, @@hostname AS mysql_host,
       @@port AS mysql_port, VERSION() AS mysql_version;
SELECT MIGRATION_FILE, SHA256, APPLIED_AT
FROM sif_schema_migration
WHERE MIGRATION_FILE LIKE '%uc010%'
ORDER BY MIGRATION_FILE;
```

**Gate:** contrastar servidor i BD amb l'inventari de l'entorn; una discrepància atura l'operació. Guardar els SHA i no corregir el ledger manualment.

### B. Declaracions abans de 000003

```sql
SELECT STATUS, COUNT(*) AS total
FROM sif_declaration GROUP BY STATUS;

SELECT COUNT(*) AS historical_active_without_approval
FROM sif_declaration
WHERE STATUS = 'ACTIVE'
  AND (APPROVED_BY IS NULL OR TRIM(APPROVED_BY) = ''
       OR APPROVED_AT IS NULL);

SELECT COUNT(*) AS statuses_outside_target
FROM sif_declaration
WHERE STATUS NOT IN ('ACTIVE', 'APPROVED') OR STATUS IS NULL;
```

**Gate:** els dos darrers comptadors han de valer **0**. La migració transforma només `ACTIVE` i imposa `CHECK STATUS='APPROVED'`; qualsevol altre estat o aprovació incompleta exigeix decisió explícita, no normalització silenciosa.

### C. Singleton i duplicats abans de 000002/000011

```sql
SELECT STATUS, COUNT(*) AS total
FROM sif_version GROUP BY STATUS;

SELECT ID, ACTIVE_UUID_VERSION, LOCK_VERSION
FROM sif_version_state ORDER BY ID;

SELECT UUID_VERSION, COUNT(*) AS activations
FROM sif_version_activation
GROUP BY UUID_VERSION HAVING COUNT(*) > 1;

SELECT (SELECT COUNT(*) FROM sif_version WHERE STATUS = 'ACTIVE') AS active_rows,
       (SELECT MAX(UUID_VERSION) FROM sif_version WHERE STATUS = 'ACTIVE') AS active_uuid,
       (SELECT COUNT(*) FROM sif_version_activation) AS activation_journal_rows,
       s.ACTIVE_UUID_VERSION, s.LOCK_VERSION
FROM sif_version_state AS s WHERE s.ID = 1;

SELECT COUNT(*) AS dangling_previous_references
FROM sif_version_activation AS a
LEFT JOIN sif_version AS v ON v.UUID_VERSION = a.PREVIOUS_UUID_VERSION
WHERE a.PREVIOUS_UUID_VERSION IS NOT NULL
  AND (v.UUID_VERSION IS NULL OR v.STATUS <> 'SUPERSEDED');
```

**Gate:** una única fila singleton `ID=1`; màxim una ACTIVE, pointer coherent amb aquella fila (o ambdues absents), cap duplicat d'activació ni referència anterior penjada. Per a `000011`, l'únic cas corregible automàticament és **pointer no NULL, LOCK_VERSION=0 i journal buit**, verificat manualment amb la ACTIVE corresponent. Altres casos: **STOP i incidència**.

### D. Integritat temporal i catàleg físic

```sql
SELECT COUNT(*) AS invalid_temporal_order
FROM sif_version_activation AS a
JOIN sif_version AS v ON v.UUID_VERSION = a.UUID_VERSION
JOIN sif_declaration AS d ON d.UUID_DECLARATION = a.UUID_DECLARATION
WHERE d.APPROVED_AT > v.ACTIVATED_AT
   OR v.ACTIVATED_AT > a.CREATED_AT
   OR v.ACTIVATED_AT IS NULL;

SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE, ACTION_TIMING,
       EVENT_MANIPULATION, ACTION_STATEMENT
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
  AND (TRIGGER_NAME LIKE '%sif_version%'
       OR TRIGGER_NAME LIKE '%sif_declaration%'
       OR TRIGGER_NAME LIKE '%uc010%')
ORDER BY EVENT_OBJECT_TABLE, TRIGGER_NAME;
```

**Gate:** no acceptar timestamps incompatibles sense documentar-ne la causa. Conservar les definicions dels triggers abans i després de la prova, especialment les proteccions immutables de `sif_declaration` i de `sif_version_state`. El SELECT de catàleg també ajuda a detectar un desplegament parcial que encara no apareix al ledger.

## 4. Proves obligatòries a l'entorn controlat

- **Base neta:** executar totes les migracions, revisar tots els ledgers i el contracte d'immutabilitat; repetir `MigrationRunner::migrate()` sense efectes secundaris.
- **Upgrade històric:** restaurar còpia anterior a PR #320, introduir escenaris permesos `ACTIVE/APPROVED` i singleton ACTIVE legacy, executar preflight i provar upgrade. No alterar manualment el contingut dels SQL aplicats.
- **Escenaris rebutjats:** declaració incompleta, status inesperat, duplicat d'activació, pointer orfe, `LOCK_VERSION` incompatible i ruptura de la cadena. La migració s'ha d'aturar **abans** de perdre proteccions, idealment via un gate automàtic que encara està **PENDENT D'IMPLEMENTAR**.
- **Fallada injectada:** simular una interrupció a `000003` i `000011` en una BD efímera, inspeccionar triggers, dades i ledger. Provar recuperació des del snapshot i documentar-ne durada i resultat. **No fer injecció de fallades en producció.**
- **Concurrència i seguretat:** dues activacions simultànies, replays idempotents, permisos/maker-checker, document immutable i evidència UC-85 del mateix entorn.
- **Tests selectius:** `php sif/tests/run-uc010-tests.php` en **BD exclusiva d'assaig**. `TestDatabase::fresh()` modifica i trunca taules de test: no apuntar mai a una BD compartida ni real.
- **E2E:** `preflight-version-governance.php`, `e2e-version-panel.php`, `e2e-version-governance-preproduction.php` en dry-run i posteriorment mode controlat només amb autorització explícita, i `verify-version-governance-preproduction.php`. Recollir sortides/versions/SHAs.

## 5. Protocol davant una fallada parcial

1. **STOP:** aturar el migrador i congelar l'estat de la còpia; no tornar-lo a executar automàticament.
2. Guardar el primer error SQL, hash del fitxer, versió del motor, posició de `sif_schema_migration` i catàleg actual de triggers i constraints.
3. Contrastar l'estat físic de cada sentència del fitxer amb el snapshot abans de decidir res; un `DROP TRIGGER` pot haver persistit encara que el `CREATE TRIGGER` fallés.
4. **Restaurar còpia comprovada** i repetir el preflight. Si cal reparar una instància real, preparar una migració additiva específica revisada i amb pla de reversió verificat, en lloc d'editar la migració anterior o falsejar el ledger.
5. Revalidar invariants, permisos, evidència i restauració; incloure l'incident a l'auditoria i a les targetes de proves.

## 6. Dictamen i dependències

**Resultat actual:** `DOCUMENTAT + CONTRAST ESTÀTIC`. **No** `VERIFICAT MYSQL`, **no** `ENTREGABLE`. Les migracions `000003` i `000011` són el primer bloqueig que cal provar/reduir. La implementació d'un gate automàtic abans d'aquestes DDL queda **pendent** i no s'ha de donar per resolta amb aquest document.

Fonts de codi: `sif/src/Database/MigrationRunner.php`, `sif/tests/Database/MigrationInfrastructureTest.php`, `sif/tests/Support/TestDatabase.php` i els 12 SQL de PR #320. Dependències: UC-010, UC-38 (config/secrets), UC-46 (cutover), UC-83 (writer), UC-85 (restauració). Workflow UC-010 sense proves executades a la branca reconciliada (failure/0 steps; [run 37889404177](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37889404177)).
