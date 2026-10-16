# UC-018 · Classes ACTUAL/FINAL — Bescanviar regal

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-018.** L'orquestrador resol context fiable, prepara destí, consumeix el dret i reconcilia l'ús llegat. Aquestes crides entre dues connexions no acrediten atomicitat distribuïda.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-018/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

## 1. Tall revalidat — 2026-10-03

El flux base de **bescanvi a valor exacte** està implementat. El PR #115 conserva l'evidència baseline del 02/10, però la revalidació 03/10 modifica tant la frontera navegador→legacy com `GiftRedemptionTrustedContextResolver` i `GiftEnrollmentStager` per a regals genèrics per hores; aquests canvis requereixen CI nou.

## 2. ACTUAL — components executables

```mermaid
classDiagram
direction LR

class PaginaBescanvia {
  <<PHP page>>
  +carrega mostrarBescanvia.min.js
}
class MostrarBescanviaJS {
  <<JavaScript>>
  +validar codi()
  +seleccionar curs()
  +comprovar duplicat()
  +enviar inscripcio()
}
class LegacyGiftAjax {
  <<PHP legacy boundaries>>
  +codiRegalValid()
  +buscarCursRegalat()
  +inscripcioDuplicada()
  +buscarSiHaRealitzatElCurs()
  +enviamentPubli()
  +enviarInscripcioBescanvia()
}
class BescanviaRegal {
  <<PHP legacy>>
  +codiRegalValid()
  +buscarCursRegalat()
  +render formularis()
}
class SifGiftRedemptionClient {
  +redeemCommittedEnrollment()
  +claimNotificationBundle()
  +completeNotificationBundle()
}
class GiftEntitlementIssuerService
class CommercialEntitlementRepository
class GiftRedemptionTrustedContextResolver {
  +resolve participant/snapshot()
  +validar CCURS concret o hores()
}
class GiftEnrollmentStager {
  +stage enrollment()
  +revalidar CCURS concret o hores()
}
class GiftRedemptionService
class EnrollmentFundMovementRepository
class LegacyGiftUsageReconciler
class GiftRedemptionOrchestrator
class GiftRedemptionNotificationBundleService
class NotificationOutboxDeliveryService

PaginaBescanvia --> MostrarBescanviaJS
MostrarBescanviaJS --> LegacyGiftAjax
LegacyGiftAjax --> BescanviaRegal
LegacyGiftAjax --> SifGiftRedemptionClient
SifGiftRedemptionClient --> GiftRedemptionOrchestrator
GiftEntitlementIssuerService --> CommercialEntitlementRepository
GiftRedemptionOrchestrator --> GiftRedemptionTrustedContextResolver
GiftRedemptionOrchestrator --> GiftEnrollmentStager
GiftRedemptionOrchestrator --> GiftRedemptionService
GiftRedemptionService --> CommercialEntitlementRepository
GiftRedemptionService --> EnrollmentFundMovementRepository
GiftRedemptionOrchestrator --> LegacyGiftUsageReconciler
GiftRedemptionOrchestrator --> GiftRedemptionNotificationBundleService
GiftRedemptionNotificationBundleService --> NotificationOutboxDeliveryService
```

## 3. Responsabilitats verificades

- **Pàgina:** `pagina_bescanvia.php` referencia el bundle rastrejable `mostrarBescanvia.min.js?ver=6.0`.
- **Browser:** totes les crides que transporten codi regal, DNI o correu són POST amb cos de petició; `buscarSiHaRealitzatElCurs.php` pot executar-se dues vegades però mai posa el DNI a URL.
- **Legacy guard:** els tres endpoints exclusius UC-018 són POST-only; `inscripcioDuplicada.php`, `buscarSiHaRealitzatElCurs.php` i `enviamentPubli.php` són compartits i UC-018 els invoca per POST. El lookup revalida el codi i el writer exigeix `FACT_REL > 0`.
- **Resposta pública:** `BescanviaRegal::codiRegalValid()` no diferencia públicament inexistent/pendent/consumit.
- **UC-017 / origen monetari:** `RedsysGiftInvoiceService` + `GiftEntitlementIssuerService` conserven factura/`CHARGE` i creen/reutilitzen GIFT.
- **Dret:** `CommercialEntitlementRepository` governa holder, lock, `CLAIM`, `RESERVE`, `CONSUME`, `RELEASE` i events append-only.
- **Context:** `GiftRedemptionTrustedContextResolver` deriva participant i snapshot des de dades persistides i interpreta `regal.CCURS`: codi exacte o categoria numèrica d'hores validada contra `curs.HORES` de l'edició.
- **Alta:** `GiftEnrollmentStager` revalida el contracte de curs/hores i crea/reutilitza l'operació `ENROLLMENT/INSCRIPCIO`.
- **Economia:** `GiftRedemptionService` registra un únic `COMPENSATION_ALLOCATION` sobre el `UUID_PAYMENT` original.
- **Reconciliació:** `LegacyGiftUsageReconciler` fa compare-and-set de `regal.USAT`.
- **Recovery:** `GiftRedemptionOrchestrator` convergeix sobre el mateix resultat després de timeout/resposta perduda.
- **Notificacions:** bundle de sis outbox + claim/complete independent.
- **Frontera interna:** `SifGiftRedemptionClient` usa POST/HMAC i no posa el codi a URL.

## 4. ACTUAL vs FINAL

| Component | Documentat | Implementat | Verificació |
| --- | --- | --- | --- |
| Pàgina + bundle real | Sí | Sí, patch 03/10 | CI patch pendent |
| Browser→legacy POST | Sí | Sí, patch 03/10 incloent DNI/correu en endpoints compartits | Boundary ampliat; CI pendent |
| Regal genèric `CCURS=N hores` | Sí | Sí, resolver + stager | Tests match/mismatch afegits; CI pendent |
| Resposta neutra / no enumeració | Sí | Sí, patch 03/10 | Boundary afegit; CI pendent |
| Regal pagat abans del writer | Sí | Sí, `FACT_REL > 0` | Boundary afegit; CI pendent |
| Compra pagada UC-017 | Sí | Sí | CI 02/10 |
| Emissió dret GIFT | Sí | Sí | Integració |
| Repository entitlement | Sí | Sí | Integració |
| Context autoritatiu | Sí | Sí | Integració |
| Staging inscripció | Sí | Sí | Integració |
| Bescanvi idempotent | Sí | Sí | Integració/replay |
| Aplicació de fons | Sí | Sí | 1 allocation, 0 CHARGE nous |
| Reconciliació `regal.USAT` | Sí | Sí | Integració |
| Recovery resposta perduda | Sí | Sí | Integració |
| Concurrència multiprocés | Sí | Sí | Test 02/10 |
| Govern SMTP/outbox | Sí | Sí | Tests 02/10 |
| Preflight/preproducció | Sí | Codi sí | Execució real [ENV] |
| Diferències de preu | Sí | Bloqueig explícit | [POLICY] |

## 5. Invariant de tancament

```text
1 compra pagada
1 dret GIFT
1 inscripció
1 COMPENSATION_ALLOCATION
1 consum
0 CHARGE addicionals
0 factures addicionals
replay idempotent
secret/PII fora de query string
CCURS concret o categoria d'hores validat autoritativament
```

El FINAL de codi coincideix amb l'ACTUAL de la branca per al flux base **si el CI del head actual acredita tant la frontera pública com el contracte `CCURS` concret/genèric**; separadament resta l'acceptació real de preproducció.
