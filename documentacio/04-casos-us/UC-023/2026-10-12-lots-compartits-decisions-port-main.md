# DEC-UC023-ATTR-2026-10-12-01 — Lots compartits i reconciliació
**Estat: aplicació parcial segura / NO-GO E2E; a confirmar amb PHP i MySQL.**
**Font:** decisió de facturació per cobrament confirmat a `00-control/01-governanca/registre-decisions.md`.

## S'han de preservar aquestes invariants
1. Un `UUID_PAYMENT` identifica un fet real, no una inscripció. `SUM(payment_allocation.IMPORT_ASSIGNAT)` per aquest UUID ha de coincidir amb l'import confirmat quan el tipus i signe aplicables ho permeten.
2. Per cada parella `UUID_PAYMENT + UUID_FACTURA`, els lots originals d'`enrollment_fund_movement` del tipus corresponent han de sumar exactament l'assignació a factura. Els lots NO són nous càrrecs bancaris.
3. El lot referit a una inscripció només pot atribuir-li l'import real del seu `ID_FACTURA_LINIA`. Si un rebut comparteix factura amb altres alumnes, no copiar mai `IMPORT_ASSIGNAT` complet a cada alumne.
4. Si ja existeix atribució completa, reutilitzar els lots rellevants i no crear-ne. Si només n'hi ha una part, bloquejar el procés amb 409; una part absent no s'infereix. L'històric sense lots només es reconstrueix si hi ha identificació unívoca de línia i inscripció.
5. Diferenciar pagador, receptor fiscal, titular dels fons i alumne. Sense persistència i prova de titularitat, ni el planificador ni el graf autoritzen reemborsaments.

## Aplicat en aquesta branca
- Port selectiu de #629 sobre el `main` actual: conciliadors UC-006/UC-023 consulten abans els lots explícits i fan fail-closed per factures compartides.
- La consulta de `payment_transaction` queda bloquejada i es verifica que el tipus actual concorda amb el tipus de l'assignació consultada.
- Imports manuals estrictament en cèntims; es preserven les noves claus d'idempotència del `main` vigent de #655.
- Diagnòstic SQL read-only per parella pagament/factura i liquidacions de rectificatives; el recompte de refund es fa per origen, no per destí.
- Port de #627: planificador pur de distribució i tests; contracte explícit de titularitat. **No està connectat a un registre real de cobrament.**

## Pendent d'implementació, no donar per complet
- Els connectors del pack, grup, manual multiinscripció i treballadors de Redsys han de transformar evidència immutable en `coverage/requested` del planificador i persistir les particions exactes amb una sola transacció i locks SIF.
- #633 només prepara el repositori de bloqueig UC-021; no prova concurrència MySQL ni s'ha d'activar sense el lock als camins reals.
- El model actual no conserva encara titularitat de cada cèntim en un snapshot immutable de distribució, ni permet comprovar automàticament el mapping de línies de descompte negatives de factura amb imports nets d'inscripció.
- Falten E2E amb fraccions successives, packs/grups, cobraments d'empresa USOC, baixa, canvi, compensació, devolució, factura rectificativa, replay i dos processos MySQL. **No fer migracions ni desplegaments a PRE/PROD** per aquesta branca.
- No afirmar tests PASS si Actions informa `steps=null`. Validació estàtica no substitueix PHP lint ni MySQL 8.

## Regla per a Codex / Work
No fusionar ni donar per operatiu el fraccionament compartit basant-se només en #627 o #629; crear la implementació persistent sota les invariants anteriors i exigir-ne proves reals abans de desplegar.

## Punts d'entrada comprovats sobre main@c85ae538 — bloquejos reals
| Punt | Estat actual comprovat | Acció requerida |
| --- | --- | --- |
| `RedsysPackInvoiceService::assertPaymentMatchesInvoice` | Exigeix factura igual al cobrament i la `PackEnrollmentFundAllocationService` atribueix imports comercials de l'snapshot de pack com a lots. No cobreix fraccions mixtes de diverses factures. | Derivar imports de fraccions congelades, emetre només import descobert, aplicar una única transacció i dividir per línia i inscripció. |
| `RedsysGroupInvoiceService::registerFollowUpPayment` | Rebut posterior es guarda a `payment_allocation`, sense hook que enregistri els lots per inscripció; la primera emissió segueix la ruta especial de grup. | Adaptar `GroupPaymentAllocationPlanner` / `GroupPaymentAllocationPayloadAdapter` des de dades SIF bloquejades i invocar la persistència del lot **dins** el callback transaccional; revisar també primer cobrament. |
| `JointInvoiceEnrollmentFundAllocationService::allocate` | Valida import del cobrament igual a **una sola factura**. | Ampliar el contracte a múltiples factures i a línies amb descomptes nets; sense inventar cobraments ni repartir imports per defecte. |
| `ManualPaymentService` | Crida `PaymentService` amb assignació principal per factura; no exigeix, per si sol, atribució confirmada a cada participant de factura conjunta. | Entrada manual multiinscripció signada i congelada, assignacions quantitatives i lots dins la mateixa transacció. |
| `GroupPaymentAllocationPlanner` i `GroupPaymentAllocationPayloadAdapter` | Polítiques pures existents, però els `paid_before` i les línies no es comproven contra ledger SIF real en el punt de cobrament. | Bloquejar i derivar saldo des del SIF, comprovar idempotència i persisitir el resultat. |

**No utilitzar el valor brut `TOTAL` de les línies positives com a saldo net quan la factura separa els descomptes en línies negatives.** Cal fixar la regla d'atribució de descompte per inscripció a nivell de contracte immutable abans d'activar aquest camí. La PR actual no toca aquests serveis per evitar una alteració fiscal sense E2E.
