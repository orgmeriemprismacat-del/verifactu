# UC-009 — Traçabilitat, comprovacions i acceptació (09/10/2026)

**Baseline:** `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`. Les rutes `codi-drive/` són **còpies de procedència**, no comprovants de desplegament. Les rutes de proves indiquen **casos escrits**, no execució al tall actual. UML: [01-uml-actual-final](01-uml-actual-final-2026-10-09.md).

## 1. Matriu UC → acció → pàgina → codi → dada → UML → prova/evidència

| Acció | Pàgina / component | Endpoint / mètode executiu | Dades afectades / consultades | UML | Prova escrita o evidència a exigir | Estat |
| --- | --- | --- | --- | --- | --- | --- |
| Consultar resum | P-AEAT-02, JS `loadSummary()` | bridge → `operations.php` `summary` → `AeatOperationsReadRepository::summary()` | `fiscal_queue`, incidències | §5 | `AeatOperationsReadRepositoryTest`, UI READ real | IMPLEMENTAT en codi, E2E NO VERIFICAT |
| Filtrar cua | P-AEAT-03, JS `loadQueue()` | `list` → `listQueue()` | cua/status/limit | §5 | `AeatOperationsReadRepositoryTest` i filtre UI | IMPLEMENTAT, E2E NO VERIFICAT |
| Veure detall | P-AEAT-04/05, JS `loadDetail()` | `detail` → `detail()` | `fiscal_queue`, `aeat_submission_attempt`, errors | §5 | `AeatOperationsReadRepositoryTest`, permisos detall | IMPLEMENTAT, E2E NO VERIFICAT |
| Preflight operador | P-AEAT-07, JS `showPreflight()` | `preflight` → `AeatPreflight::check()` | entorn/config (no muta BD a main) | §5/6 | `AeatPreflightTest`, `AeatIntranetUiContractTest` | INCOMPLET a main (schema/F3 absents) |
| Autorització operativa | P-AEAT-01/08/09 | pàgina/bridge/HMAC/`InternalApiAuthenticator::authenticate()` | actor, rols, `internal_api_request` | §5 | `InternalApiAuthenticatorTest`, E2E sessions i rols | IMPLEMENTAT, ROLS REALS NO VERIFICATS |
| Conciliar terminal | P-AEAT-06 | JS `reconcile()` → `AeatReviewReconciliationService::reconcile()` | cua REVIEW, attempt terminal, incidències/auditoria | §5/7 | `AeatReviewReconciliationServiceTest`, no segon SOAP | IMPLEMENTAT, contracte release HEAD pendent |
| Conciliar evidència | P-AEAT-06 | JS `reconcileEvidence()` → `AeatEvidenceReconciliationService::reconcile()` | `EVIDENCE_ID`, response/hash, attempt UNCERTAIN | §5/7 | `AeatEvidenceReconciliationServiceTest`, bundle adversarial | IMPLEMENTAT, binding TEST/PROD pendent |
| Executar worker | P-AEAT-10 | `run-aeat-worker.php` → `SerialWorker::runOnce()` → `FiscalQueueProcessor` | `fiscal_queue`, `factura_registres`, `aeat_submission_attempt` | §4/6/7 | `AeatWorkflowTest`, `FiscalQueueProcessorTest`, worker real controlat | IMPLEMENTAT, schema/F3 bypass a main |
| Persistent attempt | P-AEAT-10 | `AeatSubmissionAttemptRepository::begin()` | `ENVIRONMENT`, `ENDPOINT_CODE`, `REQUEST_HASH`, `EVIDENCE_ID` | §3/4 | prova mode TEST/PROD + release id | P0: `preproduction` fix a main |
| Guardar release PROD | P-AEAT-12 | `AeatReleaseGate` + repositori, migració de #213 | `aeat_submission_attempt.RELEASE_ID` | §3/6 | `SifSchemaTest`, `AeatReleaseGateTest`, prova migration | PROPOSTA A #213, ABSENT a main |
| Evidència de resultat | P-AEAT-10 | `EvidenceStore`, `EvidenceVerifier`, attempt | bundle privat, hashes, resposta | §4/7 | `AeatIntegrityTest`, tamper/mismatch tests | IMPLEMENTAT PARCIAL; hardening #213 pendent |
| Alta de menú | P-AEAT-11 | `preflight-sif-registres-aeat-menu.php` | `apartats` operativa | §1 | captura + consulta BD PRE, accés denegat | NO VERIFICAT DESPLEGAT |

## 2. Entrades i controls d'errors

