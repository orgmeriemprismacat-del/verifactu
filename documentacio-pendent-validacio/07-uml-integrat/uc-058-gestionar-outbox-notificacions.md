# UC-58 · Gestionar l'outbox de notificacions i els reintents

<!-- detailed-flow-139:2026-10-16 -->
## Contrast detallat del flux · DESENVOLUPAT / FINAL

**Tall:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** CODI_PARCIAL.

claim bloqueja ordre, comprova estat i venciment i crea intent SENDING només des de PENDING; SENDING/FAILED exigeixen revisió; complete només tanca el claim coincident; cancelPending no cancel·la missatge en vol ni ja enviat.

**Correspondència amb la fitxa:** `UC58-FLOW-001`, `UC58-COMP-001`, `UC58-FISC-001`, `UC58-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-058.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Límit concret observat:** SENDING i FAILED no es reintenten automàticament. complete comprova el claim; SENT reflecteix accepted aportat pel caller, no lectura humana.

### Classes · fragment DESENVOLUPAT contrastat

![UC-058 Classes - fragment DESENVOLUPAT 16/10/2026](../../documentacio/04-casos-us/UC-058/uml/04-classes-desenvolupat-revisio-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-058/uml/04-classes-desenvolupat-revisio-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-058/uml/04-classes-desenvolupat-revisio-2026-10-16.mmd)

### Seqüència · fragment DESENVOLUPAT contrastat

![UC-058 Seqüència - fragment DESENVOLUPAT 16/10/2026](../../documentacio/04-casos-us/UC-058/uml/05-sequencia-desenvolupat-revisio-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-058/uml/05-sequencia-desenvolupat-revisio-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-058/uml/05-sequencia-desenvolupat-revisio-2026-10-16.mmd)

### Activitats · fragment DESENVOLUPAT contrastat

![UC-058 Activitats - fragment DESENVOLUPAT 16/10/2026](../../documentacio/04-casos-us/UC-058/uml/06-activitats-desenvolupat-revisio-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-058/uml/06-activitats-desenvolupat-revisio-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-058/uml/06-activitats-desenvolupat-revisio-2026-10-16.mmd)

**FINAL:** els requisits de canals, permisos i comportaments que no apareixen en aquest fragment continuen al disseny anterior, sense promocionar-los a implementats. Els diagrames anteriors s’obren com a antecedent, no com la seqüència DESENVOLUPAT d’aquest tall.

<!-- /detailed-flow-139 -->

<details>
<summary>Text i UML anteriors conservats · tall històric / requisits FINAL</summary>


<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-058.** claim, cancelPending i complete ja existeixen amb registre d'intents. Queda superada la negació general del motor; això no prova entrega SMTP ni idempotència externa després d'un resultat incert.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-058/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu del catàleg:** missatge persistent, retries, plantilla, destinatari i resultat auditables. **Estat [DISSENY].** UC-43 planifica avisos; UC-49 compon un correu concret; UC-79 decideix una comunicació fiscal; **UC-58 és el mecanisme de lliurament persistent i idempotent**, no un altre emissor de factures o cobrador.

## Evidència de l'esquema

La migració d'auditoria defineix `notification_outbox` amb `UUID_NOTIFICATION`, `IDEMPOTENCY_KEY` **únic**, `TEMPLATE_CODE/VERSION`, `RECIPIENT_TYPE/HASH`, `PAYLOAD_JSON`, `UUID_FACTURA/UUID_PAYMENT` opcionals, `STATUS`, `NEXT_ATTEMPT_AT`, `SENT_AT` i correlació. `notification_delivery_attempt` conserva `ATTEMPT_NO`, `CHANNEL`, `PROVIDER_REF`, resultat i errors, amb unicitat per notificació+número d'intent. **Revalidació 2026-09-30:** ja existeix `NotificationOutboxRepository`; UC-015 l'utilitza per fer `enqueue` idempotent de PACK i UC-014 incorpora `CoursePaymentNotificationService` per crear `COURSE_PAYMENT_CONFIRMED` després de la projecció llegada del cobrament CURS. Continua **no acreditat** el worker/transport PHP que reclami, enviï, reintenti i completi aquestes files; tampoc hi ha contracte de locks/lease implementat per a aquest outbox. No afirmar que l'enviament està implementat només perquè existeixen el SQL i l'enqueue.

## Fitxa funcional específica

| Etapa | Regla i risc |
| --- | --- |
| Encolar | Comanda només **després de persistir el fet** que justifica el missatge: factura emesa, cobrament real, canvi acadèmic confirmat o avís elegible. Clau idempotent per fet+plantilla/versió+destinatari+finalitat; si una mateixa clau arriba amb `PAYLOAD_JSON` o destinatari diferents, **conflicte**, no reús silenciós. |
| Destinatari | Identitat i permís verificats **abans de serialitzar** dades fiscals al payload. Conservar hash del destinatari no protegeix el contingut de `PAYLOAD_JSON` si s'hi copien NIF, token o dades de tercers. |
| Reclamar | Worker pendent reclama una notificació vencida amb bloqueig/lease i numeració d'intent atòmics, garantint que dos workers no envien alhora el mateix job; `NEXT_ATTEMPT_AT` existeix, però **no s'ha acreditat columna LOCKED_AT ni protocol de claim** a `notification_outbox`. |
| Enviar | Usar plantilla/versionat congelats i canal autoritzat, registrar intent amb `PROVIDER_REF`, inici i final; no guardar credencials ni secret d'enllaç de pagament. `SENT` és resultat del canal segons contracte, **no prova universal de recepció/lectura**. |
| Reintentar | Davant error recuperable, backoff/limitat i **mateix `UUID_NOTIFICATION`**. Davant timeout després d'un possible enviament, conciliar referència del proveïdor o usar idempotència del canal si està disponible abans d'un reenviament. La política de màxims, dead-letter i reclamació de locks és pendent. |
| Cancel·lar | Si el deute ja està pagat, el token ha caducat, el responsable ha canviat o l'avís acadèmic és obsolet, cancel·lar **la notificació pendent**, no la factura o el cobrament original. Preservar els intents ja efectuats. |
| Separacions | Reenviar email no crea `CHARGE/REFUND`, no crea `factura_registres`, no reexecuta UC-01 i no altera `ESTAT_AEAT`. Error de comunicació és UC-81 i reintent de missatge, no segona emissió fiscal. |

### Flux objectiu i proves

1. El productor UC-43/49/79 crea un event d'outbox amb factura/pagament **ja confirmats**, destinatari permès i plantilla/versió. Si productor i outbox són a transaccions/BDs diferents, definir outbox durable o saga idempotent **pendent**, no afirmar atomicitat inexistents.
2. El worker reclama un job elegible en estat pendent/retry, reserva una numeració d'intent única i verifica que l'avís segueix essent aplicable quan depèn de saldo/estat canviant.
3. Crida el transport amb clau/correlació; registra la resposta exacta a `notification_delivery_attempt`. No marcar «llegit» perquè el proveïdor retorna `SENT`.
4. En error, desa causa i reintenta la mateixa notificació segons política, amb control de concurrència i possibles resultats incerts. En cancel·lació, deixa traça i no envia un avís caducat.
5. Provar: dos workers pel mateix UUID, reús de clau amb payload distint, pagament executat abans d'un recordatori, timeout després d'enviament, fallada BD després de transport, URL documental revocada i notificació de grup a alumne no autoritzat.

**Pendents:** worker/claims i locks, idempotència de productor entre BDs, passarel·la d'email, política de retries, cancel·lació d'avis obsolets, proveïdor i traça efectiva d'intents. No s'han executat proves de lliurament.

### Revalidar avís abans d'enviar-lo: factura prèvia, pagament i canvi de responsable

**La plantilla no és una fotografia eterna de l'estat econòmic.** A PrisMa, una factura d'empresa pot emetre's abans de cobrar i rebre després transferència, fraccions, canvi de participant o modificació del responsable de contacte. Un avís de **pagament pendent** encolat abans d'un `CHARGE` real pot haver quedat obsolet quan el worker el reclama. Revalidar l'estat de la **factura i l'import exigible**, la cobertura per inscripció, la URL activa i el destinatari autoritzat **abans de l'enviament**; cancel·lar o substituir l'avís pendent segons la política, sense tocar la factura ni els intents de correu ja completats.

**Fet de negoci confirmat vs disponibilitat del fitxer.** La creació de la factura i la del PDF/QR són fases separades: el productor pot preparar una notificació informativa amb `UUID_FACTURA` després del commit, però una notificació amb **adjunt o accés documental** no és lliurable fins que UC-55/78 acrediti bytes/hash i UC-80 autoritzi l'accés. Quan falla PDF, reintentar el job de document; quan falla el transport d'email, recuperar **la mateixa `UUID_NOTIFICATION`**. Cap dels dos retries no genera factura fiscal, `CHARGE` o una segona cadena de registres.

**Accés de grup i token revocat.** El correu del responsable `entitats_resp.CORREU` és una dada de contacte, no un permís fiscal implícit; vincular tipus de destinatari, autorització de receptor/representació i identificador exacte del document. Si un participant surt del grup, s'ha anul·lat una URL individual o s'ha canviat la responsabilitat de pagament després d'encuar un missatge, revalidar-ne **l'abast** abans d'enviar-lo. Un token documental o de pagament caducat no s'ha d'incloure en un email sortint; un correu enviat abans de revocar-lo continua essent un intent històric, no s'esborra de l'auditoria.

**Resposta del proveïdor vs lliurament.** `notification_delivery_attempt` és l'esquema previst per guardar intent/canal/resultat, però no hi ha worker SIF acreditat que en faci el seguiment. Un `SENT` local o l'acceptació del servidor de correu **no acredita** que l'empresa l'hagi rebut, obert o descarregat el PDF. Presentar aquests estats de manera independent, amb la font efectiva de cada evidència, i no declarar «document lliurat» només per completar la cua.

### Proves addicionals de cancel·lació i dependència documental (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| OB-58-01 | Recordatori pendent i factura pagada abans de l'enviament | Cancel·lar/actualitzar l'avís obsolet sense segon CHARGE. |
| OB-58-02 | Email amb document, PDF encara PENDING | Esperar artefacte verificat; la factura segueix emesa. |
| OB-58-03 | Canvia el responsable de l'empresa abans de reclamar el job | Revalidar receptor/contacte i permisos, no enviar a adreça antiga per defecte. |
| OB-58-04 | Es revoca un token després d'encuar notificació | No enviar URL caducada/revocada; registrar cancel·lació del missatge pendent. |
| OB-58-05 | Timeout del proveïdor després d'un possible email real | Historial per intent i revisió abans d'enviament duplicat. |
| OB-58-06 | Worker marca SENT sense confirmació de recepció del destinatari | Mostrar «enviat pel canal», no «rebut/llegit/descàrrega acreditada». |

## UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Productor de comunicacions" as P
actor "Worker d'enviament" as W
actor "Operador d'incidències" as O
rectangle "SIF · outbox persistent" {
 usecase "UC-58\nGestionar outbox de notificacions" as Main
 usecase "Inserir/reutilitzar ordre idempotent" as Insert
 usecase "Reclamar missatge i reservar intent" as Claim
 usecase "Enviar i persistir resposta del proveïdor" as Deliver
 usecase "Reintentar o cancel·lar ordre pendent" as Retry
}
P --> Main
W --> Main
O --> Retry
Main ..> Insert : <<include>> (productor)
Main ..> Claim : <<include>> (worker)
Main ..> Deliver : <<include>> (worker)
Retry ..> Main : <<extend>> (error o obsolescència)
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Productor de comunicacions"]
  actor_1["Worker d'enviament"]
  actor_2["Operador d'incidències"]
  subgraph SIF_BOX["SIF · outbox persistent"]
    uc_0(["UC-58<br/>Gestionar outbox de notificacions"])
    uc_1(["Inserir/reutilitzar ordre idempotent"])
    uc_2(["Reclamar missatge i reservar intent"])
    uc_3(["Enviar i persistir resposta del proveïdor"])
    uc_4(["Reintentar o cancel·lar ordre pendent"])
  end
  actor_0 --> uc_0
  actor_1 --> uc_0
  actor_2 --> uc_4
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  uc_0 -.->|include| uc_3
  uc_4 -.->|extend| uc_0
```

