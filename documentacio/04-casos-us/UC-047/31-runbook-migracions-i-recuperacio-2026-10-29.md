# UC-047 — Runbook documental de migracions, activació i recuperació (29/10/2026)

> **Document de preparació, NO ordre d'execució.** Codi auditat `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. No s'han aplicat SQL, canviat credencials, iniciat worker/cron, activat flags ni executat FTP. Fer aquest recorregut únicament amb una ordre operativa separada i evidència d'entorn. Per a arquitectura general de PAY: [ENVIRONMENTS](../../../sif/config/ENVIRONMENTS.md); per a migració WEB/INTRA global reutilitzar el seu front de migracions; aquest document **no** substitueix l'inventari complet de les quatre BD.

## 1. Delimitació d'entorns i propietat

| Entorn | SIF esperat | WEB esperada per l'escriptor UC-047 | Autorització del codi |
| --- | --- | --- | --- |
| DEV | `sif_dev` | `web_dev` | Possible amb configuració i verificació |
| TEST | `sif_test` | `sif_legacy_test` (**fixture**, no WEB TEST oficial) | Possible en sandbox segregat |
| PRE | `sif_pre` | `web_pre` | Possible després d'acceptació DEV |
| PROD | `factures` | `gestio` / futura `web` | **Connector i CLI UC-047 NO habilitats**, cap GO per aquest runbook |

**Sessions separades**: connexió SIF fiscal; lector WEB `SIF_LEGACY_DB_*`; writer WEB dedicat per les variables `SIF_UC047_WEB_WRITE_DSN`, `_USER`, `_PASSWORD`. `SIF_UC047_WEB_WRITE_ENABLED=1` només a un entorn autoritzat després dels gates. Ni el reader ni el writer han d'accedir a les BD de producció des de DEV. El writer necessita permisos mínims per modificar només els resums autoritzats; els permisos físics **no** han estat comprovats aquí.

## 2. Migracions de dades i ordre de dependències

| Ordre proposta | Servidor | SQL versionat | Efecte i nota |
| --- | --- | --- | --- |
| 0 | Ambdós | DDL de base `factura`, `payment_transaction`, `fact_rels`, `inscripcions`, `regal` | Precondició: estructura i motors originals compatibles; no crear-los amb aquest runbook |
| 1 | SIF | [000047 journal](../../../sif/database/migrations/2026_10_16_000047_add_legacy_summary_projection_journal.sql) | Crea `sif_legacy_summary_projection`, `_item`, `_event`; FKs internes cap a factura, payment_transaction i journal |
| 2 | SIF | [000048 revisions](../../../sif/database/migrations/2026_10_16_000048_add_legacy_summary_revisions.sql) | Crea `sif_legacy_summary_revision`; afegeix `SUPERSEDED_BY` al journal |
| 3 | WEB | [000047 state/history](../../../web/database/migrations/2026_10_16_000047_add_sif_summary_state.sql) | Crea `sif_legacy_summary_state` i `sif_legacy_summary_history` amb InnoDB; sense FK entre SIF i WEB |
| 4 | PAY/WEB | Manifest/paquet construït per altra fase | Només quan els tres SQL siguin comprovats i els permisos/host separats; no equiparar manifest a DDL executat |
| 5 | DEV/PRE | Activació condicionada i validació | Gate `SIF_UC047_WEB_WRITE_ENABLED` literal `1`, amb captures i proves reals autoritzades |

**Idempotència de DDL:** les sentències `CREATE TABLE IF NOT EXISTS` no resolen diferències de columnes d'una taula prèvia. A més, `000048` inclou `ALTER TABLE ... ADD COLUMN SUPERSEDED_BY` **sense** `IF NOT EXISTS`: executar-lo dues vegades pot fallar. Consultar l'estat i historial de migracions de l'entorn **abans** de plantejar l'aplicació; no repetir ni automatitzar cegament, ni preparar un `DROP` com a rollback.

### Inspecció prèvia de només lectura (plantilla; NO executada)

Els exemples següents s'han d'executar **per separat** a la connexió del servidor corresponent, mai fent JOIN entre servidors. No incloure credencials ni dades reals al dossier.

