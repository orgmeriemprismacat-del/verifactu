# UC-007 — Paginació post-policy: port parcial de PR #321

Data: 11/10/2026

## Contingut incorporat a main

Únicament:
- `InvoiceReadRepository::search(PDO, criteria, limit, offset=0)`: offset amb validació d'enter no negatiu.
- `InvoiceQueryService::search(actor, criteria, limit)`: recorre candidats en lots, però només compta factures **després** de `ResolvedInvoiceVisibilityPolicy::canView()` i `project()`; `has_more` es calcula amb el resultat autoritzat número `limit+1`.
- Dues regressions MySQL escrites (factures visibles alternades amb ocultes i factura autoritzada més enllà del primer lot).

## Fora d'aquest lot

No s'han portat `InvoiceReadRepository::findResolvedRelations`, `findRectifications` ni `rectifiedAncestorUuids` de #321. La semàntica R→R i la visibilitat de membres laterals de família fiscal necessiten revisió UC-005/074 i proves d'autorització per objecte. **La #321 continua parcialment pendent.**

## Gating i riscos

Les proves MySQL s'han escrit però no executat sobre aquest HEAD; manca driver MySQL local/runner remot fiable. Per `LIMIT/OFFSET`, insercions durant l'escaneig poden generar salts o duplicats i el nombre de consultes pot créixer amb moltes factures ocultes. Cal perfilat i eventual keyset/política SQL abans de desplegar cerques grans. No s'ha modificat codi d'emissió, facturació, Redsys, AEAT o cap migració. **Integració de codi != aprovació de deploy.**
