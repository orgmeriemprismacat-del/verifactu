# UC-022 · Evidència CI focalitzada

**Data:** 04/10/2026  
**PR:** #170 · Auditoria UC-022: transferències segures i preproducció  
**Workflow:** UC-022 manual transfer verification  
**Run:** #13  
**Run id:** 37177849594  
**Commit executat:** `fceb2835a2c9691fac0e62e0c5b98850d0d51814`  
**Resultat:** **SUCCESS — 27 passed, 0 failed**

## Cobertura acreditada

### Nucli de pagament manual
- alta per UUID;
- alta per número visible;
- factura inexistent;
- conflicte de mateixa referència amb payload/factura diferent.

### Contracte UC-022
- actor amb rol autoritzat;
- actor sense rol;
- banc obligatori com a namespace;
- límit de 80 caràcters de l'event bancari;
- bloqueig TPV/Redsys;
- event bancari immutable obligatori;
- conflicte del mateix event contra una altra factura.

### Auditoria
- commit del cobrament i terminal d'auditoria atòmics;
- denegacions d'autorització/validació auditades;
- reutilització idempotent auditada com `REUSED`.

### HTTP / intranet
- endpoint signat;
- actor signat + anti-replay;
- projecció legacy idempotent;
- rols vigents;
- CSRF;
- HMAC server-to-server;
- adaptador intranet.

### Notificacions
- outbox interna + responsable;
- idempotència del bundle;
- degradació controlada quan no hi ha BD d'intranet.

### Preproducció
- contracte del preflight SIF;
- verificador d'evidència read-only;
- hash de la identitat bancària;
- contracte del preflight d'`intranet-pre`.

### Builder/projecció
- prioritat de `external_bank_event_id`;
- fallback d'idempotència;
- validació d'import;
- projecció acumulada SIF→legacy;
- cap sobreprojecció per sobre del total contractual.

## Límit de l'evidència

Aquest SUCCESS acredita el codi i els contractes automatitzats sobre l'entorn CI MySQL. **No acredita encara** desplegament a `intranet-pre.prisma.cat` / `pay-test.prisma.cat`, ni els casos E2E T01–T06 executats sobre preproducció real.

## Criteri derivat

Estat admissible després d'aquest run:

`CORE_AND_CHANNEL_CI_VERIFIED_PREPRODUCTION_E2E_PENDING`

No marcar `VERIFIED_PREPRODUCTION` fins disposar dels preflights reals i T01–T06 amb evidència conservada.
