# UC-007 · Diagrames de seqüència ACTUAL / FINAL

## S1. Cerca a `/alumnes/factura/` — ACTUAL revalidat

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant UI as alumnes-factura.js
participant B as sifFactures.php
participant C as SifInternalApiClient
participant API as /api/factures/query.php
participant A as InternalApiAuthenticator
participant G as InvoiceQueryGateway
participant Q as InvoiceQueryService
participant R as InvoiceReadRepository
O->>UI: criteris
UI->>B: POST action=search
B->>B: sessió + rol vigent + same-origin
B->>C: searchInvoices(actor,roles,criteria)
C->>API: POST signat HMAC
API->>A: validar timestamp/request/body/actor/roles
A-->>API: actor autenticat
API->>G: search(actor,criteria)
G->>G: resolve role → FULL/MINIMAL
G->>Q: search()
Q->>R: SELECT exactes
R-->>Q: candidates
Q-->>G: projeccions autoritzades
G-->>API: results
API-->>C: JSON no-store
C-->>B: JSON
B-->>UI: resultats
alt zero resultats o FEATURE_DISABLED explícit
 UI->>UI: fallback llegat
end
```

## S2. Detall factura SIF

```mermaid
sequenceDiagram
autonumber
actor O
participant UI
participant B as sifFactures.php
participant API as query.php
participant Q as InvoiceQueryService
participant P as VisibilityPolicy
participant R as InvoiceReadRepository
O->>UI: Informació(UUID)
UI->>B: POST view UUID
B->>API: POST HMAC
API->>Q: view(actor,UUID)
Q->>R: factura + relacions
Q->>P: canView/project
P-->>Q: FULL/MINIMAL o deny
Q->>R: línies/pagaments/rectificacions/fiscal/doc metadata
Q-->>UI: read model
Note over Q,R: cap UPDATE/INSERT fiscal o econòmic
```

## S3. AL-16 — camp factura de fitxa alumne

```mermaid
sequenceDiagram
autonumber
actor O
participant ST as alumnes-mostrar-alumne.js
participant B as sifFactures.php
participant INV as /alumnes/factura/
O->>ST: clic #factura-insc
ST->>B: POST view_by_enrollment(id_insc)
alt una factura SIF
 B-->>ST: VIEW + UUID
 ST->>INV: #/uuid/UUID
 INV->>INV: search UUID i mostrar detall
else múltiples
 B-->>ST: MULTIPLE
 ST->>ST: selector/modal
else NO_SIF o flag
 B-->>ST: NO_SIF/FEATURE_DISABLED
 ST->>INV: #/factRel/legacy
end
```

## S4. AL-17 — modal des d'inscripció

```mermaid
sequenceDiagram
autonumber
actor O
participant ST as alumnes-mostrar-alumne.js
participant B as sifFactures.php
participant UI as modalConsultaFactura
O->>ST: clic .cns-factura
ST->>B: POST view_by_enrollment
alt VIEW
 B-->>ST: factura SIF
 ST->>UI: render read-only
else MULTIPLE
 B-->>ST: candidates
 ST->>UI: selector
else NO_SIF/flag
 ST->>ST: mostrarModalConsultaFacturaLlegat
end
```

## S5. UC-080 — document

```mermaid
sequenceDiagram
autonumber
actor O
participant UI
participant IB as sifDocument.php
participant IC as SifInternalDocumentClient
participant API as documents/download.php
participant D as InvoiceDocumentAccessService
participant P as DocumentAuthorizationPolicy
participant FS as PrivateDocumentStore
participant AU as fiscal_document_access
O->>UI: Descarregar documentId
UI->>IB: POST JSON + same-origin
IB->>IC: download(actor,roles,documentId)
IC->>API: POST HMAC
API->>D: download(actor,id)
D->>P: canDownload()
alt denied
 D->>AU: DENIED
 D-->>UI: 403
else allowed
 D->>FS: readVerified(path,hash)
 alt íntegre
  FS-->>D: bytes
  D->>AU: ALLOWED
  D-->>UI: bytes + headers no-store
 else absent/hash/path
  D->>AU: FAILED
  D-->>UI: 403/409/503
 end
end
```

## S6. F02–F04 · Fallback llegat de cerca, selector i llistat — ACTUAL

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant UI as alumnes-factura.js
participant S as consultaUsuarisFacturaRelacionada.php
participant I as Intranet::buscarUsuaris_Factures
participant T as mostrarTaulaUsuaris2.php
participant L as mostrarTotesFacturesUsuari_Factures.php
O->>UI: criteris sense resultat SIF
UI->>S: POST DNI/email/factRel/factNum
S->>S: sessió + ROLS_VISUALITZAR + same-origin
S->>I: criteris acotats
I-->>S: #DNI|CIF...
S-->>UI: candidats
alt un candidat
 UI->>L: POST DNI/CIF + títol
 L->>L: sessió + same-origin
 L-->>UI: factures escapades/ordenades
else múltiples
 UI->>T: POST llista candidats
 T->>T: max 2000 + sessió + same-origin
 T-->>UI: selector escapat
 O->>UI: seleccionar
 UI->>L: POST candidat
 L-->>UI: llistat
end
```

