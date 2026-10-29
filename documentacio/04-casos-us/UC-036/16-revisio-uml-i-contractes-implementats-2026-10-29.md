# UC-036 — Revisió complementària d'UML, dades i fonts de codi (29/10/2026)

> **RESOLUCIÓ DOCUMENTAL EN PR #1415 (29/10/2026):** els punts UML-36-01..05 s'han corregit al [dossier UML 10](10-uml-operatiu-2026-10-29.md) contra el SHA de main auditat. Els dos processos ara tenen disparadors independents; INTRANET consulta via API UC-007; `PROCESSING → RETRY|ERROR` inclou leases caducats; `ARCHIVED` no es presenta com una transició del worker; el diagrama ER incorpora `STORAGE_REF` i la migració additiva del 16/09. **Això tanca les discrepàncies del model documental, no prova els renderitzats a GitHub ni la funcionalitat del hosting.** D36-01 sobre modalitat QR continua pendent de verificació dels productors upstream.

**Àmbit:** auditoria documental sobre `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Estat:** annex de revisió en PR #1415, no prova funcional ni conformitat de hosting. Manté la propietat de la documentació existent sense reescriure els fitxers que altres fronts poden estar editant.

## 1. Defectes de representació UML a revisar abans de merge

| ID | Diagrama/document | Observació | Correcció documental necessària |
| --- | --- | --- | --- |
| UML-36-01 | `10-uml-operatiu-2026-10-29.md`, activitat §2 | El gràfic encadena obligatòriament la generació i la descàrrega (`job COMPLETED → UC-007 mostra metadades → POST`). El codi executa **dos processos independents**: el worker programat i la consulta sota petició d'operador. | Separar disparadors o usar dues particions amb un enllaç de persistència. No implicar descàrrega automàtica després de cada generació. |
| UML-36-02 | Diagrama de seqüència §3 | `UI -> DB` representa un accés directe d'INTRANET a la BD SIF. El consumidor real utilitza repositori/API de consulta UC-007 i proxy; **no atribuir connexió DB directa** a un navegador. | Afegir participant `UC-007 read API` entre INTRANET i el repositori SIF. |
| UML-36-03 | Estat `document_job` §4 | `PENDING/RETRY → PROCESSING`, `PROCESSING → COMPLETED/RETRY/ERROR` correspon a `DocumentJobRepository`. Però recuperar un `PROCESSING` vell pot transitar a `RETRY` o `ERROR` per `recoverStaleProcessing()`. | Representar explícitament `PROCESSING --lease caducat--> RETRY|ERROR` i distingir la reconciliació excepcional de bytes publicats de l'èxit normal. |
| UML-36-04 | Estats documentals §4 | `READY → ARCHIVED` es representa com a possible transició externa, però no s'ha identificat en el worker auditat el responsable d'aquesta mutació. | Marcar transició **no acreditada / propietari per localitzar**, o eliminar-la de l'estat implementat i mantenir `ARCHIVED` només com a estat llegible existent. |
| UML-36-05 | Diagrama ER §6 | És una representació resumida: no inclou `STORAGE_REF` de `factura_documents`, utilitzat a `DocumentAccessRepository` i `InvoiceDocumentAccessService`. | Afegir `STORAGE_REF` al diagrama i referenciar la migració additiva 2026-09-16. |

**No tots els punts són defects del codi.** UML-36-01, 02 i 05 són diferències entre dibuix i arquitectura/DDL. UML-36-03 és precisió del cicle de recuperació. UML-36-04 és una transició de propietari no demostrat.

## 2. Evidència de codi i rutes exactes

| Fet contrastat | Font a main (ruta) | Aspecte que documenta |
| --- | --- | --- |
| `claimNext()` reclama `PENDING|RETRY` amb `FOR UPDATE SKIP LOCKED`, incrementa intents | `sif/src/Repository/DocumentJobRepository.php` | Concurrència, estats |
| `fail()` retorna `RETRY` o `ERROR`, no `PENDING` | `sif/src/Repository/DocumentJobRepository.php` | Recuperació i backoff |
| `recoverStaleProcessing()` passa `PROCESSING` antic a `RETRY` o `ERROR` | mateix repositori | Lease i intents exhaurits |
| Worker és CLI-only, comprova root privat abans de SQL i filtra `PDF` | `sif/scripts/run-document-worker.php` | Execució i desplegament |
| `InvoiceBeforePaymentDocumentQueueService` encola `PDF` via `ensurePending()` | `sif/src/Service/InvoiceBeforePaymentDocumentQueueService.php` | Un productor de documents, no necessàriament tots |
| SIF frontend autoritza només PDF `READY|ARCHIVED` amb scope FULL | `sif/src/Service/InvoiceDocumentAccessService.php` i `ResolvedDocumentAuthorizationPolicy.php` | Accés |
| PDF a lliurar exigeix `%PDF-`, `%%EOF` terminal, hash i auditoria durable | `sif/src/Service/InvoiceDocumentAccessService.php` | Integritat |
| El QR builder retorna `verifactu_legend = VERI*FACTU` fix | `sif/src/Service/AeatInvoiceQrUrlBuilder.php` | **Risc condicionat de modalitat**: revisar upstream |
| Migració inicial només inclou `PATH_FITXER`, hash i estat | `sif/database/migrations/2026_06_02_000001_create_sif_core.sql` | DDL base |
| `STORAGE_REF` s'afegeix posteriorment | `sif/database/migrations/2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql` | Dependència imprescindible per accés |

## 3. Dos processos, sense enllaç falsament síncron

```mermaid
flowchart TB
  subgraph Prod["A. Productor asíncron — emissió/worker"]
    A["Factura SIF i snapshot congelat"] --> B["Enqueue PDF idempotent"]
    B --> C["Worker CLI: claim PENDING/RETRY"]
    C --> D{"Bytes ja publicats?"}
    D -- Sí --> E["Recupera els mateixos bytes verificats"]
    D -- No --> F["Render PDF/QR i publica immutable"]
    E --> G["Commit document READY + job COMPLETED"]
    F --> G
    C -. error .-> H["RETRY o ERROR + incidència"]
  end
  subgraph Cons["B. Consum sota petició — UC-007/080/036"]
    I["INTRANET: consulta via UC-007"] --> J{"PDF READY/ARCHIVED i ID vàlid?"}
    J -- No --> K["No disponible"]
    J -- Sí --> L["POST proxy INTRANET → PAY HMAC"]
    L --> M{"FULL i integritat?"}
    M -- No --> N["Error sense bytes; auditoria si escau"]
    M -- Sí --> O["Audit durable; PDF original sense cache"]
  end
  G -. "Actualitza metadades persistides; no dispara la descàrrega" .-> I
```

Aquest diagrama està proposat com a **correcció documental** de l'activitat combinada del dossier 10. No representa l'execució real del navegador ni el scheduler del servidor.

## 4. Gate de tancament d'aquesta revisió

- Confirmar que el diagrama del dossier 10 es repara o s'enllaça aquest annex com a representació més precisa.
- Verificar que els diagrames d'estats no atribueixen al worker l'arxivament no verificat.
- Afegir `STORAGE_REF` i el DDL additiu a la traçabilitat ER.
- Comprovar la modalitat de TOTS els productors de `document_job` abans de concloure res respecte de la llegenda QR fixa; `InvoicePdfJobRecoveryService` exclou una classe de candidats, però això no prova tots els camins.
- Si una altra PR modifica el mateix dossier, comparar els SHA i revisar manualment en lloc de substituir-ne la versió.

**Veredicte:** revisió de contingut preparada; fins que els punts UML-36-01..05 estiguin resolts o expressament identificats com a límits vigents, no qualificar el paquet de `documentació completa i coherent`. Això **no** desqualifica el codi integrat ni les proves locals ja registrades.
