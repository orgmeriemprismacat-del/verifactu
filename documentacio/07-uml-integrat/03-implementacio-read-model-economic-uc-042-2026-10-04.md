# UC-042 — Implementació del read model econòmic d’alumne

**Data:** 2026-10-04  
**Àmbit:** `/alumnes/mostrar-alumne/`  
**Principi:** la pantalla no és l’arquitectura econòmica; és un adaptador de consulta sobre el SIF.

## 1. Estat per capa

| Àrea | DOCUMENTAT | IMPLEMENTAT | VERIFICAT | PENDENT |
| --- | --- | --- | --- | --- |
| Dades personals/acadèmiques | Sí | Llegat existent | Estàtic parcial | Proves navegador i permisos per camp |
| Factures SIF | Sí | `InvoiceQueryService` + adaptador intranet | Integració existent | Evidència d’entorn |
| Família original ↔ rectificatives | Sí | Resolució transitiva des de `factura_rectificacio` al nou read model | Prova d’integració afegida | Executar CI/MySQL controlat |
| Pagaments | Sí | `payment_transaction` + `payment_allocation` | Prova d’integració afegida | Evidència d’entorn |
| Moviments entre inscripcions | Sí | `enrollment_fund_movement` | Prova d’integració afegida | Evidència d’entorn |
| Saldo | Sí | `credit_balance` | Prova d’integració afegida | Validar dades reals anonimitzades |
| Incidències | Sí | lectura resumida d’`errors_verifactu` | Prova d’integració afegida | Validar volum i filtres d’operació |
| UI econòmica UC-042 | Sí | panell SIF només lectura darrere flag; família fiscal i descàrrega PDF/QR/XML | Estàtic | Prova navegador/preproducció |
| Mutació econòmica lliure | Prohibida | interceptada a `#dades-pagament` quan el panell SIF està actiu | Estàtic | Substituir definitivament el modal llegat quan tots els fluxos SIF estiguin desplegats |

## 2. Arquitectura ACTUAL

```mermaid
flowchart LR
    A[Mostrar alumne legacy] --> B[mostrarInformacioUsuari.php]
    B --> C[Intranet.php / inscripcions]
    A --> D[mostraModalConsultaInformacio.php]
    D --> E[A_PAGAR / PAGAMENT / IDPAG / FACTURA_RELACIONADA]
    A --> F[mostraModalConsultaFactura.php]
    F --> G[Factura llegat]
```

**Problema ACTUAL:** dades personals, acadèmiques, econòmiques i fiscals es barregen a la mateixa superfície; el resum econòmic llegat pot editar camps que ja no poden representar la realitat SIF.

## 3. Arquitectura FINAL

```mermaid
flowchart LR
    A[Mostrar alumne / UC-042] --> B[Adaptador intranet]
    B --> C[API interna signada]
    C --> D[StudentEconomicQueryService]
    D --> E[InvoiceQueryService]
    D --> F[StudentEconomicReadRepository]
    E --> G[factura + fact_rels]
    E --> H[factura_rectificacio]
    F --> I[payment_transaction]
    F --> J[payment_allocation]
    F --> K[enrollment_fund_movement]
    F --> L[credit_balance]
    F --> M[errors_verifactu]
```

`InvoiceQueryService` es conserva com a read model fiscal d’una factura. El nou `StudentEconomicQueryService` és l’agregador de persona/inscripcions i **no** es redueix a un JOIN factura→pagament.

## 4. Resolució de factures rectificatives

La selecció comença només per factures relacionades directament amb les inscripcions de l’alumne mitjançant `fact_rels(SOURCE_TYPE='INSCRIPCIO')`. A partir d’aquest conjunt es resol iterativament la família fiscal amb `factura_rectificacio`, en ambdós sentits:

- original → rectificatives;
- rectificativa → original;
- successives rectificacions quan existeixin.

Això permet recuperar una rectificativa des de la situació econòmica de l’alumne encara que la rectificativa no hagi heretat físicament totes les relacions de l’original. La resposta no exposa el conjunt complet de `fact_rels`, evitant revelar identificadors d’altres participants en una factura de grup.

## 5. Fonts canòniques

La pantalla ha de tractar com a canònic:

- `factura`, `factura_rectificacio`, `fact_rels`;
- `payment_transaction`, `payment_allocation`;
- `enrollment_fund_movement`;
- `credit_balance`;
- metadades de documents i lliurament autoritzat PDF/QR/XML via `sifDocument.php`;
- incidències SIF relacionades.

Els camps llegats `A_PAGAR`, `PAGAMENT`, `IDPAG`, `FACTURA_RELACIONADA` poden servir com a dada històrica o de reconciliació, però no com a font econòmica autoritativa ni com a camps d’edició lliure.

### 5.1 Lectura de documents

