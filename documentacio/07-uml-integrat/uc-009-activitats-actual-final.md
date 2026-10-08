# UC-009 · Diagrames d'activitat ACTUAL / FINAL — remetre registre fiscal a AEAT

**Data d'auditoria:** 2026-10-08  
**Branca:** `audit/uc-009-completar-pendents-2026-10-08`  
**Criteri:** cada superfície executable o prevista queda separada en ACTUAL i FINAL. Quan una pantalla no existeix, l'ACTUAL ho indica explícitament i el FINAL descriu el comportament que s'ha de construir.

## 1. Mapa de superfícies i apartats

| ID | Superfície / apartat | ACTUAL | FINAL |
| --- | --- | --- | --- |
| A09-01 | Worker fiscal CLI | Implementat per TEST i PROD gated; desplegament PRE pendent | Mateix flux + evidència, schema gate i ownership persistents |
| A09-02 | Claim d'una entrada de cua | Implementat | Fencing obligatori per claim token |
| A09-03 | Validació d'immutabilitat | Implementat | Es manté bloquejant |
| A09-04 | Enviament SOAP/mTLS | Endpoints canònics TEST/PROD; PROD sota `AeatReleaseGate` | Qualificació explícita abans d'operar PROD |
| A09-05 | Resposta ACCEPTED / WITH_ERRORS / REJECTED | Implementat | Persistència d'intent abans de tancar la cua |
| A09-06 | Error retryable | Implementat | Només errors sense resultat remot acreditat |
| A09-07 | Resultat remot incert | Abans es podia convertir en RETRY | Estat REVIEW, sense reenviament cec |
| A09-08 | Stale lock / recuperació | Implementat | Claim token invalidat en recuperar |
| A09-09 | Preflight | Implementat via CLI | També visible des del panell |
| A09-10 | Panell `/sif-registres-aeat.php` | Implementat a intranet | Mateix contracte + desplegament/rols verificats |
| A09-11 | Reconciliació manual | Implementada al panell/API | Mantenir acció protegida només sobre intent terminal REVIEW |
| A09-12 | Producció AEAT | Implementada en codi sota gate, NO-GO operatiu | Activació només després de qualificació i evidència |

---

## 2. A09-01 · Worker fiscal CLI

### ACTUAL

```mermaid
flowchart TD
    A[run-aeat-worker.php] --> B{Objectiu CLI coherent amb SIF_ENV + SIF_AEAT_MODE?}
    B -- No --> X[Abortar sense enviar]
    B -- Sí --> C{AeatPreflight ready?}
    C -- No --> X
    C -- Sí --> D{MigrationRunner schema ready?}
    D -- No --> X
    D -- Sí --> E{Abast fiscal vàlid / F3 absent?}
    E -- No --> X
    E -- Sí --> F[Construir SoapTransport TEST o PROD gated]
    F --> G[SerialWorker::runOnce]
    G --> H{GET_LOCK disponible?}
    H -- No --> I[WORKER_BUSY]
    H -- Sí --> J[Consultar head de fiscal_queue]
    J --> K{PENDING o RETRY i due?}
    K -- No --> L[WAIT / HEAD_REQUIRES_REVIEW / EMPTY]
    K -- Sí --> M[FiscalQueueProcessor::processNext]
```

### FINAL

```mermaid
flowchart TD
    A[Worker programat] --> B[Preflight obligatori]
    B --> C{Entorn qualificat?}
    C -- No --> X[Bloqueig + incidència]
    C -- Sí --> D[Lock global emissor]
    D --> E[Seleccionar head ordenat]
    E --> F[Claim + CLAIM_TOKEN]
    F --> G[Crear aeat_submission_attempt STARTED]
    G --> H[Enviar snapshot immutable]
    H --> I{Resultat}
    I -- Cert --> J[Persistir intent i registre]
    I -- Incert --> K[REVIEW + incidència + cap retry automàtic]
```

---

## 3. A09-02 · Claim, ownership i fencing

### ACTUAL abans de la correcció auditada

```mermaid
flowchart TD
    A[PENDING / RETRY] --> B[SELECT FOR UPDATE]
    B --> C[PROCESSING + ATTEMPTS + LOCKED_AT]
    C --> D[send]
    D --> E[complete WHERE ID]
    E --> F[SENT]
```

