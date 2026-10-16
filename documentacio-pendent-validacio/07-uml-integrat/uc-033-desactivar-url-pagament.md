# UC-33 · Desactivar una URL de pagament sense tocar la factura

<!-- detailed-flow-139:2026-10-16 -->
## Contrast detallat del flux · DESENVOLUPAT / FINAL

**Tall:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** CODI_PARCIAL.

PaymentLinkService.revoke bloqueja l'enllaç, retorna reús si ja és REVOKED o persisteix moment/actor/motiu/substitut; resolve denega l'estat revocat. El servei no anul·la la factura ni l'ingrés bancari.

**Correspondència amb la fitxa:** `UC33-FLOW-001`, `UC33-COMP-001`, `UC33-FISC-001`, `UC33-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-033.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Límit concret observat:** revoke reutilitza una fila ja REVOKED sense comparar el motiu/substitut nous; no s’ha de documentar equivalència completa del replay d’aquesta operació.

### Classes · fragment DESENVOLUPAT contrastat

![UC-033 Classes - fragment DESENVOLUPAT 16/10/2026](../../documentacio/04-casos-us/UC-033/uml/04-classes-desenvolupat-revisio-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-033/uml/04-classes-desenvolupat-revisio-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-033/uml/04-classes-desenvolupat-revisio-2026-10-16.mmd)

### Seqüència · fragment DESENVOLUPAT contrastat

![UC-033 Seqüència - fragment DESENVOLUPAT 16/10/2026](../../documentacio/04-casos-us/UC-033/uml/05-sequencia-desenvolupat-revisio-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-033/uml/05-sequencia-desenvolupat-revisio-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-033/uml/05-sequencia-desenvolupat-revisio-2026-10-16.mmd)

### Activitats · fragment DESENVOLUPAT contrastat

![UC-033 Activitats - fragment DESENVOLUPAT 16/10/2026](../../documentacio/04-casos-us/UC-033/uml/06-activitats-desenvolupat-revisio-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-033/uml/06-activitats-desenvolupat-revisio-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-033/uml/06-activitats-desenvolupat-revisio-2026-10-16.mmd)

**FINAL:** els requisits de canals, permisos i comportaments que no apareixen en aquest fragment continuen al disseny anterior, sense promocionar-los a implementats. Els diagrames anteriors s’obren com a antecedent, no com la seqüència DESENVOLUPAT d’aquest tall.

<!-- /detailed-flow-139 -->

<details>
<summary>Text i UML anteriors conservats · tall històric / requisits FINAL</summary>


<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-033.** La revocació ja existeix a PaymentLinkService i hi ha bloqueig per origen. Retirar un enllaç no desfà un cobrament confirmat ni invalida per si sol una notificació bancària legítima.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-033/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu canònic:** deixar inutilitzable una URL per iniciar **pagaments nous**, amb actor, data i motiu, **sense esborrar ni alterar la factura emesa**. És una operació específica del cicle UC-50; la revocació del token **no equival** a anul·lació de factura, baixa acadèmica, devolució ni cancel·lació bancària.

## 1. Estat contrastat i fitxa específica

La migració defineix `payment_link.STATUS`, `REVOKED_AT`, `REVOKED_BY`, `REVOKE_REASON`, `REPLACED_BY_UUID`, `EXPIRES_AT` i `LAST_ACCESSED_AT`. **No s'ha acreditat un endpoint/servei PHP** que desactivi l'enllaç, validi l'actor, n'impedeixi el reús o sincronitzi la revocació amb una intenció Redsys activa. `RedsysCallbackService::assertMatchesIntent()` comprova import, divisa i terminal de la intenció, **no consulta `payment_link.STATUS`**.

| Dada | Regla |
| --- | --- |
| Actor i permís | Gestió autoritzada pel titular de l'operació i motiu; el posseïdor del token no obté automàticament permís per revocar una factura o operació aliena. |
| Identificació | `UUID_PAYMENT_LINK`, `UUID_OPERATION`, `UUID_INTENT/DS_ORDER` si s'ha iniciat TPV, estat de factura, import pendent real, actor, `REQUEST_ID`, correlació, motiu i versió/estat observats. |
| Precondició | Enllaç existent i titularitat comprovada; consultar pagaments **ja registrats o en procés** abans de declarar-lo «sense efecte». |
| Canvi propi | Transició de la URL a revocada amb `REVOKED_AT/BY/REASON` i event auditable; lectura/resolució del token ha de rebutjar nous intents. Reintentar la mateixa revocació és `NO_CHANGE`/reús, no nou moviment. |
| Dades invariants | La factura original manté `UUID_FACTURA`, número, línies, imports i estat AEAT; `payment_transaction` existent i les seves assignacions **no s'eliminen**. |
| Efecte del TPV iniciat | Revocar la URL no revoca automàticament la transacció de Redsys en tràmit. Si el callback confirma ingrés real després, registrar/conciliar el fet bancari, verificar si encara correspon al deute i tractar excedent o retorn en casos separats. |

### Flux objectiu i controls

1. Identificar URL i operació, verificar actor/estat/versió i comprovar si hi ha intenció activa, pagament real o saldo pendent. Registrar `REQUESTED` amb causa si el canal està integrat amb auditoria UC-86.
2. Bloquejar enllaç i operació durant la decisió; marcar la URL com a revocada amb instant, actor i motiu. Un enllaç ja revocat per la **mateixa operació** retorna resultat anterior; revocació contradictòria o versió obsoleta exigeix revisió.
3. El resolvedor d'UC-50 ha de comprovar **al servidor** l'estat abans de crear una **nova** intenció UC-63; ocultar el botó al frontend o eliminar un correu no és revocar.
4. Si existeix una intenció `DS_ORDER` iniciada quan la URL era vàlida, preservar-ne la traça. Si arriba callback signat, el worker no ha de crear **segon** cobrament/factura, i ha de conciliar ingrés, factura i valor pendent abans de decidir què fer.
5. Mostrar estat **URL revocada** separat de **factura pendent/pagada** i **pagament en tràmit/confirmat**. Per substituir URL, UC-121 prepara una oferta/enllaç nou amb acceptació i import coherent, no reedita la factura inicial.
6. Una petició de baixa o cancel·lació de matrícula és UC-72, que ha de classificar per separat factura i diners; no executar-la com a efecte implícit de prémer «desactivar URL».

### Variants de prova

| Escenari | Resultat esperat |
| --- | --- |
| URL activa i cap TPV iniciat | Revocació efectiva; nou accés denegat; cap `CHARGE` ni factura modificada. |
| URL ja revocada, mateix `REQUEST_ID` | `NO_CHANGE` i mateixa traça, sense segona actuació. |
| Revocació concurrent amb una nova petició de TPV | Lock/validació atòmica a definir: no permetre iniciar una ordre **després** que la revocació tingui efecte. |
| Revocació amb TPV ja iniciat | Comprovar resposta del banc i coordinar incidència; no prometre que la revocació impedirà el cobrament d'una ordre anterior. |
| Factura emesa abans de cobrar | Continua emesa i pendent fins a cobrament/correcció formal; sense esborrar número ni `fiscal_queue`. |
| Pagament real superior al deute per reintents d'URL | UC-104 classifica excedent i retorn/saldo, sense ocultar l'entrada duplicada real. |

**Bloquejants:** endpoint i token resolver, permisos, concurrència, consulta d'intenció activa, estats i idempotència d'URL, política de notificació i proves de callback tardà. Cap prova PHP executada.

### Cobertura d'empresa: revocació individual i missatge a l'alumne — xat original

**Motiu concret de la revocació:** l'usuària demana que, quan es seleccionen inscripcions per una **factura abans de pagar d'una empresa/responsable**, els seus enllaços individuals deixin de permetre el pagament perquè no es facturi o cobri dues vegades. També demana que, quan es registra el cobrament sobre les inscripcions cobertes, l'opció individual continuï desactivada. La factura de l'entitat pot conservar un **enllaç propi**, diferent dels enllaços individuals incompatibles. La «selecció» d'un participant al navegador no acredita, per si sola, una cobertura fiscal confirmada: la restricció objectiu s'ha de coordinar amb la confirmació segura de l'operació i s'ha de poder recuperar si aquesta falla abans d'emetre.

**Missatge funcional:** si una persona intenta pagar per un enllaç individual ja cobert per factura de l'entitat, el servidor no ha de crear una nova intenció `DS_ORDER`; ha de mostrar un avís equivalent a «Aquesta inscripció ja està coberta per una factura a càrrec de l'entitat o responsable corresponent. No cal que facis aquest pagament.» El xat demana explicar que **pagarà l'entitat**; les dades personals/fiscals concretes d'aquest tercer només s'han de mostrar si l'usuari hi està autoritzat. La resposta ha de diferenciar URL caducada, URL revocada per cobertura de tercer, factura ja cobrada i pagament bancari en curs; no prometre que una ordre Redsys ja iniciada queda cancel·lada en revocar l'enllaç.

**Cicle amb canvi posterior:** si s'afegeix o es retira un membre després de l'emissió (UC-16a/16b), rellegir la cobertura fiscal, els cobraments i les intencions bancàries abans de decidir si l'enllaç individual segueix revocat, s'emet un altre per una obligació nova o es revoca també un enllaç de grup amb import desfasat. Treure una inscripció d'una factura no reactiva automàticament una URL antiga ni reescriu la factura original.

**Proves addicionals no executades:** participant cobert per factura prèvia d'empresa no pot iniciar nou TPV individual; enllaç de l'empresa continua disponible si resta pendent; missatge de cobertura sense exposar factures alienes; revocació coincident amb callback individual ja iniciat preserva i concilia el cobrament real; fallada de l'emissió abans del commit no deixa una revocació permanent sense expedient recuperable; alta/baixa posterior del grup no reactiva URL antiga sense recalcular el deute.
## 2. UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Gestió autoritzada" as G
actor "Pagador" as P
rectangle "SIF · URL de pagament" {
 usecase "UC-33\nDesactivar URL" as Main
 usecase "Validar actor, versió i intenció TPV" as Check
 usecase "Revocar token i auditar" as Revoke
 usecase "UC-50\nImpedir nous inicis amb token" as Block
 usecase "UC-03\nConciliar callback ja iniciat" as Late
}
G --> Main
P --> Block
Main ..> Check : <<include>>
Main ..> Revoke : <<include>>
Late ..> Main : <<extend>> (ordre antiga confirmada)
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Gestió autoritzada"]
  actor_1["Pagador"]
  subgraph SIF_BOX["SIF · URL de pagament"]
    uc_0(["UC-33<br/>Desactivar URL"])
    uc_1(["Validar actor, versió i intenció TPV"])
    uc_2(["Revocar token i auditar"])
    uc_3(["UC-50<br/>Impedir nous inicis amb token"])
    uc_4(["UC-03<br/>Conciliar callback ja iniciat"])
  end
  actor_0 --> uc_0
  actor_1 --> uc_3
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  uc_4 -.->|extend| uc_0
```

