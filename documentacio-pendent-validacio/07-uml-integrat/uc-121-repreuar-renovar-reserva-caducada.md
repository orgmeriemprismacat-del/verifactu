# UC-121 · Repreuar o renovar una reserva caducada abans del pagament

<!-- detailed-flow-139:2026-10-16 -->
## Contrast detallat del flux · DESENVOLUPAT / FINAL

**Tall:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** CODI_PARCIAL.

resolve denega enllaç/operació vençuts segons comparació estricta menor; el callback usa venciment menor o igual per posar primera autorització en REVIEW. Cap d'aquests mètodes repreua i renova una reserva amb nova acceptació.

**Correspondència amb la fitxa:** `UC121-FLOW-001`, `UC121-COMP-001`, `UC121-FISC-001`, `UC121-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-121.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Límit concret observat:** Hi ha diferència de límit: PaymentLinkService.resolve usa venciment < accessedAt, mentre callback usa venciment <= now. Cal prova i decisió de límit/temps abans d’unificar; el codi no es canvia en aquesta revisió.

### Classes · fragment DESENVOLUPAT contrastat

![UC-121 Classes - fragment DESENVOLUPAT 16/10/2026](../../documentacio/04-casos-us/UC-121/uml/04-classes-desenvolupat-revisio-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-121/uml/04-classes-desenvolupat-revisio-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-121/uml/04-classes-desenvolupat-revisio-2026-10-16.mmd)

### Seqüència · fragment DESENVOLUPAT contrastat

![UC-121 Seqüència - fragment DESENVOLUPAT 16/10/2026](../../documentacio/04-casos-us/UC-121/uml/05-sequencia-desenvolupat-revisio-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-121/uml/05-sequencia-desenvolupat-revisio-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-121/uml/05-sequencia-desenvolupat-revisio-2026-10-16.mmd)

### Activitats · fragment DESENVOLUPAT contrastat

![UC-121 Activitats - fragment DESENVOLUPAT 16/10/2026](../../documentacio/04-casos-us/UC-121/uml/06-activitats-desenvolupat-revisio-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-121/uml/06-activitats-desenvolupat-revisio-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-121/uml/06-activitats-desenvolupat-revisio-2026-10-16.mmd)

**FINAL:** els requisits de canals, permisos i comportaments que no apareixen en aquest fragment continuen al disseny anterior, sense promocionar-los a implementats. Els diagrames anteriors s’obren com a antecedent, no com la seqüència DESENVOLUPAT d’aquest tall.

<!-- /detailed-flow-139 -->

<details>
<summary>Text i UML anteriors conservats · tall històric / requisits FINAL</summary>


<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-121.** resolve comprova venciment d'enllaç i operació; això no és repreuar i renovar una reserva amb nova acceptació. Un callback d'ingrés tardà necessita reconciliació diferenciada.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-121/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu canònic:** una reserva/operació caducada **no recupera automàticament el preu antic**; es comprova disponibilitat actual, es prepara una proposta amb nova versió, reserva i enllaç, i el pagador l'accepta explícitament **abans de cobrar**. La fitxa original deixa pendents tolerància de caducitat i canvis de preu/plaça que exigeixen acceptació nova.

**Codi revisat:** `RedsysPaymentIntentService::create()` desa `EXPIRES_AT` opcional i compara aquest camp amb el d'una intenció repetida per **el mateix `DS_ORDER`**. `RedsysCallbackService::receiveAuthorizedCallback()` verifica signatura, intenció existent i import/divisa/terminal i crea job per resposta autoritzada; **en el codi inspeccionat no compara `EXPIRES_AT` amb l'instant del callback**, de manera que una resposta d'una ordre vella amb import correcte **no prova** que encara tingui plaça o oferta vigent. `payment_link` i `capacity_reservation` estan definits a SQL, però **no s'ha acreditat** el servei PHP que caduqui/renovi l'enllaç i la plaça conjuntament.

## 1. Fitxa específica

| Aspecte | Contracte |
| --- | --- |
| Actors | Pagador/comprador, ecommerce/operador i gestió acadèmica si cal autoritzar plaça o preu diferent. |
| Entrada | `UUID_OPERATION` i reserva/edició original, `UUID_PAYMENT_LINK` i `DS_ORDER` antics quan existeixin, preu i regla congelats abans, disponibilitat i preu actuals, persona/pagador, nova proposta/versió, data de caducitat, actor i petició idempotent. |
| Estat anterior | Operació o reserva caducada amb snapshot conservat **per a traçabilitat**, no com a preu i plaça reutilitzables sense consentiment. No es modifica retrospectivament el snapshot associat a una intenció anterior. |
| Model d'enllaç definit | `payment_link`: `TOKEN_HASH`, `UUID_OPERATION`, `EXPECTED_AMOUNT`, `STATUS`, `EXPIRES_AT`, revocació i `REPLACED_BY_UUID`. La definició SQL **no implementa revocació automàtica ni prohibició de servir l'enllaç antic**. |
| Model de plaça definit | `capacity_reservation` preveu estat, quantitat, expiració, `LOCK_VERSION`, confirmació i alliberament. **No** hi ha servei transaccional d'aforament acreditat (UC-115). |
| Nova acceptació | Mostrar al pagador **edició, plaça, import final, descomptes i receptor** de la nova oferta; després de l'acceptació, UC-112 congela el nou snapshot i UC-63 crea **nova** intenció/ordre quan pertoca. |
| Efecte fiscal/econòmic | Una reserva que venç **sense ingrés real** no crea factura, `CHARGE` o `REFUND`. Si un callback tardà acredita un pagament, **els diners reals no desapareixen** perquè l'oferta hagi vençut: cal incidència, conciliació i decisió econòmica/fiscal separada. |

### 1.1. Flux objectiu de renovació

1. El checkout rep una ordre de pagament sobre una operació/reserva **caducada**. Consulta també si hi ha `UUID_PAYMENT` confirmat d'un callback tardà **abans** de proposar una nova captura, per evitar doble cobrament.
2. Un coordinador **pendent** identifica preu/regla, aforament i data d'edició actuals; UC-115 prova una nova reserva de plaça. La regla exacta de tolerància és decisió de negoci, **no** la crea la columna `EXPIRES_AT`.
3. Crea una **proposta versionada nova** amb diferència de preu, places i termes, preserva l'operació caducada i prepara revocació de l'enllaç anterior; la taula `payment_link` admet `REPLACED_BY_UUID`, però el servei que n'executa i controla la transició no s'ha acreditat.
4. El pagador accepta o rebutja la nova proposta. Sense acceptació explícita, no iniciar un altre TPV amb el nou import ni crear una factura sobre el preu no consentit.
5. En acceptació, es congela nou snapshot UC-112 amb una intenció `DS_ORDER` **diferent de l'antiga** si han canviat import, venciment o dades. El servei d'intencions existent **rebutja** reutilitzar el mateix `DS_ORDER` amb contingut contradictori.
6. Si la nova intenció es cobra, UC-03 processa l'ingrés i UC-01 emet/reutilitza segons el circuit vàlid. La inscripció/plaça real queda confirmada amb la **nova** reserva i s'atribueix només l'import de caixa efectiu.
7. Si arriba més tard un callback **de la intenció antiga**, `RedsysCallbackService` pot considerar-lo vàlid si signatura, import/divisa/terminal coincideixen: el coordinador ha de detectar expiració/duplicació comercial, **no** concedir dues places ni cobrar/emetre dues vegades. Es deriva a UC-08/53 i a resolució UC-104/28 quan pertoqui.
8. Si la nova reserva o el TPV falla, queda traça de proposta i reintent, no es reactiva silenciosament l'oferta vella.

### 1.2. Alternatives i riscos

| Escenari | Efecte |
| --- | --- |
| Preu nou igual i encara hi ha plaça | **Igualment** aplicar política de caducitat i acceptació; no deduir del mateix import que l'antiga ordre recupera vigència. |
| Preu augmenta/disminueix | Nova oferta comparada amb l'anterior i acceptada; no canviar `EXPECTED_AMOUNT` de l'intent vell sota mateix `DS_ORDER`. |
| Sense plaça actual | No activar el pagament de la nova oferta; llista d'espera o proposta alternativa només segons política aprovada. |
| Enllaç antic encara accessible | Bloquejar-ne consum per estat/venciment en el servei futur; `TOKEN_HASH` i `STATUS` SQL no certifiquen aquest control. |
| Callback antic amb import correcte després de caducar | **Buit real del codi de callback:** no valida `EXPIRES_AT`; registrar l'ingrés real si existeix i investigar la situació acadèmica sense segona plaça fictícia. |
| Dos pagaments reals, ordre vella i nova | Dos ingressos bancaris si s'han produït; només el servei contractat es factura/aplica; l'altre es classifica com a excés/devolució/saldo amb titularitat i traça, **no** s'elimina el `CHARGE` per simplificar. |
| Operació ja facturada | UC-121 **no** renova/modifica una factura emesa: canvis de servei/import deriven a UC-74/71/72 i documents fiscals corresponents. |

**Proves bloquejants:** límits temporals/tolerància, oferta igual i oferta canviada, darrera plaça concurrent, substitució d'enllaç, acceptació/rebuig, callback vell després d'expiració, dues ordres i dos ingressos reals, dades de factura preexistent. No s'han executat proves PHP.

### 1.3. Dos venciments i dues ordres Redsys: renovació d'una reserva

**Evidència del codi consultat.** `RedsysPaymentIntentService::create()` desa un `EXPIRES_AT` opcional i el compara si es reintenta el **mateix `DS_ORDER`**. En canvi, `RedsysCallbackService::assertMatchesIntent()` compara l'import, la divisa i el terminal: **no consulta `EXPIRES_AT` ni l'estat de `capacity_reservation`**. Una ordre antiga pot originar una notificació signada i econòmicament real després que hagi vençut la reserva. No tractar aquesta notificació com a prova automàtica del dret de plaça, però tampoc ignorar els diners realment ingressats.

**Nova oferta, no mutació de l'anterior.** Abans de proposar una altra ordre, cercar `DS_ORDER` antiga, notificació, job i eventual `UUID_PAYMENT`; separar ingrés acreditat, resultat incert i intent denegat. UC-115 ha de comprovar de nou aforament i UC-114 la versió vigent de l'edició. La nova proposta ha de mostrar edició, participants, import, descompte i titular, i requereix una **nova `DS_ORDER`** si han canviat snapshot, preu o venciment. El snapshot i l'expiració de l'ordre vella no es reescriuen. Fins i tot si el preu nou és idèntic, no es pot recuperar una plaça antiga ja alliberada sense comprovació de disponibilitat.

**Dues notificacions o dos cobraments.** `RedsysPaymentIntentService` deduplica per **una mateixa ordre**, no per dues ordres diferents creades per una renovació. Si arriben dues respostes positives, comparar evidència de banc/TPV per determinar si són notificacions repetides d'un únic moviment o **dos moviments efectius**. Conservar els moviments reals i decidir la imputació, excés o devolució segons UC-56/104/28; no crear dues matrícules, ni una factura addicional, només per existir dues intencions.

### 1.4. Proves de renovació amb callback tardà (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| RV-121-01 | Callback correcte arriba després d'expirar la reserva | Preservar l'ingrés i revisar plaça/obligació; no concedir-la ni descartar cobrament automàticament. |
| RV-121-02 | Nova oferta té el mateix preu i reserva antiga alliberada | Nova comprovació de capacitat, no reactivació tàcita de la plaça. |
| RV-121-03 | Mateixa `DS_ORDER` amb venciment nou | Conflicte del servei d'intencions; no mutació de l'original. |
| RV-121-04 | Dues `DS_ORDER` diferents i dos ingressos efectius | Dues evidències de diners, expedient sobre l'excés quan correspongui i matrícula única si el dret acadèmic és únic. |
| RV-121-05 | Doble notificació de la mateixa `DS_ORDER` antiga | Un moviment extern, cap segona alta ni segon cobrament. |

## 2. UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Pagador/comprador" as P
actor "Gestió acadèmica" as G
rectangle "SIF · renovació oferta caducada" {
 usecase "UC-121\nRepreuar reserva caducada" as Main
 usecase "UC-115\nComprovar nova plaça" as Cap
 usecase "Crear nova proposta i revocar enllaç vell" as Offer
 usecase "Acceptar condicions noves" as Accept
 usecase "UC-112/63\nCongelar i crear intenció nova" as Pay
 usecase "UC-08\nIncidència de callback antic" as Incident
}
P --> Main
G --> Main
Main ..> Cap : <<include>>
Main ..> Offer : <<include>>
P --> Accept
P --> Pay
G --> Incident
@enduml
```

