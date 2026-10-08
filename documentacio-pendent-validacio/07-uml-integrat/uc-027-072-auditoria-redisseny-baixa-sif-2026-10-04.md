# Auditoria i redisseny canònic de baixa — UC-027 / UC-072

**Data:** 2026-10-04  
**Branca auditada:** `main`  
**Branca d'implementació:** `audit/uc27-uc72-baixa-sif-2026-10-04`  
**Àmbit principal:** UC-027, UC-072  
**UC relacionats:** UC-006, UC-028, UC-029, UC-005, UC-074, UC-095, UC-124 i fluxos de notificació/auditoria.

## 1. Conclusió

El flux legacy de baixa **no és acceptable com a arquitectura final** perquè resolia la decisió des de camps històrics de la inscripció (`A_PAGAR` / `PAGAMENT`), tocava Moodle i generava comunicacions abans de disposar d'una resolució econòmica/fiscal canònica, i interpretava de facto `PAGAMENT=0` com absència d'efecte econòmic rellevant.

Això és incorrecte per a una factura ja emesa abans del cobrament: una factura SIF vinculada a la inscripció continua existint i pot exigir classificació/rectificació encara que no existeixi cap cobrament.

La branca introdueix un orquestrador nou amb aquesta seqüència obligatòria:

```text
CAS ADMINISTRATIU SIF
    ↓
SNAPSHOT ECONÒMIC/FISCAL CANÒNIC
    ↓
DECISIÓ ECONÒMICA
    ↓
EVIDÈNCIA / RESOLUCIÓ FISCAL
    ↓
MOVIMENTS ECONÒMICS
    ↓
ESTAT ACADÈMIC + MOODLE
    ↓
OUTBOX DE COMUNICACIÓ
    ↓
COMPLETED
```

No es reutilitza el mètode legacy com a orquestrador.

---

## 2. Troballes sobre `main`

### 2.1 Modal legacy

`Intranet::modalDonarBaixa_resultatCerca()` construeix la situació mostrada a partir de:

- `A_PAGAR`;
- `PAGAMENT`;
- `A_PAGAR - PAGAMENT`.

Aquests imports no són una lectura suficient de:

- `factura`;
- `fact_rels`;
- `payment_transaction`;
- `payment_allocation`;
- `enrollment_fund_movement`;
- `credit_balance`;
- `factura_rectificacio`.

Per tant, el modal podia dir `PAGAT = 0` sense informar que existia una factura SIF ja emesa.

També contenia un `echo $any` de depuració que contaminava la resposta HTML.

### 2.2 Execució legacy

`Intranet::confirmaBaixa_modalDonarBaixa()` tenia l'ordre conceptual incorrecte:

1. llegeix camps legacy;
2. toca Moodle;
3. envia comunicacions;
4. actualitza la baixa de la inscripció;
5. decideix textos econòmics del correu segons `PAGAMENT`.

Això permet efectes externs abans d'haver resolt el contracte econòmic i fiscal.

### 2.3 Factura abans de cobrament

La condició legacy basada en `PAGAMENT > 0` no és suficient.

La regla canònica adoptada és:

> La presència d'una factura s'obté per relació SIF `fact_rels(SOURCE_TYPE=INSCRIPCIO, SOURCE_ID=idInsc)`. El cobrament es determina separadament per `payment_allocation` / ledger. Una factura no desapareix perquè el cobrament sigui zero.

### 2.4 Seguretat del modal

`ajax/alumnes/mostraModalDonarBaixa.php` no validava amb el mateix rigor que les mutacions:

- mètode;
- id numèric;
- same-origin;
- permís d'edició de la pantalla.

S'ha corregit.

---

## 3. Estat per UC