| Categoria | Comportament exigible | Evidència present i límit |
| --- | --- | --- |
| Sessió/rol | READ per consulta, READ+RECONCILE per escriure, denegar sense rol | Implementació PHP/API inspeccionada; cap perfil real provat |
| CSRF | exigir token per `reconcile`/`reconcile_evidence` | bridge `sifAeat.php:58-66`; cap prova navegador real |
| HMAC/idempotència | petició interna autenticada i anti-replay; no duplicar enviament | client + authenticator; cal prova real de replays/timeout |
| Concurrència | només owner de cua, fencing, worker serial | PR històriques #17/#133; cal suite MySQL del HEAD |
| Integritat | snapshot fiscal immutable, resposta ancorada | repositori en main; manca comparació final #213 + test adversarial |
| Errors | sense leak de secrets/excepcions SQL | API i preflight main encara no compleixen el redaction de #213 |
| F3 | no enviar factures fora de l'abast fiscal declarat | l'auditoria F3 existeix al CLI preflight, **no gate a worker main** |
| Retrys | `REVIEW` no es resol per retry cec | test escrit; cal evidència runtime |

## 3. Paquet de port selectiu #213, ordre i dependències

| Ordre | Peces de #213 | Condició abans de portar a main | Risc |
| --- | --- | --- | --- |
| 0 | Revisar HEAD de main i PR #180/#229/#236 i altres SIF | cap component compartit substituït cegament | regressió transversal |
| 1 | `aeat_submission_attempt.RELEASE_ID` + `AeatSubmissionAttemptRepository` + `SerialWorker` + `run-aeat-worker.php` | migració validada en MySQL, TEST conserva NULL, PROD exigeix valor vàlid | P0 |
| 2 | `AeatEvidenceReconciliationService`, `EvidenceVerifier`, `AeatReviewReconciliationService` | mismatch DB/bundle FAIL, terminal requereix resposta HTTP 200 ancorada | P0 |
| 3 | `MigrationRunner::inspect()`, `InvoiceTypeCoverageAuditService` als worker/CLI/API + `AeatPreflight` | tots els gates fallin tancats, `ready_to_send === ok` | P0 |
| 4 | Error redaction, plantilles secrets, `RELEASE_ID` al read model/UI, tests | no exposar XML/secrets/gate file, `SIF_AEAT_PRODUCTION_ENABLED=0` en plantilla | P1 |
| 5 | Separar el `codi-drive` modificat cap a `intranet/` | comparar amb original i permisos/menu/sessió/consumidors, no copiar carpeta | P1 |
| 6 | CI focalitzat i acceptació PRE | executat al HEAD real, certificat privat, enviament AEAT TEST i evidències | bloqueig lliurament |

**No aplicar la migració nova de manera aïllada ni activar PROD.** PR #213 no s'ha de fusionar com a unitat (214 ahead/193 behind a l'inici del tall).

## 4. Registre de proves i estats

| Comprovació | Dada real revisada | Resultat |
| --- | --- | --- |
| GitHub baseline main | HEAD `eda2f15fb6dc3bef8a3d78313e5f86b4d905e660` | VERIFICAT Git |
| PR #213 vs main | branques divergides, no mergeable | VERIFICAT Git |
| Codi `run-aeat-worker.php` | sense schema/F3 guard, blob `0c672b...` | VERIFICAT estàtic |
| Codi attempts | `preproduction` hardcoded, blob `6066a153...` | VERIFICAT estàtic |
| PR #213 correccions | fitxers, migració, UML i proves escrites | DOCUMENTAT i IMPLEMENTAT EN BRANCA; NO PROVAT al HEAD actual |
| GitHub Actions run `37795455758` | `failure`, job `steps=null` | NO EXECUTAT cap test; incidència infra CI |
| Lint PHP/JS i test suite HEAD d'aquesta PR | no executats | PENDENT |
| PRE TEST amb certificat | sense evidència | PENDENT |
| PROD | sense qualificació | NO-GO |

**No usar:** `TESTED`, `VERIFIED`, `DEPLOYED`, `PREPROD_ACCEPTED`, `PRODUCTION_READY` per al HEAD nou mentre no hi hagi proves i acte operatiu.

## 5. Evidències obligatòries per a la revisió independent

1. HEAD SHA i diff exacte de les PR selectives, més conflictes resolts contra main.
2. Lint de PHP/JS i suite focalitzada amb MySQL aïllat; noms de tests, pass/fail i logs reals.
3. Captures i permisos de P-AEAT-01…11, inclòs usuari denegat i token CSRF invàlid.
4. Escrutini del ledger TEST/PROD/RELEASE_ID i integritat d'evidències sense secrets.
5. PRE: certificat, request/response AEAT TEST, CSV si n'hi ha, fitxers de prova i resposta verificats, sense segona tramesa en reconciliació.
6. GO/NO-GO signat. Fins aleshores **UC-009 parcialment auditada, no entregable operativament**.