### Vista Mermaid del cas d’ús

```mermaid
flowchart LR
  a_0["Pagador/comprador"]
  a_1["Gestió acadèmica"]
  subgraph SIF_BOUNDARY["SIF · renovació oferta caducada"]
    u_0(["UC-121<br/>Repreuar reserva caducada"])
    u_1(["UC-115<br/>Comprovar nova plaça"])
    u_2(["Crear nova proposta i revocar enllaç vell"])
    u_3(["Acceptar condicions noves"])
    u_4(["UC-112/63<br/>Congelar i crear intenció nova"])
    u_5(["UC-08<br/>Incidència de callback antic"])
  end
  a_0 --> u_0
  a_1 --> u_0
  u_0 -.->|include| u_1
  u_0 -.->|include| u_2
  a_0 --> u_3
  a_0 --> u_4
  a_1 --> u_5
```

## 3. Classes: SQL i validació de Redsys existent

```mermaid
classDiagram
direction LR
class ExpiredReservationRenewalService {
 <<DISSENY: no acreditat>>
 +propose(uuidOperation,now) proposal
 +accept(proposalId,payer) operation
 +handleLatePayment(dsOrder) resolution
}
class PaymentLinkRepository {
 <<DISSENY: taula SQL definida>>
 +revokeAndReplace(db,oldLink,newLink) result
}
class CapacityReservationRepository {
 <<DISSENY: taula SQL definida>>
 +reserveCurrentResource(db,command) reservation
}
class CommercialOperationRepository {
 <<DISSENY: taula SQL definida>>
 +createNewVersion(db,proposal) operation
}
class RedsysPaymentIntentService {
 <<PHP existent>>
 +create(db,input) array
}
class RedsysCallbackService {
 <<PHP existent: NO comprova EXPIRES_AT>>
 +receiveAuthorizedCallback(db,signedData) array
}
ExpiredReservationRenewalService --> PaymentLinkRepository : substituir enllaç
ExpiredReservationRenewalService --> CapacityReservationRepository : plaça nova
ExpiredReservationRenewalService --> CommercialOperationRepository : oferta nova
ExpiredReservationRenewalService ..> RedsysPaymentIntentService : nova DS_ORDER acceptada [DISSENY]
```

