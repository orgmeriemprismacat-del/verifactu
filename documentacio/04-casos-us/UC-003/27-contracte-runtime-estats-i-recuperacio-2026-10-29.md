# UC-003 — Contracte executable de Redsys, estats, transaccions i recuperació

**Tall de codi:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (29/10/2026). **Estat d'aquest annex:** contracte extret per lectura estàtica, sense cap execució, cap verificació de BD del servidor ni afirmació de desplegament. Complementa [24](24-auditoria-documental-i-tracabilitat-2026-10-29.md), [25 UML](25-uml-vigent-2026-10-29.md) i [26 fiscalitat/proves](26-fiscal-proves-i-evidencies-2026-10-29.md); no substitueix els contractes dels handlers comercials.

## 1. Fronteres, origen de dades i errors

| Frontera | Contracte observat | Ubicació i límit |
|---|---|---|
| Receptor HTTP | Només POST; no POST → 405 i cap procés; fields `Ds_SignatureVersion`, `Ds_MerchantParameters`, `Ds_Signature` han de ser escalars/string, longitud de paràmetres signats ≤ 16 KiB i MAC ≤ 256 caràcters | [callback.php](../../../sif/public/api/redsys/callback.php). Errors de client `SifException` 4xx intencionats; altres errors exposen `REDSYS_CALLBACK_FAILED` i 500 |
| MAC | `RedsysSignatureValidator::decodeAndVerify` comprova HMAC_SHA512_V2 o HMAC_SHA256_V1, identitat de comerciant, ordre alfanumèrica ≤ 12, tipus de transacció 0, divisa 978 i import Redsys original en cèntims | [validator](../../../sif/src/Service/RedsysSignatureValidator.php). La via excepcional de **clau V1 retirada** només verifica i **posa en REVIEW**, no permet liquidació automàtica |
| Secció crítica | Lock consultiu MySQL de sessió, identificador derivat de SHA256 del DS_ORDER signat, `GET_LOCK(...,10)` i `RELEASE_LOCK` | [OrderCriticalSection](../../../sif/src/Service/RedsysOrderCriticalSection.php); no és una FK ni lock distribuït entre servidors |
| Custòdia de prova signada | `archiveVerified` fa commit independent de l'ingrés canònic; referència lògica `DS_ORDER + PAYLOAD_HASH`, comparació immutable de snapshot | [SignedEvidenceRepository](../../../sif/src/Repository/RedsysSignedCallbackEvidenceRepository.php), [migration](../../../sif/database/migrations/2026_10_14_000001_add_redsys_signed_callback_evidence.sql) |
| Ingrés canònic | `PaymentActionGateway` crea context UC086 i executa `receiveAuthorizedCallbackInTransaction` amb transacció; correlació per `DS_ORDER`, `EXPECTED_AMOUNT`, moneda i terminal | [callback.php](../../../sif/public/api/redsys/callback.php), [CallbackService](../../../sif/src/Service/RedsysCallbackService.php) |
| Persistència exacta | `RedsysNotificationRepository::findByDsOrder` fa `DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?`, també en relectura després de 1062 | [NotificationRepository](../../../sif/src/Repository/RedsysNotificationRepository.php). La clau UNIQUE del DDL original no és, per si sola, garantia de comparació binària |
| Encolament | Una fila de notificació validada crea job `QUEUED`. Replay idèntic consulta el job existent; si falta no el recrea en aquesta branca de duplicat | [CallbackService](../../../sif/src/Service/RedsysCallbackService.php), [QueueRepository](../../../sif/src/Repository/RedsysCallbackQueueRepository.php) |
| CLI | `--worker-id` obligatori, `--limit=1..100` (25 per defecte), `--ds-order` opcional per una sola ordre, duplicats o flags desconeguts rebutjats abans de config/BD | [process-redsys-callback-queue.php](../../../sif/scripts/process-redsys-callback-queue.php). Només CLI; producció bloquejada excepte habilitació expressa de `SIF_REDSYS_WORKER_ALLOW_PRODUCTION` |
| Resultat CLI | JSON amb `ok`, `claimed`, `processed`, `retried`, `incidents`, `jasom_not_staged`, i en mode dirigit `ds_order`/`targeted`. Error excepcional → `ok=false`, codi genèric i exit 1 | La sortida és telemetria operativa del procés; un comptador **no** prova registre AEAT ni existència referencial del cobrament |

**No contracte HTTP:** `GET /respostaOk` o el retorn del navegador a WEB no autoritza ni acredita pagament, factura o estat terminal. La resposta `ok=true` del callback acredita recepció/processament d'ingrés, **no** liquidació ni alta fiscal.

## 2. Regles dels tres cicles d'estat (no barrejar)