### FINAL F02–F04

```mermaid
sequenceDiagram
actor O
participant UI
participant API as InvoiceQueryPort
participant P as InvoiceVisibilityPolicy
participant R as InvoiceReadRepository
O->>UI: criteris
UI->>API: search(criteria)
API->>R: query fiscal única
R-->>API: candidates
API->>P: project per actor
P-->>API: resultats autoritzats
API-->>UI: factures
Note over UI,R: sense transportar DNI list ni consultar factures llegades
```

## S7. F05 · Detall i edició llegada transitòria — ACTUAL

```mermaid
sequenceDiagram
autonumber
actor O
participant UI as alumnes-factura.js
participant D as mostraModalConsultaInformacio_Factures.php
participant G as SifLegacyInvoiceMutationGuard
participant I as Intranet.php
participant W as guardarDadesFactura_Factures.php
O->>UI: Informació legacy ID
UI->>D: GET id
D->>D: sessió + ROLS_VISUALITZAR
D->>G: verificar que no és factura SIF
G-->>D: allowed
D->>I: modalConsultaInformacio_Factures
I-->>UI: HTML amb valors escapats
alt operador edita
 O->>UI: guardar
 UI->>W: POST camps
 W->>W: same-origin + ROLS_EDITAR
 W->>G: assertLegacyMutationAllowed
 W->>W: reobtenir FACTURA_RELACIONADA de BD
 W->>I: UPDATE camps llegats
 I-->>UI: OK
end
```

### FINAL F05

```mermaid
sequenceDiagram
actor O
participant Q as InvoiceQueryService
participant C as Correction/Rectification UC
O->>Q: consultar UUID
Q-->>O: detall immutable
alt cal corregir informació fiscal
 O->>C: iniciar cas de correcció
 C-->>O: nova evidència/rectificació
end
```

## S8. F06–F07 · Preview i descàrrega llegada — ACTUAL

```mermaid
sequenceDiagram
autonumber
actor O
participant UI as alumnes-factura.js
participant P as mostraModalPrevFactura_Factures.php
participant G as SifLegacyInvoiceMutationGuard
participant I as Intranet::generaFactura
participant D as descarregaFactura.php
O->>UI: preview legacy
UI->>P: GET legacy invoice id
P->>G: bloquejar si ja és SIF
P->>I: generaFactura(factRel,false)
I->>I: escapar num/receptor/conceptes/import
I-->>UI: HTML preview
O->>UI: descarregar
UI->>D: POST factRel
D->>D: sessió + same-origin + ROLS_VISUALITZAR
D->>G: bloquejar si ja és SIF
D->>I: generaFactura(factRel,true,false)
I->>I: render PDF temporal
Note over I: no UPDATE de generada
I-->>D: filename segur
D-->>UI: nom temporal
UI->>UI: iniciar descàrrega
```

### FINAL F06–F07

```mermaid
sequenceDiagram
actor O
participant UI
participant D as UC-080 DocumentAccessPort
participant P as DocumentAuthorizationPolicy
participant S as PrivateDocumentStore
participant A as AccessAuditRepository
O->>UI: preview/download
UI->>D: document_id
D->>P: authorize
P-->>D: FULL/deny
D->>S: readVerified
S-->>D: bytes
D->>A: ALLOWED/DENIED/FAILED
D-->>UI: bytes immutables
```

## S9. AL-18 · Descàrrega des de fitxa alumne

```mermaid
sequenceDiagram
autonumber
actor O
participant ST as alumnes-mostrar-alumne.js
participant B as sifFactures.php
participant DOC as sifDocument.php
participant LEG as fallback llegat
O->>ST: obrir factura d'inscripció
ST->>B: view_by_enrollment
alt SIF
 B-->>ST: VIEW/MULTIPLE
 ST->>DOC: POST document_id
 DOC-->>ST: bytes UC-080
else NO_SIF
 B-->>ST: NO_SIF
 ST->>LEG: modal llegat
 O->>LEG: descarregar
 LEG->>LEG: F07 read-only
end
```

### FINAL AL-18

AL-18 reutilitza exclusivament S4 + S5: inscripció → UUID autoritzat → document_id → UC-080.

## S10. FINAL GLOBAL

El FINAL conserva la frontera de consulta SIF i UC-080, elimina S6/S7/S8 llegats, i manté factura i document en serveis separats. Qualsevol correcció fiscal surt d'UC-007 cap al cas d'ús de rectificació corresponent.


