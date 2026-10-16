# UC-015 · UML i mapes per pàgina / acció · ACTUAL desenvolupat / FINAL objectiu

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-015.** El pack conserva múltiples inscripcions i un rebut compartit; no equival a multiplicar el cobrament bancari per les línies. Les invitacions i el cutover WEB tenen dependències obertes.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

> **Nota d'integració 10/10/2026:** document recuperat de la PR #392. L'estat i els SHA de codi descriuen el tall de revisió indicat, no una revalidació del desplegament ni dels canvis funcionals posteriors a `main`. No s'han executat proves MySQL/Redsys.\n\n> **Addenda 10/10/2026:** el worker dirigit de D8–D9 es troba ara a la [PR #340 UC-003](https://github.com/orgmeriemprismacat-del/verifactu/pull/340) (Draft), mentre que el guard i el verificador PACK específics són a la [PR #413 UC-015](https://github.com/orgmeriemprismacat-del/verifactu/pull/413) (Draft). En D8, `RedsysPackWorkerAcceptanceGate::supportsTargetedWorker` i `workerChecks` són implementació **candidata #413**, no part de `main`. D9 segueix **FINAL no verificat** fins E2E real.


**Tall:** `main@a3f576f8cd0b55eb55b566a14543aaab14440860`. **ATENCIÓ:** en aquest document «ACTUAL» significa únicament **codi DESENVOLUPAT existent a main**, perquè **ACTUAL PRODUCCIÓ = NO VERIFICAT**. «FINAL» és objectiu, **no implementació acreditada**. Els diagrames són representacions estàtiques contrastades amb rutes i signatures; **no compilats/renderitzats**, ni executats E2E.

Fonts principals i blobs: alta `codi-drive/web-actual/ajax/enviarInscripcioPack.php@2984d114`; JS `mostrarInscripcioPack.min.js@59a89f7c`; gate `PackPaymentGate.php@00487684`; checkout web `pagina_efectuar_pagament_grup_automatic.php@dc9f6b99`; stager `PackPaymentCommercialStager.php@48f0f6d4`; intent `RedsysPackPaymentIntentService.php@3e39bbca`; worker `RedsysCallbackWorker.php@122f305e`; verificador `verify-redsys-pack-preproduction.php@0aa2de80`. Els SHA complets i línies són a [auditoria](00-auditoria-represa-2026-10-09.md).

## D1 · Casos d'ús / actors (desenvolupat i dependències)

```mermaid
flowchart LR
    Alumne[Alumne / comprador] --> Consultar([PK-A01 Consultar pack])
    Alumne --> Alta([PK-A02/A03 Registrar PACK])
    Alta --> ConfirmarAlta([PK-A04b Confirmació alta])
    Alumne --> ObreLink([PK-A04c/A05 Obrir pagament])
    Alumne --> Checkout([PK-A06 Iniciar checkout])
    Redsys[Redsys] --> Callback([PK-A07 Notificar pagament])
    Callback --> Worker([PK-A08 Processar cobrament])
    Worker --> Fiscal([Facturar i imputar per inscripció])
    Fiscal --> Outbox([PK-A09 Notificar / sincronitzar])
    Operador[Gestor autoritzat] --> Conciliar([PK-A10 Conciliar excepcions])
    Worker -. incidencia .-> Conciliar
```

**Contrast:** actors separats; l'usuari anònim no és l'actor intern SIF autenticat. El «pagament excepcional fraccionat» de la gestió NO és un alta ecommerce pública.

## D2 · Classes ACTUAL desenvolupat (main)

