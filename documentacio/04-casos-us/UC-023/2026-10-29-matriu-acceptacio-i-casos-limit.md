# UC-023 — Matriu d'acceptació funcional i proves reproduïbles

**Tall auditat:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (29/10/2026). **Estat:** matriu preparada, **execució no realitzada** en aquesta revisió. Mai inferir `PASS` pel nom d'un runner o pel `merged=true` d'una PR. Basada en [contractes API](2026-10-29-contractes-api-errors-i-estats.md), [decisions aprovades](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md) i el [dossier de traçabilitat](2026-10-29-auditoria-documental-tracabilitat.md).

## 1. Criteris d'acceptació verificables

**AC-023-01 — Evidència de fons:** cap pulsació del navegador, checkbox, previsualització fiscal ni revisió humana sense persistència i verificació independent pot constituir un CHARGE. TPV requereix el camí acreditat de PSP i no la declaració BBVA/Caixa.

**AC-023-02 — Factura existent:** una fracció assignada a F1/A elegible no provoca `issueInvoice()` ni nous registres fiscals d'alta. S'ha de verificar inscripció, factura, saldo, rector fiscal de la factura i procedència del rebut original.

**AC-023-03 — Primera F1 manual:** si el fet fiscal exigeix nova F1 i existeix rebut legítim sense cobertura prèvia, emissió fiscal canònica, CHARGE i assignacions queden dins **una única transacció SIF**. No registrar F1 sola ni CHARGE sol.

**AC-023-04 — Imports i temps:** DECIMAL exacte, preu brut, components de descompte, net, import de fracció i `fiscal_timing=ON_RECEIPT` amb `ADVANCE|POST_SERVICE` han de venir de snapshot SIF verificat. El temps acadèmic no crea cobraments ficticis.

**AC-023-05 — Destinatari fiscal:** no substituir receptor d'una F1 ja emesa. Primera F1 requereix proposta previsualitzada, receptor complet, confirmació explícita, operació/fingerprint idèntics i aprovació immutable `uc023_fiscal_approval` amb audit SIF.

**AC-023-06 — Identitat única i replay:** una referència bancària, `DS_ORDER`, `UUID_REVIEW`, `UUID_OPERATION` i `UUID_PAYMENT` no s'han de reutilitzar per generar fons duplicats. Repetició equivalent recupera el resultat original quan la via ho admet, discrepància exigeix REVIEW.

**AC-023-07 — Concurrència:** bloquejos de fila i unicitat física mantenen invariants quan dos operadors/envits competeixen per referència o cobertura.

**AC-023-08 — COMMIT ambigu:** timeout/ACK perdut després d'haver iniciat despatx torna incertesa i no genera nova comanda econòmica. No interpretar error de WEB/UC-058 com a rollback del SIF.

**AC-023-09 — Postcommit:** projector UC-047 i outbox UC-058 consumeixen únicament factura/CHARGE originals. SMTP és etapa diferent de `QUEUED_OR_REUSED`.

**AC-023-10 — Autorització/observabilitat:** HMAC amb ruta/cos, rol, CSRF, sessió, auditoria, idempotència i entorn; absència de dades personals, credencials i referències bancàries completes a errors o logs públics.

**AC-023-11 — Fiscal global:** abans del GO verificar registre d'alta, numeració, cadena, QR/PDF, cua/remissió AEAT i la versió de la declaració responsable del **SIF**. No exigir declaració legal per UC.

**AC-023-12 — Invariants de release:** `503` i flags OFF han de mantenir-se abans d'autorització conjunta; no basta passar tests purs per eliminar-los.

## 2. Matriu funcional i negativa

Totes les files comencen amb **PENDENT D'EXECUCIÓ D'AQUEST TALL**; els runners citats existeixen a `main`, però no s'han executat aquí. L'estat `REVIEW` és criteri esperat de comportament segur, no prova que la UI l'hagi mostrat.

