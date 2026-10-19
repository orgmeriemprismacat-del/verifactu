# UC-088 — UML revalidat: decisió multiconcepte i fronteres WEB–PAY–SIF (19/10/2026)

**Font del codi canònic revisada:** main @ 2e896a69ed75921cf65d157b1264f8590341eec5. **PR propietàries contrastades:** #932 (aquest dossier), #961 (abast funcional), #962 (integrada a main), #856 (DRAFT), #1099 @ cc51988576d526605fc10dde8fe0c9c515742c47 (DRAFT) i #1144 (DRAFT). **DOCUMENTAT en aquesta PR, no integrat a main.** Cap dels diagrames «objectiu» acredita implementació. La descripció del runtime és revisió estàtica del codi, no E2E.

## Abast funcional i decisions

- DEC-UC088-PAGAMENT-CONJUNT-MULTIRECEPTOR-2026-10-16-01: quan l'operació i el tractament fiscal ho permetin, **un CHARGE real, N factures legítimes i N assignacions**. No s'infereix receptor de l'alumne, pagador, titular de targeta o responsable acadèmic. L'autorització fiscal dels escenaris és **PENDENT VALIDACIÓ FISCAL**.
- Receptor únic i diverses línies: circuit compartit existent per PACK/GRUP, subjecte a gates. Fraccions i factura prèvia: segons DEC-FRAC i DEC-INT-PACK-GRUP; el nombre de factures no és el nombre de pagaments.
- Variant d'amics **APARCADA**, PR #948 no fusionar/activar; venda de llibres UC-098 històrica d'altra societat, no operativa. Ambdues queden fora del flux nou, sense esborrar l'històric.
- Regla de «factura única per IDPAG» **SUPERADA PER DEC-INT-PACK-GRUP-2026-10-12-01**. La descripció històrica que el validador no quadra totals queda **SUPERADA PARCIALMENT** per InvoicePayloadValidator::assertLineTotalsMatchHeader a main. Els UML històrics romanen en documentacio-pendent-validacio i no són runtime autoritatiu.

## A. Diagrama de components i límits d'implantació ACTUAL (main)

~~~mermaid
flowchart LR
    WEB["WEB: inscripcions, PACK/GRUP, imports comercials"] --> PAY["PAY: confirmació fiscal / intent Redsys"]
    PAY --> INTENT["SIF: redsys_payment_intent, snapshot"]
    REDSYS["Redsys: callback bancari signat"] --> QUEUE["SIF: notificació i cua de callback"]
    QUEUE --> WRK["RedsysCallbackWorker / processor"]
    INTENT --> WRK
    WRK --> BRIDGE["SharedReceiptWorkerBridge"]
    BRIDGE --> POLICY{"SharedSingleRecipientWorkerBoundary"}
    POLICY -->|"Receptor plural explícit"| REVIEW["409 / incidència / revisió"]
    POLICY -->|"Receptor únic autoritzat"| SETTLE["InvoiceService.settleSharedConfirmedReceipt"]
    SETTLE --> LEDGER["factura, factura_linia, registres, payment_transaction, payment_allocation"]
    SETTLE --> DOCS["SharedReceiptFiscalDocumentReader: totes les F1 sota lock abans de commit"]
    DOCS --> OUT["Resultat fiscal plural o singular, outbox / projecció"]
    OUT --> WEBREL["WEB.fact_rels després del commit"]
    OUT --> DOCUMENTS["PDF/QR, fiscal_queue/AEAT, notificacions autoritzades"]
~~~

**Límit:** el worker encara utilitza un únic confirmed_billing i la ruta InvoiceService existent pot generar com a màxim una F1 nova per rebut; pot assignar un cobrament a diverses factures **prèvies** i projectar els documents corresponents. El guard no emet N F1 noves. Les rutes només funcionen amb gates i configuració real autoritzada; un diagrama no demostra un flag habilitat.

## B. Seqüència ACTUAL per una operació amb receptor únic

~~~mermaid
sequenceDiagram
    autonumber
    participant W as WEB / PAY
    participant R as Redsys
    participant Q as SIF CallbackWorker
    participant B as SharedReceiptWorkerBridge
    participant S as InvoiceService
    participant DB as BD fiscal / ledger
    participant P as Outbox / documents
    W->>DB: Intenció / abast comercial confirmat sota autoritat SIF
    R-->>Q: Notificació signada i comprovada
    Q->>B: Settlement de l'intent pendent
    B->>DB: Reconsulta DS_ORDER i snapshot congelat
    B->>B: Guard receptors plurals i gate entorn
    alt Mapa fiscal plural explícit, desconegut o incoherent
        B-->>Q: 409/422; NO executar settlement
        Q-->>P: Incidència o reintent segons política real del worker
    else Únic receptor fiscal suportat
        B->>S: settleSharedConfirmedReceipt
        S->>DB: BEGIN / locks, cobertura anterior i línies
        S->>S: Routing / conciliació de cèntims i propietari
        alt Preinvoice o cobertures no conciliades
            S-->>B: Conflicte / rollback
        else Cobertura fiscal vàlida
            S->>DB: Emetre com a màxim UNA F1 nova, si pertoca
            S->>DB: Un CHARGE confirmat i assignacions
            S->>B: Callback abans de COMMIT
            B->>DB: FOR UPDATE de TOTES les F1 assignades
            B->>B: SharedReceiptFiscalDocuments.project
            B-->>S: Validació i projecció fiscal
            S->>DB: COMMIT
            S-->>B: Resultat immutable
            B-->>Q: fiscal_documents + ancoratge escalar compatible
            Q-->>P: Projecció WEB, documents i avisos; reintents separats
        end
    end
