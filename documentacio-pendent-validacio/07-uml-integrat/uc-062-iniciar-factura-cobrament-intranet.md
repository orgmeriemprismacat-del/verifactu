# UC-62 · Iniciar una factura o un cobrament des de la intranet

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-062.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-062/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-062/README.md).

L'adaptador ha de resoldre actor i seleccionar ordre concreta; els commands d'emissió i el gateway de pagaments tenen contractes diferents; verificar cada caller abans d'afirmar cutover complet de la intranet.

**Frontera funcional:** Hi ha 9 superfícies HTTP relacionades al tall local, amb 5 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-062 classes · contrast parcial](../../documentacio/04-casos-us/UC-062/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-062/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-062/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-062 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-062/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-062/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-062/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-062 activitats · contrast parcial](../../documentacio/04-casos-us/UC-062/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-062/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-062/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

L'adaptador ha de resoldre actor i seleccionar ordre concreta; els commands d'emissió i el gateway de pagaments tenen contractes diferents; verificar cada caller abans d'afirmar cutover complet de la intranet.

**Correspondència amb la fitxa:** `UC62-FLOW-001`, `UC62-COMP-001`, `UC62-FISC-001`, `UC62-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-062.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-062.** Hi ha adaptadors i ordres SIF específiques; la descripció genèrica de canal sempre absent és massa àmplia. Cal inventariar cada consumidor i el seu gate abans d'afirmar cobertura total.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-062/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu original:** l'adaptador de la intranet ha d'enviar una ordre autenticada a `InvoiceService` o `PaymentService`; no hi pot haver una segona via d'escriptura fiscal. **Estat [LEGACY/DISSENY] del canal:** el nucli PHP existeix, però no s'ha acreditat un controlador integrat i autoritzat de la intranet productiva.

## 1. Evidència executable i límits

`ManualInvoiceService::issueManualInvoice()` transforma dades amb `ManualInvoicePayloadBuilder` i crida `InvoiceService::issueInvoice()`. El builder marca `source_channel=INTRANET`, `source_type=MANUAL`, requereix usuari intern i prepara opcionalment un bloc `payment`. **Que el payload digui INTRANET no acredita que la petició provingui d'una sessió autenticada de la intranet.**

`ManualPaymentService::registerByUuid()/registerByNumVisible()` localitza factura existent i registra un `CHARGE` mitjançant `ManualPaymentPayloadBuilder` i `PaymentService`; no emet un nou registre fiscal en aquesta funció. `process-manual-invoice.php`, `process-manual-course.php` i `process-manual-payment.php` són scripts **CLI que rebutgen `SIF_ENV=production`**; no constitueixen endpoints web productius. `sif/public/api/payments/register.php` exposa `PaymentService::registerPayment()` a partir de JSON i, en el codi consultat, **no s'hi identifica cap comprovació de sessió/rol de la intranet**: no equiparar disponibilitat d'API amb autorització.

## 2. Regles específiques

| Decisió de l'operador | Comanda i invariant |
| --- | --- |
| Emetre abans de cobrar | UC-04/69 confirma receptor, import, inscripcions i línies; el payload inicial **sense `payment`** crea factura i cua fiscal, amb cobrament pendent. No registrar `CHARGE` anticipat. |
| Emetre amb ingrés ja acreditat | `ManualInvoiceService` pot rebre bloc `payment`; només incloure'l quan s'ha contrastat la referència/valor real del moviment i que no existeix un `UUID_PAYMENT` previ. No inventar ingrés perquè el formulari té `PAGAMENT=1`. |
| Registrar ingrés d'una factura existent | `ManualPaymentService` reutilitza `UUID_FACTURA` i no crida `issueInvoice()`; mostrar pendent i comprovar quantia i titular del pagament real abans de confirmar. |
| Idempotència | La clau de factura i la de cobrament són diferents. `PaymentService` retorna un pagament existent per clau **sense comparar-ne el payload nou**; una nova clau per la mateixa transferència pot crear segon `CHARGE`. Cal comparar proveïdor/referència/import/data i respondre conflicte si és contradictori. |
| Autorització i auditoria | El servidor valida sessió, rol, `ID_INSC` o entitat i capacitat d'emetre o cobrar. `PaymentActionGateway` pot escriure events per accions que **hi passen**, però la ruta `public/api/payments/register.php` revisada instancia `PaymentService` directament: no afirmar traça del gateway universal. |
| Grup/pack | Una factura pot contenir múltiples participants i un cobrament extern únic; `fact_rels` i `payment_allocation` no acrediten import atribuït a cadascun. No duplicar `CHARGE` per alumne. |

### Flux objectiu

1. L'operador obre una inscripció o factura en la intranet; el **gateway pendent** comprova usuari i permís, consulta dades vigents i identifica si ja existeix factura/pagament per aquell fet.
2. Previsualitza **acció única** (emetre, emetre abans de cobrar o registrar cobrament d'una factura existent), receptor, imports per línia i evidència bancària; si hi ha divergència, pendent UC-82.
3. Construir ordre amb `REQUEST_ID`, origen verificat, `IDEMPOTENCY_KEY` i snapshot congelat; rebutjar clau reutilitzada amb contingut diferent.
4. Executar servei SIF una vegada, conservar `UUID_FACTURA` i `UUID_PAYMENT` si realment existeixen. La sincronització al llegat és **posterior i no atòmica** amb la transacció SIF.
5. Rellegir resultat i mostrar separadament estat fiscal, monetari, documental i acadèmic. Si només falla el resum llegat, **no repetir emissió/cobrament**.

**Proves:** usuari sense permís que crida API directament; factura pendent pagada en dos trams; grup de tres persones amb un sol ingrés; clau idempotent repetida amb import diferent; `SIF_ENV=production` en script CLI; error de sync llegat després de commit SIF.

### Punt de tall entre els AJAX antics i la comanda SIF autoritzada

**Dues pantalles, dues operacions diferents.** `/alumnes/genera-factura-abans-pagar/` obté inscripcions, receptor i concepte i crida `generaFacturaElectronica_Factures.php`, que al llegat crea una **factura real sense cobrament**. `/alumnes/pagaments/` cerca per `buscarInfomacioPagament.php` i, després del modal `mostrarModalConfPag.php` quan escaigui, crida `efectuarPagament.php` amb identificador, tipus, import, data, banc, observacions, número de factura i indicador `efact`. El primer circuit correspon a UC-04 i el segon a UC-02 **si existeix factura SIF**, no a un `issueInvoice()` universal per cada petició.

**Frontera d'autorització i dades.** A les pantalles antigues, `tePermisEdicio` i imports/dates es comproven en JS; el pagament es recalcula visualment des de l'HTML i la factura prèvia calcula `preuTotal` del DOM. El futur adaptador ha de **validar de nou al servidor** sessió/rol, entitat o `ID_INSC`, origen bancari i quantia, curs/edició, factura ja existent i receptor fiscal. El nom `source_channel=INTRANET` en un builder PHP o la ruta genèrica `public/api/payments/register.php` **no acredita autenticació ni autorització de l'usuari de la intranet**.

**Resultat recuperable i sincronització.** Si es confirma `issueInvoice()` però falla PDF, email o resum `web.inscripcions`, respondre amb `UUID_FACTURA` i fase pendent, mai crear una factura local alternativa. Si es confirma `registerPayment()` però falla `updPayInscr` o l'actualització acadèmica, recuperar `UUID_PAYMENT` i reprendre UC-47/53. El pas de «Passar pagaments» pot tocar inscripció individual, grup, pack o regal, però N línies operatives no justifiquen N `CHARGE` si només hi ha una transferència real.

**Reutilització i contradicció.** Un reintent de doble clic amb la **mateixa operació i payload** ha de recuperar identificadors, mentre que mateixa clau amb receptor/import/assignacions canviats és conflicte. Ni `PaymentService` ni `InvoiceService` acrediten comparació semàntica completa en la seva branca de reús; la comprovació transversal és part de l'adaptador pendent. `E_FACT` és un indicador administratiu diferent de l'emissió abans de cobrar.

### Proves d'entrada intranet (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| IN-62-01 | Invocar `efectuarPagament.php` sense permís de la pantalla | Denegar al servidor; no registrar cap moviment. |
| IN-62-02 | Factura prèvia d'empresa seguida de transferència | Una factura i un cobrament posterior amb UUIDs diferents, cap duplicat fiscal. |
| IN-62-03 | Manipular al DOM `preuTotal` o `PAGAMENT` | Recalcular/validar al backend amb prova econòmica real. |
| IN-62-04 | SIF confirma però falla sync llegat | Recuperar UUID i reintentar només fase de sincronització. |
| IN-62-05 | Grup amb tres inscripcions pagat amb una única transferència | Un `UUID_PAYMENT` i atribucions internes reals, no tres ingressos ficticis. |
| IN-62-06 | Reús de clau amb import o receptor incompatible | Conflicte de payload, no èxit silenciós. |

## UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Operador intranet" as O
rectangle "Intranet → SIF" {
 usecase "UC-62\nIniciar factura o cobrament" as Main
 usecase "Autoritzar i classificar acció" as Decide
 usecase "Emetre factura via InvoiceService" as Invoice
 usecase "Registrar ingrés real via PaymentService" as Payment
 usecase "Sincronitzar resum llegat després del commit" as Sync
}
O --> Main
Main ..> Decide : <<include>>
Invoice ..> Main : <<extend>> (emissió aprovada)
Payment ..> Main : <<extend>> (ingrés acreditat)
Sync ..> Main : <<extend>> (resultat SIF confirmat)
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Operador intranet"]
  subgraph SIF_BOX["Intranet → SIF"]
    uc_0(["UC-62<br/>Iniciar factura o cobrament"])
    uc_1(["Autoritzar i classificar acció"])
    uc_2(["Emetre factura via InvoiceService"])
    uc_3(["Registrar ingrés real via PaymentService"])
    uc_4(["Sincronitzar resum llegat després del commit"])
  end
  actor_0 --> uc_0
  uc_0 -.->|include| uc_1
  uc_2 -.->|extend| uc_0
  uc_3 -.->|extend| uc_0
  uc_4 -.->|extend| uc_0
```

## UML de classes

```mermaid
classDiagram
class IntranetFiscalActionController {
 <<DISSENY: autorització/integració no acreditada>>
 +submit(actor,command) result
}
class ManualInvoiceService {
 <<PHP existent>>
 +issueManualInvoice(input) array
}
class ManualPaymentService {
 <<PHP existent>>
 +registerByUuid(sifDb,uuidFactura,input) array
 +registerByNumVisible(sifDb,numVisible,input) array
}
class InvoiceService {
 <<PHP existent>>
 +issueInvoice(payload) array
}
class PaymentService {
 <<PHP existent: reús per clau sense comparar payload>>
 +registerPayment(payload) array
}
IntranetFiscalActionController --> ManualInvoiceService : si cal emetre
IntranetFiscalActionController --> ManualPaymentService : si factura existent
ManualInvoiceService --> InvoiceService : payload fiscal
ManualPaymentService --> PaymentService : ingrés
```

## UML de seqüència — factura ja emesa, transferència posterior

```mermaid
sequenceDiagram
actor O as Operador
participant C as IntranetFiscalActionController [DISSENY]
participant I as Consulta de factura existent [SIF]
participant M as ManualPaymentService [PHP]
participant P as PaymentService [PHP]
participant L as LegacySyncService [PHP, pas separat]
O->>C: Registrar transferència real per UUID_FACTURA
C->>C: Autoritzar sessió/rol i validar referència bancaria
C->>I: Llegir factura, estat i pagaments ja registrats
alt Transferència no acreditada o possible duplicat
 C-->>O: Pendent de conciliació, sense segon CHARGE
else Ingrés nou verificat
 C->>M: registerByUuid(sifDb,uuidFactura,input)
 M->>P: registerPayment(payload amb allocations)
 P-->>M: UUID_PAYMENT nou o reutilitzat
 M-->>C: UUID_FACTURA i UUID_PAYMENT
 C->>L: Sincronització posterior si correspon [no atòmica]
 C-->>O: Resultat SIF i estat llegat diferenciats
end
Note over C,P: Els scripts CLI de prova no acrediten controlador intranet productiu.
```

## Traçabilitat

[UC-62 original](../06-fitxes-funcionals/uc-062.md) · [UC-04 factura pendent](uc-004-emetre-factura-abans-cobrar.md) · [UC-86 auditar pagament](uc-086-auditar-accio-pagament.md) · [UC-82 conciliació](uc-082-reconciliar-sif-bd-llegada.md) · [ManualInvoiceService](../../sif/src/Service/ManualInvoiceService.php) · [ManualPaymentService](../../sif/src/Service/ManualPaymentService.php) · [PaymentService](../../sif/src/Service/PaymentService.php) · [Ruta pública de pagament](../../sif/public/api/payments/register.php) · [Script CLI manual](../../sif/scripts/process-manual-payment.php).


</details>
