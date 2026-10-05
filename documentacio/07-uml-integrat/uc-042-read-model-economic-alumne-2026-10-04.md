# Auditoria i implementació — Read model econòmic de l’alumne

**Data:** 2026-10-04  
**Branca d’implementació:** `audit/student-economic-read-model-2026-10-04`  
**Cas funcional principal:** UC-42 — Consultar/modificar alumne  
**Casos relacionats:** UC-06, UC-29, UC-29a, UC-86, UC-05, UC-07 i fluxos de baixa/canvi que generen moviments econòmics  
**UC nou:** **NO**. Aquesta peça és una projecció de lectura transversal; no introdueix una operació de negoci nova.

## 1. Decisió d’arquitectura

La situació econòmica d’una persona **no es pot reconstruir amb un JOIN factura → pagament**.

El read model final es construeix com un graf amb arrel a la persona i a totes les seves inscripcions:

```text
PERSONA
  ├─ INSCRIPCIONS
  │   └─ enrollment_fund_movement
  │       ├─ EXTERNAL_ALLOCATION
  │       ├─ INTERNAL_TRANSFER
  │       ├─ REFUND_EXIT
  │       ├─ CREDIT_CREATE
  │       ├─ COMPENSATION_ALLOCATION
  │       └─ REVERSAL
  ├─ FACTURES
  │   ├─ factura_linia
  │   ├─ fact_rels
  │   ├─ factura_rectificacio (tancament bidireccional)
  │   └─ factura abans de cobrament
  ├─ PAGAMENTS
  │   ├─ payment_allocation
  │   ├─ payment_transaction detectat pel ledger
  │   └─ correlació IDPAG / DS_ORDER
  ├─ SALDOS
  │   └─ credit_balance
  └─ PENDENTS / REVISIÓ
      ├─ payment_transaction no CONFIRMED
      ├─ payment_action_event pendent/queued/partial
      ├─ reconciliation_item no resolt
      └─ integritat negativa del ledger / credit review
```

Conseqüència: un moviment sense factura, una compensació, una devolució o un trasllat entre dues inscripcions continua sent visible encara que no existeixi una fila a `payment_allocation`.

## 2. Components implementats

### 2.1 Repositori de lectura

Nou:

- `sif/src/Repository/StudentEconomicReadRepository.php`

Responsabilitats:

1. resol la inscripció d’ancoratge al legacy;
2. identifica totes les inscripcions de la mateixa persona amb una regla forta:
   - DNI exactament normalitzat si existeix;
   - correu + nom + cognoms exactament normalitzats només si no hi ha DNI;
   - si no hi ha prou identitat fiable, no agrupa i conserva només la inscripció d’ancoratge;
3. limita el nombre d’inscripcions per evitar lectures no acotades;
4. obté factures relacionades tant per `fact_rels` com per `factura_linia.SOURCE_TYPE/SOURCE_ID`;
5. expandeix el graf `factura_rectificacio` en ambdues direccions;
6. obté moviments del ledger per origen/destí i també reversions dels moviments trobats;
7. troba pagaments per quatre vies independents:
   - `payment_allocation → factura`;
   - `enrollment_fund_movement.UUID_PAYMENT`;
   - `fact_rels.DS_ORDER → payment_transaction.DS_ORDER`;
   - `fact_rels.IDPAG → payment_transaction.IDPAG`;
8. obté `credit_balance` per ledger, inscripció, factura origen/rectificativa i NIF del titular;
9. obté cues/revisions de `payment_action_event` i `reconciliation_item`.

### 2.2 Servei d’agregació

Nou:

- `sif/src/Service/StudentEconomicReadService.php`

Retorna una única projecció amb:

- `enrollments`;
- `invoices`;
- `fact_rels`;
- `invoice_rectifications`;
- `before_payment_invoices`;
- `payments`;
- `payment_allocations`;
- `fund_movements`;
- `credit_balances`;
- `fund_balances`;
- `invoice_outstanding`;
- `compensations`;
- `refunds`;
- `enrollment_transfers`;
- `pending_review`;
- `summary`.