| Entitat | Estats visibles en el flux | Esdeveniment i interpretació |
|---|---|---|
| `redsys_payment_intent` | `PENDING`, `REVIEW`, `CANCELLED` entre estats observats | Una intenció ja no pendent o caducada no pot obtenir primera autorització automàtica. Revocacions a taula separada; altres estats i transicions poden ser propietat d'UC-063/checkout |
| `redsys_signed_callback_evidence` | `CAPTURED`, `REVIEW_REQUIRED` | Prova bancària signada conservada independentment; si review, `markReview` és barrera durable, i el journal no es torna CAPTURED automàticament |
| `redsys_notifications` | `VALIDATED`, `ERROR`, `REVIEW`, `DUPLICATE` com a valors de sortida/registre en punts diferents | Una notificació ERROR o REVIEW **no** crea job fiscal. `DUPLICATE` pot ser etiqueta de retorn del repositori, no assumir fila SQL amb aquest estat |
| `redsys_callback_queue` | `QUEUED`, `PROCESSING`, `RETRY`, `INCIDENT`, `PROCESSED` | `PROCESSING` té `ATTEMPTS`, `LOCKED_BY`, `LOCKED_AT`. `PROCESSED` exigeix `ok===true` i UUIDs no buits + classifier + UPDATE de propietat/generació |

**Important:** l'únic terminal d'èxit de la cua és `PROCESSED`, però el contracte actual només exigeix els UUID com a cadenes no buides i un estat coherents. **No acredita per si sol** FK a `factura`, `payment_transaction` ni suma d'assignacions; pendent [issue #368](https://github.com/orgmeriemprismacat-del/verifactu/issues/368).

## 3. Transaccions i bloquejos — ordre causal

1. El callback valida MAC, després agafa el lock de sessió **DS_ORDER**. Comença una transacció pròpia per al journal signat i la confirma abans de la transacció de notificació/cua. Si un error canònic es produeix, la custòdia signada no desapareix.
2. La quarantena confirma `REVIEW_REQUIRED` **abans** d'intentar crear/reparar una incidència. Si la segona fase falla, un reintent no ha de degradar la barrera. Fonts [ReviewService](../../../sif/src/Service/RedsysSignedCallbackReviewService.php) i [EvidenceRepository](../../../sif/src/Repository/RedsysSignedCallbackEvidenceRepository.php).
3. `claimNext` / `claimByDsOrder`: transacció `SELECT ... FOR UPDATE` de job `QUEUED/RETRY` disponible, `UPDATE STATUS=PROCESSING, ATTEMPTS=ATTEMPTS+1, LOCKED_BY, LOCKED_AT` i COMMIT. La reclamació és **anterior** a l'adquisició del lock consultiu del processador.
4. El worker adquireix el **mateix lock DS_ORDER**, revalida `assertClaimOwned(ID, LOCKED_BY, ATTEMPTS)` i `assertWorkerMaySettle` abans de cridar el dispatcher. La recuperació de leases caducats també necessita la secció crítica d'aquella ordre; no roba feina d'un processador viu que manté el lock.
5. Cada handler de variant determina les transaccions econòmiques i fiscals pròpies. `RedsysLegacySyncingProcessor` treballa **després** del resultat SIF de l'inner processor i comprova precondicions específiques; WEB + PAY no comparteixen una transacció distribuïda. Si falla projecció o terminal, el reintent requereix recuperar el CHARGE ja compromès amb identitat estable.
6. `markProcessed/markRetry/markIncident` utilitzen `WHERE ID=? AND STATUS='PROCESSING' AND LOCKED_BY=? AND ATTEMPTS=?`. Si `rowCount() !== 1`, es llença `StaleRedsysJobClaimException`; el worker antic no pot incidentar ni completar el nou owner.

### Compatibilitat d'ordres anteriors al journal (cas límit verificat al codi)

`RedsysSignedCallbackEvidenceRepository::assertWorkerMaySettle` **accepta temporalment zero files de custòdia signada** per a un job validat **anterior al desplegament de la migració**. Aquest bypass de compatibilitat no es pot interpretar com a compliment general del requisit intern de custòdia de noves notificacions; s'ha de delimitar el cohort històric, provar en TEST i revisar l'impacte sobre traçabilitat. Si hi ha files de custòdia, exigeix **una sola**, `CAPTURED`, resposta autoritzada, i coincidència amb `redsys_notifications`. Revocació/REVIEW de la intenció bloqueja liquidació fins i tot si hi ha callback anteriorment encolat.

## 4. Retries, fallades i efectes

