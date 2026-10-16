# UC-103 · Delegar l'anul·lació o el canvi d'un pagament web al SIF

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `DISSENY_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-103.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-103/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-103/README.md).

Una ordre web de canvi necessita identitat/autorització i decisió específica; PaymentService compara payload en reús, però registrar pagament no executa una anul·lació/reassignació ni retorn bancari genèrics.

**Frontera funcional:** Hi ha 8 superfícies HTTP relacionades al tall local, amb 1 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència conserva l’escenari FINAL existent amb avís de vigència; els passos pendents no es declaren implementats. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-103 classes · contrast parcial](../../documentacio/04-casos-us/UC-103/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-103/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-103/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · FINAL conservat

![UC-103 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-103/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-103/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-103/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-103 activitats · contrast parcial](../../documentacio/04-casos-us/UC-103/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-103/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-103/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

Una ordre web de canvi necessita identitat/autorització i decisió específica; PaymentService compara payload en reús, però registrar pagament no executa una anul·lació/reassignació ni retorn bancari genèrics.

**Correspondència amb la fitxa:** `UC103-FLOW-001`, `UC103-COMP-001`, `UC103-FISC-001`, `UC103-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-103.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-103.** La negació antiga de comparació de payload idempotent és desfasada: PaymentService té assertSamePayload. Una ordre web de canvi encara necessita ruta específica i no un UPDATE PAGAMENT.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-103/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu original:** la web **no actualitza directament** el pagament; envia una comanda a `pay.prisma.cat`, que registra intent, decisió i resultat. **Estat [DISSENY/BLOQUEJANT].** Cal distingir tres fets: revocar un enllaç/intenció **sense ingrés**, rectificar una assignació de **diners reals ja cobrats** i executar una **devolució bancària**. No són variants d'un `UPDATE PAGAMENT=0`.

## Evidència i límits del PHP consultat

`sif/public/api/payments/register.php` accepta un payload JSON i instancia `PaymentService` directament; aquesta ruta **no és una API de cancel·lació/reassignació**, ni el fragment revisat acredita autenticació de sessió/rol de la web. `ManualPaymentService` registra cobrament `CHARGE` sobre factura existent; no anul·la transaccions. `PaymentActionGateway::run()` registra `REQUESTED` i event terminal per les comandes **que realment el criden**, però el registre directe de pagament citat **no passa pel gateway**. `RedsysCallbackService` ja pot haver rebut i encolat una notificació validada: desactivar l'enllaç visual **no elimina** un ingrés bancari real ni el callback que arriba tard.

`PaymentService::registerPayment()` reutilitza el pagament existent quan coincideix `idempotency_key` sense comparar tot el nou payload, de manera que reutilitzar una clau no demostra equivalència de canvi/quantia. `payment_allocation` atribueix import a factura, no a l'inscrit. **No s'ha acreditat** un `WebPaymentChangeService` que faci comprovació autoritzada de titularitat, deixi traça quantitativa de l'assignació original i coordini les reparacions.

## Fitxa específica

| Petició web | Resposta correcta |
| --- | --- |
| Cancel·lar abans de pagar | Revocar/caducar `payment_link` o intenció segons UC-33/115, impedir nous intents vàlids quan la política ho estableixi, mantenir traça de l'oferta; **cap `REFUND`** si no hi ha ingrés. |
| Anul·lar després de pagar | Identificar `UUID_PAYMENT`, pagador, factura, `DS_ORDER`, evidència bancària i import atribuït; decidir entre devolució real UC-28, saldo UC-29, canvi de curs UC-71/105 o cap canvi. El `CHARGE` original **no esborra**. |
| Canviar import pendent | Si s'ha creat intenció TPV, no reutilitzar `DS_ORDER` amb snapshot/import diferent; construir nova oferta/intenció i registrar caducitat de l'anterior. La factura existent pot requerir UC-74 si el servei/preu fiscal real canvia. |
| Canviar assignació | Traspassar **el tram real d'origen** entre factures/inscripcions amb UUID i quanties comprovades, sense crear un segon `CHARGE`. El ledger `enrollment_fund_movement` és proposta pendent, no prova d'implementació. |
| Grup/tercers | Alumne participant no pot demanar per defecte el refund al seu compte si la factura i el pagament són d'una empresa/responsable. Verificar pagador legítim i autorització. |
| Auditoria | Comanda web autenticada, `REQUEST_ID/CORRELATION_ID`, actor/rol, motiu, abans/després, clau idempotent i event terminal. **No afirmar** que totes les rutes passen per `PaymentActionGateway` actualment. |

### Flux objectiu

1. La web recull sol·licitud autenticada i **no executa escriptura fiscal ni de pagament local**; el servidor SIF pendent valida subjecte/rol, `UUID_OPERATION/UUID_FACTURA/UUID_PAYMENT/DS_ORDER` i versions dels estats.
2. Consultar banc/Redsys, factura, assignacions i intenció original: classificar explícitament `NO_PAYMENT`, ingrés confirmat, parcial, refund anterior o resultat incert. No donar per inexistent un cobrament per falta de sync a Prisma.
3. Previsualitzar decisió fiscal, econòmica i acadèmica per cadascuna de les persones afectades. Revocar enllaç sense ingrés, reassignar fons existents, retornar al pagador legítim o proposar canvi d'oferta/rectificativa segons la situació.
4. Aprovar comanda idempotent amb actor i motiu; una referència repetida amb **payload contradictori** és conflicte, no operació nova ni reús automàtic. El gateway d'events és una peça existent, però l'adaptador/autorització del canal i el ledger individual són pendents.
5. Executar un únic efecte econòmic extern si s'escau, conservar `UUID_PAYMENT` original i verificar resposta real del banc/TPV. Registrar estats parcials del document, fons i accés acadèmic.
6. Respondre a la web només amb el resultat acreditat. Una fallada de sync o avís no ha de repetir devolució, rectificativa o `CHARGE`.

