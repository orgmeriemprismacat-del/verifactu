# UC-43 · Gestionar notificacions i recordatoris des de la intranet

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-043.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-043/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-043/README.md).

El productor específic decideix missatge segons política; NotificationOutboxRepository insereix/reutilitza ordre; claim/complete governen lliurament posterior. Planificar recordatori no acredita SMTP ni crea cobrament.

**Frontera funcional:** Hi ha 6 superfícies HTTP relacionades al tall local, amb 1 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-043 classes · contrast parcial](../../documentacio/04-casos-us/UC-043/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-043/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-043/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-043 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-043/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-043/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-043/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-043 activitats · contrast parcial](../../documentacio/04-casos-us/UC-043/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-043/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-043/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

El productor específic decideix missatge segons política; NotificationOutboxRepository insereix/reutilitza ordre; claim/complete governen lliurament posterior. Planificar recordatori no acredita SMTP ni crea cobrament.

**Correspondència amb la fitxa:** `UC43-FLOW-001`, `UC43-COMP-001`, `UC43-FISC-001`, `UC43-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-043.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-043.** Planificar recordatoris i lliurar missatges són etapes diferents; ja hi ha productors específics. L'outbox no acredita per si sola la política de quan correspon recordar.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-043/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu del catàleg:** avisos operatius amb destinatari, moment, estat i motiu; no confondre'ls amb l'emissió de factura, el cobrament o una comunicació comercial autoritzada per una altra finalitat. **Estat [DISSENY].** UC-43 decideix **què i quan recordar**; UC-58 gestiona el lliurament tècnic d'una ordre persistent.

## Evidència de l'esquema i del PHP

`notification_outbox` està definida a SQL amb `IDEMPOTENCY_KEY` únic, `TEMPLATE_CODE/VERSION`, `RECIPIENT_TYPE/HASH`, `PAYLOAD_JSON`, factura/pagament opcionals, `STATUS`, `NEXT_ATTEMPT_AT` i correlació. `notification_delivery_attempt` conserva intents i resultat de canal. **No s'ha acreditat** al PHP SIF un planificador complet de recordatoris, un lector d'elegibilitat, ni un worker que executi aquestes dues taules. La presència de `BILLING_EMAIL` o `CORREU` llegat **no acredita** que aquell contacte sigui el destinatari legítim d'un recordatori de deute de grup.

## Fitxa funcional específica

| Classe d'avís | Condició i contingut |
| --- | --- |
| Recordatori de pagament | Derivar el pendent real de factura/assignacions i titularitat del pagador, **no** només de `A_PAGAR` ni d'una intenció TPV `PENDING`. Si una empresa paga el grup, no enviar automàticament a cada alumne una reclamació sobre el total de l'empresa. |
| Canvi acadèmic | L'estat de matrícula/edició i la confirmació d'un trasllat o baixa han de ser reals; si l'acció està pendent a Moodle, la plantilla no ha d'afirmar «baixa completada». |
| Document/factura disponible | Confirmar `UUID_FACTURA`, permisos del destinatari i fitxer real abans d'incloure un enllaç UC-80. `factura_documents.CREATED` sola no prova que el PDF físic estigui disponible. |
| Avisos comercials | La decisió UC-125 per finalitat/canal és **independent** de la matrícula i d'un avís operatiu; no usar un recordatori de curs per subscriure implícitament l'alumne a promocions. |
| Recurrència | Definir finestra, cadència, límit de reenvios, no enviament per deute saldat/cancel·lat i clau idempotent per fet+finalitat+destinatari+període. **La política de freqüències i límits no està acreditada** al SIF actual. |

### Flux objectiu

1. Gestió configura motiu, destinatari autoritzat i data de recordatori; un scheduler **pendent** revisa deute/estat acadèmic/documental actual abans de crear cada comunicació.
2. Distingir alumne, pagador i receptor; validar identitat i contacte vigents. No serialitzar informació d'una factura d'empresa al `PAYLOAD_JSON` adreçat a un participant sense autorització.
3. Crear una ordre idempotent a l'outbox **després del commit del fet** o des d'una consulta acreditada del deute actual; UC-58 en fa la tramesa. Si el saldo es liquida abans del venciment programat, cancel·lar o revalidar l'avís pendent.
4. El panell mostra `SCHEDULED/PENDING/SENT/FAILED` **com a estats funcionals proposats**, no com a enum ja implementat. Distingir «ordre programada», «proveïdor accepta l'enviament» i «destinatari l'ha rebut» segons el canal.
5. Reintentar **el mateix avís lògic** quan el transport falla; una incidència del correu no crea factura nova, `CHARGE` ni modificació acadèmica.

**Proves:** pagament fet just abans d'un recordatori, grup empresa, email compartit, canvi d'edició encara pendent de Moodle, token documental caducat, dues tasques programades simultànies, canvi de consentiment comercial i timeout de canal després d'enviar.

### Recordatoris de deute del llegat, pròrrogues i canvi d'estat abans de l'enviament

**Punts del llegat que originen un avís.** El procediment d'intranet identifica les rutes de `primera-reclamacio`, `reclamacio-final` i `morosos`, i les consultes `cnsCursosRecordarPag`, `cnsAlumnesRecordarPag`, `cnsRegBaixesSegonaSetnaba`, `cnsAlumnClaimPag`, `cnsAlumnClaimEntMoros` i les variants d'alumnes morosos amb o sense certificat. Els camps `reclamat/data_reclamacio/pag_observacions` són **seguiment administratiu antic**, no una fila `notification_outbox` ni evidència de recepció de correu. El servei `ClaimPaymentService` només registra el cobrament real d'una reclamació sobre una factura existent: **no programa ni envia els avisos** d'aquestes pantalles.

**Revalidar en el moment que surt el missatge.** Entre el càlcul de `cnsAlumnesRecordarPag` i l'enviament poden arribar una transferència `UUID_PAYMENT`, un callback Redsys en cua, una pròrroga UC-96, una baixa amb decisió econòmica pendent o una nova responsabilitat de pagament per factura d'empresa. Abans de cada enviament, rellegir factura real, assignacions, cobrament extern incert, estat acadèmic, venciment aprovat i titular/contacte de la comunicació; si l'objectiu de l'avís ha canviat, **cancel·lar o reformular** la notificació pendent, no repetir una plantilla antiga. Si el cobrament s'ha confirmat però encara falla el resum llegat, reparar UC-47/53 i no reclamar de nou pel valor antic de `PAGAMENT`.

**Distingir pagar de poder entrar al curs.** PrisMa documenta que **no s'ha de bloquejar l'accés a una via de pagament d'una persona morosa**; això no determina automàticament si conserva el dret d'accés a Moodle o al certificat, que requereix decisió UC-95/124. Si l'empresa és responsable de la factura del grup, l'avís del deute va al pagador/representant autoritzat amb la URL corresponent: no enviar als participants ni l'import complet ni el PDF de l'empresa per tenir el mateix `IDPAG`. Els avisos de baixa acadèmica no han d'afirmar «baixa feta» o «accés retirat» mentre el destí Moodle no hagi confirmat la fase.

**Prova de transport i abast.** `notification_outbox`/`notification_delivery_attempt` són esquemes objectiu sense scheduler/worker complet acreditat; una marca `SENT` indica un resultat de transport registrat, no que el destinatari hagi llegit o obert el missatge. El correu operatiu de reclamació no és consentiment per rebre promocions UC-125. Guardar la causa i el període lògics de cada avís per evitar duplicats en un reintent, però no deduir del nom `cnsRegBaixesSegonaSetnaba` la cadència exacta de la política de «segona setmana».

### Proves addicionals dels recordatoris (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| AV-43-01 | Un recordatori és a la cua i arriba el pagament real | Cancel·lació/revisió de l'avís abans d'enviar; cap reclamació d'un deute ja saldat. |
| AV-43-02 | Pròrroga UC-96 activa quan venç l'avís antic | Comprovar regla i data aprovades, no enviar escalat sobre un venciment anterior. |
| AV-43-03 | Inscripció coberta per factura d'empresa i IDPAG compartit | Avís i URL a responsable autoritzat; cap PDF complet enviat a participants. |
| AV-43-04 | Baixa registrada a Prisma però no propagada a Moodle | Comunicar estat real i pendent, no «accés retirat» fictici. |
| AV-43-05 | Pagament al SIF confirmat, però `web.inscripcions.PAGAMENT=0` | Reconciliar la fase llegada i no generar una segona reclamació bancària. |
| AV-43-06 | Proveïdor accepta el correu però no hi ha prova de recepció | «Enviat pel canal» i no «llegit/acceptat per destinatari». |

## UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Gestió" as G
actor "Destinatari autoritzat" as D
rectangle "Intranet · avisos" {
 usecase "UC-43\nGestionar avisos i recordatoris" as Main
 usecase "Verificar fet i destinatari actuals" as Check
 usecase "Planificar plantilla i data" as Plan
 usecase "UC-58\nEncolar comunicació idempotent" as Outbox
 usecase "Cancel·lar recordatori obsolet" as Cancel
}
G --> Main
D --> Main
Main ..> Check : <<include>>
Main ..> Plan : <<include>>
Main ..> Outbox : <<include>> (avís elegible)
Cancel ..> Main : <<extend>> (fet ja resolt)
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Gestió"]
  actor_1["Destinatari autoritzat"]
  subgraph SIF_BOX["Intranet · avisos"]
    uc_0(["UC-43<br/>Gestionar avisos i recordatoris"])
    uc_1(["Verificar fet i destinatari actuals"])
    uc_2(["Planificar plantilla i data"])
    uc_3(["UC-58<br/>Encolar comunicació idempotent"])
    uc_4(["Cancel·lar recordatori obsolet"])
  end
  actor_0 --> uc_0
  actor_1 --> uc_0
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  uc_0 -.->|include| uc_3
  uc_4 -.->|extend| uc_0
```

## UML de classes

```mermaid
classDiagram
class OperationalReminderService {
 <<DISSENY: no acreditat>>
 +schedule(actor,subject,purpose,dueAt) reminder
 +evaluate(reminderId) decision
 +cancelObsolete(reminderId) result
}
class ReminderEligibilityPolicy {
 <<DISSENY: deute, curs, permisos>>
 +evaluate(subject,purpose,at) decision
}
class NotificationOutboxRepository {
 <<DISSENY: SQL definit, writer no acreditat>>
 +insertOrReuse(db,notice) result
}
class NotificationDeliveryAttemptRepository {
 <<DISSENY: SQL definit>>
 +record(db,attempt) result
}
OperationalReminderService --> ReminderEligibilityPolicy : estat actual
OperationalReminderService --> NotificationOutboxRepository : ordre després de verificar
NotificationOutboxRepository ..> NotificationDeliveryAttemptRepository : worker UC-58 pendent
```

## UML de seqüència — recordatori que deixa de ser procedent

```mermaid
sequenceDiagram
actor G as Gestió
participant R as OperationalReminderService [DISSENY]
participant P as ReminderEligibilityPolicy [DISSENY]
participant F as Factura/pagament/inscripció SIF
participant Q as notification_outbox [SQL]
participant W as Worker UC-58 [DISSENY]
G->>R: Programar recordatori de deute de responsable de grup
R->>F: Consultar factura, pagador i deute acreditat
R->>P: Verificar destinatari legítim i venciment
R->>Q: Desar ordre idempotent si escau
opt S'efectua el pagament abans d'enviar
 F-->>R: Deute ja cobrat
end
W->>R: Revalidar recordatori just abans de tramesa
R->>F: Consultar estat actual, no A_PAGAR antic
alt Deute saldat o destinatari no autoritzat
 R->>Q: Cancel·lar avís pendent [writer pendent]
else Avís encara procedent
 R->>W: Enviar la mateixa ordre de l'outbox
end
Note over R,W: No hi ha planificador ni worker de recordatoris acreditats al PHP SIF.
```

## Traçabilitat

[UC-43 original](../06-fitxes-funcionals/uc-043.md) · [UC-58 outbox original](../06-fitxes-funcionals/uc-058.md) · [UC-79 comunicació fiscal](uc-079-comunicacio-fiscal-auditable.md) · [UC-61 pendent](uc-061-consultar-pendent-obtenir-enllac.md) · [UC-125 consentiment](uc-125-consentiment-comunicacions-separat.md) · [DDL outbox/intents](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql).


</details>
