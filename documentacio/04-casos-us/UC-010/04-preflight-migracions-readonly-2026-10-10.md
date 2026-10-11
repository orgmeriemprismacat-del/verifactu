# UC-010 — Comprovació de migracions sense escriptures (2026-10-10)

> **Annex històric portat des de la PR #320 (11/10/2026).** El contingut descriu el seu tall d'auditoria, UML i disseny candidat: les migracions, triggers, serveis i gates de la #320 **no s'han integrat** per aquest port. No és prova que l'estat FINAL estigui desplegat ni autorització de producció.


**Estat:** IMPLEMENTAT A LA BRANCA CANDIDATA / PROVES UNITÀRIES SIMULADES / MYSQL 8 REAL PENDENT / NO-GO PREPRODUCCIÓ.

## Objectiu

El preflight general `preflight-version-governance.php` revisa l'estat del runtime i la configuració, però no indica de manera específica la primera migració pendent que es pot verificar abans d'executar DDL.

`sif/scripts/preflight-uc010-migration-readiness.php` és **només de lectura**. En cap circumstància invoca `MigrationRunner::migrate()`, no crea el ledger i no executa ni modifica SQL de migracions.

## Identificació del destí

L'operador ha d'identificar **tant l'esquema com la instància física MySQL 8**, i confirmar els valors per canal independent, per exemple des de phpMyAdmin de l'entorn corresponent:

```sql
SELECT DATABASE() AS expected_schema, @@server_uuid AS expected_server_uuid;
```

Execució al mateix host que té configurada la connexió SIF i amb `SIF_ENV` no productiu:

```bash
php sif/scripts/preflight-uc010-migration-readiness.php \
  --expected-schema=NOM_EXACTE_BD \
  --expected-server-uuid=UUID_REAL_DE_LA_INSTANCIA
```

No s'admeten valors implícits ni el nom de l'entorn com a substitut de l'esquema. Un nom de base correcte sobre **un servidor diferent** provoca error abans de consultar el ledger. El script CLI rebutja `SIF_ENV=production`.

## Sortida i interpretació

- `BLOCKED`: esquema/instància incorrectes (error fatal), migració aliena o SHA del ledger alterat, o guard de la **primera** migració pendent rebutjat. No aplicar cap migració.
- `READY_FOR_MANUAL_REVIEW`: integritat del ledger contrastada i guard de la primera migració pendent superat. **No significa autorització d'execució**, perquè falten backup/restauració, exclusivitat de writers i validació MySQL 8.
- `LEDGER_COMPLETE_SCHEMA_UNVERIFIED`: totes les migracions figuren al ledger amb SHA correcte; **no acredita que l'estructura física sigui correcta**. Executar `preflight-sif.php`, `preflight-version-governance.php` i proves de BD.
- `next_pending` i `pending_migrations`: inventari ordenat de migracions SQL encara no registrades. Les posteriors a la primera **no s'inspeccionen** abans de completar les dependències.
- `sql_writes_performed=false`, `production_authorized=false` s'inclouen explícitament en la sortida.

Si el ledger existeix però conté una migració desconeguda o un hash diferent de l'arxiu versionat, el resultat és **BLOCKED** abans de consultar el guard, sense corregir dades automàticament.

## Proves executades

- `sif/src/Database/Uc010MigrationReadinessInspector.php` i el CLI: `php -l` **PASS** amb PHP 8.4.24.
- `sif/tests/Unit/Uc010MigrationReadinessInspectorTest.php`: **9 PASS / 0 FAIL**, amb PDO i respostes `SELECT` simulades, amb comprovació que no s'executen sentències d'escriptura.
- Cobertura: esquema incorrecte, identificador invàlid, UUID d'instància incorrecte, estat inicial net, taula de seeds creada sense ledger, migració desconeguda, hash alterat, ledger complet i primer pendent amb migracions posteriors.
- Límit de l'execució local: `pdo_mysql` no disponible i el comportament concret del guard de la migració `000008` es va aïllar amb un substitut local equivalent. **En la PR**, la suite utilitza el `Uc010MigrationSafetyGuard` real; aquesta integració està pendent d'Actions/MySQL 8.

## Gates que continuen oberts

Sense proves MySQL 8 en BD aïllada, simulació de migració parcial, verificació de `GET_LOCK`, restauració UC-85 i E2E, **PR #320 DRAFT / NO MERGE / NO PREPROD**. El script no s'ha executat contra cap BD remota ni real.
