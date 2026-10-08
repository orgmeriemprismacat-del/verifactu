# UC-015 · Seqüències ACTUAL / FINAL — Comprar pack

**Data d'auditoria:** 2026-09-29 · **Revalidació final:** 2026-10-04

## 1. ACTUAL — alta del pack al web

```mermaid
sequenceDiagram
autonumber
actor U as Alumne
participant JS as mostrarInscripcioPack.min.js
participant Price as obtenirPreusPack.php
participant Alta as enviarInscripcioPack.php
participant Auth as PublicWebMutationAuthorization
participant DB as BD legacy
participant Mail as Correu

U->>JS: Obre formulari pack
JS->>Price: GET idPack/idPreu
Price->>DB: consulta info_pack/packs/preu
Price-->>JS: preu original | preu pack
JS-->>U: mostra preu
U->>JS: confirma formulari
JS->>JS: generar/reutilitzar REQUEST_ID UUID v4 a sessionStorage
JS->>Alta: POST dades + idPack + REQUEST_ID + X-Requested-With
Alta->>Auth: assertSameOriginAjax()
Auth->>Auth: WEB_ALLOWED_ORIGINS + Origin/Referer + XMLHttpRequest
alt origen/AJAX no autoritzat
 Auth-->>Alta: 403
 Alta-->>JS: Error petició no autoritzada
else frontera autoritzada
 Alta->>Alta: validar Sec-Fetch-Site
 Alta->>DB: GET_LOCK prisma_pack_req_<hash>
Alta->>DB: buscar RID + RH1 a inscripcions
alt mateix REQUEST_ID + mateix payload hash
 Alta-->>JS: token de confirmació v2 d'una inscripció existent
 Alta->>DB: RELEASE_LOCK request
else mateix REQUEST_ID + payload diferent/inconsistent
 Alta-->>JS: HTTP 409 sense mutació
else request nou
 Alta->>Alta: validar/normalitzar formulari
 Alta->>DB: carregar N components + regles dies-inscriu-cursos
 Alta->>Alta: exigir totes les edicions obertes
 Alta->>DB: rellegir preu pack i preus components
 Alta->>DB: GET_LOCK allocator IDPAG
 Alta->>Alta: reservar MAX(IDPAG)+1 sota lock
 Alta->>DB: BEGIN transaction
 loop cada component
  Alta->>DB: INSERT TIPUS_INSC=P + snapshot + RID/RH1
 end
 Alta->>DB: validar suma línies = preu PACK
 Alta->>DB: COMMIT transaction
 Alta->>Alta: marca enrollment committed
 Alta->>DB: RELEASE_LOCK allocator IDPAG
 Alta->>DB: RELEASE_LOCK request
 Alta-->>JS: token de confirmació v2
 Alta->>Mail: correus/auxiliars postcommit
 Note over Alta,Mail: una fallada auxiliar es loga i no converteix l'alta commitada en error
end
end
JS->>JS: netejar REQUEST_ID només en èxit determinista
JS-->>U: redirecció confirmació
```

### Riscos ACTUAL residuals

- les N inscripcions ja es persisteixen atòmicament; en excepció es fa rollback i el lock `IDPAG` s'allibera per `finally`;
- l'alta pública és POST-only i la frontera es resol abans del payload amb `PublicWebMutationAuthorization`: `WEB_ALLOWED_ORIGINS`, Origin/Referer i `X-Requested-With`, més `Sec-Fetch-Site` a l'endpoint; després s'aplica idempotència server-side `REQUEST_ID`+payload hash. Una alta nova exigeix totes les edicions obertes i un reintent equivalent reutilitza l'alta abans de rellegir disponibilitat/pack actual; rate limiting/anti-bot és hardening operatiu separat;
- l'allocator `IDPAG` continua sent legacy `MAX+1`, però queda serialitzat amb named lock i no és un bloqueig de tancament UC-015;
- `PACK_ORDINAL` queda determinat pel contracte comercial v1 `DATAI, ID_CURS`; qualsevol reordenació manual futura requerirà un canvi de model explícit i no reinterpretarà snapshots històrics;
- els callbacks fiscals legacy productius han estat eliminats físicament; només queda un harness de prova fail-closed i no autoritatiu.

## 1.1. Frontera de confirmació PACK — ACTUAL auditat / FINAL implementat

### ACTUAL observat abans de la correcció del 04/10

