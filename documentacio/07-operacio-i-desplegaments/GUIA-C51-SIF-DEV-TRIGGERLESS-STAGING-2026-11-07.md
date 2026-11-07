# C51 / SIF-DEV — preparació sense triggers (07/11/2026)

## Objectiu i límits

Aquesta és una **continuació controlada de la PR #1410**, no un C54 ni un nou ledger. L'executor [`sif/scripts/c51-triggerless-structure-stage.php`](../../sif/scripts/c51-triggerless-structure-stage.php) és un complement CLI de **schema-only**: no executa `CREATE/DROP TRIGGER`, `UPDATE/INSERT/DELETE`, seeds ni escriu a `sif_schema_migration`. Reutilitza les 149 fonts i els 53 CHECKs del catàleg pinat, més els 8 del dashboard. No altera les factures ni els pagaments.

**NO acredita el C51 complet ni habilita UC011/AEAT.** Els controls UC010 i els triggers del hold de `fiscal_sequence` continuen pendents. L'estructura sense aquestes garanties no és equivalent al contracte fiscal canònic.

## Punt de partida precís

- `sif_dev`, UUID MySQL `3d870c36-e324-11e4-9158-002590e1d9aa`, versió 8.0.40.
- Ledger: **59** registres, 58 de baseline + `2026_10_02_000033_allow_usoc_course_change_execution.sql` (sha validat).
- 169 taules; checkpoint C51 `resume-064` i resultat C52R conservats en evidència privada.
- Branca `feat/4bd-migracions-incrementals-2026-10-29`; **no desplegar un ZIP diferent com si fos el runtime pinat de C51**. Afegir només el nou script al mateix checkout/kit C51 verificat.
- **SIF_ENV=development**, i variables privades `SIF_DB_DSN`, `SIF_DB_USER`, `SIF_DB_PASSWORD`. Cap credencial dins del GitHub.

## Ús segur amb el selector PHP CLI del hosting (sense SSH)

La ruta de l'script és **privada**, sota `sif/scripts`, fora del DocumentRoot `public/`. El selector ha d'executar PHP **CLI** i poder capturar stdout/stderr; mai obrir el fitxer via `https://pay-dev.prisma.cat`.

**1. Preflight / pla únic (sense DDL):**

Seleccionar el PHP `sif/scripts/c51-triggerless-structure-stage.php` al selector PHP CLI, amb `C51_TRIGGERLESS_MODE=plan` (o sense paràmetres ni variable, perquè `plan` és el predeterminat). Desar el JSON en espai privat i revisar la clau `sha256` del pla. Si el procés s'atura a `STOPPED_REVIEW_REQUIRED`, **no executar APPLY**: indica divergència física, dates/proteccions/permís o fitxers.

L'inspector bloqueja abans del primer DDL si el servidor, les 149 fonts SHA, els 59 assentaments o una clàusula CHECK existent divergeixen, o si hi ha files incompatibles amb un nou CHECK.

**2. Aplicació només després de revisar el pla i fer còpia de seguretat:**

Aturar escriptors DEV i els processos que utilitzen el SIF; conservar la prova d'aturada. Configurar **només al perfil privat del procés CLI**:

```text
C51_TRIGGERLESS_MODE=apply
C51_TRIGGERLESS_PLAN_SHA256=<sha256 real del JSON de plan>
C51_TRIGGERLESS_CONFIRM=APPLY_C51_TRIGGERLESS_SCHEMA_ONLY_WITHOUT_LEDGER
C51_TRIGGERLESS_WRITERS_QUIESCED=YES
```

Seleccionar el mateix PHP **una sola vegada**. Verifica de nou el pla i usa **el mateix bloqueig MySQL que MigrationRunner**, agrupa els CHECKs per taula i només executa els `ALTER TABLE` que manquin. En cas d'error, guardar stderr i aturar-se. MySQL DDL té commits implícits: **no repetir APPLY amb el SHA antic ni inventar rollback**. Cal regenerar un pla físic després d'una interrupció.

**3. Resultat:**

`SCHEMA_ONLY_STAGED` significa que els CHECKs i els amples revisats han quedat reconciliats en aquell instant, **no que s'hagin registrat les 149 migracions**. El ledger ha de continuar en 59. `ready_for_uc011=false` és obligatori fins a resoldre les garanties de numeració/immutabilitat.

## Què NO fer

- No executar en web ni publicar l'script a `public/`.
- No introduir els `--apply` de C51 canònic que creen triggers; no saltar el guard.
- No recrear taules, desactivar FK/unique, marcar artificialment el ledger o executar seeds.
- No començar la migració fiscal històrica UC011 ni alliberar escriptors fiscals perquè existeixi una taula de hold buida.
- No afirmar `full_149_verified` o `schema_only_full_contract_verified` sense les postcondicions corresponents.

**Decisió:** [DEC-MIGRACIO-C51-SIF-TRIGGERLESS-STAGING-2026-11-07-01](../../00-control/01-governanca/DEC-MIGRACIO-C51-SIF-TRIGGERLESS-STAGING-2026-11-07-01.md). Les dades WEB/GESTIO/INTRA del paquet C51 mantenen llurs migradors i approvals independents.
