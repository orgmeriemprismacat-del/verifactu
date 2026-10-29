# UC-011 · Auditoria de precisió exacta, idempotència i fronteres de migració — 29/10/2026

**Escenari:** defecte nou reproduït per la responsable, HEAD auditats `main@bb95be488c51ab96be01252af434f083fad696b6`, `#870@a633bfda3a4a72c07ca5fdc5903e44e5cda3e738` (abans de corregir) i `#1410@a32f4ade879ef3a9771562ad622ed47cc426117f`. Consultats `AGENTS.md`, DEC-GOV-2026-10-11-01, la matriu UC-011 i el contracte físic del dump SIF del 28/10.

## Causa i reproducció

El constructor **acceptava** una capçalera `10.00` amb `total`/`import_base` de línia `10.001` o `10.004`. `is_numeric` ho admetia, `round((float)*100)` retornava 1000 cèntims en ambdós casos i `number_format((float), 2)` esborrava la diferència a la identitat idempotent. El defecte es va reproduir amb els mètodes originals a PHP 8.4.24 abans del canvi. **Aquest test de baseline és algorítmic**: no és una simulació d'escriptura MySQL.

Totes les columnes numèriques persistides `IMPORT_BASE, DESC_IMPORT, BASE_IMPOSABLE, IVA_IMPORT, TOTAL, QUANTITAT, PREU_UNITARI` de `factura/factura_linia` són `DECIMAL(12,2)`; `IVA_PCT, DESC_PCT, RECARREC_EQUIVALENCIA_PCT` són `DECIMAL(5,2)` (segons export SIF). No convertir-les a 3 decimals ni modificar l'esquema sense decisió propietària.

La classe pura `HistoricalInvoiceDecimal` valida per sintaxi i límit d'enters abans de normalitzar, sense float ni arrodoniment. El constructor valida cada camp, inclosa `base` encara que `import_base` la suplanti, i `toCents` utilitza aritmètica entera. El repositori torna a validar tota la identitat **abans de la primera consulta SQL** i rebutja dades que excedeixin l'escala o precisió. Les formes numèriques vàlides `10`, `10.0` i `10.00` continuen canònicament com `10.00` i conserven el hash històric. Les entrades `10.001`, `10.004`, exponencials o fora del rang generen 422.

## Matriu de resolució i evidència

| Tema | Estat del codi | Dada/entorn pendent | Evidència / component |
|---|---|---|---|
| Capçalera 10.00 + línia 10.001/10.004 | **CORREGIT EN PR #870**: 422 sense round | Validar amb MySQL 8 i suite integral | `HistoricalInvoiceDecimal`, `HistoricalInvoicePayloadBuilder`; baseline 2/2 i 43/43 casos locals |
| Idempotència material sobre 3 decimals | **CORREGIT EN PR #870**: normalització estricta abans de SQL; aliases vàlids estables | Provar INSERT/retry/rollback real MySQL | `HistoricalInvoiceMigrationRepository` i nou runner `run-uc011-decimal-idempotency-no-db.php` |
| Regressions a l'importador real | **AFEGIDES, NO EXECUTADES EN AQUEST ENTORN** | `mbstring` i `pdo_mysql` absents localment | 3 proves afegides a `HistoricalInvoiceMigrationServiceTest`, 3 noves al test Builder |
| Coincidències per ID/UUID, D d'arxiu | **CORREGIT**: origen abans de número i `sif_only_rows` ara per UUID/origen | Validar 17 aliases amb audit real a DEV i lot de prova | `HistoricalInvoiceTargetReconciliationIndex` i `run-uc011-target-reconciliation-no-db.php` |
| Rectificatives R1–R5 | Implementat a #870: vincle original/mode/reason i replay en la mateixa transacció | 293 R sense autorització material, original per document i mode revisats | `HistoricalInvoiceRectificationLinkRepository`, dossier 08; no auto inferir per grup |
| `data_pagament` → `payment_date` | Implementat al payload; `UNKNOWN` no canvia | Cinc discrepàncies de documents ja importats requereixen revisió | `HistoricalInvoiceLegacyPayloadAdapter` i `DATA_PAGAMENT` SIF |
| Claim històric | DDL **#1410** preparada, sense alternativa a #870 | Backfill/ledger/hash/guard MySQL canònics abans d'importar | #1410 pas 3/95 i `HistoricalInvoiceLegacyCoveragePreflight`; comentari de coordinació #1410 |
| Duplicats, absències i exclusions | Classificador read-only per SOURCE_ID + UUID; no emet | 495 orígens sense SIF (inclou 121 SL, 3 exclusions i 65 delta), 13 grups duplicats; revisió individual | Dossiers UC-011 05/07/08 |
| Relacions d'inscripció i documents | No dedueix `INSCRIPCIO` del grup; custòdia canònica existent | `gestio.facts_rels` sense files al dump, `factura_documents` sense originals; PDF reconstruït no és original custodiat | `HistoricalInvoiceLegacyPayloadAdapter`; `HistoricalInvoiceDocumentCustodyService` |
| Històric econòmic i saldos | Projecció read-only, sense nous CHARGE/REFUND | 49 assignacions sense enllaç únic; 12.056 CHARGE `MIGRACIO` no demostren banc; saldo exigible no acreditat | `HistoricalStudentEconomicReconstructor`: `authoritative_pending_balance_cents=null` |
| Multiemissor, estat `E_FACT`, cutover | Guards existents; E_FACT independent de `EMESA_ABANS_COBRAMENT` | Coexistència de numeració, emissor, proves idempotència concorrents i DEV/PRE | UC-004/007/010/011 i incidents #561/#737 |