## 4. Seqüència — renovació i callback tardà de l'ordre vella

```mermaid
sequenceDiagram
autonumber
actor P as Pagador
participant R as ExpiredReservationRenewalService [DISSENY]
participant Cap as CapacityReservationRepository [DISSENY]
participant Link as PaymentLinkRepository [DISSENY]
participant Intent as RedsysPaymentIntentService [PHP]
participant Bank as Redsys
participant Callback as RedsysCallbackService [PHP]
participant Inc as Incidència/conciliació [UC-08/53]
P->>R: Intentar pagar reserva caducada DS_ORDER_OLD
R->>R: Comprovar si existeix cobrament previ, preu i regla nous
R->>Cap: Reservar nova plaça disponible
alt Sense plaça
 Cap-->>R: Conflicte
 R-->>P: Nova compra no disponible
else Plaça disponible
 Cap-->>R: UUID_RESERVATION_NEW
 R->>Link: Revocar enllaç vell i crear-ne un de nou
 R-->>P: Mostrar diferència/preu i noves condicions
 P->>R: Acceptar nova proposta
 R->>Intent: create(DS_ORDER_NEW,snapshotNou,importNou)
 Intent-->>R: UUID_INTENT_NEW
 R->>Bank: Pagament nova oferta
end
opt Callback signat de l'ordre antiga arriba tard
 Bank->>Callback: receiveAuthorizedCallback(DS_ORDER_OLD,importAntic)
 Callback-->>R: VALIDATED + job si dades TPV coincideixen
 R->>Inc: Investigar ingrés real, expiració, plaça i possible duplicat
 Note over Callback,Inc: Callback PHP no comprova EXPIRES_AT, el coordinador necessari és DISSENY.
end
```

## 5. Traçabilitat

[UC-121 original](../06-fitxes-funcionals/uc-121.md) · [UC-106 reserva](uc-106-crear-reserva-abans-pagament.md) · [UC-115 aforament](uc-115-reservar-alliberar-places.md) · [UC-112 snapshot](uc-112-congelar-snapshot-abans-tpv.md) · [UC-63 intenció](uc-063-crear-intencio-redsys.md) · [UC-104 excés](uc-104-gestionar-exces-cobrament.md) · [RedsysPaymentIntentService](../../sif/src/Service/RedsysPaymentIntentService.php) · [RedsysCallbackService](../../sif/src/Service/RedsysCallbackService.php) · [Esquema payment_link](../../sif/database/migrations/2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql) · [Esquema capacity_reservation](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql).

</details>
