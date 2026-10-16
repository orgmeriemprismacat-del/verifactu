# UC-20d · Aplicar un codi promocional a una compra

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `DISSENY_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-020d.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-020d/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-020d/README.md).

Validar codi i titular, revalidar preu sota control concurrent, reservar/consumir i congelar-ne efecte són requisits diferenciats; el repositori de drets de regal no demostra el flux de codi promocional personal complet.

**Frontera funcional:** Hi ha 1 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència conserva l’escenari FINAL existent amb avís de vigència; els passos pendents no es declaren implementats. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-020d classes · contrast parcial](../../documentacio/04-casos-us/UC-020d/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-020d/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-020d/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · FINAL conservat

![UC-020d sequencia · contrast parcial](../../documentacio/04-casos-us/UC-020d/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-020d/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-020d/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-020d activitats · contrast parcial](../../documentacio/04-casos-us/UC-020d/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-020d/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-020d/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

Validar codi i titular, revalidar preu sota control concurrent, reservar/consumir i congelar-ne efecte són requisits diferenciats; el repositori de drets de regal no demostra el flux de codi promocional personal complet.

**Correspondència amb la fitxa:** `UC20D-FLOW-001`, `UC20D-COMP-001`, `UC20D-FISC-001`, `UC20D-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-020d.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-020d.** Codi promocional, dret de regal i saldo monetari no són intercanviables. Reserva/consum de regals no certifica validació d'un codi personal ni bloqueig del preu abans del CLAIM.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-020d/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Finalitat:** validar un **codi introduït pel comprador**, determinar el dret de descompte que representa i congelar `DESC_CODI_PROMO` i l'import final abans del pagament. No equival automàticament a una promoció temporal general (UC-20c), a un saldo monetari ni a un codi regal ja cobrat (UC-18). El catàleg marca el SQL i la validació comercial finals com a pendents.

**Evidència contrastada:** `LegacyCourseInvoicePayloadBuilder` trasllada `discount.code`/`DESC_CODI_PROMO` al camp `discount_code` de línia fiscal quan hi ha un descompte monetari positiu i pot inferir l'origen `CODI_PROMO` si el codi és present. La migració defineix `commercial_entitlement` amb `CODE_HASH`, `HOLDER_PARTY_KEY`, `RULE_VERSION`, `EXPIRES_AT`, `STATUS` i `CONSUMED_UUID_OPERATION`, i el diccionari preveu `ENTITLEMENT_TYPE=PROMOTION_CODE`. **No s'ha acreditat cap `PromotionCodeRedemptionService` PHP que validi/consumeixi codis, ni que totes les promocions de PrisMa s'hagin migrat a aquesta taula.** El builder fiscal **no comprova** que el codi sigui real, vigent o de consum únic.

## 1. Fitxa funcional de codi promocional

| Aspecte | Contracte |
| --- | --- |
| Actors | Comprador, ecommerce i operador autoritzat que pot emetre o validar el codi; no donar accés a dades del titular d'un dret només per conèixer la cadena del codi. |
| Entrada | Codi normalitzat, identitat/titular quan s'exigeixi, `ID_INSC`, curs/edició, preu abans del descompte i moment de l'aplicació. Les regles de longitud, majúscules i ús compartit **no es fixen al constructor fiscal**. |
| Verificació del dret | Tipus de dret `PROMOTION_CODE` quan el circuit triat és `commercial_entitlement`, hash del codi, titular o política de codi públic, estat, vigència i límit d'usos. L'esquema només té **un** `CONSUMED_UUID_OPERATION` per dret: no suposar que modela promocions multiús amb un sol registre. |
| Descompte facturable | `discount.origin=CODI_PROMO`, `discount.code`, `base`, `amount`, `mode`, `pct` i text visible, segons regla comercial real. `LegacyCourseInvoicePayloadBuilder` calcula i valida `base-discount=total`, però **no compara l'import amb la política del codi**. |
| Reserva i consum | Si el codi té ús limitat, **reservar-lo abans del TPV i consumir-lo una sola vegada després del cobrament confirmat**, o alliberar la reserva quan l'intent s'anul·la; això és **disseny**, no lògica PHP acreditada. |
| Efecte econòmic | Aplicar un codi de **descompte** no ingressa ni mou diners; es registra només l'import final que realment paga el comprador. Si el codi representa **valor prepagat**, és un altre contracte (regal/crèdit), amb transferència interna de valor i no un descompte nou per defecte. |

### 1.1. Flux objectiu del codi

