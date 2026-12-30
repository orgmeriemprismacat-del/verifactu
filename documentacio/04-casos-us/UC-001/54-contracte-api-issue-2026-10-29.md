# UC-001 · Contracte API intern `POST /api/factures/issue.php`

**Versió de codi:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (29/10/2026). **Estat:** especificació reconstruïda per lectura directa del codi; PREPARADA A PR #1414. No és OpenAPI aprovat ni prova HTTP recent. **Àmbit:** endpoint intern del servidor SIF/PAY, no API pública de navegador. [Fitxa 53](53-fitxa-funcional-vigent-2026-10-29.md) · [Matriu 57](57-matriu-proves-i-acceptacio-2026-10-29.md).

## 1. Ruta, mètode i confiança

- Ruta de publicació dins PAY/SIF: `/api/factures/issue.php`; el path de signatura es pren de la configuració `internal_api.invoice_issue_signed_path`, amb valor de reserva `/api/factures/issue.php`. El *host* varia entre DEV/TEST/PRE/PROD; no copiar el secret o l'URL de producció a entorns inferiors.
- Únic mètode admès: **POST**. GET i altres mètodes: **405**, resposta `{"ok":false,"error":"Method not allowed"}`. Sense cos llegible: **400**.
- Resposta JSON en UTF-8, `Cache-Control: private, no-store, max-age=0`, `Pragma: no-cache` i `X-Content-Type-Options: nosniff`.
- Autorització de servidor: [InternalApiAuthenticator](../../../sif/src/Service/InternalApiAuthenticator.php) i [InternalInvoiceIssueScopeResolver](../../../sif/src/Service/InternalInvoiceIssueScopeResolver.php). Un rol de lectura UC-007 no és rol d'emissió.

### Capçaleres signades

| Header HTTP | Tipus i invariant |
|---|---|
| `X-SIF-Key-Id` | Identificador de clau configurada, comparar exactament |
| `X-SIF-Timestamp` | Segons Unix, cadena decimal; marge de rellotge configurat, per defecte 300 segons |
| `X-SIF-Request-Id` | UUID v4 **nou per cada petició signada**; persistència anti-replay abans de la transacció fiscal |
| `X-SIF-Actor-Id` | ID autenticat de l'actor, Unicode UTF-8, 1–120 caràcters |
| `X-SIF-Actor-Roles` | Rols normalitzats per l'autenticador, segons política; obligatori almenys un |
| `X-SIF-Signature` | 64 hexadecimals minúscules, HMAC-SHA256 de la cadena canònica amb secret privat |

Ordre de línies canònic (separador real `\n`, cap separador al final):

~~~text
POST
/api/factures/issue.php
<TIMESTAMP_UNIX>
<UUID_V4_REQUEST_ID_MINÚSCULES>
<ACTOR_ID>
<ROLS_CANÒNICS_SEPARATS_PER_COMA>
<SHA256_HEX_DEL_COS_CRU_JSON>
~~~

El servidor calcula `hash_hmac('sha256', canonical, secret)`, comprova l'hexadecimal i reclama de forma **durable i autocommit** el UUID a `internal_api_request`. La reclamació fracassada no pot autoritzar emissió. El `request_id` NO és la `idempotency_key` de negoci. La repetició de la mateixa petició HTTP amb el mateix UUID —fins i tot amb cos idèntic— retorna **409**; per recuperar un resultat incert cal nova signatura/UUID i **mateixa clau de negoci**.

## 2. JSON d'entrada: camps obligatoris i opcionals

