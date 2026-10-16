# UC-115 · Reservar i alliberar places amb aforament, caducitat i concurrència

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `DISSENY_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-115.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-115/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-115/README.md).

Definir recurs/capacitat i política, reservar amb concurrència i registrar expiració/alliberament són requisits pendents; operació comercial i DDL no acrediten executor ni caducitat automàtica d'inscripció.

**Frontera funcional:** No s’ha acreditat una frontera HTTP pròpia en les fonts d’aquest contrast. Els components i requisits no es converteixen en pantalla existent. No és prova d’absència a tot el repositori o al hosting.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència conserva l’escenari FINAL existent amb avís de vigència; els passos pendents no es declaren implementats. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-115 classes · contrast parcial](../../documentacio/04-casos-us/UC-115/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-115/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-115/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · FINAL conservat

![UC-115 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-115/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-115/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-115/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-115 activitats · contrast parcial](../../documentacio/04-casos-us/UC-115/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-115/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-115/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

### Cobertura dels sis tipus

| Tipus | Contrast d’aquest lot |
| --- | --- |
| Classes | Signatures i dependències tipades dels components citats, no model complet de domini. |
| Seqüència | Escenari FINAL conservat i delimitat, sense acreditació d’execució completa. |
| Activitats | Síntesi del flux i frontera de permisos; branques/pàgines completes pendents. |
| Casos d’ús | Objectiu/actors de l’antecedent conservats; rols efectius només on hi ha evidència a la matriu. |
| Estats | Estats anteriors continuen com a antecedent o FINAL; no se certifica que tots tinguin writer/transició executables. |
| Components | Fonts PHP/HTTP concretes a la matriu; una dependència no acredita un adaptador de canal complet. |

<!-- /graphics-pages-129 -->

<details>
<summary>Antecedent íntegre anterior al contrast gràfic: consultar-ne el tall i els pendents</summary>

<!-- detailed-flow-139:2026-10-16 -->
## Contrast detallat del flux · DESENVOLUPAT / FINAL

**Tall:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** DISSENY_PARCIAL.

Definir recurs/capacitat i política, reservar amb concurrència i registrar expiració/alliberament són requisits pendents; operació comercial i DDL no acrediten executor ni caducitat automàtica d'inscripció.

**Correspondència amb la fitxa:** `UC115-FLOW-001`, `UC115-COMP-001`, `UC115-FISC-001`, `UC115-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-115.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-115.** Operació comercial i DDL capacity_reservation no acrediten reserva concurrent de places. La PR UC-107 assenyala UC-115 pausada; no inferir ni implementar caducitat automàtica.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-115/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu canònic:** cada plaça/reserva té titular, quantitat, estat, venciment i control de concurrència; cancel·lació, expiració i eventual llista d'espera són transicions registrades. **Decisions pendents:** si la capacitat es calcula per curs o aula/sessió, durada de la reserva, llista d'espera, sobreaforament autoritzat i ordre d'alliberament.

**Estat del repositori:** la migració `2026_09_16_000005_add_operation_lifecycle_tables.sql` defineix `capacity_reservation` amb `RESOURCE_TYPE/KEY`, `QUANTITY`, `STATUS`, `WAITLIST_POSITION`, `EXPIRES_AT`, `LOCK_VERSION` i clau idempotent. **No s'ha acreditat un `CapacityReservationService` PHP, un límit màxim de places amb verificació transaccional o un worker de caducitat.** La taula, per si mateixa, **no impedeix la sobrevenda**, ja que no s'ha localitzat una regla executable sobre capacitat màxima i suma de reserves actives.

## 1. Fitxa específica

