# UC-005 · Activitats per pàgina/apartat ACTUAL / FINAL

**Revalidació:** 2026-10-08  
**Tall:** `audit/uc-005-gaps-2026-10-08` sobre `main` 2026-10-07.

## P01 — Cerca i consulta de factura

### ACTUAL / FINAL executable

```mermaid
flowchart TD
A[Obrir /alumnes/factura/] --> B[Cercar factura]
B --> C[POST consulta SIF]
C --> D[InvoiceQueryService]
D --> E[Factura + línies + pagaments + relacions + família fiscal + documents]
E --> F{Decisió UC-074 executable?}
F -- no --> G[Mostrar només lectura / pendent classificació]
F -- sí --> H[Mostrar panell UC-005 read-only]
```

**Codi canònic:** `alumnes-factura.php` + `js/alumnes-factura.js`.  
`js/alumnes-factura-sif.js` ja no forma part del runtime vigent.

## P02 — Classificació fiscal abans d'UC-005

### FINAL parcialment implementat

```mermaid
flowchart TD
A[Fets de negoci i factura immutable] --> B[Panell UC-074 separat / actor fiscal]
B --> C[Productor UC-074 signat]
C --> D{Decisió fiscal aprovada}
D -- RECTIFICATION --> E[Persistir R1-R5 + S/I + correction/source fingerprints]
D -- SUBSANATION --> F[Derivar UC subsanació - classificador general pendent]
D -- CANCELLATION --> G[Derivar UC anul·lació - classificador general pendent]
D -- NONE --> H[Cap mutació fiscal - classificador general pendent]
E --> I[UC-005 pot consumir event UUID]
```

**Estat:** 🟢 productor RECTIFICATION d’aprovació humana implementat; 🟠 classificador genèric multi-via pendent.  
**Regla:** el navegador no crea ni modifica aquesta classificació.

## P03 — Preview UC-005

```mermaid
flowchart TD
A[Operador prem Previsualitzar] --> B[POST proxy intranet]
B --> C[Sessió + permís + same-origin + CSRF]
C --> D[Client intern HMAC]
D --> E[InternalApiAuthenticator + replay guard]
E --> F[Resolver event UC-074 persistent]
F --> V{Policy + entorn + source fingerprint + estat AEAT vigents?}
V -- no --> X[Bloqueig + reclassificació/subsanació/reconciliació]
V -- sí --> T{Tipus compatible amb original?}
T -- no --> X2[Bloqueig: només F1→R1-R4 acreditat; F2/R5 pendent cobertura; F3 fora abast; origen R bloquejat]
T -- sí --> G[Guard RECTIFICATION + R1-R5 + mode]
G --> H[Builder rectificatiu fail-closed]
H --> I[Fingerprint]
I --> J[Audit PREVIEW/SUCCEEDED]
J --> K[Retornar billing + totals + lines + fingerprint]
```

**Estat:** 🟢 implementat.

## P04 — Rectificació per diferències

```mermaid
flowchart TD
A[UC-074 decideix DIFERENCIES] --> B{Fiscalitat original simple i acreditada?}
B -- sí/exempt --> C[Construir línia rectificativa normalitzada]
B -- sí/IVA --> D[Exigir bloc fiscal explícit i coherent]
B -- multi-desglossament o perfil no suportat --> X[422 fail-closed]
C --> E[Preview]
D --> E
E --> F[Confirmar fingerprint]
F --> G[Emetre R]
G --> H[Central Aeat/FiscalMapper]
H --> I[TipoRectificativa=I + FacturasRectificadas]
```

**Estat:** 🟢 perfil simple; 🔴 perfils complexos continuen bloquejats deliberadament.

## P05 — Rectificació per substitució

```mermaid
flowchart TD
A[UC-074 decideix SUBSTITUCIO] --> B[Snapshot correcció]
B --> C[Permetre billing corregit]
C --> D[Validar fiscalitat]
D --> E[Preview + fingerprint]
E --> F[Confirm]
F --> G[Emetre R sense modificar dades fiscals de l'original]
G --> H[Central Aeat/FiscalMapper]
H --> I[TipoRectificativa=S]
I --> J[FacturasRectificadas + ImporteRectificacion]
```

**Estat:** 🟢 receptor corregit i imports substituïts per perfil suportat.

## P06 — Any fiscal i numeració de la R

### ACTUAL corregit a PR #218

```mermaid
flowchart TD
A[Payload rectificatiu] --> B[Ignorar year del caller]
B --> C[No copiar ANY_FACT de l'original]
C --> D[InvoiceRepository crea issuedAt Europe/Madrid]
D --> E[Derivar any de issuedAt]
E --> F[Reservar seqüència R de l'any d'emissió]
F --> G[NUM_VISIBLE RYYYY/nnnnnn]
```

**Garantia:** una factura original d'un exercici anterior no força la rectificativa a reutilitzar aquell exercici.

## P07 — Confirmació i commit

```mermaid
flowchart TD
A[Confirm expected_fingerprint] --> B[Recalcular fingerprint]
B --> C{coincideix?}
C -- no --> D[409 + nou preview]
C -- sí --> E[BEGIN]
E --> F[Crear/reutilitzar factura R]
F --> G[Crear registre fiscal + fiscal_queue]
G --> H[FOR UPDATE original]
H --> I[Revalidar snapshot original]
I --> J[INSERT/REUSE factura_rectificacio]
J --> K[Original -> RECTIFIED]
K --> L[Enqueue PDF + XML + QR]
L --> M[operational_event + sif_audit_event]
M --> N[COMMIT]
N --> O[CREATED o REUSED]
```

**Garantia:** qualsevol fallada abans del COMMIT desfà tota la nova R.

## P08 — Reintent i concurrència

