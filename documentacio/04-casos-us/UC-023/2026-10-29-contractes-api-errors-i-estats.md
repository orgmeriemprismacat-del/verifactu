# UC-023 — Contractes HTTP, errors i estats del codi versionat

**Tall contrastat:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`, 29/10/2026. **Propòsit:** contracte *de codi preparat*, no contracte accessible ni especificació de cutover. Per als punts marcats com a 503, l'HTTP **actual** sempre retorna 503 abans de l'autoload: la resta de comprovacions són codi inassolible mentre continuï aquesta barrera. No desactivar-la amb aquesta documentació.

## 1. Límits de confiança i sistemes

- **Intranet** autentica operador, comprova origen/CSRF i permisos amb `Uc002PaymentAccess::open(true)` i `IntranetMutationCsrf`. Reobté `IDPAG` a partir de la matrícula autoritzada; no accepta `UUID_OPERATION`, import bancari verificat, actor, receptor fiscal o identificador de factura com a autoritat del navegador.
- **SIF/PAY** valida HMAC sobre cos i ruta amb `InternalApiAuthenticator`, rol, entorn, operació i idempotència. La vista prèvia no equival a reserva transaccional; la decisió terminal rellegeix i bloqueja dades amb el mateix PDO InnoDB.
- **WEB** és font autoritzada per l'associació matrícula/`IDPAG` dins del pont de lectura, però la factura i el CHARGE originals són autoritat de **SIF**. Els errors WEB i d'UC-058 després del COMMIT no reobren la transacció econòmica.
- **TPV** segueix una ruta de reconciliació especialitzada (UC-025), **no** la verificació humana BBVA/CAIXA.

## 2. Endpoints actuals

| Mètode / ruta | Situació real al SHA | Entrada i propietat | Efectes permesos en el codi preparat |
| --- | --- | --- | --- |
| `POST intranet/ajax/alumnes/uc023ScopePreview.php` | **HARD 503** | `{"action":"PREVIEW_SCOPE","id_insc":INT,"amount":"DECIMAL"}`; dades de context de l'actor obtingudes al servidor | Només lectura SIF/WEB; cap factura, cobrament o aprovació |
| `POST sif/public/api/payments/uc023-frozen-scope.php` | **HARD 503** | Accions HMAC `INSPECT_SCOPE` amb `uuid_operation,amount` o `RESOLVE_ENROLLMENT` amb `id_insc,idpag,amount` | Només lectura; `read_only=true`; `requires_locked_revalidation=true` |
| `POST intranet/ajax/alumnes/uc023HumanBankReview.php` | **HARD 503** | `{"action":"RECORD_BANK_REVIEW","draft":{...}}`; banc, referència, import, data, matrícula i reconeixement humà avaluats per `PassarPagamentsUc023FormPolicy` | Event de revisió SIF sense factura ni CHARGE; TPV es deriva a UC-025 |
| `POST intranet/ajax/alumnes/uc023FiscalApproval.php` | **HARD 503** | `PREVIEW` / `CONFIRM`, `draft` fiscal; confirmació exigeix `expected_fingerprint` i `confirmed_fiscal_snapshot=true` | Vista prèvia o aprovació fiscal; cap factura ni cobrament |
| `POST sif/public/api/payments/uc023-fiscal-approval.php` | **HARD 503** | `PREVIEW` / `CONFIRM`; HMAC; identificador de matrícula, IDPAG, import exacte, `billing_mode` i dades de receptor segons el mode | Aprovar/custodiar una proposta fiscal i auditoria, no un cobrament |
| `POST intranet/ajax/alumnes/uc023FirstManualSettlement.php` | **HARD 503** | `{"action":"ISSUE_FIRST_MANUAL_F1","uuid_review":"UUID"}` | Comanda de primer F1 + CHARGE, **només després** de totes les comprovacions SIF |
| `POST sif/public/api/payments/uc023-first-manual-settlement.php` | **HARD 503** | Mateixos dos camps, ordre estricta de claus, HMAC de servidor | Delegar exclusivament a `Uc023FirstManualSettlementDispatcher` (mateix emissor canònic) |
| `POST sif/public/api/payments/installment.php` | **No té el hard-503 UC023** | `action=register`; **exactament un** de `uuid_factura` o `num_visible`; `input` o `payment_payload` del canal signat | Registrar CHARGE sobre factura existent, sense emetre F1; després pot intentar projecció WEB opt-in |

**Precaució:** l'absència de hard-503 a `installment.php` no prova que l'accés extern estigui habilitat, autoritzat o desplegat: intervé HMAC, rols, configuració i integritat de l'operació. Els formularis PHP/JS d'Intranet continuen tallats. No usar cap ruta per fer proves amb diners reals.

## 3. Contracte de revisió bancària humana

La política `intranet/PassarPagamentsUc023FormPolicy.php` accepta `payment_origin=TPV|BBVA|CAIXA`, `payment_reference`, `amount`, `movement_date`, `billing_mode=ORIGINAL|SAVED_ENTITY|CUSTOM`, segons els camps i controls exactes del mètode `normalize`. Per BBVA/CAIXA exigeix `bank_review_confirmed=true` i no atribueix signatura al proveïdor. Un formulari TPV no es converteix en comprovació de transferència.

**ACK tipat d'Intranet quan algun dia es desbloquegi:** `HTTP 200`, `ok=true`, `status=BANK_REVIEW_RECORDED`, `uuid_review` UUID vàlid, `payment_authorized=false`, `retry_payment=false`. El consumidor SIF més estricte exigeix explícitament `creates_payment=false`, `creates_invoice=false`, `bank_receipt_verified_by_provider=false` i `idempotency_reused` booleà. Aquest ACK **no habilita automàticament F1/CHARGE**.

## 4. Contracte fiscal PREVIEW → CONFIRM

El SIF `uc023-fiscal-approval.php` exigeix **claus exactes i en ordre** (segons `array_keys`):

- Base: `action, id_insc, idpag, amount, billing_mode` (els camps de matrícula/IDPAG provenen del servidor, no del navegador).
- `SAVED_ENTITY`: afegeix `billing_entity_id, billing_province`.
- `ORIGINAL`: afegeix `billing_province`.
- `CUSTOM`: afegeix `billing_custom`.
- `CONFIRM`: afegeix `confirmed_fiscal_snapshot, expected_fingerprint, request_id`.

`Uc023FiscalApprovalRecorder::preview()` només torna `SIF_FISCAL_PREVIEW_ONLY` si les fonts fiscals i comercials són consistents. `confirm()` pot tornar `FISCAL_APPROVAL_RECORDED` o `FISCAL_APPROVAL_REUSED` (SIF), amb `creates_invoice=false`, `creates_payment=false`. El consumidor d'Intranet presenta `SIF_FISCAL_APPROVAL_RECORDED` després de comprovar `UUID_OPERATION`, empremta, petició i estat. La presència d'una cadena `SIF_FROZEN_APPROVED` sense `uc023_fiscal_approval` i auditoria SIF coincident **no** és autorització.

Les dades de receptor alternatives han d'estar completes i confirmades; no es deriva l'exempció o el temps fiscal del títol del curs. El productor utilitza `PRICE_SNAPSHOT_JSON` i `TAX_SNAPSHOT_JSON` del SIF, amb verificacions de `ON_RECEIPT` i `ADVANCE|POST_SERVICE` per al recorregut tractat.

## 5. Contracte terminal de primera F1

**Request a SIF:** estrictament `{"action":"ISSUE_FIRST_MANUAL_F1","uuid_review":"UUID"}` sota HMAC. El `uuid_review` és una **clau de cerca**, no prova bancària, identitat fiscal ni permís per cobrar.

**Resposta SIF positiva, només després de COMMIT fiscal/monetari:**

| Camp | Valor esperat / significat |
| --- | --- |
| `ok`, `status` | `true`, `SIF_ATOMIC_FIRST_MANUAL_SETTLEMENT_COMMITTED` |
| `uuid_operation`, `uuid_factura`, `uuid_payment` | Identitats originals vinculades al COMMIT |
| `fiscal_postcondition_verified` | `true`, exigida pel consumidor Intranet |
| `idempotency_reused` | `false` en aquesta via d'emissió nova; no permet replay monetari |
| `web_projection_status` | `PROJECTED` o `PENDING_OR_REVIEW` |
| `web_summary_status` | `VERIFIED` o `PENDING_OR_REVIEW` (UC-047) |
| `notification_status` | `QUEUED_OR_REUSED` o `PENDING` (UC-058) |
| `smtp_attempted`, `retry_payment`, `safe_to_repeat_settlement` | Tots `false` |

Intranet només presenta `SIF_F1_CHARGE_COMMITTED` després de verificar els camps/UUID i el resultat remot tipat. Si ja ha intentat enviar la comanda i falla el retorn, la seva resposta és `COMMIT_OUTCOME_UNCERTAIN`, amb `payment_registered=null`, `invoice_issued=null`, `reconciliation_required=true` i `retry_payment=false`. **No interpretar el `null` com a `false`**. Abans del despatx, l'estat és `SETTLEMENT_NOT_DISPATCHED`, però no substitueix la comprovació del ledger original.

## 6. Fracció sobre factura existent (`installment.php`)

El gateway `InternalInstallmentPaymentGateway` requereix `action=register`, actor signat, rol habilitat i **exactament una** identitat `uuid_factura` / `num_visible`. Admet `input` tradicional i `payment_payload` del workspace. El payload del workspace preserva `idempotency_key=INTRANET|PAGAMENT|COMMAND:<UUIDv4>`, `movement_type=CHARGE`, `source_channel=INTRANET`, `method=MANUAL|TRANSFERENCIA`, `allocations` amb una sola assignació `INSTALLMENT_PAYMENT` de l'import exacte, segons `ManualInstallmentPaymentPayloadBuilder`.

La via històrica del builder pot interpretar aliases d'import, data, matrícula, referència, banc i `operation_id`; això **no implica** que el navegador pugui triar un pagament sense autorització o provar el fet bancari. Per reintents exactes s'ha de conservar l'operació original; un rebut nou el mateix dia requereix identitat pròpia, no un duplicat.

Si el CHARGE es confirma, `installment.php` afegeix opcionalment `web_projection`; si falla WEB, reté un resultat de pagament confirmat amb `status=PENDING` / `retry_payment=false`. No hi ha emissor fiscal alternatiu en aquest endpoint.

## 7. Errors, límits i regles d'interpretació

| Situació | Comportament documentable | Operació segura |
| --- | --- | --- |
| Hard-503 a pàgina/API de primera F1 | `HTTP 503`, `UNAVAILABLE`, sense entrar a servei | Cap despatx, cap canvi de flags des d'UI |
| Mètode no admès si es retirés la barrera | `405` al codi latent | Corregir client i autorització; no repetir cobrament |
| JSON/camps no admesos, import/número invàlid | Validació (habitualment 4xx, segons `JsonResponse`/`SifException`) | Corregir proposta, previsualitzar de nou |
| ACL/rol/CSRF/origen/HMAC no verificat | Denegació o ruta no disponible | No executar sense identitat vàlida |
| Factura rectificada, multi-F1 amb propietari ambigu, dades E1 incompletes | Conflicte/revisió fail-closed | Reconstruir font fiscal/comercial i autoritzar de nou |
| Doble referència/assignació divergent | Rebuig/conciliació | Inspeccionar original `UUID_PAYMENT`, no crear un segon CHARGE |
| Timeout o ACK perdut un cop s'ha despatxat | `COMMIT_OUTCOME_UNCERTAIN` | Conciliació SIF abans de qualsevol altra actuació |
| WEB, UC-047, UC-058 pendents després de COMMIT | `PENDING_OR_REVIEW` / `PENDING` | Recuperar **només** projecció/resum/outbox |
| Correu pendent | `QUEUED_OR_REUSED` no equival a `SENT` | Worker supervisat UC-058, no SMTP dins d'UC-023 |

**No s'inventa una correspondència universal HTTP→codi fiscal**: els errors exactes depenen de `JsonResponse::fromThrowable` i de les validacions de cada classe. Abans de GO cal afegir snapshots HTTP de 400/401/403/405/409/422/503, amb actor, `request_id` i correlació, i comparar-los byte a byte amb aquest contracte.

## 8. Punts de prova vinculats

`sif/tests/run-uc023-first-manual-settlement-release-fence-no-db.php`, `run-uc023-durable-fiscal-approval-no-db.php`, `run-uc023-first-manual-settlement-dispatch-pure.php`, `run-uc023-postcommit-manual-notice-pure.php`; `intranet/tests/uc023-first-manual-settlement-session-pure.php`, `uc023-fiscal-approval-session-pure.php`, `uc023-human-bank-review-ack-pure.php`. Runners **versionats**, no executats en aquesta consolidació. [Matriu de proves](2026-10-29-matriu-acceptacio-i-casos-limit.md) i [runbook](2026-10-29-runbook-recuperacio-i-gates.md).
