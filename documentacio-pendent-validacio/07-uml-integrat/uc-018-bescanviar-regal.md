# UC-018 · Bescanviar regal — Fitxa/UML integrada

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-018.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-018/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-018/README.md).

GiftRedemptionOrchestrator resol context, prepara destí i invoca redeem; redeem bloqueja el dret, comprova titular/caducitat/origen pagat/destí, reserva, atribueix fons i consumeix; després l'orquestrador reconcilia l'ús a la BD legacy.

**Frontera funcional:** Hi ha 3 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-018 classes · contrast parcial](../../documentacio/04-casos-us/UC-018/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-018/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-018/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-018 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-018/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-018/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-018/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-018 activitats · contrast parcial](../../documentacio/04-casos-us/UC-018/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-018/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-018/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

### Cobertura dels sis tipus

| Tipus | Contrast d’aquest lot |
| --- | --- |
| Classes | Signatures i dependències tipades dels components citats, no model complet de domini. |
| Seqüència | Contracte de fragment amb mètode/línia citats, no call graph exhaustiu. |
| Activitats | Síntesi del flux i frontera de permisos; branques/pàgines completes pendents. |
| Casos d’ús | Objectiu/actors de l’antecedent conservats; rols efectius només on hi ha evidència a la matriu. |
| Estats | Estats anteriors continuen com a antecedent o FINAL; no se certifica que tots tinguin writer/transició executables. |
| Components | Fonts PHP/HTTP concretes a la matriu; una dependència no acredita un adaptador de canal complet. |

<!-- /graphics-pages-129 -->

<details>
<summary>Antecedent íntegre anterior al contrast gràfic: consultar-ne el tall i els pendents</summary>

<!-- detailed-flow-139:2026-10-16 -->
## Contrast detallat del flux · DESENVOLUPAT / FINAL

**Tall:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** CODI_PARCIAL.

GiftRedemptionOrchestrator resol context, prepara destí i invoca redeem; redeem bloqueja el dret, comprova titular/caducitat/origen pagat/destí, reserva, atribueix fons i consumeix; després l'orquestrador reconcilia l'ús a la BD legacy.

**Correspondència amb la fitxa:** `UC18-FLOW-001`, `UC18-COMP-001`, `UC18-FISC-001`, `UC18-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-018.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

**Tall revalidat:** 2026-10-03  
**Base:** `main@b0e8ff7150c5a8b415cc109d298d82f0db1f68df`  
**Estat:** `IMPLEMENTAT · BASELINE CI VERIFICAT 02/10 · CURRENT HEAD PATCHES 03/10 CI PENDENT · ENVIRONMENT GO PENDENT`

## 1. Objectiu i frontera funcional

UC-018 converteix un dret comercial `GIFT` ja pagat a UC-017 en una única inscripció del beneficiari, sense crear una segona factura ni un segon `CHARGE` pel valor ja ingressat.

L'abast base tancat és el **bescanvi a valor exacte**:

```text
1 compra pagada
1 dret GIFT
1 inscripció
1 COMPENSATION_ALLOCATION
1 consum
0 CHARGE addicionals
0 factures addicionals
replay idempotent
```

Les diferències de valor regal/curs continuen fail-closed fins a política explícita.

## 2. Estat ACTUAL revalidat

### 2.1. Navegador i legacy

El flux real està format per:

1. `pagina_bescanvia.php`;
2. `mostrarBescanvia.min.js`;
3. `mostrar_pagina_bescanvia.php`;
4. `codiRegalValid.php`;
5. `buscarCursRegalat.php`;
6. `bescanviaUnCurs.php`;
7. `inscripcioDuplicada.php`;
8. `buscarSiHaRealitzatElCurs.php`;
9. `enviamentPubli.php`;
10. `enviarInscripcioBescanvia.php`;
11. `SifGiftRedemptionClient.php`;
12. pàgina/JS/endpoint de confirmació.

La revalidació del 03/10 ha corregit la frontera pública perquè codi regal i PII no viatgin en query string. Tota crida UC-018 que transporta codi regal, DNI o correu usa POST. Els tres endpoints exclusius UC-018 són POST-only; `inscripcioDuplicada.php`, `buscarSiHaRealitzatElCurs.php` i `enviamentPubli.php` són compartits i conserven compatibilitat GET per altres casos, però aquest UC no els invoca així.

### 2.2. SIF

Existeixen i estan integrats:

- `GiftEntitlementIssuerService`;
- `CommercialEntitlementRepository`;
- `GiftRedemptionTrustedContextResolver`;
- `GiftEnrollmentStager`;
- `GiftRedemptionService`;
- `EnrollmentFundMovementRepository`;
- `LegacyGiftUsageReconciler`;
- `GiftRedemptionOrchestrator`;
- `GiftRedemptionNotificationBundleService`;
- `NotificationOutboxDeliveryService`;
- endpoints interns redeem/notifications POST/HMAC.

Per tant, les antigues etiquetes «DISSENY», «writer pendent» i «NO-GO perquè no existeix el flux executable» queden **SUPERADES**.

## 3. Cas d'ús ACTUAL

```mermaid
flowchart LR
  B["Beneficiari"] --> UI["pagina_bescanvia + mostrarBescanvia.min.js"]
  UI --> V["Validar codi<br/>POST"]
  V --> C["Resoldre curs/modalitat<br/>POST"]
  C --> F["Formulari inscripció"]
  F --> H["Històric curs + mailing<br/>POST"]
  H --> D["Comprovar duplicada<br/>POST"]
  D --> W["Writer legacy<br/>POST"]
  W --> SIF["SIF redeem<br/>POST/HMAC"]
  SIF --> R["Reconciliació + outbox"]
  R --> M["Claim/SMTP/complete"]
  M --> OK["Confirmació"]
```

## 4. Classes/components ACTUAL

```mermaid
classDiagram
direction LR
class BrowserGiftRedemption {
  <<JS>>
  +validateGift()
  +chooseCourse()
  +submitEnrollment()
}
class LegacyGiftEndpoints {
  <<PHP legacy boundaries>>
  +validate()
  +lookupCourse()
  +checkPreviousCourse()
  +checkMailing()
  +checkDuplicate()
  +writeEnrollment()
}
class SifGiftRedemptionClient {
  +redeemCommittedEnrollment()
  +claimNotificationBundle()
  +completeNotificationBundle()
}
class GiftRedemptionOrchestrator
class GiftRedemptionTrustedContextResolver {
  +resolveTrustedContext()
  +validateExactCourseOrHourCategory()
}
class GiftEnrollmentStager {
  +stage()
  +revalidateExactCourseOrHourCategory()
}
class GiftRedemptionService
class CommercialEntitlementRepository
class EnrollmentFundMovementRepository
class LegacyGiftUsageReconciler
class GiftRedemptionNotificationBundleService
class NotificationOutboxDeliveryService

BrowserGiftRedemption --> LegacyGiftEndpoints
LegacyGiftEndpoints --> SifGiftRedemptionClient
SifGiftRedemptionClient --> GiftRedemptionOrchestrator
GiftRedemptionOrchestrator --> GiftRedemptionTrustedContextResolver
GiftRedemptionOrchestrator --> GiftEnrollmentStager
GiftRedemptionOrchestrator --> GiftRedemptionService
GiftRedemptionService --> CommercialEntitlementRepository
GiftRedemptionService --> EnrollmentFundMovementRepository
GiftRedemptionOrchestrator --> LegacyGiftUsageReconciler
GiftRedemptionOrchestrator --> GiftRedemptionNotificationBundleService
GiftRedemptionNotificationBundleService --> NotificationOutboxDeliveryService
```

## 5. Seqüència ACTUAL — bescanvi nominal

```mermaid
sequenceDiagram
autonumber
actor B as Beneficiari
participant JS as mostrarBescanvia.min.js
participant L as Legacy POST endpoints
participant W as enviarInscripcioBescanvia.php
participant C as SifGiftRedemptionClient
participant O as GiftRedemptionOrchestrator
participant S as SIF
participant N as Notification outbox

B->>JS: codi regal
JS->>L: POST validar codi
L-->>JS: vàlid / resposta neutra
JS->>L: POST buscar curs
L-->>JS: curs/modalitat
B->>JS: dades + edició
JS->>L: POST mailing + historial per DNI/curs
JS->>L: POST comprovar duplicada
JS->>W: POST dades + codi
W->>W: lock regal + FACT_REL > 0 + get-or-create ID_INSC
W->>C: enrollment_id + gift_code
C->>O: POST/HMAC redeem
O->>S: context + validar CCURS exacte o hores + CLAIM/RESERVE
O->>S: COMPENSATION_ALLOCATION + CONSUME
O->>S: compare-and-set regal.USAT
O->>N: crear/reutilitzar 6 notificacions
O-->>C: CONSUMED + bundle
C-->>W: resultat
loop cada notificació
 W->>C: claim
 W->>W: SMTP autoritzat
 W->>C: complete SENT/FAILED
end
W-->>JS: ID_INSC opaca
JS-->>B: /bescanvia/confirmacio/<id-opac>
```

## 6. Replay/recovery ACTUAL

El replay vigent no fa early-return abans del SIF.

```mermaid
sequenceDiagram
participant W as Writer legacy
participant C as Client SIF
participant O as Orchestrator
participant DB as SIF + legacy
W->>DB: lock regal / recuperar mateixa ID_INSC
W->>C: redeemCommittedEnrollment(ID_INSC,codi)
C->>O: execute
O->>DB: rellegir dret/operació
DB-->>O: mateix destí ja CONSUMED
O->>DB: reutilitzar allocation/reconciliació/outbox
O-->>W: REUSED + notification bundle
Note over W,DB: cap matrícula, CHARGE, factura o consum duplicats
```

Aquest comportament és necessari per recuperar una resposta perduda després del consum però abans de completar els correus.

## 7. Concurrència ACTUAL

```mermaid
sequenceDiagram
participant A as Procés A
participant B as Procés B
participant E as Entitlement
participant DB as SIF
A->>E: SELECT ... FOR UPDATE
B->>E: SELECT ... FOR UPDATE
A->>DB: CLAIM/RESERVE/ALLOCATION/CONSUME
A-->>B: commit
B->>E: rellegir
alt mateix destí
 B-->>B: REUSED
else destí diferent
 B-->>B: CONFLICT 409
end
```

## 8. ACTUAL vs FINAL

Per al flux base de valor exacte, ACTUAL i FINAL coincideixen en arquitectura. El FINAL pendent és operatiu/polític, no una classe de domini absent.

| Aspecte | ACTUAL | FINAL |
| --- | --- | --- |
| Codi/PII navegador→legacy | POST incloent endpoints compartits | POST, sense secrets/PII a URL |
| Regal genèric per hores | `CCURS` numèric validat contra `curs.HORES` | Igual; conflict si categoria no coincideix |
| Intern legacy→SIF | POST/HMAC | Igual |
| Dret GIFT | Repository + events | Igual |
| Aplicació econòmica | COMPENSATION_ALLOCATION | Igual |
| Consum | Idempotent | Igual |
| Replay | Reentra al SIF | Igual |
| Correus | Outbox + claim/complete | Igual |
| Diferències de preu | Fail-closed | Política específica futura |
| Preproducció | Scripts implementats | Execució real + evidència |

## 9. Seguretat revalidada

- El navegador ja no posa `codiRegal`, DNI ni correu a les URLs UC-018 sensibles.
- Validació, lookup i writer UC-018 són POST-only. Duplicat, historial de curs i estat de mailing són compartits amb altres fluxos: UC-018 els usa per POST, mantenint compatibilitat legacy fora d'aquest cas.
- El lookup de curs revalida server-side la bescanviabilitat.
- El writer bloqueja `FACT_REL <= 0` abans de materialitzar la inscripció.
- La resposta pública de codi invàlid/no disponible és neutra.
- Validació i lookup legacy comparen el codi amb `CODI = ?`, no amb `LIKE`, per impedir comodins.
- L'origen UC-017 genera els nous codis bearer amb CSPRNG (`random_int`) i manté 10 caràcters compatibles amb UC-018.
- No s'ha localitzat un rate-limit específic al repo; és un gate [ENV/SECURITY] a acreditar a WAF/web server o implementar abans del GO públic.
- El client servidor→SIF continua amb POST/HMAC, HTTPS i anti-replay.
- Holder i snapshot econòmic es resolen dins del SIF. Si `regal.CCURS` és numèric, es tracta com a categoria d'hores i es valida `curs.HORES` de l'edició compromesa; si és alfanumèric, ha de coincidir amb el curs.
- Els correus només s'autoritzen després del redeem/reconciliació.

## 10. Proves

La base anterior va acreditar al PR #115:

- 858 passed / 0 failed;
- 49 PASS GIFT/UC-018;
- E2E, concurrència, recovery, notificacions i boundaries SIF.

La revalidació 03/10 amplia `GiftRedemptionWebClientBoundaryTest` per cobrir tota la PII navegador→legacy i afegeix casos de `CCURS` numèric a `GiftRedemptionTrustedContextResolverTest` i `GiftEnrollmentStagerTest`. **El CI d'aquest head és pendent fins que el PR l'acrediti.**

## 11. Traçabilitat

- [Fitxa funcional](../06-fitxes-funcionals/uc-018.md)
- [Classes ACTUAL/FINAL](uc-018-classes-actual-final.md)
- [Seqüències ACTUAL/FINAL](uc-018-sequencies-actual-final.md)
- [Activitats per pàgina](uc-018-activitats-pagines-bescanvi-regal-actual-final.md)
- [Auditoria detallada](04-auditoria-detallada-uc-018-bescanviar-regal-2026-09-30.md)
- [Matriu de proves](05-proves-pendents-uc-018-implementacio.md)
- [Tancament 02/10](10-tancament-auditoria-uc-018-2026-10-02.md)
- [Revalidació 03/10](11-revalidacio-auditoria-uc-018-2026-10-03.md)
- [Inventari PHP/JS 03/10](12-inventari-codi-php-js-uc-018-2026-10-03.md)

## 12. Estat

```text
DOCUMENTAT: SÍ, re-reconciliat 03/10
IMPLEMENTAT: SÍ per al flux base de valor exacte
VERIFICAT: baseline PR #115 SÍ (02/10); frontera pública + resolver/stager per hores del head actual CI PENDENT
PENDENT: CI del head actual + preproducció real + variants POLICY
```


</details>