El `WHERE ID` no acreditava que el procés que completava continués sent propietari del claim.

### FINAL implementat a `main`

```mermaid
flowchart TD
    A[PENDING / RETRY] --> B[SELECT FOR UPDATE]
    B --> C[Generar CLAIM_TOKEN UUID]
    C --> D[PROCESSING + ATTEMPTS + LOCKED_AT + CLAIM_TOKEN]
    D --> E[send]
    E --> F{complete/fail conserva token?}
    F -- Sí --> G[Transició vàlida i CLAIM_TOKEN=NULL]
    F -- No --> H[STALE / ownership perdut]
    H --> I[No sobreescriure estat actual]
```

---

## 4. A09-03 · Validació d'immutabilitat

### ACTUAL / FINAL

```mermaid
flowchart TD
    A[PAYLOAD_JSON de fiscal_queue] --> B[Localitzar factura_registres per UUID + FISCAL_ORDER]
    B --> C[Comparar payload congelat]
    C --> D[Recalcular hash de cadena]
    D --> E{Coincideix?}
    E -- Sí --> F[Permetre intent AEAT]
    E -- No --> G[DEAD_LETTER]
    G --> H[FISCAL_PAYLOAD_CONFLICT]
```

Aquest flux ja és coherent amb l'objectiu FINAL i s'ha de mantenir bloquejant.

---

## 5. A09-04 · Enviament SOAP/mTLS

### ACTUAL

```mermaid
flowchart TD
    A[Payload amb snapshot aeat] --> B[XmlCodec]
    B --> C[ClientCertificate::inspect]
    C --> D[EvidenceStore::begin]
    D --> E[cURL HTTPS + mTLS]
    E --> F{HTTP 200 i SOAP correlacionable?}
    F -- Sí --> G[ResponseParser]
    F -- No --> H[AeatDeliveryUncertainException]
```

`SoapTransport` només accepta els endpoints canònics `TEST_ENDPOINT` i `PRODUCTION_ENDPOINT`; PROD exigeix `AeatReleaseGate` vàlid en construcció i es revalida abans de `send()`.

### FINAL

```mermaid
flowchart TD
    A[Entorn declarat] --> B{PRE / PROD}
    B --> C[Endpoint allowlist versionat]
    C --> D[Certificat qualificat]
    D --> E[Esquemes verificats]
    E --> F[SOAP/mTLS]
    F --> G[Evidència immutable]
    G --> H[Resultat correlacionat amb attempt UUID]
```

Producció no s'ha d'activar simplement canviant una URL.

---

## 6. A09-05 · Resposta AEAT certa

### ACTUAL corregit

```mermaid
flowchart TD
    A[Resposta correlacionada] --> B{EstadoRegistro}
    B -- Correcto --> C[ACCEPTED]
    B -- AceptadoConErrores --> D[ACCEPTED_WITH_ERRORS]
    B -- Incorrecto --> E[REJECTED]
    C --> F[aeat_submission_attempt]
    D --> F
    E --> F
    F --> G[complete amb CLAIM_TOKEN]
    G --> H[fiscal_queue=SENT]
    G --> I[factura_registres.ESTAT_AEAT]
    G --> J[factura.ESTAT_AEAT]
```

`SENT` és estat de transport; no equival a `ACCEPTED`.

---

## 7. A09-06 · Error retryable

### ACTUAL / FINAL

```mermaid
flowchart TD
    A[Error sense resultat remot acreditat] --> B[aeat_submission_attempt=FAILED]
    B --> C{ATTEMPTS < max?}
    C -- Sí --> D[RETRY + backoff]
    C -- No --> E[DEAD_LETTER]
    E --> F[Incidència i bloqueig del head]
```

Només els errors que no tenen resultat remot conegut o potencialment rebut poden entrar en aquest camí.

---

## 8. A09-07 · Resultat remot incert

### ACTUAL abans de la correcció

```mermaid
flowchart TD
    A[AEAT pot haver rebut XML] --> B[Timeout / SOAP ambigu / commit local falla]
    B --> C[catch genèric]
    C --> D[RETRY]
    D --> E[Risc de reenviament cec]
```

### FINAL implementat a `main`