| Element | Contracte |
| --- | --- |
| Actors | Alumne/comprador, ecommerce/gestió acadèmica i procés autoritzat de caducitat/alliberament. Redsys només confirma el pagament, **no reserva la plaça**. |
| Unitat de capacitat | `RESOURCE_TYPE` i `RESOURCE_KEY` han d'identificar **l'aforament real** de la sessió/aula/edició acordada; no barrejar una plaça d'un curs amb una d'una altra edició o sessió. |
| Entrada | `UUID_OPERATION`, `UUID_LINE` opcional, persona/inscripció, recurs, quantitat positiva, termini/estat, request ID i idempotència. La durada exacta i els estats autoritzats **no estan fixats en la migració**. |
| Dades SQL definides | `UUID_CAPACITY_RESERVATION`, `UUID_OPERATION`, `UUID_LINE`, `RESOURCE_TYPE`, `RESOURCE_KEY`, `QUANTITY`, `STATUS`, `WAITLIST_POSITION`, `EXPIRES_AT`, `CONFIRMED_AT`, `RELEASED_AT`, `RELEASE_REASON`, `LOCK_VERSION`, `IDEMPOTENCY_KEY`. |
| Integritat requerida | La suma de reserves que **consumeixen plaça** més places confirmades ha de ser ≤ capacitat aprovada del recurs, amb lock/versió o mecanisme equivalent. El SQL conté `LOCK_VERSION`, però **no** acredita que es faci un `SELECT ... FOR UPDATE` o una restricció agregada efectiva. |
| Resultat | Reserva identificable i vinculada a UC-106; confirmació només quan la inscripció existeix i la política permet mantenir plaça; alliberament amb actor/motiu i opció de llista d'espera aprovada. |
| Efecte fiscal/econòmic | Reservar, expirar o alliberar una plaça **no implica per si sol** `factura`, `CHARGE`, `REFUND` o saldo. Si el client **ja ha pagat**, la baixa/alliberament acadèmic exigeix gestió de l'ingrés i possible canvi, devolució o incidència separada. |

### 1.1. Flux objectiu de reserva i confirmació

1. UC-106/checkout determina recurs i quantitat i consulta la política d'aforament (edició/sessió/aula, places reservades/confirmades, bloquejos i llista d'espera). El recurs i les places disponibles **no** es dedueixen del total de pagaments.
2. El servei **pendent** bloqueja o serialitza la decisió sobre el recurs, calcula disponibilitat sense incloure reserves caducades que ja no consumeixen plaça i identifica peticions equivalents per clau idempotent.
3. Quan hi ha plaça, crea una fila `capacity_reservation` vinculada a `UUID_OPERATION`, amb `STATUS` inicial definit per negoci, quantitat, `EXPIRES_AT` i `LOCK_VERSION`. Quan no n'hi ha, rebutja o entra a llista d'espera **només segons regla aprovada**.
4. UC-112 congela l'edició, plaça i import abans de la intenció TPV; `RedsysPaymentIntentService::create()` només registra la intenció, **no** modifica `capacity_reservation` en el codi revisat.
5. Amb cobrament confirmat, el coordinador **pendent** revalida la mateixa reserva i la seva vigència i confirma plaça/inscripció **una vegada**. Si el pagament és real però la plaça s'ha alliberat, no fingir que Redsys ha garantit aforament; obrir incidència i decidir nova plaça, canvi o retorn sobre l'ingrés real.
6. En cancel·lació, expiració o baixa, el servei de capacitat marca l'estat amb `RELEASED_AT`, `RELEASE_REASON` i correlació/actor via event operatiu; no esborra la reserva i no genera un `REFUND` sense sortida bancària.
7. La promoció d'una persona de llista d'espera (si existeix) es fa després de liberar capacitat **amb nova comprovació d'elegibilitat, preu i termini**; no emet factura ni captura targeta automàticament només perquè s'ha alliberat una plaça.

### 1.2. Alternatives i proves crítiques

| Cas | Resultat |
| --- | --- |
| Queda 1 plaça; arriben 2 peticions simultànies | **Una** reserva consumidora de plaça; l'altra es rebutja/espera segons política. `LOCK_VERSION` sense servei transaccional no garanteix això. |
| Retry de la mateixa operació després de timeout | Reutilitzar `UUID_CAPACITY_RESERVATION`; no reservar dues places per la mateixa petició. |
| Reserva venç, pagament encara pendent | Alliberar segons regla; cap reemborsament de diners inexistents. |
| Callback arriba després que la reserva s'hagi alliberat | No concedir plaça fictícia ni descartar pagament confirmat; investigar i classificar el tractament econòmic/fiscal separadament. |
| Sessió amb places disponibles però aula plena | La política de `RESOURCE_TYPE/KEY` ha de definir quin límit és determinant; el SQL no ho decideix. |
| Empresa compra N places de jornada | Reservar `QUANTITY=N` o N reserves de línia segons acord, amb N participants explícits i **una entrada de diners real** quan es paga. |
| Canvi de curs o baixa d'inscrit ja pagat | Alliberar plaça vella, intentar plaça nova i tractar els fons de la inscripció per UC-71/72/105; no registrar `REFUND` només per canviar `STATUS`. |
| Alliberament i reserva simultanis | Transicions monotòniques/auditades amb versionat i conciliació; impedir que un venciment tardà alliberi una plaça ja confirmada. |

