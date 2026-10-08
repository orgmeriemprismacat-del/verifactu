# UC-001 · F-115 · Gate de cutover de mutacions llegades — 2026-10-08

**Branca:** `fix/uc-001-legacy-cutover-preflight-2026-10-08`  
**Base:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`

## 1. Problema

Les mutacions llegades de factura ja disposen de `SifLegacyInvoiceMutationGuard`, però la protecció és feature-gated:

- `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1`;
- `SIF_UC007_QUERY_ENABLED=1`.

Sense el primer flag, els endpoints llegats poden continuar mutant una factura. Sense el segon, el guard no pot consultar cobertura SIF i falla tancat.

Abans d'aquest canvi, aquests flags estaven implementats al runtime de la intranet però **no formaven part del gate tècnic UC-001/preproducció**.

## 2. Canvi

### `preflight-invoice-issue.php`

En PREPRODUCTION/PRODUCTION exigeix:

- `legacy_invoice_mutation_guard_enabled`;
- `legacy_invoice_query_protection_enabled`;
- `legacy_invoice_cutover_consistent`.

En entorns no qualificats no bloqueja el desenvolupament local per aquests flags.

### `go-no-go-preproduction.php`

Els mateixos tres checks passen a ser bloquejants per obtenir `GO`.

Per tant una preproducció amb emissió SIF activa però amb mutació llegada oberta queda explícitament en `NO-GO`.

### Configuració de referència

`preproduction.runtime-secrets.example.ini` incorpora:

```ini
SIF_BLOCK_LEGACY_INVOICE_MUTATIONS="1"
SIF_UC007_QUERY_ENABLED="1"
```

No són secrets; es documenten al mateix fitxer de runtime perquè formen part del cutover de l'entorn.

## 3. Proves

- `InvoiceIssuePreflightScriptTest` comprova que el preflight d'UC-001 conté els tres checks i els dos flags.
- `GoNoGoPreproductionScriptTest` comprova que, sense flags, els tres checks són `false`.
- Una prova executable addicional activa ambdós flags i exigeix que els tres checks siguin `true`, encara que el GO global pugui continuar sent NO-GO per altres prerequisits.
- `LegacyInvoiceMutationGuardBoundaryTest` executa el guard real amb un client SIF controlat:
  - cobertura SIF trobada → 409;
  - guard actiu però UC-007 desactivada → 503;
  - consulta SIF no disponible → 503 fail-closed;
  - guard desactivat → el circuit llegat conserva el comportament anterior.

## 4. Què acredita

Després del canvi ja no és correcte dir només “el guard existeix però falta recordar activar-lo”.

El criteri passa a ser executable:

> una preproducció no és candidata a GO si les factures governades pel SIF encara es poden mutar pel circuit llegat o si la consulta necessària per detectar cobertura està desactivada.

## 5. Què no acredita

El preflight comprova configuració, no substitueix una prova E2E amb una factura real governada pel SIF.

Encara cal conservar evidència de preproducció demostrant:

1. cerca/consulta UC-007 operativa;
2. intent d'editar una factura SIF via endpoint llegat → 409;
3. intent d'anul·lar-la via endpoint llegat → 409;
4. una factura purament llegada no governada pel SIF segueix el comportament de cutover acordat;
5. errors de consulta SIF provoquen fail-closed, no bypass.

## 6. Estat

**GATE IMPLEMENTAT / EXECUCIÓ E2E DE PREPRODUCCIÓ PENDENT.**

Això redueix F-115 de “flag manual no acreditat” a “preflight bloquejant + evidència E2E pendent”.