```mermaid
classDiagram
    class EnrollmentPackEndpoint {
      +uc015PackRequestPayload(request)
      +uc015PackRequestHash(request)
      +uc015PackConfirmationHash(id,key)
    }
    class PackPaymentGate {
      +assertCanPrepare(db,post)
      +authorizeRows(rows,post,idpag)
      -metadata(observations)
      -normalizeDocument(value)
    }
    class SifPaymentIntentClient {
      +create(payload)
    }
    class RedsysPackPaymentIntentService {
      +create(db,input)
      -existingIntentResult(...)
    }
    class PackPaymentCommercialStager {
      +stage(db,snapshot,idpag,amount,actor)
      +attachIntent(db,operation,intent)
      -orderedItems(items)
      -assertBillingMatchesInscription(party,inscription)
    }
    class RedsysCallbackWorker {
      +runOne(db,workerId,now)
    }
    class CommercialOperationRepository
    class CommercialOperationPartyRepository
    class CommercialOperationLineRepository
    class RedsysPaymentIntentRepository
    EnrollmentPackEndpoint ..> PackPaymentGate : IDPAG and snapshot in DB
    PackPaymentGate ..> SifPaymentIntentClient : checkout
    SifPaymentIntentClient ..> RedsysPackPaymentIntentService : SIF HMAC boundary
    RedsysPackPaymentIntentService --> PackPaymentCommercialStager
    PackPaymentCommercialStager --> CommercialOperationRepository
    PackPaymentCommercialStager --> CommercialOperationPartyRepository
    PackPaymentCommercialStager --> CommercialOperationLineRepository
    RedsysPackPaymentIntentService --> RedsysPaymentIntentRepository
```

**Precisió:** `EnrollmentPackEndpoint` és **etiqueta del fitxer procedural** `ajax/enviarInscripcioPack.php`, no classe PHP real. `SifPaymentIntentClient::create` és el mètode cridat al checkout (ll. 77); l'execució de la crida de xarxa no s'ha verificat. No s'atribueix `runOneForDsOrder` al worker actual.

## D3 · Seqüència ACTUAL desenvolupat · formulari, POST, transacció i replay (PK-A02–A04)

```mermaid
sequenceDiagram
    actor Alumne
    participant JS as mostrarInscripcioPack.min.js
    participant Endpoint as ajax/enviarInscripcioPack.php
    participant Auth as PublicWebMutationAuthorization
    participant DB as MySQL legacy inscripcions
    Alumne->>JS: Omplir dades i enviar
    JS->>JS: obtenirRequestIdPack UUID v4
    JS->>Endpoint: POST camps i requestId
    Endpoint->>Auth: assertSameOriginAjax()
    alt mètode/origen/UUID invàlid
      Auth-->>Endpoint: ERROR
      Endpoint-->>JS: 405 / 403 / 422
    else origen i UUID vàlids
      Endpoint->>DB: bloqueig petició i consulta RID/RH1
      alt replay equivalent
        DB-->>Endpoint: IDPAG existent i snapshot coherent
        Endpoint-->>JS: IDPAG/confirmació reutilitzable
      else clau amb dades diferents
        Endpoint-->>JS: conflicte
      else nou
        Endpoint->>DB: Validar pack, edicions i preus
        Endpoint->>DB: Reservar IDPAG
        Endpoint->>DB: BEGIN i INSERT N inscripcions + PACK_ORDINAL
        alt falta línia o total inconsistent
          Endpoint->>DB: ROLLBACK / alliberar bloquejos
          Endpoint-->>JS: ERROR
        else totes correctes
          Endpoint->>DB: COMMIT / alliberar bloquejos
          Endpoint-->>JS: token confirmació
        end
      end
    end
```

**Referències:** alta `54–80`, `115–192`, `687–760`. El diagrama resumeix l'ordenació observable al fitxer; prova real de bloquejos MySQL pendent.

## D4 · Seqüència ACTUAL desenvolupat · confirmació i enllaç persistent (PK-A04b/A04c/A05)

```mermaid
sequenceDiagram
    actor Alumne
    participant Alta as Alta PACK main
    participant Token as PackConfirmationToken v2
    participant Mail as Email PACK N
    participant URL as /pagaments/
    participant AJAX as mostrar_pagina_pagament_grup_automatic.php
    Alta->>Token: Emetre token de confirmació
    Alta->>Mail: Preparar comunicació
    Mail-->>Alumne: Enllaç si entrega SMTP exitosa (NO VERIFICAT)
    Alumne->>URL: Obrir enllaç persistent antic
    URL->>AJAX: Consultar pagament
    AJAX-->>Alumne: Mostrar resum i continuar checkout
    Note over URL,AJAX: gp2 fragment POST cookie encara NO integrat a main
```