```mermaid
sequenceDiagram
autonumber
participant Alta as enviarInscripcioPack.php
participant JS as mostrarInscripcioPack.min.js
participant Page as pagina_confirmacio_grup_automatic.php
participant CJS as mostrarConfirmacioPagamentGrupAutomatic.min.js
participant Ajax as mostrar_pagina_confirmacio_pagament_grup_automatic.php
participant P as PagamentGrupAutomatic

Alta-->>JS: base64(IV + HMAC(ciphertext) + ciphertext)
JS->>Page: /packs/confirmacio/TOKEN
Page-->>CJS: càrrega JS + analytics
CJS->>Ajax: GET keyEncr sense URL encoding robust
Ajax->>Ajax: extreure REQUEST_URI amb substr màgic
Ajax->>Ajax: decrypt AES-CBC amb IV
Ajax->>Ajax: HMAC només ciphertext
alt HMAC coincideix
 Ajax->>P: construir amb ID_INSC desxifrat
 P-->>Ajax: pàgina de confirmació/pagament
else
 Ajax-->>CJS: error 1501
end
```

**Gap verificat SEC-015-01:** l'IV no estava autenticat i el decrypt precedia la verificació de MAC.

### FINAL implementat al PR #171

```mermaid
sequenceDiagram
autonumber
participant Alta as enviarInscripcioPack.php
participant Tok as PackConfirmationToken
participant JS as mostrarInscripcioPack.min.js
participant Page as /packs/confirmacio/
participant CJS as mostrarConfirmacioPagamentGrupAutomatic.min.js
participant Ajax as confirmacio PACK AJAX
participant P as PagamentGrupAutomatic

Alta->>Tok: encode(ID_INSC, key)
Tok->>Tok: payload ID_INSC|issued_at
Tok->>Tok: AES-256-CBC + HMAC(domain + IV + ciphertext)
Tok-->>Alta: v2.Base64URL · TTL 24h
Alta-->>JS: token v2
JS->>Page: POST confirmationToken
Page->>Page: validar format v2 + Set-Cookie HttpOnly/Secure/Strict
Page-->>JS: 303 /packs/confirmacio/ (URL neta)
JS->>Page: GET /packs/confirmacio/
Page-->>CJS: no-store + no-referrer + noindex · send_page_view=false
CJS->>Ajax: GET sense token a query
Note over CJS,Ajax: cookie uc015_pack_confirmation restringida a l'endpoint
Ajax->>Tok: decode(cookie,key)
Tok->>Tok: validar prefix/estructura/TTL
Tok->>Tok: verificar HMAC abans de decrypt
alt token invàlid/caducat
 Tok-->>Ajax: excepció
 Ajax-->>CJS: HTTP 400 + error 1501
else token vàlid
 Tok->>Tok: decrypt + validar ID_INSC
 Tok-->>Ajax: ID_INSC
 Ajax->>P: mostrarPaginaConfirmacio()
 P-->>CJS: continuació de pagament
end
```

**Compatibilitat de desplegament:** la pàgina conserva migració temporal d'un token **v2** al fragment/path cap al mateix POST+cookie; el consumidor AJAX ja no llegeix `keyEncr` ni `REQUEST_URI`.


## 1.2. Accés persistent al pagament PACK — SEC-015-02 / PR #216

### ACTUAL auditat abans del fix

```mermaid
sequenceDiagram
autonumber
participant Alta as enviarInscripcioPack.php
participant Mail as Correu alta
participant Page as /pagaments/TOKEN
participant JS as mostrarPagamentGrupAutomatic.min.js
participant Ajax as mostrar_pagina_pagament_grup_automatic.php
participant P as PagamentGrupAutomatic

Alta->>Alta: AES-128-CBC(IDPAG)
Alta->>Alta: HMAC(ciphertext) sense IV
Alta->>Mail: /pagaments/base64(IV+MAC+ciphertext)
Mail->>Page: GET URL amb bearer al path
Page-->>JS: carrega analytics/scripts
JS->>Ajax: GET ?keyEncr=TOKEN
Ajax->>Ajax: parse legacy
Ajax->>Ajax: decrypt abans de validar MAC
Ajax->>P: mostrar() si MAC ciphertext coincideix
```

**SEC-015-02:** IV no autenticat, decrypt abans de MAC, bearer al path/query i pageview potencial amb el token.

