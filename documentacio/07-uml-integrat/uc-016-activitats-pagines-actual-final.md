# UC-016 · Activitats per pàgina — ACTUAL / FINAL

**Data de reconciliació:** 2026-10-07  
**Branca:** `fix/uc-016-sif-checkout-2026-10-07`  
**Abast:** cobrament i emissió inicial d'una factura de grup. UC-016A i UC-016B es mantenen com a subcasos separats.

Aquest document separa explícitament el comportament llegat observat abans d'aquesta branca, el flux FINAL implementat en aquesta branca i els bloquejos que encara impedeixen declarar tot el conjunt UC-016/16A/16B tancat.

## P01 · Pàgina de pagament de grup — `PagamentGrupAutomatic.php`

### ACTUAL llegat

La pàgina resol `IDPAG`, responsable, imports agregats i membres des de la BD llegada i construeix el formulari de pagament. El navegador rep camps hidden com `idPag`, `import`, `importPagat` i `importPagare`.

```mermaid
flowchart TD
    A[Entrar per URL de pagament de grup] --> B[Consultar inscripcions + respGrups]
    B --> C[Calcular total i pagat]
    C --> D{Pendent > 0?}
    D -- No --> E[Mostrar pagat]
    D -- Sí --> F[Mostrar targeta/transferència]
    F --> G[Enviar idPag i imports al pas Redsys]
```

### FINAL

La pàgina continua sent una vista de l'estat llegat, però els valors del navegador **no són autoritatius** per a l'obertura de Redsys. El pas següent ha de reconstruir de nou el grup des de BD.

**Estat:** ACTUAL llegat conservat; autoritat fiscal/econòmica traslladada al gate de P03.

## P02 · JS del pagament — `mostrarPagamentGrupAutomatic.min.js`

### ACTUAL / FINAL compatible

El JavaScript valida interacció de presentació i envia el formulari. No crea factures, no calcula numeració fiscal i no ha de decidir l'import final.

```mermaid
flowchart TD
    A[Usuari confirma] --> B[JS envia formulari]
    B --> C[Servidor revalida]
```

**Estat:** compatible. Qualsevol valor hidden és només una proposta que el servidor ha de contrastar.

## P03 · Preparació Redsys — `pagina_efectuar_pagament_grup_automatic.php`

### ACTUAL abans d'aquesta branca

PACK ja disposava de `PackPaymentGate` i intenció SIF, però GRUP anava directament a Redsys i configurava:

`DS_MERCHANT_MERCHANTURL = realitzaPagamentGrupAutomatic.php?...dades operatives...`

### FINAL implementat en aquesta branca

1. Detectar `TIPUS_INSC=G`.
2. Exigir que el conjunt sigui exclusivament GRUP.
3. `GroupPaymentGate::assertCanPrepare()` rellegeix responsable i participants des de BD.
4. Bloquejar grup buit, participants duplicats, imports incoherents i pagament parcial/històric.
5. Reconstruir el `ID_PREU`, preu base i tram `descomptes_grup` vigents a la finestra `DATA_INSC` del grup.
6. Exigir una única regla històrica i `A_PAGAR` igual al preu unitari del tram per tots els participants.
7. Congelar `IMPORT_BASE`, `DESC_IMPORT`, tram, dates i `rule_hash`.
8. Recalcular total, pagat i pendent en cèntims i comprovar `importPagare`.
9. Crear `redsys_payment_intent` amb `SOURCE_TYPE=GRUP`, `IDPAG`, `DS_ORDER`, import i snapshot.
8. Exigir `SIF_REDSYS_CALLBACK_URL` HTTPS, excepte localhost explícit de proves.
9. Configurar el callback de Redsys al SIF, no al callback fiscal llegat.

```mermaid
flowchart TD
    A[POST pagament grup] --> B[Rellegir TIPUS_INSC]
    B --> C[GroupPaymentGate]
    C --> D{Snapshot servidor vàlid?}
    D -- No --> X[409 / no obrir Redsys]
    D -- Sí --> E[Crear RedsysPaymentIntent GRUP]
    E --> F[Callback = SIF_REDSYS_CALLBACK_URL]
    F --> G[Construir formulari Redsys]
```