| Camp | Necessitat | Contracte comprovat |
|---|---|---|
| `idempotency_key` | Obligatori | Cadena no buida, màxim 100 bytes, trim; key de la factura, estable en retry |
| `series` | Obligatori | `A` o `R` al validador; **la política de l'endpoint genèric rebutja `R`** |
| `type` | Obligatori | `F1` o `F2` per aquesta ruta; el validador compartit reconeix R1/R3/R4 per altres rutes, però aquí estan bloquejades; F3/R2/R5 exclosos |
| `source_channel` | Obligatori | Cadena 1–30 bytes després de trim i uppercase; ni `REDSYS` ni payment REDSYS aquí |
| `billing` | Obligatori | Objecte; en el validador actual `name` i `nif` són exigits, també F2; F1 exigeix `address`, `cp`, `city`, `country`, i `province` si país ES |
| `totals` | Obligatori | Objecte amb `import_base`, `taxable_base`, `iva_import`, `total`, `iva_regim`; `discount` optatiu; `EXEMPT` exigeix `exemption_reason` E1–E8 i `iva_pct=0`, `iva_import=0` |
| `lines` | Obligatori | Array amb ≥1 línia; cada línia té `concept`, `quantity`, `unit_price`, `base`, `total`. `iva_regim` validat en cada línia; fiscalitat i totals exactes |
| `year` | Opcional | Si s'aporta, ha de concordar amb l'any d'emissió calculat pel servidor Europe/Madrid |
| `uuid_operation` | Opcional | UUID operació comercial; activa guard de cobertura transversal per origen en aquest servei, si la font és canònica |
| `lines[].uuid_operation_line` | Opcional | UUID línia comercial; requereix `uuid_operation`, coincidència d'operació i import |
| `relations` | Opcional per validador de capçalera; necessari segons canal | Fonts `INSCRIPCIO` o altres orígens; `source_type`, `source_id` i camps de relació per link/locks; els constraints finals depenen del productor comercial |
| `payment` | Opcional | Objecte autoritzat amb `movement_date` no buida, import, mètode, idempotència i assignacions calculades pel servidor; no s'admet REDSYS genèric |
| `operation_date`, `operation_description` | Opcionals | Informació per snapshot fiscal i mapeig AEAT; subjecta a validador fiscal |
| `request_id`, `correlation_id`, `actor_role`, `actor_type` | Traça | La política sobreescriu `request_id`, `actor_role`, `actor_type` a partir de l'actor signat; conserva correlation_id explícit o utilitza request_id |
| `aeat`, `aeat_fields`, `aeat_header` | **Prohibits** | Estructures fiscals nadiues propietat de `FiscalSnapshotFactory/RegistrationSnapshot/FiscalMapper`; qualsevol presència: 422 |
| `created_by` | No confiar en el client | Sobreescrit amb `X-SIF-Actor-Id` autenticat |

**Precisió monetària:** camps monetaris com a cadena decimal o enter; **no JSON float** ni notació exponent. `InvoicePayloadValidator::toCents()` prohibeix qualsevol pèrdua de cèntims. Cada total del capçalera ha de coincidir exactament amb la suma dels camps de les línies. La política fiscal i el destinatari canònic són validats abans de bloquejar numeració.

**Alerta de compatibilitat F2:** `FiscalSnapshotFactory` permet excepcions de destinatari per factura simplificada, però `InvoicePayloadValidator` d'aquesta ruta exigeix `billing.name` i `billing.nif` independentment de `type`. **No documentar una F2 anònima com a suportada per aquest HTTP sense modificar/testar explícitament el codi.**

## 3. Exemple sintètic il·lustratiu (NO executat per aquesta auditoria)

Es deriva de [Fixtures::invoicePayload](../../../sif/tests/Support/Fixtures.php), substituint el canal REDSYS de la fixture general per `INTRANET` perquè no es pugui usar per saltar el circuit bancari. **No usar en producció ni com a prova d'elegibilitat de l'exempció.** Les dades són fictícies.

~~~json
{
  "idempotency_key": "INTRANET|UC001|EXEMPLE-001",
  "series": "A",
  "type": "F1",
  "source_channel": "INTRANET",
  "billing": {
    "name": "Client Exemple",
    "nif": "12345678Z",
    "address": "Carrer Exemple 1",
    "cp": "08001",
    "city": "Barcelona",
    "province": "Barcelona",
    "country": "ES"
  },
  "totals": {
    "import_base": "120.00",
    "discount": "0.00",
    "taxable_base": "120.00",
    "iva_regim": "EXEMPT",
    "exemption_reason": "E1",
    "iva_pct": "0.00",
    "iva_import": "0.00",
    "total": "120.00"
  },
  "lines": [{
    "concept": "Concepte fiscal de prova",
    "quantity": "1.00",
    "unit_price": "120.00",
    "base": "120.00",
    "import_base": "120.00",
    "discount_amount": "0.00",
    "taxable_base": "120.00",
    "iva_regim": "EXEMPT",
    "exemption_reason": "E1",
    "iva_pct": "0.00",
    "iva_import": "0.00",
    "total": "120.00"
  }]
}
~~~