**Pendents de tancament:** capacitat per recurs/edició/sessió i font d'aforament, política de venciment i llista d'espera, writer SQL amb locks i proves simultànies, efecte de TPV tardà, coordinació amb inscripcions llegades i traça econòmica.

### 1.3. Última plaça, reserva caducada i cobrament real en vol

**La dada `EXPIRES_AT` no és una ordre de baixa.** `capacity_reservation` preveu venciment, `LOCK_VERSION`, `CONFIRMED_AT` i `RELEASED_AT`, però el repositori no acredita un worker que alliberi places ni una regla de negoci de tolerància o llista d'espera. `RedsysPaymentIntentService` desa `EXPIRES_AT` **d'intenció TPV**, una altra dada amb responsabilitat diferent: no inferir que el venciment d'una intenció allibera immediatament una plaça, ni que prorrogar l'enllaç garanteix el dret d'aforament. Cal una decisió coordinada per recurs, `UUID_OPERATION` i reserva, sense esborrar-ne l'historial.

**Consulta de l'aforament al mateix punt de control.** L'alta acadèmica del llegat identifica `ANY/MES/CURS` i `ID_INSC`, però els camps `INSC_CURS` i `PAGAMENT` no estableixen la suma transaccional de reserves **que consumeixen plaça**. Quan queda una plaça i dos checkout entren en paral·lel, la consulta, el bloqueig/versió i l'alta han de ser una unitat atòmica en el sistema que tingui la capacitat; comprovar la pantalla o una columna `LOCK_VERSION` sense un writer que la faci valer **no garanteix** que només se'n concedeixi una. Per pack/grup, calcular quantitats **per recurs/edició** dels diferents inscrits; un `IDPAG` no és una plaça.

**Callback després de l'alliberament.** El callback actual compara import, divisa i terminal amb `DS_ORDER`, però no examina `capacity_reservation.STATUS` ni el venciment en `assertMatchesIntent()`. Si arriba una confirmació tardana, no marcar l'operació com a «sense pagament» perquè la plaça s'ha alliberat i tampoc crear-ne una de fictícia: registrar o reconciliar el cobrament real **una sola vegada**, bloquejar-ne l'atribució acadèmica automàtica i obrir decisió sobre plaça alternativa, canvi de curs, saldo o retorn efectiu segons UC-71/104/28. Una baixa d'una reserva sense ingrés **no** genera `REFUND`.

### 1.4. Proves de plaça i diner en curs (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| CP-115-01 | Dues peticions paral·leles per l'última plaça | Una sola concessió acreditada per bloqueig real, no dues files «reservades» sense comprovar suma. |
| CP-115-02 | Caduca `DS_ORDER` però la reserva acadèmica té vigència diferent | Aplicar estats/política de cada objecte, sense alliberar/confirmar a cegues. |
| CP-115-03 | Un grup de tres participants abasta dues edicions/recursos | Capacitat comprovada per recurs i quantitat, no per número d'`IDPAG`. |
| CP-115-04 | Reserva alliberada i callback amb ingrés real validat | Conservar diner, revisar plaça i resoldre via incidència/decisió; no matrícula fictícia. |
| CP-115-05 | Reserva caduca amb TPV denegat i sense ingrés | Alliberament segons regla, cap factura o devolució creada per caducitat. |