## UML de classes

```mermaid
classDiagram
class NotificationOutboxService {
 <<DISSENY: no acreditat>>
 +enqueue(event,recipient,template) result
 +cancelObsolete(uuidNotification) result
}
class NotificationOutboxRepository {
 <<PARCIAL: enqueue implementat>>
 +enqueue(db,message) notification
 +findByIdempotencyKey(db,key) notification
}
class NotificationDeliveryAttemptRepository {
 <<DISSENY: taula SQL definida>>
 +record(db,attempt) result
}
class NotificationTransport {
 <<DISSENY: transport no acreditat>>
 +send(notification) providerResult
}
class NotificationWorker {
 <<DISSENY: worker no acreditat>>
 +processNext() result
}
NotificationOutboxService --> NotificationOutboxRepository : ordre/estat
NotificationWorker --> NotificationOutboxRepository : claim
NotificationWorker --> NotificationTransport : enviar
NotificationWorker --> NotificationDeliveryAttemptRepository : intents
```

## UML de seqüència — timeout amb resposta remota incerta

```mermaid
sequenceDiagram
autonumber
actor P as Productor
participant O as NotificationOutboxService [DISSENY]
participant DB as notification_outbox [SQL]
participant W as NotificationWorker [DISSENY]
participant A as notification_delivery_attempt [SQL]
participant T as NotificationTransport [DISSENY]
P->>O: enqueue(fet confirmat,destinatari,plantilla)
O->>DB: INSERT idempotent o conflicte si payload distint
W->>DB: claimDue() amb exclusió de workers [pendent]
DB-->>W: UUID_NOTIFICATION i ATTEMPT_NO reservat
W->>T: send(ordre,correlació)
alt Resposta coneguda
 T-->>W: PROVIDER_REF i estat
 W->>A: Guardar intent i resultat
 W->>DB: Marcar estat de l'ordre
else Timeout després d'una possible entrega
 T-->>W: Resultat incert
 W->>A: Guardar error i intent
 W->>DB: Programar revisió/retry del mateix UUID
 W->>T: Consultar ref externa abans de reenviar si és possible
end
Note over O,T: No hi ha worker PHP acreditat ni es pot inferir recepció de l'estat SENT.
```