**Estat:** IMPLEMENTAT EN AQUESTA BRANCA.

## P04 · Confirmació navegador — `mostrarEfectuarPagamentGrupAutomatic.min.js`

La confirmació continua fent submit del formulari ja construït. En el flux FINAL el formulari deriva d'una intenció SIF prèvia i el client no pot canviar import, receptor o participants sense provocar conflicte posterior.

**Estat:** compatible amb FINAL.

## P05 · Callback de grup

### ACTUAL llegat conservat

`realitzaPagamentGrupAutomatic.php` continua al repositori i conté lògica antiga de:

- processar notificació Redsys;
- inserir a `factures`;
- actualitzar `inscripcions.PAGAMENT`;
- actualitzar `FACTURA_RELACIONADA`;
- distribuir seqüencialment l'import;
- enviar notificacions.

### FINAL de la nova ruta

El checkout GRUP d'aquesta branca **ja no configura aquest fitxer com a callback**. La notificació nova entra al callback SIF, que valida signatura, intenció, import, divisa i terminal i encua el job.

El fitxer llegat es conserva temporalment per compatibilitat amb operacions antigues en vol. No s'ha d'usar per noves intencions GRUP.

```mermaid
sequenceDiagram
    participant R as Redsys
    participant C as RedsysCallbackService
    participant I as redsys_payment_intent
    participant Q as redsys_callback_queue
    R->>C: callback signat
    C->>I: validar DS_ORDER/import/divisa/terminal
    C->>Q: enqueue si VALIDATED
```

**Estat:** ruta FINAL implementada; retirada física del callback llegat pendent de cutover i finestra de callbacks antics.

## P06 · Worker i emissió SIF

**Fitxers principals:**

- `sif/scripts/process-redsys-callback-queue.php`
- `RedsysCallbackDispatcher`
- `RedsysGroupInvoiceService`
- `LegacyGroupInvoicePayloadBuilder`
- `InvoiceService`

### FINAL implementat

1. El worker registra handler `GRUP`.
2. El handler consumeix el snapshot congelat de la intenció.
3. `LegacyGroupInvoicePayloadBuilder` crea una factura única amb N línies.
4. Cada línia queda relacionada amb `INSCRIPCIO`; la factura té relació `GRUP`.
5. `VISIBLE_ALUMNE=0` evita exposició per defecte, sense substituir l'autorització backend d'UC-007.
6. Es comprova `base - descompte = total`.
7. Es comprova `total factura = amount Redsys validat`.
8. `InvoiceService` crea/reutilitza factura i `payment_transaction CHARGE`.

**Estat:** IMPLEMENTAT EN AQUESTA BRANCA, pendent d'evidència de preproducció.

## P07 · Atribució monetària per participant

**Nou servei:** `GroupEnrollmentFundAllocationService`.

Després de l'emissió/reutilització de factura i cobrament:

1. exigeix `UUID_FACTURA` i `UUID_PAYMENT`;
2. bloqueja i comprova que el pagament és `CHARGE CONFIRMED`;
3. comprova que el total de factura coincideix amb el cobrament;
4. localitza exactament una línia fiscal per `ID_INSC`;
5. comprova que l'import de la línia coincideix amb l'import a atribuir;
6. crea/reutilitza un `EXTERNAL_ALLOCATION` per participant;
7. exigeix que la suma de les N atribucions sigui exactament l'import cobrat.

```mermaid
flowchart TD
    A[Factura + CHARGE confirmat] --> B[Validar suma snapshot]
    B --> C[Per cada ID_INSC localitzar factura_linia]
    C --> D[Crear/reutilitzar EXTERNAL_ALLOCATION]
    D --> E{Suma moviments = payment?}
    E -- No --> X[Conflicte / retry]
    E -- Sí --> F[Ledger reconciliat]
```

**Estat:** IMPLEMENTAT EN AQUESTA BRANCA.

## P08 · Sync al llegat després del SIF

`RedsysGroupInvoiceService` retorna `legacy_sync.mode=GROUP_FULL_PAYMENT`.

