# UC-011 · Diagrames de seqüència ACTUAL / FINAL

## 1. ACTUAL abans de l'auditoria

~~~mermaid
sequenceDiagram
autonumber
actor O as Operador
participant S as MigrationService
participant B as Builder
participant R as Repository
participant DB as SIF
O->>S: import(input)
S->>B: build()
S->>DB: BEGIN
S->>R: importHistoricalInvoice()
R->>DB: SELECT IDEMPOTENCY_KEY FOR UPDATE
alt existeix
 R-->>S: reuse sense comparar contingut
else nou
 R->>DB: INSERT factura/línies/rels/document metadata
end
S->>DB: COMMIT
S-->>O: resultat
~~~

## 2. FINAL implementat

~~~mermaid
sequenceDiagram
autonumber
actor O as Operador
participant S as MigrationService
participant B as Builder
participant P as Preflight
participant R as Repository
participant I as PayloadIdempotencyValidator
participant LC as LegacyCoverageRepository
participant BC as BeforePaymentCoverageRepository
participant OP as OperationalEventRepository
participant AU as SifAuditEventRepository
participant DB as SIF

O->>S: importHistoricalInvoice(input)
S->>B: build(input)
B->>B: validar A/R + F/R explícit\nany emissió + totals/línies a cèntims
B-->>S: payload validat
S->>DB: BEGIN
S->>P: assertSafe()
P->>DB: SELECT factura per número FOR UPDATE
P->>DB: SELECT fiscal_sequence FOR UPDATE
alt número d'una altra factura o seqüència activa incompatible
 P--xS: 409
 S->>DB: ROLLBACK
else segur / retry mateixa clau
 S->>R: importHistoricalInvoice()
 R->>DB: SELECT IDEMPOTENCY_KEY FOR UPDATE
 alt mateixa clau existent
  R->>I: assertMatches(projecció material,hash)
  alt diferent
   I--xR: 409
  else igual
   R-->>S: reused=true
  end
 else nova
  R->>I: calculateHash(projecció material)
  R->>DB: INSERT factura
  R->>DB: INSERT línies + relacions
  opt document metadata
   R->>DB: INSERT factura_documents
  end
  R-->>S: created
 end
 S->>LC: findClaim(legacy_id) / claim()
 LC->>DB: lock o INSERT historical_invoice_legacy_coverage
 alt origen llegat reclamat per altra factura
  LC--xS: 409
  S->>DB: ROLLBACK
 else identitat coherent
  opt E_FACT=1
   S->>BC: findClaims()/claim(INSCRIPCIO ORIGIN)
   BC->>DB: invoice_before_payment_coverage
  end
 end
 S->>OP: append event
 OP->>DB: operational_event
 S->>AU: append audit
 AU->>DB: sif_audit_event
 S->>DB: COMMIT
 S-->>O: resultat + correlation_id
end
~~~

## 3. ACTUAL upstream intranet/cut-over

~~~mermaid
sequenceDiagram
actor U as Usuari intranet
participant JS as alumnes-factura.js
participant API as sifFactures.php
participant G as SifLegacyInvoiceMutationGuard
participant L as Llegat

U->>JS: cercar factura
JS->>API: consulta SIF
alt SIF té resultat
 API-->>JS: factura SIF
else no
 JS->>L: fallback consulta llegada
end

U->>L: editar/anul·lar/regenerar
L->>G: verificar govern SIF
alt factura migrada + flags actius
 G--xL: 409
else no governada
 G-->>L: permet
end
~~~

## 4. Seqüència productiva governada · FINAL tècnic

~~~mermaid
sequenceDiagram
autonumber
actor O as Operador autoritzat
participant CLI as process-historical-invoice-migration.php
participant AUTH as InternalApiAuthenticator
participant AR as InternalApiRequestRepository
participant EV as PreflightEvidenceVerifier
participant G as HistoricalInvoiceProductionGate
participant B as PayloadBuilderFactory
participant S as MigrationService
participant DB as SIF