| UC / àrea | DOCUMENTAT | IMPLEMENTAT a la branca | VERIFICAT | PENDENT |
|---|---|---|---|---|
| UC-027 Donar de baixa | Sí | Sí: cas SIF, UI, frontera acadèmica, bloqueig legacy | Revisió estàtica + proves afegides; CI pendent | Validació integrada en entorn amb Moodle real |
| UC-072 Decisió econòmica de baixa | Sí | Sí: snapshot, decisió, estats, idempotència | Proves unitàries/integració afegides; CI pendent | Proves de concurrència en MySQL real |
| UC-006 Devolució/saldo/compensació | Sí | Reutilitzat i ampliat: reconciliació + `NON_RETURN_EXIT` | Cobertura nova afegida; CI pendent | Reconciliar excepcions històriques que no compleixin invariants SIF |
| UC-028 Devolució | Sí | Sí via `ManualRefundService` | Ja existent + integració nova pendent CI | Prova E2E amb devolució real |
| UC-029 Saldo | Sí | Sí via `CreditBalanceService` | Ja existent + integració nova pendent CI | Prova E2E de consum posterior |
| UC-005 Rectificativa | Sí | El flux de baixa valida la rectificativa existent i no la pot saltar | Validació de relació implementada | **No s'autogenera encara el payload rectificatiu des de la baixa** |
| UC-074 Classificar correcció fiscal | Sí | La baixa exigeix evidència UC-074 per declarar `NO_FISCAL_EFFECT` amb factura emesa | Fail-closed implementat | **Classificador genèric automàtic de baixa encara pendent** |
| UC-095 Estat acadèmic/deute | Sí | S'afegeix writer real a `academic_economic_state_event` | Codi implementat; CI pendent | Prova amb cas de deute/accés real |
| UC-124 Reconciliació accés/baixa | Sí | Baixa acadèmica i Moodle separats i posteriors al tancament econòmic/fiscal | Guard d'ordre implementat | E2E contra Moodle nou/antic |
| Comunicacions | Parcial | Outbox idempotent posterior a estat acadèmic | Infra outbox existent | Plantilla SMTP `ENROLLMENT_CANCELLATION_RESULT/v1` i receptors interns/tutors pendents de connectar/validar |

**Regla d'estat:** no es marcarà “VERIFICAT” un camí que només existeixi al codi; cal que passi la bateria corresponent o una prova controlada de l'entorn extern.

---

## 4. Nou model de cas de baixa

### 4.1 Persistència

Nova taula:

`enrollment_cancellation_case`

Camps rellevants:

- `UUID_CASE`;
- `REQUEST_ID` únic;
- `CORRELATION_ID`;
- `ENROLLMENT_ID`;
- actor i rols;
- hash/payload de petició;
- hash/snapshot canònic;
- hash/decisió;
- resultat;
- motiu de revisió;
- timestamps.

Estats:

```text
ADMIN_REGISTERED
DECISION_REQUIRED
REVIEW_REQUIRED
ECONOMIC_FISCAL_APPLIED
ACADEMIC_APPLIED
COMMUNICATION_QUEUED
COMPLETED
```

### 4.2 Idempotència

El `REQUEST_ID` no es pot reutilitzar amb:

- una altra inscripció;
- un altre actor;
- un altre motiu;
- un altre payload.

Les operacions derivades tenen claus estables:

```text
CANCEL|<request>|REFUND
CANCEL|<request>|CREDIT
CANCEL|<request>|COMPENSATE
CANCEL|<request>|NON_RETURN
NOTIFY|ENROLLMENT_CANCELLATION|<request>
```

---

## 5. Snapshot econòmic canònic

`EnrollmentCancellationPreviewService` no rep imports econòmics del navegador.

Consulta:

1. factures per `fact_rels` de la inscripció;
2. cobraments assignats a cada factura;
3. rectificatives vinculades;
4. ledger `enrollment_fund_movement`;
5. com a mecanisme de reconciliació històrica, assignacions SIF confirmades quan encara no existeix projecció al ledger.

Retorna, entre d'altres:

- nombre de factures;
- UUID/número visible;
- total;
- estat de cobrament;
- estat AEAT;
- cobrat net real;
- rectificatives;
- fons disponibles;
- font dels fons;
- `invoice_before_payment_detected`;
- estat fiscal preliminar.

### 5.1 Invariant crítica

```text
invoice_count > 0 && available_funds = 0
```

**no** significa “cap efecte”.

Significa:

- no es pot inventar una devolució ni un saldo;
- però la factura continua subjecta a decisió fiscal.

Aquesta regla està codificada i provada específicament.

---

## 6. Decisió econòmica

Accions admeses:

- `RETURN`;
- `CREDIT`;
- `COMPENSATE`;
- `PARTIAL`;
- `NO_RETURN`;
- `PENDING`.

### 6.1 Sense fons cobrats

Si `available_funds = 0`:

