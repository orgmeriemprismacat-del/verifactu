# UC-005 · Cas d'ús ACTUAL / FINAL — Rectificar factura

**Revalidació:** 2026-10-08  
**Tall:** branca `audit/uc-005-gaps-2026-10-08` sobre `main`.

## 1. ACTUAL executable

```mermaid
flowchart LR
  OP[Operador intranet] --> UI[/alumnes/factura/]
  UI --> Q[Consulta SIF read-only]
  Q --> DEC{Decisió UC-074 vigent?}

  DEC -- no --> WAIT[Pendent classificació fiscal]
  DEC -- sí --> READY{RECTIFICATION executable?}
  READY -- no --> OTHER[Derivar a altre UC / bloquejar]
  READY -- sí --> PX[Proxy UC-005 sessió + permís + same-origin + CSRF]

  PX --> API[POST /api/factures/rectify.php]
  API --> HMAC[InternalApiAuthenticator + replay guard]
  HMAC --> ROLE[InternalRectificationScopeResolver]
  ROLE --> RES[FiscalCorrectionDecisionResolver]
  RES --> CMD[RectificationCommandService]
  CMD --> PRE[Preview + fingerprint]
  PRE --> CONF[Confirm + revalidació]
  CONF --> RS[ManualRectificationService]
  RS --> IS[InvoiceService]
  IS --> FS[FiscalSnapshotFactory]
  FS --> FM[Aeat/FiscalMapper]
  FM --> REC[RegistrationSnapshot + RecordFactory]
  REC --> DB[(SIF)]
  DB --> LINK[Factura R + relació + original RECTIFIED]
  LINK --> DOC[document_job PDF/XML/QR]
  LINK --> AUD[sif_audit_event + operational_event]
```

La factura SIF es consulta en mode read-only. UC-005 és una comanda separada i no reutilitza l'edició fiscal directa del llegat.

## 2. Productor UC-074 per al camí RECTIFICATION

```mermaid
flowchart LR
  RF[Responsable fiscal autoritzada] --> IP[Proxy/helper UC-074]
  IP --> CA[POST /api/factures/classify-correction.php]
  CA --> AUTH[HMAC + replay + rol UC-074]
  AUTH --> C[FiscalCorrectionClassifier]
  C --> LOCK[Factura original FOR UPDATE]
  LOCK --> B[ManualRectificationPayloadBuilder<br/>validació executabilitat]
  B --> FP[correction_fingerprint + source_fingerprint]
  FP --> STATE{Font AEAT usable?}
  STATE -- REJECTED/divergent --> BLOCK74[Bloqueig / subsanació o reconciliació]
  STATE -- sí --> EXIST{Decisió equivalent?}
  EXIST -- sí --> REUSE[REUSED + audit + operational_event]
  EXIST -- no --> EV[FISCAL_CORRECTION_CLASSIFIED]
  EV --> DEC[(sif_audit_event)]
  REUSE --> DEC
```

Aquest productor **no és un classificador jurídic automàtic multi-via**. Registra una RECTIFICATION explícitament aprovada per un actor fiscal autoritzat, amb `policy_version` propietat del servidor, entorn SIF, `correction_fingerprint`, `source_fingerprint`, R1–R5, mode S/I i correcció executable.

## 3. FINAL UC-005

```mermaid
flowchart LR
  C74[FiscalCorrectionClassifier<br/>RECTIFICATION humana] --> DEC[(Decisió immutable UC-074)]
  DEC --> QUERY[InvoiceQueryService]
  QUERY --> UI[Panell factura SIF]
  UI --> PRE[Preview UC-005]
  PRE --> CONF[Confirm]
  CONF --> CMD[RectificationCommandService]
  CMD --> TX[Transacció InvoiceService]
  TX --> R[Factura sèrie R]
  TX --> REL[factura_rectificacio]
  TX --> ORIG[Original RECTIFIED]
  TX --> FISC[factura_registres + fiscal_queue]
  TX --> JOBS[PDF/XML/QR jobs]
  TX --> TRACE[Audit + operational]
  FISC --> AEAT[Worker AEAT]
  JOBS --> DW[Worker documents]
  DW --> DOCS[factura_documents]
```

