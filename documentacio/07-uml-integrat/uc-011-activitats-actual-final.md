# UC-011 · Diagrames d'activitat ACTUAL / FINAL

## 1. Preview CLI ACTUAL

~~~plantuml
@startuml
start
:Comprovar CLI/no-production;
:Llegir JSON;
:Builder.build();
if (vàlid?) then (sí)
  :Mostrar payload normalitzat;
else (no)
  :Error;
endif
stop
@enduml
~~~

El preview no grava BD i, per tant, no executa el preflight transaccional contra numeració.

## 2. Process CLI · ACTUAL abans de l'auditoria

~~~plantuml
@startuml
start
:Llegir payload;
:Builder;
:BEGIN;
:Buscar IDEMPOTENCY_KEY;
if (existeix?) then (sí)
  :REUSE sense comparar contingut;
else (no)
  :INSERT factura/línies/rels/document;
endif
:COMMIT;
stop
@enduml
~~~

## 3. Process CLI · FINAL implementat

~~~plantuml
@startuml
start
:Llegir payload;
:Validar A/R, tipus F1/F2 o R1…R5;\nany NUM=data emissió;\ntotals=línies a cèntims;\nbilling/IDs/límits;\n1 únic HISTORIC_WEB_FACTURES+legacy_id;
:BEGIN;
:Preflight número ocupat + fiscal_sequence;
if (conflicte?) then (sí)
  :409;
  :ROLLBACK;
  stop
endif
:Buscar IDEMPOTENCY_KEY;
if (existeix?) then (sí)
  :Comparar hash material;
  if (igual?) then (sí)
    :REUSE;
  else (no)
    :409 + ROLLBACK;
    stop
  endif
else (no)
  :INSERT factura HISTORICAL/NO_VERIFACTU;
  :INSERT línies/relacions;
  if (document metadata?) then (sí)
    :INSERT factura_documents;
  endif
endif
:Reconciliar claim HISTORIC_WEB_FACTURES + legacy_id;
if (origen reclamat per altra factura?) then (sí)
  :409 + ROLLBACK;
  stop
endif
if (E_FACT=1?) then (sí)
  :Validar INSCRIPCIO/ORIGIN;
  :Reconciliar invoice_before_payment_coverage;
  if (cobertura conflictiva?) then (sí)
    :409 + ROLLBACK;
    stop
  endif
endif
:INSERT operational_event;
:INSERT sif_audit_event;
:COMMIT;
:Retornar correlation_id;
stop
@enduml
~~~

## 4. Pàgina/JS llegada · ACTUAL upstream

~~~plantuml
@startuml
start
:Consultar SIF;
if (hi ha resultats?) then (sí)
  :Mostrar factura SIF;
else (no)
  :Fallback llegat;
endif
if (mutació/regeneració llegada?) then (sí)
  :SifLegacyInvoiceMutationGuard;
  if (governada pel SIF + flags?) then (sí)
    :409 bloquejat;
  else (no)
    :Permetre llegat;
  endif
endif
stop
@enduml
~~~

## 5. FINAL productiu governat · codi implementat

~~~plantuml
@startuml
start
:Preparar payload candidat amb emissor explícit;
:Executar preflight a sif_pre;
if (payload candidat vàlid?) then (no)
  :NO-GO;
  stop
endif
:Conservar JSON d'evidència privat (0600);
:Calcular SHA-256 evidència;
:Crear/aprovar gate privat del lot\nrelease + batch + issuer + payload hash + evidence hash + role + expiry;
:Signar request HMAC amb actor/rol/request UUID;
:Executar process CLI en production;
:Validar HMAC + timestamp + anti-replay;
if (autenticació/rol correctes?) then (no)
  :Bloquejar;
  stop
endif
:Verificar evidència preproduction exacta;
if (evidència cobreix SHA payload?) then (no)
  :Bloquejar;
  stop
endif
:Verificar production gate;
if (gate complet i vigent?) then (no)
  :Bloquejar;
  stop
endif
:Projectar actor autenticat sobre payload;
:Builder single-issuer;
:Executar flux transaccional UC-011;
:Retornar production_authorized=true\n+ batch/payload/evidence/request;
stop
@enduml
~~~

## 6. Tancament operatiu del lot

~~~plantuml
@startuml
start
:Inventariar lot per origen/legacy_id;
:Validar payload per cada NOT_IMPORTED;
:Congelar/protegir llegat;
:Custodiar originals físics;
:Importar unitats autoritzades;
if (entorn=production?) then (sí)
  :Aprovar custody gate per UUID + hash original;
  :Custodiar original amb HMAC + anti-replay;
  :Generar/aprovar evidència material production;
else (no)
  :Custodiar original a sif_pre;
  :Generar/aprovar evidència material preproduction;
endif
:Reexecutar inventari/reconciliació amb evidència del mateix entorn;
:Revisar identity/recipient/economic/relations/governance/documents/fiscal/source_material;
if (fully_reconciled?) then (sí)
  :Conservar evidències i tancar lot;
else (no)
  :Mantenir incidències obertes / NO-GO;
endif
stop
@enduml
~~~