Aquest exemple comprova el **format** principal; una petició real també requereix HMAC vàlid, emissor/certificat configurats, identificació fiscal classificada i totes les condicions del canal. Per provar un origen comercial real cal afegir les relacions i cobertura del productor.

## 4. JSON de sortida i estats

En una emissió correcta el servei construeix les següents propietats (algunes opcionals):

~~~json
{
  "ok": true,
  "idempotency_reused": false,
  "uuid_factura": "<UUID_FACTURA>",
  "num_visible": "<SERIE><ANY>/<SEQ>",
  "document_status": "PENDING",
  "document_job": {
    "id": 1,
    "uuid_job": "<UUID_JOB>",
    "type": "PDF",
    "generator_version": "<VERSIO>",
    "status": "PENDING",
    "reused": false
  },
  "status": {
    "invoice": "ISSUED",
    "payment": "PENDING",
    "aeat": "PENDING",
    "fiscal_queue": "<ESTAT_QUE_CONSTI_A_BD>",
    "document": "<ESTAT_QUE_CONSTI_A_BD>",
    "document_type": "<TIPUS_O_NULL>",
    "pdf": "<ESTAT_QUE_CONSTI_A_BD>"
  },
  "fiscal_order": 1,
  "correlation_id": "<CORRELACIO>"
}
~~~

Les dades entre `<...>` **són marcadors descriptius**, no resultats retornats per un servidor. Els estats concrets provenen de `InvoiceRepository::statusProjection` (no forçar valors nous); `document_job` pot faltar en replay de PDF READY històric. `uuid_payment` només apareix si existeix el cobrament inicial. `idempotency_reused=true` vol dir que s'ha recuperat la factura original, no que s'hagi acceptat el mateix UUID HMAC.

## 5. Codis HTTP, classes d'error i política de retry

| Codi | Origen típic verificat al codi | Acció del consumidor |
|---|---|---|
| 200 | Factura emesa o reusada | Conservar UUID/número i estats; treballs AEAT/PDF poden seguir pendents |
| 400 | `php://input` retorna error de lectura del cos cru HTTP (abans de descodificar JSON) | Corregir transport; no canviar arbitràriament la clau |
| 401 | HMAC, key-id, timestamp, request-id, actor, rols o signatura invàlids | Arreglar autenticació; no emetre per una ruta alternativa |
| 403 | Rol d'emissió no autoritzat / restricció fiscal específica | Denegar i revisar autorització |
| 404 | Referència d'operació comercial inexistent quan s'exigeix | Revisar l'origen, no crear una factura òrfena |
| 405 | Mètode diferent de POST | Usar contracte POST |
| 409 | Nonce HMAC repetit; clau idempotent amb payload divergent; doble cobertura comercial; replay amb payment incoherent | No canviar la clau per forçar duplicació; conciliació |
| 422 | JSON sintàcticament invàlid o arrel no-objecte segons el `json_decode` d'`issue.php`; F3/R*/REDSYS/UC004 genèrics, destinatari, IVA, cèntims, camps o any invàlids | Corregir el JSON o l'origen autoritzat; no reemetre per altra via |
| 503 | Transacció no iniciada, commit no confirmat, anti-replay journal no disponible | **Conciliar abans de repetir**: mateixa clau de negoci, nou UUID HMAC |
| 500 | Fallada inesperada capturada per endpoint | Resposta genèrica sense detall; obrir incidència i conciliar |

`JsonResponse::fromThrowable` conserva el codi de `SifException` (400–599) i el missatge, mentre l'últim `catch Throwable` d'`issue.php` retorna `500 Internal server error`. Aquesta taula és de **casos observats estàticament**, no una promesa que tots els errors externs quedin exclusivament en aquests codis.

**Distinció d'estat crucial:** després d'un `503` de commit ambigu NO es pot afirmar ni èxit ni rollback; cal consultar estat per `idempotency_key`/UUID persistent, referències i registre fiscal abans de qualsevol reintent. Una pèrdua de resposta després de `200` té la mateixa obligació de recuperació idempotent.

### Identitat de replay contrastada amb el validador real

