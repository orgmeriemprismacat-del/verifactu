# UC-001 · Persistència física, migracions i verificació de dades

**Base d'inspecció:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (29/10/2026). **Estat:** catàleg i controls preparats a PR #1414. No s'ha connectat a `sif_dev`, `sif_test`, `sif_pre` ni a `factures`, ni s'ha aplicat SQL. Aquest document no substitueix el [catàleg general de BD](../../05-bases-de-dades/) ni la consolidació transversal de migracions de WEB/INTRA/SIF/GESTIO. [ER focal UC-001](56-uml-estats-i-dades-2026-10-29.md).

## 1. Invariants de dades del nucli

| Element | Clau / restricció física inspeccionada | Responsabilitat del flux |
|---|---|---|
| `factura` | PK `ID`; UNIQUE `UUID_FACTURA`, `IDEMPOTENCY_KEY`, `NUM_VISIBLE` i `TIPUS_SERIE,ANY_FACT,NUM_SEQ` | Factura immutable, una key fiscal no pot numerar dues vegades |
| `factura_linia` | FK `UUID_FACTURA` i UNIQUE `UUID_FACTURA,ORDRE` | Línies que reprodueixen suma exacta del capçal |
| `fiscal_sequence` | UNIQUE `TIPUS_SERIE,ANY_FACT`, `LAST_NUM` sota lock | Número fiscal per sèrie/any, no any acadèmic |
| `fiscal_chain_state` | PK `ID` i singleton lògic ID=1 | Ordre fiscal i hash predecessor sota lock |
| `factura_registres` | PK `ID`, FK `UUID_FACTURA`, UNIQUE `FISCAL_ORDER` | Registre ALTA, payload congelat, hash/predecessor |
| `factura_registre_control` | `FACTURA_REGISTRE_ID` és **UNIQUE + FK**, `PREVIOUS_REGISTRE_ID` és FK opcional | Traça de registre anterior, tipus d'acció i generador |
| `fiscal_queue` | FK `UUID_FACTURA`, UNIQUE `IDEMPOTENCY_KEY` | Comanda d'AEAT derivada de factura, no resposta AEAT |
| `internal_api_request` | UNIQUE `REQUEST_ID` | Nonce HMAC separat de la clau de factura, reclamació durable autocommit |
| `payment_transaction` | UNIQUE `UUID_PAYMENT` i `IDEMPOTENCY_KEY` | Moviment econòmic inicial o independent; propietari UC-002/086 |
| `payment_allocation` | FK `UUID_PAYMENT` i `UUID_FACTURA` | Assignacions de cobrament, coherència per invoice/ledger |
| `fact_rels` | FK `UUID_FACTURA`, FK opcional `ID_FACTURA_LINIA`; source polimòrfic | Enllaç comercial/històric i visibilitat |
| `commercial_operation` | PK `UUID_OPERATION`, FK opcionals factura/payment | Cobertura comercial; ús subjecte a modalitat de canal |
| `document_job` | UNIQUE `UUID_JOB` i `IDEMPOTENCY_KEY`, FK factura, FK opcional `FACTURA_DOCUMENT_ID` | Treball idempotent per factura/tipus/versió de renderer |
| `factura_documents` | PK `ID`, FK `UUID_FACTURA`, hash fitxer | Custòdia immutable, no equivalent a PDF job |
| `web_invoice_relation_outbox` | PK i FK `UUID_FACTURA` (**0 o 1** fila per factura) | Projecció WEB eventual, un outbox per factura |
| `sif_audit_event`, `operational_event` | Estructura de control additiva | Traça d'actor, resultat, UUID i correlació; no confondre amb registre reglamentari NO VERI*FACTU |

Aquestes claus són de **migracions inspeccionades**, no fotografia de l'esquema final instal·lat. Determinades taules han rebut altres `ALTER`; comparar-les amb totes les migracions aplicables abans de signar un esquema de release.

## 2. Fonts SQL d'estructura canòniques localitzades

