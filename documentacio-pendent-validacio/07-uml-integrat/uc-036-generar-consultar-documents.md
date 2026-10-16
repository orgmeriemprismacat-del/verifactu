# UC-36 · Generar i consultar PDF, QR o XML — fitxa i UML

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-036.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-036/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-036/README.md).

El worker reclama job i carrega snapshot congelat; recupera bytes publicats o invoca renderer i verifica extensió/contingut/storage; la consulta de metadades i la descàrrega autoritzada són passos diferents de generar.

**Frontera funcional:** Hi ha 2 superfícies HTTP relacionades al tall local, amb 1 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-036 classes · contrast parcial](../../documentacio/04-casos-us/UC-036/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-036/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-036/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-036 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-036/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-036/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-036/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-036 activitats · contrast parcial](../../documentacio/04-casos-us/UC-036/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-036/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-036/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

El worker reclama job i carrega snapshot congelat; recupera bytes publicats o invoca renderer i verifica extensió/contingut/storage; la consulta de metadades i la descàrrega autoritzada són passos diferents de generar.

**Correspondència amb la fitxa:** `UC36-FLOW-001`, `UC36-COMP-001`, `UC36-FISC-001`, `UC36-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-036.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-036.** La negació antiga de worker i endpoint documental és desfasada. Hi ha processador, storage privat i servei de descàrrega; generar, custodiar i autoritzar els bytes continuen essent responsabilitats diferents.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-036/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Frontera:** generar o obtenir l'estat/metadades d'un artefacte de factura i registrar-ne versió/hash. **La consulta de factura és UC-07 i l'autorització/servei dels bytes és UC-80**; UC-36 no és emetre la factura (UC-01) ni enviar el registre XML a AEAT (UC-09). Els documents es basen en un **snapshot fiscal congelat** i no es regeneren silenciosament a partir de dades vives del llegat.

**Estat del repositori revisat:** `DocumentRepository::registerDocument()` implementa **únicament la inserció de metadades i hash SHA-256 de contingut**. La migració de BD defineix `factura_documents`, `document_job` i `fiscal_document_access`. **No s'ha acreditat** una classe PHP completa de generació PDF/QR/XML, un worker `document_job` ni un endpoint de lliurament/autorització que escrigui `fiscal_document_access`. La disponibilitat de `XmlCodec` per als registres AEAT **no prova la generació del XML documental descarregable d'una factura**.

## 1. Fitxa funcional específica

| Element | Contracte verificat o objectiu |
| --- | --- |
| Actors | Procés SIF després d'una emissió/rectificativa; operador de facturació si autoritzat; alumne, empresa/responsable i auditor només per consulta sota UC-07. |
| Disparador | Factura immutable amb UUID existent; document pendent o sol·licitud de consulta d'un document que ja s'ha generat. |
| Tipus admesos pel repositori | `PDF`, `XML`, `QR`. `registerDocument(db,uuidFactura,type,path,contents)` converteix tipus a majúscules, rebutja altres tipus i limita el path a 255 caràcters. |
| Dades i verificació | `factura_documents`: `UUID_FACTURA`, `TIPUS`, `PATH_FITXER`, `HASH_FITXER`, `ESTAT=CREATED`, `CREATED_AT`; `HASH_FITXER=sha256(contents)`. **El repositori no desa els bytes en storage ni comprova que el path existeixi.** |
| Job documental dissenyat a BD | `document_job` amb UUID, `DOCUMENT_TYPE`, `IDEMPOTENCY_KEY`, `GENERATOR_VERSION`, `STATUS`, intents (màxim 5 per defecte), lock, `NEXT_ATTEMPT_AT`, FK opcional a `factura_documents`, `STORAGE_KEY`, hash i correlació. **L'esquema no implica que hi hagi worker PHP.** |
| Accés auditat dissenyat | `fiscal_document_access` preveu `ACTION`, `RESULT`, actor/rol/canal, fingerprint de token, request/correlation ID i data. La persistència executable d'aquest event **no està verificada**. |
| Efecte econòmic i fiscal | Crear o servir PDF/QR/XML **no crea factura nova, registre AEAT nou, CHARGE, REFUND ni saldo**. Fallar la generació posterior **no desfà la factura ja emesa**. |

### 1.1. Flux principal objectiu i punt implementat

1. UC-01/05 confirma la factura i congela línies, receptor, totals, data, sèrie/número i identificadors fiscals. El generador documental ha de treballar sobre aquesta versió, i no sobre informació viva del llegat.
2. L'orquestrador **proposat** enregistra un `document_job` per `UUID_FACTURA + DOCUMENT_TYPE + GENERATOR_VERSION`, amb clau idempotent que impedeixi emetre dues versions indistingibles pel mateix document. La migració admet aquests camps però no existeix writer/worker acreditat.
3. El generador **pendent** composa PDF amb representació/QR adequats a l'estat fiscal que pertoqui i, si es demana XML, el seu format documental. Abans de declarar una funció conforme a normativa, cal contrastar plantilla, QR, llegenda, estat AEAT i regles vigents amb especificacions oficials; aquest document no les valida.
4. S'escriuen els bytes en un storage privat i es comprova el seu hash. `DocumentRepository::registerDocument()` **sí que existeix** i inserta a `factura_documents` tipus, path, hash SHA-256 i estat `CREATED`, **però la seva crida no escriu el fitxer físic**.
5. El job objectiu s'enllaça amb `FACTURA_DOCUMENT_ID` i l'estat final; una fallada conserva `LAST_ERROR` i es reintenta segons política sense modificar factura fiscal.
6. UC-07 pot mostrar l'estat i les metadades autoritzades del document. Quan l'actor demana bytes, **UC-80** revalida receptor/identitat/rol/abast, verifica disponibilitat/integritat amb UC-55/78, registra `VIEW`/`DOWNLOAD`/`DENIED` i serveix des de storage privat. **L'endpoint/writer final encara no està acreditat.**

### 1.2. Escenaris alternatius i invariants

| Cas | Regla |
| --- | --- |
| Document no generat i factura emesa | La factura conserva UUID/NUM_VISIBLE/registre fiscal; el document queda pendent, es registra incidència UC-08/55 si cal, no es torna a emetre la factura. |
| Fallada d'escriptura de bytes però registre metadades creat | No considerar `ESTAT=CREATED` prova suficient de custòdia; comprovar existència/hash del fitxer, reparar amb job correlacionat. |
| Reintent amb mateixa clau idempotent | Reutilitzar el mateix resultat si els bytes i versió coincideixen; una sortida distinta s'investiga, no sobreescriure artefacte anterior sense traça. |
| Rectificativa | Té UUID, sèrie/número i document **propis**; la factura original conserva els seus artefactes. |
| Consulta de factura de grup | UC-07 impedeix servir a un participant un PDF complet amb dades d'altres participants sense permís explícit. |
| QR abans/ després de la resposta AEAT | Distingir l'estat del registre i la versió generada. No inferir que `SENT` significa `ACCEPTED`; els requisits exactes de QR/indicació fiscal requereixen validació oficial i del generador. |
| XML del registre vs XML del document | `XmlCodec` és la serialització de registres AEAT; no denominar-la generador universal de «XML de factura» sense un contracte verificat. |

**Proves localitzades, no executades ara:** `DocumentsAndIncidentsTest::testRegisterDocumentStoresImmutableHashOnly` valida tipus PDF, inserció de metadades i hash; no verifica generació PDF, permisos, storage segur ni cua `document_job`.

### 1.3. PDF històric regenerat i disponibilitat de la factura prèvia — contrast amb el xat original

**D-ABANS — document real del circuit antic:** el xat original confirma que la previsualització/descarrega de `alumnes/factura/` i de «Generar factura abans de pagar» poden reconstruir el PDF llegint dades **actuals** de BD. Si una persona canvia raó social, CIF o concepte d'una factura històrica, el PDF antic pot sortir diferent en una nova descàrrega. El procediment llegat recorre `.prev-factura` → `mostraModalPrevFactura_Factures.php` i `.download-factura` → `descarregaFactura.php`, que crida `generaFactura($id,true)` amb Dompdf; aquestes rutes no acrediten custòdia immutable de l'artefacte fiscal. L'adaptació SIF ha de consultar un PDF custodiat per `UUID_FACTURA` i hash, no tornar a executar el generador sobre dades llegades vives.

**D-FITXER — custòdia i eliminació:** la pantalla antiga de factura prèvia utilitza una previsualització i descarrega i el xat/documentació identifica una ruta de neteja de fitxers temporals amb nom de fitxer rebut per GET. La ruta nova no ha de permetre que un identificador/path proporcionat pel navegador determini directament quin document fiscal s'esborra; l'artefacte fiscal ha d'estar en emmagatzematge privat, amb lectura per identificador intern i control de permisos del servidor. Els fitxers **temporals de previsualització del llegat** no són la prova de custòdia del document SIF.

**D-IMMEDIAT — negoci vs cua tècnica:** la usuària vol que la factura **emesa abans de cobrar** disposi de PDF per remetre-la a l'empresa/responsable. També va acceptar el disseny amb `document_job` en cua després de confirmar `issueInvoice()`. Per tant, cal mostrar el número/UUID real **immediatament després del commit fiscal** i l'estat del PDF/QR com `READY` o `PENDING`; el correu amb accés a document s'ha d'enviar **quan el fitxer està realment disponible**, no prometre que existeix al mateix instant que s'ha encuat la generació. Prioritzar el job del document de factura prèvia segons requisit operatiu, sense fer una segona emissió si la generació del PDF es retarda o falla. `DocumentRepository::registerDocument()` desa metadades/hash, no escriu els bytes ni implementa aquest worker.

**D-ORIGINAL I R — documents diferents:** si es canvia nom/CIF, curs o import amb una rectificativa, la factura original conserva **el seu PDF original** i la rectificativa ha de tenir PDF/número/hash propis. La pantalla «Consulta - Edita - Anul·la factura» ha de mostrar ambdós i les relacions, no reconstruir el PDF de la factura A amb dades de la R. El xat expressa preferència per enllaços segurs de consulta en correus, però no fixa de forma definitiva adjunt vs enllaç per a totes les plantilles: no documentar una regla universal no decidida.

### 1.4. Proves de custòdia i consulta derivades del xat (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| DOC-01 | Canvi de raó/CIF en origen llegat després d'emetre factura SIF | PDF/hashes i camps de la factura original no canvien; correcció en document nou si pertoca. |
| DOC-02 | Factura real abans del cobrament i document_job pendent | Factura visible com emesa, document pendent; sense correu que prometi PDF inexistent. |
| DOC-03 | Worker documental falla i es reintenta | Recuperar document per UUID/versió sense duplicar factura ni sobreescriure un altre artefacte. |
| DOC-04 | Client aporta filename/path en endpoint de descàrrega o neteja | Cap lectura/esborrat de fitxers arbitraris; identificador i autorització al servidor. |
| DOC-05 | Rectificativa de receptor sobre factura amb PDF original | Dos documents amb UUID, número i hash propis; l'original roman consultable segons permís. |
| DOC-06 | Alumne demana PDF de factura d'empresa/grup | Denegar document complet sense autorització del receptor, tot i ser participant del grup. |
| DOC-07 | Document marcat CREATED però fitxer físic absent o hash divergent | Incidència/reconciliació, no donar descàrrega per garantida per les metadades soles. |
## 2. Diagrama UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Worker documental" as W
actor "Operador autoritzat" as O
actor "Receptor autoritzat" as R
rectangle "SIF · documents fiscals" {
 usecase "UC-36\nGenerar o consultar document" as Main
 usecase "Generar document des de\nsnapshot fiscal congelat" as Gen
 usecase "Registrar metadades i hash" as Hash
 usecase "UC-07\nAutoritzar consulta/descàrrega" as View
 usecase "UC-08\nRegistrar incidència de generació" as Incident
}
W --> Gen
O --> Main
R --> View
Gen ..> Hash : <<include>>
Main ..> Gen : <<extend>> (document absent)
Main ..> View : <<include>> (consulta)
O --> Incident
note bottom of Hash
 Només DocumentRepository::registerDocument
 acreditat en el codi consultat.
end note
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Worker documental"]
  actor_1["Operador autoritzat"]
  actor_2["Receptor autoritzat"]
  subgraph SIF_BOX["SIF · documents fiscals"]
    uc_0(["UC-36<br/>Generar o consultar document"])
    uc_1(["Generar document des de<br/>snapshot fiscal congelat"])
    uc_2(["Registrar metadades i hash"])
    uc_3(["UC-07<br/>Autoritzar consulta/descàrrega"])
    uc_4(["UC-08<br/>Registrar incidència de generació"])
  end
  actor_0 --> uc_1
  actor_1 --> uc_0
  actor_2 --> uc_3
  uc_1 -.->|include| uc_2
  uc_0 -.->|extend| uc_1
  uc_0 -.->|include| uc_3
  actor_1 --> uc_4
```

## 3. Subdiagrama de classes: codi existent / proposta separada

```mermaid
classDiagram
direction LR
class DocumentRepository {
 <<PHP existent>>
 +registerDocument(db,uuidFactura,type,path,contents) array
}
class DocumentJobRepository {
 <<DISSENY: no acreditada>>
 +enqueue(db,uuidFactura,type,version,key) array
 +claimNext(db,workerId) array
 +complete(db,job,documentId,hash) void
}
class FiscalDocumentGenerator {
 <<DISSENY: no acreditada>>
 +generate(snapshot,documentType) bytes
}
class DocumentWorker {
 <<DISSENY: no acreditada>>
 +runOne(db,now) result
}
class FiscalDocumentAccessRepository {
 <<DISSENY: no acreditada>>
 +append(db,access) string
}
class InvoiceDocumentAccessService {
 <<DISSENY UC-080: no acreditada>>
 +download(actor,documentId,tokenOrSession) stream
}
DocumentWorker --> DocumentJobRepository : claim/resultat
DocumentWorker --> FiscalDocumentGenerator : bytes del snapshot
DocumentWorker --> DocumentRepository : registrar hash
InvoiceDocumentAccessService --> FiscalDocumentAccessRepository : traça de consulta
```

**No s'afirma una classe «DocumentWorker» implementada per l'existència de `document_job` a SQL.** El mètode PHP verificat de `DocumentRepository` és `registerDocument`.

## 4. Seqüència A: generar artefacte (DISSENY/PARCIAL)

```mermaid
sequenceDiagram
autonumber
participant I as InvoiceService [factura emesa]
participant Q as DocumentJobRepository [DISSENY]
participant W as DocumentWorker [DISSENY]
participant G as FiscalDocumentGenerator [DISSENY]
participant Store as Storage privat [pendent]
participant R as DocumentRepository [EXISTENT]
participant DB as BD SIF
I->>Q: enqueue(UUID_FACTURA,tipus,versió,idempotència)
Q->>DB: INSERT document_job PENDING
W->>Q: claimNext()
Q-->>W: Snapshot fiscal congelat i job
W->>G: generate(snapshot,PDF/QR/XML)
alt Generació correcta
 G-->>W: bytes document
 W->>Store: Desar bytes en ruta privada
 Store-->>W: storageKey i comprovació de hash
 W->>R: registerDocument(db,UUID_FACTURA,type,path,bytes)
 R->>DB: INSERT factura_documents CREATED, HASH_FITXER
 R-->>W: hash
 W->>Q: complete(job,documentId,hash)
else Falla generació o custòdia
 G--xW: Error
 W->>Q: retry/incident segons política pendent
end
Note over W,DB: Cua/generador/storage i complete són flux OBJECTIU, no mètodes PHP acreditats
```

## 5. Seqüència B: delegació de consulta i descàrrega (DISSENY)

UC-36 no replica la política d'accés. La consulta de la factura/document disponible es presenta a UC-07 i el lliurament dels bytes es delega a UC-80.

~~~mermaid
sequenceDiagram
autonumber
actor A as Actor
participant U7 as UC-07 consulta [DISSENY]
participant U36 as UC-36 document [DISSENY/PARCIAL]
participant U80 as UC-80 accés [DISSENY]
participant U55 as UC-55/78 disponibilitat [DISSENY]
A->>U7: Obrir factura i documents
U7->>U36: Consultar metadata/estat del document
U36-->>U7: READY/PENDING/ERROR + documentId si existeix
alt Actor demana bytes
  U7->>U80: download(actor,documentId,token/sessió)
  U80->>U55: verificar storage/hash/origen
  U55-->>U80: disponible/incident
  U80-->>A: stream autoritzat o denegació auditada
end
Note over U36,U80: UC-36 no serveix paths ni substitueix la revalidació de UC-80.
~~~

## 6. Traçabilitat

[UC-36 original](../06-fitxes-funcionals/uc-036.md) · [UC-07 consulta](uc-007-consultar-factura-estat-document.md) · [UC-55 original](../06-fitxes-funcionals/uc-055.md) · [DocumentRepository](../../sif/src/Repository/DocumentRepository.php) · [Migració documents/jobs/accessos](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql) · [Migració taules SIF](../../sif/database/migrations/2026_06_02_000001_create_sif_core.sql) · [Test documental](../../sif/tests/Integration/DocumentsAndIncidentsTest.php).


</details>