**Referències:** #171 va incorporar confirmació v2; #264 només primitives gp2; #271 és una integració navegador DRAFT. El flux exacte d'enllaços **desplegats** és desconegut.

## D5 · Seqüència ACTUAL desenvolupat · checkout → SIF → Redsys / callback (PK-A06–A09)

```mermaid
sequenceDiagram
    actor Alumne
    participant Checkout as pagina_efectuar_pagament_grup_automatic.php
    participant Gate as PackPaymentGate
    participant DB as MySQL legacy
    participant Client as SifPaymentIntentClient
    participant SIF as RedsysPackPaymentIntentService
    participant Stage as PackPaymentCommercialStager
    participant Redsys
    participant Queue as redsys_callback_queue
    participant Worker as RedsysCallbackWorker.runOne
    Alumne->>Checkout: POST idPag i DNI
    Checkout->>Gate: assertCanPrepare(db,post)
    Gate->>DB: SELECT inscripcions P per IDPAG
    Gate-->>Checkout: billing + items + totals canònics
    Checkout->>Client: create PACK / amount / snapshot
    Client->>SIF: petició SIF autenticada
    SIF->>Stage: stage + attachIntent
    SIF-->>Checkout: intent + DS_ORDER + metadades
    Checkout->>Checkout: Validar contracte complet
    alt contracte incorrecte
      Checkout-->>Alumne: Error sense Redsys
    else vàlid
      Checkout->>Redsys: Signar/enviar paràmetres Redsys
      Redsys-->>Queue: callback i persistència posterior
      Worker->>Queue: claimNext
      Queue-->>Worker: job
      Worker->>Worker: processar factura/payment/ledger/outbox
    end
```

**Nota:** la línia Redsys→Queue representa la frontera i el resultat previst per la implementació SIF, no una prova real de callback. `RedsysCallbackWorker::runOne` sí existeix a main (`21`); worker destinatari per ordre no.

## D6 · Activitats ACTUAL desenvolupat · validacions/alta de cada component PACK (PK-A03/A04)

```mermaid
flowchart TD
    A([POST alta PACK]) --> B{Mètode i origen vàlids?}
    B -- No --> E403([405/403])
    B -- Sí --> C{UUID v4 i hash?}
    C -- No --> E422([422])
    C -- Sí --> D{RID existent?}
    D -- Sí coherent --> R([Retornar resultat reutilitzat])
    D -- Sí diferent --> E409([Conflicte])
    D -- No --> E{Pack i tots els components disponibles?}
    E -- No --> X([Rebutjar])
    E -- Sí --> F[Reservar IDPAG i snapshot de preus]
    F --> G[BEGIN]
    G --> H[Per cada component inserir amb ordinal i imports]
    H --> I{N línies i suma exacta?}
    I -- No --> J[ROLLBACK i alliberar locks]
    I -- Sí --> K[COMMIT i alliberar locks]
    J --> X
    K --> L([Emetre confirmació alta])
```

## D7 · Activitats ACTUAL desenvolupat · pantalla persistent i checkout (PK-A04c–A06)

```mermaid
flowchart TD
    A([Obrir /pagaments/]) --> B[Consulta dades de pagament]
    B --> C{Titular aporta IDPAG i DNI?}
    C -- No --> X([No continuar])
    C -- Sí --> D[PackPaymentGate carrega files legacy]
    D --> E{N >= 2, ordinal, totals, DNI i sense parcial?}
    E -- No --> X
    E -- Sí --> F[Crear intenció SIF PACK]
    F --> G{DS_ORDER i contracte íntegres?}
    G -- No --> X
    G -- Sí --> H([Presentar formulari Redsys])
    Note1[ACTUAL main: no POST fragment gp2 ni cookie segura integrada]
    A -.-> Note1
```

