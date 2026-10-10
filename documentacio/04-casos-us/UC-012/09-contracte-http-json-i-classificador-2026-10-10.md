# UC-012 — Contracte AJAX JSON v1, classifier fail-closed i evidències (10/10/2026)

**Base inicial de la branca:** `main@4062a67f5fae106209a6d260a11e60f546e18e4a`. **Estat del lot:** implementat i provat localment com a codi *pur i inert*; cap writer ni pantalla connectat. **ACTUAL PRODUCCIÓ:** NO VERIFICAT. **UC-012 global:** NO-GO.

## 1. Risc real contrastat i codi previ recuperat

La PR [#450](https://github.com/orgmeriemprismacat-del/verifactu/pull/450) ja va integrar a `main` `intranet/js/uc012-claim-batch-result.js` (SHA `b10b71171e582fb537e9978b7e777ef06dcf8ada`) i 24 proves de resultats per inscripció. La PR [#430](https://github.com/orgmeriemprismacat-del/verifactu/pull/430) va documentar el problema de `length-1===i` als AJAX de FIRST, COURSE_END, FINAL i tres DEFAULTER.

A la candidata [#224](https://github.com/orgmeriemprismacat-del/verifactu/pull/224), `codi-drive/intranet-actual/ClaimLegacyMutationExecutor.php`, blob `144e8bc70c8ac5f3d8ba06c0af7849aaa7f0df38`, mètode `execute()`, **retorna un `string` legacy** (inclòs `'OK'` per `ALREADY_APPLIED`). El writer FIRST `codi-drive/intranet-actual/ajax/facturacio/updDadesPrimeraReclamacio.php` (blob `0c1461bf1db782024821aff5d09200042a698986`) fa `echo $mostrar` o `missatgeError(...)`; no produeix un rebut JSON tipat. La comprovació de `res.toLowerCase().includes('error')` del JS FIRST de #224 (blob `c3505841231e2399653f6d1c6d07e02114c79a1c`) **no és** un contracte d'èxit verificable. Cap resultat d'aquesta branca acredita producció.

## 2. Contracte proposat v1 i codi implementat ara

**Fitxers nous a `intranet/` (no a `original/` ni `codi-drive/`):**

| Fitxer | Blob SHA idèntic als fitxers provats |
| --- | --- |
| `intranet/js/uc012-claim-http-contract.js` | `f9ffd1592c1a8e185a1a79e78a67df54e20fc7ac` |
| `intranet/tests/test-uc012-claim-http-contract.js` | `6e8ace6f4c62409c3174896b9d04b3975fdb191c` |
| `intranet/tests/run-uc012-claim-http-contract.sh` | `7e0c042848a9fac1842e84d7fc3d55aa9d93551c` |

API pura de mòdul `Uc012ClaimHttpContract.classify(http, expected)`, amb `expected = {stage, inscriptionId, requestId}`, i `settleFromHttp(batch,id,http,expected)` que alimenta l'agregador de #450. `http={status,contentType,body}` **ha de provenir del writer same-origin autenticat**, no de camps editables de la pàgina. No fa crides de xarxa.

Només `status=200` + `Content-Type: application/json[; charset=utf-8]` + schema `uc012.claim-result.v1`, `stage` fix, `inscription_id` i UUIDv4 `request_id` exactament correlacionats, sense claus alienes, permet considerar cap resultat com a explícit:

- `CONFIRMED` es classifica `confirmed` **només si** inclou quatre UUIDv4 no buits (`uuid_case`, `uuid_event`, `uuid_notification`, `uuid_delivery_attempt`) i `event_result=APPLIED`, `delivery_status=SENT`. **SENT és un estat declarat pel servidor, no prova de lliurament a la bústia.** En futures PR el servidor haurà de derivar-ho d'un *read-back* autoritatiu de case/event/outbox/attempt, mai del JSON del client.
- `NO_ACTION` es classifica `rejected` **només** amb `reason=BLOCKED_BEFORE_MUTATION` i `no_side_effects=true`; una comprovació del servidor ha d'acreditar absència de tota mutació. **No** aplicar aquest resultat a errors després de reservar intent, enviar SMTP o fer commit parcial.
- Qualsevol altra situació, inclosos HTML `OK`, 204/409/500, timeout, error desconegut, 2xx sense contracte, `REQUESTED`, `FAILED`, `SENDING`, event amb identitat diferent, claus extra o `ALREADY_SENT`, es classifica **`ambiguous`**, sense retry automàtic ni èxit global.

**Exemple de resposta JSON de disseny, NO de servidor desplegat:**

```json
{
  "schema": "uc012.claim-result.v1",
  "stage": "FIRST",
  "inscription_id": "42",
  "request_id": "00000005-0000-4000-8000-000000000005",
  "result": "CONFIRMED",
  "evidence": {
    "uuid_case": "00000001-0000-4000-8000-000000000001",
    "uuid_event": "00000002-0000-4000-8000-000000000002",
    "uuid_notification": "00000003-0000-4000-8000-000000000003",
    "uuid_delivery_attempt": "00000004-0000-4000-8000-000000000004",
    "event_result": "APPLIED",
    "delivery_status": "SENT"
  }
}
```

## 3. UML del lot ACTUAL desenvolupat vs FINAL no implementat

```mermaid
classDiagram
    class Uc012ClaimHttpContract {
      +classify(http,expected) Result
      +settleFromHttp(batch,id,http,expected) Snapshot
    }
    class Uc012ClaimBatchResult {
      +create(ids) Batch
    }
    class Batch {
      +settle(id,status) Snapshot
      +snapshot() Snapshot
    }
    Uc012ClaimHttpContract --> Batch : integració pura provada
    Uc012ClaimBatchResult --> Batch
```

```mermaid
sequenceDiagram
    actor Operador
    participant UI as Pantalla (PENDENT)
    participant Ajax as Writer JSON protegit (PENDENT)
    participant SIF as Lectura case/event/outbox (PENDENT)
    participant Contract as UC012 HTTP classifier (IMPLEMENTAT PUR)
    participant Batch as UC012 batch tracker (#450)
    Operador->>UI: Confirma selecció congelada
    UI->>Batch: create(ids)
    UI->>Ajax: POST requestId + CSRF de main
    Ajax->>SIF: Lectura autoritativa després del resultat (FUTUR)
    SIF-->>Ajax: event APPLIED / delivery SENT o ambigu
    Ajax-->>UI: JSON v1 amb evidència correlacionada (FUTUR)
    UI->>Contract: classify(status,contentType,body,expectativa fiable)
    Contract->>Batch: settle(id,confirmed/rejected/ambiguous)
    Batch-->>UI: snapshot; allConfirmed només amb tots confirmats
    Note over Ajax,SIF: No existeix aquest endpoint tipat integrat a main
```

## 4. Proves realment executades

Execució local **Node v22.16.0**, `node --check` de component i fitxer de test correctes; `bash intranet/tests/run-uc012-claim-http-contract.sh` — **43 tests / 43 PASS / 0 FAIL**, codi Git blob exacte als SHA anteriorment indicats. També s'ha comprovat l'exposició global de navegador en `vm` de Node (no E2E).

Cobertura: MIME, status, esquema, claus exactes, UUID de petició/case/event/outbox/attempt, fase, inscripció, bloqueig sense mutació, falsos resultats HTML, objectes amb prototip inesperat, rebuig de respostes contradictòries i integració pura amb `Uc012ClaimBatchResult`. Les **24 proves de #450** són resultats històrics independents, no sumats com a prova HTTP en aquesta PR.

| Gate | Prova d'acceptació | Estat |
| --- | --- | --- |
| UC12-HTTP-01 | Parser fail-closed JSON i correlació de petició | **43 PASS locals** |
| UC12-HTTP-02 | Resposta tipada implementada en els sis writers | **PENDENT** |
| UC12-HTTP-03 | Guard real fase fixa + `IntranetMutationCsrf` de main | **PENDENT** |
| UC12-HTTP-04 | Read-back durable case/event/outbox/attempt, SMTP ambigu | **PENDENT** |
| UC12-HTTP-05 | MySQL 8 controlat, replays i factures compartides | **PENDENT** |
| UC12-HTTP-06 | Navegador, concurrència, E2E i evidència de producció | **PENDENT** |

## 5. Compatibilitat i decisions de merge

El lot **no canvia** cap SQL, PHP, API, CSS, formulari, minificat, writer, migració, feature flag, outbox, SMTP o flux desplegat. No pretén reconstruir `sif/`: el model canònic de reclamacions encara està bloquejat per les migracions incompatibles de #140 i #224, amb #337/#393 com a reparacions candidates. Cal resoldre aquests gates abans de fer que un writer emeti `CONFIRMED`.

**Decisió:** component reusable independent, fusionable si no hi ha conflictes i els SHA provats coincideixen; **UC-012 completa NO-GO** fins a la integració backend i proves E2E.