~~~

**Nota operativa:** 409/422 són codis de domini; no s'inventa quin HTTP final, ACK Redsys o estat de job produeix cada excepció. Les notificacions bancàries ja confirmades no es tornen a cobrar. El comportament exacte de la cua/ACK en incidència i el postcommit s'ha de verificar amb worker/MySQL/HTTP.

## C. Activitats ACTUALS: línies, imports i receptor

~~~mermaid
flowchart TD
    S(["Origen comercial i intent de cobrament"]) --> A["Revalidar identitat, permisos, curs/pack, versions i imports"]
    A --> B{"Receptor fiscal explícit i abast congelat?"}
    B -->|No| STOP["Denegar / REVIEW; no inferir receptor"]
    B -->|Sí| C{"Receptors plurals?"}
    C -->|Sí| PLURAL["NO-GO actual: 409 abans de settlement"]
    C -->|No| D["Llegir cobertura fiscal i pagaments previs SIF sota locks"]
    D --> E{"Factures anteriors compatibles i imports exactes?"}
    E -->|No| STOP
    E -->|Sí| F{"Hi ha import fiscal nou no cobert?"}
    F -->|No| G["Assignar cobrament a F1 existents"]
    F -->|Sí, i mode fiscal ho permet| H["Emetre com a màxim UNA F1 nova per receptor"]
    F -->|Factura prèvia obligatòria| STOP
    H --> I["Un CHARGE real i assignacions, sota transacció"]
    G --> I
    I --> J["Validar totes les F1, lots i imports abans de COMMIT"]
    J --> K{"Comprovacions coherents?"}
    K -->|No| L["Rollback i incident; no duplicar cobrament"]
    K -->|Sí| M["Commit; outbox / WEB / PDF / AEAT / SMTP recuperables"]
~~~

## D. Seqüència OBJECTIU, **NO IMPLEMENTADA**: N factures noves / 1 CHARGE

~~~mermaid
sequenceDiagram
    autonumber
    participant C as Client / confirmació fiscal
    participant API as WEB/PAY autenticat
    participant S as SIF executor futur
    participant F as Factura / cadena fiscal
    participant M as Payment ledger / fons
    participant O as Outbox / postcommit
    C->>API: Confirmar receptor real de CADA inscripció
    Note over C,API: Mecanisme de captura/consentiment encara PENDENT DE DECISIÓ DE PRODUCTE
    API->>S: Intent signat amb abast, pagador i receptors
    S->>S: Revalidar consentiment i identitat fiscal, locks de l'operació
    Note over S: Qualificació de cada receptor/règim/emissor PENDENT VALIDACIÓ FISCAL
    S->>S: Planificar factures existents + noves particions
    alt Dades contradictòries o executor no autoritzat
        S-->>API: 409/422/REVIEW; no segon CHARGE
    else Futur contracte aprovat
        S->>F: BEGIN i emetre cada F1 fiscalment justificada
        S->>M: Registrar exactament un CHARGE (UUID_PAYMENT)
        S->>M: Assignar el mateix UUID_PAYMENT a N payment_allocation i lots
        S->>S: Comprovar N F1, suma de cèntims, titularitat i idempotència
        alt Fallada abans del COMMIT
            S->>F: ROLLBACK únic de factures i cobrament SIF
            S-->>API: REVIEW sense cap cobrament addicional
        else Commit coherent
            S->>F: COMMIT
            S->>O: Recuperació WEB.fact_rels, PDF/QR, AEAT i notificacions per factura
            S-->>API: Resultat fiscal múltiple i cobrament únic
        end
    end
~~~

**Advertiment:** Redsys pot haver cobrat abans del commit SIF; «rollback» només descriu les escriptures de BD dins del SIF, **mai una devolució bancària automàtica**. Davant un error postcobrament cal preservar notificació/evidència bancària i reconciliar, sense reenviar una ordre de cobrament nova. Un error després de COMMIT no permet tornar a emetre factures, només reintentar els efectes pendents.

## E. Classes i dades (què és real / què és candidat)