[PayloadIdempotencyValidator](../../../sif/src/Service/PayloadIdempotencyValidator.php) calcula SHA-256 d'un JSON canònic (claus d'objecte ordenades; l'ordre de llistes es conserva), després d'excloure **exactament** `request_id`, `correlation_id`, `actor_role` i `actor_type` del payload. **No exclou `created_by`**, el pagament, el destinatari, els totals ni la resta de camps comercials. Per tant, reintentar amb una nova signatura/nonce, però el mateix actor i el mateix negoci, no invalida el hash fiscal. Canviar l'actor autenticat, el destinatari o el cobrament podria donar **409** encara que el client cregui que és «la mateixa factura». Això és un comportament **implementat**, no una recomanació de canviar arbitràriament el payload. La reclamació de nonce HMAC continua separada a [InternalApiRequestRepository](../../../sif/src/Repository/InternalApiRequestRepository.php).

Quan el JSON conté `payment`, [PaymentActionAttempt::begin](../../../sif/src/Service/PaymentActionAttempt.php) escriu un esdeveniment **REQUESTED** autocommit, i [PaymentActionGateway::runStartedWithCommitHook](../../../sif/src/Service/PaymentActionGateway.php) col·loca l'esdeveniment terminal dins la transacció d'emissió. Una denegació primerenca pot conservar una traça de petició i eventual rebuig sense factura; davant commit ambigu no s'ha d'inventar un terminal `FAILED` segur. La conciliació d'aquesta traça és responsabilitat de la composició UC-086.

**Precisió d'errors contrastada a `main@70b0a5a558ba578db980a7b6a59277e11cfc337d` (02/11/2026):** la ruta no utilitza `JsonResponse::fromInput()`, sinó `json_decode($rawBody, true)` i una excepció `SifException::validation('Invalid JSON')`. Per això un JSON invàlid que s'ha pogut llegir retorna **422**, no 400. El codi **400** queda reservat al cas en què `file_get_contents('php://input')` retorna `false`. La porta HTTP i `InvoicePayloadValidator` tenen el mateix blob que al tall 29/10; aquesta nota documenta una distinció existent, no un canvi del runtime.

## 6. Transaccions, persistència i dependències

- **Abans de transacció fiscal:** autenticador registra `internal_api_request`; `PaymentActionGateway::begin` s'invoca en payload amb payment, abans de les comprovacions finals d'àmbit/policy. Una denegació pot deixar rastre de seguretat/auditoria sense haver creat factura.
- **Dins de la transacció:** validació ja feta, locks per inscripció/cobertura, SELECT idempotent FOR UPDATE, seqüència per any/sèrie, chain-state, insert factura/línies/registre/control/fiscal_queue/relacions, pagament opcional, PDF job i esdeveniments.
- **Després del commit:** treballs AEAT, PDF/QR, projecció WEB i SMTP són executats per components independents i gestionen reintents sense factures noves.
- **Esquemes:** [migració inicial SIF](../../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql), [hash idempotència](../../../sif/database/migrations/2026_09_21_000007_add_idempotency_payload_hashes.sql), [nonce HMAC](../../../sif/database/migrations/2026_09_29_000009_add_internal_api_replay_guard.sql), [outbox WEB](../../../sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_outbox.sql); [ER i estats](56-uml-estats-i-dades-2026-10-29.md).
- **Proves disponibles:** [InvoiceIssueSignedHttpTest](../../../sif/tests/Integration/InvoiceIssueSignedHttpTest.php) cobreix 405/401/403/200/409/422 en PHP loopback + MySQL sintètic, [InvoiceIssueContentionTest](../../../sif/tests/Integration/InvoiceIssueContentionTest.php) dues connexions i bloqueigs; aquests tests **no s'han executat aquí** sobre el HEAD auditat.

## 7. No aplicable i pendents

No s'exposa cap endpoint per esborrar o reescriure la factura emesa; rectificació i anul·lació es documenta a UC-005/074. La firma d'un registre NO VERI*FACTU, el protocol AEAT i les proves de QR s'han de lligar a la **modalitat i versió del SIF global**, no inventar-los en aquesta API.

**Pendents tècnics documentals:** schema JSON/OpenAPI machine-readable (si el projecte l'adopta), comprovació explícita de tots els `relations` i `payment` per cada productor, resposta d'errors en temps d'execució, proves de TLS/identitat d'entorn, MySQL8 HTTP/rollback/commit ambigu i concordança d'aquesta fitxa amb el release real. La present especificació no modifica el contracte ni activa serveis.
