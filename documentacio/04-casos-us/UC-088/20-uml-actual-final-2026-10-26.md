# UC-088/20 — UML actual i objectiu

> **Actualització 27/10/2026:** el [dossier21](21-completitud-implementacio-2026-10-27.md) incorpora la seqüència executable completa de checkout, binding, intent independent, callback, transacció fiscal/econòmica i recuperació. Les etiquetes «connector/adaptador pendent» dels diagrames següents són la fotografia del 26/10, superada per aquesta implementació local; hosting i desplegament continuen separats.

**Data:** 26/10/2026. Els diagrames descriuen responsabilitats i fronteres; no acrediten execució E2E o desplegament. La [fitxa19](19-fitxa-funcional-vigent-2026-10-26.md) i el [dossier18](18-auditoria-implementacio-agrupacio-2026-10-26.md) fixen l'abast i l'evidència.

## Casos d'ús

```mermaid
flowchart LR
  C["Canal autenticat / orquestrador"] --> U["UC-088: decidir agrupació"]
  U --> P["Comprovar identitats i document"]
  U --> L["Conservar línies, descomptes i cèntims"]
  U --> F["Conservar cobertura fiscal anterior"]
  U --> D["Preparar documents compatibles"]
  D --> I["Emissor SIF transaccional existent"]
  I --> V["Validar i congelar emissor/receptor"]
  I --> R["Factura / registre / cua / documents"]
```

El canal no adquireix nous permisos mitjançant el classificador. El nombre d'operacions TPV no decideix el nombre de documents fiscals.

## Classes i límits actuals

```mermaid
classDiagram
  class MultiConceptInvoiceDecisionService {
    <<decisió documental pura>>
    +decide(components) array
    +assertSingleDocument(payload) void
  }
  class InvoicePayloadValidator {
    +validate(payload) array
  }
  class InvoiceService {
    +issueInvoice(payload) array
    +settleSharedConfirmedReceipt() array
  }
  class FiscalSnapshotFactory {
    +freeze(payload,number,issuedAt) array
  }
  class RegistrationSnapshot {
    +invoice(db,chain,snapshot,generatedAt) array
  }
  class FiscalMapper {
    +map(snapshot) array
    +assertQualifiedInvoiceLines(lines,totals) void
  }
  class InvoiceRepository {
    +createInvoiceGraph() array
  }
  class PackRecipientPaymentSlicePlanner {
    <<planifica una fracció sense cobrar>>
  }
  class PackRecipientSubsequentReceiptLedgerPolicy {
    <<política pura; lector íntegre pendent>>
  }
  class PaymentSingleRecipientGuard {
    +assertLocked(db,payload) void
  }
  class PaymentRepository {
    +createPayment(db,payload) array
  }
  class PaymentService {
    <<nou cobrament i replay>>
  }
  InvoiceService --> InvoicePayloadValidator
  InvoicePayloadValidator --> MultiConceptInvoiceDecisionService : compatibilitat del document
  FiscalSnapshotFactory --> MultiConceptInvoiceDecisionService : revalidació al freeze
  RegistrationSnapshot --> MultiConceptInvoiceDecisionService : abans de llegir la cadena
  MultiConceptInvoiceDecisionService --> FiscalMapper : mateix contracte de desglossos
  InvoiceService --> InvoiceRepository : transacció existent
  InvoiceRepository --> FiscalSnapshotFactory : emissor runtime i snapshot
  InvoiceRepository --> FiscalMapper : desglossos fiscals
  PaymentRepository --> PaymentSingleRecipientGuard : abans INSERT CHARGE multifactura
  PaymentService --> PaymentSingleRecipientGuard : replay amb assignacions persistides
  PackRecipientPaymentSlicePlanner ..> InvoiceService : connector independent pendent
  PackRecipientSubsequentReceiptLedgerPolicy ..> InvoiceService : adaptador autoritatiu pendent
```

El classificador no llegeix BD, no acredita drets legals i no crea UUID_PAYMENT, DS_ORDER o factures. Les línies amb règims diferents conserven la seva classificació; no es presenta una prohibició fiscal general d'agrupar-les.

## Seqüència de validació documental

```mermaid
sequenceDiagram
  participant C as Circuit propietari
  participant G as Decisió documental
  participant I as InvoiceService
  participant V as InvoicePayloadValidator
  participant R as Repositoris SIF
  participant F as Frontera fiscal
  C->>G: Components comercials/fiscals qualificats
  G-->>C: Documents compatibles i cobertura preservada
  C->>I: Comanda d'emissió autoritzada
  I->>V: Validar document, línies i totals
  alt Metadata contradictòria o dada invàlida
    V-->>I: Error de validació / conflicte
    I-->>C: Sense emissió
  else Document compatible
    I->>R: Revalidar estat i cobertura sota locks
    R->>F: Congelar emissor runtime i receptor
    F-->>R: Snapshot i registre AEAT
    R-->>I: Resultat transaccional idempotent
    I-->>C: Identitats persistides
  end
```

La compatibilitat del pla no elimina les comprovacions del servei transaccional ni autoritza una obligació fiscal desconeguda.

## CHARGE multifactura i replay

```mermaid
sequenceDiagram
  participant S as PaymentService
  participant R as PaymentRepository
  participant G as PaymentSingleRecipientGuard
  participant D as BD SIF sota transacció
  S->>R: Nou CHARGE amb N factures
  R->>G: Comprovar receptor abans INSERT
  G->>D: Bloquejar capçaleres i ALTA originals
  alt Identitat diferent o evidència absent
    G-->>R: Conflicte 409
  else Una identitat fiscal coherent
    G-->>R: Compatible
    R->>D: Persistir moviment i assignacions
  end
  Note over S,G: En replay es revaliden les assignacions originals abans d'aliases i callbacks
```

## Activitats actuals i circuit final pendent

```mermaid
flowchart TD
  A["Mateix IDPAG amb N compres"] --> B["Qualificar emissor/receptor per component"]
  B --> C{"Receptor del pagament únic i acreditat?"}
  C -->|"No / dades contradictòries"| X["REVIEW / fail-closed"]
  C -->|"Sí"| D["Decidir documents segons identitat i cobertura"]
  D --> E["Validació documental i cèntims"]
  E --> F{"Necessita circuit independent per receptor?"}
  F -->|"No"| G["Circuit SIF existent i els seus gates"]
  F -->|"Sí"| H["OBJECTIU PENDENT: lector SIF íntegre sota locks"]
  H --> J["OBJECTIU PENDENT: elegibilitat i writer de parts"]
  J --> K["OBJECTIU PENDENT: DS_ORDER/intent separat per receptor"]
  K --> L["OBJECTIU PENDENT: callback i settlement idempotents"]
  L --> M["Assignacions per factura/línia i recuperació postcommit"]
```

Per a receptors A i B hi haurà dos pagaments reals independents; mai un únic CHARGE repartit entre A i B. La presència de planners purs o previews no habilita les activitats pendents.

## Substitucions i evidència

**SUPERADA PARCIALMENT** la seqüència antiga de curs+llibre i un CHARGE per receptors diferents, per [DEC-UC088 de 20/10](../../../00-control/01-governanca/DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md) i pel perímetre inactiu de llibres/amics. L'[UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-088-decidir-agrupacio-linies-factura-multiconcepte.md) es conserva íntegre com a antecedent.

**Estat de proves de la revisió:** consultar dossier18; cap evidència de hosting, Redsys real o desplegament es dedueix dels diagrames.