| Grup / fitxer | Taules o camps principals | Risc si manca en l'entorn |
|---|---|---|
| [SIF core 2026_06_02_000001](../../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql) | `factura`, línies, fiscal_sequence/chain, registres, pagos, relacions, fiscal_queue, documents | Emissió no instal·lable o fiscal incompleta |
| [Control 2026_09_15_000003](../../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) | `factura_registre_control`, `document_job`, auditoria SIF, intents AEAT, incidents, comunicació | Traces fiscals i PDF jobs indisponibles |
| [Operació comercial 2026_09_16_000004](../../../sif/database/migrations/2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql) | `commercial_operation`, party, camps fiscals additius | Cobertura comercial i qualificació incompletes |
| [Hash idempotent 2026_09_21_000007](../../../sif/database/migrations/2026_09_21_000007_add_idempotency_payload_hashes.sql) | `factura.IDEMPOTENCY_PAYLOAD_HASH`, versió hash pagament | No poder comprovar replays antics de manera segura |
| [API request replay 2026_09_29_000009](../../../sif/database/migrations/2026_09_29_000009_add_internal_api_replay_guard.sql) | `internal_api_request`, `REQUEST_ID` únic | HMAC no pot acreditar anti-replay |
| [AEAT worker state 2026_09_23_000008](../../../sif/database/migrations/2026_09_23_000008_add_aeat_flow_control.sql) | `aeat_worker_state` | Enviament serial i recuperació AEAT no acreditables |
| [WEB relation outbox 2026_10_14_000000](../../../sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_outbox.sql) | `web_invoice_relation_outbox`, `web_invoice_relation_projection_event` | Projecció WEB no segura ni recuperable |
| [Dossier decisions](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md) | Semàntica econòmica comuna | DDL tècnicament correcte però dades de negoci errònies |

**Important:** la carpeta `sif/database/migrations/` conté nombroses migracions i fitxers amb identificadors numèrics repetits però noms diferents. No ordenar-les per la part `00000N` com si fos un ID global únic ni aplicar-les cegament: s'ha de consultar el [runner/README de migracions](../../../sif/database/README.md) i l'inventari de migracions utilitzat per la infraestructura. Aquest catàleg **no prova** que tot el delta WEB/INTRA/SIF hi sigui ni que els backfills històrics s'hagin aplicat.

**Cardinalitats de control comprovades al SQL:** `factura_registre_control.FACTURA_REGISTRE_ID` és FK **i UNIQUE** en [2026_09_15_000003](../../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql). Per això el diagrama 56 es corregeix a **un registre fiscal → zero o un control associat** en aquesta relació. `web_invoice_relation_outbox.UUID_FACTURA` és PK i FK, és a dir, zero o una fila per factura; `fact_rels.ID_FACTURA_LINIA` és nullable i no imposa una línia per relació. Són propietats del DDL inspeccionat, **no** un certificat de la BD instal·lada.

### Dependència d'ordre de les tres migracions de projecció WEB

La primera fotografia d'aquest inventari mostrava únicament el SQL `2026_10_14_000000_prepare_web_invoice_relation_outbox.sql`. **La família completa té tres fitxers**: aquest preludi, `2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql` i `2026_10_14_000001_add_web_invoice_relation_outbox.sql`. El [MigrationRunner](../../../sif/src/Database/MigrationRunner.php) els ordena lexicogràficament per nom de fitxer i el [WebInvoiceRelationOutboxMigrationGuard](../../../sif/src/Database/WebInvoiceRelationOutboxMigrationGuard.php) comprova estructura i col·lació del segon preludi, no repara silenciosament una taula incompatible. La descripció contrastada i el possible risc condicional de col·lació estan a [61 — Ordre migratori i gates outbox](61-ordre-migracions-i-gates-outbox-2026-10-29.md). **No s'ha executat el runner ni s'ha llegit el ledger de cap BD real**.

El fraccionament no ha de quedar representat com una factura necessàriament única per `INSCRIPCIO`. [`commercial_course_invoice_coverage`](../../../sif/database/migrations/2026_10_11_000002_add_commercial_course_invoice_coverage.sql) té `SOURCE_TYPE,SOURCE_ID` no-únics, de manera que admet factures successives per un mateix origen. La taula [`course_payment_fiscal_allocation`](../../../sif/database/migrations/2026_10_11_000003_course_receipt_invoice_allocations.sql) té PK composta `(DS_ORDER,UUID_FACTURA)` i permet vincular un cobrament a diferents factures. **Són estructures de suport al canal especialitzat**, no autorització perquè qualsevol client de `issue.php` emeti múltiples factures indiscriminadament.

## 3. Requisits de backfill i procedència

| Font/relació | Regla de reconciliació | No fer |
|---|---|---|
| Factures històriques (UC-011) | Distingir `HISTORICAL`/`NO_VERIFACTU`/`MIGRACIO`, E_FACT i emesa abans de cobrament segons font real | No reconstruir hash fiscal oficial a partir de dades incompletes |
| `factures.factura_relacionada` i `inscripcions.FACTURA_RELACIONADA` llegades | `NULL`, `0`, buit representen absència legacy; valor invàlid → revisió/503; primera consulta SIF obligatòria | No transformar error SQL en «sense factura» |
| `fact_rels` WEB i SIF | Claus d'origen, `IDPAG`, DS_ORDER i UUID correctes; projecció WEB unida per outbox sota control | No copiar factures de nou després d'un timeout de projecció |
| `commercial_operation` i línies | Font i valors autoritatius, relacions de cobertura segons canal/fracció | No deduir una factura per inscripció sense context de cobrament |
| `payment_transaction/payment_allocation` | Assignacions i imports en cèntims, sense duplicar moviment | No emprar `issueInvoice` per «repassar» cobraments |
| `document_job/factura_documents` | Reutilitzar bytes originals hash-verified i job de la versió del renderer | No regenerar PDF històric immutable com si fos nou |
| `factura_registres`, hash i cadena | Seqüència i payload oficial congelat; registres prehistòrics no compatibles requereixen reconciliació expressa | No «arreglar» hashes silenciosament ni recalcular cadena com a backfill automàtic |