## 3. UML de classes — revocació pendent

```mermaid
classDiagram
class PaymentLinkRevocationService {
 <<DISSENY: no acreditat>>
 +revoke(uuidLink,actor,reason,version) result
}
class PaymentLinkRepository {
 <<DISSENY: taula SQL definida>>
 +lockByUuid(db,uuidLink) link
 +markRevoked(db,uuidLink,actor,reason) result
}
class PaymentLinkResolver {
 <<DISSENY: token server-side pendent>>
 +resolve(token) offer
}
class RedsysCallbackService {
 <<PHP existent: no comprova link>>
 +receiveCallback(db,payload,signatureValid) array
}
PaymentLinkRevocationService --> PaymentLinkRepository : estat/actor/motiu
PaymentLinkResolver --> PaymentLinkRepository : validar token actiu
```

## 4. UML de seqüència — revocació i callback posterior

```mermaid
sequenceDiagram
autonumber
actor G as Gestió
participant R as PaymentLinkRevocationService [DISSENY]
participant DB as payment_link [SQL]
participant L as PaymentLinkResolver [DISSENY]
participant C as RedsysCallbackService [PHP]
participant Q as Cua/worker UC-03
G->>R: revoke(UUID_LINK,actor,motiu,versió)
R->>DB: Llegir URL i intenció vinculada amb lock
alt Ja revocada, mateixa petició
 DB-->>R: Estat anterior
 R-->>G: NO_CHANGE, factura intacta
else Activa i actor autoritzat
 R->>DB: STATUS revocat, REVOKED_AT/BY/REASON
 R-->>G: URL revocada, pagament en tràmit si existeix
end
L->>DB: Verificar token/estat/venciment abans de nou TPV
DB-->>L: Revocada
L-->>G: Cap nova intenció per aquesta URL
opt Callback d'una intenció que s'havia iniciat abans
 C->>Q: Notificació validada i job
 Q-->>R: Ingrés real/estat fiscal per conciliar
end
Note over R,Q: Revocar la URL no anul·la el pagament iniciat ni la factura fiscal
```

## 5. Traçabilitat

[UC-33 original](../06-fitxes-funcionals/uc-033.md) · [UC-50 cicle d'URL](uc-050-cicle-enllac-pagament.md) · [UC-61 import pendent original](../06-fitxes-funcionals/uc-061.md) · [UC-03 callback](uc-003-processar-cobrament-redsys-asincron.md) · [UC-104 excés](uc-104-gestionar-exces-cobrament.md) · [Migració `payment_link`](../../sif/database/migrations/2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql) · [RedsysCallbackService](../../sif/src/Service/RedsysCallbackService.php).

</details>