### FINAL implementat en branca al PR #216

```mermaid
sequenceDiagram
autonumber
participant Alta as enviarInscripcioPack.php
participant Tok as GroupedPaymentAccessToken
participant Mail as Correu alta
actor U as Usuari
participant Page as /pagaments/
participant Ajax as mostrar_pagina_pagament_grup_automatic.php
participant P as PagamentGrupAutomatic
participant Checkout as pagina_efectuar_pagament_grup_automatic.php
participant Gate as PackPaymentGate

Alta->>Tok: encode(IDPAG,key)
Tok->>Tok: AES-256-CBC
Tok->>Tok: HMAC(domain + IV + ciphertext)
Tok-->>Alta: gp2.Base64URL
Alta->>Mail: https://www.prisma.cat/pagaments/#gp2...
Mail-->>U: enllaç de pagament
U->>Page: fragment local; no arriba al servidor
Page->>Page: JS primerenc llegeix fragment
Page->>Page: POST paymentToken
Page->>Page: Set-Cookie Secure HttpOnly SameSite=Strict
Page-->>U: 303 /pagaments/
U->>Ajax: GET sense token a query + cookie restringida
Ajax->>Tok: decode(cookie,key)
Tok->>Tok: verificar MAC abans de decrypt
Tok-->>Ajax: IDPAG
Ajax->>P: mostrar()
P-->>U: formulari PACK sense DNI/email autoritatius hidden
U->>Checkout: POST IDPAG/import + document introduït
Checkout->>Gate: assertCanPrepare(db,POST)
Gate->>Gate: rellegir BD + normalitzar/comparar document
alt document absent o divergent
 Gate-->>Checkout: PACK_PAYMENT_IDENTITY_MISMATCH
 Checkout-->>U: bloqueig abans de crear intenció
else document coincideix
 Gate-->>Checkout: snapshot PACK autoritatiu
end
```

**Compatibilitat legacy:** només amb flag + data límit + SHA-256 exacte dins `GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST`. Un `/pagaments/<legacy-token>` és capturat abans d'analytics/scripts, convertit en cookie HttpOnly i redirigit 303; l'AJAX revalida el hash exacte, valida la MAC històrica abans del decrypt i actualitza one-way a `gp2`. Un IV/token alterat deixa de coincidir amb l'allowlist. Aquesta branca no forma part del FINAL i s'ha de retirar després del cutover.

## 1.3. Autorització de l'intercanvi token→cookie — SEC-015-03

```mermaid
sequenceDiagram
autonumber
participant B as Browser
participant Page as Pàgina token→cookie
participant Auth as BrowserTokenExchangeAuthorization
participant Cookie as Cookie segura

B->>Page: POST token
Page->>Auth: assertAllowedFormPost()
Auth->>Auth: POST + Origin/Referer allowlist; sense headers només same-origin
alt cross-site / origen no autoritzat / sense evidència
 Auth-->>Page: 403/405
 Page-->>B: rebutjar abans de llegir token
else origen autoritzat
 Auth-->>Page: OK
 Page->>Page: validar format token
 Page->>Cookie: Secure + HttpOnly + SameSite=Strict
 Page-->>B: 303 URL neta
end
```

## 1.4. Identitat server-side del checkout PACK — SEC-015-04

La seqüència FINAL de PK-A04c/PK-A05 deixa de considerar el JS com a autoritat. El document esperat no s'envia al DOM PACK; `PackPaymentGate` el rellegeix de BD i compara amb el document introduït abans de crear cap intenció Redsys.

**Pendent d'acceptació:** document correcte → continuar; document incorrecte/absent → bloqueig; inspecció DOM → cap `dniInscrit`/`email` autoritatiu per PACK.

## 1.6. Resolució ID_INSC → IDPAG — SEC-015-06

```mermaid
sequenceDiagram
participant Tok as PackConfirmationToken
participant Ajax as AJAX confirmació
participant DB as inscripcions
participant P as PagamentGrupAutomatic
Tok-->>Ajax: ID_INSC validat
Ajax->>DB: SELECT IDPAG WHERE ID=? AND TIPUS_INSC='P'
alt zero o múltiples files / IDPAG invàlid
 DB-->>Ajax: error
 Ajax-->>Ajax: 400 / 1501
else una fila
 DB-->>Ajax: IDPAG
 Ajax->>P: new PagamentGrupAutomatic(IDPAG)
end
```