El read model només retorna `ID`, tipus, estat i data del document. La UI no rep `PATH_FITXER` ni accedeix directament a storage: la descàrrega passa per `sifDocument.php`, que delega al servei intern de documents i conserva els controls de permís, disponibilitat i integritat. Això cobreix PDF, QR i XML sense convertir la fitxa d’alumne en un accés al filesystem fiscal.

## 6. Seguretat i visibilitat

- El navegador envia només el document de l’alumne seleccionat.
- L’adaptador intranet resol al servidor les seves inscripcions.
- La crida al SIF és server-to-server i signada.
- El SIF exigeix rol de lectura completa configurat.
- Cada factura de la família passa per `InvoiceQueryService` i la política de visibilitat.
- No es retornen relacions de participants.
- En factures amb més d’una inscripció participant, un cobrament només entra al read model de l’alumne si `enrollment_fund_movement` l’atribueix explícitament a una de les seves inscripcions; l’assignació genèrica a factura no és suficient.
- En moviments entre inscripcions, un ID origen/destí fora de l’abast de l’alumne es redacciona.

## 7. Operacions

UC-042 queda principalment com a consulta. Les mutacions es deriven als UC existents:

- canvi de curs → UC-026 / UC-071;
- baixa → UC-027 / UC-072;
- cobrament/pagament → UC-002 / UC econòmics associats;
- saldo/devolució → UC-006 / UC-028 / UC-029 segons decisió;
- rectificació → UC-005 / UC-074 segons classificació.

No es crea cap UC nou.

## 7.1 Estat real dels fluxos mutables oberts des de la fitxa

| Acció | DOCUMENTAT | IMPLEMENTAT | VERIFICAT | PENDENT |
| --- | --- | --- | --- | --- |
| Canvi de curs | Sí · UC-026/071 | `alumnes-canvi-curs-sif.js` fa preview/classificació SIF, però el commit encara continua cap a `realitzarCanviCurs_CanviCurs.php` | Estàtic parcial | substituir el commit legacy per l’orquestrador SIF final abans de considerar el flux migrat |
| Baixa | Sí · UC-027/072 + UC econòmics | No hi ha endpoint SIF de baixa localitzat a `main` | No | construir orquestrador/endpoint/adaptador de baixa; no obrir la mutació legacy des del nou panell econòmic |
| Pagament | Sí · UC-002 i relacionats | existeixen `/api/payments/register.php` i `/api/payments/installment.php` | Backend amb proves pròpies del SIF | adaptar la selecció de factura/inscripció des d’UC-042 i no escriure `PAGAMENT/IDPAG` manualment |
| Saldo / compensació | Sí · UC-006/029 | `CreditBalanceActionService`, `CreditBalanceService` i scripts/preflights existents | serveis amb proves pròpies | falta frontera HTTP/intranet final per iniciar l’acció des d’UC-042 |
| Devolució | Sí · UC-028 | `ManualRefundActionService` / `ManualRefundService` i scripts/preflights existents | serveis amb proves pròpies | falta frontera HTTP/intranet final per iniciar/confirmar la devolució des d’UC-042 |
| Rectificació | Sí · UC-005/074 | `/api/factures/rectify.php` + `sifRectificarFactura.php`, amb preview/confirm i decisió UC-74 | backend/proxy existent | integrar el launcher contextual a la fitxa només quan la classificació UC-74 ho habiliti |

**Decisió d’aquesta iteració:** el nou bloc UC-042 és només lectura i bloqueja l’edició econòmica lliure. No crea botons que caiguin silenciosament al llegat. Cada launcher mutable s’ha d’activar únicament quan existeixi l’orquestrador SIF corresponent i el backend pugui resoldre permisos, estat, idempotència i concurrència.

## 8. Flags i desplegament

- Backend intranet: `SIF_UC042_ECONOMIC_READ_ENABLED=1`.
- UI: `SIF_UC042_ECONOMIC_UI_ENABLED=1`.
- API SIF: configurar `SIF_STUDENT_ECONOMIC_API_URL` i, si no s’usa el valor per defecte, `SIF_INTERNAL_STUDENT_ECONOMIC_SIGNED_PATH`.
- Els rols de lectura provenen de `SIF_STUDENT_ECONOMIC_READ_ROLES`; si no s’informen, la configuració reutilitza els rols de lectura completa de factures.

## 9. Proves obligatòries pendents d’evidència

1. Alumne amb factura normal i pagament parcial.
2. Factura emesa abans de cobrament amb zero pagaments.
3. Original + rectificativa sense relació `fact_rels` duplicada.
4. Moviment econòmic sense factura.
5. Trasllat entre inscripcions amb destí fora d’abast redaccionat.
6. Saldo actiu i saldo consumit.
7. Factura de grup amb múltiples participants: cap relació aliena a la resposta.
8. Permís denegat.
9. Document PDF/QR/XML disponible i no disponible.
10. Incidència oberta relacionada.

**No declarar VERIFICAT en producció** fins executar aquestes proves en MySQL controlat/preproducció i conservar evidència.
