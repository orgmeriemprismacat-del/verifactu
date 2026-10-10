# Auditoria i refactorització SIF de `/alumnes/pagaments/`

> **ESTAT HISTÒRIC — SUPERAT PER LA REVALIDACIÓ 2026-10-08.** Aquest document conserva les troballes del refactor del 04/10. Els “pendents” de draft sense factura, UC-104/105 i família fiscal són ara handoffs explícits fora de l’abast UC-002. El ledger per `ID_INSC`, `outcome` tipificat i auditoria de rebuigs autenticats s’han completat a `audit/uc-002-closeout-2026-10-07`. L’estat autoritatiu és [uc-002-registrar-cobrament-factura.md](uc-002-registrar-cobrament-factura.md) i [uc-002-auditoria-tracabilitat-2026-10-07.md](uc-002-auditoria-tracabilitat-2026-10-07.md).

Data: 2026-10-04  
Base auditada i resincronitzada: `main` @ `890a6b29eb023d73911c4133008df5f26ace6dd3`

## Decisió arquitectònica

La pantalla legacy deixa de ser font de veritat econòmica. `/alumnes/pagaments/` és un adaptador d'operador sobre el SIF:

1. resol l'origen/persona;
2. consulta factures i moviments al SIF;
3. mostra si existeix factura i si és `EMESA_ABANS_COBRAMENT`;
4. classifica l'acció;
5. executa una comanda idempotent SIF o deriva al UC específic;
6. rellegeix l'estat canònic.

Queda prohibit crear/modificar factures o pagaments directament a la BD legacy des d'aquesta pantalla.

## Flux final

| Escenari | Flux |
|---|---|
| Factura SIF existent | `PaymentService::registerPayment()` |
| `EMESA_ABANS_COBRAMENT=1` | només cobrament contra el mateix `UUID_FACTURA`; mai factura nova |
| No hi ha factura i correspon emetre | `InvoiceService::issueInvoice()` amb bloc `payment` dins la mateixa transacció/idempotència |
| TPV/Redsys | conciliació abans de qualsevol moviment; el CSV no crea diners |
| Compensació/saldo | `CreditBalanceService` + moviment/assignació específica |
| Excés | bloqueig de l'assignació normal i derivació UC-104 |
| Reassignació/repartiment | no crea un segon CHARGE; derivació UC-105 |
| Parcial/fraccionat | nou `UUID_PAYMENT`, mateixa factura, cronologia append-only |
| Reclamació | `CLAIM_PAYMENT` / UC-24 |
| Pack | `PACK_PAYMENT` |
| Regal | `GIFT_PAYMENT` |
| Grup | `GROUP_PAYMENT` |
| USOC | `USOC_PAYMENT` |
| Empresa/responsable | `COMPANY_PAYMENT` |

## Troballes contra main

### Legacy retirat com a arquitectura final

- `buscarInfomacioPagament.php` delegava en `Intranet::mostrarPagaments()` i construïa la situació econòmica amb consultes legacy.
- `mostrarModalInfoPag.php` delegava en `Intranet::mostrarModalInfoPag()`.
- `efectuarPagament.php` tenia una bifurcació per `SIF_INSTALLMENT_PAYMENT_ENFORCED`; fora del flag continuava cridant la mutació legacy.
- la branca SIF del mateix endpoint només admetia individual i exigia una factura prèvia, de manera que no cobria emissió+cobrament atòmic ni pack/grup/regal/USOC/empresa.
- `alumnes-pagaments.js` decidia massa lògica econòmica a partir de camps/HTML legacy.
- el TPV legacy no tenia un ledger SIF de conciliació persistent.

## BD i invariants

Font canònica reutilitzada:

- `factura`, `fact_rels`;
- `payment_transaction`, `payment_allocation`;
- `credit_balance`, `enrollment_fund_movement`;
- `payment_action_event`;
- `redsys_notifications`.

S'afegeix el ledger diagnòstic:

- `reconciliation_run`;
- `reconciliation_item`.

Aquest ledger no crea `payment_transaction`. El seu objectiu és conservar hash d'entrada, idempotència, actor, diferències i resolució.

## Idempotència i auditoria

Cobrament manual:
`INTRANET|PAGAMENT|COMMAND:<uuid>`.

Emissió + cobrament:
la factura i el bloc `payment` comparteixen la transacció d'`InvoiceService`; un reintent ha de trobar factura i pagament originals i validar el mateix payload.

TPV:
`TPV_RECONCILE|<sha256-fitxer>`.

UC-86:
les mutacions de cobrament passen per `PaymentActionGateway`, que registra `REQUESTED` i terminal `SUCCEEDED/REUSED/FAILED` amb actor/request/correlació.

## Permisos

- intranet: sessió + same-origin + permís d'edició de `/alumnes/pagaments/`;
- SIF: HMAC, protecció de replay i allowlist de rols;
- el navegador no pot aportar rols fiables ni construir snapshots fiscals.

## TPV / UC-25 i UC-25a

La conciliació:

1. calcula SHA-256 del fitxer;
2. normalitza files;
3. contrasta `redsys_notifications`;
4. valida coincidència d'import/estat;
5. contrasta `payment_transaction` i `payment_allocation`;
6. persisteix resultat per fila;
7. retorna `MATCHED`, `PENDING`, `CONFLICT` o `MISSING_SOURCE`.

`IDPAG` es conserva com a dada d'origen; no s'utilitza com a clau universal de deduplicació. UC-25a continua requerint la diagnosi transversal específica de duplicats.

## Matriu DOCUMENTAT / IMPLEMENTAT / VERIFICAT / PENDENT

