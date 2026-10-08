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
| TPV com a conciliació, no writer | IMPLEMENTAT EN CODI |
| Ledger per `ID_INSC` | IMPLEMENTAT PER CASOS DETERMINISTES; AMBIGUS DERIVATS |
| Draft quan no existeix factura | FORA D’ABAST UC-002 → UC-001/origen |
| UC-104/105 complets | HANDOFF IMPLEMENTAT; TANCAMENT ALS UCs PROPIS |
| Família fiscal consolidada | HANDOFF UC-005; FORA D’ABAST UC-002 |
| Contracte JSON final únic | IMPLEMENTAT EN BRANCA (`outcome`) |
| CI/MySQL verd | NO ACREDITAT |
| E2E/preproducció | NO ACREDITAT |

## 3. Traça executable actual

`alumnes-pagaments.js` → `efectuarPagament.php` → `LegacyInvoiceReadContext` / `LegacyInvoiceMutationAuthorization` → `SifInternalApiClient` → API SIF signada → `InternalApiAuthenticator` → allowlist de rols → `PaymentActionGateway` → `PaymentService::registerPaymentInTransaction()` → `PaymentRepository` → `payment_transaction` / `payment_allocation` / `payment_external_receipt_claim` / `factura.ESTAT_COBRAMENT` + `payment_action_event`.

`Intranet::efectuarPagament()` ja no forma part d’aquesta traça.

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
- generic `payments/register.php` detecta `INSTALLMENT_PAYMENT` i persisteix la seva atribució per `ID_INSC` abans del commit.
- `PaymentOutcomeMapper`: IMPLEMENTAT EN BRANCA; `CREATED | REUSED | CONFLICT | PENDING_RETRY | ERROR`.
- JSON invàlid i rol denegat després d’HMAC: `payment_action_event` amb `REJECTED`.
- HMAC invàlid/no autenticat: cap escriptura al ledger funcional per evitar que trànsit no autenticat generi events de negoci.
- PR de validació: `#215` en esborrany.
- GitHub Actions del PR continuen fallant abans d’exposar cap `step`, inclòs un workflow sense MySQL; no hi ha evidència de test UC-002 executat ni fallit. El runbook + preflight + verificador deixen preparada l’evidència controlada alternativa.

## 10. Estat de lliurament després del tancament d’abast

**CODI UC-002:** IMPLEMENTAT EN BRANCA.  
**DOCUMENTACIÓ:** ALINEADA AMB EL CODI.  
**BLOQUEIG RESTANT:** exclusivament verificació runtime: CI/MySQL útil, E2E/preproducció i comprovació efectiva de configuració HMAC/rols/endpoints. Els UCs relacionats no bloquegen UC-002 si el handoff fail-closed queda conservat.
