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