- només `NO_RETURN` o `PENDING`;
- no es permet `RETURN`;
- no es permet `CREDIT`;
- la decisió fiscal continua sent independent.

### 6.2 Parcial

`PARTIAL` obliga que:

```text
retorn + saldo + compensació + no_retorn = fons_disponibles
```

i hi hagi almenys dos destins.

### 6.3 No retorn

S'ha introduït `NON_RETURN_EXIT` al ledger.

Això és necessari perquè una decisió de no retorn:

- no generi un `REFUND`;
- no generi `credit_balance`;
- no simuli un cobrament;
- però consumeixi els fons de la inscripció i en deixi traça.

---

## 7. Reconciliació del ledger

S'ha detectat una incompatibilitat possible entre dades SIF històriques:

- `payment_allocation` pot existir;
- però `enrollment_fund_movement` pot no estar encara projectat.

Abans d'una sortida econòmica, `EnrollmentCancellationFundReconciliationService` pot reconstruir idempotentment el ledger des de moviments SIF confirmats:

- `CHARGE` → `EXTERNAL_ALLOCATION`;
- `COMPENSATION` → `COMPENSATION_ALLOCATION`;
- `REFUND` → `REFUND_EXIT`.

Després compara el disponible reconstruït amb el snapshot congelat. Si canvia, el flux falla amb conflicte i no continua.

---

## 8. Fiscalitat

### 8.1 Sense factura

`NO_FISCAL_EFFECT` és admissible.

### 8.2 Amb una factura emesa

No es permet declarar `NO_FISCAL_EFFECT` només perquè no hi hagi cobrament.

Cal una de les dues evidències:

1. **UC-074**: `classification_event_uuid` aprovat i corresponent exactament a la factura; o
2. **UC-005**: UUID d'una factura rectificativa realment vinculada a l'original.

### 8.3 Múltiples factures

La branca no intenta endevinar com repartir l'efecte entre diverses factures.

Passa a revisió/conflicte explícit.

### 8.4 Pendent real

Encara falta el pont automàtic:

```text
BAIXA
  → construir fets UC-074
  → classificar
  → si RECTIFICAR:
       construir payload UC-005
       → executar rectificativa
  → reprendre baixa
```

Fins que aquest pont sigui implementat, la baixa queda **fail-closed** en `REVIEW_REQUIRED` i no toca Moodle.

Això és preferible a crear una rectificativa fiscal sense classificació ni payload acreditat.

---

## 9. Fase acadèmica i Moodle

S'ha creat una frontera explícita:

`Intranet::aplicaBaixaAcademicaSif()`

Responsabilitats:

- marcar la baixa administrativa a la BD legacy;
- revocar Moodle nou/antic quan pertoqui;
- retornar el resultat acadèmic;
- resoldre el hash del destinatari.

No fa:

- devolucions;
- saldos;
- factures;
- rectificatives;
- decisió fiscal;
- correus SMTP directes.

L'endpoint `confirmacioBaixaSif_DonarBaixa.php` consulta primer el SIF i només executa aquesta fase quan el cas és `ECONOMIC_FISCAL_APPLIED`.

---

## 10. UC-095 i auditoria acadèmica

S'ha implementat `AcademicEconomicStateEventRepository`.

En finalitzar la baixa registra:

- inscripció;
- acció `CANCELLATION_APPLIED`;
- estat acadèmic anterior/posterior;
- estat d'accés anterior/posterior;
- snapshot econòmic;
- hash del snapshot;
- regla;
- actor;
- correlation ID;
- motiu.

Això elimina la dependència d'inferir a posteriori què va passar només mirant l'estat actual.

---

## 11. Comunicacions

El correu deixa de formar part del mètode que baixa Moodle.

Ordre nou:

```text
ECONOMIC_FISCAL_APPLIED
    ↓
ACADEMIC_APPLIED
    ↓
notification_outbox
    ↓
COMMUNICATION_QUEUED
    ↓
COMPLETED
```

S'introdueix:

- template code: `ENROLLMENT_CANCELLATION_RESULT`;
- version: `v1`;
- idempotency key estable;
- payload derivat de la decisió final;
- recipient hash.

### Pendent de producció

Abans d'activar enviament real cal:

- registrar/renderitzar la plantilla `v1`;
- resoldre el destinatari a partir del hash segons el worker de correu;
- decidir i migrar els avisos interns/tutors que el legacy enviava directament;
- provar `PENDING → SENDING → SENT/FAILED`.

