# UC-015 · Classes ACTUAL / FINAL — Comprar pack

**Data d'auditoria:** 2026-09-29 · **Revalidació final:** 2026-10-04  
**Abast:** ecommerce PrisMa, pay.prisma.cat, Redsys i SIF.  
**Criteri:** separar estrictament classes i responsabilitats observades al codi actual de les responsabilitats objectiu.

## 1. Classes ACTUAL — web i llegat

```mermaid
classDiagram
direction LR
class Pack {
  +__construct(idPack, dispositiu, modeLlistat)
  +obtenirPreu()
  +obtenirEdicions()
  +valida totes les edicions obertes
}
class EdicioPack {
  +obtenirIdPreu()
  +obtenirAny()
  +obtenirMes()
  +obtenirCodiCurs()
  +inscripcioOberta(dies) signed-cutoff
}
class InscripcioPack {
  +mostrar()
  +mostrarSelect()
  +mostrarInput()
}
class PublicWebMutationAuthorization {
  +assertSameOriginAjax()
  +WEB_ALLOWED_ORIGINS
  +exigeix X-Requested-With
}
class PackConfirmationToken {
  +encode(idInsc,key,issuedAt) token_v2
  +decode(token,key,now) idInsc
  +AES-256-CBC
  +MAC domini+IV+ciphertext
  +TTL 24h
}
class ConfirmacioPackEndpoint {
  <<script PHP>>
  +rep keyEncr per GET
  +valida token abans de desxifrar
  +no-store/no-referrer
}
class PagamentGrupAutomatic {
  +mostrarPaginaConfirmacio()
}
class EnviarInscripcioPack {
  <<script PHP>>
  +rep alta publica per POST [PUBLIC]
  +delega Origin/Referer al guard configurable
  +valida Sec-Fetch-Site
  +valida REQUEST_ID + payload hash
  +named lock + replay/conflicte
  +recalcula preu des de BD
  +crea IDPAG
  +begin/commit/rollback transaccio
  +insereix N inscripcions + snapshot
  +genera URL pagament
  +envia correus inicials
}
Pack --> EdicioPack : conté N edicions
InscripcioPack --> EdicioPack : mostra components
EnviarInscripcioPack --> PublicWebMutationAuthorization : autoritza mutacio AJAX
EnviarInscripcioPack --> PackConfirmationToken : emet token v2
ConfirmacioPackEndpoint --> PackConfirmationToken : valida i descodifica
ConfirmacioPackEndpoint --> PagamentGrupAutomatic : mostra continuacio pagament
EnviarInscripcioPack --> InscripcioPack : rep dades formulari
EnviarInscripcioPack --> EdicioPack : determina components/preus
```

### Responsabilitats observades

