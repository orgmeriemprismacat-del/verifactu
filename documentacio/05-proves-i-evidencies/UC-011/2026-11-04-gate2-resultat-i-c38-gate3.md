# UC-011 · GATE 2 rebut, base C38 i GATE 3 — 04/11/2026

**Origen:** recompte i metadades agregats proporcionats per l'operador des de phpMyAdmin. No hi ha cap connexió MySQL feta per l'assistent, cap DDL/DML, grant nou, importació fiscal ni cutover. **Estat: candidat de preparació; NO-GO material.**

## Resultat GATE 2 corregit

| Control | Resposta rebuda | Lectura |
| --- | --- | --- |
| Índex únic de `UUID_FACTURA` | `QUALIFIED_SINGLE_COLUMN_UNIQUE_KEY` | Correcte per a l'esquema explícit `sif_dev` |
| Índex únic de `IDEMPOTENCY_KEY` | `QUALIFIED_SINGLE_COLUMN_UNIQUE_KEY` | Correcte |
| Col·lisions de nom de constraints | Resultat buit | Cap detectada en la sessió |
| `@@partial_revokes` | 0 | No impedeix comprovar el grant global quan existeix |
| Grant TRIGGER directe del compte actual | Esquema `sif_dev`: 1; global: 0 | **Permís directe d'esquema visible per a CURRENT_USER() de phpMyAdmin**; no certifica el futur compte del runner |
| Taules de dades ja existents del prefix | `aeat_submission_attempt`, `sif_version`, `sif_version_activation`, `sif_version_state`, `usoc_lifecycle_execution`, `usoc_validation_decision` | 6 BASE TABLE InnoDB; comparar DDL i estat intern |
| Taules de reclamació | `debt_claim_case`, `debt_claim_event` | ABSENT; esperat abans de la migració UC012 del prefix |
| Definicions de les 10 columnes UC011 (consulta GATE2 #1) | No hi ha resultat explícit al missatge | **No certificar el PASS sense confirmar consulta buida**; el GATE1 comprovava presència, no tipus/collation |

A diferència de la primera passada del GATE2, la nova versió comprovava explícitament l'esquema `sif_dev`. El grant `TRIGGER` de l'usuari de phpMyAdmin resulta visible. Cal repetir-lo amb la connexió efectiva del compte que executarà el PHP CLI, si és diferent.

## C38 de les quatre bases de dades

La PR #1441 s'ha integrat dins #1410; HEAD consolidat de #1410 **`802b1ec0a22ff5955bce7d61a309f103127f8b72`**. Perquè l'UC011 no depengui d'una PR estructural tancada, s'ha compost la branca UC011 #1515 sobre aquest HEAD amb commit de dos pares `52d85c1f683f5f7a834ca91a3327cec82884700d`, **105 blobs UC011 preservats, 23 canvis C38 integrats, zero solapaments de paths**. S'ha retargetat #1515 a la branca de #1410, encara DRAFT. #1410 continua DRAFT contra main.

## GATE 3: efectes materials de les set migracions predecessores

Nou diagnòstic: [`2026_11_04_uc011_sif_dev_gate3_prefix8_effects_readonly.sql`](../../../sif/database/diagnostics/2026_11_04_uc011_sif_dev_gate3_prefix8_effects_readonly.sql), cinc `SELECT` / `WITH` sense mutació:

1. Inventari de **13 columnes de base** requerides pels SQL #1–#7.
2. Existència de **4 columnes** que les migracions afegiran. Si ja existeixen amb ledger pendent, sospitar aplicació parcial i revisar recuperació.
3. Constraints, índexs i tres triggers creats/alterats a UC010/USOC/AEAT, incloent `chk_usoc_lifecycle_operation` que és prerequisit i canvia la definició.
4. **8 comprovacions de dades** abans de crear CHECKs/UNIQUE i executar l'UPDATE UC010: valors d'operació i STATUS, versió ACTIVE única, singleton, dos conjunts de duplicats i pointer ACTIVE nul. El vuitè control no és un error fatal per si mateix: si només hi ha una ACTIVE, l'UPDATE canònic pot emplenar el pointer; cal revisar-lo.
5. Motors i existència de les sis taules predecessores.

**Validació estàtica del fitxer Git:** 5/5 sentències SELECT/CTE, 13 columnes font, 4 columnes noves, 8 grups de dades, zero sentències DDL/DML i cap filtre `TABLE_SCHEMA=DATABASE()`. Encara no s'ha executat al servidor de l'operador.

## Condicions per al primer prefix 8

Les set migracions predecessores inclouen una substitució de CHECK USOC, tres triggers UC-010, UPDATE condicional de `sif_version_state`, generats UNIQUE USOC i índex AEAT, i dues taules de reclamacions. Un índex preexistent o un trigger amb el mateix nom pot indicar DDL parcial i no autoritza repeticío cega.

Després del GATE3, cal **pla canònic amb SHA + preflight físic de MigrationRunner amb credencials autoritzades + prova/replay en MySQL 8 descartable + decisió expressa sobre els efectes de tot el prefix**. La CLI `sif/scripts/apply-structure-migration-prefix.php` només funciona en PHP CLI, no via phpMyAdmin ni web públic. Si el hosting no dóna SSH, usar un cron privat autoritzat o PHP CLI local amb accés a MySQL, mantenint secrets fora del webroot.

Fins llavors no crear `historical_invoice_legacy_coverage`, no executar manualment els `INSERT .. SELECT`, no tocar `sif_schema_migration`, no produir documents nous i no importar 293 R ni 81 A no-SL. L'objectiu primer és preservar i registrar la cobertura de les 63.977 identitats SIF existents sense emetre factures noves.