### Autoritat fiscal

El mapping executable és:

`FiscalSnapshotFactory -> Aeat\FiscalMapper -> RegistrationSnapshot -> RecordFactory`.

`Service\AeatFiscalMapper` i `AeatRectificationMapper` no són l'autoritat activa del FINAL UC-005.

## 4. Regles obligatòries

- Una rectificativa no equival a una devolució monetària.
- La factura original és immutable.
- El navegador no decideix R1–R5, S/I, `policy_version`, any fiscal ni camps AEAT.
- La decisió UC-074 queda vinculada tant a la correcció exacta com a la font fiscal original mitjançant SHA-256 canònic.
- Policy version i SOURCE_ENVIRONMENT han de continuar vigents.
- Si AEAT passa a REJECTED, o factura/registre divergeixen, UC-005 queda bloquejat fins subsanació/reconciliació.
- La R no hereta l'any fiscal de l'original; l'any es deriva del timestamp d'emissió en `Europe/Madrid`.
- R + relació + original `RECTIFIED` + registre fiscal + cua AEAT + jobs documentals + auditoria terminal comparteixen el mateix commit.
- Un reintent equivalent reutilitza la mateixa R.
- La concurrència sobre la mateixa correcció ha de produir una sola R.
- PDF, XML i QR es generen a partir del snapshot immutable de la factura/AEAT.
- Casos fiscals no acreditats fallen tancat.

## 5. Estat de cobertura

| Element | Estat |
|---|---|
| Consumidor UC-074 | **IMPLEMENTAT** |
| Productor UC-074 RECTIFICATION | **IMPLEMENTAT PR #218** |
| Classificador UC-074 genèric multi-via | **PENDENT** |
| Preview/confirm UC-005 | **IMPLEMENTAT** |
| Atomicitat | **IMPLEMENTADA** |
| Idempotència | **IMPLEMENTADA** |
| Concurrència multiprocés | **VERIFICADA baseline 57/57** |
| Any fiscal server-owned | **IMPLEMENTAT PR #218** |
| Mapping AEAT central immutable | **IMPLEMENTAT / reconciliat PR #218** |
| PDF/XML/QR | **IMPLEMENTATS** |
| Worker documental | **IMPLEMENTAT** |
| Worker AEAT | **IMPLEMENTAT transversalment** |
| E2E de servei UC-074 → UC-005 | **IMPLEMENTAT a suite** |
| Verificador read-only preproducció | **IMPLEMENTAT** |
| E2E real preproducció/AEAT/storage | **PENDENT** |
| CI del head final | **PENDENT D'EXECUCIÓ EFECTIVA** |

## 6. Gaps que continuen oberts

1. Validar en preproducció el camí complet amb configuració, storage i certificat reals.
2. Obtenir una execució CI verda sobre el commit exacte d'entrega.
3. No habilitar perfils fiscals complexos sense regla/prova específica.
4. El total zero continua bloquejat fins disposar d'un criteri fiscal aprovat.
5. El classificador genèric UC-074 multi-via continua fora de l'abast necessari per executar UC-005 amb aprovació humana RECTIFICATION.

## 7. Traçabilitat

- [Fitxa funcional](../06-fitxes-funcionals/uc-005.md)
- [Classes ACTUAL/FINAL](uc-005-classes-actual-final.md)
- [Seqüències ACTUAL/FINAL](uc-005-sequencies-actual-final.md)
- [Activitats per pàgina](uc-005-activitats-pagines-actual-final.md)
- [Contracte UC-074](uc-005-contracte-uc074.md)
- [Inventari](uc-005-inventari-artefactes.md)
- [Tancament i gates](uc-005-tancament-auditoria-2026-10-04.md)