## 1.5. Scope de credencials de navegador — SEC-015-05

```mermaid
sequenceDiagram
participant PC as Confirmació PACK
participant GC as Confirmació GRUP
participant PP as Pagament persistent
participant CA as AJAX confirmació
participant PA as AJAX pagament
PC->>CA: uc015_pack_confirmation [Path=CA]
GC->>CA: grouped_confirmation_access [Path=CA]
PP->>PA: grouped_payment_access [Path=PA]
PP->>PA: grouped_payment_legacy_access [Path=PA, temporal]
Note over CA,PA: cap capability cookie amb Path=/ajax/
```


## 1.7. Verificació de resposta de la intenció — SEC-015-07

```mermaid
sequenceDiagram
participant C as Checkout PACK
participant S as SIF intent API
participant R as Redsys
C->>S: create(DS_ORDER,IDPAG,PACK,SOURCE_ID,amount,EUR,terminal,snapshot)
S-->>C: uuid + contracte normalitzat + PENDING
C->>C: comparar tots els camps amb PackPaymentGate
alt qualsevol divergència
 C-->>C: PACK_INTENT_CONTRACT_MISMATCH
else contracte exacte
 C->>R: construir TPV
end
```

## 2. HISTÒRIC — callback PACK legacy retirat

Les dues còpies productives de `realitzaPagamentPackAutomatic.php` han estat **eliminades físicament** el 02/10. No existeix ja una seqüència ACTUAL de cobrament PACK al callback legacy.

El flux històric del 29–30/09 es conserva únicament a l'historial Git/documentació d'auditoria. `LegacyPackCallbackBoundaryTest` comprova ara que aquests endpoints productius no existeixin. El fitxer `realitzaPagamentPackAutomaticProva.php` és un harness de test/preproducció explícit i no forma part del flux productiu.

## 3. FINAL — intenció, callback i emissió SIF

```mermaid
sequenceDiagram
autonumber
actor U as Alumne
participant Gate as PackPaymentGate
participant Client as SifPaymentIntentClient
participant Intent as RedsysPaymentIntentService
participant R as Redsys
participant CB as RedsysCallbackService
participant Q as CallbackQueue
participant W as RedsysCallbackWorker
participant SyncProc as RedsysLegacySyncingProcessor
participant D as RedsysCallbackDispatcher
participant P as RedsysPackInvoiceService
participant I as InvoiceService
participant L as PackEnrollmentFundAllocationService
participant Outbox as PackPaymentNotificationService
participant Legacy as LegacySyncService

U->>Gate: confirmar pagament pack
Gate->>Gate: rellegir BD i validar composició/preu/receptor/ordinal
Gate-->>Client: snapshot congelat
Client->>Intent: POST HMAC create(PACK, DS_ORDER, total, snapshot)
Intent-->>Client: intenció acceptada
Client->>R: construir TPV amb DS_ORDER/intenció
R->>CB: callback signat
CB->>CB: validar signatura + intent + import + moneda + terminal
CB->>Q: enqueue
W->>Q: claim normal o claimByDsOrder en acceptació dirigida
W->>SyncProc: process(job)
SyncProc->>D: process(job)
D->>P: issueFromIntentSnapshot()
P->>P: construir N línies i validar total = import Redsys
P->>I: issueInvoice()
I-->>P: UUID_FACTURA + UUID_PAYMENT
P->>L: allocate(UUID_PAYMENT, N ID_INSC)
L-->>P: N atribucions idempotents
P->>Outbox: enqueue(PACK_PAYMENT_CONFIRMED)
Outbox-->>P: event idempotent
P-->>D: resultat + legacy_sync=PACK_FULL_PAYMENT
D-->>SyncProc: resultat
SyncProc->>Legacy: syncAfterSifSuccess()
SyncProc->>Legacy: syncPackFullPayment()
SyncProc-->>W: resultat + legacy_sync_executed
W->>Q: PROCESSED
```

**Revalidació 02/10:** el wrapper real del worker és `RedsysLegacySyncingProcessor`; no existeix cap `AcademicEnrollmentSyncService` en aquest flux. La sincronització legacy s'executa només després que el handler PACK hagi retornat una emissió SIF correcta.

## 3.1. FINAL transversal — gate de delivery de notificacions

