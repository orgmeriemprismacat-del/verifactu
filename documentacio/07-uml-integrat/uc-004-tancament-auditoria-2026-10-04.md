# UC-004 · Tancament d'auditoria de repositori · 2026-10-04

**Cas d'ús:** UC-004 — Emetre factura abans de cobrar  
**Base auditada:** `main@6c8137ff1652ac89a1a81ad18cf79fc4689b1757`  
**Branca de revalidació:** `audit/uc-004-revalidacio-v2-2026-10-04`  
**PR:** #166  
**Abast:** fitxa funcional, PHP/JS executable, UML ACTUAL/FINAL, traçabilitat, proves versionades i mancances.

## 1. Veredicte executiu

L'auditoria de repositori del UC-004 queda **tancada documentalment**, però el cas d'ús **no queda acceptat operativament per PREPROD/PROD**.

- **Documentat:** SÍ, complet per l'abast auditat.
- **Implementat:** PARCIAL AVANÇAT.
- **Verificat:** PARCIAL.
- **Pendent:** mapping fiscal AEAT real/configuració, renderer/worker documental, cobertura transversal, concurrència/E2E, integració del canal segur UC-002 #167 i evidència de preproducció.

## 2. Artefactes obligatoris localitzats

| Artefacte | Estat |
| --- | --- |
| Fitxa funcional | COMPLETA · REVALIDADA |
| Cas d'ús ACTUAL/FINAL | COMPLET |
| Classes ACTUAL/FINAL | COMPLET |
| Seqüències ACTUAL/FINAL | COMPLET |
| Activitats ACTUAL/FINAL per pàgina/apartat | COMPLET · 14 DIAGRAMES |
| Auditoria/traçabilitat/mancances | COMPLET |
| Inventari PHP/JS | COMPLET |
| Síntesi integrada | COMPLETA |
| Acta de revalidació | COMPLETA |

## 3. Flux executable acreditat al codi versionat

```text
Browser UC-004
  → sessió + permís d'edició + CSRF
  → sifFacturaAbansPagar.php
  → SifInternalApiClient
  → HMAC + request_id + actor + rols
  → /api/factures/before-payment.php
  → anti-replay + rol SIF
  → InvoiceBeforePaymentCommandService
  → rellegir selecció/receptor/imports
  → preview + fingerprint
  → confirm + nova rellectura
  → InvoiceBeforePaymentService
  → InvoiceService
  → idempotència + seqüència + graf fiscal + coverage + auditoria
  → COMMIT
```

El mutador fiscal llegat `generaFacturaElectronica_Factures.php` queda retirat amb **410 Gone** en aquesta branca.

## 4. Implementat

- sessió i autorització del bridge intranet;
- CSRF;
- HMAC servidor-servidor;
- anti-replay i rol SIF;
- contracte `UC004-V1`;
- receptor per `entity_id`;
- reconstrucció autoritativa d'inscripcions i imports;
- preview + fingerprint;
- confirmació amb relectura;
- idempotència per clau + hash de payload;
- cobertura UC-004 amb pre-check de preview i guard UNIQUE transaccional;
- emissió sense `payment` inicial;
- seqüència, hash chain, `factura_registres`, `fiscal_queue` i `fact_rels`;
- `operational_event` + `sif_audit_event` dins el mateix tall transaccional;
- prova d'integració específica de `InvoiceBeforePaymentCommandService`.

## 5. Verificat

Queda acreditat per inspecció de codi i proves versionades que el contracte anterior existeix i que hi ha cobertura automatitzada de les regles principals.

No es considera encara verificació operativa completa perquè el HEAD del PR #166 necessita CI propi verd i falta evidència d'entorn real de preproducció.

## 6. Bloquejos i pendents

### P0 AEAT — builder resolt; mapping fiscal/configuració pendent

`InvoiceService::issueInvoice()` exigeix snapshot oficial AEAT en entorns qualificats. El PR #166 ja incorpora `InvoiceBeforePaymentAeatInputPolicy`, que construeix `aeat_header` i `aeat_fields` exclusivament al servidor i valida el resultat contra els XSD locals a les proves. El flux continua **fail-closed** fins que es configurin i validin fiscalment `SIF_UC004_AEAT_TAX_CODE`, `SIF_UC004_AEAT_REGIME_KEY` i `SIF_UC004_AEAT_EXEMPTION_REASON`. Vegeu [contracte AEAT server-side](uc-004-contracte-aeat-pendent-2026-10-04.md).

### P0/P1 — document fiscal immutable per UUID

El `main` ja disposa de l'esquema `document_job`, metadades `factura_documents`, auditoria d'accés i descàrrega privada signada. Vegeu [pla de recuperació selectiva](uc-004-recuperacio-pipeline-documental-2026-10-04.md). A #166 ja s'han recuperat repository de jobs, snapshot verificat, queue, processor amb lease/retry, storage writer i **wiring post-COMMIT opt-in**. Una fallada de queue queda separada de la factura ja emesa. El que falta és el renderer PDF/QR/XML final i l'entrypoint/supervisió del worker.

### P1 — cobertura transversal

El guard actual impedeix dues operacions UC-004 sobre la mateixa inscripció, però no resol encara totes les combinacions de canal/pagador/rectificació.

### P1 — E2E i cobrament posterior

A nivell domini, `InvoiceBeforePaymentPaymentLifecycleTest` ja cobreix PENDING→PARTIAL→PAID sobre el mateix `UUID_FACTURA`, retry idempotent i un únic ALTA fiscal. El canal segur real és dependència del PR #167 (UC-002), encara no integrat al `main`.

Cal demostrar en entorn controlat:

1. preview i confirmació;
2. carrera concurrent;
3. manipulació de DOM/receptor/import;
4. generació documental sobre el mateix UUID;
5. cobrament posterior sobre aquell UUID;
6. absència d'un segon registre fiscal ALTA.

## 7. Criteri de tancament operatiu

UC-004 només podrà passar de **PARCIAL AVANÇAT** a **VERIFICAT** quan:

- CI del HEAD del PR #166 sigui verd;
- migracions i backfill s'hagin executat en `sif_test`/preproducció;
- el mapping fiscal AEAT real estigui validat/configurat i el snapshot server-side passi PREPROD;
- el renderer/worker generi i custodiï PDF/QR/XML per UUID;
- la concurrència no dupliqui factura/cobertura;
- el bridge segur UC-002 #167 quedi integrat i el cobrament E2E s'assigni al mateix UUID;
- es conservi evidència E2E de preproducció.

## 8. Referències

- [Fitxa funcional](../06-fitxes-funcionals/uc-004.md)
- [Cas d'ús ACTUAL/FINAL](uc-004-cas-us-actual-final.md)
- [Classes ACTUAL/FINAL](uc-004-classes-actual-final.md)
- [Seqüències ACTUAL/FINAL](uc-004-sequencies-actual-final.md)
- [Activitats ACTUAL/FINAL](uc-004-activitats-actual-final.md)
- [Auditoria i mancances](uc-004-auditoria-tracabilitat-mancances.md)
- [Inventari](uc-004-inventari-artefactes.md)
- [Síntesi integrada](uc-004-emetre-factura-abans-cobrar.md)
- [Revalidació 2026-10-04](uc-004-revalidacio-2026-10-04.md)

**Conclusió:** el dossier documental i la traçabilitat de repositori queden coherents i complets per UC-004. L'acceptació operativa continua condicionada pels bloquejos anteriors.
