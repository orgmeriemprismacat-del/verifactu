# UC-023 — Model de dades afectat i relacions de domini (Mermaid)

**Auditoria 29/10/2026.** Referència de codi/DDL: `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. Aquest diagrama descriu **relacions de negoci lògiques**; les fletxes **no acrediten claus foranes físiques** a MySQL. Les úniques restriccions declarades directament aquí són les llegides a les tres migracions UC-023. No s'ha comprovat ni aplicat el DDL a cap servidor. No reprodueix l'ER global del SIF.

```mermaid
erDiagram
  COMMERCIAL_OPERATION ||--o{ MANUAL_BANK_HUMAN_REVIEW : "operacio i matrícula"
  COMMERCIAL_OPERATION ||--o| UC023_FISCAL_APPROVAL : "aprovacio per operacio"
  PAYMENT_TRANSACTION ||--o{ PAYMENT_ALLOCATION : "assignacions de cobrament"
  FACTURA ||--o{ PAYMENT_ALLOCATION : "cobraments imputats"
  FACTURA ||--o{ FACT_RELS : "procedencia comercial"

  COMMERCIAL_OPERATION {
    string UUID_OPERATION PK
    string SOURCE_TYPE
    string SOURCE_ID
    json PRICE_SNAPSHOT_JSON
    json TAX_SNAPSHOT_JSON
  }
  MANUAL_BANK_HUMAN_REVIEW {
    string UUID_REVIEW PK
    string REVIEW_KEY UK
    string COMMAND_ID UK
    string UUID_OPERATION
    bigint ID_INSC
    bigint IDPAG
    decimal AMOUNT
    string BANK_REFERENCE
    string FACTS_SHA256
  }
  UC023_FISCAL_APPROVAL {
    string UUID_OPERATION PK
    bigint ID_INSC
    bigint IDPAG
    decimal RECEIPT_AMOUNT
    string STATUS
    json SNAPSHOT_JSON
    string SNAPSHOT_HASH
    string REQUEST_ID UK
    string ACTOR_ID
  }
  PAYMENT_TRANSACTION {
    string UUID_PAYMENT PK
    string IDEMPOTENCY_KEY
  }
  PAYMENT_ALLOCATION {
    string UUID_PAYMENT
    string UUID_FACTURA
  }
  FACTURA {
    string UUID_FACTURA PK
    string NUM_VISIBLE
  }
  FACT_RELS {
    string UUID_FACTURA
    string SOURCE_TYPE
    string SOURCE_ID
  }
```

## Límits d'interpretació

- `manual_bank_human_review` és **declaració/revisió humana de BBVA o Caixa**, no prova de liquidació firmada pel banc ni un `payment_transaction`; té `UUID_REVIEW`, `REVIEW_KEY` i `COMMAND_ID` amb unicitat documentada a la migració de 23/10.
- `uc023_fiscal_approval` preserva el receptor i la classificació validats en una proposta, per `UUID_OPERATION`, amb `SNAPSHOT_HASH`, actor/rol i `REQUEST_ID` únic. L'actual consumidor exigeix una auditoria SIF coherent amb la proposta. La seva existència no prova un cobrament.
- `manual_first_fraction_attested_receipt` és una **via alternativa d'evidència externa**; no s'afegeix a la seqüència de revisió humana com si fos obligatòria per a qualsevol rebut. Llegir `2026_10_23_000001_uc023_independent_attested_receipt.sql`.
- `payment_transaction` és el CHARGE real; les files `payment_allocation` representen imputació a factures i han de quadrar amb el ledger. En una primera F1 el servei canònic ha de crear les entitats monetàries/fiscals pertinents sota la mateixa transacció. Rebut compartit pot generar N assignacions sense N cobraments.
- Les relacions a `FACT_RELS` són de procedència per `SOURCE_TYPE/SOURCE_ID`, no un simple FK directe entre `commercial_operation` i `factura`.
- `commercial_course_invoice_coverage`, auditoria SIF, hash chain, fiscal queue, documents PDF/QR i AEAT pertanyen a l'**esquema transversal** i no s'han dibuixat íntegrament. Vegeu [diccionari SIF](../../05-bases-de-dades/DICCIONARI-FUNCIONAL-SIF-DEV-2026-10-11.md) i [mapa de relacions de 4 BD](../../05-bases-de-dades/MAPA-RELACIONS-4-BD-DEV-2026-10-11.md), que són fotografies datades, no validació de l'esquema desplegat.

## DDL i verificacions pendents

1. `sif/database/migrations/2026_10_23_000001_uc023_independent_attested_receipt.sql` — rebut signat importat.
2. `sif/database/migrations/2026_10_23_000002_uc023_human_bank_review.sql` — revisió bancària humana.
3. `sif/database/migrations/2026_10_24_000001_uc023_fiscal_approval.sql` — acceptació fiscal immutable.

**Pendent:** comprovació real de columnes, índexs, claus i `GRANT` a MySQL8; diferències contra `sif_dev`; integritat física de `payment_transaction/payment_allocation/fact_rels`; transaccions i locks de dos processos; històric de factures rectificades. Aquesta documentació no executa migracions ni normalitza dades.