## Traçabilitat

[UC-58 original](../06-fitxes-funcionals/uc-058.md) · [UC-43 recordatoris](uc-043-gestionar-notificacions-recordatoris.md) · [UC-49 correu](uc-049-enviar-factura-document-avis-correu.md) · [UC-79 comunicació fiscal](uc-079-comunicacio-fiscal-auditable.md) · [UC-81 incidències](uc-081-cicle-complet-incidencia.md) · [DDL notification_outbox/delivery_attempt](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql).

## Addenda transversal UC-77 — alertes de dead-letter i rebuig fiscal (disseny pendent)

UC-77 ha de crear **un event durable d'alerta**, no presumir que UC-58 ja ha enviat un correu. Davant una DLQ per intents esgotats o un rebuig fiscal definitiu, l'alerta es correlaciona amb el mateix `fiscal_queue.ID`, registre, `UUID_FACTURA`, incidència UC-81, causa i resultat extern efectiu. Clau idempotent proposada: `FISCAL_ALERT|<queue_id>|<incident_id>|<event_kind>` (definir normalització/versió i tractament de canvis de destinatari abans d'implementar-la). Una nova reclamació del mateix job o una recuperació del productor no ha de crear alerts duplicades; un fet fiscal nou sí que pot tenir alerta pròpia.

Quan la incidència, la transició DLQ i l'outbox es poden gravar a la mateixa BD/transacció, s'han de confirmar conjuntament; si algun pas pertany a un sistema diferent, cal un event durable recuperable i productor idempotent. Una fallada de notificació no reenvia el registre fiscal ni esborra la incidència. Destinataris, permisos i plantilla es resolen abans de posar informació fiscal al payload i es revaliden abans del lliurament.

**Traça:** [UC-77 · R-77-02 i proves UC77-OUT-10](uc-077-operar-enviament-aeat-retry-dead-letter.md#7-fitxa-específica-ampliada-integritat-del-payload-congelació-i-dlq) · [UC-81](uc-081-cicle-complet-incidencia.md). L'esquema d'outbox existeix però la producció automàtica d'aquestes alertes i el worker de lliurament són pendents.

</details>
