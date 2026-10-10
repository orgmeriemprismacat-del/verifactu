# UC-002 — Matriu contrastada de consumidors del registre de pagaments

**Data de revisió:** 2026-10-09. **Base de la lectura:** `main@36d26dcdb73bcf325120bfd16884cb4f02a84349`. **Candidata pendent:** [PR #215](https://github.com/orgmeriemprismacat-del/verifactu/pull/215), `bbe8538b42bbb53403a32bb23639fc9083011873`. **Evidència:** codi PHP llegit directament dels blobs de GitHub. **Producció:** no verificada.

## 1. Separar tres fronteres, sense confondre'n les garanties

1. **Client navegador → intranet:** `codi-drive/intranet-actual/ajax/alumnes/efectuarPagament.php` (blob `c8494ae641e924352e5cb92b81bfd1278761c659`, línies 183-193) utilitza `SifPaymentWorkspace::buildPaymentPayload()` i `SifInternalApiClient::registerPayment()`; el client (`56ce9a61d20d6f667bad7fd7fc286db792379cc4`, línies 95-104 i 292-303) apunta per defecte a `/api/payments/register.php`. **Aquesta és l'entrada HTTP genèrica real identificada al checkout desenvolupat.** No afirmar que és l'endpoint desplegat.
2. **Endpoint HTTP SIF → servei:** `sif/public/api/payments/register.php` (main `62311110809ece8b2142a3944ec7177446b6f45d`), autentica petició interna i rol i invoca `PaymentService::registerPaymentInTransaction`. El candidat #215 modifica aquest punt amb els errors `UC002_*`, nous plans d'assignació i estats tipificats (blob `2b8f1e98c84e222030735c348543bc894782a582`). **Aquests errors no s'apliquen automàticament a les altres entrades.**
3. **Altres endpoints, scripts o serveis → PaymentService:** diferents vies **no passen per `/api/payments/register.php`**, però comparteixen `PaymentService`, `PaymentPayloadValidator` i, segons el cas, `PaymentRepository`. Els canvis del servei/validador de #215 són transversals i requereixen proves en cada via.

## 2. Matriu de consumidors localitzats amb codi i línies

| Canal / UC relacionada | Entrada rastrejada a main | Constructor / invocació real | Impacte específic de #215 |
|---|---|---|---|
| Intranet, pagament de factura / UC-002 | `codi-drive/intranet-actual/ajax/alumnes/efectuarPagament.php:183-193`; `SifInternalApiClient.php:95-104,292-303` | `SifPaymentWorkspace.php:205-235`: `CHARGE`, mètode `TRANSFERENCIA`/`MANUAL`, `INTRANET`; línies 287-310: exigeix banc per transferència i referència externa per ambdós | **Ruta HTTP genèrica:** contrastar errors, resultats tipificats, CSRF, autorització i `ID_INSC` amb la UI |
| Cobrament manual per CLI / UC-002 | `sif/scripts/process-manual-payment.php:36-44` | `ManualPaymentService.php:49-51` → `PaymentService::registerPayment`; `ManualPaymentPayloadBuilder.php:22-40`: `CHARGE/INTRANET`, `INVOICE_PAYMENT` | **No travessa els guards `UC002_*` de register.php.** Sí afectat per canvis al validador, al servei o al repositori |
| Fraccionament / pagament parcial | `sif/public/api/payments/installment.php:72-96` | `ManualInstallmentPaymentService.php:69` → `PaymentService`; builder `ManualInstallmentPaymentPayloadBuilder.php:25-44`: `CHARGE/MANUAL/INTRANET`, `INSTALLMENT_PAYMENT`, `inscription_id`, `provider_ref` | **Endpoint diferenciat.** #215 endureix el validador per exigir assignació única i identificador d'inscripció; provar aquest contracte i comptabilització |
| Reclamacions / UC-012, UC-024 | `sif/public/api/claim-payments/register.php:17-25,55-95`; CLI `sif/scripts/process-claim-payment.php:36-44` | `ClaimPaymentService.php:92-101` → `registerPayment*`; builder `ClaimPaymentPayloadBuilder.php:39-58`: `CHARGE/INTRANET/CLAIM_PAYMENT` i rebut `BANK_REFERENCE`, `DS_ORDER` o `PROVIDER_REF` | **No via register.php genèric.** El nou guard `CLAIM_PAYMENT` evita una ruta genèrica incorrecta, però els canvis del validador i servei s'han de provar a UC-024 |
| Rebut bancari / reconciliació | `sif/public/api/payments/bank-receipt.php:77-89` | `BankReceiptPaymentService.php:91-119` → `registerPayment*`: `TRANSFERENCIA/INTRANET/INVOICE_PAYMENT` amb `reference` **o** `provider_ref` segons rebut, banc opcional en el builder | **Entrada diferent.** El nou guard HTTP de `bank`/`reference` no regeix directament aquest servei; comprovar especialment `PROVIDER_REF` i deduplicació |
| Devolucions / UC-006 i UC relacionades | `sif/scripts/process-manual-refund.php:36-44` | `ManualRefundService.php:64,78-80` → `registerPayment*`; builder `ManualRefundPayloadBuilder.php:23-42`: `REFUND/INTRANET/INVOICE_REFUND` | **No travessa l'endpoint genèric**, però sí el validador i els canvis de savepoint/identificadors externs del servei; prohibir `REFUND` només a l'endpoint general |
| Redsys grup / UC-003, UC-063 i UC comercials | `sif/scripts/process-redsys-group.php:60-63` | `RedsysGroupInvoiceService.php:136-159` crea `PaymentService` i registra `CHARGE/REDSYS/REDSYS`, `DS_ORDER`, `provider_ref`, assignació `INVOICE_PAYMENT` | **Via servei directe:** el guard de `REDSYS` a register.php no talla aquest procés, però validador, idempotència i savepoints sí l'afecten |
| Conciliació TPV / UC-025 | `sif/public/api/payments/reconcile.php:77` | `TpvReconciliationService.php:147,268,291-325`: transforma línies i assignacions de conciliació | **Endpoint especialitzat:** no s'ha demostrat que passi per `PaymentService::registerPayment`; no equiparar la conciliació TPV amb un nou `CHARGE` de la UC-002 |
| Compensació de saldo / UC-006 | `codi-drive/intranet-actual/ajax/alumnes/efectuarPagament.php:144-182` | `SifInternalApiClient::applyCredit()`, no `registerPayment()`; `SifPaymentWorkspace.php:119-126` decideix `APPLY_CREDIT` | **Entrada separada:** respectar idempotència i saldo; no promoure `COMPENSACIO` pel registre genèric |

### SHA dels constructors / serveis contrastats

- `SifPaymentWorkspace.php`: `06d007416e9bbb8e924ebd4006e7bc3d97d63867`; client API `56ce9a61d20d6f667bad7fd7fc286db792379cc4`.
- `ManualPaymentService.php`: `41fb0577351e1febfad736bcf07fbd0cc0f86600`; builder `a5f103052fee9a38d2dda477503a137e2e72849e`.
- `ManualInstallmentPaymentService.php`: `3cb2ddb2b840c124d84a6baac14de16a6ed74069`; builder `93f5e1213658da5d35ff98cf29a9a6b765468310`.
- `ClaimPaymentService.php`: `fde1f5a894b1570c70d4d1e07376a925b9f5ea33`; builder `fe585e70f6b60cb7588853c1bd243a95c4c90e98`.
- `BankReceiptPaymentService.php`: `ac72f7ce8e7b9ba5b457e1fb3227721134e31b84`.
- `ManualRefundService.php`: `cf41203e3c743cd48adc18751a881773d35ed986`; builder `4f90f19a8539f50315bb366def5fe0d607576a82`.
- `RedsysGroupInvoiceService.php`: `9e9b58d747de0c310900f050162f7bd9370cbbcf`.

## 3. Proves de compatibilitat que han de precedir el merge de #215

| Cas de prova exigible | Entrades mínimes | Resultat esperat a verificar |
|---|---|---|
| Pagament manual intranet | POST signat, actor amb rol, `INTRANET`, `TRANSFERENCIA` amb banc/referència; al contrari, camp absent | `CREATED`/reutilització idempotent; denegació sense mutació als casos invàlids |
| Duplicat extern de cobrament | Mateixa referència i `DS_ORDER` en reintents i canals; payload idèntic/diferent | Reutilització només si concorden els fets econòmics; conflicte sense doble cobrament |
| Fraccionament UC-002 | `INSTALLMENT_PAYMENT`, factura única, `inscription_id` positiu; múltiples assignacions i identificador invàlid | Acceptació del cas vàlid i rebutjos de forma sense persistència parcial |
| Reclamació UC-024 | `CLAIM_PAYMENT` via endpoint especialitzat i intent de fer-ho via genèric | La ruta legítima funciona; la genèrica rebutja sense efectes |
| Devolució UC-006 | `REFUND` via servei especialitzat, amb i sense `source_enrollment_id` | Continua operativa la devolució; ruta genèrica no l'absorbeix |
| Rebut bancari | `BANK_REFERENCE` i `PROVIDER_REF` amb i sense banc | No exigir indegudament la referència `reference` quan el servei especialitzat usa `provider_ref` |
| Redsys GRUP | Retorn validat, `REDSYS` i `DS_ORDER`, callbacks duplicats/concurrents | No s'interromp el caller directe; cap factura ni pagament duplicat |
| Compensació UC-006 | `APPLY_CREDIT` per via pròpia; `COMPENSACIO` al registre genèric | Credit ledger correcte; intent per ruta genèrica denegat |
| Dates i resultats | Dates ISO, data invàlida/futura; codis `CREATED/REUSED/CONFLICT/PENDING_RETRY/ERROR` | Mapeig segur de data, UI i HTTP, cap 'success' fals en resposta amb error |

**Necessiten:** tests de contracte PHP, transaccions reals MySQL amb fallada/retry/cursa, proves d'autenticació/CSRF a navegador i prova completa del comportament del modal. Els tests de #215 encara no s'han executat ni certificat en aquest treball. Els call sites descrits aquí són **localitzats i contrastats**, no una prova d'exhaustivitat de tot el repositori, fitxers ocults, configuració desplegada o dinàmica.

## 4. Fluxos seqüenciats de referència

```mermaid
sequenceDiagram
  participant UI as Intranet pagaments
  participant AJAX as efectuarPagament.php
  participant CL as SifInternalApiClient
  participant API as register.php
  participant PS as PaymentService
  UI->>AJAX: POST JSON (pendent CSRF de cutover)
  AJAX->>CL: registerPayment(payload)
  CL->>API: POST signat, actor i rols
  API->>API: Auth + política específica UC-002 (#215, encara no main)
  API->>PS: registerPaymentInTransaction()
  PS-->>API: resultat / error
  API-->>UI: JSON + estat HTTP
```

```mermaid
sequenceDiagram
  participant ADM as Flux especialitzat
  participant EP as Endpoint/script específic
  participant BUILDER as Constructor del payload
  participant PS as PaymentService
  ADM->>EP: reclamació / fraccionament / devolució / banc / Redsys
  EP->>BUILDER: dades econòmiques verificades
  BUILDER-->>EP: payload tipificat
  EP->>PS: registerPayment() o registre transaccional
  PS-->>EP: resultat tipificat pel servei
  Note over EP,PS: No passa necessàriament per /api/payments/register.php
```

## 5. Estat dels quatre plans i decisió

- **ORIGINAL:** conservar `original/` immutable; original no és prova de versió desplegada.
- **ACTUAL DE PRODUCCIÓ:** **NO VERIFICAT**, no hi ha prova de SHA, URL/config efectiva o execució HTTP/DB.
- **DESENVOLUPAT:** `main` inclou la frontera compartida existent; `codi-drive/` conté còpies de desenvolupament; PR #215 conté una proposta diferent pendent, no un fet de producció.
- **FINAL PROPOSAT:** només integrar guards de la UC-002 a la ruta genèrica quan totes les vies especialitzades siguin comprovades amb el nou servei/validador i quedi traçabilitat de dades, errors i preproducció.

**Decisió:** #215 continua **NO_GO de merge** fins al compliment dels casos de regressió, sense extrapolar els guards `UC002_*` de l'endpoint a tots els serveis. No s'ha alterat `sif/`, `intranet/`, `web/`, `codi-drive/`, `original/` ni producció en aquest lot documental.