**Proves:** cancel·lació amb `DS_ORDER` sense cobrament; callback tardà després de revocació; import modificat amb intenció vella; refund de factura d'empresa demanat per alumne; canvi de curs parcial en pack; dos operadors simultanis; retry mateixa clau amb import nou; consulta directa d'API sense sessió.

## UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Usuari web autoritzat" as U
actor "Gestió de cobraments" as G
rectangle "Web → SIF · canvi de pagament" {
 usecase "UC-103\nDelegar canvi/anul·lació al SIF" as Main
 usecase "Verificar sessió i ingrés real" as Check
 usecase "Revocar intenció sense CHARGE" as Revoke
 usecase "UC-105\nReassignar fons existents" as Move
 usecase "UC-28\nDevolució bancària acreditada" as Refund
 usecase "UC-74\nClassificar document afectat" as Fiscal
}
U --> Main
G --> Main
Main ..> Check : <<include>>
Revoke ..> Main : <<extend>> (sense ingrés)
Move ..> Main : <<extend>> (fons a traspassar)
Refund ..> Main : <<extend>> (retorn aprovat)
Fiscal ..> Main : <<extend>> (contingut fiscal afectat)
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Usuari web autoritzat"]
  actor_1["Gestió de cobraments"]
  subgraph SIF_BOX["Web → SIF · canvi de pagament"]
    uc_0(["UC-103<br/>Delegar canvi/anul·lació al SIF"])
    uc_1(["Verificar sessió i ingrés real"])
    uc_2(["Revocar intenció sense CHARGE"])
    uc_3(["UC-105<br/>Reassignar fons existents"])
    uc_4(["UC-28<br/>Devolució bancària acreditada"])
    uc_5(["UC-74<br/>Classificar document afectat"])
  end
  actor_0 --> uc_0
  actor_1 --> uc_0
  uc_0 -.->|include| uc_1
  uc_2 -.->|extend| uc_0
  uc_3 -.->|extend| uc_0
  uc_4 -.->|extend| uc_0
  uc_5 -.->|extend| uc_0
```

## UML de classes

```mermaid
classDiagram
class WebPaymentChangeController {
 <<DISSENY: integració web no acreditada>>
 +submit(actor,command) result
}
class PaymentChangeDecisionService {
 <<DISSENY: classificació econòmica pendent>>
 +preview(uuidOperation,change) decision
 +applyApproved(decision) result
}
class PaymentActionGateway {
 <<PHP existent: només si la comanda el crida>>
 +run(auditContext,operation) mixed
}
class PaymentService {
 <<PHP existent: registre CHARGE, no anul·lació>>
 +registerPayment(payload) array
}
class EnrollmentFundMovementRepository {
 <<PROPOSTA: traça monetària individual>>
 +append(db,movement) result
}
WebPaymentChangeController --> PaymentChangeDecisionService : rol i decisió
PaymentChangeDecisionService ..> PaymentActionGateway : auditoria quan s'integri
PaymentChangeDecisionService ..> EnrollmentFundMovementRepository : atribució individual pendent
```

## UML de seqüència — intent revocat però cobrament arriba tard

```mermaid
sequenceDiagram
actor U as Usuari web
participant W as WebPaymentChangeController [DISSENY]
participant S as PaymentChangeDecisionService [DISSENY]
participant I as Intenció i callback Redsys [SIF]
participant P as payment_transaction + allocation [SIF]
participant A as Auditoria PaymentActionGateway [PHP, integració pendent]
U->>W: Sol·licitar anul·lació de compra amb DS_ORDER
W->>S: Validar actor, rol, oferta i estat real
S->>I: Consultar intenció i notificacions en cua
S->>P: Cercar CHARGE real i assignació
alt Encara no s'ha cobrat
 S->>I: Revocar enllaç/intenció [contracte pendent]
 S-->>U: Intenció revocada, sense REFUND
else Callback signat confirma ingrés existent o tardà
 I-->>S: Evidència de cobrament real
 S->>A: Registrar decisió i execució aprovada [integració pendent]
 S->>P: Preservar UUID_PAYMENT i decidir refund/saldo/traspàs individual
 S-->>U: Resultat acreditat, no esborrat del CHARGE
end
Note over W,A: La ruta pública register.php actual no implementa ni autoritza aquest canvi.
```

## Traçabilitat

[UC-103 original](../06-fitxes-funcionals/uc-103.md) · [UC-33 revocar URL original](../06-fitxes-funcionals/uc-033.md) · [UC-105 reassignació](uc-105-reassignar-repartir-pagament.md) · [UC-28 refund](uc-028-registrar-devolucio.md) · [UC-74 fiscal](uc-074-classificar-correccio-fiscal.md) · [RedsysCallbackService](../../sif/src/Service/RedsysCallbackService.php) · [PaymentActionGateway](../../sif/src/Service/PaymentActionGateway.php) · [PaymentService](../../sif/src/Service/PaymentService.php) · [Ruta registre actual](../../sif/public/api/payments/register.php).


</details>