1. El comprador introdueix el codi al checkout; el servidor el normalitza i consulta la regla efectiva/titularitat i l'activitat/edició seleccionada sense retornar dades personals del titular d'un codi privat.
2. Un servei **pendent** determina si el codi és vàlid, actiu, no caducat, elegible per al curs/edició i compatible amb altres descomptes. **La presència de `DESC_CODI_PROMO` al llegat no prova aquesta validació.**
3. Calcula el preu final amb decimals i deixa una decisió amb regla/versionat, quantitat i compatibilitat; si el codi és de consum únic, reserva l'ús amb bloqueig/idempotència i vinculació a l'operació comercial.
4. UC-63 congela intenció, import final, origen `CODI_PROMO` i codi/identificador de regla en el snapshot fiscal. **La custòdia del codi en clar s'ha de limitar**: la taula de dret conserva hash, mentre que la decisió de si el codi es mostra al text fiscal s'ha de regir per privacitat i necessitat.
5. Redsys comunica callback; en autorització UC-03 el worker genera factura. `LegacyCourseInvoicePayloadBuilder` **sí que transporta** el codi i el descompte al payload, i `InvoiceService` emet/reutilitza factura i registra el cobrament real de l'import final.
6. El coordinador objectiu marca el dret `CONSUMED` només quan la compra està conciliada, i conserva el vincle a `UUID_OPERATION`/`ID_INSC`. **La factura emesa no acredita consum del codi a la taula `commercial_entitlement`** en el PHP inspeccionat.
7. Si el pagament és denegat, es conserva o allibera la reserva segons política. Un retry equivalent no pot consumir una segona vegada un codi d'un sol ús ni generar una segona factura.

### 1.2. Variants i diferències del cas UC-20c

| Situació | Regla |
| --- | --- |
| Codi no existent, caducat o assignat a una altra persona | No aplicar-lo ni revelar el titular; registrar intent fallit quan pertoqui. |
| Codi d'ús únic amb dues compres concurrents | Un únic consum lligat a una operació, la segona rep conflicte o no aplicable; la implementació efectiva dels locks és pendent. |
| Codi públic multiús | **No** fer servir un únic `CONSUMED_UUID_OPERATION` compartit com a prova de N consums; definir un model de participacions/quotes o emissions individualitzades. |
| Codi de regal amb saldo ja cobrat | UC-18/119: és aplicació d'un dret prepagat, no `discount_amount` arbitrari més un `CHARGE` del valor total. |
| Codi present al snapshot però descompte 0 | El builder afegeix `discountFields()` a la línia **només si `discount_amount > 0`**; no afirmar que la factura sempre conserva `DESC_CODI_PROMO` en una línia sense descompte. |
| El codi s'aplica després d'emetre | UC-90 i classificació fiscal/econòmica: no editar el camp `DESC_CODI_PROMO` d'una factura immutable ni retornar diners automàticament. |

**Proves pendents:** validesa i caducitat, titular/privacitat, ús únic concurrent, multiús, reintent de TPV denegat, codi amb descompte zero, import incorrecte, pack/grup, devolució i canvi de curs.

### 1.3. `promocions`: titular, vigència i consum al llegat

A l'ecommerce la persona compradora introdueix el codi al camp «Codi promocional». La taula llegada `promocions` conserva almenys `CODI_DESCOMPTE`, `DNI`, `MES`, `CURS`, `PERCENTATGE`, `USED`, `DATAI` i `DATAF`. `cnsSiTePromocioDispo` cerca codis disponibles per patró, DNI, `USED=0` i dates de vigència; `updDataFPromocio` pot tancar-ne la vigència amb `DATAF=CURRENT_TIME`. Aquests mètodes del llegat no acrediten un servei nou de validació i consum al SIF.

El procediment descriu codis del patró `MACABODETITULAR#...` com a personals, intransferibles i d'un sol ús. **No s'ha d'estendre aquesta restricció a tots els codis promocionals** sense revisar la regla concreta. Abans d'oferir el preu reduït, validar titular, curs/mes, ús i període; després congelar el resultat al snapshot de la compra. El codi complet i el DNI no han d'aparèixer indiscriminadament al PDF: el text visible pot ser genèric i la prova comercial queda en accés restringit.

En un canvi de curs, el circuit llegat pot tancar la promoció amb `updDataFPromocio`. UC-26/71 ha de preservar quina aplicació s'ha consumit i decidir expressament si es pot traslladar o revertir; no reobrir un codi per defecte ni reconstruir la factura inicial amb el preu nou. La nova taula `commercial_entitlement` és un **model objectiu diferent**: no donar per migrats els codis de `promocions` ni utilitzar un sol `CONSUMED_UUID_OPERATION` per representar N usos d'un codi públic.

### 1.4. Proves addicionals (no executades)

| ID | Escenari | Resultat |
| --- | --- | --- |
| CP-01 | Codi personal vàlid per DNI, curs, mes i dates | Descompte i regla congelats abans de Redsys. |
| CP-02 | Codi d'un altre titular, usat o fora de vigència | Cap aplicació i cap revelació de dades del titular. |
| CP-03 | Doble compra amb un codi d'un sol ús | Consum únic i reintent idempotent; reserva concurrent pendent d'implementar. |
| CP-04 | Canvi de curs amb promoció aplicada | Decisió registrada sobre tancament o reutilització, sense editar factura inicial. |
| CP-05 | Caducitat del codi després de facturar | Factura original immutable; només afecta usos futurs segons regla. |