```mermaid
flowchart TD
    A[AEAT pot haver rebut XML] --> B[AeatDeliveryUncertainException o resultat remot no persistible]
    B --> C[aeat_submission_attempt=UNCERTAIN o resultat ja persistit]
    C --> D[fiscal_queue=REVIEW]
    D --> E[Incidència específica]
    E --> F[HEAD_REQUIRES_REVIEW]
    F --> G[Cap reenviament automàtic]
```

---

## 8.1. A09-07b · Flow control després d'una resposta remota terminal

### ACTUAL corregit / FINAL

```mermaid
flowchart TD
    A[Resultat remot terminal] --> B{flow_wait_seconds vàlid?}
    B -- Sí --> C[Persistir espera max 60 / valor AEAT]
    B -- No --> D[Fallback 60 s]
    D --> E[requires_review=true]
    C --> F[Retornar resultat terminal]
    E --> F
    F --> G[SENT + ESTAT_AEAT terminal]
    G --> H{requires_review?}
    H -- Sí --> I[AEAT_REVIEW]
    H -- No --> J[Finalitzar]
    I --> K[Cap segon SOAP del mateix registre]
```

## 9. A09-08 · Recuperació de stale lock

### ACTUAL corregit / FINAL

```mermaid
flowchart TD
    A[PROCESSING antic] --> B{Lock global del worker disponible}
    B -- No --> C[No recuperar]
    B -- Sí --> D[recoverStaleLocks]
    D --> E[REVIEW]
    E --> F[LOCKED_AT=NULL]
    F --> G[CLAIM_TOKEN=NULL]
    G --> H[NEXT_RETRY_AT=NULL]
    H --> I[Incidència AEAT_STALE_PROCESSING]
    I --> J[HEAD_REQUIRES_REVIEW]
    J --> K[Cap segon SOAP automàtic]
```

Un procés antic no pot completar amb el token anterior i, des de la correcció 03/10, tampoc no es crea automàticament un nou intent de xarxa després de recuperar el lock. La sortida segura és `REVIEW`.

---

## 10. A09-09 · Preflight

### ACTUAL

```mermaid
flowchart TD
    A[preflight-aeat-worker.php] --> B[AeatPreflight]
    B --> C[Certificat]
    B --> D[cURL/DOM/OpenSSL]
    B --> E[Esquemes]
    B --> F[Endpoint canònic TEST/PROD + release gate]
    B --> G[EvidenceStore privat]
    A --> H[MigrationRunner inspect]
    H --> I{Schema ready?}
    I -- No --> Z[SIF_SCHEMA_NOT_READY]
    I -- Sí --> J[InvoiceTypeCoverageAuditService]
    J --> K{F3 absent / abast declarat vàlid?}
    K -- No --> Z2[F3_OUT_OF_DECLARED_SCOPE]
    K -- Sí --> L[Metrics fiscal_queue]
    L --> M[DEAD_LETTER / due / stale]
    M --> N[ready_to_send = GO final]
```

### FINAL

El mateix resultat s'ha d'exposar al panell intern en mode lectura, sense revelar secrets, paths de certificat ni contingut sensible.

---

## 11. A09-10 · Panell `intranet.prisma.cat/sif-registres-aeat.php`

### ACTUAL — baseline + hardening del PR #133

```mermaid
flowchart TD
    A[GET /sif-registres-aeat.php] --> B[Sessió intranet]
    B --> B1{Rol dins SIF_AEAT_READ_ROLES?}
    B1 -- No --> B2[HTTP 403]
    B1 -- Sí --> C[Proxy ajax/sif/sifAeat.php]
    C --> D[HMAC servidor-servidor]
    D --> E[/api/aeat/operations.php]
    E --> F[summary / list / detail / preflight]
    F --> G[Resum + cua + registre + intents + incidències]
```

### FINAL — pàgina i apartats

```mermaid
flowchart TD
    A[GET /sif/registres-aeat] --> B[Autorització servidor]
    B --> C[Resum]
    B --> D[Cua]
    B --> E[Registres fiscals]
    B --> F[Intents]
    B --> G[Incidències]
    B --> H[Preflight]
    C --> C1[PENDING / PROCESSING / RETRY / REVIEW / DEAD_LETTER]
    D --> D1[queue ID + UUID factura + fiscal order + attempts]
    E --> E1[ACCEPTED / WITH_ERRORS / REJECTED / ERROR]
    F --> F1[attempt UUID + status + hashes + timestamps]
    G --> G1[Tipus + estat + correlació]
    H --> H1[checks segurs sense secrets]
```