```sql
-- Per a SIF DEV amb la connexió correcta; no modifica dades:
SELECT DATABASE() AS schema_actiu;
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('factura','payment_transaction',
    'sif_legacy_summary_projection','sif_legacy_summary_projection_item',
    'sif_legacy_summary_projection_event','sif_legacy_summary_revision')
ORDER BY TABLE_NAME;
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('sif_legacy_summary_projection','sif_legacy_summary_revision')
ORDER BY TABLE_NAME, ORDINAL_POSITION;
```

```sql
-- Per a WEB DEV amb la seva pròpia connexió; no modifica dades:
SELECT DATABASE() AS schema_actiu;
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('inscripcions','regal',
    'sif_legacy_summary_state','sif_legacy_summary_history')
ORDER BY TABLE_NAME;
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('sif_legacy_summary_state','sif_legacy_summary_history')
ORDER BY TABLE_NAME, ORDINAL_POSITION;
```

No n'hi ha prou amb comprovar que la taula existeix: verificar `ENGINE=InnoDB`, tipus de PK/FK, `PROJECTION_KEY` de 64 caràcters, `VERSION_NO`, `SNAPSHOT_HASH`, `LAST_ERROR_CODE`, compatibilitat de collation per a les FKs locals i l'absència d'índexs/columnes duplicats o migracions parcials. No hi ha cap backfill fiscal autoritzat per UC-047.

## 3. Activació OFF/ON i riscos de release

**OFF per defecte:** la ruta preexistent pot continuar projectant resums legacy per alguns canals. **Això no garanteix** que hi hagi estat estructurat/versionat ni journal. El resum legacy és compatibilitat, no autoritat econòmica.

**ON opt-in:** el processador Redsys comprova que hi ha resultat SIF confirmat i writer independent abans de la projecció; el nou circuit crea revisions i checkpoints. Els adaptadors UC-002/023 requereixen addicionalment el gate específic `SIF_UC002_AFTERCOMMIT_SUMMARY_ENABLED` o `SIF_UC023_AFTERCOMMIT_SUMMARY_ENABLED`. No habilitar una d'aquestes opcions per inferència del gate general.

**Examen del manifest:** `sif/config/pay-domain-deployment.json` a main, blob `34d61d581f9551cfc0fb0440ea9690e6b069e158`, declara `src/Database/Uc047LegacyWebWriterConnection.php` a `sifFiles` i `inc/SifLegacySummaryReader.php` a `webFiles`; la presència literal del SQL WEB no s'ha confirmat com a part d'aquestes llistes. Pot tenir un canal de migració separat. Verificar el builder real, la llista de rutes destinació, el SQL necessari i el resultat físic; no copiar un SQL a una llista de PHP de release sense revisar el contracte del builder.

**NO-GO fins a:** permisos WEB/SIF, aïllament, 3 migracions comprovades, checkout complet, suite offline de SHA nou, processador real, validació de dues sessions i fallada entre commits, proteccions UC-130, reintents DS_ORDER, prova E2E en DEV i revisió formal del cutover. Les proves de PHP offline registrades el 26/10 **no** substitueixen cap d'aquestes comprovacions.

## 4. Recuperació després de fallada