El càlcul de saldo del ledger segueix la semàntica existent:

- entrada: `EXTERNAL_ALLOCATION`, `COMPENSATION_ALLOCATION`;
- trasllat: resta origen i suma destí;
- sortida: `REFUND_EXIT`, `CREDIT_CREATE`;
- `REVERSAL`: anul·la l’efecte del moviment revertit.

A diferència del servei de mutació, el read model **no falla si detecta saldo negatiu**: retorna `NEGATIVE_REVIEW_REQUIRED` perquè la intranet pugui mostrar la incidència sense perdre la resta de la situació econòmica.

### 2.3 Reutilització de la consulta de factures

El servei **no llegeix i exposa factures saltant la política existent**.

Cada factura candidata passa per:

- `InvoiceQueryService`;
- `ResolvedInvoiceVisibilityPolicy`.

Per tant, les regles de visibilitat, projecció FULL/MINIMAL, rectificatives i dades documentals segueixen el mateix contracte que UC-07.

S’ha afegit `emesa_abans_cobrament` a la projecció mínima perquè aquesta característica forma part de l’estat econòmic i no és una dada sensible de receptor.

## 3. Permisos

Nou:

- `InternalStudentEconomicScopeResolver`.

Configuració:

- `SIF_STUDENT_ECONOMIC_FULL_READ_ROLES`;
- `SIF_STUDENT_ECONOMIC_MINIMAL_READ_ROLES`;
- fallback explícit als rols de lectura de factura si no es defineixen els anteriors;
- `SIF_STUDENT_ECONOMIC_MAX_ENROLLMENTS`.

El resolver genera, al servidor:

- `student_economic_scope`;
- `student_scope` de només lectura;
- `invoice_scope` compatible amb la política de factura.

### FULL

Pot retornar les dades econòmiques operatives necessàries per gestió/facturació.

### MINIMAL

Manté imports, estats i identificadors funcionals necessaris però elimina o no exposa:

- DNI/correu/adreça/telèfon de les inscripcions;
- referències bancàries/proveïdor;
- notes de pagament;
- NIF/nom del titular del saldo;
- camps sensibles de `fact_rels` (`IDPAG`, `DS_ORDER`, relació legacy) i motius/detalls crus de `factura_rectificacio`; es conserven només els identificadors necessaris per navegar relacions i original↔rectificativa;
- totals fiscals de factura que la pròpia política d’InvoiceQuery ja oculta.

La política és **fail closed**: sense rol resolt no es construeix la projecció.

## 4. Endpoint SIF i adaptador d’intranet

Nou endpoint SIF:

- `POST /api/students/economics.php`;
- fitxer: `sif/public/api/students/economics.php`.

Característiques:

- HMAC i anti-replay mitjançant `InternalApiAuthenticator`;
- `Cache-Control: private, no-store`;
- només POST;
- connexió separada SIF + legacy;
- autorització server-side;
- consulta de només lectura respecte de factures/pagaments/saldos;
- les úniques escriptures són events append-only d’auditoria.

Nou adaptador intranet:

- `codi-drive/intranet-actual/ajax/alumnes/sifSituacioEconomica.php`;
- feature flag `SIF_STUDENT_ECONOMIC_READ_ENABLED`;
- same-origin + sessió intranet + rols reals;
- no executa cap JOIN econòmic local;
- delega íntegrament la projecció al SIF.

Ampliació:

- `SifInternalApiClient::viewStudentEconomics()`;
- `SIF_STUDENT_ECONOMIC_API_URL`;
- `SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH`.

## 5. Auditoria de consulta

Cada consulta satisfactòria crea:

