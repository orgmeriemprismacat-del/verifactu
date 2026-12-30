# UC-051 — Diccionari de persistència, unicitat i fronteres transaccionals

**Revisió:** 02/11/2026 · **Main de contrast:** [5586b5c7e4a22498408641fbe9a637043572d3d8](https://github.com/orgmeriemprismacat-del/verifactu/commit/5586b5c7e4a22498408641fbe9a637043572d3d8) · **Estat:** document tècnic candidat de [PR #1421](https://github.com/orgmeriemprismacat-del/verifactu/pull/1421). **No s'han aplicat migracions ni consultat BD real**.

Aquest annex és la lectura física/funcional dels esquemes de suport del [UML lògic](2026-10-29-uml-contrastat-post-uc086.md) i del [contracte HTTP](2026-10-29-especificacio-funcional-i-contracte-http.md). **La font definitiva és el DDL i el codi versionats**, no el dibuix ni les descripcions inferides d'una instal·lació.

## 1. Entitats i esquema comprovable

| Taula | Identitat / restriccions confirmades | Camps significatius | Propietari funcional i límit |
| --- | --- | --- | --- |
| `redsys_payment_intent` | `UUID_INTENT` PK; `UNIQUE DS_ORDER` amb índex `uq_redsys_intent_ds_order` | `IDPAG`, `SOURCE_TYPE`, `SOURCE_ID`, `EXPECTED_AMOUNT DECIMAL(12,2)`, `CURRENCY`, `TERMINAL`, `SNAPSHOT_JSON`, `STATUS`, `EXPIRES_AT` | Creat pel productor d'intents (UC-063/canal); UC-051 n'exigeix correspondència i el pot passar a REVIEW |
| `redsys_notifications` | Clau `ID` consultada per repositori; unicitat de `DS_ORDER` exigida pels preflights de release; migració additiva d'enduriment per camps signats | `DS_ORDER`, `IDPAG`, `IMPORT`, `CURRENCY_CODE`, `TERMINAL`, `RESPONSE_CODE`, `STATUS`, `RAW_PAYLOAD_JSON`, `SIGNATURE_VALID`, `SIGNATURE_VERSION`, `PAYLOAD_HASH` | Una notificació canònica per ordre; `VALIDATED`, `ERROR`, `REVIEW`. `DUPLICATE` és una qualificació de resposta del repositori, **no** un nou registre o estat persistit |
| `redsys_signed_callback_evidence` | `ID` PK; `UNIQUE(DS_ORDER,PAYLOAD_HASH)`; `DS_ORDER` col·lació binària i hash `ascii_bin` | `IMPORT DECIMAL(12,2)`, `RESPONSE_CODE VARCHAR(4)`, `SIGNATURE_VERSION`, `SIGNED_PAYLOAD_JSON JSON`, `STATUS`, `CREATED_AT DATETIME(6)` | Custòdia privada signada; `CAPTURED` o `REVIEW_REQUIRED`. **Pot existir sense intenció SIF**, perquè identifica també ordres històriques desconegudes |
| `redsys_callback_queue` | `ID` PK; `UUID_JOB` únic; `UNIQUE NOTIFICATION_ID`; FK `NOTIFICATION_ID`→notificació i `UUID_INTENT`→intenció | `STATUS` inicial `QUEUED`, `ATTEMPTS`, `AVAILABLE_AT`, `LOCKED_AT`, `LOCKED_BY`, `UUID_FACTURA`, `UUID_PAYMENT`, `RESULT_JSON` | Encolament des d'UC-051; claim, reintents, marques terminals i conciliació a UC-003/052 |
| `errors_verifactu` | `IDEMPOTENCY_KEY` consultada exactament pel repositori; no interpretar nom de taula com a emissió AEAT | `SOURCE_TYPE`, `SOURCE_ID`, `TIPUS_INCIDENCIA`, `REASON_CODE`, `ESTAT`, `DETAILS` | Incidències operatives i auditoria de recuperació; no substitueix ni crea registres d'alta/anul·lació fiscal |
| `payment_action_event` | `ID` PK, `UUID_EVENT` únic, FK opcional `UUID_PAYMENT`→`payment_transaction` | `REQUEST_ID`, `CORRELATION_ID`, `CAUSATION_ID`, `ACTION`, `RESULT`, `IS_TERMINAL`, hashes i camps d'actor/context | Auditoria transversal UC-086. **No té columna `STATUS`** al DDL contrastat; `RESULT` i `IS_TERMINAL` expressen el resultat de l'acció |
| `redsys_payment_intent_revocation` | Taula de revocació introduïda per migració d'UC-013; enllaç per `UUID_INTENT` consultat pel guard de worker | `UUID_INTENT`, relació amb estat d'intenció | Condició per impedir settlement després d'un callback admès; no és creada per UC-051 |

**Fonts SQL:** [intenció](../../../sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql), [cua](../../../sif/database/migrations/2026_06_19_000003_create_redsys_callback_queue.sql), [enduriment notificació](../../../sif/database/migrations/2026_06_19_000004_harden_redsys_notifications.sql), [journal signat](../../../sif/database/migrations/2026_10_14_000001_add_redsys_signed_callback_evidence.sql), [revocació](../../../sif/database/migrations/2026_10_12_000010_add_redsys_intent_revocation.sql) i [audit events](../../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql). Aquests fitxers són DDL **versionat**, no prova d'haver executat `SHOW CREATE TABLE` a la BD efectiva.

**Fonts de comportament:** [endpoint](../../../sif/public/api/redsys/callback.php), [classificador](../../../sif/src/Service/RedsysCallbackService.php), [repositori de notificacions](../../../sif/src/Repository/RedsysNotificationRepository.php), [repositori de cua](../../../sif/src/Repository/RedsysCallbackQueueRepository.php), [journal signat](../../../sif/src/Repository/RedsysSignedCallbackEvidenceRepository.php) i [servei de quarantena](../../../sif/src/Service/RedsysSignedCallbackReviewService.php).

## 2. Cardinalitats: diferenciar restricció real de correlació

| Relació | Naturalesa | Raó |
| --- | --- | --- |
| Intenció → notificació | Relació **aplicativa** per `DS_ORDER`; en operació normal 0..1 notificació per intenció | Una notificació signada desconeguda pot tenir journal però no una intenció. No afirmar FK `NOTIFICATION.DS_ORDER`→intent sense revisar DDL complet i instal·lat |
| Notificació → job | FK SQL real `NOTIFICATION_ID`; 0..1 job per notificació | UNIQUE `uq_redsys_callback_notification`; `ERROR` i `REVIEW` no encolen |
| Intenció → job | FK SQL real `UUID_INTENT`; una intenció per job | Job només després de recepció `VALIDATED`, no s'ha d'inferir job per qualsevol intent |
| Journal → intenció | **Correlació opcional**, no FK; N sobres diferents per `DS_ORDER` | L'evidència d'una ordre desconeguda també es conserva. El hash no és número de factura |
| Notificació → incident | **Correlació aplicativa** per clau/ordre/hash, no FK de notificació | Incident late `INCIDENT|REDSYS_LATE_AUTHORIZED|ORDER:<DS_ORDER>` o REVIEW signada `REDSYS_SIGNED_REVIEW|<DS_ORDER>|<32 hex inicials del hash>` |
| Intenció → `payment_action_event` | **Correlació per request/correlation context**, no FK d'intenció | El callback envia `DS_ORDER` com `correlation_id`; events REQUESTED/terminal tenen identitat de request pròpia |

El diagrama ER del 29/10 continua sent **lògic**. Aquest annex especifica quines arestes són clau forana real i quines són només identitat/correlació. No s'ha de generar SQL a partir del gràfic.

## 3. Transaccions, locks i invariants

| Fase | Accés a dades | Durabilitat i acció segura |
| --- | --- | --- |
| Verificar POST, paràmetres i MAC | Sense nova evidència signada de confiança | Els rebutjos de forma/signatura no són proves bancàries vàlides |
| `RedsysOrderCriticalSection::acquire` | Lock MySQL de **sessió** per `DS_ORDER` | Serialitza callback i worker del mateix ordre; sobreviu als commits intermedis |
| `archiveVerified` | BEGIN/COMMIT propi a `redsys_signed_callback_evidence` | Custòdia confirmada **abans** de començar classificació de cobrament; no és CHARGE/factura |
| Camí ordinari `PaymentActionGateway::run` | Transacció de notificació, possible job, possible incident + auditoria UC-086 | La transacció pot fer rollback i **no desfà** el commit anterior de custòdia |
| `quarantine` | BEGIN/COMMIT propi de `markReview` | Barrera `REVIEW_REQUIRED` durable, fins i tot si falla la creació/reparació posterior d'incident |
| Auditoria de quarantena | Nova transacció gateway / incidència | Una fallada de la segona fase no habilita settlement; un replay pot reparar l'incident sense downgrade |
| `RedsysOrderCriticalSection::release` | Alliberament del lock després d'obtenir resultat | Un error aquí **no es pot publicar com a èxit**; la resposta pública no és prova de reversió de commits |
| Worker posterior | `assertWorkerMaySettle` amb lock compartit | Rebutja `CANCELLED`, `REVIEW`, revocats, journal inconsistent o notificació incompatible; les cues legacy sense journal tenen tractament explícit de compatibilitat |

**Identitat i idempotència:** `DS_ORDER` es compara literalment al classificador i amb comparació binària al repositori de notificacions. L'import es compara en cèntims, igual que la moneda/terminal. Una col·lisió 1062 només es considera replay quan la notificació preexistent coincideix en els camps establerts (import, resposta, divisa, terminal, versió signatura i hash). Si el job d'una notificació repetida no existeix, **no** es fa un nou enqueue com a efecte secundari del replay.

**Concurrència entre ordres diferents:** el lock `DS_ORDER` no és un bloqueig de saldo per matrícula `IDPAG`; dues ordres distintes poden ser dues fraccions legítimes o un possible excés de cobrament. Aquests imports, compensacions, responsabilitats fiscals i locks econòmics són de les UC consumidores.

## 4. Diccionari d'identificadors i custòdia segura

- `DS_ORDER`: identificador Redsys **cas-sensitive** per a comparacions crítiques; no corregir-ne majúscules/minúscules ni substituir-lo per `IDPAG`.
- `UUID_INTENT`: intenció, no transacció bancària real.
- `PAYLOAD_HASH`: SHA-256 dels merchant parameters signats; **no** és hash de la cadena fiscal Veri*Factu.
- `SIGNED_PAYLOAD_JSON` i `RAW_PAYLOAD_JSON`: dades sensibles privades; no difondre contingut en informes, PR o UI públics.
- `UUID_JOB`: feines idempotents de cua, que encara poden fallar, reintentar o ser INCIDENT.
- `UUID_PAYMENT` i `UUID_FACTURA`: només quan el worker/handler real completa les regles del domini econòmic i fiscal; no deduir-los de `status=VALIDATED`.

## 5. Validacions pendents fora d'aquesta documentació

La precisió dels camps s'ha contrastat sobre repositori al SHA de main. **No** hi ha prova aquí d'estructura aplicada a `sif_dev` o `sif_pre`, FK efectives, SQL real sobre dues connexions, integritat del worker o Redsys sandbox. El [runbook només de lectura](2026-10-29-runbook-observabilitat-i-recuperacio.md) recull les consultes diagnòstiques i el [pla d'acceptació](2026-10-29-criteris-acceptacio-matriu-proves.md) les proves que manquen. No es promou ni s'executa cap migració.

**Qualificació:** **diccionari documentat en branca**; **validació d'esquema desplegat i QA d'entorn NO ACREDITADES**.