---

## 12. Interfície

Nova feature flag:

`SIF_ENROLLMENT_CANCELLATION_UI_ENABLED=1`

Quan està activa:

- es carrega `alumnes-baixa-sif.js`;
- el click de `.confirma-baixa` és capturat abans del handler legacy;
- no existeix fallback automàtic al POST antic;
- els imports legacy es deixen de mostrar com a font de decisió;
- es mostren factures SIF i estat;
- es mostra alerta específica de factura abans de cobrament;
- es mostra el saldo/fons canònic;
- es tria decisió econòmica;
- es tria estat/evidència fiscal;
- si el cas queda pendent, la baixa acadèmica no s'executa.

El POST legacy genèric queda bloquejat amb `409` quan la feature està activa.

El flux especial USOC conserva el seu guard/camí específic.

---

## 13. Permisos i seguretat

S'ha aplicat:

- API interna signada SIF;
- rols separats `preview_roles` / `manage_roles`;
- CSRF al proxy d'intranet;
- same-origin;
- autorització de la pantalla;
- validació estricta d'identificadors;
- validació actor/cas;
- no confiança en imports del navegador;
- bloqueig del bypass legacy.

Variables:

```text
SIF_INTERNAL_ENROLLMENT_CANCELLATION_SIGNED_PATH
SIF_ENROLLMENT_CANCELLATION_API_URL
SIF_ENROLLMENT_CANCELLATION_PREVIEW_ROLES
SIF_ENROLLMENT_CANCELLATION_MANAGE_ROLES
SIF_ENROLLMENT_CANCELLATION_UI_ENABLED
```

---

## 14. Diagrama de seqüència final

```mermaid
sequenceDiagram
    actor O as Operador intranet
    participant UI as Modal baixa SIF
    participant P as Proxy intranet
    participant S as Cancellation API
    participant I as InvoiceReadRepository
    participant L as Enrollment fund ledger
    participant F as UC-074 / UC-005
    participant E as UC-006
    participant A as Estat acadèmic / Moodle
    participant N as Notification outbox

    O->>UI: Obre baixa
    UI->>P: preview(idInsc)
    P->>S: POST signat preview
    S->>S: registrar cas ADMIN_REGISTERED
    S->>I: factures per fact_rels
    S->>I: payment_allocation + rectificatives
    S->>L: disponible canònic
    S-->>UI: snapshot + decisions possibles

    O->>UI: confirma decisió
    UI->>P: execute(decision)
    P->>S: POST signat execute

    alt factura emesa
        S->>F: verificar evidència UC-074 / UC-005
        alt pendent
            S-->>UI: REVIEW_REQUIRED
        else resolta
            S->>E: refund / credit / transfer / non-return
            S-->>UI: ECONOMIC_FISCAL_APPLIED
        end
    else sense factura
        S->>E: moviment econòmic si correspon
        S-->>UI: ECONOMIC_FISCAL_APPLIED
    end

    UI->>P: finalitza fase acadèmica
    P->>S: status
    S-->>P: ECONOMIC_FISCAL_APPLIED
    P->>A: marcar baixa + revocar Moodle
    P->>S: finalize(resultat acadèmic)
    S->>S: UC-095 event
    S->>N: enqueue comunicació
    S-->>UI: COMPLETED
```

---

## 15. Diagrama d'activitat final

```mermaid
flowchart TD
    A[Registrar cas administratiu] --> B[Construir snapshot SIF]
    B --> C{Hi ha factura emesa?}
    C -->|No| D[Classificació fiscal: no factura]
    C -->|Sí| E{UC-74 / UC-05 resolt?}
    E -->|No| R[REVIEW_REQUIRED]
    E -->|Sí| F[Impacte fiscal resolt]
    D --> G{Hi ha fons disponibles?}
    F --> G
    G -->|No| H[No inventar retorn ni saldo]
    G -->|Sí| I{Decisió econòmica}
    I --> J[Retorn]
    I --> K[Saldo]
    I --> L[Compensació]
    I --> M[No retorn]
    I --> N[Parcial]
    J --> O[Ledger resolt]
    K --> O
    L --> O
    M --> O
    N --> O
    H --> O
    O --> P[ECONOMIC_FISCAL_APPLIED]
    P --> Q[Baixa legacy + Moodle]
    Q --> S[UC-095]
    S --> T[Outbox]
    T --> U[COMPLETED]
```

