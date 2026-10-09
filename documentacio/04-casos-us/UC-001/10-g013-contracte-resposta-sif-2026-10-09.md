# UC-001 · Lot 7 — contracte complet de cerca UC-007 al guard de mutacions

**Data de contrast:** 09/10/2026. **Font:** `main@e160b9c61d7b67855a8bf2e7bf5c920fce54ecdd`; branca `fix/uc-001-sif-query-contract-completeness-2026-10-09`. El codi només forma part de `intranet/` i no és evidència de producció ni de migració dels endpoints.

## Troballa G-013: resposta SIF incompleta podia semblar «sense factura»

El guard `intranet/SifLegacyInvoiceMutationGuard.php` (abans de la correcció, blob `9a3bd116dd376e5a3bb8c982df5b6a62cbf94b8b`) ja verificava `_http_status`, `ok=true`, `results` com a llista i `has_more=true` amb llista buida. Però aplicava un valor implícit `false` si mancava `has_more`, i **no exigia `count`**.

La cerca real de `sif/src/Service/InvoiceQueryService.php`, mètode `search()`, retorna `['ok'=>true,'results'=>...,'count'=>count($results),'has_more'=>bool]` (blob `d4275f67e4d03b31905cde4b75ce813cd57cfca7`, aproximadament línies 75–86); `intranet/SifInternalApiClient.php::searchInvoices()` invoca l'API interna i afegeix el status HTTP a la resposta JSON (blob `56ce9a61d20d6f667bad7fd7fc286db792379cc4`).

**Risc concret:** una resposta HTTP 200 amb `ok=true,results=[]` però sense indicador de paginació/count es podia interpretar com a consulta completa sense cobertura fiscal. Aquesta és una falla de validació del contracte, **no** prova d'un cas real de factures ocultes ni de producció afectada.

## Correcció exacta

A `SifLegacyInvoiceMutationGuard::hasSifInvoice` s'ha afegit:
- `count` obligatori, enter, igual a `count(results)`.
- `has_more` obligatori, estrictament `bool`.
- `has_more=true` amb `results=[]` continua rebutjant-se.
- Els casos incomplets, contradictoris o d'error continuen retornant 503 (cap mutació); una factura SIF identificada continua 409.
- Les flags de protecció i rol/actor introduïdes als lots previs no canvien. La cerca real conserva exactament el mateix format `ok/results/count/has_more`; no hi ha canvis a `sif/`.

## Matriu de regressió dirigides

| Resposta de cerca simulada | Esperat |
|---|---|
| `200, ok=true, results=[], count=0, has_more=false` | Consulta buida vàlida, **només** validació de cobertura; no és permís global per editar |
| `results=[]` sense `count`, sense `has_more` o amb `has_more='false'` | 503 |
| `count='0'`, `count=null`, `count=-1` | 503 |
| `results=[factura]`, `count=0` | 503 |
| `results=[factura]`, `count=1, has_more=true` | 409 (factura SIF coberta) |
| `results=[]`, `count=0, has_more=true` | 503 |
| `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=0`, absent o invàlida | 503 (lot 6) |
| `SIF_UC007_QUERY_ENABLED=0` amb mutació protegida | 503 (lot 2/6) |

**Proves del codi:** `intranet/tests/test-uc001-sif-boundary.php` amplia el test existent en 10 casos dirigits a contractes de resposta, i ajusta tres fixtures positius per aportar el `count=1` que el servei SIF real sempre retorna. Aquests tests **s'han escrit**, però la suite PHP 8.4 completa i la consulta HTTP/MySQL no s'han executat encara en aquest lot; no s'han de presentar com a PASS fins a executar-les. CI remota de l'històric del projecte amb runners no iniciats: no equivalent a test del head actual.

## UML — DEL DESENVOLUPAT AL FINAL

```mermaid
sequenceDiagram
    autonumber
    participant UI as Intranet (AJAX encara no migrat)
    participant Guard as SifLegacyInvoiceMutationGuard
    participant Client as SifInternalApiClient
    participant Q as SIF UC-007
    UI->>Guard: assertLegacyMutationAllowed(user,id)
    Guard->>Guard: Flags habilitades i actor vàlid
    Guard->>Client: searchInvoices(source,5)
    Client->>Q: Consulta HMAC
    Q-->>Client: 200 + ok/results/count/has_more
    Client-->>Guard: Resposta i _http_status
    alt Dades incompletes/discordants
        Guard-->>UI: 503 fail-closed
    else Hi ha cobertura fiscal SIF
        Guard-->>UI: 409 mutació prohibida
    else Consulta coherent i buida
        Guard-->>UI: Sense cobertura en aquesta consulta
        Note over UI,Guard: Això no resol TOCTOU ni autoritza la mutació llegada
    end
```

## Traçabilitat i gates encara oberts

- **G-013:** corregit a `intranet/`, pendent de proves locals/CI i validació E2E abans d'activar-se.
- **G-001/G-002:** token de sessió/rol/CSRF de pàgina→JS→dos AJAX pendents; no s'ha promogut cap controlador.
- **G-003:** SIF i MySQL local no comparteixen transacció; consulta SIF abans del `UPDATE` o del `INSERT` de devolució **no** serialitza l'operació.
- **G-010/G-011:** no usar `Intranet::anularFactura` com a implementació final; el SIF disposa de `RectificationCommandService::confirm` (fingerprint de previsualització i revalidació dins el callback de transacció), `ManualRectificationService::issueByUuid` i `InvoiceService::issueInvoice` (idempotència i `FiscalSequenceRepository`), però cal acreditar que el canal real aplica correctament aquesta ruta i concilia qualsevol retorn econòmic.
- **UC-005/UC-007:** coordinar permisos de rectificació, rols de consulta i paginació. Cap copiat indiscriminat de PR #218/#229/#321.
- **E2E/PROD:** manca prova de múltiples sessions MySQL i SIF, atacs CSRF, baixa/pèrdua de xarxa i document AEAT, en preproducció amb manifest. **NO-GO**.

**Fitxers funcionals no modificats:** `sif/`, `original/`, `codi-drive/`, `web/`, `intranet/ajax/`, HTML i JS. Sense cap desplegament o flag activada.