## S10. Rectificativa resolta des de la inscripció original — ACTUAL 2026-10-08

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant UI as alumnes-factura.js / fitxa alumne
participant B as sifFactures.php
participant API as InvoiceQueryGateway
participant Q as InvoiceQueryService
participant R as InvoiceReadRepository
participant P as ResolvedInvoiceVisibilityPolicy

O->>UI: consulta per inscripció / UUID rectificativa
UI->>B: POST search/view
B->>API: actor autenticat + criteris
API->>Q: search/view
Q->>R: findRelations(UUID)
R-->>Q: relacions directes
Q->>R: findResolvedRelations(UUID)
R->>R: rectificativa -> factura_rectificacio -> ancestres fins original arrel
R->>R: deduplicar UUID visitats / tallar cicles
R->>R: fact_rels dels ancestres excepte RECTIFIES
R-->>Q: DIRECT + RECTIFIED_ORIGIN
Q->>P: project(actor, view)
P-->>Q: FULL/MINIMAL o deny
Q-->>UI: invoice + resolved_relations + rectifications
O->>UI: obrir Original ↔ rectificativa
UI->>B: POST view(UUID relacionat)
Note over UI,P: el UUID relacionat torna a passar per autorització; la relació no és credencial
```

### FINAL S10

```mermaid
sequenceDiagram
actor A as Actor autoritzat
participant P as InvoiceQueryPort
participant R as InvoiceReadRepository
participant V as InvoiceVisibilityPolicy
A->>P: view/search
P->>R: factura + relacions directes/resoltes
R-->>P: família fiscal i origen funcional
P->>V: autoritzar/projecció per recurs
V-->>P: projecció permesa
P-->>A: read model immutable
```

## S11. Convivència UC-042 sense interceptar UC-007 — ACTUAL 2026-10-08

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant ST as alumnes-mostrar-alumne.js
participant ECO as alumnes-mostrar-alumne-economica-sif.js
participant Q as sifFactures.php
participant E as sifSituacioEconomica.php

O->>ST: clic .cns-factura
ST->>Q: view_by_enrollment
Q-->>ST: VIEW / MULTIPLE / NO_SIF
Note over ECO: UC-042 no registra routeInvoiceConsultationToSif ni captura .cns-factura
O->>ECO: consulta panell econòmic
ECO->>E: lectura econòmica SIF
E-->>ECO: factures/pagaments/documents
```

**Invariant:** la UI econòmica UC-042 pot mostrar dades de factures i iniciar descàrrega documental autoritzada, però AL-16/17/18 continuen governats pel JS canònic UC-007.

## S12. Correcció fiscal adjacent — UC-007 → UC-074 → UC-005

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant UI as alumnes-factura.js
participant Q as InvoiceQueryService
participant D as decisió UC-074
participant R as endpoint/servei UC-005

O->>UI: consultar factura
UI->>Q: view(UUID)
Q-->>UI: read model + metadata de decisió elegible
alt només consulta
 UI-->>O: informació immutable
else operador inicia correcció explícita
 UI->>R: preview amb CSRF + UUID + decisió UC-074
 R->>D: validar classificació/fingerprint
 D-->>R: elegible / deny
 R-->>UI: preview
 O->>UI: confirmar
 UI->>R: confirm amb expected_fingerprint
end
Note over Q,R: UC-007 no fa UPDATE directe; la mutació pertany a UC-005/074
```

## 13. Estat de reconciliació 2026-10-08

- Les seqüències S1–S9 continuen sent vàlides per la frontera principal.
- S10 incorpora el read model de relacions resoltes existent a la branca del **PR #219**; el tancament recursiu d'ancestres encara és pendent de merge a `main`.
- S11 documenta la convivència posterior amb UC-042 i fixa que no intercepta el clic de factura.
- S12 explicita que una rectificació iniciada des de la pantalla és una transició a UC-074/005, no una mutació pròpia del UC-007.
- Pendent per certificar: execució E2E/preproducció i CI del head concret d'entrega.


### S13. Rectificativa de rectificativa — ACTUAL PR #219

```mermaid
sequenceDiagram
autonumber
actor O as Operador
participant Q as InvoiceQueryService
participant R as InvoiceReadRepository
participant FR as factura_rectificacio
participant REL as fact_rels

O->>Q: view(R2)
Q->>R: findResolvedRelations(R2)
R->>FR: buscar original de R2
FR-->>R: R1
R->>FR: buscar original de R1
FR-->>R: A
R->>FR: buscar original de A
FR-->>R: cap
Note over R: known={R2,R1,A}; qualsevol cicle queda tallat
R->>REL: relacions de R1,A excepte RECTIFIES
REL-->>R: relacions funcionals heretables
R-->>Q: DIRECT(R2) + RECTIFIED_ORIGIN(R1/A)
Q-->>O: read model autoritzat
```

**Invariant:** una R2 continua vinculada funcionalment a la inscripció/pagador de l'original arrel sense duplicar `fact_rels`; els enllaços `RECTIFIES` no concedeixen visibilitat de participant.