| ID | Preparació / estímul | Oracle verificable | Fitxer de test / prova complementària | Nivell pendent |
| --- | --- | --- | --- | --- |
| F01 | F1 existent, factura vigent, rebut verificat 40,00 EUR | 1 CHARGE, 1 assignació a F1, **0 F1 noves** | `Integration/ManualInstallmentPaymentServiceTest.php`; ledger SELECT | PHP+MySQL+HTTP |
| F02 | 2 rebuts diferents mateix dia amb `operation_id` diferents | 2 UUID_PAYMENT, assignacions exactes, no col·lisions | `Unit/ManualInstallmentPaymentPayloadBuilderTest.php` | PHP+MySQL |
| F03 | Reenviar exactament el mateix rebut amb identitat original | Reutilització o reconciliació original, 0 nou CHARGE | `run-uc023-generic-installment-replay-no-db.php` | PHP+MySQL |
| F04 | Referència externa existent i quantia diferent | Conflicte/REVIEW, saldo i ledger intactes | `run-uc023-shared-ledger-directed.php` | MySQL, dues sessions |
| F05 | Factura absent per ruta de F1 existent | Rebuig, **no** factura improvisada | `Integration/InternalInstallmentPaymentGatewayTest.php` | PHP+HTTP |
| F06 | F1 rectificada o multi-F1 no reconciliada | Conflicte/REVIEW, no assignar fons | `run-uc023-invoice-coverage-pure.php` | MySQL |
| F07 | Rebut primera fracció sense F1, classificació fiscal/contracte complet i aprovat | F1+CHARGE+assignacions+audit+registre fiscal en COMMIT únic | `run-uc023-first-manual-atomic-handoff-no-db.php`, `run-uc023-first-manual-atomic-postcondition-no-db.php` | PHP+MySQL+HTTP+fiscal |
| F08 | Primera F1 sense registre fiscal aprovat | Fail-closed abans de F1/CHARGE | `run-uc023-durable-fiscal-approval-no-db.php` | PHP+MySQL |
| F09 | Receptor editat després de PREVIEW, fingerprint antic | `CONFIRM` rebutjat, zero aprovació | `uc023-fiscal-approval-session-pure.php` | PHP+HTTP |
| F10 | Dos aprovacions divergents per `UUID_OPERATION` | No duplicar aprovació; exigir conciliació i audit | `run-uc023-durable-fiscal-approval-no-db.php` | MySQL dues sessions |
| F11 | Factura parcial però `PRICE_SNAPSHOT_JSON` incomplet | No reconstruir descomptes o imports des del navegador | `run-uc023-commercial-amount-guard-pure.php` | PHP+fixtures |
| F12 | Fiscal timing no confirmat o E1 absent | No aprovar ni emetre F1 | `run-uc023-first-manual-fiscal-payload-no-db.php` | PHP+fiscal |
| F13 | Operació `CURS_PAYMENT` amb més d'una F1 aliena | Preflight no inventa destí | `run-uc023-commercial-scope-readonly-no-db.php` | PHP+MySQL |
| F14 | Revisió BBVA/Caixa amb acceptació humana i referència bancària existent | UUID_REVIEW/audit sense crear CHARGE/F1 | `uc023-human-bank-review-ack-pure.php`, `run-uc023-human-bank-review-policy-pure.php` | PHP+HTTP+MySQL |
| F15 | TPV amb checkbox de revisió bancària | Rebuig de revisió manual; derivació a UC-025 | `uc023-passar-pagaments-form-policy-test.php` | PHP+HTTP |
| F16 | Canviar matrícula, import o receptor després d'ACK | Invalida confirmacions locals; SIF revalida | `uc023-passar-pagaments-form-no-browser.test.cjs` | Node+browser real |
| F17 | Repetir UUID_REVIEW després de COMMIT original | No segon F1/CHARGE; revisar resultat original | `uc023-first-manual-settlement-session-pure.php` | PHP+MySQL |
| F18 | Simular timeout després del COMMIT | `COMMIT_OUTCOME_UNCERTAIN`; cap retry monetari | `run-uc023-first-manual-atomic-handoff-no-db.php` | PHP+HTTP fault injection |
| F19 | Caiguda WEB després de CHARGE | CHARGE confirmat, `PENDING_OR_REVIEW`, recuperació només WEB | `run-uc023-postcommit-boundary-no-db.php`, `run-uc023-family-postcommit-recovery-no-db.php` | PHP+MySQL+WEB |
| F20 | WEB PROJECTED però resum UC-047 incorrecte | UC-058 no encola rebut com a confirmat | `run-uc023-postcommit-manual-notice-pure.php` | PHP+DB/outbox |
| F21 | Outbox notificació repetida `SENDING`/`SENT` | Només `idempotency_reused=true` i UUID original, mai nou SMTP en UC023 | `run-uc023-uc058-outbox-result-pure.php` | PHP+MySQL |
| F22 | Un CHARGE compartit entre N factures/matrícules | `payment_allocation` N, import quadrat, cap doble imputació | `run-uc023-shared-ledger-directed.php`, #702 | MySQL+E2E UC-006/088 |
| F23 | Baixa, canvi, devolució parcial i rectificació posterior | Reté atribució dels fons; moviment monetari ≠ correcció fiscal | #702, UC-006/027/071/072 | MySQL+E2E |
| F24 | Usuari sense permís/CSRF incorrecte/HMAC invàlid | Accés denegat abans de mutació; audit sense exposar secret | `uc023-human-bank-review-composition-no-db.php`, proves ACL | HTTP real |
| F25 | Ambients incorrectes, flags OFF | Gates de release, 503 predispatch, cap mutació | `run-uc023-first-manual-settlement-release-fence-no-db.php`, `run-uc023-fiscal-approval-release-fence-no-db.php` | PHP+HTTP |
| F26 | First F1 fiscal completa | Alta canònica, fiscal sequence/hash/AEAT queue, PDF/QR associats i custòdia | `run-uc023-fiscal-record-hash-no-db.php`, tests SIF compartits | MySQL+PDF/QR+AEAT TEST |

