# UC-002 · Auditoria exhaustiva i traçabilitat · 2026-10-07

## 1. Tall i criteri

- Repositori: `orgmeriemprismacat-del/verifactu`.
- Tall revalidat: `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`. Els 13 commits posteriors a `a26e58f...` només toquen verificació runtime/documental VERI*FACTU i no modifiquen els fitxers UC-002 auditats.
- Branca de tancament funcional/documental: `audit/uc-002-closeout-2026-10-07` (PR #215). Els elements marcats `IMPLEMENTAT EN BRANCA` encara no formen part de `main` fins a la integració del PR.
- Criteri: `DOCUMENTAT`, `IMPLEMENTAT EN CODI`, `VERIFICAT ESTÀTICAMENT`, `VERIFICAT RUNTIME` i `PENDENT` són estats diferents.

## 2. Resum executiu

El refactor del 2026-10-04 va canviar materialment l’UC-002. La documentació del 2026-10-03 ja no era una representació fiable de l’ACTUAL: la intranet deixa de fer la mutació econòmica legacy i passa a actuar com a adaptador del SIF.

| Àrea | Estat 2026-10-07 |
|---|---|
| Pantalla/adaptador `/alumnes/pagaments/` | IMPLEMENTAT EN CODI |
| POST JSON / same-origin / permís intranet | IMPLEMENTAT EN CODI |
| HMAC + replay guard + actor/rol SIF | IMPLEMENTAT EN CODI |
| Idempotència `command_id` + hash payload | IMPLEMENTAT EN CODI |
| Deduplicació `DS_ORDER/reference` | IMPLEMENTAT EN CODI |
| `PaymentActionGateway` | IMPLEMENTAT EN CODI |
| Invariants monetaris i saldo pendent | IMPLEMENTAT EN CODI |
| Bloqueig rectificatives aïllades | IMPLEMENTAT EN CODI |
| TPV com a conciliació, no writer | IMPLEMENTAT EN CODI + BLOQUEIG SERVER-SIDE |
| Ledger per `ID_INSC` | IMPLEMENTAT; ATRIBUCIÓ OBLIGATÒRIA EN FACTURES D’INSCRIPCIÓ, AMBIGUS DERIVATS |
| Draft quan no existeix factura | FORA D’ABAST UC-002 → UC-001/origen |
| UC-104/105 complets | HANDOFF IMPLEMENTAT; TANCAMENT ALS UCs PROPIS |
| Família fiscal consolidada | HANDOFF UC-005; FORA D’ABAST UC-002 |
| Contracte JSON final únic | IMPLEMENTAT EN BRANCA (`outcome`) |
| CI/MySQL verd | NO ACREDITAT |
| E2E/preproducció | NO ACREDITAT |

## 3. Traça executable actual

`alumnes-pagaments.js` → `efectuarPagament.php` → `LegacyInvoiceReadContext` / `LegacyInvoiceMutationAuthorization` → `SifInternalApiClient` → API SIF signada → `InternalApiAuthenticator` → allowlist de rols → `PaymentActionGateway` → `PaymentService::registerPaymentInTransaction()` → `PaymentRepository` → `payment_transaction` / `payment_allocation` / `payment_external_receipt_claim` / `factura.ESTAT_COBRAMENT` + `payment_action_event`.

`Intranet::efectuarPagament()` existeix al blob legacy `daf685915414f923cec6becf07a20b127d52ee2f` (~1,48 MB) i continua sent un writer històric capaç de mutar pagaments/facturació. **No forma part de la traça executable UC-002 actual**; `Uc002LegacyPaymentBoundaryTest` blinda que `ajax/alumnes/efectuarPagament.php` no el cridi.

## 4. Troballes tancades des del 03/10

1. API `payments/register.php` POST-only.
2. HMAC i replay guard actius a la frontera.
3. allowlist de rols de pagament fail-closed.
4. `PaymentActionGateway` wired sense transaccions imbricades.
5. intranet amb `command_id` UUIDv4 i idempotència durable.
6. deduplicació del fet extern per `DS_ORDER`/referència.
7. resposta intranet JSON i rellegida del workspace SIF.
8. confirmació legacy retirada amb HTTP 410.
9. excés bloquejat abans d’INSERT i derivat a UC-104.
10. rectificatives/originals rectificades bloquejades per cobrament aïllat.
11. `INSTALLMENT_PAYMENT` no pot coexistir amb un pla `enrollment_allocations`, ha de tenir exactament una assignació de factura i `inscription_id` vàlida.
12. un pla de ledger explícit no pot repetir la mateixa `ID_INSC` en dues destinacions del mateix cobrament.
13. l’auditoria del cobrament guarda el rol efectiu que ha superat `SIF_PAYMENT_WRITE_ROLES`, no simplement el primer rol presentat per l’actor.
14. `is_claim`/variant `RECLAMACIO` queda fail-closed al workspace i `CLAIM_PAYMENT` queda rebutjat també a `/api/payments/register.php`; la mutació correspon exclusivament a UC-024.
15. si un fet extern porta `DS_ORDER` i referència bancària, tots dos identificadors es reclamen pel mateix `UUID_PAYMENT`; no poden apuntar a pagaments diferents ni reinterpretar l’`allocation_type`.
16. `movement_date`, `source_channel` i IDs d’inscripció tenen validació estricta al nucli; la validació no reescriu el payload i preserva el fingerprint d’idempotència.
17. deadlock, lock timeout i pèrdua transitòria de connexió PDO es classifiquen com `PENDING_RETRY`/503.
18. `/api/payments/register.php` queda restringit a `CHARGE`; devolucions i compensacions no poden entrar disfressades pel writer genèric.
19. TPV/Redsys queda bloquejat també a la frontera SIF (`method=REDSYS` o canal TPV/REDSYS*), no només al workspace; el destí és conciliació UC-025.
20. compensacions queden bloquejades al writer genèric tant per `method=COMPENSACIO` com per `allocation_type=CREDIT_COMPENSATION`; el destí és UC-006.
21. per `source_channel=INTRANET`, `TRANSFERENCIA`/ `MANUAL` exigeixen referència externa estable i la transferència exigeix banc també a la frontera SIF.
22. una factura amb cobertura `INSCRIPCIO` no pot crear el `payment_transaction` genèric sense fracció explícita o `enrollment_allocations`; el guard s’executa dins la transacció i abans de l’INSERT.
23. el finançament net de `factura_linia` resta `REFUND_EXIT` de la mateixa factura+inscripció, de manera que una devolució reobre capacitat per a un recobrament posterior sense sobreassignar el ledger.
24. imports UC-002 estan limitats al contracte `DECIMAL(12,2)`; els sumatoris d’estat de cobrament ja no fan conversió intermèdia a `float`.
25. `correlation_id`, `causation_id`, actor/rol/reason/error i altres camps d’auditoria es validen per tipus i longitud abans de MySQL; el workspace rebutja `bank/reference` JSON que no siguin strings.
26. `command_id` és la correlació canònica del cobrament intranet, compartida entre auditoria i ledger per inscripció.
27. el camí `registerPaymentInTransaction()` protegeix `createPayment()` amb un SAVEPOINT: si una cursa concurrent col·lisiona a `payment_external_receipt_claim` després d’haver inserit el row de pagament, l’intent parcial es desfà abans de buscar/reutilitzar el guanyador.
28. el callback `afterPersist` (ledger/auditoria terminal) queda fora del catch de duplicat del create, de manera que un `1062` d’una altra taula no es reinterpreta erròniament com una col·lisió d’identitat del cobrament.

## 5. Mancances obertes reals

### B-01 · Evidència runtime
Bloquejant. Falta suite MySQL/CI verda i E2E de preproducció. L’existència de tests no equival a execució satisfactòria.

### B-02 · Ledger per inscripció — TANCAT PER L’ABAST UC-002
`INSTALLMENT_PAYMENT` amb `inscription_id` inequívoca escriu `enrollment_fund_movement` dins la mateixa transacció. Per un cobrament inicial complet, `SifPaymentWorkspace` deriva un pla només quan totes les línies fiscals són `INSCRIPCIO`, úniques i sumen exactament el moviment; `PaymentEnrollmentFundAllocationService` el valida i persisteix. Qualsevol parcial, factura mixta o repartiment ambigu queda sense mutació i deriva a UC-23/UC-105.

### B-03 · Orígens sense factura — EXCLOU UC-002
La precondició d’UC-002 és una factura SIF existent. Si la cerca retorna `NO_SIF_INVOICE`, no s’executa UC-002: el draft/emissió correspon a UC-001 o al cas d’origen. El consumidor `ISSUE_AND_PAY` pot rebre un draft server-side preparat externament, però el productor no és criteri de tancament d’UC-002.

### B-04 · UC-104 / UC-105 — HANDOFF TANCAT A UC-002
UC-002 ja detecta i bloqueja correctament excés/reassignació; els orquestradors append-only complets pertanyen als seus casos específics.

### B-05 · Família fiscal — HANDOFF UC-005
El codi és fail-closed davant original rectificada/factura R*. UC-002 no cobra una família fiscal sense resolució; la consolidació i decisió pertanyen a UC-005.

### B-06 · Contracte de resultat — TANCAT EN BRANCA
`PaymentOutcomeMapper` manté HTTP + camps de compatibilitat i afegeix un únic `outcome` tipificat: `CREATED | REUSED | CONFLICT | PENDING_RETRY | ERROR`. Els documents ACTUAL de l’UC-002 adopten aquest contracte; les formulacions anteriors queden com a història d’auditoria.

### B-07 · Rebuigs previs al gateway — TANCAT AMB POLÍTICA EXPLÍCITA
Després d’una HMAC vàlida, JSON invàlid i rol denegat deixen `payment_action_event` terminal `REJECTED` (`VALIDATION_REJECTED` / `ACCESS_DENIED`). Una petició que no supera l’autenticació HMAC no genera event funcional de negoci: no existeix encara un actor fiable i el trànsit no autenticat queda fora del ledger econòmic/funcional. Aquesta separació és deliberada.

## 6. Verificació CI observada

Al PR #215 del 2026-10-08, `SIF PHP MySQL tests` (run `37742708465`), `SIF checks` (run `37742708750`) i `Intranet AO batch checks` (run `37742708444`) acaben en `failure` abans d’exposar cap step; els jobs retornen `steps=[]` i els logs no són recuperables. Com que el mateix patró afecta un workflow sense MySQL, l’evidència apunta a un bloqueig de provisionament/runner de GitHub Actions anterior a l’execució del codi.

No es classifica, per tant, com a regressió UC-002 ni com a suite verda. Per desacoblar el tancament funcional d’aquesta incidència d’infraestructura s’han afegit:

- `sif/scripts/preflight-uc002-payment.php`;
- `sif/scripts/verify-uc002-payment-evidence.php`;
- `uc-002-runbook-preproduccio.md`.

La validació final exigeix una execució controlada del mateix commit en `sif_test*`/preproducció mentre el runner no sigui funcional.

## 7. Criteri de tancament

UC-002 es podrà marcar `VERIFIED / READY FOR DELIVERY` quan:

1. documentació i codi mantinguin el mateix ACTUAL;
2. hi hagi un run MySQL/CI útil i verd;
3. s’executi E2E nominal + reintent + conflicte + parcial + factura abans de cobrament;
4. es conservin els handoffs fail-closed documentats cap als UCs relacionats;
5. la configuració efectiva d’HMAC, rols i endpoints quedi comprovada a l’entorn de validació.

## 8. Artefactes

- `../06-fitxes-funcionals/uc-002.md`
- `uc-002-classes-actual-final.md`
- `uc-002-sequencies-actual-final.md`
- `uc-002-activitats-pagines-actual-final.md`
- `uc-002-inventari-codi-php-js-actual-final-2026-10-03.md`
- `uc-002-pagaments-sif-auditoria-refactor-2026-10-04.md`
- `uc-002-runbook-preproduccio.md`
- `../../sif/scripts/preflight-uc002-payment.php`
- `../../sif/scripts/verify-uc002-payment-evidence.php`

## 9. Continuació d’implementació — 2026-10-08

- `InstallmentEnrollmentFundAllocationService`: IMPLEMENTAT EN BRANCA.
- `PaymentEnrollmentFundAllocationService`: IMPLEMENTAT EN BRANCA per plans deterministes; rebutja sobreassignació, plans incompatibles amb el cobrament i una mateixa `ID_INSC` repetida.
- el registre genèric `payments/register.php` persisteix el ledger per inscripció abans del commit del cobrament.
- `PaymentPayloadValidator` rebutja una semàntica contradictòria: una fracció no pot portar simultàniament `INSTALLMENT_PAYMENT` i `enrollment_allocations`, exigeix exactament una assignació de factura i `inscription_id` enter positiu estricte; també valida canal controlat i data real/no futura sense alterar el payload idempotent.
- `PaymentOutcomeMapper`: IMPLEMENTAT EN BRANCA; `CREATED | REUSED | CONFLICT | PENDING_RETRY | ERROR`, inclosos errors PDO transitoris com deadlock/lock timeout/connexió perduda.
- JSON invàlid i rol denegat després d’HMAC: `payment_action_event` amb `REJECTED`.
- HMAC invàlid/no autenticat: cap escriptura al ledger funcional per evitar que trànsit no autenticat generi events de negoci.
- `PaymentAuditContextFactory` rep `effective_role`; el registre guarda el rol que realment ha autoritzat el cobrament i valida que formi part dels rols autenticats.
- font legacy revalidada via blob: `Intranet.php` no és buit; conté permisos i writer històric. El writer queda físicament present però exclòs de la frontera UC-002.
- reclamacions: `SifPaymentWorkspace` retorna `ROUTE_CLAIM_PAYMENT / UC-24` sense mutació, i l’API genèrica rebutja `CLAIM_PAYMENT` amb `UC002_CLAIM_ROUTE_REQUIRED`.
- TPV/Redsys: el workspace i l’API genèrica rebutgen la mutació directa; `UC002_RECONCILIATION_ROUTE_REQUIRED` conserva el handoff a conciliació.
- compensacions: el workspace deriva a UC-006 i l’API genèrica rebutja `COMPENSACIO/CREDIT_COMPENSATION` amb `UC002_COMPENSATION_ROUTE_REQUIRED`.
- cobrament intranet: referència externa estable obligatòria; `TRANSFERENCIA` exigeix també banc a UI i API.
- factures cobertes per inscripcions: `assertAttributionContract()` s’executa abans de crear `payment_transaction`.
- recobrament després de devolució: `REFUND_EXIT` redueix el finançament net de línia i permet tornar a atribuir només la capacitat realment reoberta.
- precisió: imports limitats a `DECIMAL(12,2)` i sumatoris de cobrament sense `float`.
- proves noves: `PaymentPayloadValidatorTest`, `PaymentEnrollmentFundAllocationServiceTest`, `PaymentAuditContextFactoryTest` i reforç de `Uc002LegacyPaymentBoundaryTest`.
- PR de validació: `#215` en esborrany.
- GitHub Actions del PR continuen fallant abans d’exposar cap `step`, inclòs un workflow sense MySQL; no hi ha evidència de test UC-002 executat ni fallit. El runbook + preflight + verificador deixen preparada l’evidència controlada alternativa.

## 10. Estat de lliurament després del tancament d’abast

**CODI UC-002:** IMPLEMENTAT EN BRANCA.  
**DOCUMENTACIÓ:** ALINEADA AMB EL CODI.  
**BLOQUEIG RESTANT:** exclusivament verificació runtime: CI/MySQL útil, E2E/preproducció i comprovació efectiva de configuració HMAC/rols/endpoints. Els UCs relacionats no bloquegen UC-002 si el handoff fail-closed queda conservat.