O->>CLI: payload + batch + HMAC + evidència sif_pre
CLI->>DB: connect
CLI->>AUTH: authenticate(raw payload, POST, signed_path)
AUTH->>AR: claim request_id
AR->>DB: INSERT internal_api_request
alt HMAC/temps/request/actor/rol/replay invàlid
 AUTH--xCLI: 401/409
else autenticat
 AUTH-->>CLI: actor + roles + request_id
 CLI->>CLI: intersectar production_roles
 alt rol no autoritzat
  CLI--xO: 403
 else rol autoritzat
  CLI->>EV: verify(evidence file, SHA256 raw payload)
  EV->>EV: private/outside tree + preproduction + ready + checks + payload_hash
  alt evidència invàlida o no cobreix payload
   EV--xCLI: fail closed
  else evidència exacta
   EV-->>CLI: preflight_evidence_hash
   CLI->>G: assertProductionAllowed(batch,payload,evidence,issuer,role)
   G->>G: gate privat + release/batch/issuer/role/payload/evidence + expiry
   alt gate tancat
    G--xCLI: fail closed
   else gate aprovat
    CLI->>B: fromConfig(single issuer)
    B-->>CLI: builder estricte
    CLI->>S: importHistoricalInvoice(payload + actor autenticat)
    S->>DB: transacció UC-011 normal
    S-->>CLI: resultat
    CLI-->>O: production_authorized=true + hashes/context
   end
  end
 end
end
~~~

**Regla d'entrega:** el gate de producció no substitueix el preflight. Autoritza només el mateix SHA-256 de payload que consta en una evidència privada de `sif_pre`, i el gate incorpora també el SHA-256 d'aquesta evidència.

## 5. Seqüència de custòdia productiva · FINAL tècnic

~~~mermaid
sequenceDiagram
autonumber
actor O as Operador autoritzat
participant CLI as custody-historical-invoice-document.php
participant AUTH as InternalApiAuthenticator
participant AR as InternalApiRequestRepository
participant G as HistoricalInvoiceCustodyProductionGate
participant C as HistoricalInvoiceDocumentCustodyService
participant S as PrivateDocumentStore
participant DB as SIF

O->>CLI: UUID + PDF/XML + batch + HMAC
CLI->>CLI: llegir bytes + SHA-256
CLI->>AUTH: authenticate(bytes, POST, custody_signed_path)
AUTH->>AR: claim request_id
AR->>DB: INSERT internal_api_request
alt auth/replay invàlid
 AUTH--xCLI: 401/409
else autenticat
 CLI->>CLI: validar rol de custòdia
 CLI->>G: assertProductionAllowed(batch,UUID,type,hash,issuer,role)
 alt gate no coincideix / caducat
  G--xCLI: fail closed
 else gate correcte
  CLI->>C: custody(UUID,type,source,context autenticat)
  C->>DB: lock factura HISTORICAL/NO_VERIFACTU
  C->>C: validar EMISSOR_NIF configurat
  C->>S: copiar + rellegir/verificar SHA-256
  C->>DB: factura_documents ARCHIVED + STORAGE_REF
  C->>DB: operational_event + sif_audit_event
  C-->>CLI: document custodiat
  CLI-->>O: production_authorized=true + document hash/context
 end
end
~~~

## 6. Reconciliació final de producció

~~~mermaid
sequenceDiagram
autonumber
actor R as Revisor fiscal/material
participant INV as inventory-historical-invoices.php
participant EV as MaterialEvidenceVerifier
participant STORE as PrivateDocumentStore
participant DB as SIF

R->>INV: inventory + material-evidence production
INV->>EV: load(evidence, production)
EV-->>INV: items aprovats + evidence_hash
INV->>DB: snapshot capçalera/línies/relacions
INV->>INV: recalcular sif_material_hash
INV->>STORE: readVerified(original, SHA-256)
alt UUID/hash material/original/reviews divergeixen
 INV-->>R: materially_reconciled=false
else tot coincideix
 INV-->>R: operationally=true + materially=true + fully=true
end
~~~

## 7. Evidència encara necessària

El flux tècnic existeix, però abans d'activar-lo cal executar a `sif_pre` inventari, preflight de tots els candidats, custòdia i cut-over, conservar el JSON d'evidència privat i generar/aprovar el gate real del lot.
