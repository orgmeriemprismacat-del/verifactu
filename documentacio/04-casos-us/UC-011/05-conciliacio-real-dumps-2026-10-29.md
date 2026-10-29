# UC-011 — Conciliació real dels dumps GESTIO/SIF (29/10/2026)

**Estat:** DOCUMENTAT i COMPROVAT OFFLINE, **NO-GO d'importació**. Sense dades personals versionades ni SQL aplicat. Base funcional `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. Treball nou a PR #870 DRAFT. Perímetre de migracions de quatre BD: PR #1405 i #1410, també DRAFT.

## Fonts congelades i comprovables

- `gestio (2).sql`, export phpMyAdmin 28/10/2026 23:56:56, SHA-256 `291a0e8c7fb1611296e58cb126c40fc9c9660ca5fd72f1ddc8f6ae9e93a06e9f`.
- `sif_dev (5).zip`, export phpMyAdmin 28/10/2026 23:53:49, SHA-256 `09ad0d97dfbe7ee9396a08a0eb82b5a1adf2743ec8973942dcbaddfca4ec43e9`.
- Exportacions independents, **no prova d'un snapshot transaccional comú**. No representen necessàriament l'estat viu dels servidors.

## Inventari i correspondència per clau sèrie/any/ordre

| Mesura | Recompte |
|---|---:|
| `gestio.factures` | 64.472 files / 64.458 claus |
| `sif.factura` | 63.977 files / 63.977 claus |
| Claus compartides | 63.959 |
| Claus només a GESTIO | 499 (502 files, inclou duplicats) |
| Claus només a SIF | 18 (17 de sèrie D, 1 de sèrie A) |
| Grups de clau duplicada a GESTIO | 13 (27 files) |
| Relacions `sif.fact_rels` | 77.390 |
| Relacions d'origen `HISTORIC_WEB_FACTURES/HISTORIC_LINK` | 63.977, ids d'origen diferents |
| Rectificatives `sif.factura_rectificacio` | 145 |
| Moviments i assignacions `payment_transaction/allocation` | 12.056 cadascuna |

Les 63.977 capçaleres SIF estan en estat `HISTORICAL / NO_VERIFACTU / MIGRACIO`. Sense deduir data de cobrament a partir d'`E_FACT`.

**Incidències detectades sense exclusivitat entre si:** 2 imports discrepants, 2 dates d'emissió discrepants, 2 grups `FACTURA_RELACIONADA` discrepants i 1 vinculació tècnica per origen/UUID discrepant. Poden coincidir en el mateix document. Les 13 claus repetides no s'han deduplicat.

## Classificació de 548 files de revisió (sense dades fiscals a Git)

| Codi de revisió prioritari | Files |
|---|---:|
| `MISSING_SIF_ORIGINAL_REVIEW` | 202 |
| `MISSING_SIF_RECTIFICATION_REVIEW` | 293 |
| `DUPLICATE_LEGACY_DOCUMENT_KEY` | 22 |
| `INVALID_OR_INCONSISTENT_DOCUMENT_NUMBER` | 8 |
| `HISTORICAL_TOTAL_MISMATCH` | 1 |
| `HISTORICAL_ISSUE_DATE_MISMATCH` | 2 |
| `HISTORICAL_GROUP_MISMATCH` | 2 |
| `SIF_ONLY_REVIEW` | 18 |
| **Total files classificades per a revisió** | **548** |

Hi ha 63.942 files d'origen **només tècnicament vinculades**, però encara sense conciliació material comprovada. El codi de revisió prioritari és únic per fila; els comptadors independents d'import/data/grup/UUID no ho són, i per això poden diferir dels de la taula.

## Bloquejos físics comprovats

1. El dump SIF **no conté `historical_invoice_legacy_coverage`**. La migració canònica a `sif/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql` incorpora taula i backfill a partir de `fact_rels`; aplicar-la només via `MigrationRunner` després de preflight, SHA/ledger i prova MySQL8 descartable, sense DDL cec ni claims alternatius.
2. El dump GESTIO conté la taula `facts_rels` però **0 registres**. L'adaptador UC-011 actual exigeix evidència de relacions originals `generada`. Ni `FACTURA_RELACIONADA` ni la simple pertinença a grup proven quines inscripcions cobreix una factura.
3. `sif.factura_documents` conté **0 files** al dump. Això no prova que els PDF originals no existeixin en disc, però no acredita custòdia, bytes ni hash de cap original.
4. Les **293 files de sèrie R no presents a SIF** no es poden importar sense factura original, motiu i mode de rectificació revisats. Les **202 A** tampoc tenen autorització fiscal simplement per absència al SIF.
5. Les exportacions no són un tall atòmic compartit. Revalidar contra l'estat físic de DEV/PRE abans de qualsevol DDL/importació.

**Decisió executiva:** `ready_for_import=false`; cap nova factura, número, registre AEAT, hash de cadena, moviment de cobrament o PDF creat amb aquesta auditoria. No presentar les 499 claus d'origen com a 499 factures a importar. Abans d'una importació real cal evidència per document, validació fiscal i autorització de lot.

## Contracte i proves reproduïbles

L'artefacte sense dades personals és [`2026-10-29-snapshot-summary.json`](../../05-proves-i-evidencies/UC-011/2026-10-29-snapshot-summary.json). El verificador `scripts/migration/uc011_review_gate.py` recompta les files, valida SHA de referència, rebutja GO fictici, pagaments inventats i conflictes de classificació; **mai retorna autorització**:

```sh
python3 scripts/migration/uc011_review_gate.py documentacio/05-proves-i-evidencies/UC-011/2026-10-29-snapshot-summary.json
python3 -m unittest discover -s scripts/migration/tests -p 'test_uc011_review_gate.py'
```

**Proves locals reals:** 8/8 tests Python del gate PASS; 8/8 tests Python del lector privat de dumps PASS; 19/19 regressions PHP del reconciliador i 7/7 del conversor CSV PASS. Relectura byte a byte del ZIP SIF i SQL GESTIO, generació de full de revisió de 548 files tècniques en paquet **privat fora de Git**. Cap prova MySQL/FTP/AEAT/HTTP/CI, cap importació ni fusionat a main.

**Dependències:** issue #561 (conciliació històrica), #737 (gates, custòdia i reconciliació material), PR #1405 i #1410 (migració quatre BD), #1005 (replay aïllat). La política aprovada `E_FACT` vs. `EMESA_ABANS_COBRAMENT` és preservada; cap decisió fiscal nova aprovada.