## Lliurables i proves

- **Modificacions versionades (sense nou importador):** `sif/src/Service/HistoricalInvoiceDecimal.php`, `HistoricalInvoicePayloadBuilder.php`, `HistoricalInvoiceMigrationRepository.php`, `HistoricalInvoiceTargetReconciliationIndex.php`, regressions als tests `Unit/HistoricalInvoicePayloadBuilderTest.php`, `Integration/HistoricalInvoiceMigrationServiceTest.php`, dos runners existents.
- **Nou runner executable:** `php sif/tests/run-uc011-decimal-idempotency-no-db.php` (classe i repositori reals; prova rebutjar abans de qualsevol SQL amb FakePDO). **Versionat, encara no executat sobre el checkout GitHub complet.**
- **Runner pur reproduïble:** `php sif/tests/run-uc011-exact-decimal-pure.php` (43 casos sense `mbstring`/MySQL), versionat a PR #870. L'execució local de la mateixa bateria contra el blob verificat ha passat 43/43.
- **Comprovació local executada:** reproducció dels mètodes originals ambdues entrades ACCEPTED; **43/43** comprovacions de `HistoricalInvoiceDecimal.php` amb SHA de Git idèntic, sintaxi PHP correcta. No afirmar MySQL perquè falta `pdo_mysql` i `mbstring`.
- **Evidència estructurada:** [prova, blobs i exclusions](../../05-proves-i-evidencies/UC-011/2026-10-29-exact-decimal-proof.json). [Governança del defecte](../../../00-control/01-governanca/EXEC-UC011-DECIMAL-IDEMPOTENCY-2026-10-29-03.md).

## Coordinació exacta amb #1410

La nova PR #1410 té **només quatre SQL estructurals**. El SQL `scripts/migration/structure-2026-10-29/sql-only/sif_dev_estructura.sql`, pas 3/95, crea `historical_invoice_legacy_coverage`. Però el **backfill** de 63.977 orígens del snapshot i l'entrada de ledger SHA corresponen a la migració canònica `sif/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql`. Aplicar el CREATE aïllat pot deixar `PARTIAL_TABLE_WITHOUT_LEDGER`. Ni segon CREATE, ni DML/ledger manuals. A la #1410 s'ha afegit comentari de handoff amb aquest bloqueig; PR #870 no modifica cap SQL de la #1410.

**Prohibicions d'operació preservades:** cap execució de migracions sobre DEV/PROD; cap nova factura VeriFactu, hash fiscal, cobrament, saldo, PDF d'original fals, flag ni merge a `main`. La prova de codi no substitueix aprovació fiscal de R, reconciliació documental, accés i resultats de MySQL 8. Estat global: **DRAFT / NO-GO d'importació i desplegament**.
