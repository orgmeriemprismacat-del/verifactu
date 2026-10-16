# UC-79 · Enviar una comunicació fiscal auditable

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-079.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-079/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-079/README.md).

La comunicació fiscal necessita productor amb destinatari i contingut autoritzats; l'outbox reserva intent i confirma resultat de transport; ni el missatge ni SENT equivalen a remissió AEAT o format electrònic acceptat.

**Frontera funcional:** Hi ha 7 superfícies HTTP relacionades al tall local, amb 1 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-079 classes · contrast parcial](../../documentacio/04-casos-us/UC-079/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-079/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-079/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-079 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-079/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-079/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-079/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-079 activitats · contrast parcial](../../documentacio/04-casos-us/UC-079/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-079/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-079/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

La comunicació fiscal necessita productor amb destinatari i contingut autoritzats; l'outbox reserva intent i confirma resultat de transport; ni el missatge ni SENT equivalen a remissió AEAT o format electrònic acceptat.

**Correspondència amb la fitxa:** `UC79-FLOW-001`, `UC79-COMP-001`, `UC79-FISC-001`, `UC79-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-079.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-079.** Hi ha infraestructura de lliurament i productors específics; una comunicació fiscal necessita també destinatari i contingut autoritzats. No és una remissió de registre AEAT.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-079/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu original:** outbox posterior al commit, plantilla/versionat, destinatari, intents i resultat. **Estat [DISSENY].** Una notificació sobre factura, rectificativa, devolució o error fiscal **no és** l'enviament del registre a l'AEAT (UC-77), ni tampoc prova automàticament el lliurament d'una factura electrònica en un format/canal acordat (UC-123).

## 1. Fonts contrastades

La migració d'auditoria defineix `notification_outbox`: `UUID_NOTIFICATION`, `IDEMPOTENCY_KEY` únic, `TEMPLATE_CODE/TEMPLATE_VERSION`, `RECIPIENT_TYPE/RECIPIENT_HASH`, `PAYLOAD_JSON`, `UUID_FACTURA/UUID_PAYMENT` opcionals, estat, data de pròxim intent i correlació. `notification_delivery_attempt` conserva `UUID_NOTIFICATION`, número d'intent, canal, referència del proveïdor, estat, codi/error i dates; `UNIQUE(UUID_NOTIFICATION, ATTEMPT_NO)`. **No s'ha acreditat un `NotificationOutboxService` PHP o worker d'enviament que consumeixi aquestes taules** ni la gestió operativa completa de plantilles/permisos.

`factura.BILLING_EMAIL` és la dada de contacte fiscal de la factura; **no acredita** que aquesta adreça sigui actual o que la persona autenticada tingui dret a rebre dades d'una factura d'empresa/grup. UC-69/120/126 validen receptor i contacte, i UC-125 és el consentiment **comercial** independent: no utilitzar-lo com a permís general per revelar documents fiscals.

## 2. Fitxa funcional específica

| Pas | Contracte |
| --- | --- |
| Disparador | Referència a un **fet confirmat** (`UUID_FACTURA`, `UUID_PAYMENT`, rectificativa, incidència) i motiu d'avís. Una intenció Redsys `PENDING` no s'ha de comunicar com un ingrés confirmat. |
| Destinatari | Receptor fiscal o representant verificat, pagador quan sigui legítim, o alumne únicament per les dades/avisos permesos. En grup, l'email d'un participant no autoritza enviar-li tota la factura d'empresa. |
| Plantilla | `TEMPLATE_CODE`, `TEMPLATE_VERSION`, idioma, variables de contingut mínimes i `UUID_OPERATION/REQUEST_ID/CORRELATION_ID`. Evitar dades sensibles en assumpte, log o enllaç sense autenticació. |
| Creació | Inserir **un** outbox idempotent per fet+finalitat+destinatari; preparar-lo associat al commit del fet o en un pas recuperable amb evidència. No enviar correu **abans** de persistir la factura i després afirmar que ja està emesa si la transacció falla. |
| Enviament | Worker pendent reclama outbox, registra **cada intent** i ref de proveïdor; timeout o resposta incerta no implica que no s'hagi enviat. No duplicar comunicacions amb nous identificadors per cada retry. |
| Evidència | Separar `PENDING`, `SENT`, `FAILED` i lliurament/lectura real segons contracte del canal; enviar a un servidor de correu no prova recepció a la bústia. |
| Fiscalitat i caixa | Cap `CHARGE/REFUND`, factura nova ni registre AEAT per enviar un avís. Un correu de «devolució efectuada» exigeix prova de sortida real i referència al moviment. |

### Flux i proves

1. Un fet confirmat genera una ordre d'avís amb destinatari legitimable, plantilla versionada i clau idempotent. Si la factura és de grup/empresa, comprovar el **rol i abast de cada destinatari** abans de serialitzar `PAYLOAD_JSON`.
2. Persistir outbox i correlació; un worker **pendent** recupera l'avís només després del commit de la factura/operació. La taula SQL no constitueix un enviament efectiu fins que hi ha adaptador i worker.
3. Enviament amb `notification_delivery_attempt`, temps, codi i `PROVIDER_REF`. Si hi ha resposta amb resultat incert, consultar prova del canal/reconciliar abans de repetir un correu que podria haver arribat.
4. Si s'ha d'adjuntar factura o enllaç, derivar a UC-80/123 per autorització, document original i prova diferenciada. No adjuntar documents fiscals d'un tercer a partir del correu de la matrícula.
5. Un error de notificació crea UC-81 i reintent **del mateix outbox**, no una segona emissió o cobrament.
6. Provar: factura emesa però email falla, dos reintents concurrents, timeout després d'enviar, adreça errònia, alumne de factura d'empresa, plantilla desactualitzada, intent Redsys pendent i persona sense consentiment comercial però que rep un avís operatiu legítim sota les regles aprovades.

**Pendents:** política de legitimació de destinatari i contingut, transport, credencials, plantilla/versionat, comprovació de canal, worker i recuperació de notificacions incertes; no s'han executat tests d'enviament.

## 3. UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Gestió fiscal" as G
actor "Destinatari autoritzat" as R
actor "Proveïdor de missatgeria" as P
rectangle "SIF · comunicació fiscal" {
 usecase "UC-79\nComunicar fet fiscal auditable" as Main
 usecase "Validar fet, receptor i plantilla" as Validate
 usecase "Crear outbox idempotent" as Outbox
 usecase "Enviar i registrar intent/resultat" as Send
 usecase "UC-81\nGestionar error d'enviament" as Incident
}
G --> Main
R --> Main
P --> Send
Main ..> Validate : <<include>>
Main ..> Outbox : <<include>>
Main ..> Send : <<include>>
Incident ..> Main : <<extend>> (error)
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Gestió fiscal"]
  actor_1["Destinatari autoritzat"]
  actor_2["Proveïdor de missatgeria"]
  subgraph SIF_BOX["SIF · comunicació fiscal"]
    uc_0(["UC-79<br/>Comunicar fet fiscal auditable"])
    uc_1(["Validar fet, receptor i plantilla"])
    uc_2(["Crear outbox idempotent"])
    uc_3(["Enviar i registrar intent/resultat"])
    uc_4(["UC-81<br/>Gestionar error d'enviament"])
  end
  actor_0 --> uc_0
  actor_1 --> uc_0
  actor_2 --> uc_3
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  uc_0 -.->|include| uc_3
  uc_4 -.->|extend| uc_0
```

## 4. UML de classes — model SQL, executors pendents

```mermaid
classDiagram
class FiscalCommunicationService {
 <<DISSENY: no acreditat>>
 +schedule(fiscalEvent,recipient,template) notification
}
class NotificationOutboxRepository {
 <<DISSENY: taula SQL definida>>
 +insertOrReuse(db,message) result
 +claim(db,uuidNotification) message
}
class NotificationDeliveryAttemptRepository {
 <<DISSENY: taula SQL definida>>
 +record(db,attempt) result
}
class NotificationTransport {
 <<DISSENY: canal no acreditat>>
 +send(message) providerResult
}
FiscalCommunicationService --> NotificationOutboxRepository : plantilla/fet
FiscalCommunicationService --> NotificationDeliveryAttemptRepository : historial
FiscalCommunicationService --> NotificationTransport : enviament
```

## 5. UML de seqüència — factura confirmada i error del correu

```mermaid
sequenceDiagram
autonumber
participant I as InvoiceService [PHP]
participant N as FiscalCommunicationService [DISSENY]
participant Q as notification_outbox [SQL]
participant A as notification_delivery_attempt [SQL]
participant T as NotificationTransport [DISSENY]
participant E as Incidència UC-81
I-->>N: UUID_FACTURA confirmada després de commit
N->>N: Validar destinatari, tipus i plantilla
N->>Q: insertOrReuse(fet,destinatari,templateVersion)
Q-->>N: UUID_NOTIFICATION
N->>T: send(avís idempotent)
alt Proveïdor confirma enviament
 T-->>N: PROVIDER_REF, estat
 N->>A: Registrar intent i resposta
 N->>Q: Marcar estat de comunicació (no necessàriament recepció)
else Timeout/error
 T-->>N: Error o resultat incert
 N->>A: Registrar intent/error sense crear factura nova
 N->>E: Incidència o retry de la mateixa notificació
end
Note over N,T: Outbox i transport existeixen com a disseny SQL, no flux PHP acreditat.
```

## 6. Traçabilitat

[UC-79 original](../06-fitxes-funcionals/uc-079.md) · [UC-49 correu original](../06-fitxes-funcionals/uc-049.md) · [UC-58 outbox original](../06-fitxes-funcionals/uc-058.md) · [UC-80 accés al document original](../06-fitxes-funcionals/uc-080.md) · [UC-123 factura electrònica](uc-123-lliurar-factura-electronica.md) · [UC-125 consentiment](uc-125-consentiment-comunicacions-separat.md) · [SQL outbox/intents](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql).


</details>