1. **Identificar el fet original**: `UUID_FACTURA`, `UUID_PAYMENT` (si n'hi ha), `PROJECTION_KEY`, número/estat i fonts autoritzades, des de SIF. No invocar `issueInvoice()` ni `registerPayment()` per arreglar un resum.
2. **Inspeccionar** amb la CLI privada `recover-legacy-summary.php --projection=HASH` **sense `--apply`**, només a l'entorn admès. Examinar `status`, `attempts`, `last_error_code`, `relations` i `recent_events` (màxim 100).
3. **Classificar**: `RETRY` si dependència transitori; `REVIEW_REQUIRED` quan cal reconciliació humana; `PENDING` si intent interromput; `VERIFIED` revalidable; `SUPERSEDED` remet a una clau nova. Una factura pot necessitar refresc per UUID fins i tot si no hi ha cap journal inicial.
4. **Verificar origen i target**: factura/assignacions `CONFIRMED` i `fact_rels` SIF; `state/history` WEB; versió i hash del resum. Les notes de `OBSERVACIONS` no són prova de cobrament vigent.
**No confondre una consulta WEB correcta amb conciliació completa:** si `state` existeix però falten `history`, el cursor de revisió o l'ACK del journal SIF, `SifLegacySummaryReader::read()` no comprova totes aquestes proves. Abans de qualificar una reparació com a verificada, contrastar l'evidència del journal i els registres d'història/cursor mitjançant els mecanismes de conciliació UC-053/082 i el contracte versionat. No inferir `VERIFIED` del booleà `paid()`.

5. **Demanar autorització operativa** per a `--apply` o `--reopen --actor=... --reason=...`; el codi obliga a l'actor i el motiu però la justificació de negoci/ACL també s'ha de conservar. No demostrar una reparació pel sol retorn `exit 0`: revisar postcondicions WEB i journal.
6. Si no hi ha `PROJECTION_KEY` durable o hi ha canvis posteriors d'estat, usar el procediment de `refresh-legacy-summaries.php --invoice=UUID` (inspecció sense `--apply` per defecte) segons autorització; no modificar la factura.
7. Documentar ID de l'incident, SHA de codi, noms de BD, timestamps, fonts afectades, comprovacions, actor/motiu i evidència sense dades sensibles. Derivar divergències irreconciliables a UC-053 i dependències UC-002/023/058.

### Matriu d'aturada/recuperació

| Moment de caiguda | El que pot persistir | Recuperació prevista | Prova requerida |
| --- | --- | --- | --- |
| Abans del primer journal | Factura/pagament SIF, potser cap cursor | `refresh --invoice` des del SIF real | Crash pre-journal |
| Després de `beginAttempt`, abans de WEB | Journal PENDING, WEB no aplicat | Revisar/reintentar mateix fet | Crash post-journal |
| Durant la transacció WEB | Rollback WEB, journal sense VERIFIED | Reexecutar després de reparar dependència | Connexió/rollback real |
| Després de COMMIT WEB, abans d'ACK SIF | WEB actualitzat, journal no terminal | Revalidar `state/history`; idempotència | ACK perdut + duplicat |
| Després d'un conflicte de fonts | REVIEW_REQUIRED | Reconciliació i `reopen` justificat | Conflicte 409 |
| Després d'una revisió nova | Versió actual superior; antiga possible SUPERSEDED | Continuar sobre l'estat vigent, mai retrocedir | Dues sessions i cursors |
| Fallada de REFUND posterior | Nou estat SIF amb WEB antic | Refresc confirmat per UUID | REFUNDED/PARTIALLY_REFUNDED |

## 5. Backout, conservació i criteris d'acceptació

- **Aturar activació**: tornar el gate UC-047 a OFF (operació subjecta a autorització d'entorn). No executar deletes de factures ni del ledger. El gate OFF no desfà les projeccions versionades ja confirmades.
- **No revertir DDL destruint historial**: en SIF i WEB poden existir peticions, estats i esdeveniments útils per a l'auditoria; qualsevol canvi físic posterior requereix nova migració/decisió i revisió d'impacte.
- **No enganyar el consumidor**: si el resum estructurat està incomplet/corrupt, el lector WEB retorna 409/503 i no pot presentar un pagament llegat com a actual.
- **Registre de validació**: evidència de DDL/connexions per entorn, hash d'arbre/manifest/commit, execució PHP, MySQL8, 2 sessions, fallades i recuperació; signatura d'acceptació explícita del responsable de release.
- **Separació funcional**: ni declaració responsable del SIF global ni enviament de registres AEAT/QR formen part de la migració UC-047; aquestes evidències provenen dels seus mòduls compartits.

**Seguiment del NO-GO físic:** [issue #1142](https://github.com/orgmeriemprismacat-del/verifactu/issues/1142). **Proves requerides:** [matriu específica](32-matriu-proves-i-evidencies-2026-10-29.md).
