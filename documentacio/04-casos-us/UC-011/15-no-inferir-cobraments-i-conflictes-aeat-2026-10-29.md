# UC-011 — Conciliació econòmica històrica i estat inicial segur (29/10/2026)

**Propietari:** PR #870; **estructura i claims:** PR #1410 / MigrationRunner. Main auditat bb95be488c51ab96be01252af434f083fad696b6. Sense migracions ni escriptures reals.

## Defecte i correcció

HistoricalInvoicePayloadBuilder permetia estats PAID/PARTIAL/REFUNDED des d'un payload històric sense prova de payment_transaction o moviment bancari. L'adaptador original de GESTIO ja utilitzava UNKNOWN, però un CLI o una crida directa podia saltar el control. Ara builder i HistoricalInvoiceMigrationRepository imposen UNKNOWN (422 abans de SQL) per a qualsevol factura històrica de nova importació; el repositori imposa addicionalment HISTORICAL, NO_VERIFACTU, MIGRACIO i HISTORIC_WEB_FACTURES.

La data documental data_pagament es conserva com a payment_date, sense crear CHARGE, REFUND ni payment_allocation. Els estats PAID preexistents al SIF no s'editen. En un reintent amb material diferent, el hash fiscal pot produir un conflicte correcte: s'ha d'identificar l'original per SOURCE_ID i UUID i no tornar a emetre. Cap UNKNOWN és per si sol un deute exigible.

## Prova del dump original SIF — lectura privada, 28/10/2026

Font: sif_dev (5).zip, SHA-256 09ad0d97dfbe7ee9396a08a0eb82b5a1adf2743ec8973942dcbaddfca4ec43e9f. S'han extret en streaming les files de factura, payment_allocation i payment_transaction, i s'han comparat per UUID i imports DECIMAL exactes.

| Comprovació | Resultat |
|---|---:|
| Factures HISTORICAL/MIGRACIO | 63.977 |
| Factures PAID | 12.056 |
| Factures UNKNOWN | 51.921 |
| PAID amb una assignació i CHARGE CONFIRMED | 12.056 |
| UNKNOWN amb assignació SIF | 0 |
| Assignacions sense factura o pagament | 0 |
| Diferències import factura / assignació | 0 |
| Diferències import assignació / moviment | 0 |
| Diferències dates document/moviment quan consten | 0 |
| Moviments REDSYS/CHARGE/CONFIRMED amb canal MIGRACIO | 12.056 |
| Moviments amb DS_ORDER i IDPAG | 12.056 |
| Moviments amb PROVIDER_REF o REFERENCIA_BANCARIA o BANK_NAME | 0 |

La conciliació és **interna al SIF**; no confirma la recepció bancària amb un extracte o amb Redsys en temps real. Dels 51.921 UNKNOWN, 51.880 tenen data_pagament documental i 41 no la tenen. No deduir un saldo/deute a partir d'aquesta informació.

## Tests i control de regressions

- Adaptades les fixtures històriques antigues que afirmaven PAID sense evidència: unit del builder i integration dels serveis d'històric, identitat i governança.
- Nou unit HistoricalInvoicePayloadBuilderTest per rebutjar PAID/PARTIAL/PENDING/OVERPAID/REFUNDED/PARTIALLY_REFUNDED i preservar payment_date amb UNKNOWN.
- Nou runner sif/tests/run-uc011-no-invented-payment-no-db.php, 11 casos de rebuig abans de PDO per estat econòmic o fiscal o font inconsistent.
- HistoricalInvoiceLegacyCoveragePreflight bloqueja factures històriques amb ESTAT_AEAT diferent de NO_VERIFACTU a les consultes de target i claim; runner de FakePDO ampliat a 16 casos i test MySQL en sif_test* versionat.
- Diagnòstic agregat SELECT-only: sif/database/diagnostics/2026_10_29_uc011_historical_collection_evidence_readonly.sql.

**Proves executades aquesta iteració:** el contrast de 63.977 factures, 12.056 assignacions i 12.056 transaccions sobre el dump, sense errors de correspondència. **Proves de codi noves:** versionades però NO executades sobre un checkout complet o MySQL 8. No reutilitzar proves antigues com a acreditació del HEAD nou.

## Pendents

293 rectificatives R sense original/mode fiscal acreditats; 495 orígens sense SIF al tall; cinc dates històriques divergents; 49 atribucions matrícula/grup pendents; custòdia de bytes originals; backfill/ledger canònic a #1410; comprovació bancària; suite MySQL8, concurrència i E2E. No aplicar DDL, imports, pagaments, AEAT, activacions, desplegament ni merge.