---

## 16. Proves incorporades

### Unitari

`EnrollmentCancellationDecisionValidatorTest`

Cobreix:

- factura emesa + cobrament zero continua exigint revisió fiscal;
- no es pot crear retorn/saldo sense fons;
- no es pot ignorar una factura perquè `PAGAMENT=0`;
- parcial ha de quadrar;
- compensació no pot apuntar a la mateixa inscripció;
- sense factura i sense fons es pot resoldre sense mutació fiscal.

### Integració

`EnrollmentCancellationPreviewServiceTest`

Cobreix:

- factura emesa sense cap pagament;
- `invoice_count=1`;
- `net_paid_allocated=0.00`;
- `available_funds=0.00`;
- `invoice_before_payment_detected=true`;
- revisió fiscal obligatòria;
- registre del cas administratiu abans de la decisió;
- reús idempotent del snapshot d'una mateixa request.

### Encara pendents

Cal afegir/confirmar a CI i entorns:

- RETURN complet;
- CREDIT complet;
- COMPENSATE complet;
- PARTIAL complet;
- NON_RETURN complet;
- múltiples factures;
- factura abans de cobrament + UC-005;
- UC-074 sense efecte fiscal;
- reintents després de timeout;
- concurrència;
- error Moodle després d'efecte econòmic;
- delivery SMTP;
- Moodle nou i antic.

---

## 17. Fitxers principals de la implementació

### SIF

- `sif/database/migrations/2026_10_04_000035_add_enrollment_cancellation_case.sql`
- `sif/database/migrations/2026_10_04_000036_extend_enrollment_fund_non_return.sql`
- `sif/src/Repository/EnrollmentCancellationCaseRepository.php`
- `sif/src/Repository/AcademicEconomicStateEventRepository.php`
- `sif/src/Repository/EnrollmentFundMovementRepository.php`
- `sif/src/Service/EnrollmentCancellationDecisionValidator.php`
- `sif/src/Service/EnrollmentCancellationPreviewService.php`
- `sif/src/Service/EnrollmentCancellationFundReconciliationService.php`
- `sif/src/Service/EnrollmentCancellationExecutionService.php`
- `sif/src/Service/EnrollmentCancellationFinalizeService.php`
- `sif/public/api/enrollment-cancellations/manage.php`
- `sif/config/sif.php`

### Intranet

- `codi-drive/intranet-actual/SifInternalApiClient.php`
- `codi-drive/intranet-actual/ajax/alumnes/sifBaixa.php`
- `codi-drive/intranet-actual/ajax/alumnes/confirmacioBaixaSif_DonarBaixa.php`
- `codi-drive/intranet-actual/ajax/alumnes/confirmacioBaixa_DonarBaixa.php`
- `codi-drive/intranet-actual/ajax/alumnes/mostraModalDonarBaixa.php`
- `codi-drive/intranet-actual/js/alumnes-baixa-sif.js`
- `codi-drive/intranet-actual/alumnes-mostrar-alumne.php`
- `codi-drive/intranet-actual/Intranet.php`

---

## 18. Criteri de tancament

No considerar UC-027/072 totalment tancats fins que siguin certes totes aquestes afirmacions:

- [x] la baixa té cas SIF propi;
- [x] `PAGAMENT=0` no amaga una factura emesa;
- [x] el navegador no decideix imports canònics;
- [x] retorn/saldo/compensació/no-retorn tenen moviment explícit;
- [x] la baixa acadèmica no precedeix la resolució econòmica/fiscal;
- [x] Moodle és una fase posterior;
- [x] el correu directe legacy no forma part del nou orquestrador;
- [x] el bypass legacy queda bloquejat amb la feature activa;
- [x] hi ha idempotència de cas i de moviments;
- [x] hi ha escriptura UC-095;
- [ ] classificació UC-074 automàtica a partir dels fets de baixa;
- [ ] construcció/executació automàtica del payload UC-005 quan la classificació ho exigeix;
- [ ] plantilla SMTP final de baixa i receptors interns/tutors;
- [ ] E2E MySQL + intranet + Moodle;
- [ ] CI complet en verd després d'obrir la PR.