**No s'ha auditat el contingut de dumps reals en aquest xat.** El perfil de relacions legacy i l'acceptació migratòria requereixen un procés separat, sense exposar dades personals al repositori.

## 4. Comprovacions de metadades i només lectura (exemples, NO executats)

Executar només en una connexió autoritzada a una BD d'entorn controlat i amb el nom de BD comprovada, després de revisar l'schema real. Les consultes següents **no modifiquen** dades:

~~~sql
-- Versió física i esquemes presents: no pressuposa que sigui una BD segura
SELECT DATABASE() AS schema_actual, VERSION() AS mysql_version;

SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
    'factura','factura_linia','fiscal_sequence','fiscal_chain_state',
    'factura_registres','factura_registre_control','fiscal_queue',
    'internal_api_request','payment_transaction','payment_allocation',
    'fact_rels','commercial_operation','document_job','factura_documents',
    'web_invoice_relation_outbox'
  )
ORDER BY TABLE_NAME;

-- Columnes bàsiques sense revelar valors fiscals
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND (
    (TABLE_NAME = 'factura'
     AND COLUMN_NAME IN ('ID','UUID_FACTURA','IDEMPOTENCY_KEY',
                         'IDEMPOTENCY_PAYLOAD_HASH','TIPUS_SERIE','ANY_FACT','NUM_SEQ'))
    OR (TABLE_NAME = 'factura_registres'
     AND COLUMN_NAME IN ('FISCAL_ORDER','HASH_FACT','HASH_FACT_ANT','PAYLOAD_JSON'))
  )
ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- Restriccions declarades; noms reals versus pressupòsits
SELECT TABLE_NAME, CONSTRAINT_NAME, CONSTRAINT_TYPE
FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('factura','factura_registres','fiscal_queue',
                     'document_job','internal_api_request')
ORDER BY TABLE_NAME, CONSTRAINT_NAME;
~~~

**Abans de diagnosticar registres:** comparar el manifest real de migracions aplicades, els `SHOW CREATE TABLE` i les dades migrades autoritzades. Les consultes de contingut s'han de dissenyar segons les restriccions de privacitat, i publicar només nombres agregats/anomalies sanejades.

## 5. Reconciliació de migracions per entorn (taula a emplenar amb evidència real)

| Entorn | Font de dades | Esquema correcte / hash migra | Backfill històric | Smoke idempotència i ALTA | Estat |
|---|---|---|---|---|---|
| SIF-DEV | `sif_dev` | NO VERIFICAT EN AQUESTA AUDITORIA | NO VERIFICAT | NO EXECUTAT | PENDENT |
| SIF-TEST | `sif_test` | NO VERIFICAT EN AQUESTA AUDITORIA | SINTÈTIC, NO INSPECCIONAT | NO EXECUTAT | PENDENT |
| SIF-PRE | `sif_pre` | NO VERIFICAT EN AQUESTA AUDITORIA | NO VERIFICAT | NO EXECUTAT | PENDENT |
| SIF-PROD | `factures` | NO VERIFICAT / no autoritza canvis | NO VERIFICAT | NO EXECUTAT | NO APLICAR DDL SENSE RELEASE |
| WEB-DEV | `web_dev` | Projecció `fact_rels` a conciliar amb SIF | NO VERIFICAT | NO EXECUTAT | PENDENT |
| INTRA-DEV | `intra_dev` | Lectura i permisos, no numeració fiscal | NO VERIFICAT | NO EXECUTAT | PENDENT |

Aquesta taula no diu que siguin esquemes buits: els estats només indiquen que **aquesta passada documental no n'ha llegit les dades**. Les migracions i deltes de WEB/INTRA que s'estan consolidant en altres fronts no es redefineixen a UC-001.

## 6. Criteri de tancament

Un ER final exigeix: SQL complet aplicable, índexs/FKs revisats, evidència d'aplicació per entorn i reconciliació de backfills. La matriu fiscal i l'API han d'apuntar a aquests SHA SQL i als tests de cobertura. Fins aleshores, **el nucli està documentat estructuralment, però l'efectivitat de les migracions i dades continua NO VERIFICADA**.

No modificar el codi emissor ni recomputar factures/seqüències com a part d'aquesta consolidació.