## D8 · Classes FINAL objectiu: tokens i frontera d'acceptació

```mermaid
classDiagram
    class GroupedPaymentAccessToken {
      +encode(idPag,key,expiresAt)
      +decode(token,key)
    }
    class GroupedPaymentTokenPolicy {
      +cutoverEnabled()
      +expiryFromEnvironment()
    }
    class GroupedPaymentLegacyCompatibility {
      +isTokenAllowed(token)
    }
    class BrowserTokenExchangeAuthorization
    class RedsysPackWorkerAcceptanceGate {
      +supportsTargetedWorker(scriptPath)
      +validDsOrder(dsOrder)
      +workerChecks(worker,dsOrder,exitCode)
    }
    class RedsysCallbackQueueRepository {
      +claimByDsOrder(db,dsOrder,workerId,now)
      +recoverStaleLockByDsOrder(db,dsOrder,now)
    }
    class RedsysCallbackWorker {
      +runOne(db,workerId,now)
      +runOneForDsOrder(db,dsOrder,workerId,now)
    }
    class PackPaymentGate {
      +assertCanPrepare(db,post)
    }
    GroupedPaymentTokenPolicy ..> GroupedPaymentAccessToken : TTL validat
    GroupedPaymentLegacyCompatibility ..> GroupedPaymentAccessToken : conversió temporal autoritzada
    BrowserTokenExchangeAuthorization ..> GroupedPaymentAccessToken : autenticació fragment
    RedsysCallbackWorker --> RedsysCallbackQueueRepository
    RedsysPackWorkerAcceptanceGate ..> RedsysCallbackWorker : exigeix ruta dirigida #340
    PackPaymentGate ..> GroupedPaymentAccessToken : validar accés abans de checkout
```