```mermaid
flowchart TD
A[Reintent equivalent] --> B[Mateixa idempotency key]
B --> C[Payload hash coherent]
C --> D[Reutilitzar mateixa R]
D --> E[Audit REUSED]

F[Dos processos simultanis] --> G[Locks MySQL]
G --> H[Primer crea R]
H --> I[Segon revalida després del lock]
I --> J[REUSED; mai segona R]
```

**Verificació baseline:** 🟢 prova multiprocés inclosa en l'execució UC-005 **57/57** del PR #131.  
**Pendent:** repetir en preproducció.

## P09 — Mapping AEAT

### FINAL reconciliat

```mermaid
flowchart TD
A[Payload normalitzat R] --> B[InvoiceService validate]
B --> C[InvoiceRepository]
C --> D[FiscalSnapshotFactory]
D --> E[Aeat/FiscalMapper]
E --> F[RegistrationSnapshot]
F --> G[RecordFactory]
G --> H[factura_registres immutable]
H --> I[fiscal_queue]
```

**Autoritat fiscal:** la cadena anterior.  
`Service\AeatFiscalMapper` i `AeatRectificationMapper` no s'han de tractar com a autoritat activa del FINAL UC-005.

## P10 — Documents PDF/XML/QR

### FINAL implementat a PR #218

```mermaid
flowchart TD
A[document_job PENDING] --> B[FiscalDocumentJobProcessor]
B --> C[Carregar snapshot immutable + verificar hash]
C --> D{DOCUMENT_TYPE}
D -- PDF --> E[VerifactuFiscalPdfRenderer]
D -- XML --> F[VerifactuFiscalXmlRenderer]
D -- QR --> G[VerifactuFiscalQrRenderer]
E --> H[PrivateDocumentWriter]
F --> H
G --> H
H --> I[Verificar SHA-256]
I --> J[factura_documents READY]
J --> K[document_job COMPLETED]
```

- PDF inclou QR VERI*FACTU.
- XML prové de `payload.aeat` immutable i passa per `XmlCodec`.
- QR independent és PNG, URL AEAT, correcció M.
- retry/lease/incidència terminal ja els gestiona `FiscalDocumentJobProcessor`.

**Pendent:** E2E amb storage/configuració real.

## P11 — AEAT worker

```mermaid
flowchart TD
A[fiscal_queue] --> B[preflight AEAT]
B --> C{ready?}
C -- no --> D[No enviar]
C -- sí --> E[Claim serial]
E --> SG{És R UC-005?}
SG -- no --> F[SoapTransport mTLS]
SG -- sí --> V[Revalidar original + registre + source_fingerprint del confirm]
V --> OK{ACCEPTED/ACCEPTED_WITH_ERRORS i fingerprint igual?}
OK -- no --> R[REVIEW + incidència; no transport]
OK -- sí --> F
F --> G[AEAT TEST/PROD]
G --> H[EvidenceStore]
H --> I[SENT / RETRY / REVIEW / DEAD_LETTER]
```

**Estat:** worker transversal implementat.  
**Pendent UC-005:** prova real de R en TEST/preproducció i custòdia d'evidència.

## P12 — Resultat i consulta posterior

```mermaid
flowchart TD
A[UC-005 confirmat] --> B[Recarregar original]
B --> C[Mostrar Original rectificada]
C --> D[Mostrar família original ↔ R]
D --> E[Mostrar estat AEAT]
E --> F[Mostrar documents READY]
F --> G[Descàrrega segura separada]
```

**Traçabilitat real:** les relacions de l'origen es resolen dinàmicament a través de `factura_rectificacio`; el vincle tècnic `RECTIFIES` no concedeix visibilitat.

## P13 — Estat per capa

| Capa | Estat 2026-10-08 |
|---|---|
| Consulta SIF intranet | **IMPLEMENTADA / read-only** |
| JS canònic | **`alumnes-factura.js`** |
| Builder rectificatiu | **IMPLEMENTAT / fail-closed** |
| DIFERENCIES perfil simple | **IMPLEMENTAT** |
| SUBSTITUCIO + receptor corregit | **IMPLEMENTAT** |
| Any fiscal server-owned | **CORREGIT PR #218** |
| Atomicitat R + vincle + original | **IMPLEMENTADA** |
| Fingerprint + idempotència | **IMPLEMENTATS** |
| Concurrència MySQL | **VERIFICADA baseline 57/57** |
| HMAC/replay + rol backend | **IMPLEMENTATS** |
| Audit SIF/operacional | **IMPLEMENTAT** |
| Resolver/guard UC-074 | **IMPLEMENTATS** |
| Source fingerprint + guard AEAT | **IMPLEMENTATS PR #218** |
| Compatibilitat tipus R/original | **IMPLEMENTADA: F1→R1-R4; F2/R5 bloquejats fins cobertura funcional acreditada; origen R fail-closed** |
| Guard pre-enviament R/original | **IMPLEMENTAT: estat AEAT + source_fingerprint abans del transport** |
| Classificador UC-074 genèric multi-via | **PENDENT** |
| Productor UC-074 RECTIFICATION | **IMPLEMENTAT PR #218** |
| Mapping AEAT central | **RECONCILIAT PR #218** |
| Perfils AEAT complexos | **PENDENTS / FAIL-CLOSED** |
| PDF | **IMPLEMENTAT** |
| XML | **IMPLEMENTAT PR #218** |
| QR independent | **IMPLEMENTAT PR #218** |
| Worker AEAT | **IMPLEMENTAT transversalment** |
| CI PR #218 | **NO EXECUTADA EFECTIVAMENT: jobs failure sense steps/logs** |
| E2E/preproducció | **PENDENT / BLOQUEJANT GO** |
