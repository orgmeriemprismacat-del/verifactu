# UC-001 — UML de les quatre perspectives

Font i cobertura: [fitxa de represa](20-represa-cobertura-i-fitxa-2026-10-12.md), base `5807760c1d8b930f1bf8fa421011253541f7258d`. Els diagrames 02 i els històrics es preserven. Els diagrames següents són fonts Mermaid; render visual **PENDENT**.

## ORIGINAL — codi de referència immutable

```mermaid
sequenceDiagram
    actor Operador
    participant JS as JS original de factures
    participant Ajax as AJAX legacy
    participant Intranet as Intranet original
    participant DB as BD legacy
    Operador->>JS: Editar o anul·lar
    JS->>Ajax: Petició legacy
    Ajax->>Intranet: guardarDadesFactura / anularFactura
    Intranet->>DB: Actualitzar dades i relacions
    Intranet-->>JS: Resultat legacy
```

Aquest diagrama descriu les fonts inspeccionades; no afirma que aquest flux continuï desplegat.

## ACTUAL PRODUCCIÓ — pendent d'evidència

**No es dibuixa un flux de producció inventat.** Cal manifest de release/versió per canal, configuració efectiva redactada, sessió/permisos, traça d'una emissió/reutilització i vinculació als registres/documents reals. `main`, Drive, local i placeholders DEV/PRE no substitueixen aquesta evidència.

## ACTUAL DESENVOLUPAT — nucli existent i pàgina apagada

```mermaid
sequenceDiagram
    participant Caller as Adaptador intern
    participant API as issue.php
    participant Auth as HMAC i scope
    participant Service as InvoiceService
    participant DB as SIF MySQL
    Caller->>API: POST comanda signada
    API->>Auth: Cos cru, actor, request_id i rol
    Auth-->>API: Actor autenticat o error
    API->>Service: Payload validat i policy
    Service->>DB: BEGIN i locks
    alt Clau existent
        Service->>DB: Comparar hash, any original i pagament
        DB-->>Service: Mateixa factura/job o conflicte
    else Clau nova
        Service->>DB: Cobertura, seqüència i cadena
        Service->>DB: Factura, línies, relacions, ALTA, control, cua
        Service->>DB: Cobrament opcional, PDF job i auditoria
    end
    Service->>DB: COMMIT o ROLLBACK
    Service-->>Caller: UUID, número, replay i estats
```

```mermaid
flowchart TD
    P[GET pàgina intranet] --> G{Gate 33/35 fitxers i pins}
    G -->|Incomplet en la base| N[503 sense sessió ni HTML]
    G -->|Prerequisits i aprovació| S[Sessió i dret de lectura]
    S --> Q[Consulta UC-007]
    S --> R{Capacitat UC-005 aprovada}
    R -->|No| L[Lectura sense CSRF d'edició]
    R -->|Sí| C[Rectificació amb CSRF i fingerprint]
    W[AJAX antic editar/anul·lar] --> T[410 sense mutació]
```

Les branques de lectura i rectificació encara requereixen dependències/autenticació reals. Les fixtures dels tests no són la distribució runtime.

## FINAL acordat — objectiu i gates pendents

```mermaid
flowchart LR
    C[Canal amb identitat i dades autoritatives] --> A[Adaptador autoritzat]
    A --> S[SIF central i cobertura pertinent]
    S --> F[Factura immutable i traça]
    F --> D[Job PDF durable]
    F --> Q[Cua fiscal AEAT]
    D --> P[Document privat amb hash i ACL]
    Q --> E[Enviament i conciliació AEAT]
    P --> V[Consulta autoritzada d'estats/document]
    E --> V
    X[Error documental] --> D
```

Correspon a DEC-GOV, DEC-FRAC i DEC-DOC-PDF enllaçades a la fitxa. Cada fletxa exigeix les proves del seu caller i entorn. Error PDF no crea factura nova; retorn de navegador no acredita cobrament; merge no acredita desplegament. Les classificacions fiscals pendents no es converteixen en aprovacions amb aquest UML.
