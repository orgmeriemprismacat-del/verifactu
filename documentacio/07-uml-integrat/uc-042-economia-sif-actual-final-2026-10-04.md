# UC-042 · Mostrar alumne — economia SIF reconciliada amb main

**Data:** 2026-10-05  
**PR:** #193  
**Decisió:** una sola font de lectura econòmica.

## Reconciliació

La branca original va crear un read model singular (`StudentEconomy*`). Durant la seva obertura, `main` va incorporar el read model transversal canònic (`StudentEconomic*`) amb cobertura més completa de persona, inscripcions, factures, rectificatives, pagaments sense factura, ledger, saldos i pendents de revisió.

Per evitar dues superfícies HMAC, dues configuracions i dues regles de visibilitat, el diff final conserva només la integració de la pantalla sobre la implementació de `main`:

```text
alumnes-mostrar-alumne.php
  └─ alumnes-mostrar-alumne-economia-sif.js
       └─ POST ajax/alumnes/sifSituacioEconomica.php
            └─ SifInternalApiClient::viewStudentEconomics()
                 └─ POST /api/students/economics.php
                      └─ InternalStudentEconomicScopeResolver
                      └─ StudentEconomicReadService
                           ├─ StudentEconomicReadRepository
                           └─ InvoiceQueryService / UC-007 visibility
```

## Invariants

- la zona és de només lectura;
- `A_PAGAR`, `PAGAMENT`, `IDPAG` i `FACTURA_RELACIONADA` no governen la situació econòmica;
- amb `SIF_STUDENT_ECONOMIC_READ_ENABLED=1`, el bloc legacy `#dades-pagament` queda bloquejat;
- no hi ha fallback econòmic si el SIF no respon;
- les mutacions pertanyen als UC econòmics/fiscals i han de rellegir aquest mateix read model en finalitzar.

## Verificació

`StudentEconomicMostrarAlumneBoundaryTest` impedeix regressions cap al backend singular descartat o cap a endpoints legacy de mutació. `SIF checks` valida també la sintaxi JavaScript de la nova frontera.
