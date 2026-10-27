# UC-029a · Implementació del circuit Intranet–SIF

**Data:** 27/10/2026. **Baseline:** `159745089`. Desenvolupament completat al
checkout per al contracte vigent de compensació; no integrat a main ni desplegat.
Aquest tall supera els pendents d'implementació de pantalla, revisió i recuperació
que constaven a l'auditoria inicial de la mateixa data.

## Decisió i abast autoritzat

**ID:** DEC-UC029A-IMPLEMENTACIO-2026-10-27-01.
**Estat:** ACORDADA quant a l'encàrrec d'implementació.
**Aprovació:** responsable del projecte, instruccions «audita i implementa el cas
d'us uc-029a» i posteriorment «acaba la implementacio» en aquesta sessió.
**Motiu:** el servei base no tenia un recorregut Intranet disponible i revisable,
i la identificació incorrecta del crèdit com a rebut impedia ordres legítimes.

Es completa el contracte preexistent de titularitat, consum atòmic, revisió manual,
ordre idempotent, atribució quantitativa i auditoria. Es reutilitzen els serveis
SIF i l'ACL de pagaments. La pàgina dedicada no elimina el 503 del cobrament
UC-002 general, que té altres dependències. No s'importen les PR #1218/#1331.
L'alternativa descartada és activar tot el cobrament general per donar accés a
una sola operació. Aquesta decisió no autoritza desplegament, cessió entre titulars,
canvis fiscals, noves factures, pagaments bancaris o repartiment automàtic de grups.

Fonts: [registre canònic](../../../00-control/01-governanca/registre-decisions.md),
[protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md),
[contracte i auditoria](README.md), UC-006/086 i la fitxa històrica UC-029a.

## Comportament final

1. L'operador obre `/alumnes-compensacio-saldo.php`. Es refresquen sessió i rols
   amb les connexions canòniques WEB/INTRANET i s'exigeix permís d'edició de
   `/alumnes/pagaments/`. No n'hi ha prou amb tenir un rol a la sessió antiga.
2. Introdueix UUID de saldo, UUID de factura, import, data, observacions i, quan
   correspon, matrícula beneficiària. L'adaptador valida POST/JSON, origen i CSRF.
   La comanda i la seva K UUIDv4 les genera el servidor, no el navegador.
3. `preview_credit` usa el mateix endpoint signat i el mateix domini de compensació.
   Mostra titular/NIF, origen, factura d'origen, disponible, pendent, import, data,
   notes, matrícula i `review_after`. No crea pagaments, moviments de fons ni
   events LINK_COMPENSATION; l'autenticació conserva el seu journal de petició.
4. El servidor conserva un esborrany de sessió vinculat a l'actor. La revisió caduca
   als 15 minuts abans del primer intent; una ordre ja enviada no canvia ni caduca
   silenciosament. La confirmació mostra les dades revisades també després de
   recarregar. El titular diferent es rebutja; no es fabrica un consentiment.
5. Si `review_after` ha arribat, es requereix revisió expressa de l'operador. No es
   caduca ni es destrueix el saldo. L'acceptació queda al payload idempotent i al
   changeset auditat amb l'actor autenticat. La UI exigeix revisar totes les ordres.
6. La confirmació només porta l'ID de l'esborrany. Les dades econòmiques provenen
   de la sessió. Abans del dispatch es desa l'ordre exacta i es recupera el lock
   de sessió; si això falla, no s'envia la mutació. El SIF torna a bloquejar
   saldo/factura, valida titularitat, factura emesa activa, imports, destí i backing.
7. Un hash de la situació revisada bloqueja una ordre nova si el saldo o la factura
   han canviat. La comparació només s'aplica a escriptures noves: el reintent
   d'una compensació confirmada recupera el seu pagament encara que el disponible
   hagi canviat. La K i tot el payload es conserven en recuperar-la.
8. REQUESTED es persisteix abans de decidir; SUCCEEDED/REUSED es confirma amb
   l'operació econòmica. Rebuig/error no deixa un consum parcial. No es reclama
   UUID_CREDIT com a rebut extern; es conserven DS_ORDER i referències bancàries.
9. Una resposta perduda després del commit deixa UNCERTAIN. La UI bloqueja ordres
   noves i només permet reprendre l'original. L'ACK ha de coincidir en factura,
   saldo, K i UUID_PAYMENT vàlid. El reintent reutilitza el moviment confirmat.
10. Un rebuig tipificat del primer intent allibera la revisió sense declarar diners
    consumits. Si ja hi havia un resultat incert, un error posterior no prova que
    l'intent anterior fallés: es conserva l'ordre pendent. Només una confirmació
    acreditada permet preparar una altra compensació.