- `Pack.php`: carrega la definició del pack, components i metadades; en vista completa exigeix que totes les edicions tinguin una finestra d'inscripció oberta segons les regles per hores.
- `EdicioPack.php`: resol edició, curs, dates, preu i obertura; `inscripcioOberta()` usa ara una data límit amb signe (`data_inici + dies`) i comparació real contra avui.
- `InscripcioPack.php`: genera el formulari.
- `PublicWebMutationAuthorization.php`: és l'única autoritat per `Origin`/`Referer` de la mutació pública; llegeix `WEB_ALLOWED_ORIGINS`, exigeix `X-Requested-With: XMLHttpRequest` i falla amb 403 fora de l'allowlist.
- `PackConfirmationToken.php`: encapsula el token temporal de confirmació PACK v2; usa AES-256-CBC amb clau derivada, HMAC SHA-256 amb clau separada sobre domini + IV + ciphertext, Base64URL i TTL de 24 h. La MAC es valida abans de desxifrar.\n- `pagina_confirmacio_grup_automatic.php` rep el token v2 per POST, el converteix en cookie `Secure/HttpOnly/SameSite=Strict` de path restringit i redirigeix amb 303 a URL neta; `mostrar_pagina_confirmacio_pagament_grup_automatic.php` llegeix la cookie i delega tota la criptografia al helper.\n- `GroupedPaymentAccessToken.php` (PR #216) protegeix la frontera persistent compartida PACK/GRUP amb prefix `gp2`, MAC sobre domini+IV+ciphertext i claus derivades separades; `enviarInscripcioPack.php` i `DescompteGrup.php` emeten el mateix contracte i la pàgina compartida intercanvia el fragment per cookie HttpOnly abans dels AJAX.\n- `enviarInscripcioPack.php`: rep dades per **POST**, delega `Origin`/`Referer` al guard configurable i conserva `Sec-Fetch-Site` com a defensa addicional; valida `REQUEST_ID` UUID v4 i fingerprint SHA-256, serialitza reintents amb named lock i resol `REUSED/409` abans dels validators legacy i de rellegir el pack actual. Per una alta nova exigeix que **totes les edicions** continuïn obertes, recalcula imports des de BD, genera `IDPAG` i crea N files `inscripcions` amb snapshot comercial + `RID/RH1` dins una transacció única. En error fa rollback i garanteix l'alliberament dels locks.
- Els dos `realitzaPagamentPackAutomatic.php` productius han estat **eliminats físicament**. Només resta l'arnès `realitzaPagamentPackAutomaticProva.php`, restringit a test/preproducció i fail-closed.

## 2. Classes ACTUAL — SIF ja implementat

```mermaid
classDiagram
direction LR
class RedsysPaymentIntentService {
  +create(db,input) array
}
class RedsysCallbackService {
  +receiveCallback(db,payload,signatureValid) array
}
class RedsysCallbackDispatcher {
  +process(db,job) array
}
class RedsysCallbackWorker {
  +runOne(db,workerId,now) array
}
class RedsysPackInvoiceService {
  +sourceType() string
  +issueFromIntentSnapshot(db,dsOrder,snapshot) array
  +issueFromValidatedNotification(sifDb,legacyDb,dsOrder) array
}
class LegacyPackSnapshotRepository {
  +loadByIdpag(db,idpag,amount) array
}
class LegacyPackInvoicePayloadBuilder {
  +build(snapshot) array
}
class RedsysInvoicePayloadBuilder {
  +buildFromValidatedNotification(db,dsOrder,payload) array
}
class InvoiceService {
  +issueInvoice(payload) array
}
class InvoiceRepository
class PaymentRepository
class PackPaymentGate {
  +assertCanPrepare(db,post) array
  +authorizeRows(rows,post,idpag) array
}
class SifPaymentIntentClient {
  +create(payload) array
}
class PackEnrollmentFundAllocationService {
  +allocate(db,dsOrder,snapshot,invoiceResult) array
}
class EnrollmentFundMovementRepository {
  +insertOrReuseExternalAllocation(db,movement) array
}
class PackPaymentNotificationService {
  +enqueue(db,dsOrder,snapshot,invoiceResult) array
}
class NotificationOutboxRepository
class NotificationOutboxDeliveryService {
  +claim(db,uuidNotification,channel) array
  +complete(db,uuidNotification,uuidAttempt,accepted,providerRef,errorCode) array
}

RedsysCallbackWorker --> RedsysCallbackDispatcher
RedsysCallbackDispatcher --> RedsysPackInvoiceService
RedsysPackInvoiceService --> LegacyPackInvoicePayloadBuilder
RedsysPackInvoiceService --> RedsysInvoicePayloadBuilder
RedsysPackInvoiceService --> LegacyPackSnapshotRepository : fallback legacy
PackPaymentGate --> SifPaymentIntentClient : snapshot PACK
SifPaymentIntentClient --> RedsysPaymentIntentService
RedsysPackInvoiceService --> InvoiceService
RedsysPackInvoiceService --> PackEnrollmentFundAllocationService
PackEnrollmentFundAllocationService --> EnrollmentFundMovementRepository
RedsysPackInvoiceService --> PackPaymentNotificationService
PackPaymentNotificationService --> NotificationOutboxRepository
NotificationOutboxDeliveryService --> NotificationOutboxRepository : claim/complete transversal
InvoiceService --> InvoiceRepository
InvoiceService --> PaymentRepository
```

### Implementat i verificat per inspecció

- `RedsysPaymentIntentService` accepta `SOURCE_TYPE=PACK` i conserva `SNAPSHOT_JSON`.
- `RedsysCallbackService` exigeix signatura vàlida i concilia import, moneda i terminal amb la intenció.
- `RedsysPackInvoiceService` emet des del snapshot de la intenció.
- A partir de l'auditoria del 2026-09-29 el servei també bloqueja si **total factura != import Redsys validat**.
- `InvoiceService` centralitza numeració i idempotència fiscal.
- `PackPaymentGate` reconstrueix el checkout exclusivament des de BD i exigeix snapshot comercial complet.
- `SifPaymentIntentClient` envia una petició HMAC autenticada a la intenció SIF abans del TPV.
- `PackEnrollmentFundAllocationService` reparteix un únic `UUID_PAYMENT` a N `ID_INSC` amb moviments idempotents.
- `PackPaymentNotificationService` registra notificació a outbox al flux asíncron principal.
- `NotificationOutboxDeliveryService` implementa el gate transversal de claim/complete; no acredita per si sol l'existència d'un worker SMTP productiu PACK.

## 3. Classes FINAL / contracte tancat

El nucli fiscal/econòmic FINAL d'UC-015 no té una classe de negoci pendent de crear. **Reauditoria 08/10:** la frontera d'accés persistent al pagament sí requereix el nou `GroupedPaymentAccessToken` del PR #216 i el cutover del format legacy; per tant no es pot afirmar encara que només resti acceptació d'entorn.

```mermaid
classDiagram
direction LR
class PublicWebMutationAuthorization {
  <<IMPLEMENTAT>>
  +assertSameOriginAjax()
}
class EnviarInscripcioPack {
  <<IMPLEMENTAT>>
  +POST + REQUEST_ID
  +atomicitat PACK N
}
class PackPaymentGate {
  <<IMPLEMENTAT>>
}
class SifPaymentIntentClient {
  <<IMPLEMENTAT>>
}
class RedsysPackInvoiceService {
  <<IMPLEMENTAT>>
}
class EnrollmentFundMovementRepository {
  <<IMPLEMENTAT>>
}
class PackPaymentNotificationService {
  <<IMPLEMENTAT · ENQUEUE>>
}
class PackConfirmationToken {
  <<IMPLEMENTAT · TOKEN V2>>
  +encode()
  +decode()
}
class ConfirmacioPackEndpoint {
  <<IMPLEMENTAT · FAIL-CLOSED>>
}
class PagamentGrupAutomatic {
  <<IMPLEMENTAT · VISTA PAGAMENT>>
  +mostrarPaginaConfirmacio()
}
class NotificationOutboxDeliveryService {
  <<IMPLEMENTAT · GATE TRANSVERSAL>>
  +claim()
  +complete()
}
class RedsysLegacySyncingProcessor {
  <<IMPLEMENTAT>>
}
class LegacySyncService {
  <<IMPLEMENTAT>>
}

EnviarInscripcioPack --> PublicWebMutationAuthorization
EnviarInscripcioPack --> PackConfirmationToken : token temporal v2
PackConfirmationToken --> ConfirmacioPackEndpoint : POST -> cookie HttpOnly -> 303
ConfirmacioPackEndpoint --> PagamentGrupAutomatic : ID_INSC validat
PagamentGrupAutomatic --> PackPaymentGate : formulari continua al checkout
EnviarInscripcioPack --> PackPaymentGate : IDPAG creat
PackPaymentGate --> SifPaymentIntentClient
SifPaymentIntentClient --> RedsysPackInvoiceService : intent/callback/worker
RedsysPackInvoiceService --> EnrollmentFundMovementRepository
RedsysPackInvoiceService --> PackPaymentNotificationService
PackPaymentNotificationService --> NotificationOutboxDeliveryService : outbox després de commit
RedsysPackInvoiceService --> RedsysLegacySyncingProcessor
RedsysLegacySyncingProcessor --> LegacySyncService
```

- **Ordre comercial v1 tancat:** `ORDER BY c.DATAI, p.ID_CURS` i snapshot `PACK_ORDINAL`; una futura posició manual seria una evolució de model, no un gap d'aquest UC.
- **Callback fiscal legacy productiu:** eliminat físicament; no forma part del FINAL.
- **Notificació:** UC-015 garanteix l'enqueue idempotent i el repositori ja disposa del gate transversal `NotificationOutboxDeliveryService`; el transport/worker SMTP real i el cutover continuen com a acceptació operativa/UC-58.
- **Acceptació runtime:** verificador i plantilla preparats; cal executar-los amb un `DS_ORDER` real a preproducció.

## 4. Diferències bloquejants ACTUAL → FINAL

| Responsabilitat | ACTUAL | FINAL |
|---|---|---|
| Preu definitiu | **Backend autoritatiu implementat** | Mantenir snapshot versionat i provar runtime |
| Transport/eligibilitat alta pública | **POST-only + `PublicWebMutationAuthorization` (`WEB_ALLOWED_ORIGINS` + X-Requested-With) + Sec-Fetch-Site + REQUEST_ID + tots els components oberts** | Acceptació navegador/preproducció |
| Identitat operació | `REQUEST_ID` persistent (`RID/RH1`) + `IDPAG`; named lock per request i `GET_LOCK` per allocator; N inserts transaccionals | Migració futura a identificador/taula dedicada si es vol retirar el deute legacy |
| Ordinal components | `PACK_ORDINAL` congelat des de `DATAI, ID_CURS` | Contracte v1 tancat; futura posició manual només com a evolució versionada |
| Receptor fiscal | **Validació fail-closed entre tots els components** | Mantenir receptor explícit al snapshot |
| Callback | SIF autoritatiu; callbacks PACK legacy productius eliminats | Mantenir únicament harness de test/preproducció fail-closed |
| Numeració | Taula legacy | Seqüència fiscal SIF |
| Distribució monetària | **Ledger `enrollment_fund_movement` implementat** | Proves runtime/preproducció |
| Notificacions | **Outbox de confirmació de pagament implementat; correu inicial d'alta continua al web legacy** | Lliurament/retries de l'outbox = UC-58; migració del correu inicial és millora separada |

## 5. Estat

- **Documentat:** sí.
- **Implementat:** sí, inclosa frontera pública configurable, ordre comercial v1, retirada del callback productiu, fiscal/econòmic, ledger, outbox enqueue i sync legacy.
- **Verificat:** PR #171 acredita la frontera de confirmació amb **121 passed / 0 failed** al gate selectiu UC-015 i **1305 passed / 0 failed** a la suite global. El nou SEC-015-02/PR #216 té proves escrites però necessita la seva pròpia CI i el cutover legacy.
- **Pendent d'acceptació operativa:** evidència navegador/Redsys sobre preproducció i transport/cutover real de l'outbox PACK. `NotificationOutboxDeliveryService` ja aporta el gate genèric claim/complete; el worker/transport SMTP productiu no queda acreditat aquí.


## 6. Revalidació 2026-10-02

- No falta el diagrama de classes ACTUAL/FINAL: aquest fitxer existeix i cobreix web legacy, SIF i responsabilitats residuals.
- El flux fiscal/econòmic PACK no ha canviat des de la fusió específica `41d6968...`; els canvis posteriors de `RedsysPaymentIntentService` afecten la validació de `CURS`, i el canvi del worker afegeix notificació de curs sense alterar la injecció PACK.
- La classe/servei `AcademicEnrollmentSyncService` **no forma part** del UC-015 executable. La sincronització correcta és `RedsysLegacySyncingProcessor` → `LegacySyncService`.
- L'alta pública ha quedat endurida a POST-only amb `PublicWebMutationAuthorization`, `WEB_ALLOWED_ORIGINS`, `X-Requested-With`, `Sec-Fetch-Site` i idempotència server-side `REQUEST_ID` + payload hash. Continua sent un formulari anònim; l'E2E/preproducció és acceptació d'entorn, no un gap de codi.


## 7. Reconciliació 2026-10-04

- No falta cap diagrama de classes ACTUAL/FINAL d'UC-015.
- Les classes representades coincideixen amb el codi executable: `PublicWebMutationAuthorization`, alta PACK legacy endurida, `PackPaymentGate`, client/intenció SIF, `RedsysPackInvoiceService`, ledger, outbox i `RedsysLegacySyncingProcessor -> LegacySyncService`.
- `AcademicEnrollmentSyncService` continua explícitament fora d'aquest flux.
- El PR #149 només corregeix proves desfasades; no introdueix una arquitectura productiva diferent.
- Per a notificacions, el model ACTUAL incorpora ara el gate genèric `NotificationOutboxDeliveryService`; l'adaptador/worker de transport operatiu continua fora del tancament de codi UC-015.
- Vegeu [inventari PHP/JS 04/10](uc-015-inventari-codi-php-js-actual-final-2026-10-04.md) i [reconciliació main 04/10](uc-015-reconciliacio-main-2026-10-04.md).


### Frontera d'autorització token→cookie — SEC-015-03

`BrowserTokenExchangeAuthorization` és una responsabilitat transversal de les tres pàgines que converteixen token en cookie. No forma part de la criptografia del token: valida el **context de navegador** abans de consumir la credencial.

```mermaid
classDiagram
class BrowserTokenExchangeAuthorization {
  +assertAllowedFormPost()
  -allowedOrigins()
  -canonicalOrigin()
}
class ConfirmacioPackPage
class ConfirmacioGrupPage
class PagamentPersistentPage

ConfirmacioPackPage --> BrowserTokenExchangeAuthorization : abans de POST token
ConfirmacioGrupPage --> BrowserTokenExchangeAuthorization : abans de POST token
PagamentPersistentPage --> BrowserTokenExchangeAuthorization : abans de POST token
```

## 8. Reauditoria de classes — SEC-015-02 · 2026-10-08

La revisió del canal persistent afegeix una frontera que no constava als diagrames anteriors:

```mermaid
classDiagram
direction LR
class EnviarInscripcioPack {
  +crea IDPAG i N inscripcions
  +genera GroupedPaymentAccessToken gp2
}
class GroupedPaymentAccessToken {
  <<PR216>>
  +encode(idPag,key) token
  +decode(token,key) idPag
  +AES-256-CBC
  +HMAC domini+IV+ciphertext
}
class PaginaPagamentPersistent {
  <<PR216>>
  +fragment gp2 -> POST
  +cookie Secure HttpOnly SameSite=Strict
  +303 URL neta
  +send_page_view=false
}
class GroupedPaymentLegacyCompatibility {
  <<PR216>>
  +isAllowed(now)
  +isTokenAllowed(token,now)
  +flag + cutoff + SHA256 allowlist
}
class MostrarPaginaPagamentAjax {
  <<PR216>>
  +cookie gp2 primer
  +legacy cookie exactament allowlisted
  +upgrade legacy -> gp2
}
class PagamentGrupAutomatic {
  +mostrar()
  +PACK sense hidden DNI/email autoritatius
}
class PackPaymentGate {
  +assertCanPrepare()
  +valida document POST contra document BD
}
class SifPaymentIntentClient {
  +create()
}

EnviarInscripcioPack --> GroupedPaymentAccessToken : token persistent
GroupedPaymentAccessToken --> PaginaPagamentPersistent : /pagaments/#gp2
PaginaPagamentPersistent --> GroupedPaymentLegacyCompatibility : legacy path exact allowlist
PaginaPagamentPersistent --> MostrarPaginaPagamentAjax : cookie restringida
MostrarPaginaPagamentAjax --> GroupedPaymentLegacyCompatibility : revalida legacy
MostrarPaginaPagamentAjax --> GroupedPaymentAccessToken : decode gp2 / upgrade legacy
MostrarPaginaPagamentAjax --> PagamentGrupAutomatic
PagamentGrupAutomatic --> PackPaymentGate
PackPaymentGate --> SifPaymentIntentClient
```

**Legacy:** el format antic `base64(IV + HMAC(ciphertext) + ciphertext)` queda només darrere `GroupedPaymentLegacyCompatibility`, que exigeix flag + data límit + SHA-256 exacte allowlisted. L'allowlist autentica el token complet, inclòs l'IV; l'enllaç antic es captura, passa a cookie HttpOnly, URL neta i, després d'un ús vàlid, s'actualitza one-way a `gp2`. Els productors actius PACK i GRUP ja són `gp2`; resta el cutover dels enllaços ja emesos. Estat: **IMPLEMENTAT EN BRANCA / CI + CUTOVER PENDENTS**.


### SEC-015-07 · contracte de resposta de la intenció

- `RedsysPaymentIntentRepository` retorna camps normalitzats també en creació;
- `RedsysPaymentIntentService` retorna el mateix contracte en replay;
- checkout PACK compara UUID, DS_ORDER, IDPAG, source type/id, import, moneda, terminal i estat abans del TPV.

### SEC-015-06 · identitat del token de confirmació

- `PackConfirmationToken`: identitat = `ID_INSC` + `issued_at`;
- consumidor de confirmació: resol `ID_INSC → IDPAG` sobre una única inscripció `TIPUS_INSC=P`;
- `PagamentGrupAutomatic`: rep només `IDPAG`.

Això fa explícit el contracte entre credencial temporal i agregat de pagament.

### SEC-015-05 · mínim privilegi de cookies

- `uc015_pack_confirmation` → només endpoint AJAX de confirmació;
- `grouped_confirmation_access` → només endpoint AJAX de confirmació;
- `grouped_payment_access` → només endpoint AJAX de pagament persistent;
- `grouped_payment_legacy_access` → només endpoint AJAX de pagament persistent.

El helper criptogràfic és compartit, però les credencials de navegador no ho són: cada context té nom/path propi.

### SEC-015-04 · responsabilitats de privacitat/identitat

- `PagamentGrupAutomatic`: per PACK no exporta al DOM el DNI/correu autoritatius en hidden inputs;
- `mostrarPagamentGrupAutomatic.min.js`: validació de format/UX; no és l'autoritat d'identitat PACK;
- `PackPaymentGate`: autoritat server-side; normalitza i compara document introduït amb document de BD abans de crear intenció.