~~~mermaid
classDiagram
    class SharedReceiptWorkerBridge {
      +settle(PDO, InvoiceService, uuidOperation, dsOrder, billing)
    }
    class SharedSingleRecipientWorkerBoundary {
      +assertSupported(snapshot, sourceType)
    }
    class InvoiceService {
      +settleSharedConfirmedReceipt(...)
    }
    class ConfirmedReceiptInvoiceRoutingPolicy {
      +plan(...)
    }
    class SharedReceiptDistributionCoordinator {
      +route(...)
      +verifyDistribution(...)
    }
    class SharedReceiptFiscalDocumentReader {
      +projectLocked(PDO, settled, amount)
    }
    class SharedReceiptFiscalDocuments {
      +project(result, amount, rows)
    }
    class PackMultiRecipientReceiptPartitionPlanner {
      +plan(uuidOperation, idpag, dsOrder, amount, lockedBuckets)
    }
    class PackMultiRecipientAtomicResultGuard {
      +assertMatches(plan, newInvoices, payment, lots)
    }
    class FutureMultiInvoiceSettlement {
      <<not implemented>>
    }
    SharedReceiptWorkerBridge --> SharedSingleRecipientWorkerBoundary
    SharedReceiptWorkerBridge --> InvoiceService
    SharedReceiptWorkerBridge --> SharedReceiptFiscalDocumentReader
    SharedReceiptFiscalDocumentReader --> SharedReceiptFiscalDocuments
    InvoiceService --> SharedReceiptDistributionCoordinator
    SharedReceiptDistributionCoordinator --> ConfirmedReceiptInvoiceRoutingPolicy
    FutureMultiInvoiceSettlement ..> PackMultiRecipientReceiptPartitionPlanner
    FutureMultiInvoiceSettlement ..> PackMultiRecipientAtomicResultGuard
~~~

**Model de dades vigent:** factura/linia/registres i fiscal_queue per factura; payment_transaction.UUID_PAYMENT per CHARGE; payment_allocation.UUID_PAYMENT/UUID_FACTURA/IMPORT_ASSIGNAT per distribució; enrollment_fund_movement i ownership per origen de fons; operation_line_invoice_link i SIF.fact_rels per cobertura; projecció WEB.fact_rels postcommit. Les restriccions del DDL i les dades físicament migrades **no han estat comprovades** en aquest lot. No crear una nova taula o reescriptura fiscal per fer coincidir un UML.

## F. Matriu de traçabilitat i proves, sense atribucions falses

| Pas / invariants | Codi o font | Estat del tall |
| --- | --- | --- |
| N conceptes, receptor únic, cèntims i EXEMPT amb causa | InvoicePayloadValidator, builders de PACK/GRUP, InvoiceService | A main, fiscalitat legal per família encara limitada |
| Cobertura prèvia / dues fraccions / dues F1 ja emeses | ConfirmedReceiptInvoiceRoutingPolicy + SharedReceiptFiscalDocuments | Polítiques a main; proves a la PR #932 i #962 |
| Multi-receptor explícit refusat abans del settlement | SharedSingleRecipientWorkerBoundary | A main via #962; àlies addicionals a #1144 DRAFT |
| Consentiment, abast, origen fiscal per inscripció | #856 i #1099 | Només candidates DRAFT, sense executor |
| N F1 **noves** + 1 CHARGE | Futur executor | **ABSENT / NO-GO** |
| Una font immutable dels imports i fons | payment_transaction + payment_allocation + enrollment_fund_movement | Estructures a main, guard pur amb UUID_PAYMENT dins #1099 (provinent #1174) |
| NIF canònic de la partició PACK | PackMultiRecipientReceiptPartitionPlanner | Delta de #1164 incorporat byte-idèntic a #1099, encara no main |
| Outbox, WEB.fact_rels, documents, correus i ACL | SIF/WEB i fronts propietaris | Components existents, verificació conjuntament ajornada |

**Proves a executar quan pertoqui:** runner no-BD de #932 (14 comprovacions previstes), regressions de #1144 i tests PACK de #1099; reintents/replay, concurrència i rollback MySQL, callback real Redsys, fiscalitat per receptor, contingut del PDF/QR, custòdia, AEAT i SMTP, permís per consultar factures compartides, i comprovació de les dades/configuració de DEV/PRE. **NO EXECUTAT en aquest lot.** Històrics i evidències antigues es preserven, però no s'atribueix PASS a un altre HEAD ni a Actions amb steps buits.

## G. Referències i abast de promoció

- Document històric (no promocionar literalment): documentacio-pendent-validacio/07-uml-integrat/uc-088-decidir-agrupacio-linies-factura-multiconcepte.md; fitxa documentacio-pendent-validacio/06-fitxes-funcionals/uc-088.md.
- Dossier d'auditoria #932: 00-auditoria-consolidacio-multiconcepte-2026-10-15.md.
- Dossier d'abast #961: 02-abast-aprovat-multireceptor-2026-10-16.md, **en PR separada**.
- Dossier de main #962: 03-worker-fail-closed-multireceptor-2026-10-16.md; #1144: 04-guard-alies-receptors-worker-2026-10-18.md (en PR).
- Les decisions versionades de main prevalen sobre les propostes històriques. L'UML objectiu no aprova una nova política fiscal.

**No modificar original ni codi-drive; no merge, desplegament, FTP, migració de BD ni activació de flags.**