## 3. Categories i preparació de dades

- **Pures PHP:** usar el runner existent `sif/tests/run-uc023-*.php` i `intranet/tests/uc023-*.php` amb `php -l` i PHP real; consignar execució per fitxer, commit i versió. Els fitxers `*-no-db.php` amb fakes **no acrediten** MySQL, bloquejos físics ni HMAC HTTP.
- **Node/JS:** executar `intranet/tests/uc023-*.test.cjs` amb versió Node, després prova amb navegador real per invalidació d'estat i peticions asincròniques.
- **MySQL8 real:** BD aïllada, migracions aplicades i verificades, dos processos/sessions per `FOR UPDATE`, unicitat i rollback; snapshots de taules SIF abans/després, sense dades productives.
- **HTTP autenticat:** Intranet, SIF/PAY del **mateix entorn**, secrets de test, rol/CSRF/HMAC, 503 de release i codis/JSON tipats. Un endpoint darrere 503 només pot demostrar el gate, **no** els casos funcionals interns per HTTP.
- **Integració:** WEB `IDPAG`, SIF `commercial_operation`, Intranet dades fiscals, UC047 resum WEB i UC058 outbox. Les proves E2E de Redsys/TPV i de compartits pertanyen als fronts propietaris.
- **Fiscal:** validar F1/E1/IVA exempt quan pertoqui, canvis de receptor, dates, numeració/encadenament, QR/document, enviaments simulat i real TEST segons modalitat; no usar PROD.

### 3.1. Fitxa d'evidència obligatòria per cas

```text
ID_CAS:
TALL_MAIN_SHA: 6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7
ARBRE/BRANCA_PROVA:
FITXER_TEST_I_BLOB_SHA:
VERSIO_PHP_NODE_MYSQL:
ENTORN_BD_I_MIGRACIONS:
DATA_EXECUCIO:
COMANDA_EXECUTADA:
RESULTAT: PENDENT | PASS | FAIL | BLOCKED
LOG/ARTEFACTE:
ROWS_ABANS_DESPRES:
UUID_OPERATION/FACTURA/PAYMENT: (anonimitzats)
VERIFICACIO_FISCAL_INDEPENDENT:
INCIDENCIA_I_REVISOR:
```

No incloure NIF, domicilis, dades bancàries completes, secrets HMAC o PII en evidències públiques. Si el repo és privat, aplicar igualment minimització.

## 4. Gates i criteri de tancament

- **G0 — Documental:** requisit→document→diagrama→codi→prova, sense contradicció material ni links trencats.
- **G1 — Sintaxi i unitàries:** executar i registrar PHP/JS reals; no substituir per inspeccions estàtiques.
- **G2 — MySQL i transacció:** unicitat, locks, idempotència, rollback, COMMIT/ACK incert i conciliació.
- **G3 — HTTP i seguretat:** ACL/CSRF/HMAC, separació DEV/TEST/PRE, 503 hard provat abans de qualsevol habilitació.
- **G4 — Fiscal:** emissió, E1, numeració/hash, documents PDF/QR, cua i modalitat AEAT, declaració global SIF.
- **G5 — Postcommit E2E:** UC002/023/047/058, compartits UC006 i canal de TPV UC025, sense dobles diners.
- **G6 — Desplegament:** runbook, migracions autoritzades, verificacions hosting/FTP, gates d'activació separats. **Cap GO automàtic** en aquest lot documental.

**Estat actual de la matriu:** preparada i versionada en branca documental. Els casos encara necessiten execució, proves i logs. Seguiment [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239) i [#702](https://github.com/orgmeriemprismacat-del/verifactu/issues/702).