**Estat real dels candidats:** classes token/policy ja tenen base a main (#264), però **produtores/consumidors** del navegador #271 no; `runOneForDsOrder` i claim del worker **només** al candidat #216. El vincle `PackPaymentGate ↔ token` és una relació funcional objectiu **no necessàriament una crida directa**.

## D9 · Seqüència FINAL objectiu · acceptació per DS_ORDER del worker productiu

```mermaid
sequenceDiagram
    participant QA as Verificador preproducció
    participant Pre as preflight PACK / callback queue
    participant Preview as preview-redsys-pack
    participant Runner as process-redsys-callback-queue --ds-order
    participant Worker as RedsysCallbackWorker.runOneForDsOrder
    participant Queue as RedsysCallbackQueueRepository
    participant SIF as RedsysJobProcessor
    participant Evidence as verify-redsys-pack-evidence
    QA->>Pre: Comprovar entorn i esquemes
    QA->>Preview: Previsualitzar DS_ORDER i total
    alt preflight/preview falla
      QA-->>QA: STOP sense mutació
    else tot concorda
      QA->>Runner: --limit=1 --ds-order
      Runner->>Worker: runOneForDsOrder
      Worker->>Queue: recoverStaleLockByDsOrder + claimByDsOrder
      Queue-->>Worker: exclusivament el job demanat
      Worker->>SIF: processar callback real
      SIF-->>Worker: factura/payment/ledger/outbox
      Worker-->>Runner: processed 1
      QA->>Evidence: verificar efectes persistents
      Evidence-->>QA: resultat + incidències + correlació
    end
```

**Contrast:** disseny extret de `#216`, verificador candidat blob `d5651a91a4664281c614ff327770c9bce61cae55` línies 144–175; al main actual el verificador `--execute` usa `process-redsys-pack.php`, no aquest worker. **No executar sense preflight i MySQL de proves aïllat.**

## D10 · Activitats FINAL objectiu · cutover gp2 + protecció enllaços antics

```mermaid
flowchart TD
    A([Productor alta PACK / GRUP]) --> B{Cutover habilitat i TTL vàlid?}
    B -- No --> X([Fallar tancat / no enviar token nou])
    B -- Sí --> C[Emetre gp2 idpag iat exp amb HMAC]
    C --> D([Enviar URL /pagaments/#gp2])
    D --> E[JS llegeix fragment]
    E --> F[POST token al mateix origen]
    F --> G{MAC abans decrypt i exp vigent?}
    G -- No --> H([Rebutjar i demanar nou enllaç])
    G -- Sí --> I[Cookie Secure HttpOnly SameSite Strict]
    I --> J[303 URL neta]
    J --> K[AJAX pagament sense token a referrer/analytics]
    L([Enllaç legacy antic]) --> M{Allowlist temporal i caducitat explícita?}
    M -- No --> H
    M -- Sí --> N[Intercanvi excepcional i audit]
    N --> I
```

**A validar abans de merge:** quins enllaços antics existeixen, durada d'accés de negoci (300–2592000 segons política candidata), fallback de només allowlist, rotació de secret, reemissió, navegadors amb JS desactivat, referrer, analytics i no degradar UX en cutover. La cookie no prova per si mateixa caducitat del bearer.

## D11 · Màquina d'estats econòmica objectiu

```mermaid
stateDiagram-v2
    [*] --> ENROLLMENT_PENDING
    ENROLLMENT_PENDING --> ENROLLMENT_COMMITTED: N inscripcions + ordinal / COMMIT
    ENROLLMENT_PENDING --> REJECTED: error / ROLLBACK
    ENROLLMENT_COMMITTED --> INTENT_PENDING: crear/reutilitzar intent PACK
    INTENT_PENDING --> CALLBACK_QUEUED: callback Redsys persistit
    INTENT_PENDING --> REJECTED: resposta/contracte invàlid
    CALLBACK_QUEUED --> PROCESSING: claim lock
    PROCESSING --> PROCESSED: factura+payment+ledger+outbox
    PROCESSING --> RETRY: fallada recuperable
    RETRY --> PROCESSING: retry admissible
    PROCESSING --> INCIDENT: fallada funcional o límit intents
    PROCESSED --> PROCESSED: callback duplicat / cap duplicació
```

**Model conceptual:** els noms no són necessàriament els valors literals dels camps de les taules. Verificar transicions reals a `RedsysCallbackQueueRepository`, `RedsysCallbackWorker`, servei processador i migracions abans de certificar-lo.

## D12 · Components i dependències

```mermaid
flowchart LR
    Web[Web formulari / checkout] --> Legacy[(MySQL legacy: inscripcions, info_pack, curs, params)]
    Web --> SIFAPI[SIF API / redsys intents]
    SIFAPI --> Staging[SIF commercial staging]
    SIFAPI --> Intent[SIF Redsys intent]
    Redsys[Redsys] --> Callback[SIF callback verificat]
    Callback --> Queue[(SIF callback queue)]
    Queue --> Worker[SIF worker]
    Worker --> Fiscal[(factura / payment / fiscal / ledger)]
    Worker --> Outbox[(outbox UC-058)]
    Worker --> Sync[Sincronització legacy]
    Sync --> Legacy
    Gestio[Intranet gestió excepcions] -. policies UC-006 .-> Fiscal
```

## Validació i límits del conjunt

- Contrastat estàticament: noms de mètodes `PackPaymentGate::assertCanPrepare` / `authorizeRows`, `RedsysPackPaymentIntentService::create` / `existingIntentResult`, `PackPaymentCommercialStager::stage` / `attachIntent`, `RedsysCallbackWorker::runOne`; ruta real de l'alta i estructura checkout.
- **No afirmar** que existeixin a main: `RedsysCallbackWorker::runOneForDsOrder`, `GroupedPayment` fragment→cookie en productores/consumidor; provenen de drafts.
- NO VERIFICAT: reproducció visual i sintaxi Mermaid, flux navegador i SMTP, SQL contra base real, estat desplegat, E2E de Redsys/AEAT.
- No reproduir contingut de `documentacio-pendent-validacio`, no moure `sif/` i no fusionar drafts històrics en bloc.