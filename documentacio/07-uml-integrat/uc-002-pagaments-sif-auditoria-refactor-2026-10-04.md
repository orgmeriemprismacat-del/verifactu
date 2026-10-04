# Auditoria i refactorització SIF — `/alumnes/pagaments/` — 2026-10-04

## 1. Abast

Aquesta auditoria substitueix la pantalla legacy com a arquitectura objectiu. La pantalla deixa de ser una font de veritat econòmica i passa a ser un adaptador d'operador sobre el SIF.

Fitxers auditats i refactoritzats:

- `codi-drive/intranet-actual/js/alumnes-pagaments.js`
- `codi-drive/intranet-actual/ajax/alumnes/buscarInfomacioPagament.php`
- `codi-drive/intranet-actual/ajax/alumnes/mostrarModalInfoPag.php`
- `codi-drive/intranet-actual/ajax/alumnes/mostrarModalConfPag.php`
- `codi-drive/intranet-actual/ajax/alumnes/efectuarPagament.php`
- `codi-drive/intranet-actual/ajax/alumnes/analitzarFitxerTPV.php`
- `codi-drive/intranet-nova-canvis-verifactu/ajax/alumnes/efectuarPagament.php`
- `codi-drive/intranet-actual/SifInternalApiClient.php`
- `codi-drive/intranet-actual/SifPaymentWorkspace.php`
- `sif/public/api/payments/register.php`
- `sif/public/api/payments/reconcile.php`
- `sif/public/api/credits/apply.php`
- `sif/public/api/factures/issue.php`
- `sif/src/Service/TpvReconciliationService.php`
- `sif/src/Repository/TpvReconciliationRepository.php`
- `sif/src/Service/PaymentAuditContextFactory.php`

## 2. Decisió arquitectònica

La pantalla **no pot**:

- escriure directament a factures o pagaments legacy;
- decidir des del navegador si s'ha de crear factura;
- crear una segona factura quan ja existeix una factura SIF;
- convertir una fila de CSV TPV en un `CHARGE`;
- imputar silenciosament un excés a una factura;
- crear un segon `UUID_PAYMENT` per simular una reassignació;
- usar `IDPAG` com a clau universal de deduplicació.

La pantalla **ha de**:

1. resoldre identitat/origen;
2. consultar factura i estat econòmic al SIF;
3. mostrar explícitament si existeix factura SIF i si `EMESA_ABANS_COBRAMENT=1`;
4. enviar una comanda idempotent al SIF;
5. rellegir el SIF després del commit.

## 3. Flux final implementat o bloquejat de forma segura

| Escenari | Decisió |
| --- | --- |
| Existeix factura SIF | `registerPayment()` |
| `EMESA_ABANS_COBRAMENT=1` | **només** `registerPayment()` contra el mateix `UUID_FACTURA` |
| No existeix factura i correspon emetre | `issueInvoice()` amb bloc `payment` dins la mateixa operació; només des d'un esborrany fiscal server-side validat |
| TPV / Redsys | conciliació prèvia; el CSV no crea diners ni factura |
| Compensació / saldo | `CreditBalanceService` -> `COMPENSATION / COMPENSACIO` |
| Excés sobre pendent | bloqueig del registre normal i derivació UC-104 |
| Reassignació / repartiment | bloqueig del registre normal i derivació UC-105 |
| Pagament parcial / fraccionat | mateix `UUID_FACTURA`, nou `UUID_PAYMENT`, `INSTALLMENT_PAYMENT`, cronologia append-only |
| Reclamació | `CLAIM_PAYMENT` / UC-24 |
| Pack | `PACK_PAYMENT` quan la relació SIF permet classificar-lo |
| Regal | `GIFT_PAYMENT` |
| USOC | `USOC_PAYMENT` |
| Grup | `GROUP_PAYMENT` |
| Empresa / responsable | `COMPANY_PAYMENT` |

El navegador no construeix snapshots fiscals. Quan no hi ha factura, `ISSUE_AND_PAY` exigeix un `draft_id` server-side amb `invoice_payload`, actor, caducitat i prova `no_sif_invoice_confirmed=true`. **Els productors específics d'aquests drafts per curs/pack/regal/grup/USOC/empresa continuen pendents i s'han de construir a cada flux d'origen; la pantalla de pagaments no els pot inventar.**

## 4. Matriu DOCUMENTAT / IMPLEMENTAT / VERIFICAT / PENDENT

