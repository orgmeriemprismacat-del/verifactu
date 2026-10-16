# UC-77 · Operar l'enviament AEAT, els reintents i el dead-letter

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-077.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-077/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-077/README.md).

El procés fiscal conserva inici/intents/resultats i separa errors recuperables d'incertesa; la recuperació d'enviament incert necessita evidència/conciliació abans de tornar a invocar transport.

**Frontera funcional:** Hi ha 1 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-077 classes · contrast parcial](../../documentacio/04-casos-us/UC-077/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-077/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-077/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-077 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-077/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-077/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-077/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-077 activitats · contrast parcial](../../documentacio/04-casos-us/UC-077/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-077/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-077/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

### Cobertura dels sis tipus

| Tipus | Contrast d’aquest lot |
| --- | --- |
| Classes | Signatures i dependències tipades dels components citats, no model complet de domini. |
| Seqüència | Contracte de fragment amb mètode/línia citats, no call graph exhaustiu. |
| Activitats | Síntesi del flux i frontera de permisos; branques/pàgines completes pendents. |
| Casos d’ús | Objectiu/actors de l’antecedent conservats; rols efectius només on hi ha evidència a la matriu. |
| Estats | Estats anteriors continuen com a antecedent o FINAL; no se certifica que tots tinguin writer/transició executables. |
| Components | Fonts PHP/HTTP concretes a la matriu; una dependència no acredita un adaptador de canal complet. |

<!-- /graphics-pages-129 -->

<details>
<summary>Antecedent íntegre anterior al contrast gràfic: consultar-ne el tall i els pendents</summary>

<!-- detailed-flow-139:2026-10-16 -->
## Contrast detallat del flux · DESENVOLUPAT / FINAL

**Tall:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** CODI_PARCIAL.

El procés fiscal conserva inici/intents/resultats i separa errors recuperables d'incertesa; la recuperació d'enviament incert necessita evidència/conciliació abans de tornar a invocar transport.

**Correspondència amb la fitxa:** `UC77-FLOW-001`, `UC77-COMP-001`, `UC77-FISC-001`, `UC77-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-077.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-077.** Existeix persistència d'intents i gestió d'estats d'enviament. Un resultat incert exigeix conciliació i evidència; no és equivalent a error recuperable qualsevol.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-077/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu de la fitxa original:** persistir cada intent i resposta/CSV/error, reintentar de manera segura i convertir errors no recuperables en incidències. **Estat original: [DISSENY/BLOQUEJANT].** El repositori té una cua i un processador PHP reals; la integració definitiva amb l'AEAT, el circuit de revisió d'enviament incert i la traça SQL **per intent** no s'han d'inferir d'aquests components.

## 1. Implementació contrastada

`FiscalQueueProcessor::processNext()` reclama una entrada amb `FiscalQueueRepository::claimNext()` dins de `TransactionRunner`, envia el `PAYLOAD_JSON` mitjançant `AeatTransport::send()` i només admet `ACCEPTED`, `ACCEPTED_WITH_ERRORS` o `REJECTED` amb resposta estructurada. `FiscalQueueRepository::complete()` fixa `fiscal_queue.STATUS=SENT`, escriu `XML_PAYLOAD`, `AEAT_RESPONSE_JSON`, `ESTAT_AEAT` i `DATE_SENT` al **registre fiscal del mateix `fiscal_order`**, i actualitza `factura.ESTAT_AEAT`. Per tant, **`SENT` no vol dir `ACCEPTED`**: la resposta pot ser `REJECTED`.

Si el transport o el processament fallen, `fail()` posa `RETRY` amb ajornament exponencial o `DEAD_LETTER` en esgotar `maxAttempts` (per defecte 3); aquest últim cas marca `ESTAT_AEAT=ERROR`. `recoverStaleLocks()` retorna a `RETRY` un job que quedava a `PROCESSING`; el processador no pot garantir per si sol que un enviament remot **no s'hagués completat** abans de perdre la resposta.

**Límit especialment important:** `SoapTransport` està restringit pel constructor a `TEST_ENDPOINT` de preproducció; exigeix `payload['aeat']`, genera XML, usa certificat de client i `EvidenceStore` privat per a petició/resposta/errors. `EvidenceStore` pot guardar fitxers per intent, però `FiscalQueueRepository` **no escriu actualment cap fila a `aeat_submission_attempt`**. Aquesta taula existeix al SQL amb `FACTURA_REGISTRE_ID`, `FISCAL_QUEUE_ID`, número d'intent, entorn, hash, estat, HTTP, codi i CSV; falta acreditar-ne el writer i la correlació amb les evidències privades.

### Actualització v2 contrastada amb `main`: comprovació immutable **ja executable**, orquestració externa encara pendent

A `main`, `FiscalQueueProcessor::processNext()` crida `FiscalQueueRepository::assertImmutablePayload(db,item,new PayloadIdempotencyValidator())` **després de reclamar el job i abans de `AeatTransport::send()`**. El repositori recupera el `PAYLOAD_JSON` de `factura_registres` pel parell `UUID_FACTURA+fiscal_order`, comprova que el payload JSON de la cua coincideixi amb la còpia congelada amb `PayloadIdempotencyValidatorInterface::assertMatches()` i recalcula `HASH_FACT` amb `HashCalculator` i `HASH_FACT_ANT`. Si el payload o la cadena no coincideixen, `integrityFailure()` crida `rejectIntegrity()`, passa el job a `DEAD_LETTER`, obre `errors_verifactu` amb tipus `FISCAL_PAYLOAD_CONFLICT` i **no crida el transport**.

**Frontera de la garantia:** no s'ha afegit una consulta d'estat remot AEAT ni un token/propietari del `claim`; un lock recuperat pot representar un intent anterior encara actiu. `rejectIntegrity()` filtra `ID` i `STATUS=PROCESSING`, no un token d'intent. `complete()` i `fail()` continuen actualitzant la fila per `ID` sense fencing. El processador encara inclou errors de `complete()` al mateix `catch` de `send()`; una resposta AEAT real ja rebuda pot acabar al camí de `RETRY/DEAD_LETTER` local. El validador **no garanteix recepció externa, no consulta BD directament, no genera un CSV i no prova integració productiva**.

**Contracte real de la interfície:** [`PayloadIdempotencyValidatorInterface` a `main`](https://github.com/orgmeriemprismacat-del/verifactu/blob/main/sif/src/Contract/PayloadIdempotencyValidatorInterface.php) només exposa `calculateHash(array|string): string` i `assertMatches(array|string,storedHash): void`; la consulta a BD és del repositori fiscal, **no existeixen** `storeHash(operationId,...)`, `validate(operationId,...)` ni `IdempotencyMismatchException` com a contracte acreditat. `HASH_FACT` és la petjada fiscal encadenada; `IDEMPOTENCY_PAYLOAD_HASH` de `factura` és per comparar la **petició d'emissió** al reús d'UC-01; `PAYLOAD_HASH` opcional de `fiscal_queue` és una altra dada i **no és un requisit implementat per a la comprovació actual**, que contrasta directament cua versus registre immutable.

**Proves del repositori localitzades, no executades en aquesta revisió:** `PayloadIdempotencyFlowTest::testFiscalQueueTamperingIsQuarantinedWithoutSending()` i `testFiscalRecordTamperingIsQuarantinedWithoutSending()`. Cal executar-les amb BD i afegir proves de carreres entre workers, corrupció simultània de fonts, resposta remota incerta i fallada de commit després de SOAP. Vegeu també [UC-09](uc-009-remetre-registre-aeat.md) i [UC-54](uc-054-operar-cua-fiscal-respostes.md).

## 2. Regles funcionals específiques

| Fet | Contracte |
| --- | --- |
| Job original | `fiscal_queue.ID` + `UUID_FACTURA` + `fiscal_order` identifiquen el registre que s'envia. Un reintent de transport **no crea** una nova `factura`, `factura_registres` ni numeració. |
| Reclamació concurrent | Lock de la fila durant `claimNext()` i increment d'`ATTEMPTS`. Provar dos workers i crash entre petició SOAP i persistència de resposta. |
| Resposta remota | Separar transport fallit/incert, rebutjat, acceptat amb errors i acceptat. `SENT` expressa que `complete()` ha acabat, **no una acceptació**. No barrejar l'estat AEAT del registre amb el cobrament. |
| Traça de cada intent | **DISSENY PENDENT:** emplenar `aeat_submission_attempt` per enviament, vincular hash i prova privada real, conservar codi/CSV i temps sense desar secrets o contrasenya de certificat. L'`ATTEMPTS` agregat de la cua no equival a la història detallada. |
| Dead-letter | Immobilitzar reintents automàtics esgotats, crear expedient UC-81 i decidir si consultar l'estat del registre remot abans de **retransmetre el mateix payload**. No crear una subsanació només perquè ha fallat la xarxa. |
| Entorn i versió | Configuració i endpoints qualificats abans de producció (UC-38/39/83). Que `AeatPreflight::check()` retorni `ready=true` comprova prerequisits locals, **no** una acceptació de l'AEAT. |

### Flux, alternatives i proves

1. L'emissor UC-01 o els executors UC-75/76 creen **un registre fiscal i un job** en la mateixa operació local, abans de qualsevol enviament.
2. El worker reclama el job, obté `fiscal_order` del payload i **ja executa** `assertImmutablePayload()` contra la còpia de `factura_registres` i la petjada encadenada abans de sortir a xarxa; **pendent** crear una fila durable d'intent abans de l'enviament i una guarda de propietat del claim.
3. Si arriba resposta coherent, es persisteix sobre **el mateix registre**. Amb `ACCEPTED_WITH_ERRORS` o `REJECTED`, el job també pot quedar `SENT`: cal obrir classificació/incidència pel contingut de la resposta, no tractar-lo com un error de connexió que es reintenta a cegues.
4. Davant un timeout, resposta SOAP amb error o lock recuperat, comprovar evidència i eventual estat remot abans del reintent quan el resultat sigui incert. El PHP actual aplica backoff i recuperació de lock, **no acredita una consulta remota de deduplicació**.
5. Quan s'esgoten intents, conservar factura i registre, exposar error, responsable i traça per UC-81; el reprocessament manual i criteri de reobertura del dead-letter són pendents.
6. Provar: cua amb dos workers, transport `REJECTED` amb job `SENT`, timeout després d'acceptació remota, crash després de SOAP i abans del commit, resposta no parsejable, `PAYLOAD_JSON` invàlid, dead-letter i recuperació de lock. **No s'han executat proves en aquesta revisió.**

### 2.1. Historial de cada intent i recuperació de resposta externa incerta

**Una cua no és l'historial d'intents.** `fiscal_queue.ATTEMPTS` compta reclamacions, però no conserva necessàriament **per cada intent** quan s'ha preparat l'XML, hash, entorn, identificador de transport, resposta/CSV ni motiu precís de fallada. La migració de `aeat_submission_attempt` preveu aquest vincle, però el `FiscalQueueRepository` inspeccionat actualitza només cua i registre i **no insereix una fila en aquesta taula**. `EvidenceStore` pot guardar evidències privades de l'intent: cal enllaçar-les a l'ID real del job i `FISCAL_ORDER`, sense assumir que el fitxer físic es reconcilia automàticament amb el SQL.

**Punt de tall entre BD i xarxa.** La reclamació `PROCESSING` i el completat `SENT` són dues transaccions locals diferents, amb `AeatTransport::send()` entremig. En una pèrdua de connexió o caiguda després d'enviar, `recoverStaleLocks()` pot retornar la tasca a `RETRY` **sense** consultar abans el servidor extern. Cal diferenciar `NO_ENVIAT_ACREDITAT`, `RESULTAT_INCERT` i `RESPOSTA_PERSISTIDA` com a **classificacions operatives proposades**, no enums actuals; abans de transmetre de nou una petició incerta, revisar evidència, identitat fiscal i possibilitats de consulta/verificació remota del mateix registre.

**DEAD_LETTER no autoritza una altra alta.** Quan s'esgoten els intents, `fail()` marca la cua `DEAD_LETTER` i el registre/factura en estat `ERROR` local. La factura i el registre original **continuen existint**. Una persona autoritzada ha de recuperar l'event original i decidir reobertura/consulta o cas de correcció fiscal separat, evitant tant una nova emissió `issueInvoice()` com una subsanació automàtica inventada. L'«error» local no és per si mateix una resposta de rebuig de l'AEAT.

### 2.2. Proves d'evidència per intent (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| AF-01 | Timeout després que el servidor hagi rebut el registre | Mateix UUID/fiscal_order i evidència d'incertesa abans de decidir retransmissió. |
| AF-02 | Procés mor després de SOAP i abans de complete() | Reconciliar resposta/evidència; no crear una altra factura o registre. |
| AF-03 | Dos intents d'un mateix job tenen resultat extern diferent | Historial distingit per intent i investigació, sense sobreescriure la prova anterior. |
| AF-04 | DEAD_LETTER sense resposta remota acreditada | Incidència i recuperació controlada del mateix registre, no segona alta. |
| AF-05 | Job SENT + registre REJECTED | Classificació de rebuig, no reintent de xarxa automàtic per la mateixa causa. |

## 3. UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Worker AEAT" as W
actor "Gestió fiscal" as G
actor "AEAT (entorn qualificat)" as A
rectangle "SIF · tramesa fiscal" {
 usecase "UC-77\nProcessar registre fiscal en cua" as Main
 usecase "Reclamar job amb lock" as Claim
 usecase "Enviar i conservar prova de l'intent" as Send
 usecase "Registrar resposta del mateix registre" as Result
 usecase "Classificar dead-letter/incertesa" as Incident
}
W --> Main
A --> Send
G --> Incident
Main ..> Claim : <<include>>
Main ..> Send : <<include>>
Main ..> Result : <<include>>
Incident ..> Main : <<extend>> (error o dubte)
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Worker AEAT"]
  actor_1["Gestió fiscal"]
  actor_2["AEAT (entorn qualificat)"]
  subgraph SIF_BOX["SIF · tramesa fiscal"]
    uc_0(["UC-77<br/>Processar registre fiscal en cua"])
    uc_1(["Reclamar job amb lock"])
    uc_2(["Enviar i conservar prova de l'intent"])
    uc_3(["Registrar resposta del mateix registre"])
    uc_4(["Classificar dead-letter/incertesa"])
  end
  actor_0 --> uc_0
  actor_2 --> uc_2
  actor_1 --> uc_4
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  uc_0 -.->|include| uc_3
  uc_4 -.->|extend| uc_0
```

## 4. UML de classes — efectiu i proposat

```mermaid
classDiagram
class FiscalQueueProcessor {
 <<PHP existent>>
 +processNext() array
 +processBatch(limit) array
 +recoverStaleLocks(seconds,now) int
}
class FiscalQueueRepository {
 <<PHP existent a main>>
 +assertImmutablePayload(db,item,validator) void
 +rejectIntegrity(db,item,message) void
 +claimNext(db,maxAttempts) array
 +complete(db,item,aeatStatus,response,requestXml) void
 +fail(db,item,error,maxAttempts,nextRetryAt) string
 +recoverStaleLocks(db,lockedBefore) int
}
class AeatTransport {
 <<Contracte PHP>>
 +send(payload) array
}
class SoapTransport {
 <<PHP existent: TEST_ENDPOINT>>
 +send(fiscalPayload) array
}
class EvidenceStore {
 <<PHP existent: fitxers privats>>
 +begin(request,metadata) string
 +response(id,response,httpStatus) void
 +failure(id,code) void
}
class AeatSubmissionAttemptRepository {
 <<DISSENY: taula SQL definida, writer no acreditat>>
 +record(db,attempt) result
}
FiscalQueueProcessor --> FiscalQueueRepository : job/estat
FiscalQueueProcessor --> AeatTransport : enviar
SoapTransport ..|> AeatTransport
SoapTransport --> EvidenceStore : petició/resposta
FiscalQueueProcessor ..> AeatSubmissionAttemptRepository : traça per intent pendent
class PayloadIdempotencyValidatorInterface {
 <<PHP a main: contracte pur, sense BD>>
 +calculateHash(payload) string
 +assertMatches(payload,storedHash) void
}
class PayloadIdempotencyValidator {
 <<PHP a main: SHA-256 de JSON canonic o bytes>>
 +calculateHash(payload) string
 +assertMatches(payload,storedHash) void
}
class HashCalculator {
 <<PHP a main: petjada fiscal encadenada, no hash petició>>
 +calculate(payload,previousHash) string
}
PayloadIdempotencyValidator ..|> PayloadIdempotencyValidatorInterface
FiscalQueueRepository --> PayloadIdempotencyValidatorInterface : assertImmutablePayload amb còpia fiscal
FiscalQueueRepository --> HashCalculator : validar HASH_FACT
class FiscalPayloadIntegrityVerifier {
 <<DISSENY PENDENT: política estesa, NO el guard bàsic actual>>
 +verifyClaimOwnershipAndSources(job,lease) result
}
class FiscalIncidentCoordinator {
 <<DISSENY PENDENT: UC-81>>
 +openOrReuse(job,reason) result
}
class FiscalAlertOutboxProducer {
 <<DISSENY PENDENT: UC-58>>
 +enqueueOnce(incident,job) result
}
FiscalQueueProcessor --> FiscalQueueRepository : assertImmutablePayload abans de send [PHP main]
FiscalQueueProcessor ..> FiscalPayloadIntegrityVerifier : propietat de claim i fonts ampliades [PENDENT]
FiscalQueueProcessor ..> FiscalIncidentCoordinator : DLQ/rebuig/integritat
FiscalIncidentCoordinator ..> FiscalAlertOutboxProducer : alerta durable
```

## 5. UML de seqüència — contracte objectiu i diferències respecte del PHP actual

**SEQUÈNCIA MIXTA:** la comprovació de payload/registre i quarantena d'integritat marcada `[PHP main]` ja existeix; les altres accions `[pendent]` són disseny i no esdevenen implementades per aparèixer al diagrama. El registre fiscal i la cua es creen prèviament i es confirmen en una transacció local; la crida externa AEAT es fa després del commit.

```mermaid
sequenceDiagram
    autonumber
    actor O as Operador autoritzat
    participant U69 as Confirmació snapshot (UC-69) [parcial]
    participant EM as Emissor SIF (UC-01/75/76) [existent/parcial]
    participant DB as BD SIF
    participant W as FiscalQueueProcessor [existent]
    participant V as FiscalQueueRepository + PayloadIdempotencyValidator [PHP main]
    participant T as AeatTransport [existent]
    participant A as AEAT
    participant I as Gestió incidències (UC-81) [pendent]
    participant N as Outbox (UC-58) [pendent]
    O->>U69: Confirmar receptor, imports i versió
    U69-->>EM: Snapshot fiscal confirmat [contracte objectiu]
    EM->>DB: BEGIN, desar factura/registre encadenat i job<br/>amb PAYLOAD_JSON fiscal [PAYLOAD_HASH de cua opcional, no usat pel guard main]
    DB-->>EM: COMMIT de registre i job [PHP existent; camp PAYLOAD_HASH de cua no acreditat com a font del guard]
    Note over DB,W: Cap petició de xarxa abans del commit local.
    W->>DB: claimNext() amb lock, ATTEMPTS = ATTEMPTS + 1 [existent]
    DB-->>W: Job PROCESSING, identificador, registre, payload i hashes
    W->>V: assertImmutablePayload(db,job,PayloadIdempotencyValidator) [PHP main]
    V->>DB: Llegir factura_registres per UUID_FACTURA + fiscal_order; contrastar PAYLOAD_JSON i HASH_FACT
    alt Hash absent, diferent, registre discordant o altra execució completada
        V-->>W: SifException/conflicte d'integritat [PHP main]
        W->>DB: rejectIntegrity() -> DEAD_LETTER del mateix job [PHP main]
        W->>I: IncidentRepository.open(FISCAL_PAYLOAD_CONFLICT) [PHP main, sense gestió completa]
        W->>N: Registrar una alerta idempotent, quan pertoqui [pendent]
    else Mateix registre i payload íntegre
        V-->>W: Validació de còpia fiscal i hash encadenat correcta [PHP main]
        W->>DB: Persistir inici intent a aeat_submission_attempt [pendent]
        W->>T: send() amb el mateix payload [existent]
        T->>A: Petició fiscal segons contracte d'integració
        alt Resposta fiscal ACCEPTED
            A-->>T: Resposta estructurada d'acceptació
            T-->>W: ACCEPTED, dades de resposta
            W->>DB: Guardar resposta i evidència, job SENT [complete() existent, detall intent pendent]
        else ACCEPTED_WITH_ERRORS
            A-->>T: Resposta estructurada amb errors
            T-->>W: ACCEPTED_WITH_ERRORS, dades de resposta
            W->>DB: Guardar resposta, job SENT [existent]
            W->>I: Obrir classificació i seguiment, si requereix actuació [pendent]
        else REJECTED formal
            A-->>T: Rebuig estructurat del registre
            T-->>W: REJECTED amb codi i detall
            W->>DB: Conservar resposta definitiva i historial [complete() existent]
            W->>DB: Job SENT amb registre REJECTED [PHP main]; revisió/DLQ diferenciada [PENDENT]
            W->>I: Obrir incidència fiscal UC-81 [pendent]
            W->>N: Encolar alerta idempotent UC-58 [pendent]
        else Timeout, 5xx o resultat desconegut
            T-->>W: Error o resposta indeterminada
            W->>DB: Registrar intent i classificar incertesa [pendent]
            alt Es pot acreditar que no s'ha enviat i ATTEMPTS < maxAttempts
                W->>DB: RETRY, NEXT_RETRY_AT amb backoff [backoff existent]
            else Resultat remot incert
                W->>I: Conciliar evidències i estat remot abans de retransmetre [pendent]
                W->>DB: Retenir job per verificació sense segona alta [pendent]
            else ATTEMPTS >= maxAttempts
                W->>DB: DEAD_LETTER, immobilitzar retries [existent]
                W->>I: Crear o reutilitzar incidència UC-81 [pendent]
                W->>N: Desar alerta de l'error a l'outbox UC-58 [pendent]
            end
        end
    end
    Note over I,N: Incidència i outbox han de ser durables i deduplicables.<br/>Si no es poden registrar, cal una recuperació garantida, no donar l'alerta per enviada.
```

## 6. Traçabilitat

[UC-77 original](../06-fitxes-funcionals/uc-077.md) · [UC-75 anul·lació](uc-075-crear-registre-anullacio.md) · [UC-76 subsanació](uc-076-crear-registre-subsanacio.md) · [UC-81 incidència original](../06-fitxes-funcionals/uc-081.md) · [FiscalQueueProcessor](../../sif/src/Service/FiscalQueueProcessor.php) · [FiscalQueueRepository](../../sif/src/Repository/FiscalQueueRepository.php) · [SoapTransport](../../sif/src/Aeat/SoapTransport.php) · [EvidenceStore](../../sif/src/Aeat/EvidenceStore.php) · [Migració de traça d'intents](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql).

## 7. Fitxa específica ampliada: integritat del payload, congelació i DLQ

**Estat mixt:** el guard previ d'integritat de cua/registre/hash encadenat **és PHP existent a `main`**; la política completa de hash de cua versionat, propietat del worker, conciliació remota, historial SQL per intent, alertes i entorn productiu continua pendent. Ni una classe existent ni una prova definida acrediten un desplegament o enviament real. Aquesta secció concreta els punts de la fitxa original sense substituir les observacions de la secció 1.

| Camp | Contracte UC-77 |
| --- | --- |
| Actor principal | `FiscalQueueProcessor` (worker programat); gestió fiscal autoritzada actua només a les excepcions. |
| Disparador | Job `fiscal_queue` creat per l'emissor i confirmat amb el seu registre fiscal. |
| Precondicions | UC-69 ha confirmat i versionat el snapshot quan correspongui; l'emissor ha confirmat **en la mateixa transacció local** factura/registre encadenat/job; `UUID_FACTURA`, `fiscal_order`, hash fiscal i hash del payload original són coherents; credencials i entorn de UC-38 verificats. La integració actual no acredita encara tot el contracte de confirmació UC-69 ni l'ús del hash de cua. |
| Entrades | `fiscal_queue.ID`, `UUID_FACTURA`, `IDEMPOTENCY_KEY`, `PAYLOAD_JSON`, `PAYLOAD_HASH` opcional de cua per a la política futura (el guard PHP actual usa la còpia immutable de `factura_registres` i `HASH_FACT`), identificador de registre/`fiscal_order`, estat i número d'intents, certificat/configuració de transport. |
| Èxit | Petició del mateix registre amb payload íntegre, resultat fiscal interpretat i resposta/evidència vinculades al registre i a l'intent; sense modificar la fotografia fiscal original ni crear una altra factura. |
| Sortides excepcionals | RETRY només en error recuperable amb reintent segur; resultat remot incert en revisió; conflicte d'integritat bloquejat; rebuig definitiu classificat; o DEAD_LETTER amb incidència i alerta persistides. |
| Prohibicions | No regenerar `PAYLOAD_JSON` des de dades vives, no calcular un nou hash com a nova “veritat” després de detectar discrepància, no generar una segona alta perquè hi ha timeout, rebuig o DLQ, ni fer una subsanació automàtica per un error purament de transport. |

### 7.1. Tres regles transversals exigibles

**R-77-01 · Integritat del payload i idempotència.** El guard **PHP main** contrasta la cua amb el `PAYLOAD_JSON` de `factura_registres` i recalcula la petjada encadenada **després de `claimNext()` i abans de cada `send()`**. Com a extensió **pendent**, congelar també un `PAYLOAD_HASH` de cua amb representació/versió definides (bytes exactes o JSON canònic, sense barrejar procediments) i comparar-lo contra una font independent fiable. Contrastar també la identitat (`UUID_FACTURA`, `fiscal_order`, tipus ALTA/ANUL·LACIÓ) i el payload del registre de referència; comparar hashes en temps constant quan correspongui. La petjada d'encadenament `HASH_FACT` no es pot substituir pel hash del job. El camp opcional `PAYLOAD_HASH` de `fiscal_queue` existeix al model previst, però el control **actual de `main` no depèn de la seva presència**: `assertImmutablePayload()` compara el payload de cua amb el `PAYLOAD_JSON` immutable de `factura_registres` i recalcula `HASH_FACT` sobre aquesta font. La versió/historificació de l'empremta de cua i la detecció de corrupció simultània de totes dues fonts queden pendents de disseny/prova; no classificar automàticament els jobs històrics amb aquest camp nul com a integritat fallida. Una coincidència de hash no substitueix el control de concurrència, l'estat terminal ni la correlació de reintents amb un eventual enviament extern ja acceptat.

**R-77-02 · Política DLQ i incidència.** `maxAttempts = 3` representa **tres reclamacions de job com a màxim** (una inicial + dues possibles reclamacions addicionals), no garanteix tres enviaments efectius: el guard d'integritat pot bloquejar una tasca després de reclamar-la, abans del SOAP. Comprovar `ATTEMPTS < maxAttempts` per reprogramar un altre enviament i `ATTEMPTS >= maxAttempts` per a exhauriment; `attempts++` s'efectua en reclamar el job, no dues vegades. Per errors inequívocament temporals, aplicar `min(3600, 60 * 2^(ATTEMPTS-1))` segons els valors per defecte del PHP actual. Un rebuig formal **definitiu** requereix guardar primer la resposta funcional i la seva evidència, classificar el registre i passar-lo a revisió `DEAD_LETTER` segons la política objectiu, obrir o reutilitzar incidència UC-81 i generar un **event** d'alerta idempotent a UC-58. No confondre `SENT` de transport amb acceptació AEAT: actualment `complete()` deixa `SENT` fins i tot amb `REJECTED`; la nova política i transició encara no estan implementades. `ACCEPTED_WITH_ERRORS` requereix classificació de les incidències concretes, no DLQ automàtica indiscriminada. No es pot afirmar que l'alerta s'hagi enviat perquè existeix una fila a l'outbox. L'entrada DLQ és la fila original de `fiscal_queue` amb `STATUS=DEAD_LETTER`; una cua física nova és opcional i no està acreditada.

**R-77-03 · Congelació i frontera transaccional.** UC-69 resol la **confirmació funcional** del snapshot abans d'emetre, mentre UC-01/75/76 persisteixen la fotografia fiscal immutable, la cadena i el job amb el seu hash de contingut dins una transacció local única. El worker només pot reclamar feina després del `COMMIT`. La xarxa/AEAT i l'enviament del correu es fan **fora** d'aquesta transacció; no prometre atomicitat de la BD amb AEAT ni amb el proveïdor de notificacions. Un canvi fiscal posterior exigeix el cas legal/fiscal adequat (UC-74/75/76) i mai un `UPDATE` silenciós del payload ja confirmat. La implementació existent confirma registre+job en l'emissió, i `main` contrasta cua/registre/petjada abans de cada `send()`, però la confirmació versionada prèvia d'UC-69 i una empremta pròpia de cua versionada continuen pendents.

### 7.2. Flux i alternatives verificables

1. **Emissió confirmada.** Rebre el snapshot autoritzat de UC-69, crear el registre amb hash fiscal i serialitzar un payload estable. En la mateixa transacció local, desar registre, `PAYLOAD_JSON` i job; l'empremta específica de cua és una extensió pendent, no prerequisit del guard de `main`. Fer commit abans d'activar el worker.
2. **Reclamació concurrent.** Reservar el job elegible i augmentar una sola vegada `ATTEMPTS`; tornar a comprovar estat terminal i identitat fiscal. Registrar inici d'intent a `aeat_submission_attempt` abans de la xarxa (writer pendent).
3. **Verificació prèvia.** Recalcular hash segons la versió definida; comparar amb hash inicial i còpia fiscal de confiança. Per discrepància del payload o de `HASH_FACT`: **cap enviament**, `rejectIntegrity()` a `DEAD_LETTER` i `IncidentRepository::open()` ja executables a `main`. Un camp opcional `PAYLOAD_HASH` de cua nul no implica per si sol fallida al guard actual; ampliar la política de versions exigeix una migració i proves específiques, no “reparar” modificant el job.
4. **Enviament i resposta.** Fer `send()` del mateix contingut. Interpretar resultat fiscal real (`ACCEPTED`, `ACCEPTED_WITH_ERRORS`, `REJECTED`), conservar resposta, referències/CSV quan realment constin, XML i dades de l'intent. HTTP 200 només indica èxit de transport HTTP.
5. **Rebuig definitiu.** Registrar resposta funcional, classificar causa i entrar al circuit DLQ/UC-81/UC-58 sense alterar el registre ni executar immediatament UC-76; la correcció/subsanació s'ha de determinar pel cas fiscal real.
6. **Fallada temporal o incertesa.** Un error inequívocament anterior a l'enviament pot generar RETRY segons límit i backoff. Timeout, 5xx, caiguda post-SOAP o recuperació de lock **no acrediten** que AEAT no hagi rebut l'alta: retenir/reconciliar evidència i estat remot abans d'un eventual reenviament del mateix registre. Exhaurit el límit, passar a `DEAD_LETTER`, obrir incidència i crear alerta persistent.
7. **Consistència d'alertes.** Estat DLQ, creació/deduplicació d'incidència i inserció de notificació han de tenir transició durable o mecanisme de compensació idempotent. Si fallen UC-81 o UC-58, registrar un pendent recuperable; no marcar com a complet un circuit d'alerta parcial.

### 7.3. Transicions d'estat (contracte objectiu, no enums acreditats)

| Condició | Cua fiscal | Estat de resposta fiscal | Incidència i notificació |
| --- | --- | --- | --- |
| Job íntegre, pendent i elegible | `PENDING/RETRY → PROCESSING` | Sense resposta nova | Traça d'intent. |
| Resposta `ACCEPTED` | `PROCESSING → SENT` | `ACCEPTED` | Desar evidència; sense alerta automàtica. |
| `ACCEPTED_WITH_ERRORS` | `PROCESSING → SENT` | `ACCEPTED_WITH_ERRORS` | Classificar els errors que requereixin actuació. |
| Rebuig formal definitiu | `PROCESSING → DEAD_LETTER` **[pendent]** | `REJECTED` i resposta original conservada | UC-81 i event d'alerta UC-58. |
| Error recuperable, enviament descartat i intents disponibles | `PROCESSING → RETRY` | Sense acceptació inferida | Backoff i intent individual. |
| Resultat remot indeterminat | Revisió/bloqueig **[pendent]** | `UNKNOWN` operatiu, no inventar resposta AEAT | Conciliació UC-81 abans de retransmetre. |
| `ATTEMPTS >= maxAttempts` sense resolució | `PROCESSING → DEAD_LETTER` | Estat local d'error, diferenciat de rebuig AEAT | UC-81 i outbox UC-58. |
| Payload de cua/registre o `HASH_FACT` no coincideixen | `PROCESSING → DEAD_LETTER` **[PHP main]** via `rejectIntegrity()` | No enviar ni declarar rebuig extern | `IncidentRepository::open(FISCAL_PAYLOAD_CONFLICT)` [PHP main]; gestió completa i alerta UC-58 pendents. |

### 7.4. Proves d'acceptació pendents (no executades)

| ID | Escenari | Evidència/criteri de pas |
| --- | --- | --- |
| UC77-INT-01 | Alterar el payload JSON fiscal de la cua després de congelar-lo, mantenint intacte el registre original | **PHP main** ha de rebutjar abans de `send()` via `assertImmutablePayload`, passar a DEAD_LETTER i obrir incidència FISCAL_PAYLOAD_CONFLICT; prova definida al repositori, no executada aquí. |
| UC77-INT-02 | `PAYLOAD_HASH` opcional de cua nul en una feina històrica | La comprovació PHP `main` contrasta igualment cua amb `factura_registres` i `HASH_FACT`; no declarar fallida només per columna nullable, i provar per separat el futur hash versionat. |
| UC77-IDEM-03 | Dos workers reclamen el mateix job | Un únic claim efectiu; no duplicar factura, registre, ordre fiscal o petició concurrent. |
| UC77-IDEM-04 | Crash després de SOAP i abans de guardar la resposta | Registre/UUID intactes; resposta incerta reconciliada abans de qualsevol reenviament. |
| UC77-DLQ-05 | Tres reclamacions amb fallades temporals acreditadament anteriors al transport | Màxim tres claims amb els valors per defecte; dos ajornaments i DEAD_LETTER al tercer; el cicle complet UC-81/outbox UC-58 continua pendent. |
| UC77-DLQ-06 | Resposta funcional `REJECTED` amb HTTP 200 | No marcar ACCEPTED; preservar rebuig i derivar a revisió; no reintentar cegament ni subsanar automàticament. |
| UC77-DLQ-07 | `ACCEPTED_WITH_ERRORS` | Guardar resultat independent d'HTTP; classificar, sense rebuig genèric o segona alta. |
| UC77-TX-08 | Rollback entre registre i inserció de job/hash | Cap job publicat per un registre no confirmat; cap crida externa. |
| UC77-TX-09 | Crash després del commit i abans del claim | Job íntegre recuperable amb hash original i mateix registre. |
| UC77-OUT-10 | Cau la inserció a l'outbox després del dead-letter | Pendent d'alerta recuperable i deduplicable; no declarar alerta enviada. |
| UC77-TRC-11 | Reprocessament manual autoritzat d'una DLQ | Identificador, registre, payload i cadena originals, historial d'intents i decisió documentada; permisos comprovats al servidor. |

### 7.5. Matriu mínima d'implementació i traçabilitat

| Contracte | Codi/dada del repositori | Diferència que s'ha de tancar |
| --- | --- | --- |
| R-77-01 | [`FiscalQueueProcessor` a `main`](https://github.com/orgmeriemprismacat-del/verifactu/blob/main/sif/src/Service/FiscalQueueProcessor.php); [`FiscalQueueRepository::assertImmutablePayload()`](https://github.com/orgmeriemprismacat-del/verifactu/blob/main/sif/src/Repository/FiscalQueueRepository.php); `factura_registres.PAYLOAD_JSON/HASH_FACT`; `fiscal_queue.PAYLOAD_JSON` | **JA IMPLEMENTAT a `main`:** compara còpia fiscal i hash encadenat abans de `send()`; pendents versions de hash de cua, fencing del claim, consulta remota i traça SQL per intent. |
| R-77-02 | `FiscalQueueProcessor::failure()`, `FiscalQueueRepository::fail()/complete()`, `aeat_submission_attempt` | Distingir error incert/rebuig formal, persistir cada intent, coordinar DLQ amb UC-81/UC-58 i deduplicar alertes. |
| R-77-03 | UC-69; `InvoiceService::issueInvoice()`; `InvoiceRepository::createInvoiceGraph()`; `TransactionRunner` | Confirmació funcional versionada del snapshot i hash de cua en el mateix commit d'emissió; proves rollback/crash. |
| Incidències | `IncidentRepository`, `errors_verifactu`, `sif_incident_action`; UC-81 | Escriptor/assignació automàtica i recuperació d'alertes fallides. |
| Notificacions | `notification_outbox`, `notification_delivery_attempt`; UC-58 | Productor d'alerta fiscal, worker d'enviament i política idempotent; distingir encolar i lliurar. |

**No verificat en aquesta revisió:** execució de proves PHP/MySQL, una conciliació remota AEAT de resultats incerts, la integració de DLQ amb el cicle complet d'incidències/outbox, i el desplegament del guard de `main` a `pay.prisma.cat`. El guard bàsic és codi inspeccionat a `main`, no una garantia de producció. El codi PHP existent tampoc es modifica amb aquesta actualització documental.


</details>
