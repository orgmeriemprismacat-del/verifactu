# UC-029 — Crear saldo monetari

Auditoria i correccions locals del 27/10/2026 sobre `159745089`.
Encàrrec de la responsable: «audita i implementa el cas d'us 029».
Implementació reforçada; **UC completa encara parcial**. Sense desplegament.

## Contracte i fonts

Saldo de diners reals, diferent de la promoció JASOM. Crear no consumeix el
saldo a destinació ni crea un segon CHARGE o registre fiscal. Aplicar-lo és
UC-029a. Una data de revisió no és una caducitat.

Fonts contrastades: `AGENTS.md`, protocol i registre de decisions,
`DEC-USOC-JASOM-SALDOS-2026-10-15-01`, decisions de fraccionament,
fitxa històrica `documentacio-pendent-validacio/06-fitxes-funcionals/uc-029.md`
i UML històric `documentacio-pendent-validacio/07-uml-integrat/uc-029-crear-saldo.md`.
La fitxa històrica no s'ha sobreescrit ni promocionat com a contracte complet.

Consulta de PR obertes per UC-029: #1295 (UC-090) manté pendent l'executor
postcobrament, el consentiment/pagador acreditat i la composició fiscal.
Aquest treball no incorpora ni declara integrada aquesta branca.

## Auditoria i matriu de traçabilitat

| Requisit | Estat observat i canvi |
| --- | --- |
| Idempotència K/hash | Ja existent a `CreditBalanceService`; el servei transaccional composa amb els orquestradors. Ara `CreditBalanceActionService` rebutja una alta sense K dins el gateway i deixa REQUESTED/REJECTED. El servei de baix nivell conserva la compatibilitat opcional declarada a la migració 000033. |
| Auditoria | `CreditBalanceActionService` i `PaymentActionGateway` ja existien; la fitxa històrica els donava per pendents. REQUESTED i terminal correlacionats; èxit dins la transacció econòmica. No confondre context d'auditoria amb autorització de negoci. |
| No duplicar valor | `CREDIT_CREATE` i consum de fons en la mateixa transacció ja existien; provats alta, replay i rollback. |
| Dos pagadors d'una inscripció | Defecte reproduït: CREDIT_CREATE podia consumir FIFO d'una altra factura. Ara, quan s'indica factura origen, tota procedència ha de pertànyer a aquesta factura; les transferències es contrasten amb la factura de destinació. Procedència existent incompatible també es rebutja. |
| Imports exactes | Builder i CLI d'alta/previsualització reutilitzen `ManualCliMoneyAmount`: decimals exactes positius, màxim DECIMAL(12,2); sense arrodoniment de fraccions de cèntim, exponent, float, NaN/INF o overflow. |
| Identificadors | Es rebutgen valors no enters positius i overflow, en lloc de truncar-los. |
| Divisa/revisió | Una divisa explícita diferent d'EUR es rebutja; revisió és data real ISO, sense caducitat automàtica. |
| Consum parcial UC-029a | Corregit `PaymentRepository`: amb COMPENSATION/COMPENSACIO, PROVIDER_REF és UUID_CREDIT reutilitzable, no rebut bancari exclusiu. DS_ORDER/referència bancària mantenen protecció. |
| Baixa/canvi | `EnrollmentCancellationExecutionService` i `CourseChangeEconomicExecutionService` ja deriven claus des de petició/event i titular del snapshot autoritatiu. No s'han duplicat executors ni creat noves rutes. |
| Sense efecte fiscal nou | La creació no emet factura, rectificativa ni enviament AEAT. Els prerequisites fiscals pertanyen al procés de liquidació d'origen. |

## Recorregut executable

```mermaid
sequenceDiagram
    participant C as CLI o procés autoritzat
    participant A as CreditBalanceActionService
    participant G as PaymentActionGateway
    participant S as CreditBalanceService
    participant L as Ledger de fons
    C->>A: Context servidor i alta amb K
    A->>G: REQUESTED i transacció
    G->>S: createCreditInTransaction
    S->>S: Validació decimal i K/hash
    alt Alta amb inscripció origen
        S->>L: CREDIT_CREATE i procedència de factura
        L->>L: Locks i disponibilitat del lot
    end
    alt Tot vàlid
        G->>G: SUCCEEDED o REUSED i COMMIT
    else Validació o procedència incompatible
        G->>G: ROLLBACK i terminal d'error
    end
    G-->>C: UUID i estat o error explícit
```

Classes afectades: `CreditBalancePayloadBuilder` → `ManualCliMoneyAmount`;
`CreditBalanceActionService` → `PaymentActionGateway` → `CreditBalanceService`
→ `CreditBalanceRepository` + `EnrollmentFundMovementRepository`.
UC-029a continua reutilitzant `PaymentRepository`.

## Límits i feina pendent

- El crèdit genèric sense inscripció/factura encara és compatible amb el servei
  de baix nivell. No acredita un dret econòmic; no s'ha obert cap API d'alta.
- El filtre de factura separa lots comptables, però no prova identitat bancària
  ni representació. No equiparar automàticament receptor fiscal amb pagador real.
- Falta acreditar de punta a punta permisos/titular/dret i elecció del client
  en tots els canals, inclosos els consumidors postcobrament UC-090/#1295.
- Una K genèrica aportada pel caller no és prova d'una identitat de dret única;
  claus de baixa/canvi ja derivades no cobreixen tots els futurs productors.
- UI específica d'alta de saldo/previsualització/confirmació i consulta de revisió
  manual antiga: no completades per aquest lot. Els processos existents de
  baixa/canvi no equivalen a cobertura de totes les pantalles.
- Transfers amb prova de titular incompleta o procedència històrica incompatible
  exigeixen revisió; no reparar silenciosament el ledger.
- MySQL local seqüencial no acredita concurrència amb connexions simultànies,
  hosting, E2E ni validació fiscal dels expedients reals.

Estats: DOCUMENTAT localment; IMPLEMENTAT per les correccions descrites;
PROVAT segons [evidència](../../05-proves-i-evidencies/UC-029/2026-10-27.md);
VERIFICAT HOSTING no; DESPLEGAT no. No es declara tancada UC-029 completa.