| Escenari | Codi observat | Comportament documentat / criteri |
|---|---|---|
| Error transitori primer intent | `retryDelayMinutes(1)` | RETRY disponible en +1 minut |
| Segon / tercer intent | `retryDelayMinutes(2/3)` | +5 / +15 minuts |
| Quart intent, no màxim encara | `retryDelayMinutes(>=4)` | +60 minuts |
| Cinquè intent fallit tècnicament | `$maxAttempts=5` en CLI | INCIDENT, no sisè reintent automàtic en aquest wiring |
| Conflicte funcional `SifException` 409/422 | `RedsysCallbackWorker::processClaimedJob` | INCIDENT amb missatge redaccionat |
| `StaleRedsysJobClaimException` | Worker i repositori | Propaga sense RETRY/INCIDENT sobre la feina que ja no controla |
| `RELEASE_LOCK` falla **abans** de la persistència terminal | Worker | Propaga error i deixa `PROCESSING` perquè el reaper recuperi de manera segura |
| `RELEASE_LOCK` falla **després** de persistir PROCESSED | Worker | Conserva l'estat terminal; no crea una transició RETRY/INCIDENT contradictòria |
| Transició terminal/auditoria falla | `transitionFailed` | Propaga; no inventar reversió de diners que s'hagin pogut confirmar abans |
| Ingrés d'intenció caducada o clau retirada | Callback/ReviewService | REVIEW/quarantena i actuació humana, no autoenviar a worker |
| Duplicat Redsys contradient ordre | NotificationRepository + receptor HTTP | Rebutjar contradicció a capa de persistència; per anomalíes signades classificades, conservar journal i encaminament REVIEW en receptor HTTP |

**No confondre** `RETRY` de la cua bancària amb la cua fiscal AEAT; tenen identitat, errors i política d'operació diferents.

## 5. Variants de dispatcher i propietari funcional

La instància de [worker CLI](../../../sif/scripts/process-redsys-callback-queue.php) registra handlers reals `CURS`, `PACK`, `GRUP`, `REGAL`, `USOC_ALUMNE` i opcionalment `WITHDRAWN_COURSE_DEBT` amb `SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED=1`. El `RedsysCallbackDispatcher` falla amb validació si no hi ha handler o si el snapshot no és un array.

| Origen | Handler real principal | Owner / límits |
|---|---|---|
| CURS | `RedsysCourseSettlementHandler`, `RedsysCourseInvoiceService` | UC-014/002/004, cobertura i fraccions per curs, `course_payment_fiscal_link` i assignacions |
| PACK | `RedsysPackInvoiceService` | UC-015, distribució i integritat d'import; no generalitzar una factura única a tots els subcasos |
| GRUP | `RedsysGroupInvoiceService` | UC-016, participants i pagaments de grup; PR #976 encara oberta al tall |
| REGAL | `RedsysGiftInvoiceService` | UC-017, wiring a main **no** és autorització comercial per activar REGAL |
| USOC_ALUMNE | `RedsysUsocInvoiceService` | UC USOC i pagadors; diferenciar finançament d'afiliació i receptor |
| WITHDRAWN_COURSE_DEBT | `RedsysWithdrawnDebtSettlementHandler` | Liquidació separada de **factura F1 original ja existent**, sense nova emissió ni reactivació acadèmica; només amb flag i aprovacions pròpies |

**Projecció:** `RedsysLegacySyncingProcessor` disposa de paths per `shared_receipt_sync`, curs, USOC, PACK/GRUP i deute; la ruta d'escriptura resum WEB `SIF_UC047_WEB_WRITE_ENABLED` és opt-in. No equiparar codi escrit a flag activada, ni afirmar atomisme entre BDs.

## 6. Persistència versionada i observabilitat mínima

| Dada | Enllaç / propietari |
|---|---|
| Intenció i instantània | [redsys_payment_intent](../../../sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql), `UUID_INTENT` PK, `DS_ORDER` UNIQUE |
| Notificació i import/signatura | `redsys_notifications`; [hardening](../../../sif/database/migrations/2026_06_19_000004_harden_redsys_notifications.sql) |
| Custòdia signada | [redsys_signed_callback_evidence](../../../sif/database/migrations/2026_10_14_000001_add_redsys_signed_callback_evidence.sql), `DS_ORDER+PAYLOAD_HASH` UNIQUE |
| Cua | [redsys_callback_queue](../../../sif/database/migrations/2026_06_19_000003_create_redsys_callback_queue.sql), `NOTIFICATION_ID` FK UNIQUE, `UUID_INTENT` FK, resultats UUID sense FK demostrada |
| Revocació intenció | [redsys_payment_intent_revocation](../../../sif/database/migrations/2026_10_12_000010_add_redsys_intent_revocation.sql), FK intent i raó |
| Ledger i relacions | `payment_transaction`, `payment_allocation`, `factura`, `fact_rels`; són del SIF compartit, no referenciades per FK als UUID terminals de la cua |
| Incidència i audit | `errors_verifactu`, journal d'incidències, `PaymentActionGateway` / UC-086; dades bancàries i secrets no s'han de replicar en les evidències d'enginyeria |
| Inspecció | [inspect-redsys-callback-queue.php](../../../sif/scripts/inspect-redsys-callback-queue.php) (SELECT-only), [preflight-redsys-callback-queue.php](../../../sif/scripts/preflight-redsys-callback-queue.php) (lectures del catàleg SQL); execució no acreditada en aquest tall |

**Estat de l'annex:** COMPLET com a descripció selectiva de signatures i branques inspeccionades al commit; **NO VERIFICAT** com a comportament HTTP/MySQL ni com a prova de compliment normatiu. Qualsevol modificació al callback/worker/handlers necessita revalidar el text i els diagrames.
