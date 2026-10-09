# UC-001 — Segon lot: frontera compartida entre intranet i SIF

**Tall:** 09/10/2026. Branca `feat/uc-001-shared-intranet-sif-boundary-2026-10-09` des de `main@fe25e91fe3c0e94f551bb4205d9b0485c30c65c5`.
**Abast:** preparació del codi compartit de la intranet, sense moure ni substituir els endpoints AJAX. El codi nou a `intranet/` és **desenvolupat, NO desplegat ni activat**.

## 1. Contrast explícit per fitxer

| Peça | ORIGINAL | DESENVOLUPAT a `codi-drive/intranet-actual/` | FINAL preparat a `intranet/` | Decisió |
| --- | --- | --- | --- | --- |
| `SifAuthenticatedActor.php` | No hi ha fitxer homònim a `original/intranet/` | `74f5970bf8bb12ff68cf00cce93b71d19b10f4b7` | **SHA idèntic** `74f5970bf8bb12ff68cf00cce93b71d19b10f4b7` | Promoure sense canvis; identifica usuari i rols amb les API de `Usuari` |
| `SifInternalApiClient.php` | No hi ha fitxer homònim a `original/intranet/` | `56ce9a61d20d6f667bad7fd7fc286db792379cc4` | **SHA idèntic** `56ce9a61d20d6f667bad7fd7fc286db792379cc4` | Component compartit per UC-001, 002, 004, 005, 007 i altres; HMAC, URL i metadades d'actor; no reescriure sense regressió transversal |
| `SifLegacyInvoiceMutationGuard.php` | No hi ha fitxer homònim a `original/intranet/` | `15cd5532ce058a68938c2e80593d5c9a61d9b99d` | **SHA modificat** `00365fb435225ce6e241b5fce576bd15fad454bb` | Enduriment `200 + ok=true + results list`, i `has_more=true` amb llista buida és error 503 |
| `LegacyInvoiceMutationAuthorization.php` | Sense homònim original | `ecaa201f0c55ee776ac048afac13f330ea6d3799` | `214e56495463059d426261cc20d1877fa2601944` | Ja integrada per PR #281; no modificada en aquest lot |

`original/`, `codi-drive/`, `sif/` i el codi de les altres UC no es modifiquen. La **PRODUCCIÓ ACTUAL** segueix **NO VERIFICADA**.

## 2. Frontera i flux contrastats

```mermaid
sequenceDiagram
    actor User as Editor intranet
    participant Ajax as AJAX factura (NO migrat)
    participant Auth as LegacyInvoiceMutationAuthorization (ja a intranet/)
    participant Actor as SifAuthenticatedActor (lot 2)
    participant Guard as SifLegacyInvoiceMutationGuard (lot 2)
    participant Client as SifInternalApiClient (lot 2)
    participant Query as SIF UC-007 query.php (sif/, no mogut)
    User->>Ajax: POST / factura_id
    Ajax->>Auth: sessió, rol i comprovació d'origen
    Ajax->>Guard: assertLegacyMutationAllowed(user, invoiceId)
    Guard->>Actor: fromUser(user)
    Guard->>Client: searchInvoices(actor, roles, source, 5)
    Client->>Query: HMAC + actor + consulta
    Query-->>Client: 200 ok/results o error
    Client-->>Guard: resposta i _http_status
    alt resposta no fiable / consulta inactiva
        Guard-->>Ajax: 503: no mutar
    else hi ha factura SIF
        Guard-->>Ajax: 409: no mutar
    else sense cobertura demostrada
        Guard->>Guard: consulta relació llegada en BD
        Note over Guard,Ajax: encara cal verificar concurrència, CSRF i E2E
    end
```

**Nota semàntica:** el diagrama mostra el **flux de codi desenvolupat** observat a `codi-drive/`, amb el canvi de validació aplicat al guard nou. Els endpoints d'origen encara **NO criden** les còpies de `intranet/`, per tant aquest dibuix no acredita un flux executable integrat ni una instal·lació en producció.

## 3. Correcció de seguretat concreta

A `codi-drive/intranet-actual/SifLegacyInvoiceMutationGuard.php`, el comprovador acceptava `_http_status=200` i `results=[]` fins i tot amb `ok=false` o `ok` absent. La nova còpia **falla tancada (503)** també per aquests casos, així com per `has_more=true` amb `results=[]` (resposta ambigua). El servei real `sif/src/Service/InvoiceQueryService.php` retorna `ok=true`, `results`, `count` i `has_more`. Amb un resultat positiu el guard continua bloquejant la mutació amb 409.

`SifInternalApiClient` i `SifAuthenticatedActor` no han canviat. El guard en la fotografia inicial d'aquest segon lot exigia `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1` i `SIF_UC007_QUERY_ENABLED=1` per a la protecció activa; amb la primera flag a 0 retornava silenciosament. **Aquest comportament històric ha estat corregit al [lot 6](09-guard-configuracio-fail-closed-2026-10-09.md): a `intranet/`, un guard invocat però no configurat ara retorna 503.** Ni abans ni després això és una prova de cutover executat.

## 4. Proves i evidències sense sobreafirmar

```bash
bash intranet/tests/run-uc001-boundary.sh
```

Executat localment en PHP CLI **8.4.24**, amb els fitxers `SifAuthenticatedActor`, `SifLegacyInvoiceMutationGuard`, `LegacyInvoiceMutationAuthorization` i els dos tests idèntics byte a byte als blobs de la branca: **13/13 + 23/23 = 36 casos superats**, `php -l` sense errors als fitxers locals. **Limitació:** el `SifInternalApiClient` de 652 línies **no** s'ha reproduït localment; s'ha utilitzat exclusivament un **stub local amb la mateixa signatura** per provar el guard sense peticions HTTP. El client real a GitHub té el mateix SHA que la còpia desenvolupada, però **NO s'ha executat ni lintat localment** en aquest lot. L'ordre anterior, en una còpia completa del repositori, comprova també la sintaxi real del client; execució sobre head remot i GitHub Actions **PENDENTS**.

La prova injecta un fake del client real sense invocar constructor/HTTP, i valida contractes 401/409/422/503, identitat, rols i paràmetres de cerca. No hi ha MySQL, navegador, dades de producció ni proves concurrents.

## 5. Decisió de migració i bloquejos

| Element | Decisió | Estat |
| --- | --- | --- |
| Tres classes compartides | Promoure candidates, dos blobs idèntics i un guard endurit | IMPLEMENTAT a `intranet/`; guard PROVAT aïlladament |
| `guardarDadesFactura_Factures.php` | **NO promocionar** encara | Depèn de sessió, permisos, `ConnexioWeb`, bloqueig fiscal, CSRF, client i consumidors |
| `anularFactura_Factures.php` | **NO promocionar** encara | També depèn de la semàntica de rectificativa UC-005 i compatibilitat d'interfície |
| `sifFactures.php` | **NO promocionar** encara | UC-007, autorització lectura i consumidors JS compartits |
| `sif/` | NO moure | Codi desenvolupat existent; verificació E2E pendent |
| CI / MySQL / producció | No assumir èxit | **NO VERIFICAT / NO-GO** |

**Proper gate abans de moure AJAX:** mapa complet de JS i PHP consumidors, permisos reals, token CSRF de sessió en POST, garanties de lectura SIF quan no és disponible, transaccions/locks i proves HTTP contra entorn de preproducció; coordinar amb UC-005 i UC-007.