| Àrea | DOCUMENTAT | IMPLEMENTAT | VERIFICAT | PENDENT |
|---|---|---|---|---|
| UC-02 cobrament | sí | registre SIF + pantalla adaptadora | proves de codi incloses; CI per executar | E2E preproducció |
| UC-22 transferència | sí | ruta de pagament existent | estàtic | E2E |
| UC-23 fraccionat | sí | mateixa factura + assignació específica + resolució/selecció explícita d'inscripció | contractes/unitaris inclosos; CI pendent d'execució real | E2E multifracció |
| UC-24 reclamació | sí | variant `CLAIM_PAYMENT` | estàtic | validar flux complet de reclamació |
| UC-25 TPV | sí | reconciliador i ledger diagnòstic | proves a executar | validar mostra representativa/sanititzada en test o preproducció; no usar dades productives reals per al tancament |
| UC-25a | sí | conserva IDPAG/DS_ORDER sense dedupe destructiva | estàtic | diagnosi universal específica |
| UC-50 enllaç | sí | separat de la mutació de cobrament | n/a | integrar CTA quan pertoqui |
| UC-86 auditoria | sí | `PaymentActionGateway` al registre genèric | proves a executar | E2E |
| UC-104 excés | sí | detecció UI + bloqueig transaccional sota `FOR UPDATE` abans de crear el cobrament | unitari/integració inclosos; CI pendent d'execució real | servei executable de decisió del sobrant si encara no existeix al flux d'origen |
| UC-105 reassignació | sí | detecció i bloqueig fail-closed | unitari workspace | orquestrador append-only complet |
| factura abans de cobrament | sí | projecció explícita + només cobrament contra factura existent | estàtic | E2E |
| compensació/saldo | sí | endpoint cap a `CreditBalanceService` + aïllament per titular fiscal | proves d'aïllament afegides; CI pendent d'execució real | selector/UX de saldo complet |
| emissió + cobrament | sí | usa endpoint d'emissió SIF existent amb `payment` atòmic | `InvoiceService` ja té proves | productors server-side de draft per tots els orígens |

## Enduriments detectats en la revisió manual posterior

- **Data local del cobrament**: la UI ja no usa `toISOString()`; evita enviar el dia UTC anterior durant la franja nocturna local.
- **Rectificatives**: es preserven totals signats i es consumeixen `resolved_relations` per no perdre la vinculació amb inscripcions/packs de l'original.
- **Família fiscal**: una original amb `ESTAT_FACTURA=RECTIFIED` o una factura `R*` queda bloquejada per a CHARGE/COMPENSATION aïllat. El cobrament s'ha de resoldre amb situació econòmica consolidada; no es pot usar el total antic de l'original.
- **UC-104 concurrent**: el pendent es recalcula dins la mateixa transacció i amb bloqueig de factura; dos cobraments simultanis no poden superar silenciosament el pendent.
- **UC-23**: el fraccionament exigeix una `inscription_id` resolta. Si hi ha múltiples inscripcions la UI obliga a seleccionar-ne una; si no se'n pot resoldre cap, desactiva el fraccionament.
- **Saldo/crèdit**: una compensació no pot consumir un `credit_balance` d'un titular fiscal diferent del receptor de la factura.
- **URLs internes**: els endpoints de pagament derivats conserven el prefix real del desplegament (per exemple `/sif/public`) i no redueixen la URL accidentalment a `https://host/api/...`.
- **CI**: els intents de GitHub Actions del 2026-10-05 han fallat abans d'executar cap step (`step_count=0`); per això aquestes comprovacions consten com a revisió estàtica/proves afegides, no com a runtime verificat.

### Pendent funcional que continua explícit

- construir els productors server-side de draft per a `issueInvoice(payment)` quan encara no existeix factura;
- implementar l'orquestrador executable complet d'UC-104 i UC-105;
- calcular/exposar una situació econòmica **consolidada de família fiscal** per permetre, quan pertoqui, cobrar correctament després d'una rectificació en lloc de limitar-se al bloqueig fail-closed;
- validar el parser de conciliació contra CSV TPV productiu real (capçalera, variants i semàntica de devolucions);
- completar el selector/UX de saldo disponible en lloc d'introduir manualment l'UUID del crèdit.

## Diagrama final

```mermaid
sequenceDiagram
    autonumber
    actor O as Operador
    participant UI as /alumnes/pagaments/
    participant IA as Adaptador intranet
    participant SIF as API SIF
    participant DB as BD SIF

    O->>UI: Cerca DNI/regal/factura
    UI->>IA: criteri
    IA->>SIF: query invoices
    SIF->>DB: factura + fact_rels
    DB-->>SIF: resultats
    SIF-->>UI: estat canònic

    alt factura existent
        UI->>SIF: view(UUID)
        SIF->>DB: factura + payments + allocations
        DB-->>UI: total/cobrat/pendent
        alt TPV/Redsys
            UI->>SIF: reconcile(hash, rows)
            SIF->>DB: reconciliation_run/item
        else excés
            UI-->>O: UC-104
        else reassignar/repartir
            UI-->>O: UC-105
        else compensació
            UI->>SIF: applyCredit
            SIF->>DB: compensation + allocation + fund movement
        else cobrament/fracció/reclamació
            UI->>SIF: registerPayment
            SIF->>DB: payment_transaction + allocation + audit
        end
    else no hi ha factura
        Note over UI,SIF: snapshot fiscal només server-side
        UI->>SIF: issueInvoice(payment)
        SIF->>DB: factura + cobrament inicial atòmics
    end
```

## Límit de tancament

No es marca com a VERIFICAT en runtime fins que CI sigui verd i es faci prova MySQL/preproducció. UC-104 i UC-105 només es poden declarar tancats quan el seu orquestrador específic sigui executable; la pantalla no ha de simular-los amb un cobrament normal.