## 2. UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Comprador" as B
actor "Gestió comercial" as G
rectangle "SIF · codi promocional" {
 usecase "UC-20d\nAplicar codi promocional" as Main
 usecase "Validar codi, titular i regla" as Check
 usecase "Reservar dret si és limitat" as Reserve
 usecase "Congelar import i codi al snapshot" as Freeze
 usecase "UC-117\nGestionar cicle del codi" as Cycle
}
B --> Main
G --> Cycle
Main ..> Check : <<include>>
Main ..> Freeze : <<include>>
Reserve ..> Main : <<extend>> (codi amb consum limitat)
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Comprador"]
  actor_1["Gestió comercial"]
  subgraph SIF_BOX["SIF · codi promocional"]
    uc_0(["UC-20d<br/>Aplicar codi promocional"])
    uc_1(["Validar codi, titular i regla"])
    uc_2(["Reservar dret si és limitat"])
    uc_3(["Congelar import i codi al snapshot"])
    uc_4(["UC-117<br/>Gestionar cicle del codi"])
  end
  actor_0 --> uc_0
  actor_1 --> uc_4
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_3
  uc_2 -.->|extend| uc_0
```

## 3. Diagrama de classes: builder existent i consum pendent

```mermaid
classDiagram
direction LR
class PromotionCodeRedemptionService {
 <<DISSENY: no acreditat>>
 +validate(code,actor,course) decision
 +reserve(codeHash,uuidOperation) result
 +consume(uuidOperation) result
}
class CommercialEntitlementRepository {
 <<DISSENY: SQL definit, writer no acreditat>>
 +findByCodeHash(db,codeHash) entitlement
 +reserve(db,id,operation) result
 +consume(db,id,operation) result
}
class LegacyCourseInvoicePayloadBuilder {
 <<PHP existent>>
 +build(snapshot) array
}
class RedsysCourseInvoiceService {
 <<PHP existent>>
 +issueFromIntentSnapshot(db,dsOrder,snapshot) array
}
class InvoiceService {
 <<PHP existent>>
 +issueInvoice(payload) array
}
PromotionCodeRedemptionService --> CommercialEntitlementRepository : regla i consum [DISSENY]
RedsysCourseInvoiceService --> LegacyCourseInvoicePayloadBuilder : codi fiscal congelat
RedsysCourseInvoiceService --> InvoiceService : factura + CHARGE real
```

## 4. Seqüència — aplicar i consumir un codi d'ús únic (DISSENY/PARCIAL)

```mermaid
sequenceDiagram
autonumber
actor B as Comprador
participant UI as Ecommerce [pendent]
participant C as PromotionCodeRedemptionService [DISSENY]
participant E as CommercialEntitlementRepository [DISSENY]
participant Bank as Redsys
participant W as Worker [UC-03]
participant Fiscal as LegacyCourseInvoicePayloadBuilder [PHP]
participant Invoice as InvoiceService [PHP]
B->>UI: Introduir codi promocional
UI->>C: validate(codi,actor,edició)
C->>E: findByCodeHash(codi_hash)
alt Codi no vàlid/no elegible
 E-->>C: No aplicable
 C-->>UI: Rebutjar codi
else Codi aplicable
 E-->>C: Regla, valor i estat
 UI->>C: reserve(codi_hash,UUID_OPERATION) si consum únic
 C-->>UI: Reserva identificada
 UI->>UI: Congelar snapshot amb descompte i import final
 UI->>Bank: Crear intenció UC-63 i redirigir TPV
 alt TPV denegat
  Bank-->>UI: No cobrat
  UI->>C: Alliberar reserva segons regla
 else TPV confirmat
  Bank->>W: Callback validat i job persistent
  W->>Fiscal: build(snapshot original)
  Fiscal-->>W: Línia amb descompte/code si import >0
  W->>Invoice: issueInvoice(payload i CHARGE confirmat)
  Invoice-->>W: UUID_FACTURA i UUID_PAYMENT
  W->>C: consume(UUID_OPERATION) [integració futura]
  C->>E: Consum idempotent del dret
 end
end
Note over C,E: No existeix al PHP consultat el servei de validació/consum del codi
```

## 5. Traçabilitat

[UC-20d original](../06-fitxes-funcionals/uc-020d.md) · [UC-20c promoció temporal](uc-020c-aplicar-promocio-temporal.md) · [UC-117 cicle del dret original](../06-fitxes-funcionals/uc-117.md) · [UC-18 regal](uc-018-bescanviar-regal.md) · [UC-90 ajust posterior original](../06-fitxes-funcionals/uc-090.md) · [LegacyCourseInvoicePayloadBuilder](../../sif/src/Service/LegacyCourseInvoicePayloadBuilder.php) · [Migració commercial_entitlement](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql) · [Diccionari tipus de dret](../05-governanca-operacio/24-diccionari-camps-i-valors.md).


</details>
