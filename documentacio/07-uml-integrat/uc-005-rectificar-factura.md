# UC-005 · Rectificar una factura — fitxa i UML integrats

**Revalidació:** 2026-10-08  
**Estat documental:** **RECONCILIAT AMB EL RUNTIME ACTUAL**  
**Estat productiu:** **NO-GO fins CI efectiva i preproducció/E2E real**

Aquest document resumeix l'operació UC-005 vigent. La cronologia i els estats antics del 3–4 d'octubre es conserven als documents d'auditoria històrics; quan hi hagi discrepància, prevalen aquest document i els artefactes ACTUAL/FINAL revalidats el 2026-10-08.

## 1. Objectiu

Crear una factura rectificativa sèrie `R` sense modificar la factura fiscal original, només quan existeix una decisió fiscal UC-074 immutable i executable.

La rectificativa és una operació fiscal. No crea per si mateixa un `REFUND`, un `CHARGE`, un traspàs entre inscripcions ni una baixa acadèmica.

## 2. Actor, confiança i entrada

| Camp | Contracte vigent |
|---|---|
| Actor UC-074 | Responsable fiscal autoritzada per rol servidor |
| Actor UC-005 | Operador intern amb scope `preview/issue` |
| Canal | Intranet protegida → API interna signada HMAC |
| Factura original | SIF immutable, localitzada per UUID |
| Decisió | Event `FISCAL_CORRECTION_CLASSIFIED/SUCCEEDED` |
| Correcció | Snapshot immutable lligat per `correction_fingerprint`; font original lligada per `source_fingerprint` |
| Tipus R | R1–R5, determinat a la decisió UC-074 |
| Mode | `DIFERENCIES` o `SUBSTITUCIO` |
| Any fiscal | Server-owned, derivat del timestamp d'emissió Madrid |
| AEAT | Camps natius no acceptats del caller |

## 3. Productor UC-074 que alimenta UC-005

`FiscalCorrectionClassifier::approveRectification()` està implementat per al camí RECTIFICATION amb aprovació humana.

Garanties:

- `policy_version` configurada al servidor i `SOURCE_ENVIRONMENT` vinculat a l’event;
- `source_fingerprint` sobre factura + registre fiscal original;
- `FiscalCorrectionSourceGuard` bloqueja REJECTED, registre actual no ALTA i divergència factura/registre;
- el caller UC-005 no pot imposar `decision`, `source_uc`, `policy_version`, `year`, tipus fiscal intern ni camps AEAT;
- l'aprovació UC-074 usa `InternalFiscalCorrectionScopeResolver` i un rol/scope diferenciat del `rectification_scope` que permet preview/confirm UC-005;
- factura original bloquejada `FOR UPDATE`;
- la correcció és validada prèviament amb `ManualRectificationPayloadBuilder`;
- imports normalitzats decimalment sense `float` per construir el fingerprint;
- decisió equivalent reutilitzada de manera idempotent;
- traça `sif_audit_event` i `operational_event`;
- reintent equivalent deixa evidència `REUSED`.

El classificador jurídic genèric entre RECTIFICATION/SUBSANATION/CANCELLATION/NONE/complementària continua pendent, però no és necessari per executar UC-005 quan una responsable fiscal aprova explícitament una RECTIFICATION.

## 4. Flux UC-005

```mermaid
sequenceDiagram
autonumber
actor F as Responsable fiscal
participant C as FiscalCorrectionClassifier
participant A as sif_audit_event
actor O as Operador
participant UI as alumnes-factura.js
participant API as rectify.php
participant R as FiscalCorrectionDecisionResolver
participant CMD as RectificationCommandService
participant M as ManualRectificationService
participant I as InvoiceService
participant DB as SIF DB

F->>C: Aprovar RECTIFICATION
C->>DB: lock original + validar builder
C->>A: FISCAL_CORRECTION_CLASSIFIED
A-->>UI: decision_event_uuid via read model
O->>UI: Previsualitzar
UI->>API: correction + decision_event_uuid
API->>R: resoldre event + correction/source fingerprints + policy/entorn/estat
R-->>CMD: classificació validada
CMD-->>UI: preview + fingerprint
O->>UI: Confirmar
UI->>API: expected_fingerprint
API->>CMD: confirm
CMD->>M: issueByUuid
M->>I: issueInvoice + beforeCommit
I->>DB: BEGIN
I->>DB: R + línies + registre + cua
M->>DB: original FOR UPDATE
M->>DB: factura_rectificacio + original RECTIFIED
CMD->>DB: jobs PDF/XML/QR + audit + operational
I->>DB: COMMIT
CMD-->>UI: UUID/número R
```

## 5. Mapping VERI*FACTU

L'autoritat d'emissió és:

`InvoiceRepository -> FiscalSnapshotFactory -> Aeat\FiscalMapper -> RegistrationSnapshot -> RecordFactory`.

Per una rectificativa:

- `TipoFactura=R1..R5`;
- `TipoRectificativa=I` per diferències;
- `TipoRectificativa=S` per substitució;
- `FacturasRectificadas` conserva la identitat original;
- `ImporteRectificacion` s'inclou quan correspon a substitució;
- el snapshot AEAT queda immutable a `factura_registres`;
- la cua AEAT usa aquell mateix snapshot.