## 2. Diagrama UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Comprador" as B
actor "Gestió acadèmica" as G
actor "Procés de caducitat" as Cron
rectangle "SIF · capacitat i reserves" {
 usecase "UC-115\nReservar i alliberar places" as Main
 usecase "Comprovar aforament amb concurrència" as Check
 usecase "Reservar plaça amb venciment" as Reserve
 usecase "Confirmar plaça quan pertoca" as Confirm
 usecase "Alliberar i auditar cancel·lació" as Release
 usecase "Gestionar llista d'espera [pendent]" as Wait
}
B --> Main
G --> Main
Cron --> Release
Main ..> Check : <<include>>
Main ..> Reserve : <<include>> (si hi ha plaça)
G --> Confirm
G --> Wait
@enduml
```

### Vista Mermaid del cas d’ús

```mermaid
flowchart LR
  a_0["Comprador"]
  a_1["Gestió acadèmica"]
  a_2["Procés de caducitat"]
  subgraph SIF_BOUNDARY["SIF · capacitat i reserves"]
    u_0(["UC-115<br/>Reservar i alliberar places"])
    u_1(["Comprovar aforament amb concurrència"])
    u_2(["Reservar plaça amb venciment"])
    u_3(["Confirmar plaça quan pertoca"])
    u_4(["Alliberar i auditar cancel·lació"])
    u_5(["Gestionar llista d'espera [pendent]"])
  end
  a_0 --> u_0
  a_1 --> u_0
  a_2 --> u_4
  u_0 -.->|include| u_1
  u_0 -.->|include| u_2
  a_1 --> u_3
  a_1 --> u_5
```

## 3. Classes — esquema SQL definit, servei no acreditat

```mermaid
classDiagram
direction LR
class CapacityReservationService {
 <<DISSENY: no identificat al PHP>>
 +reserve(command) result
 +confirm(uuidReservation,version) result
 +release(uuidReservation,reason) result
 +expireDue(now) count
}
class CapacityReservationRepository {
 <<DISSENY: taula SQL definida>>
 +lockResource(db,type,key) capacityState
 +insertOrReuse(db,command) reservation
 +changeState(db,uuid,version,status) result
}
class CapacityPolicy {
 <<DISSENY: límits per recurs pendents>>
 +maximum(type,key,date) int
 +countsAsOccupied(status,expiresAt) bool
}
class CommercialOperationRepository {
 <<DISSENY: taula SQL definida>>
 +findByUuid(db,uuidOperation) operation
}
class RedsysPaymentIntentService {
 <<PHP existent: no reserva plaça>>
 +create(db,input) array
}
CapacityReservationService --> CapacityReservationRepository : bloqueig i transicions
CapacityReservationService --> CapacityPolicy : aforament
CapacityReservationService --> CommercialOperationRepository : vincle de compra
```

`RedsysPaymentIntentService` **no depèn de `CapacityReservationService`** al PHP revisat: el checkout ha de coordinar-los en un adaptador explícit quan existeixi.

## 4. Seqüència — última plaça i confirmació/expiració (DISSENY)

```mermaid
sequenceDiagram
autonumber
actor A as Comprador A
actor B as Comprador B
participant S as CapacityReservationService [DISSENY]
participant R as CapacityReservationRepository [DISSENY]
participant P as CapacityPolicy [DISSENY]
participant DB as BD SIF
A->>S: reserve(edició E,1,requestA)
B->>S: reserve(edició E,1,requestB)
S->>R: lockResource(E) [serialitzar peticions]
R->>DB: Bloquejar aforament/recompte de reserva
S->>P: maximum(E), reserves ocupants
alt Última plaça disponible
 S->>R: insertOrReuse(requestA,1 plaça,expiresAt)
 R-->>A: UUID_RESERVATION_A
 S-->>B: Sense plaça, conflicte/llista d'espera
else No hi ha capacitat
 S-->>A: Sense plaça
 S-->>B: Sense plaça
end
opt A confirma cobrament i reserva vigent
 S->>R: changeState(A,versió,CONFIRMED)
end
opt A no paga i venç el termini
 S->>R: changeState(A,versió,RELEASED)
end
Note over S,DB: Procés OBJECTIU: ni locks, ni worker d'expiració, ni política d'aforament estan acreditats al PHP
```

## 5. Traçabilitat

[UC-115 original](../06-fitxes-funcionals/uc-115.md) · [UC-106 reserva](uc-106-crear-reserva-abans-pagament.md) · [UC-107 duplicat](uc-107-detectar-inscripcio-duplicada.md) · [UC-112 congelació](uc-112-congelar-snapshot-abans-tpv.md) · [UC-63 intenció](uc-063-crear-intencio-redsys.md) · [Migració capacity_reservation](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql) · [Revisió transversal de fons](00-revisio-moviments-inscripcions.md).


</details>
