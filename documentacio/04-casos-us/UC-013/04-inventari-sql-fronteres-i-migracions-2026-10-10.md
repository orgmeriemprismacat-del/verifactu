# UC-013 — Inventari de fronteres SQL, migracions i atomicitat (10/10/2026)

**Caràcter:** addenda tècnica de contrast, no certificat de preproducció ni producció. **Fonts:** `main` observat a 10/10/2026, blobs detallats; comparar de nou abans de tocar codi. **Àmbit:** UC-013 i dependències UC-019/020, UC-002/003/005/006, UC-023. Aquest document complementa la fitxa `01-`, UML `02-` i matriu de proves `03-`.

## 1. Migracions comprovades a main (existir al repositori ≠ aplicades a una BD)

| Taula / migració | Blob Git i estructura real | Restriccions i verificació |
|---|---|---|
| `usoc_financing_case` / `sif/database/migrations/2026_09_30_000029_add_usoc_financing_case.sql` | `c2dd365a5092822b1ee0c4baf2b164ede8b2ef61`; ID, UUID_CASE, ID_INSC, IDPAG, UUID_STUDENT_INVOICE, UUID_ENTITY_INVOICE, STUDENT_AMOUNT/ENTITY_AMOUNT `DECIMAL(12,2)`, els dos payment status, STATUS i CORRELATION_ID | UNIQUE (ID_INSC,IDPAG), UUID alumne i UUID entitat; FK a factura (dos UUID). Aplicació DEV/TEST/PRE/PROD: **NO VERIFICADA** |
| `usoc_validation_decision` / `sif/database/migrations/2026_09_30_000031_add_usoc_validation_decision.sql` | `cf1cf33349cebd8411f02cd16077d349a00fc6f6`; REQUEST_ID únic, decisió, actor, estats BEFORE/AFTER i hash legacy | CHECK DESIRED_VALID_DESC (1,2); CHECK STATE REQUESTED/COMMITTED/REVIEW_REQUIRED; despliegue **NO VERIFICAT** |
| `usoc_lifecycle_execution` / `sif/database/migrations/2026_10_02_000032_add_usoc_lifecycle_execution.sql` | `1039d7c58c11b0fa0fcb8927e998338c961a1045`; REQUEST_ID únic, request/plan hash i JSON, resultat, actor, REVIEW_REASON | `OPERATION` restringida a **CANCELLATION**; `STATE` només REQUESTED/COMPLETED/REVIEW_REQUIRED. **COURSE_CHANGE no executable sobre aquest esquema** |
| Registre d'un únic ingrés real / `2026_10_04_000033_add_payment_external_receipt_claim.sql` | `093f6140e8f0295e626a7f268f9226995186b55e`; `RECEIPT_KEY` PK, UNIQUE (RECEIPT_TYPE, RECEIPT_VALUE), FK `payment_transaction` | Domini compartit **UC-023**; no reimplementar deduplicació bancària dins UC-013. Estat de migració en entorns **NO VERIFICAT** |

**Advertiment de migracions:** `sif/database/migrations/2026_10_02_000033_allow_usoc_course_change_execution.sql` i `2026_10_08_000001_guard_active_usoc_course_change.sql` només són candidates a la PR #223; la primera amplia enums/CHECK i la segona protegeix la concurrència. No aplicar-les a phpMyAdmin ni fer merge sense validar precondicions, política de rollback, dades existents, 2 connexions MySQL i dependències amb UC-006.

## 2. SQL executat / accions i mètodes — fotografia de main

| Acció UC | Lloc exacte i blob main | SQL / contracte que resulta del codi | Risc i prova |
|---|---|---|---|
| US13-A03, iniciar decisió afiliació | `sif/src/Repository/UsocValidationDecisionRepository.php` `6cf1a83efbfaf70f60c43a74df998c4e07678922`; `begin` L14, `markCommitted` L64, `markReviewRequired` L103, `findByRequestId` L141 | INSERT `usoc_validation_decision`; UPDATE a COMMITTED o REVIEW_REQUIRED; SELECT ... FOR UPDATE quan es demana | Dos passos SIF–legacy, requestId/payload; reintent amb canvi de payload → 409. Verificar transacció i crash entre fases |
| US13-A04, emissió alumne | `sif/src/Service/RedsysUsocInvoiceService.php` `c7d981eeaac44e5a55aa4f285f2be849029d6f98`; `issueFromIntentSnapshot` L39, `issueStudentFromValidatedNotification` L83 | Validació Redsys/intent, factura alumne, `recordStudentInvoice`, checkpoint | Callback duplicitat, import congelat i unicitat `ID_INSC/IDPAG`; regressió US13-T02/T03 |
| US13-A04/A06, cas congelat | `sif/src/Repository/UsocFinancingCaseRepository.php` `ddaf27a6c0323f85502ec7b4afaded98de624db6`; `recordStudentInvoice` L14, `requireForEntityInvoice` L68, `recordEntityInvoice` L85 | INSERT `usoc_financing_case` amb estats inicials; comprovació de UUID/imports; UPDATE d'enllaç a factura entitat | `assertSameStudentCase` al final usa `float`; **PR #429** evita que retry del mateix UUID degradi estats PARTIAL/PAID/REVIEW; MySQL pendent |
| US13-A06, emissió entitat | `sif/src/Service/UsocEntityInvoiceService.php` `6e3594543b6db0ada7a6350d6e4ecec1c320da68`; `issueEntityFromExplicitInput` L27, `stageEntityPayload` L79 | Comprova checkpoint abans d'emetre; valida snapshot legacy; stage comercial, `InvoiceService::issueInvoice`, `recordEntityInvoice`. Retorna `payment_registered=false` | Comprovar atomicitat del stage respecte emissió i vinculació. `positiveMoney` usa `float` (L148+) |
| US13-A07, cobrament entitat | `sif/src/Service/UsocEntityPaymentService.php` `cb94d576b3c6cbf69576447d48c9dbdf30b92dc5`; `registerByEntityInvoiceUuid` L17 | `findByEntityInvoice(...,true)`, `ManualPaymentService::registerByUuid`, `UsocCaseReconciler::reconcile` | Reconcile failure es captura i retorna `reconciliation_pending=true`, no declarar conciliat; confirmar evidència de rebut UC-023 |
| US13-A08, conciliació | `sif/src/Service/UsocCaseReconciler.php` `c323ea043ebb9d86136f1a797f423574c96870a1`; `reconcile` L15, `invoiceState` L68, `sameMoney` L85 | SELECT `factura.ESTAT_COBRAMENT,TOTAL`; UPDATE `usoc_financing_case.STATUS` per repository `updateReconciliation` L155+ | A main comparació float i no comprovava STUDENT_AMOUNT abans de factura entitat; **PR #408** ja conté correctiu, sense execució MySQL |
| US13-A09, baixa | `sif/src/Repository/UsocLifecycleExecutionRepository.php` `8756a78688cfa1f918120a845914ff0f6292a8e9`, begin L14/complete L101; `sif/src/Service/UsocCancellationExecutionService.php` `455a6fb96c6f151abe0ac83639af4adfb5d30246`, execute L22 | REQUEST_ID/hash/JSON i estats; compensació/rectificació per pagador | Reintents i compensació entre els dos pagadors amb evidències/escenaris MySQL |
| US13-A10, canvi curs | `sif/database/migrations/2026_10_02_000032_add_usoc_lifecycle_execution.sql` main | CHECK bloqueja `COURSE_CHANGE`; candidats executor/prepare/preview/bind i migracions a #223 | **NO IMPLEMENTAT a main** com a flux executiu; preflight + 2 PDO + E2E + handoff obligatori |

