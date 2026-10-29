# UC-001 — Ordre real de migracions, compatibilitat UUID i cobertura fraccionada

**Tall de codi verificat:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (29/10/2026). **Àmbit:** auditoria **exclusivament documental** de les migracions SIF que afecten l'emissió UC-001 i la projecció WEB; **cap SQL executat**, ni migració aplicada, ni esquema del servidor examinat. Complementa [59 — dades i migracions](59-bd-migracions-i-traçabilitat-2026-10-29.md), [56 — ER focal](56-uml-estats-i-dades-2026-10-29.md) i el front transversal de migracions. **No** substitueix un runbook d'implantació ni ordena aplicar les migracions.

## 1. Fonts de veritat contrastades

- [MigrationRunner.php](../../../sif/src/Database/MigrationRunner.php): obté `migrations/*.sql` amb `glob()` i `sort(SORT_STRING)`; valida el ledger `sif_schema_migration(MIGRATION_FILE,SHA256)` abans de DDL pendent, protegeix l'execució amb `GET_LOCK` per esquema, i no declara aplicat un fitxer amb execució fallida.
- [WebInvoiceRelationOutboxMigrationGuard.php](../../../sif/src/Database/WebInvoiceRelationOutboxMigrationGuard.php): `assertBefore`/`assertAfter` sobre la migració `2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql`. Comprova `factura.UUID_FACTURA` i l'estructura de les taules outbox, InnoDB, tipus i nul·labilitat de columnes, charset/collation de `UUID_FACTURA`, `ascii_bin` del lease, índexs i FKs `RESTRICT`/`NO ACTION`. Amb dades divergents **rebutja**, no reescriu.
- [MigrationRunner::inspect()](../../../sif/src/Database/MigrationRunner.php): comprova ledger, hashes i part de la forma d'esquema, però és una operació a executar en la BD objectiu. La presència del mètode en GitHub no acredita un resultat real de PRE/PROD.

## 2. Tres fitxers SQL — tots al mateix ordre lexicogràfic

| Ordre | Migració versionada | Objectiu declarat | Precaució |
|---|---|---|---|
| 1 | [`2026_10_14_000000_prepare_web_invoice_relation_outbox.sql`](../../../sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_outbox.sql) | Crea `web_invoice_relation_outbox` i `web_invoice_relation_projection_event` si manquen, amb UUID `utf8mb4_unicode_ci` | Té tipus de UUID explícit; requereix compatibilitat amb el pare `factura.UUID_FACTURA`; no és universal per a qualsevol charset |
| 2 | [`2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql`](../../../sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql) | Llegeix charset/collation **reals** de `factura.UUID_FACTURA` i genera DDL `CREATE IF NOT EXISTS` de manera dinàmica; el guard comprova forma abans/després | No modifica ni converteix una taula preexistent; si té UUID incompatible, falla de manera explícita |
| 3 | [`2026_10_14_000001_add_web_invoice_relation_outbox.sql`](../../../sif/database/migrations/2026_10_14_000001_add_web_invoice_relation_outbox.sql) | Fitxer històric immutable de creació original amb UUID `ascii_bin` i `CREATE IF NOT EXISTS` | Quan la taula existeix com a resultat dels preludis, esdevé no-op quant a creació; no canviar-ne bytes/hash per «arreglar» retrospectivament una implantació |

**Important:** el primer preludi s'executa **abans** del preludi dinàmic. Per tant, si el pare `factura.UUID_FACTURA` no és compatible amb `utf8mb4_unicode_ci` en un esquema concret, el primer `CREATE` podria fallar abans d'arribar al segon. Això és un **risc condicional de compatibilitat**, no una afirmació que el problema existeixi en les BD de PrisMa. Cal comprovar el tipus real i el ledger abans del desplegament. El disseny busca preservar els fitxers històrics i evitar mutacions de dades.

## 3. Què garanteix i què no garanteix el runner

**Inspeccionat al codi:** `MigrationRunner` recorre tots els fitxers SQL ordenats lexicogràficament; un número de seqüència repetit no provoca col·lisió per si mateix perquè la clau de ledger és **el nom complet del fitxer**. Comprova el SHA-256 de cada migració que ja consta aplicada i es nega a continuar si aquell fitxer ha canviat o desaparegut. Una fallada del DDL no es pot desfer de manera general amb rollback MySQL, i el runner adverteix que el lock de sessió no fa atòmiques les migracions multipart.

**No garantit:** que `CREATE IF NOT EXISTS` equivalgui a esquema compatible; que una migració incompleta hagués deixat les dues taules en el mateix estat; que una migració passada al ledger demostri backfill de `web.fact_rels`; que un commit de Git equivalgui a haver aplicat DDL en `sif_dev/sif_test/sif_pre/factures`; que el worker WEB estigui habilitat. **No** considerar GO fins a comprovar-ho per entorn.