Aquest bloc existeix al codi compartit, però **no forma part de la transacció del callback PACK**. El productor PACK només deixa l'event a l'outbox després de l'èxit SIF.

```mermaid
sequenceDiagram
autonumber
actor T as Worker/transport SMTP [cutover pendent]
participant D as NotificationOutboxDeliveryService
participant O as notification_outbox
participant A as notification_delivery_attempt

T->>D: claim(UUID_NOTIFICATION)
D->>O: SELECT ... FOR UPDATE
alt PENDING i due
 D->>A: INSERT attempt SENDING
 D->>O: STATUS=SENDING
 D-->>T: should_send=true + UUID_ATTEMPT
 T->>T: efecte extern SMTP
 T->>D: complete(accepted/providerRef/error)
 D->>A: SENT o FAILED
 D->>O: SENT o FAILED
else SENT
 D-->>T: ALREADY_SENT / no reenviar
else SENDING o FAILED
 D-->>T: revisió manual / no retry automàtic
end
```

**Implementat:** `NotificationOutboxDeliveryService::claim/complete`.  
**No acreditat per UC-015:** el worker/adaptador SMTP productiu i el seu cutover sobre l'outbox PACK.

## 4. FINAL — callback duplicat

```mermaid
sequenceDiagram
autonumber
participant R as Redsys
participant CB as RedsysCallbackService
participant Q as Queue
participant I as InvoiceService
R->>CB: mateix DS_ORDER
CB->>CB: valida contra mateixa intenció
CB->>Q: registre/encua idempotent
Q->>I: mateix payload/idempotency key
I-->>Q: reutilitza UUID_FACTURA / UUID_PAYMENT
```

## 5. FINAL — mismatch bloquejant

```mermaid
sequenceDiagram
autonumber
participant W as Worker
participant P as RedsysPackInvoiceService
participant B as Pack Payload
participant R as Redsys notification
participant I as InvoiceService
W->>P: processar PACK
P->>B: total línies
P->>R: import validat
alt totals iguals
 P->>I: issueInvoice
else totals diferents
 P-->>W: 409 conflict
 Note over P,I: no factura, no payment
end
```

## 6. Estat

- Seqüència ACTUAL web: documentada.
- Seqüència callback legacy: **retirada del sistema productiu**; l'històric queda preservat a Git/auditoria.
- Seqüència FINAL: **implementada** al flux PACK asíncron per l'abast de codi UC-015; el pendent és únicament l'acceptació runtime/preproducció.
- Control total factura/import Redsys: implementat.
- Checkout → intenció SIF: implementat.
- Ledger per inscripció: implementat i cablejat al worker.
- Outbox: implementat i cablejat al worker.
- Codi/doc intern UC-015: reconciliat, incloses les fronteres SEC-015-01/02/03/04/05/06/07. PR #171 acredita SEC-015-01 amb **121/0** selectiu i **1305/0** global. PR #216 incorpora SEC-015-02 i l'acceptació dirigida `claimByDsOrder/runOneForDsOrder`; resta CI executada, cutover dels enllaços legacy ja emesos i acceptació navegador/Redsys amb `DS_ORDER` real. Després cal acreditar també el transport/cutover real de l'outbox PACK.


## 7. Reconciliació 2026-10-04

La seqüència ACTUAL/FINAL continua corresponent al codi de `main@6c8137f...`:

1. alta pública POST + guard + REQUEST_ID;
2. N inscripcions transaccionals amb snapshot;
3. confirmació temporal segura `PackConfirmationToken v2` via POST + cookie HttpOnly i URL neta;
4. accés persistent al pagament PACK amb `GroupedPaymentAccessToken gp2` via fragment → POST → cookie (PR #216);
5. `PackPaymentGate` i intenció `SOURCE_TYPE=PACK`;
6. Redsys -> callback SIF -> cua -> worker (`runOneForDsOrder` en acceptació dirigida);
7. `RedsysPackInvoiceService` -> factura/payment;
8. ledger per inscripció + outbox;
9. sincronització legacy post-SIF.

El callback fiscal legacy productiu no reapareix. El canvi posterior #149 afecta les proves de frontera, no aquesta seqüència productiva.

En notificacions, l'enqueue PACK i el gate genèric `NotificationOutboxDeliveryService::claim/complete` existeixen. La seqüència de transport SMTP/worker real queda com a acceptació operativa/UC-58.