### Apartat «Detall d'intent»

Ha de mostrar al panell operatiu:
- `UUID_ATTEMPT`;
- número d'intent;
- estat `STARTED/FAILED/UNCERTAIN/ACCEPTED/ACCEPTED_WITH_ERRORS/REJECTED`;
- `ENVIRONMENT` de destí AEAT;
- `RELEASE_ID` quan sigui PROD;
- timestamps;
- CSV quan existeix;
- accions de reconciliació només quan la capability servidor ho permet.

El `REQUEST_HASH`, `EVIDENCE_ID`, àncores de resposta i detalls interns continuen disponibles al backend/ledger però no s'han d'exposar per defecte al navegador.

No ha de mostrar:
- password del certificat;
- clau privada;
- PAN/CVV;
- paths interns sensibles;
- XML complet sense control d'accés.

---

## 12. A09-11 · Reconciliació de REVIEW

### ACTUAL — reconciliació terminal + evidència al PR #133

La UI mostra la conciliació terminal només per un job `REVIEW` amb intent terminal remot `ACCEPTED`, `ACCEPTED_WITH_ERRORS` o `REJECTED`. El backend torna a validar el mateix `FISCAL_QUEUE_ID`, latest attempt, contracte `ENVIRONMENT/RELEASE_ID/ENDPOINT_CODE`, àncora `EVIDENCE_ID + SHA-256 + HTTP 200`, `RESPONSE_JSON`, `REQUEST_HASH`, bloqueja amb `FOR UPDATE`, regenera l'XML des del snapshot fiscal immutable i persisteix el resultat original sense cap segon SOAP. Un intent `UNCERTAIN` no entra per aquesta acció; pot usar `reconcile_evidence` només si el bundle privat complet i la metadata coincideixen.

### FINAL

```mermaid
flowchart TD
    A[Job REVIEW] --> B[Responsable fiscal autoritzada]
    B --> C[Consultar attempt + EvidenceStore + registre]
    C --> D{Resultat remot acreditable?}
    D -- ACCEPTED / WITH_ERRORS / REJECTED --> E[Persistir resultat original sense nou SOAP]
    D -- No acreditable --> F[Mantenir REVIEW]
    F --> G[Decisió manual documentada]
    E --> H[Tancar incidència]
```

La reconciliació no pot crear una factura nova ni alterar el registre fiscal immutable.

---

## 13. A09-12 · Activació de producció

### ACTUAL — release gate implementat

```mermaid
flowchart TD
    A[run-aeat-worker --send-production] --> B{SIF_ENV=production?}
    B -- No --> Z[Bloqueig sense xarxa]
    B -- Sí --> C{SIF_AEAT_MODE=production?}
    C -- No --> Z
    C -- Sí --> D{Endpoint = PROD canònic?}
    D -- No --> Z
    D -- Sí --> E[AeatReleaseGate fromConfig]
    E --> F{Flag + release id + fitxer privat coherents?}
    F -- No --> Z
    F -- Sí --> G[AeatPreflight]
    G --> H{ready?}
    H -- No --> Z
    H -- Sí --> I[Construir SoapTransport PROD + gate]
    I --> J[Abans de send: revalidar gate]
    J --> K{gate encara obert?}
    K -- No --> Z
    K -- Sí --> L[SOAP/mTLS AEAT PROD]
```

### FINAL / criteri de sortida

El flux de codi ja existeix. El FINAL no requereix una arquitectura nova, sinó acreditar:
1. CI del tall vigent;
2. configuració privada real;
3. certificat/representació vàlids;
4. preproducció AEAT TEST satisfactòria;
5. procediment rollback/incidències;
6. release id i fitxer d'aprovació;
7. evidència que el ledger d'intents conserva l'entorn real.

---

## 14. Traçabilitat d'aquesta auditoria