`RedsysLegacySyncingProcessor` només executa el sync després que el SIF hagi retornat una factura vàlida. Per cada relació `INSCRIPCIO`:

- `PAGAMENT = A_PAGAR`;
- conserva `DATA PAG` existent o posa la data del moviment;
- transforma `INSC CURS=M` a `1`;
- conserva el marcador/resum SIF de la sincronització genèrica.

**Estat:** IMPLEMENTAT EN AQUESTA BRANCA.

## P09 · Transferència/manual — `ManualGroupInvoiceService`

El servei manual ja emet una factura de grup amb cobrament inicial i valida que l'import manual coincideixi amb el total de factura.

No s'ha de confondre amb “factura abans de cobrar”: en aquest darrer cas no pot existir un `CHARGE` fictici.

**Estat:** implementat tècnicament amb tarifa històrica, N atribucions i `GROUP_FULL_PAYMENT`; integració operativa, permisos finals i evidència de preproducció pendents.

## P10 · UC-016A — afegir participant després d'emetre

Existeix disseny funcional/UML, però aquesta branca **no integra encara** els coordinadors de la PR #147.

Pendents mínims:

- preview servidor;
- política de repricing;
- classificació fiscal;
- gateway acadèmic productiu;
- saga idempotent;
- bloqueig de doble pagament individual;
- proves.

**Estat:** PENDENT.

## P11 · UC-016B — treure participant després d'emetre

Existeixen peces genèriques de rectificativa, refund, saldo i ledger, però aquesta branca **no integra encara** l'orquestrador UC-016B.

Pendents mínims:

- localitzar línia i fons atribuïts;
- decidir repricing;
- baixa acadèmica real;
- rectificativa;
- refund/saldo/no retornable;
- saga idempotent;
- proves.

**Estat:** PENDENT.

## Matriu resum

| Superfície | Abans | FINAL objectiu | Estat branca |
| --- | --- | --- | --- |
| P01 pàgina grup | valors llegat/browser | vista; servidor autoritatiu després | PARCIAL/COMPATIBLE |
| P02 JS | submit | submit sense autoritat fiscal | OK |
| P03 preparar Redsys | callback legacy | gate + intent GRUP + callback SIF | IMPLEMENTAT |
| P04 confirmació | formulari Redsys | formulari derivat d'intent | IMPLEMENTAT |
| P05 callback | factura legacy directa | callback SIF + cua | IMPLEMENTAT per noves operacions |
| P06 emissió | nucli SIF parcial | factura N línies + invariants | IMPLEMENTAT |
| P07 ledger | sense atribució UC-016 | N moviments per ID_INSC | IMPLEMENTAT |
| P08 sync legacy | no específic grup | post-SIF full payment | IMPLEMENTAT |
| P09 manual | servei existent parcial | tarifa històrica + ledger + sync complet | IMPLEMENTAT TÈCNICAMENT |
| P10 UC-016A | disseny | coordinador executable | PENDENT |
| P11 UC-016B | disseny | coordinador executable | PENDENT |

## Evidència automatitzada incorporada

- `GroupPaymentGateTest`
- nous casos GRUP a `RedsysPaymentIntentTest`
- invariant a `LegacyGroupInvoicePayloadBuilderTest`
- atribucions a `RedsysGroupInvoiceServiceTest`
- `RedsysGroupWorkerEndToEndTest` per replay/idempotència de factura, cobrament, ledger i sync legacy.

La CI de la PR #210 s'ha iniciat, però els jobs han acabat en `failure` sense arribar a exposar cap step ni log executable. Fins disposar d'un runner efectiu, aquestes proves consten com a **definides però no acreditades en CI**.

## Bloquejos de tancament total

1. Evidència de suite executada.
2. Prova en `sif_test`/preproducció del flux web → intent → callback → worker → factura → ledger → llegat.
3. Cutover/retirada controlada de `realitzaPagamentGrupAutomatic.php`.
4. Integrar i validar UC-016A.
5. Integrar i validar UC-016B.
6. Validar permisos finals de consulta de factura completa del responsable.