| Àrea / UC | DOCUMENTAT | IMPLEMENTAT a la branca | VERIFICAT | PENDENT |
| --- | --- | --- | --- | --- |
| UC-02 registrar cobrament | Sí | UI SIF, cerca SIF, `registerPayment`, auth, idempotència, auditoria terminal | proves de codi afegides; CI pendent | E2E preproducció |
| UC-22 transferència | Sí | via workspace + mètode `TRANSFERENCIA` | prova unitària de routing pendent CI | E2E i dades reals |
| UC-23 fracció | Sí | `INSTALLMENT_PAYMENT`, cronologia SIF | prova unitària afegida; CI pendent | E2E de múltiples fraccions |
| UC-24 reclamació | Sí | `CLAIM_PAYMENT` distingit | codi estàtic + CI pendent | correu/enllaç de reclamació fora d'aquesta pantalla |
| UC-25 fitxer TPV | Sí | parser intranet + reconciliador SIF + `reconciliation_run/item` | proves de frontera afegides; CI/E2E pendent | validar export TPV productiu exacte |
| UC-25a IDPAG | Sí | el model conserva IDPAG/DS_ORDER però **no** deduplica per IDPAG | contrast de codi fet | comparador universal UC-25a separat |
| UC-50 enllaç pagament | Sí | no és mutació d'aquesta pantalla | no aplicable | servei/pantalla `payment_link` segueix separat |
| UC-86 auditoria pagament | Sí | `registerPayment` i compensació passen per `PaymentActionGateway`; pagament inicial de factura genera events | CI pendent | ampliar cobertura a totes les consultes/diagnosis si s'exigeix event universal |
| UC-104 excés | Sí | detector i bloqueig fail-closed | prova unitària afegida; CI pendent | model executable de sobrant no assignat -> saldo/devolució |
| UC-105 reassignar/repartir | Sí | detector, UI i bloqueig fail-closed | prova unitària afegida; CI pendent | servei append-only de reassignació del mateix `UUID_PAYMENT` |
| Factura abans de pagar | Sí, UC-04 relacionat | badge UI + regla server-side que impedeix nova factura | prova de frontera afegida | E2E |
| Compensació | Sí, UC-06 relacionat | endpoint autenticat + `CreditBalanceService` + ledger | CI pendent | selector visual de saldos de l'alumne |
| Curs/pack/regal/grup/USOC/empresa | parcial segons UC d'origen | classificació de factura existent | CI pendent | builders server-side de `ISSUE_AND_PAY` quan no existeix factura |

## 5. BD i invariants monetaris

Es reutilitzen les taules SIF existents:

- `factura`
- `fact_rels`
- `payment_transaction`
- `payment_allocation`
- `credit_balance`
- `enrollment_fund_movement`
- `payment_action_event`
- `redsys_notifications`
- `reconciliation_run`
- `reconciliation_item`

Regles verificades al codi:

- `PaymentPayloadValidator` exigeix import positiu amb dos decimals;
- exigeix almenys una assignació;
- exigeix `SUM(allocations.amount) = payment.amount`;
- per tant, UC-104 **no** es pot resoldre fingint una assignació parcial: el sobrant requereix un model específic;
- la reassignació UC-105 no ha de crear un `CHARGE` nou.

## 6. Permisos i frontera HTTP

Les mutacions noves són POST-only i JSON, excepte la pujada de CSV multipart.

`SifInternalApiClient` firma les crides internes. Els endpoints SIF:

- validen HMAC i replay via `InternalApiAuthenticator`;
- exigeixen allowlist de rols;
- associen `actor_id` i `request_id`;
- no confien en rols o imports calculats pel navegador.

La intranet aplica sessió, same-origin i permís de `/alumnes/pagaments/` abans de mutar.

## 7. Idempotència

### Cobrament sobre factura existent

La UI genera un `command_id` UUIDv4 i el backend construeix:

`INTRANET|PAGAMENT|COMMAND:<uuid>`

El reintent amb la mateixa comanda reutilitza el moviment si el payload coincideix; un payload diferent amb la mateixa clau és conflicte.

### Emissió + cobrament inicial

La factura i el bloc `payment` entren al mateix `issueInvoice()`. `InvoiceService` crea factura + `payment_transaction/payment_allocation` dins la mateixa transacció i valida la reutilització del cobrament en reintents.

### Conciliació TPV

La clau és:

`TPV_RECONCILE|<SHA-256-fitxer>`

El mateix fitxer reutilitza el mateix `reconciliation_run`; el fitxer no emet ni cobra.

## 8. Auditoria

`api/payments/register.php` usa `PaymentActionGateway`:

1. `REQUESTED`;
2. mutació SIF;
3. terminal `SUCCEEDED` o `REUSED` dins la mateixa transacció;
4. `FAILED` si falla.

