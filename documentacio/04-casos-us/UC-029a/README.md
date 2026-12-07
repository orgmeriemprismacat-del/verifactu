# UC-029a · Aplicar compensació

[Integració autoritzada, PR #1351 i proves sobre main reconciliat](03-integracio-main-2026-10-27.md). Els estats sense commit/main següents corresponen al tall inicial.

Auditoria i correccions del 27/10/2026 sobre baseline `159745089`.
**IMPLEMENTACIÓ COMPLETADA I PROVADA LOCALMENT, amb circuit Intranet–SIF. No desplegat.**

[Contracte final, revisió de pantalla, recuperació i UML](02-implementacio-completa-2026-10-27.md). Aquest document conserva també les troballes del tall inicial.

## Contracte vigent i fonts

Consumir saldo preexistent per pagar parcialment o totalment una factura pendent,
amb `COMPENSATION`/`COMPENSACIO`. Cap ingrés bancari nou ni nova factura fiscal.
Saldo, factura, pagament, assignació i, quan es declara destí, ledger d'inscripció
participen de la mateixa transacció. Un reintent conserva UUID_PAYMENT; dues
ordres diferents poden aplicar el mateix import si hi ha saldo i deute.

Fonts: [fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-029a.md),
[UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-029a-aplicar-compensacio.md),
[protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md),
[registre](../../../00-control/01-governanca/registre-decisions.md),
[traça/fraccionament](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md)
i UC-006/UC-086. La implementació corregeix el contracte existent; no aprova
cessions de saldo, nous criteris fiscals o activacions.

## Auditoria reconciliada

| Requisit / troballa | Codi actual i resultat |
| --- | --- |
| Identitat, rol i auditoria | `api/credits/apply.php`: HMAC, rols configurats, `PaymentActionGateway` i operació dins la seva transacció. Ja existia; la fitxa de 04/10 era desfasada. |
| Titularitat | `CreditBalanceService::assertCreditHolderMatchesInvoice`: NIF normalitzat, origen fiscal si manca NIF i fallback de nom. Ja existia. No acredita consentiment de tercers. |
| Locks, límits, idempotència | Bloqueig saldo/factura, hash de payload, límits de disponible/deute i reús sense segon consum. |
| Dues ordres del mateix saldo | **Defecte reproduït i corregit:** `PaymentRepository` reclamava UUID_CREDIT com a rebut extern únic i rebutjava la segona ordre. Ara COMPENSATION/COMPENSACIO conserva PROVIDER_REF com a procedència sense reclamar-lo com a rebut. DS_ORDER i referències bancàries mantenen les seves proteccions. |
| Identitat d'ordre HTTP | L'endpoint exigeix K explícita amb el validador canònic (1–120 caràcters). El fallback històric continua només per als callers interns. |
| Imports | El builder de compensació usa `StrictMoneyCents`, sense arrodoniment: enter/string decimal positiu, màxim DECIMAL(12,2). Floats, notació científica i més de dos decimals es rebutgen. Consum del saldo en cèntims enters. |
| Inscripció destí | Tots tres àlies rebutgen decimals, exponencials, booleans, arrays i desbordament. El ledger valida la línia i el backing CREDIT_CREATE. |
| Metadades | Els camps textuals del builder rebutgen tipus no string amb 422, sense coerció a "Array" o "1". |
| Reús posterior a B | Reintent d'A retorna UUID_PAYMENT_A i saldo **actual**, no snapshot del saldo després d'A. |
| Proves històriques | Reconciliació del ledger executada dins transacció; conflicte funcional espera REJECTED segons UC-086, no FAILED. No es relaxen les proteccions productives. |

## Flux executable i components

```mermaid
sequenceDiagram
    actor O as Operador
    participant A as API signada
    participant G as PaymentActionGateway
    participant S as CreditBalanceService
    participant DB as MySQL
    O->>A: Ordre amb K, saldo, factura, import i destí opcional
    A->>A: Autenticar HMAC
    A->>G: Context d'actor i petició
    G->>DB: REQUESTED durable
    G->>DB: BEGIN
    G->>A: Validar rol, contracte i K explícita
    A->>S: applyCreditByUuidInTransaction
    S->>DB: Bloquejar saldo i factura
    S->>S: Validar titularitat i dades exactes
    alt Mateixa K i payload equivalent
        S->>DB: Recuperar pagament sense nou consum
    else Ordre nova
        S->>DB: Verificar saldo/deute i crear COMPENSATION
        S->>DB: Ledger destí i consum del saldo
    end
    G->>DB: SUCCEEDED o REUSED i COMMIT conjunt
    G-->>O: UUIDs i saldo actual
    Note over G,DB: Rebuig/error: ROLLBACK econòmic i terminal REJECTED/FAILED
```

```mermaid
classDiagram
    PaymentActionGateway --> CreditBalanceService : transacció compartida
    CreditBalanceService --> CreditBalancePayloadBuilder : dades exactes
    CreditBalanceService --> CreditBalanceRepository : locks i consum
    CreditBalanceService --> ManualPaymentInvoiceRepository : factura i titular
    CreditBalanceService --> PaymentRepository : idempotència i moviment
    CreditBalanceService --> EnrollmentFundMovementRepository : backing i destí
    CreditBalancePayloadBuilder --> StrictMoneyCents
```

## Estat final i fronteres

El tall inicial deixava pendent la pantalla Intranet, la revisió de saldos antics,
l'acotació de l'assignació i la concurrència. **SUPERAT PER** la
[implementació final](02-implementacio-completa-2026-10-27.md): pàgina dedicada,
workflow de sessió, revisió expressa, assignació pública CREDIT_COMPENSATION,
recuperació després d'ACK perdut i proves concurrents amb dues sessions MySQL.

El 503 del cobrament UC-002 general continua al seu front independent; no bloqueja
el circuit específic UC-029a. No s'han importat les PR #1218/#1331 ni s'han donat
per integrades. La cessió entre titulars es rebutja i el repartiment automàtic de
grups no forma part d'aquest contracte. Cada ordre amb destí registra el seu
import i matrícula; no atribueix el saldo complet a tots els participants.

Continuen separades la implementació, la integració a main i la verificació de
configuració/grants/dades reals al hosting. No hi ha desplegament ni notificacions
noves. El guard de titularitat per nom en crèdits antics és el preexistent.

## Proves i estat de lliurament

Runner reproduïble: `php sif/tests/run-uc029a-tests.php`, amb SIF_ENV=test i
MySQL local dedicat `sif_test*`. Pren el lock de suite i executa cada fitxer en
un procés separat; buida només les fixtures d'aquesta BD de proves.

[Evidència final del 27/10/2026](../../05-proves-i-evidencies/UC-029a/2026-10-27-complet.md).
DOCUMENTAT: sí. IMPLEMENTAT: checkout de treball. PROVAT: PHP/MySQL/HTTP local.
VERIFICAT AL HOSTING: no. INTEGRAT A MAIN: no acreditat. DESPLEGAT: no.
