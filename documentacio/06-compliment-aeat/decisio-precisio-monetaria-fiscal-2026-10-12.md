# DEC-SIF-2026-10-12 — Precisió monetària fiscal exacta

**Estat:** decisió aprovada per al validador fiscal general · correcció en PR, pendent d'integració i proves completes.
**Àmbit:** SIF, emissió i rectificació de factures; tots els canals que passen per `InvoicePayloadValidator` (PAY/Redsys, WEB, intranet, processos interns).

## Decisió

1. Cap import monetari de la factura no es pot acceptar si conté més de dues xifres decimals, encara que les decimals sobrants siguin zero (`120.000` és invàlid). Es requereixen cadenes decimals exactes o enters; un `float` PHP és invàlid, fins i tot si aparentment té dues decimals, perquè pot haver perdut la precisió original.
2. Es prohibeix arrodonir o truncar implícitament els imports d'entrada. La validació falla **abans** de persistir factura, numeració fiscal, PDF/QR o registres AEAT.
3. Les xifres en notació científica i els formats monetaris no canònics no són vàlids en la frontera fiscal.
4. La conciliació de capçalera i línies es realitza en cèntims enters, amb `Prisma\\Sif\\Domain\\DecimalAmount`, sense convertir a `float` ni invocar `round()` en el validador general.
5. Es comproven els imports monetaris de capçalera `import_base`, `discount` (si hi és), `taxable_base`, `iva_import` i `total`, i de cada línia `unit_price`, `base`, `total`, `import_base`, `discount_amount`, `taxable_base` i `iva_import` (quan hi són).
6. `quantity` i percentatges `iva_pct` no són imports monetaris i queden fora del límit de dos decimals, sense canviar els seus contractes de domini.
7. El validador manté el payload original, sense reescriure les xifres acceptades, per preservar la traçabilitat i els contractes dels canals.

## Exemple

| Entrada | Resultat |
| --- | --- |
| `'120'`, `'120.0'`, `'120.00'`, enter `120` | vàlid (12000 cèntims) |
| `float` PHP `120.0` | error de validació (422) |
| `120.004`, `120.000` | error de validació (422) |
| `1.2e2` | error de validació (422) |
| `120,00` | error de validació (422) |
| línia amb `unit_price: 120.001` | error (422), encara que el total de la línia sigui `120.00` |

## Implementació i evidència

- Implementació: `sif/src/Service/InvoicePayloadValidator.php`.
- Parser exacte reutilitzat: `sif/src/Domain/DecimalAmount.php`.
- Regressions: `sif/tests/Unit/InvoicePayloadValidatorTest.php` i runner opcional sense BD `sif/tests/run-invoice-money-precision-no-db.php`.
- Invariant: cap import subcèntim no pot quedar amagat per una suma arrodonida en el validador de capçalera/línies.

## Validacions pendents abans de desplegar

- Executar el runner sense BD i la suite SIF amb MySQL de TEST.
- Comprovar els constructors de payload de CURS, PACK/GRUP, REGAL, TALLER, facturació manual i rectificatives: han de construir imports exactes abans d'arribar al validador.
- Verificar que l'error 422 es propaga als canals sense iniciar pagaments, numeració ni emissió parcial.
- Si algun productor legítim envia valors amb més de dos decimals, corregir el càlcul a l'origen amb una regla aprovada, mai reactivar l'arrodoniment silenciós a la frontera fiscal.

**Desplegament:** NO-GO per a aquest canvi fins que aquestes evidències siguin completes.
