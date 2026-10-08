# UC-001 · F-116 · Verificador read-only de preproducció — 2026-10-08

**Branca:** `feat/uc-001-preproduction-verifier-2026-10-08`  
**Base:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`

## 1. Problema

UC-001 disposava de preflight no mutatiu, proves d'integració i evidència CI històrica, però no d'una eina específica per conservar evidència d'una emissió real executada al canal de preproducció.

Un preflight acredita configuració i esquema; no acredita que una factura concreta hagi quedat coherent entre:

- `factura`;
- `factura_registres`;
- `factura_registre_control`;
- `fiscal_queue`;
- snapshot fiscal central;
- hash intern;
- auditoria funcional.

## 2. Solució

S'afegeix:

`sif/scripts/verify-invoice-issue-preproduction.php UUID_FACTURA`

El script és **read-only**. No emet factures, no registra pagaments, no sincronitza llegat i no modifica cap fila.

Només s'admet a `test`, `preproduction` o `preprod`; no autoritza producció.

## 3. Flux d'ús

1. executar el canal real que es vulgui validar a preproducció;
2. conservar el `UUID_FACTURA` retornat;
3. executar:

```bash
php sif/scripts/verify-invoice-issue-preproduction.php <UUID_FACTURA>
```

4. conservar el JSON resultant com a evidència del gate.

El verificador executa abans `preflight-invoice-issue.php` i incorpora el seu resultat sanejat.

## 4. Checks de la factura

- factura present;
- un únic registre `ALTA`;
- un únic item de `fiscal_queue`;
- control `ALTA` amb generator version i correlació;
- `sif_audit_event` d'`ISSUE_INVOICE`;
- `operational_event` completat;
- `ANY_FACT` coincideix amb l'any de `DATA_EMISSIO`;
- `NUM_VISIBLE` coincideix **exactament** amb sèrie, any i `NUM_SEQ` (format de sis dígits);
- factura en estat `ISSUED`.

## 5. Checks fiscals

Sobre `factura_registres.PAYLOAD_JSON`:

- JSON vàlid;
- `fiscal_snapshot` present;
- registre AEAT natiu `RegistroAlta` present;
- absència de `aeat_fields`/`aeat_header` aportats com a payload comercial;
- `fiscal_snapshot_sha256` recalculat amb `PayloadIdempotencyValidator`;
- `HASH_FACT` recalculat amb `HashCalculator` i `HASH_FACT_ANT`;
- `HASH_FACT_ANT` comparat amb el `HASH_FACT` del registre anterior (`FISCAL_ORDER - 1`), inclòs l'enllaç `PREVIOUS_REGISTRE_ID` del control.
- payload de la cua equivalent al registre immutable.

## 6. Evidència retornada

Només dades tècniques mínimes:

- `uuid_factura`;
- `num_visible`;
- `fiscal_order`;
- `hash_fact`;
- estat/intents de cua;
- correlació;
- nombre de links de `commercial_operation`.

La sortida del preflight només incorpora l'estat booleà, els noms dels checks i els identificadors fallits; els missatges d'error de connexió i la resta de camps del preflight no es publiquen. La funció addicional de sanejament elimina qualsevol clau relacionada amb:

- secrets;
- passwords;
- signatures;
- raw payload;
- billing;
- NIF;
- email.

## 7. Tests

`InvoiceIssuePreproductionVerificationTest` acredita:

- UUID obligatori abans de consultar BD;
- presència dels checks UC-001;
- ús dels recalculadors de hash;
- prova sobre MySQL controlat amb dues factures: alteració de sufix del número fiscal, manipulació del hash predecessor i de l'enllaç `PREVIOUS_REGISTRE_ID`;
- caràcter read-only;
- sanejament de dades personals/sensibles.

`GoNoGoPreproductionScriptTest` exigeix que el verificador formi part del paquet tècnic de preproducció.

## 8. Estat

**VERIFICADOR CORREGIT EN BRANCA / CI DEL HEAD PENDENT / EVIDÈNCIA REAL DE PREPRODUCCIÓ PENDENT.**

F-116 deixa de ser “no existeix mecanisme reproduïble d'evidència” i passa a ser “cal executar el canal real i conservar la sortida del verificador”.