La compensació usa `LINK_COMPENSATION` sobre el mateix patró.

`api/factures/issue.php`, quan inclou `payment`, registra també la traça del pagament inicial i només escriu el terminal dins la transacció que crea/reutilitza factura + cobrament.

## 9. TPV / Redsys

El legacy comparava contra `web.factures` i escrivia `analisis-fitxer.txt`. Això queda retirat.

El flux nou:

1. calcula hash SHA-256 del fitxer;
2. parseja les 13 columnes conegudes del format legacy;
3. conserva `DS_ORDER` com string;
4. no usa `floatval` com a representació de persistència;
5. contrasta `redsys_notifications`;
6. comprova signatura validada i import;
7. contrasta `payment_transaction`;
8. contrasta `payment_allocation` i factura;
9. persisteix diagnosi per fila;
10. retorna `MATCHED`, `PENDING`, `CONFLICT` o `MISSING_SOURCE`.

Cap resultat crea automàticament un `CHARGE`.

### UC-25a

`IDPAG` continua sent **origen operatiu**, no clau universal de deduplicació. La mateixa referència pot ser compartida per operacions legítimes. La comprovació universal d'IDPAG repetits ha de continuar com a diagnosi separada que agrupa `DS_ORDER`, import, data, idempotència i assignacions; no s'ha declarat implementada en aquesta refactorització.

## 10. Interfície final de `/alumnes/pagaments/`

La cerca conserva DNI/NIF, codi regal i número de factura com a mecanismes de resolució, però la informació econòmica mostrada prové del SIF.

Per cada resultat es mostra:

- `Factura SIF existent: SÍ/NO`;
- `Emesa abans del cobrament: SÍ/NO`;
- total;
- cobrat/compensat;
- pendent;
- estat de cobrament;
- estat AEAT;
- variant de flux;
- cronologia dels moviments i assignacions.

Si no existeix factura SIF, la UI **no** ofereix un cobrament genèric. Explica que el flux d'origen ha de preparar l'emissió.

## 11. Seqüència FINAL

```mermaid
sequenceDiagram
    autonumber
    actor O as Operador
    participant UI as /alumnes/pagaments/
    participant A as Adaptador intranet
    participant SIF as API SIF
    participant DB as BD SIF

    O->>UI: Cerca DNI / regal / factura
    UI->>A: POST criteri
    A->>SIF: search invoices
    SIF->>DB: factura + fact_rels + estat
    DB-->>SIF: resultat
    SIF-->>UI: factures SIF

    alt factura existent
        UI->>SIF: viewInvoice(UUID)
        SIF->>DB: factura + payments + allocations
        DB-->>UI: estat econòmic real
        alt TPV / Redsys
            UI->>SIF: reconcile(file/hash)
            SIF->>DB: reconciliation_run/item
            Note over SIF,DB: no crea invoice/payment
        else excés
            UI-->>O: UC-104, bloqueig
        else reassignar/repartir
            UI-->>O: UC-105, bloqueig
        else compensació
            UI->>SIF: applyCredit()
            SIF->>DB: COMPENSATION + allocation + fund movement
        else cobrament/fracció/reclamació
            UI->>SIF: registerPayment()
            SIF->>DB: payment_transaction + payment_allocation + audit
        end
    else factura absent
        UI-->>O: no es pot cobrar genèricament
        Note over UI,SIF: el flux d'origen prepara snapshot/draft server-side
        O->>SIF: issueInvoice(payment)
        SIF->>DB: factura + cobrament inicial atòmic
    end
```

## 12. Estat que no es pot declarar tancat encara

### UC-104

La pantalla detecta i bloqueja l'excés. **Pendent**: servei que representi el sobrant real sense violar `SUM(allocations)=payment.amount`, i que permeti després devolució, saldo o decisió documentada.

### UC-105

La pantalla evita el patró incorrecte de crear un segon `CHARGE`. **Pendent**: servei que conservi el mateix `UUID_PAYMENT`, historial d'assignacions, motiu, actor, abans/després i `enrollment_fund_movement`.

### Emissió quan no hi ha factura

La frontera genèrica és segura i preparada per `issueInvoice(payment)`, però la pantalla no pot construir el snapshot fiscal. **Pendent**: adapters/builder de cada flux d'origen que generin el draft fiscal server-side.

### Entorn real

Fins que la suite CI i una prova a preproducció amb BD MySQL SIF no siguin verdes, aquests punts són **IMPLEMENTATS però no VERIFICATS en runtime productiu**.
