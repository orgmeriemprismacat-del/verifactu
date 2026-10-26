# UC-023 — Prova dirigida de conflictes de reclamació externa (22/10/2026)

**Origen:** repositori `orgmeriemprismacat-del/verifactu`; base `main@38b9f05253c668960c848f3a91224ff63683ff0a`. Fonts de canvi: `sif/database/diagnostics/2026_10_16_uc023_workspace_installment_readonly.sql` (`4cf092691430a6777dfab4644255be618645530a`) i `sif/tests/uc023_workspace_ledger_offline_test.py` (`52823bd31fe63490bc2b498bd88ef2b08b60424f`).

## Prova executada

Prova dirigida en Python 3.13.5, SQLite en memòria amb `PRAGMA foreign_keys=ON` i les condicions SELECT de reclamació equivalents al SQL publicat. Les files tenen dos `UUID_PAYMENT` reals; el pagament propietari d'una claim aliena existeix. No hi ha dades personals o bancàries reals, ni accés a cap DB PAY.

```text
PASS workspace OTHER BANK_REFERENCE BANK-1 1
PASS workspace OTHER BANK_REF BANK-1 1
PASS workspace P BANK_REFERENCE BANK-1 0
PASS workspace OTHER BANK_REFERENCE DIFFERENT 0
PASS direct OTHER BANK_REFERENCE BANK-1 1
PASS direct OTHER BANK_REF BANK-1 1
PASS direct P BANK_REFERENCE BANK-1 0
PASS direct OTHER BANK_REFERENCE DIFFERENT 0
8 PASS / 0 FAIL — targeted claim predicate only
```

`1` significa anomalia; `0` significa cap conflicte amb reclamacions alienes. **No és una execució de les cinc consultes SQL completes ni del runner nou de 48 casos.** La revisió estructural del SQL publicat comprova 5 sentències SELECT, el filtre de tipus i la identitat externa, i absència d'ordres DML/DDL. No hi ha prova MySQL 8 o CI acreditada per al nou SHA.

## Pendents

Validar l'existència física i els permisos de `payment_external_receipt_claim` en cada entorn; comprovar `EXPLAIN` i índex `uq_payment_external_receipt_type_value`, collation, SQL real sobre una còpia MySQL 8 i concurrència; executar el runner exacte del repo, amb CI fiable, abans de considerar verificat el lot. No executar DDL, dades reals ni accions econòmiques.