## 4. Comprovacions de només lectura abans d'habilitar l'outbox

Les consultes següents són **documentals, no executades**. Cal revisar permís SELECT i l'esquema exactament seleccionat. No exposen factures ni dades personals:

~~~sql
SELECT DATABASE() AS database_selected, VERSION() AS mysql_version;

SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('factura','web_invoice_relation_outbox',
                     'web_invoice_relation_projection_event','sif_schema_migration')
ORDER BY TABLE_NAME;

SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,
       CHARACTER_SET_NAME,COLLATION_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('factura','web_invoice_relation_outbox',
                     'web_invoice_relation_projection_event')
  AND COLUMN_NAME IN ('UUID_FACTURA','LEASE_TOKEN','STATUS',
                      'ATTEMPTS','NEXT_ATTEMPT_AT','LEASE_UNTIL')
ORDER BY TABLE_NAME,COLUMN_NAME;

SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('web_invoice_relation_outbox',
                     'web_invoice_relation_projection_event')
ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX;

SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,
       REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('web_invoice_relation_outbox',
                     'web_invoice_relation_projection_event')
  AND REFERENCED_TABLE_NAME IS NOT NULL
ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION;
~~~

Per consultar el ledger **només si la taula existeix**, amb autorització i noms verificats:

~~~sql
SELECT MIGRATION_FILE, SHA256, APPLIED_AT
FROM sif_schema_migration
WHERE MIGRATION_FILE LIKE '2026_10_14_0000%web_invoice_relation%'
ORDER BY MIGRATION_FILE;
~~~

La consulta de ledger revela noms i hashes de migració, no contingut de factures; **SHA256 del ledger s'ha de comparar amb el hash dels bytes del fitxer original al release**, no amb el blob SHA-1 de GitHub. No utilitzar l'absència de taula al ledger per esborrar, reconstruir o repetir DDL amb dades reals sense runbook.

## 5. Cobertura fraccionada: NO exigir unicitat de factura per inscripció

[\`2026_10_11_000002_add_commercial_course_invoice_coverage.sql\`](../../../sif/database/migrations/2026_10_11_000002_add_commercial_course_invoice_coverage.sql) crea `commercial_course_invoice_coverage` amb `UUID_FACTURA` PK i `ISSUANCE_KEY` UNIQUE, però `SOURCE_TYPE,SOURCE_ID` és **índex NO UNIQUE**. Les fraccions legítimes poden generar successives factures per la mateixa inscripció; el ledger descriu cobertura monetària, no unicitat 1:1 d'inscripció. El comentari de la migració assenyala que `commercial_operation.UUID_FACTURA` és la projecció **de la primera** factura per compatibilitat legacy, no un camp que s'hagi de sobreescriure amb cada fracció.

[\`2026_10_11_000003_course_receipt_invoice_allocations.sql\`](../../../sif/database/migrations/2026_10_11_000003_course_receipt_invoice_allocations.sql) defineix `course_payment_fiscal_allocation` amb PK composta `(DS_ORDER, UUID_FACTURA)` i FKs a `course_payment_fiscal_link` i `factura`. Permet distribuir un cobrament verificat entre factures del mateix rebut. **No** deduir una única factura per DS_ORDER, matrícula, `IDPAG` o receptor sense revisar UC-003/014/023/088.

**Dependències:** funcions especialitzades de [InvoiceService](../../../sif/src/Service/InvoiceService.php) (`issueCourseInstallmentInvoice`, `settleRecipientScopedConfirmedReceipt`, `settleSharedConfirmedReceipt`) i migracions del productor comercial. Aquests subfluxos no s'han validat en hosting en aquesta auditoria documental.

## 6. Gate documental i operatiu

| Punt | Criteri | Evidència d'aquesta passada |
|---|---|---|
| Ordre migratori | Identificar els 3 SQL i l'ordenació real del runner | **Contrast estàtic PASS** |
| SHA històrics | Preservar noms i bytes, comparar ledger del servidor | **NO EXECUTAT EN BD** |
| Compatibilitat UUID | Coincidència exacta de `CHAR(36)`, charset/collation i FKs | **Guard inspeccionat, BD NO VERIFICADA** |
| Projecció eventual | Outbox commit SIF, worker WEB postcommit | **Arquitectura al codi, E2E NO EXECUTAT** |
| Fraccionament | Índex source NO UNIQUE i model multi-factura | **DDL contrastat, comportament E2E depèn d'altres UC** |
| Execució de SQL | Migracions aplicades correctament a cada entorn | **NO EXECUTAT** |

**Veredicte:** aquesta nota completa el **mapa de dependències i condicions** de migració, però no certifica cap instal·lació. És una addenda a l'informe 59; el front transversal de migracions manté l'autoritat sobre scripts, deltes i procediments de desplegament. No crear-hi canvis de DDL competidors.
