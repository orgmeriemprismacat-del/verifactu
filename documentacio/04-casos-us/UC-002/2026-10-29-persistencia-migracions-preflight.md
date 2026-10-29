# UC-002 — Persistència, origen de fons, migracions i preflight

**Auditoria:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`; **no s'han llegit BDs reals ni executat cap migració**. Font principal: [mapa lògic Mermaid](2026-10-29-uml-operativa-main.md), [contracte API](2026-10-29-contractes-api-i-arquitectura.md), [diccionari SIF general](../../05-bases-de-dades/DICCIONARI-FUNCIONAL-SIF-DEV-2026-10-11.md). Aquests referents poden tenir baselines anteriors; cal comparar-los amb DDL física actual per certificat de dades.

## 1. Ubicació i responsabilitat de les dades

| Subsistema | Persistència afectada | Lectura/escriptura al subflux |
| --- | --- | --- |
| **SIF/PAY** | `factura`, `factura_linia`, `fact_rels` | Origen de factura/línia i estat fiscal, consultat amb locks; un CHARGE sobre F1/A existent **no modifica** la factura ni el registre fiscal d'alta |
| **SIF/PAY** | `payment_transaction`, `payment_allocation` | `PaymentService` i `PaymentRepository`: identitat original `UUID_PAYMENT`, saldo, mètode/data, factura i import d'assignació |
| **SIF/PAY** | `payment_external_receipt_claim` | Claims i àlies de rebut real per evitar que una clau idempotent nova torni a comptar el mateix pagament |
| **SIF/PAY** | `enrollment_fund_movement` i procedència vinculada | Línia/inscripció/lot de fons; `PaymentEnrollmentFundAllocationService`, `EnrollmentFundMovementRepository` |
| **SIF/PAY** | `payment_action_event` i infraestructura d'auditoria | Traça del comandament i resultat, sota `PaymentActionGateway` |
| **SIF/PAY i WEB** | contracte de projecció `OrdinaryEnrollmentPaymentProjection` i resum UC-047 | Després del COMMIT SIF; no inventa segon CHARGE ni desfa el primer en cas de WEB inaccessible |
| **SIF** | `notification_outbox` i serveis UC-058 | Un rebut confirmat, tipus i identitat originals; cua i worker compartits. `QUEUED_OR_REUSED` no és `SENT` |
| **WEB** | `inscripcions` i taules comercials existents | Lectura matrícula/notes i eventual projecció controlada, **no autoritat fiscal** |
| **WEB** | `uc002_payment_note_command`, `uc002_payment_note_outbox` | DDL preparat per `SAVE` i intenció `HOLD_POLICY` de `SAVE_SEND`; **taules físiques NO VERIFICADES** |

**No inferir FK interservidor:** SIF i WEB poden ser BDs en hosts diferents; `UUID_FACTURA`, `UUID_PAYMENT`, `ID_INSC`, `IDPAG` i `SOURCE_ID` són identificadors de correspondència, no prova de constraint SQL remota. Per a PACK/GRUP i factures compartides cal model específic, no aquesta distribució ordinària.

## 2. Dependències del model SIF real

- `sif/src/Repository/PaymentRepository.php` cerca `payment_transaction` per `IDEMPOTENCY_KEY` sota `FOR UPDATE` i reclama rebuts per `payment_external_receipt_claim.RECEIPT_KEY`, comparant `DS_ORDER`, `PROVIDER_REF` o referència bancària. Si diversos àlies es refereixen a UUID diferents, conflict en lloc de creació.
- `sif/src/Service/Uc002ManualInvoiceScopeGuard.php` bloqueja `factura`, llegeix `fact_rels` i `factura_linia` i exigeix origen ordinari i F1/A `ISSUED`. La factura sense relacions probades queda fora.
- `sif/src/Service/OrderedEnrollmentPaymentPlan.php` consulta saldo de `factura.TOTAL` i `payment_allocation` amb moviments `CONFIRMED`; `PaymentEnrollmentFundAllocationService` manté invariants d'import i atribuïció de l'operació.
- `sif/src/Service/Uc002WebPaymentProjectionRuntime.php` rellegeix `payment_transaction` i `payment_allocation` després del COMMIT, compara identitat fiscal, import, estat i rebut abans d'escriure WEB.
- `sif/scripts/recover-uc002-web-payment.php` descobreix factures per rebut `CONFIRMED/CHARGE` ordinari, amb exactitud de l'assignació i paginació de 100; reprèn el **mateix rebut**.
- No afirmar que tots els índexs/constraints necessaris estiguin efectius: cal un preflight real amb `information_schema` i proves de duplicació/concurrència.

## 3. Migració WEB específica de notes (només preparada)

Fitxer verificat: [`web/database/migrations/2026_10_18_uc002_payment_note_command_outbox.sql`](../../../web/database/migrations/2026_10_18_uc002_payment_note_command_outbox.sql), blob Git `d42fd0ab4ad177f47c4afb4883976c47c8c12b20`.

| Taula proposada | Columns significatives | Constraints proposades |
| --- | --- | --- |
| `uc002_payment_note_command` | `COMMAND_UUID`, `ID_INSC`, `ACTOR_SHA256`, `ACTION`, `INTENT_SHA256`, `BEFORE_SHA256`, `AFTER_SHA256`, `CREATED_AT` | PK per comanda; `ACTION IN ('SAVE','SAVE_SEND')`; `ID_INSC>0`; índex matrícula+data |
| `uc002_payment_note_outbox` | `COMMAND_UUID`, `ID_INSC`, `NOTES_SHA256`, `STATUS`, `CREATED_AT` | PK i FK local a command; `STATUS IN ('HOLD_POLICY','CANCELLED')`, índex estat+data |

La migració especifica **ADDATIVE/REVIEW ONLY, NOT APPLIED** i expressament no crea saldo, factura, cobrament ni SMTP. El fet d'emprar `CREATE TABLE IF NOT EXISTS` **no valida** definicions preexistents. No aplicar-la automàticament, no crear un nou worker `SAVE_SEND` sense contracte i decisió de #1237.

**Controls abans d'aplicar una DDL aprovada (en el front de migracions, no aquí):**

1. Identificar de manera inequívoca `DATABASE()` i host de WEB DEV, usuari/rol/grants, snapshot/backup, engine, collations i definició actual d'`inscripcions.ID`.
2. Comparar columnes, escales DECIMAL, collations, PK, FK, índexs i `CHECK` exactes; si la taula existeix però no coincideix, **no** considerar migració aplicada.
3. Validar l'absència de dades i secrets reals al fixture; provar rollback i reexecució només amb autorització i entorn aïllat.
4. Mantenir `HOLD_POLICY` fins a contracte explícit de destinataris, plantilla, consentiment/seguretat, SMTP i reintents. Una fila `HOLD` no és un correu enviat.
5. No executar alteracions contra `gestio` productiva ni `sif_dev` per tancar documentació.

## 4. Diagnòstics SQL read-only ja versionats

| Sistema | Script | Objectiu | Estat |
| --- | --- | --- | --- |
| SIF | [`UC002_SIF_PROJECTION_PREFLIGHT_READ_ONLY.sql`](../../../sif/database/diagnostics/UC002_SIF_PROJECTION_PREFLIGHT_READ_ONLY.sql) | `DATABASE()`, `VERSION()`, motor, metadades, índexs, constraints i capacitat de projecció | **Present, NO EXECUTAT** al SHA |
| WEB | [`UC002_WEB_PROJECTION_PREFLIGHT_READ_ONLY.sql`](../../../web/database/diagnostics/UC002_WEB_PROJECTION_PREFLIGHT_READ_ONLY.sql) | Esquema i compatibilitat del writer comercial | **Present, NO EXECUTAT** al SHA |

Els dos scripts fan exclusivament SELECT d'estructura segons [dossier 24/10](2026-10-24-preflight-esquemes-readonly.md); l'èxit d'aquestes consultes és **evidència de preparació d'esquema**, no d'identitat de cobraments ni d'una operació E2E.

## 5. Mapa de validació d'invariants de dades

| Invariant | Consulta/servei a revisar | Evidència exigida |
| --- | --- | --- |
| Una ordre idempotent no genera dos `UUID_PAYMENT` | `PaymentRepository::findByIdempotencyKey()` i guarda d'àlies | Dos processos MySQL8, mateixa clau/diferent clau amb mateixa referència |
| `SUM(payment_allocation)` correspon a rebut real | `PaymentPayloadValidator`, `PaymentEnrollmentFundAllocationService` | Cèntims exactes, import parcial, fons compartits i conflicte |
| Factura vàlida i saldo no excedit | `Uc002ManualInvoiceScopeGuard`, `OrderedEnrollmentPaymentPlan` | Dues sessions, factura rectificada/família aliena, saldo 0 |
| Registre original coherent amb postcommit | `Uc002PostcommitAckGuard` i guard de rebut rellegit | ACK fals/ambigu, UUID aliè, columna/estat alterat |
| Fallada WEB no genera segon cobrament | `Uc002WebPaymentProjectionRuntime` i CLI de recuperació | Simular fallada després de COMMIT, mateixa identitat original |
| Avisos no duplicats | `Uc002OrdinaryManualReceiptPostcommitRuntime`, UC-058 | `QUEUED_OR_REUSED`, `SENT/SENDING` històric, SMTP ambigu |
| Notes no modifiquen SIF | `Uc002LegacyPaymentNoteRepository` i DDL WEB | Test de mutació únicament textual; `SAVE_SEND` prohibida per HTTP |

## 6. Estat final del mapa

**DOCUMENTAT:** relacions i fitxers identificats; **IMPLEMENTAT:** codi SIF selectiu a main amb flags OFF; **DDL aplicat:** NO VERIFICABLE; **PROVAT realment en BD:** pendent; **DESPLEGAT:** NO ACREDITAT. Les diferències d'esquema descobertes s'han de corregir al front de migracions WEB/SIF existent, no amb SQL destructiu dins d'aquesta PR de documentació.

Vegeu [matriu de proves](2026-10-29-matriu-proves-i-evidencies.md) i [auditoria de la UC](2026-10-29-auditoria-documental-main.md).