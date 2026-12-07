> **CONTROL DE VIGÈNCIA — 07/12/2026 · CORR-DADES-WEB-SIF-2026-10-14-01:** [estat de migració, conciliació i writer](ESTAT-MIGRACIO-HISTORICA-I-SYNC-WEB-SIF-2026-10-14.md). La càrrega inicial de `WEB.fact_rels` està feta segons la responsable i el dump DEV del 13/10 ja estava poblat; no repetir la importació ni aplicar bootstrap sobre dades existents. La conciliació històrica (cobertura, integritat, origen, UUID, duplicats i `SYNC_STATE`) és un front separat i no acreditat íntegrament. El writer de noves factures i rectificatives de la [PR #838](https://github.com/orgmeriemprismacat-del/verifactu/pull/838) es va fusionar el 15/10/2026; codi present a main, activació i proves reals per entorn no acreditades en aquesta revisió. **SUPERADA PER aquesta actualització** la lectura de les afirmacions antigues de càrrega inicial pendent o writer absent/no integrat. El cos inferior és una fotografia datada; no s'anul·len els riscos, contractes o controls vigents. No fer `VERIFIED` massiu, no inferir cobertura completa ni autoritzar desplegament.

# WEB.fact_rels — escriptura postcommit d'emissions noves i rectificatives

Data: 14/10/2026. **Implementació candidata, no prova de desplegament.**
Substitueix únicament la situació *sense writer executable* descrita a
[UC011-WEB-FACT-RELS-PROJECCIO-CANDIDATA-2026-10-12.md](UC011-WEB-FACT-RELS-PROJECCIO-CANDIDATA-2026-10-12.md).
**No substitueix** la lectura històrica conservadora ni converteix les migracions en VERIFIED.

## Contracte confirmat

- WEB.fact_rels representa **grup FACTURA_RELACIONADA ↔ SIF_UUID_FACTURA**;
  TIPUS_DOCUMENT és **INVOICE / RECTIFICATIVA**, mai `RECTIFICATION`.
  FORMA_PAGAMENT queda NULL. No hi ha cap relació per línia a WEB.
- SIF.fact_rels és la font de veritat de **SOURCE_TYPE, SOURCE_ID,
  ID_FACTURA_LINIA, RELATION_TYPE i visibilitat**. Cap nou enllaç WEB no
  concedeix drets de consulta individual; cal autorització per origen al SIF.
- Les rectificatives llegeixen `factura_rectificacio` i els orígens SIF de la
  factura original per resoldre **el grup del document**. No dupliquen
  `INSCRIPCIO`, no inventen `ID_FACTURA_LINIA`, no propaguen drets
  d'alumne, no fan una devolució ni una nova factura.
- Per factures sense cap origen `INSCRIPCIO` explícit (p. ex. REGAL
  no bescanviat), la projecció és `SKIPPED`, sense inventar inscripció.
  Si existeix origen però WEB no té grup fiable: `REVIEW_REQUIRED`.
- En revisar anys i entitats s'admet `ENTITAT = NULL` per inscripció
  particular, però mai es fusiona silenciosament amb una entitat no nul·la.
- No hi ha `UPDATE` de `FACTURA_RELACIONADA`, UUID o clau històrica;
  un enllaç existent compatible es reutilitza. `PENDING → VERIFIED`
  només per la **factura nova comprovada individualment**. Un enllaç
  `REVIEW_REQUIRED` existent es respecta. Cap `UPDATE` massiu de l'històric.

## Durabilitat i concurrència

1. `InvoiceRepository::createInvoiceGraph()` guarda l'event a
   `SIF.web_invoice_relation_outbox` **dins de la mateixa transacció fiscal**
   després de `SIF.fact_rels`, quan `SIF_WEB_FACT_RELS_OUTBOX_ENABLED=1`.
   Si la transacció SIF falla, tant factura com event es fan ROLLBACK.
2. El worker CLI pren un event amb `FOR UPDATE SKIP LOCKED`, token aleatori,
   180 segons de lease i recuperació si el worker cau.
3. Només després del commit SIF valida factura emesa (`ISSUED`, o `RECTIFIED` si la factura original ja ha estat rectificada), origen i línia fiscal,
   membres WEB amb `FOR UPDATE`, absència de reutilització de grup
   entre anys/entitats i claus idempotents. Cal aïllament
   **REPEATABLE READ** i índex WEB `idx_insc_fact_rel`.
4. Escriu tots els grups d'una mateixa factura en **una única transacció WEB**;
   consulta també el parell existent `(grup,UUID)` amb claus històriques
   desconegudes, la clau `web-sif-group-v1:` i la SHA-256 anterior
   `SIF|WEB|FACT_RELS|V1|`. En divergència: ROLLBACK i revisió.
5. `DONE`, `RETRY`, `REVIEW_REQUIRED` i `SKIPPED` es registren al SIF.
   Cada resultat de lease confirmat deixa un
   `web_invoice_relation_projection_event` immutable (codi, no PII).
   Una caiguda **després del commit WEB però abans del resultat SIF** fa
   reintent del mateix UUID i no pot provocar una altra emissió.
6. `RETRY` té backoff creixent amb màxim de 3600 segons.
   `REVIEW_REQUIRED` és terminal fins a una reconciliació humana
   **documentada**; no transformar un conflicte en un èxit.

## Activació després de desplegar el codi

**Ordre obligatori:**

1. Aplicar la migració additiva
   `sif/database/migrations/2026_10_14_000001_add_web_invoice_relation_outbox.sql`
   a la BD SIF corresponent. **Sense backfill ni TRUNCATE.**
2. Confirmar que WEB té `inscripcions.FACTURA_RELACIONADA`,
   `ANY`, `ENTITAT`, l'índex `idx_insc_fact_rel` i la taula
   `fact_rels` amb `INVOICE/RECTIFICATIVA`, `SYNC_STATE` i clau
   idempotent única. No executar els scripts de creació WEB de zero
   damunt de dades ja migrades.
3. Configurar en fitxer privat o entorn del worker:
   `SIF_ENV`, `SIF_DB_DSN`, `SIF_DB_USER`,
   `SIF_DB_PASSWORD`, `WEB_BRIDGE_WRITE_DSN`,
   `WEB_BRIDGE_WRITE_USER`, `WEB_BRIDGE_WRITE_PASSWORD`.
   Parelles admissibles: `sif_dev/web_dev`,
   `sif_test/web_test` (si existeix), `sif_pre/web_pre`,
   `factures/web`. El script comprova `DATABASE()` i `SIF_ENV`.
4. Activar `SIF_WEB_FACT_RELS_OUTBOX_ENABLED=1` als processos d'emissió
   **només després** d'haver instal·lat la migració; activar també
   `SIF_WEB_FACT_RELS_WORKER_ENABLED=1` únicament al procés CLI de
   sincronització. No exposar el worker com una URL pública.
5. Executar manualment un lot petit:
   `php sif/scripts/sync-web-invoice-relations.php --max=10`.
   Després programar el mateix comando amb cron/planificador privat
   segons les capacitats de l'allotjament, sense superposar grans lots.
6. Verificar a SIF:
   `SELECT STATUS,COUNT(*) FROM web_invoice_relation_outbox GROUP BY STATUS;`
   i per UUID:`SELECT * FROM web_invoice_relation_projection_event WHERE UUID_FACTURA=? ORDER BY ID;`.
   A WEB, contrastar només el UUID de la factura nova, el grup, tipus
   i estat del vincle; al SIF, contrastar les fonts i línies.
7. No activar PRE ni PROD sense prova MySQL de dos workers, reintent després
   de fallada WEB, rectificació, grup reutilitzat, parell històric,
   enllaç `REVIEW_REQUIRED` i arrencada sense permisos/migració.

## Recuperació i límits

- Si WEB falla temporalment, esperar el `RETRY`: **mai cridar de nou
  issueInvoice() com a compensació de la projecció**.
- Davant de `REVIEW_REQUIRED`, corregir la dada origen/col·lisió i
  documentar-ho; una reobertura ha de ser limitada a **un UUID revisat**,
  amb identitat de l'operador i evidència de l'estat anterior. No fer
  una actualització massiva d'estats històrics.
- `SKIPPED` no és un enllaç real: REGAL/TALLER sense inscripció
  fiscalment acreditada necessiten un origen autoritzat quan existeixi.
- `factura_rectificacio` i els orígens originals han de tenir línia
  consistent; si falta la traça, **no inventar-la** per satisfer WEB.
- El CLI no és un endpoint API; requereix un compte MySQL WEB amb permisos
  mínims `SELECT inscripcions`, `SELECT/INSERT/UPDATE fact_rels`.
- Aquest canvi no prova res sobre producció, dades migrades concretes,
  extensió pdo_mysql, cron o FTP; requereix preflight i proves E2E.

## Evidència de codi / proves de regressió

`sif/tests/Unit/WebInvoiceRelationWriterNoDbTest.php` i
`sif/tests/run-web-invoice-relation-writer-no-db.php`:
document vs matrícula, idempotència, outage WEB + reintent, grup reutilitzat,
origen/línia incorrectes, exclusió històrica i rectificativa R4.
La CI inclou `php -l` per als fitxers nous; les proves reals MySQL
i la concurrència queden pendents d'execució en entorn controlat.


## Addenda 16/10/2026 — Reconciliació de #838 amb main actual

**Main de referència:** `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`; merge de main **cap a la branca de la PR, no cap a main**: `fd84720602af98b0e8991c50ae86026e2058c9e0`. Comparació posterior: **0 commits darrere, 23 per davant (22 originals + reconciliació), exactament els 13 paths originals**. `InvoiceRepository` només incorpora l'encuament governat per `SIF_WEB_FACT_RELS_OUTBOX_ENABLED`, mantenint els serveis fiscals de main. No es recuperen writers ni migracions de `codi-drive` o `original`.

**Integració estàtica revisada:** `createInvoiceGraph` encola dins de la transacció de SIF; `WebInvoiceRelationOutbox` té claim/lease/finish amb token; `sync-web-invoice-relations.php` és només CLI, exigeix flags i valida la parella física SIF/WEB per entorn abans d'escriure. `WebInvoiceRelationWriter` no crea factura ni CHARGE i comprova grup, orígens, relacions, estat documental i idempotència en transacció WEB. `RECTIFICATIVA` continua el literal canònic i R2/R5 no s'habiliten.

**Límits importants:** les taules d'outbox i event de la migració són una proposta de codi, **no migracions executades**. No està acreditat un `web_test` real ni tests MySQL de dos workers. La decisió funcional F2 i la fiscalitat dels productors no queden aprovades per aquest projector. La migració històrica informada com a feta **no implica** writer nou desplegat. Els flags `SIF_WEB_FACT_RELS_OUTBOX_ENABLED` i `SIF_WEB_FACT_RELS_WORKER_ENABLED` continuen OFF; la sola presència d'aquest codi no certifica connexions ni grups reals.

**Proves:** inspecció estàtica i comparació de blobs del canvi: PASS. Els runners `php sif/tests/Unit/WebInvoiceRelationProjectionPlanTest.php` i `php sif/tests/run-web-invoice-relation-writer-no-db.php` estan versionats, **NO reexecutats** sobre la branca reconciliada; MySQL, rollback, retry post-commit, dos workers, rectificatives, HTTP i hosting **NO EXECUTATS** en aquesta passada. No GO PRE/PROD, no merge a main, no deploy ni migració.