1. un `sif_audit_event`:
   - `ACTION=STUDENT_ECONOMIC_VIEW`;
   - `RESOURCE_TYPE=STUDENT_ECONOMIC_READ_MODEL`;
   - recurs `INSC:<id-ancoratge>`;
   - només comptadors i projecció al changeset, no PII;

2. un `payment_action_event` `ACTION=VIEW` per cada pagament materialitzat al read model.

Això integra la consulta amb UC-86 sense convertir el read model en una operació de mutació.

La petició HMAC també queda protegida pel registre anti-replay `internal_api_request`.

## 6. Imports pendents

Per cada factura visible amb projecció FULL:

```text
net_allocated =
    CHARGE assignat
  + COMPENSATION assignada
  - REFUND assignat

outstanding = max(0, TOTAL - net_allocated)
```

És la mateixa semàntica econòmica utilitzada pels serveis de saldo existents.

Una rectificativa amb total negatiu no es transforma artificialment en “deute negatiu”; el pendent mínim és 0.

## 7. Saldo actiu i utilitzat

La resposta diferencia dues magnituds que no s’han de confondre:

- `active_credit`: suma de `IMPORT_DISPONIBLE` dels `credit_balance` ACTIVE;
- `used_credit`: `IMPORT_ORIGINAL - IMPORT_DISPONIBLE`;
- `enrollment_fund_available`: saldo reconstruït del ledger per inscripció.

Per tant, “saldo comercial disponible” i “fons encara atribuïts a una inscripció” no es col·lapsen en un únic camp.

## 8. Integració amb els UC existents

| UC | Integració del read model |
| --- | --- |
| **UC-42** | Cas principal de consulta. La nova projecció és la font SIF per a l’àrea econòmica de la fitxa d’alumne. |
| **UC-06** | Mostra el resultat observable de devolució/saldo/compensació sense executar la decisió UC-06. |
| **UC-29** | Llegeix `credit_balance`, saldo disponible/utilitzat i l’origen `CREDIT_CREATE`. |
| **UC-29a** | Llegeix `COMPENSATION`, `payment_allocation` i `COMPENSATION_ALLOCATION`. |
| **UC-86** | Registra la consulta de pagaments amb `payment_action_event VIEW`. |
| **UC-07** | Reutilitza `InvoiceQueryService` i la seva política de visibilitat. |
| **UC-05** | Expandeix original ↔ rectificatives perquè la consulta de persona no perdi la rectificativa encara que aquesta no tingui una relació legacy directa equivalent. |
| **Baixa / canvi de curs** | Els `REFUND_EXIT`, `CREDIT_CREATE` i `INTERNAL_TRANSFER` produïts pels orquestradors apareixen a la projecció; el read model no substitueix aquests orquestradors. |
| **UC-105 / reassignacions** | Els trasllats entre inscripcions es veuen directament al ledger, sense dependre de factura. |

## 9. Proves afegides

- `InternalStudentEconomicScopeResolverTest`
  - FULL;
  - MINIMAL;
  - rol desconegut → 403.

- `StudentEconomicReadServiceTest`
  - dues inscripcions de la mateixa persona;
  - factura normal;
  - factura abans de cobrament;
  - rectificativa sense necessitat de relació directa nova;
  - cobrament assignat;
  - devolució;
  - compensació;
  - saldo actiu/utilitzat;
  - trasllat entre inscripcions;
  - pagament **sense factura** descobert pel ledger;
  - pagament pendent;
  - event `MARK_PENDING_REVIEW`;
  - auditoria `sif_audit_event`;
  - auditoria `payment_action_event VIEW`;
  - projecció MINIMAL;
  - identitat forta per DNI i fallback restringit correu+nom+cognoms per evitar fusionar persones només perquè comparteixen correu.

## 10. Estat DOCUMENTAT / IMPLEMENTAT / VERIFICAT / PENDENT

### DOCUMENTAT

- arquitectura del graf de lectura;
- separació factura/pagament/ledger/saldo;
- semàntica de pendents;
- permisos FULL/MINIMAL;
- integració UC-42/06/29/29a/86/07/05;
- política d’identitat;
- auditoria de consulta;
- criteris de no-mutació.