| Necessitat | Codi / document |
| --- | --- |
| Claim i fencing | `FiscalQueueRepository`, migració `000010` |
| Intent persistent | `AeatSubmissionAttemptRepository`, `aeat_submission_attempt` |
| Resultat remot incert | `AeatDeliveryUncertainException`, `FiscalQueueProcessor::reviewHold()` |
| Lock d'emissor | `SerialWorker` |
| Control freqüència | `FlowControlledTransport`, `aeat_worker_state` |
| SOAP/mTLS | `SoapTransport`, `ClientCertificate` |
| XML / resposta | `XmlCodec`, `ResponseParser` |
| Evidència privada | `EvidenceStore` |
| Preflight | `AeatPreflight`, `preflight-aeat-worker.php` |
| Proves | `AeatWorkflowTest`, `FiscalQueueProcessorTest`, tests AEAT unit/integració |
| Panell | Implementat a `main`; alta/configuració del menú de l'entorn pendent |

## 15. Estat de tancament

- **Documentat:** sí, inclosos ACTUAL/FINAL.
- **Implementat backend preproducció:** sí, amb fencing, ledger d'intents i REVIEW fusionats a `main`.
- **Panell web:** implementat; alta/configuració del menú de preproducció pendent.
- **Proves escrites:** sí; ampliades per intents, resultat incert, fencing, consulta operativa i reconciliació REVIEW.
- **Proves UC-009 revalidades:** el HEAD final del PR #133 va obtenir `UC-009 AEAT audit`, `SIF PHP MySQL tests` i `SIF checks` en SUCCESS; el PR #184 també va verificar el transport TEST/PROD. El HEAD #213 necessita el seu propi PASS.
- **Enviament AEAT real de preproducció:** pendent d'evidència.
- **Producció:** transport implementat sota `AeatReleaseGate`, però NO-GO operatiu.


## 16. A09-11b · Conciliació d'evidència privada

```mermaid
flowchart TD
    A[Queue REVIEW] --> B{Últim attempt UNCERTAIN?}
    B -- No --> Z[No conciliar]
    B -- Sí --> C{EVIDENCE_ID estructurat?}
    C -- No --> Z
    C -- Sí --> D[Verificar parella privada]
    D --> E{Integritat completa?}
    E -- No --> Z
    E -- Sí --> F{Entorn/mode/endpoint/release coherents amb ledger?}
    F -- No --> Z
    F -- Sí --> G[Regenerar request des snapshot]
    G --> H{Byte exact + REQUEST_HASH?}
    H -- No --> Z
    H -- Sí --> I[Parsejar response amb ResponseParser]
    I --> J{Resultat terminal vàlid?}
    J -- No --> Z
    J -- Sí --> K[UNCERTAIN -> terminal]
    K --> L[REVIEW -> SENT]
    L --> M[Resoldre incidències]
    M --> N[Operational event]
    N --> O[Sense segon SOAP]
```

**No aplica recuperació heurística:** en el worker normal `EVIDENCE_ID` es preassigna abans de xarxa i un stale `STARTED` passa a `UNCERTAIN` conservant-lo. Un `STARTED` legacy/manual sense referència inequívoca no es concilia per heurística i continua `REVIEW`.

## 17. Revalidació per pàgina i apartat — 2026-10-03

| ID | Pàgina/apartat | ACTUAL | FINAL / pendent |
| --- | --- | --- | --- |
| P-AEAT-01 | Shell `sif-registres-aeat.php` | sessió + CSRF + estructura panell | desplegar i validar accés real |
| P-AEAT-02 | Resum | JS `summary` + API + mètriques | conservar projecció sense secrets |
| P-AEAT-03 | Cua i filtre | JS `list` + filtre STATUS | validar volum/operació a preprod |
| P-AEAT-04 | Detall registre | JS `detail` + registre/intents/incidències | mantenir separació SENT/ESTAT_AEAT |
| P-AEAT-05 | Intents | attempt UUID/número/estat + entorn AEAT + release id + CSV/timestamps | evidència protegida; no exposar gate file/XML/àncores privades |
| P-AEAT-06 | Reconciliació | CSRF + HMAC + rol + hash + latest attempt | prova controlada en preproducció |
| P-AEAT-07 | Preflight modal/CLI | `AeatPreflight` + `MigrationRunner::inspect()` + `InvoiceTypeCoverageAuditService`; `schema_ready` i `declared_invoice_scope_valid` són bloquejants; CLI `ready_to_send` només és true amb GO final; diagnòstics no aplicables com `N/A` | configuració, esquema, abast fiscal i operació coherents abans d'enviar |
| P-AEAT-08 | Bridge AJAX | POST + sessió; CSRF per mutació | mantenir secrets només servidor |
| P-AEAT-09 | API operativa | read/reconcile roles fail-closed | configurar rols reals |
| P-AEAT-10 | Worker CLI | `--send-test` amb `SIF_AEAT_MODE=test` en development/test/preproduction; `--send-production` només en production + gate | planificació/operació d'entorn i CI del tall |
| P-AEAT-11 | Menu `apartats` | no acreditat a l'entorn | preflight read-only + alta idempotent |
| P-AEAT-12 | Producció | transport PROD implementat amb `AeatReleaseGate`; NO-GO operatiu | qualificació, certificat/configuració, release i evidència real |

