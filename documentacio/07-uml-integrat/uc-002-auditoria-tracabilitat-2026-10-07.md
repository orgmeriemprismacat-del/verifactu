# UC-002 · Auditoria exhaustiva i traçabilitat · 2026-10-07

## 1. Tall i criteri

- Repositori: `orgmeriemprismacat-del/verifactu`.
- Tall revalidat: `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`. Els 13 commits posteriors a `a26e58f...` només toquen verificació runtime/documental VERI*FACTU i no modifiquen els fitxers UC-002 auditats.
- Branca de tancament documental: `audit/uc-002-closeout-2026-10-07`.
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
| Ledger per `ID_INSC` | INSTALLMENT IMPLEMENTAT EN BRANCA; MULTIINSCRIPCIÓ GENÈRICA PARCIAL |
| Draft server-side per tots els orígens | PARCIAL |
| UC-104/105 complets | PENDENT EN CASOS RELACIONATS |
| Família fiscal consolidada | PENDENT |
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

### B-02 · Ledger per inscripció — PARCIALMENT TANCAT
`INSTALLMENT_PAYMENT` amb `inscription_id` inequívoca ja escriu `enrollment_fund_movement` dins la mateixa transacció, tant al gateway UC-023 com al `payments/register.php` utilitzat per `/alumnes/pagaments/`. Es valida que el mateix `UUID_PAYMENT` no es reatribueixi a una altra inscripció i que la línia fiscal no quedi sobreassignada. Continua pendent només el repartiment genèric multiinscripció quan no hi ha instrucció explícita; no s’inventa cap repartiment.

### B-03 · Orígens sense factura
Queden productors server-side de draft per completar segons l’origen abans de poder executar `issueInvoice(payment)` de forma segura en tots els casos.

### B-04 · UC-104 / UC-105
UC-002 ja detecta i bloqueja correctament excés/reassignació; els orquestradors append-only complets pertanyen als seus casos específics.

### B-05 · Família fiscal
El codi és fail-closed davant original rectificada/factura R*. Falta una vista econòmica consolidada si negoci ha de permetre cobrament sobre la família fiscal.

### B-06 · Contracte de resultat — TANCAT EN BRANCA
El codi usa HTTP + `ok`, `idempotency_reused`, `resolution`, `route`; alguns documents històrics exigeixen l’enum `CREATED/REUSED/CONFLICT/PENDING_RETRY/ERROR`. Cal unificar documentació i/o codi.

### B-07 · Rebuigs previs al gateway — TANCAT AMB POLÍTICA EXPLÍCITA
`PaymentActionGateway` audita l’operació un cop superades autenticació/rol/JSON. Si UC-86 exigeix `payment_action_event` per cada intent rebutjat abans d’aquest punt, falta wiring específic.

## 6. Verificació CI observada

El run `37494913793` de `SIF PHP MySQL tests` sobre `8beb42d...` consta `failure`; el job retornat pel connector no exposa steps i el log descarregable no estava disponible. Aquesta evidència no permet atribuir la fallada a UC-002.

## 7. Criteri de tancament

UC-002 es podrà marcar `VERIFIED / READY FOR DELIVERY` quan:

1. documentació i codi mantinguin el mateix ACTUAL;
2. hi hagi un run MySQL/CI útil i verd;
3. s’executi E2E nominal + reintent + conflicte + parcial + factura abans de cobrament;
4. es resolgui explícitament B-02 i B-06;
5. els pendents transversals que siguin requisit del lliurable tinguin evidència o una exclusió formal traçada.

## 8. Artefactes

- `../06-fitxes-funcionals/uc-002.md`
- `uc-002-classes-actual-final.md`
- `uc-002-sequencies-actual-final.md`
- `uc-002-activitats-pagines-actual-final.md`
- `uc-002-inventari-codi-php-js-actual-final-2026-10-03.md`
- `uc-002-pagaments-sif-auditoria-refactor-2026-10-04.md`

## 9. Continuació d’implementació — 2026-10-08

- `InstallmentEnrollmentFundAllocationService`: IMPLEMENTAT EN BRANCA.
- generic `payments/register.php` detecta `INSTALLMENT_PAYMENT` i persisteix la seva atribució per `ID_INSC` abans del commit.
- `PaymentOutcomeMapper`: IMPLEMENTAT EN BRANCA; `CREATED | REUSED | CONFLICT | PENDING_RETRY | ERROR`.
- JSON invàlid i rol denegat després d’HMAC: `payment_action_event` amb `REJECTED`.
- HMAC invàlid/no autenticat: cap escriptura al ledger funcional per evitar que trànsit no autenticat generi events de negoci.
- PR de validació: `#215` en esborrany.
- GitHub Actions del PR continuen fallant abans d’exposar cap `step`, igual que `main`; no hi ha evidència de test UC-002 executat ni fallit.