### IMPLEMENTAT AL REPOSITORI / PR #195

- `StudentEconomicReadRepository`;
- `StudentEconomicReadService`;
- `InternalStudentEconomicScopeResolver`;
- `StudentEconomicReadGateway`;
- endpoint SIF `/api/students/economics.php`;
- client intern i proxy intranet;
- configuració de permisos/ruta;
- projecció mínima de factura amb flag “abans de cobrament”;
- proves unitàries i d’integració;
- PR #195: panell de només lectura a `/alumnes/mostrar-alumne/`, carregat darrere `SIF_UC042_ECONOMIC_UI_ENABLED`, que envia `id_insc` al proxy canònic i bloqueja l’edició directa del resum econòmic llegat quan el panell és actiu.

### VERIFICAT ESTÀTICAMENT

- el model SIF actual conté totes les fonts requerides:
  `factura`, `factura_rectificacio`, `fact_rels`,
  `payment_transaction`, `payment_allocation`,
  `enrollment_fund_movement`, `credit_balance`;
- el ledger existent diferencia entrades, trasllats, sortides, compensacions i reversions;
- `InvoiceQueryService` ja ofereix la frontera correcta per visibilitat de factures;
- `payment_action_event` admet `VIEW`;
- l’API interna ja aporta actor, rols, request ID, signatura i anti-replay.

### PENDENT DE VERIFICACIÓ D’ENTORN

- execució satisfactòria de tota la suite CI/MySQL sobre la branca/PR;
- desplegar variables de configuració a `sif_dev`, `sif_test` i `sif_pre`;
- activar `SIF_STUDENT_ECONOMIC_READ_ENABLED=1` només després de validar el backend;
- prova E2E des de `/alumnes/mostrar-alumne/`;
- validar en navegador/preproducció la UI integrada per la PR #195 (resum, factures, assignacions, moviments, saldos i pendent/revisió);
- evidència de preproducció amb una persona anonimitzada que tingui:
  factura abans de cobrament + cobrament parcial + saldo + rectificativa + trasllat;
- confirmar que els rols reals de producció assignats a FULL/MINIMAL coincideixen amb la política operativa.

## 11. Criteri de tancament

Aquest read model es pot considerar tancat quan:

1. la suite automàtica passa contra MySQL controlat;
2. la branca està reconciliada amb `main`;
3. l’endpoint està desplegat amb secrets/rutes correctes;
4. la intranet consulta el nou proxy i no reconstrueix l’economia amb camps legacy;
5. s’ha executat un E2E amb moviments amb i sense factura;
6. la traça `sif_audit_event + payment_action_event` és recuperable;
7. la pantalla UC-42 mostra explícitament imports pendents, saldo, devolucions, compensacions, trasllats, rectificatives i moviments en revisió.


## 12. Reconciliació de la PR #195 amb main — 2026-10-05

En actualitzar la PR #195, `main` ja contenia una implementació posterior i més completa del mateix read model. La resolució conserva com a autoritat `StudentEconomicReadRepository`, `StudentEconomicReadService`, `StudentEconomicReadGateway`, `InternalStudentEconomicScopeResolver`, `POST /api/students/economics.php`, `SifInternalApiClient::viewStudentEconomics()` i el proxy `sifSituacioEconomica.php` que rep `id_insc`.

S’han descartat de la PR els duplicats obsolets `StudentEconomicQueryService`, `/api/students/economic-summary.php` i el seu test específic. La part conservada és la integració de pantalla i la documentació compatible amb el contracte canònic de `main`.

La pàgina manté `/js/alumnes-mostrar-alumne.js?ver=2.1` perquè forma part del contracte UC-007 verificat, i no carrega `alumnes-mostrar-alumne-sif.js`, ja que UC-007 ja està integrat al JS principal.