Vegeu també [classes ACTUAL/FINAL](./uc-009-classes-actual-final.md), [seqüències ACTUAL/FINAL](./uc-009-sequencies-actual-final.md) i [auditoria/traçabilitat 03/10](./uc-009-auditoria-tracabilitat-2026-10-03.md).


## 18. A09-13 · Preassignar evidència abans de l'enviament

```mermaid
flowchart TD
    A[Queue reclamada PROCESSING] --> B[Crear UUID_ATTEMPT]
    B --> C[Crear EVIDENCE_ID únic]
    C --> D[INSERT attempt STARTED + REQUEST_HASH + EVIDENCE_ID]
    D --> E[Commit BD]
    E --> F[Passar context al transport]
    F --> G{Context vàlid?}
    G -- No --> H[No xarxa]
    G -- Sí --> I[EvidenceStore beginWithId]
    I --> J[Persistir request.xml + request.json]
    J --> K[SOAP/mTLS]
    K --> L[Resposta o incertesa]
```

En un stale `STARTED`, la recuperació fa `STARTED → UNCERTAIN` conservant `EVIDENCE_ID` abans de posar la cua en `REVIEW`.


## 19. A09-13b · Autorització del panell i mutacions

```mermaid
flowchart TD
    A[Sessió intranet] --> B{Rol READ AEAT?}
    B -- No --> C[403 abans del panell]
    B -- Sí --> D[Render shell + CSRF]
    D --> E[API HMAC]
    E --> F{Acció mutadora?}
    F -- No --> G[READ autoritzat]
    F -- Sí --> H{READ i RECONCILE?}
    H -- No --> I[403 backend]
    H -- Sí --> J[Mutació autoritzada]
    G --> K[detail capabilities.reconcile]
    K --> L{capability true?}
    L -- No --> M[No mostrar botons reconcile]
    L -- Sí --> N[Mostrar accions + CSRF]
```

## 20. A09-14 · Persistència de l'entorn de l'intent

### ACTUAL corregit al PR #213 / FINAL

```mermaid
flowchart TD
    A[run-aeat-worker selecciona mode TEST/PROD] --> B[Derivar submissionEnvironment]
    B --> C[TEST=preproduction / PROD=production]
    C --> D[Crear SerialWorker amb submissionEnvironment]
    D --> E[AeatSubmissionAttemptRepository]
    E --> F{Entorn admès?}
    F -- No --> G[Fail closed]
    F -- Sí --> H[begin attempt]
    H --> I[INSERT ENVIRONMENT = submissionEnvironment]
    I --> J[Transport]
```

**Invariant de traçabilitat:** un intent productiu s'ha de registrar com `production`; no pot quedar etiquetat com `preproduction`.

## 21. Revalidació d'activitats post-runtime — 2026-10-08

- A09-12 deixa de representar PROD com a impossible en codi: ara és release-gated i continua NO-GO operatiu.
- A09-14 cobreix el GAP09-29 i la propagació de l'entorn de destí AEAT (`preproduction|production`) fins al ledger.
- P-AEAT-10 i P-AEAT-12 queden alineats amb `SIF_AEAT_MODE` i els dos objectius CLI.
- El tancament tècnic d'aquest tall resta pendent d'una execució real del CI del HEAD #213; els jobs actuals fallen abans de crear passos. El tancament operatiu resta pendent de preproducció real.