Una ordre és un import i un destí. Per a diverses matrícules s'executen ordres
independents, cadascuna amb K i atribució pròpies, sotmeses als límits globals.
No es replica l'import complet a N participants. El contracte intern històric
conserva destí opcional i K derivada; el nou canal sempre aporta K explícita.
No hi ha notificacions automàtiques noves ni efecte fiscal nou.

## Classes i estats

```mermaid
classDiagram
    Uc029aCompensationWorkflow --> SifInternalApiClient : preview / apply
    Uc029aCompensationWorkflow --> Uc002CreditApplicationInput : normalització
    Uc029aCompensationWorkflow --> SifPaymentCommandResult : validar ACK
    SifInternalApiClient --> CreditBalanceService : API HMAC
    PaymentActionGateway --> CreditBalanceService : mateixa transacció
    CreditBalanceService --> CreditBalancePayloadBuilder
    CreditBalanceService --> CreditBalanceRepository
    CreditBalanceService --> PaymentRepository
    CreditBalanceService --> EnrollmentFundMovementRepository
```

```mermaid
stateDiagram-v2
    [*] --> Dades
    Dades --> PREPARED : preview validat i ordre de servidor
    PREPARED --> Dades : tornar a revisar
    PREPARED --> UNCERTAIN : persistir ordre abans del dispatch
    UNCERTAIN --> CONFIRMED : ACK coincident o reús acreditat
    UNCERTAIN --> UNCERTAIN : timeout / ACK contradictori / error posterior
    UNCERTAIN --> REJECTED : rebuig inequívoc del primer intent
    REJECTED --> Dades : corregir dades
    CONFIRMED --> Dades : preparar una altra ordre
```

```mermaid
sequenceDiagram
    actor O as Operador
    participant UI as Pantalla Intranet
    participant W as Workflow i sessió
    participant S as API SIF i gateway
    participant DB as MySQL
    O->>UI: Revisar saldo, factura, import i destí
    UI->>W: POST prepare amb CSRF
    W->>S: HMAC preview_credit amb K de servidor
    S->>DB: Lectura bloquejada i comprovacions
    S-->>W: Dades revisables i hash del context
    W-->>UI: Esborrany vinculat a l'actor
    O->>UI: Confirmar revisió
    UI->>W: ID de l'esborrany
    W->>W: Desar UNCERTAIN abans del dispatch
    W->>S: Mateixa K i payload immutable
    S->>DB: REQUESTED; BEGIN; bloqueig i revalidació
    S->>DB: COMPENSATION, atribució, consum, terminal; COMMIT
    alt Resposta rebuda
        S-->>W: UUID_PAYMENT, saldo i K
        W-->>UI: CONFIRMED
    else Resposta perduda
        W-->>UI: UNCERTAIN; bloquejar ordre nova
        O->>UI: Reprendre després de recarregar
        UI->>W: Mateix ID
        W->>S: Mateixa K i dades
        S-->>W: REUSED amb UUID_PAYMENT original
        W-->>UI: CONFIRMED sense segon consum
    end
```

## Procedència, desplegabilitat i verificació

[Inventari específic de fonts i dependències](../../../intranet/config/uc029a-deployment-manifest.json).
Les fonts noves són pròpies del checkout; les dependències procedeixen de les
carpetes canòniques revisades, sense copiar `original/` o `codi-drive/`.
No hi ha taules ni migracions noves. Les fonts SIF modificades ja figuren al
manifest PAY existent; el nou paquet Intranet requereix la intranet base i els
seus connectors revisats, no només copiar la pàgina.

Punts d'entrada:

- UI: `intranet/alumnes-compensacio-saldo.php`.
- Adaptador: `intranet/ajax/alumnes/compensarSaldo.php`.
- API: `sif/public/api/credits/apply.php` amb `preview_credit` / `apply_credit`.
- Navegació preparada: enllaç al `Uc002PaymentPageView` existent.
- Configuració: credencials HMAC i URL SIF existents, rol de cobrament configurat,
  ACL d'edició de pagaments, orígens Intranet i connexions d'identitat de l'entorn.
  No s'han alterat secrets, flags, BD de hosting ni endpoints UC-002 bloquejats.

DOCUMENTAT i IMPLEMENTAT: sí, en checkout. PROVAT: PHP/MySQL/HTTP i Chromium locals.
VERIFICAT: evidència local, no hosting. INTEGRAT A MAIN: no acreditat.
DESPLEGAT: no. No hi ha una decisió fiscal pendent introduïda per aquest canvi;
les cessions entre titulars continuen rebutjades i les variants d'altres UC no
s'activen. El fallback d'identitat per nom dels crèdits antics és el preexistent.

[Evidència i ordres reproduïbles](../../05-proves-i-evidencies/UC-029a/2026-10-27-complet.md).
