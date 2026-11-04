# UC-011 · PAY-DEV Cron PHP CLI verificat; inventari del runtime pendent

**Data:** 04/11/2026. **Estat:** CLI verificada, **NO-GO** d'aplicació fiscal i d'estructura.

## Prova real de Comvive aportada per l'operador

L'operador ha pujat temporalment el diagnòstic privat a `htdocs/private/uc011`, configurat **«Ejecutar un archivo PHP»** des de Tasques programades i retornat:

```json
{
  "probe": "UC011_CRON_CAPABILITY_V1",
  "php_sapi": "cli",
  "php_version": "8.4.27",
  "php_cli": true,
  "pdo_extension": true,
  "pdo_mysql_extension": true,
  "pdo_mysql_driver": true,
  "expected_flat_sif_files": {
    "autoload": true,
    "canonical_runner": true,
    "offline_plan_cli": false,
    "prefix_plan_cli": false,
    "uc011_migration_sql": true
  },
  "db_connection_attempted": false,
  "sql_executed": false,
  "migrations_executed": false,
  "secrets_read": false
}
```

La prova confirma la **capacitat** d'executar PHP CLI 8.4.27 amb `pdo_mysql` i el layout pla PAY-DEV, **no** una connexió real a `sif_dev`, permisos del compte efectiu, SHA del runtime, generació de manifest, o execució de MigrationRunner.

**Atenció operativa:** eliminar/desactivar la tasca repetitiva i retirar el probe antic i el JSON després de guardar l'evidència. No executar `run-migrations.php`, cap URL de manteniment ni cap fitxer `--execute`.

## Causa del desplegament incomplet

S'ha comparat `sif/config/pay-domain-deployment.json` amb la dependència completa de `MigrationRunner::planStructurePrefix` i les dues CLI privades:

- `scripts/plan-structure-migrations.php` i `scripts/apply-structure-migration-prefix.php` **no hi eren**.
- **19 fitxers addicionals** (`src/Database/*` PHP i manifestos JSON, incloent `StructureMigrationPlan`, `HistoricalInvoiceIdentityMigrationRecoveryGuard`, `DirectTriggerMetadataVisibility`) tampoc es transferien amb el manifest existent.
- La modificació additiva en PR #1515 incorpora **21 paths (2 CLI + 19 dependències)** al manifest de PAY-DEV, sense substituir codi d'operació, secrets, SQL fiscal, ni publicar aquests scripts a `public/`. Comprovació de preservació: el JSON anterior es recupera exactament eliminant només les 21 entrades noves. El desplegament a FTP **NO** s'ha fet des d'aquest xat.
- La declaració dins del manifest no prova que els 21 fitxers i els scripts preexistents del hosting siguin compatibles, byte-idèntics o que ja existeixin. No fer una pujada parcial incontrolada.

## Pas de verificació privada — sense MySQL

S'ha creat un **probe temporal standalone** `uc011_cron_release_inventory.php` com a artefacte de conversa (no es publica com a endpoint):

1. Pujar-lo per FTP a `/furanet/sites/pay-dev.prisma.cat/web/htdocs/private/uc011/uc011_cron_release_inventory.php`, mai sota `htdocs/public`.
2. Al Comvive, **Ejecutar un archivo PHP** i camp de fitxer `htdocs/private/uc011/uc011_cron_release_inventory.php`; triar una hora/minut concret i **eliminar la tasca després de la primera execució**.
3. Llegir només el JSON privat `htdocs/private/uc011/uc011_release_inventory_result.json` i trametre'n els camps `summary`, `migration_sql_file_count` i, si n'hi ha, els `files` amb estat `MISSING` o `DIFFERENT_REVIEW_REQUIRED`.
4. La utilitat calcula els SHA-1 de Git blob **dels bytes físics** per a 39 fitxers crítics, inclosos el runner, les dues CLI, els guards i els 8 SQL originals. Només llegeix fitxers: **no obre PDO, no llegeix secrets, no executa SQL i no modifica cap base de dades**.

Si algun core guard/SQL té un SHA diferent, STOP i preparar un paquet de desplegament coherent d'aquelles dependències; no sobreescriure a cegues els arxius existents. Si tot és qualificat, preparar offline el manifest amb el dump original privat pinat i executar exclusivament `--plan`/mode inspect del `MigrationRunner` amb el compte real. No executar cap `--execute` fins a clon MySQL 8.0.40, prova de represa, postflight i GO separat.

## Límits

- GATE 0–5 donen resultats agregats favorables, però no els 58 SHA verificats fila per fila amb el planificador canònic ni el replay real de prefix 8.
- Les 63.977 factures històriques **ja existeixen**; només falten claims tècnics. Les 293 R/81 A no-SL i 49 atribucions sense evidència són una revisió material separada.
- **No** s'ha aplicat cap DDL/DML ni reemès cap factura ni activat AEAT/TPV/SMTP.