`AeatRectificationMapper` és legacy i no és l'autoritat activa del FINAL UC-005.

## 6. Fiscalitat suportada i fail-closed

### Suportada

- original exempta/no subjecta simple;
- IVA simple quan la correcció porta bloc fiscal explícit coherent;
- diferències;
- substitució;
- receptor corregit només en `SUBSTITUCIO`;
- R1–R5 segons decisió UC-074.

### Bloquejada deliberadament sense nova regla/prova

- total rectificatiu zero;
- múltiples desglossaments originals quan no es pot representar inequívocament la correcció;
- recàrrec d'equivalència no acreditat per al nou perfil;
- canvi de perfil/tipus fiscal no acreditat;
- variants complexes ISP/no-subjecció;
- qualsevol dada AEAT nativa aportada pel navegador/caller.

## 7. Atomicitat, idempotència i concurrència

La transacció inclou:

- nova factura R;
- `factura_linia`;
- `factura_registres`;
- `fiscal_queue`;
- relacions;
- `factura_rectificacio`;
- original `RECTIFIED`;
- jobs PDF/XML/QR;
- auditoria terminal i event operacional.

L'original es rellegeix amb `FOR UPDATE` abans del commit i es verifica que el snapshot no hagi canviat.

Un reintent equivalent reutilitza la mateixa R. La baseline UC-005 de PR #131 va passar **57/57**, inclosa la prova multiprocés de concurrència.

## 8. Documents

`RectificationCommandService` encola PDF, XML i QR.

El worker:

`FiscalDocumentJobProcessor -> InvoiceDocumentSnapshotRepository -> VerifactuFiscalDocumentRenderer -> PDF/XML/QR -> PrivateDocumentWriter -> factura_documents`.

- PDF: factura fiscal amb QR;
- XML: serialització del snapshot AEAT immutable;
- QR: PNG independent amb URL AEAT i correcció M;
- output: hash SHA-256 + storage privat + estat `READY`.

## 9. E2E i preproducció

La suite inclou `FiscalCorrectionUc005EndToEndTest`:

`original -> UC-074 -> resolver -> preview -> confirm -> R -> factura_rectificacio -> original RECTIFIED -> PDF/XML/QR jobs`.

També existeix `verify-uc005-preproduction.php`, read-only, que exigeix:

- preflight verd;
- decisió UC-074 humana i rol autoritzat;
- correction fingerprint recomputable;
- source fingerprint recomputable;
- policy version i entorn vigents;
- font AEAT usable i coherent;
- traça operacional UC-074;
- confirm UC-005 amb el mateix event;
- sèrie/tipus/any R correctes;
- referència AEAT exacta a l'original;
- cua `SENT`;
- factura/registre `ACCEPTED`;
- intent AEAT amb evidència;
- PDF/XML/QR `COMPLETED/READY`, hash i fitxer real;
- cap incidència oberta de la rectificativa.

Falta executar-lo sobre un cas real de TEST/preproducció.

## 10. Estat verificat / pendent

| Àrea | Estat |
|---|---|
| Core UC-005 | **IMPLEMENTAT** |
| Productor UC-074 RECTIFICATION | **IMPLEMENTAT** |
| Consumidor UC-074 | **IMPLEMENTAT** |
| Atomicitat | **IMPLEMENTADA** |
| Idempotència | **IMPLEMENTADA** |
| Concurrència | **VERIFICADA baseline** |
| Decimal fiscal | **ENDURIT PR #218** |
| Mapping AEAT central | **IMPLEMENTAT** |
| PDF/XML/QR | **IMPLEMENTATS** |
| E2E servei/MySQL | **IMPLEMENTAT A LA SUITE** |
| Verificador preproducció | **IMPLEMENTAT** |
| Classificador UC-074 genèric | **PENDENT, no bloqueja camí humà RECTIFICATION** |
| Cas total zero | **BLOQUEJAT deliberadament** |
| Perfils complexos | **FAIL-CLOSED** |
| CI head final | **PENDENT D'EXECUCIÓ EFECTIVA** |
| Preproducció real | **PENDENT / BLOQUEJANT GO** |

## 11. Criteri de GO

No habilitar UC-005 en producció fins conservar evidència de:

1. suite UC-005 verda sobre el commit exacte;
2. preflight backend i intranet verds;
3. aprovació UC-074 real amb actor/rol esperat;
4. R creada i vinculada a l'original;
5. AEAT TEST acceptat amb evidència;
6. PDF/XML/QR generats, hash verificat i storage privat;
7. consulta posterior coherent;
8. cap incidència bloquejant oberta.

## 12. Artefactes de detall

- [Fitxa funcional](../06-fitxes-funcionals/uc-005.md)
- [Cas d'ús ACTUAL/FINAL](uc-005-cas-us-actual-final.md)
- [Classes ACTUAL/FINAL](uc-005-classes-actual-final.md)
- [Seqüències ACTUAL/FINAL](uc-005-sequencies-actual-final.md)
- [Activitats](uc-005-activitats-pagines-actual-final.md)
- [Contracte UC-074](uc-005-contracte-uc074.md)
- [Inventari](uc-005-inventari-artefactes.md)
- [Tancament/gates](uc-005-tancament-auditoria-2026-10-04.md)
- [Auditoria històrica 2026-10-03](uc-005-auditoria-tracabilitat-2026-10-03.md)