## 3. Fronteres entre aplicacions: no copiar whole-file

- **ORIGINAL**: `original/web/pagina_inscripcio_afiliats.php` blob `187ee8bdf0a9641f7167846bb6b739570fd441ad` és evidència històrica immòbil; no és certificat de producció.
- **WEB/legacy candidata**: `codi-drive/web-actual/ajax/enviarInscripcioAfiliat.php` blob `73ea0d64f81a03718d6f49a9b5b7feeac8361fc4`, L14–76, llegeix dades personals amb `$_GET`. Abans de moure res a `web/`, auditar consumidor JS, `method`, CSRF, transacció SQL, deduplicació i retenció de dades en URL/logs.
- **INTRANET candidata**: `codi-drive/intranet-actual/ajax/alumnes/usocFinancament.php` blob `a5cf948502f6d6dc0aa82924dde8b91ea1e4be41`, L13+ exigeix `SIF_USOC_UI_ENABLED`, POST, sessió, same-origin, CSRF i autorització de mutació; `view` es diferencia de `reconcile/issue_entity_invoice/register_entity_payment`. Que existeixi a còpia no acredita despliegue.
- **SIF canònic**: `sif/public/api/usoc/manage.php` blob `c7624f4ca33ce97e489e05ec9a6222cc18215e8b` L45–100 exigeix POST i autenticació HMAC interna; funcions entitat i conciliació ~L250+. Confirmar claus/host/path i permisos a runtime, sense exposar secrets.
- **Punts de dades legacy**: `sif/src/Repository/LegacyUsocSnapshotRepository.php` `37f8edae744c0cda306e7524b69ba937656ce341`, `findInscription` L53 (taula `inscripcions`) i `findCourse` L70 (taula `curs`); la validació `TIPUS_DESC=4/VALID_DESC=1` és a L93. Les estructures i dades desplegades s'han de confirmar amb consulta en entorn controlat, no inferir-les del fitxer.
- **Cap moviment ara**: `original/` preservar; `sif/` in situ; `codi-drive/` evidència; `web/`, `intranet/`, `intranet-alumne/` i `intranet-tutor/` sense incorporacions d'aquesta addenda fins que es revisin consumidors.

## 4. Controls SQL i proves no acreditades

1. Executar `SHOW CREATE TABLE` sobre les tres taules USOC a DEV/TEST/PRE i comparar camps, índexs, CHECK, FK, tipus, collation i versió de migració amb la ruta Git exacta (sense credencials en logs).
2. Exercitar `FOR UPDATE` amb **dues connexions PDO MySQL i una transacció oberta**: no considerar la presència del literal SQL suficient per assegurar serialització.
3. Provar els tres checkpoints de reintents #429 (PARTIAL, PAID conciliat, REVIEW_REQUIRED), i diferència d'UUID; incloure la regressió de discrepància 0,01 EUR de #408.
4. Provar crash/retry de validació afiliació SIF–legacy, emissió d'entitat i cobrament; no generar pagament fictici quan només s'emet factura.
5. Verificar `COURSE_CHANGE` únicament amb la migració candidata #223 en un entorn descartable, després d'auditar dades i dependències UC-006/005; no portar-ho a preproducció sense gates.

**Quatre perspectives:** ORIGINAL només contrast documental; ACTUAL PRODUCCIÓ **NO VERIFICADA**; DESENVOLUPAT main + PR #387/#408/#429/#223 diferenciats; FINAL subjecte a MySQL, preflight multi-host, E2E i decisions fiscal/comercial. **Estat:** DOCUMENTAT/CONTRAST ESTÀTIC PARCIAL; IMPLEMENTAT per flux USOC bàsic a main, canvi curs no; PROVAT/VERIFICAT FUNCIONALMENT NO; DESPLEGAT NO VERIFICAT. **NO-GO** de merge funcional i deploy.
