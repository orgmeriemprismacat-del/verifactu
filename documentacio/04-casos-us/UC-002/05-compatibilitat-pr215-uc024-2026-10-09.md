# UC-002 — Compatibilitat entre la PR #215 i el cobrament de reclamacions UC-024

**Revisió:** 2026-10-09. **Estat:** incompatibilitat funcional reproduïble a nivell de decisió/payload i fonts; **NO_GO d'integració funcional** sense adaptar el consumidor. La producció no està inspeccionada.

## 1. Fonts revisades i procedència

| Perspectiva | Fitxer / blob Git | Evidència |
|---|---|---|
| Desenvolupat, còpia `codi-drive` | `codi-drive/intranet-actual/SifPaymentWorkspace.php`, `06d007416e9bbb8e924ebd4006e7bc3d97d63867` | Línies 369–410: `routeForVariant()` dóna UC-24, `allocationType()` dóna `CLAIM_PAYMENT` tant per reclamació explícita com inferida |
| Consumidor desenvolupat, no producció acreditada | `codi-drive/intranet-actual/ajax/alumnes/efectuarPagament.php`, `c8494ae641e924352e5cb92b81bfd1278761c659` | Línies 126–143, 183–193: fora de `APPLY_CREDIT`, executa `$client->registerPayment()`; la cadena `route=UC-24` només és metadada |
| Client HTTP de la intranet | `codi-drive/intranet-actual/SifInternalApiClient.php`, `56ce9a61d20d6f667bad7fd7fc286db792379cc4` | Línies 95–104: configuració del registre genèric; no s'ha identificat un mètode públic `registerClaimPayment` equivalent |
| Pantalla `alumnes/pagaments/` | `codi-drive/intranet-actual/js/alumnes-pagaments.js`, `ae4c48f87d5487d4a6085205ac9a11f6e05acf90` | Línies 281–282 i 309–350: checkbox `is_claim`; no es construeixen els identificadors necessaris per al contracte UC-024 |
| **PR #215, no fusionada** | `sif/public/api/payments/register.php`, `2b8f1e98c84e222030735c348543bc894782a582` | Línies 243–272: rebutja `CLAIM_PAYMENT` amb `UC002_CLAIM_ROUTE_REQUIRED` |
| SIF `main` | `sif/public/api/claim-payments/register.php`, `3d42ae50809748db90e6629eac8a602bff75f355` | Línies 77–96: `source_inscription_id`, `claim_case_id`, `external_receipt_type`, `external_receipt_id` i objecte `payment`. Autenticació, autorització i idempotència pròpies |

**No confondre:** `original/` immutable, `codi-drive/` còpia de comparació, `main` versió Git i producció real. No hi ha prova que aquest conjunt estigui desplegat.

## 2. Resultat del flux i incompatibilitat

```mermaid
sequenceDiagram
    participant UI as Pagaments JS
    participant PHP as efectuarPagament.php
    participant W as SifPaymentWorkspace
    participant Generic as payments/register.php (PR215)
    participant Claim as claim-payments/register.php
    UI->>PHP: POST is_claim=true / factura RECLAMACIO
    PHP->>W: decide(context,input)
    W-->>PHP: REGISTER_PAYMENT, route=UC-24
    PHP->>W: buildPaymentPayload()
    W-->>PHP: allocation_type=CLAIM_PAYMENT
    PHP->>Generic: registerPayment(payload)
    Generic-->>PHP: UC002_CLAIM_ROUTE_REQUIRED (conflicte)
    Note over Claim: Existeix però NO es crida en aquest flux
```

Un text de ruta `UC-24` a una decisió o una etiqueta de pantalla **no** implica que hi hagi un traspàs HTTP a `/api/claim-payments/register.php`. Afegir simplement el nom del nou endpoint tampoc serveix: els identificadors de cas i del rebut s'han de resoldre i verificar al servidor, sense confiar en una referència econòmica obtinguda de forma ambigua del navegador.

## 3. Prova executable read-only incorporada

- `intranet/tests/uc002-claim-handoff-audit.php`: llegeix fonts reals de checkout, executa `SifPaymentWorkspace::decide()` i `buildPaymentPayload()` **sobre dues dades sintètiques** (reclamació marcada i deduïda de la factura), inspecciona client/controlador/contracte SIF i retorna JSON amb blockers.
- `intranet/tests/test-uc002-claim-handoff-audit.php`: **11 assertions de fixtures**, comprovades localment amb PHP **8.4.24**: detec­ta l'absència del handoff, dades de cas i rebut, contracte backend incomplet i ambdós escenaris de reclamació.
- `intranet/tests/run-uc002-tombstones.sh` incorpora els dos nous PHP al lint i les proves amb fixtures. El runner **no** executa el gate d'acceptació amb el seu codi de bloqueig per no confondre NO_GO conegut amb una fallada de sintaxi.

```bash
bash intranet/tests/run-uc002-tombstones.sh
php intranet/tests/uc002-claim-handoff-audit.php .
```

Codis del gate: **2** = `NO_GO`; **3** = `STATIC_CANDIDATE_REQUIRES_RUNTIME`. No hi ha codi 0 que autoritzi desplegar. Si falta una font o hi ha una excepció d'inspecció, també retorna NO_GO. Cap de les proves no escriu pagaments, envia correus ni consulta MySQL.

Evidència local: `php -l` **PASS** dels dos PHP, **11/11** fixtures PASS; SHA de blob verificats contra GitHub: auditor `1d2e5e6f1ce967cf00b6c9ac25163d18dacbe12c`, fixtures `abca36c1385eb4d1cc38a521807d04dbdb3c4b4a`. **No s'ha executat el gate sobre un clon complet real en aquest entorn**, ni s'ha executat prova HTTP, MySQL, concurrència o preproducció. La comprovació estàtica per presència de mètodes/camps és heurística, no una prova de cablejat funcional complet.

## 4. Criteri de correcció abans de fusionar la PR #215

1. Decidir funcionalment si `alumnes/pagaments/` ha de **redirigir sense mutació** cap a un mòdul UC-024 o integrar-hi un adaptador especialitzat. En ambdós casos, l'usuari no pot rebre un èxit ambigu ni crear dues transaccions.
2. Si hi ha integració, implementar client i controlador propis del contracte `claim-payments/register.php`, amb validació de `source_inscription_id`, `claim_case_id`, tipus/id externs i `payment`; lligar les dades al cas real al servidor.
3. Validar la coexistència amb UC-012 (morositat), UC-024, UC-006, UC-023, UC-105 i UC-002. El cas explícit `is_claim=true` i l'inferit `flow_variant=RECLAMACIO` són dos vectors obligatoris.
4. Reutilitzar el CSRF compartit de `intranet/IntranetMutationCsrf.php` i els guards d'actor/rol; no afegir mutació `GET` ni duplicar components existents.
5. Provar `CREATED/REUSED/CONFLICT/PENDING_RETRY/ERROR`, idempotència, reintents, saldo, enllaç a inscripció, auditories, resposta del client i concurrència MySQL, en entorn controlat.
6. Reconciliar #215 i #242 amb el `main` més recent abans del merge. Revisar el gate executant-lo de nou en el candidat final; el resultat `STATIC_CANDIDATE` no substitueix la prova E2E.

**Estat de lliurament:** troballa de codi contrastada i registrada com a bloqueig en el [comentari de PR #215](https://github.com/orgmeriemprismacat-del/verifactu/pull/215#issuecomment-6079701060). Auditoria i tests de compatibilitat preparats sense modificar `sif/` ni `codi-drive/`. **UC-002 NO TANCADA / NO_GO desplegament.**
