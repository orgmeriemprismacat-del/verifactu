# UC-086 · Auditar accions sobre pagaments

**Integració autoritzada sobre el main nou:** [reconciliació UC-013, compensacions, manifest i proves](09-integracio-main-2026-10-26.md). La fotografia d’inactivitat del canvi de curs USOC del tall08 queda superada; la nova ruta està connectada a l’auditoria. Hosting i desplegament separats.

Revisió del 26/10/2026. **Desenvolupament UC-086 completat per al perímetre
operatiu PAY inventariat i provat localment; sense desplegament.**

[Tancament vigent, inventari, proves i límits](08-tancament-desenvolupament-2026-10-26.md).
Els dossiers 02–07 conserven els talls històrics; els seus pendents d'adopció
resolts queden SUPERATS PER dossier 08.

**Continuació implementada:** [workers, quarantena, USOC, CLI i exportacions](02-workers-exportacions-i-productors-2026-10-26.md). La cobertura i l'evidència d'aquesta continuació amplien el tall inicial documentat aquí; no són desplegament.
Decisió d'abast: **DEC-UC086-IMPLEMENTACIO-2026-10-26-01**, al
[registre canònic](../../../00-control/01-governanca/registre-decisions.md).
La [fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-086.md)
es conserva com a antecedent, amb les seves propostes funcionals pendents.

**Controls UC-002/023 resolts:** [revalidació i correcció del contracte textual](03-resolucio-controls-composicio-2026-10-26.md). Els dos errors estàtics informats al tall anterior han quedat superats amb proves negatives i MySQL.

**Canals USOC connectats:** [cobrament, consulta i reconciliació HTTP/CLI](04-canals-usoc-2026-10-26.md). El camí HTTP consumeix un intent iniciat abans del rol; cobrament i reconciliació posterior conserven commits separats. Tall USOC: 138 mètodes dirigits correctes, incloent 8 proves noves dels canals.

**Validacions HTTP auditades:** [registre genèric/bancari, crèdit i conciliació TPV](05-validacions-http-2026-10-26.md). Els nous rebutjos tenen REQUESTED i terminal vinculat, incloent metadades invàlides. Tall ampliat: 155 mètodes dirigits correctes; política del pilot i vetos econòmics preservats.

**Executors compostos connectats:** [canvi de curs i baixa](06-executors-compostos-2026-10-26.md). Les fases econòmiques HTTP participen explícitament en la transacció del gateway; també es reverteix la reconciliació prèvia de fons de la baixa si falta el terminal. Tall 06: 188 mètodes dirigits correctes, incloent 9 regressions noves.

## Contracte implementat

**Cancel·lacions USOC connectades:** [procés independent i devolucions atòmiques per pagador](07-cancellacions-usoc-2026-10-26.md). Tall 07: 224 mètodes dirigits correctes, incloent 6 proves noves; commits fiscals previs preservats, sense activació dels gates econòmics.

`PaymentActionGateway::run()` registra `REQUESTED` abans de començar el negoci.
El resultat terminal comparteix transacció amb la mutació. Una fallada del ledger
bloqueja o reverteix l'operació. `REUSED` documenta reús sense un nou cobrament;
`REJECTED` diferencia rebutjos SIF 401/403/404/409/422 dels errors tècnics `FAILED`.
Es rellança l'excepció original, sense copiar-ne el missatge a l'event.

El gateway refusa transaccions alienes sense tocar-les. `TransactionRunner`
comprova BEGIN/COMMIT i el repositori comprova `prepare()`/`execute()`, també en
mode PDO silenciós. Un comprovant buit del writer no es tracta com a èxit.
Cada fase té hora UTC amb microsegons. La factory conserva CLI, SIF_PANEL i
SCHEDULED_PROCESS. L'autorització continua als adaptadors i serveis del canal.

### Parelles exactes sense migració

Els nous `REQUESTED` del gateway porten `CHANGESET_JSON._uc086.version = 1`.
Els terminals porten, a més, `request_event_uuid` amb el UUID real retornat en
persistir aquell REQUESTED. No es modifica `CAUSATION_ID` ni es confonen dos
intents que comparteixen request/correlation IDs. El gateway substitueix qualsevol
valor aportat pel caller a l'espai reservat `_uc086`, conservant la resta del
changeset. No cal DDL nou i no s'editen les migracions aplicades.

## Reconciliació executable

```sh
php sif/scripts/reconcile-payment-actions.php --limit=100 --minimum-age-seconds=900
php sif/scripts/reconcile-payment-actions.php --limit=100 --minimum-age-seconds=900 --apply
```

Per defecte és només lectura. `--apply` crea exclusivament incidències i journal
als entorns local/development/test/preproduction; refusa escriptures a producció.
Un desplegament/planificació no queda autoritzat per l'existència d'aquest CLI.

`PaymentActionTraceRepository` pagina REQUESTED antics per ID. El report retorna
`next_after_id` i `has_more`; continuar amb `--after-id=<next_after_id>` i tornar
periòdicament a zero per revisar intents que abans eren recents o incomplets.
La gràcia és de 900 segons per defecte, configurable entre 60 segons i 30 dies;
no certifica que un procés antic hagi mort. Cada bucket es limita a 1.000 events;
un excés s'informa com a ambigu, sense consumir memòria sense límit.

| Classificació | Interpretació |
| --- | --- |
| COMPLETE | Un terminal amb vincle exacte a aquest REQUESTED i context coherent. |
| MISSING_TERMINAL | No s'observa terminal per aquest intent. Mai implica pagament fallit o no cobrat. |
| AMBIGUOUS | No es pot atribuir un únic terminal; requereix revisió. |
| LEGACY_MATCHED | Parella històrica única per context/família d'acció; no té la garantia del vincle v1. |

Abans d'escriure es rellegeix l'estat. Incidència i journal es confirmen junts,
amb clau estable `UC086|REQUEST:<UUID_EVENT>`. Reexecutar o executar dos
reconciliadors simultanis reutilitza la mateixa incidència. Un terminal que arribi
posteriorment no es fabrica ni elimina la incidència: la revisió segueix el
circuit existent. La detecció és una observació temporal, no un lock del procés
de negoci. Els reports només exposen UUID d'event, classificació, cursor i IDs
d'incidència; no retornen changesets, PII ni dades bancàries.

## Cobertura del codi revisada

| Ruta/component | Cobertura comprovada en aquest lot |
| --- | --- |
| API payments/register, bank-receipt, claim-payments/register, credits/apply | Consumidors previs del gateway; reben els controls i vincles nous. La suite exercita el servei de reclamació amb MySQL. |
| API payments/reconcile | HMAC/rol servidor; REQUESTED i terminal amb la mateixa transacció que `reconciliation_run`/items. Denegació i JSON invàlid autenticats queden REJECTED. Claus de conciliació de 140 caràcters no es trunquen a claus de pagament de 120. |
| API redsys/callback, camí canònic autenticat | Signatura i evidència signada durable precedeixen el gateway. Notificació, cua i terminal comparteixen commit. Reús, REVIEW i cua es distingeixen. No es copien sobres/signatures al changeset. |
| CLI process-manual-payment / process-claim-payment | Gateway amb actor de procés i UUID de petició nou per invocació; operació InTransaction, reús/conflicte sense segon CHARGE. |
| StudentEconomicReadService / API students/economics | Parella SEARCH incloent rebuig d'abast; conserva els VIEW per pagament i l'auditoria global UC-042. La resposta no s'allibera abans de persistir la traça. |
| Fraccionament manual API/CLI | `InstallmentPaymentAuditTrail` amb vincle exacte v1 per als nous intents, incloent reús i errors. El format històric continua classificat conservadorament. |
| API USOC view / reconcile / register_entity_payment i CLI reconcile-usoc-case | Parelles exactes i rebuig auditat; lectura protegida pel ledger, reconciliació atòmica i cobrament amb fase posterior recuperable. Proves físiques HTTP/HMAC/CLI/MySQL al dossier de canals USOC. |
| Redistribució/crèdit/refund via ActionService | Consumidors previs; no es canvien imports, propietat dels fons ni regles fiscals. |
| API canvi de curs economic_complete i baixa execute | Gateway sobre execució composta, estat i procedència; PARTIAL per revisió pendent, REUSED sense duplicació i rollback físic si falta el terminal. |

Les APIs continuen exigint les credencials i els rols ja configurats; aquest lot
no activa canals ni amplia permisos. Els camps interns de control d'auditoria
no s'afegeixen a la resposta comercial del callback o de la consulta econòmica.

## Proves reproduïbles

```sh
php sif/tests/run-payment-audit-tests.php
SIF_ENV=test php sif/tests/run-payment-audit-mysql.php
SIF_ENV=test php sif/tests/run-redsys-callback-review-tests.php
```

El segon i tercer runner requereixen `SIF_DB_DSN`, usuari i contrasenya d'una
**MySQL local prescindible `sif_test*`**. Usen les proteccions `TestDatabase`, lock
de suite i `fresh()`; reinicialitzen dades sintètiques, mai executar-los contra
una BD a conservar. Els nous tests també entren al runner general.

Proves executades amb PHP 8.4 i MySQL Community 8.4.13 en contenidors aïllats,
sense ports publicats ni serveis bancaris/AEAT/SMTP. Les 109 migracions del repo
s'han aplicat al nou esquema de prova. Evidència i límits de les execucions a
[evidencia-local-2026-10-26.json](evidencia-local-2026-10-26.json).

Cobreixen: parelles amb request IDs repetits, REQUESTED orfe no ocultat per un
altre reintent, incidència/journal idempotents, dos reconciliadors simultanis,
paginació, gràcia, ambigüitat antiga, rollback real de CHARGE/assignació/estat de
factura, rollback de notificació/cua Redsys, rollback de conciliació TPV,
CLI manual/reclamació, permisos, reús i HTTP local HMAC → SIF → MySQL.

## Seqüència del nucli i recuperació

```mermaid
sequenceDiagram
    participant C as Canal autoritzat
    participant G as PaymentActionGateway
    participant DB as SIF
    participant R as Reconciliador
    C->>G: run(context, operation)
    G->>DB: REQUESTED v1 (autocommit)
    DB-->>G: UUID_EVENT real
    G->>DB: BEGIN, negoci i terminal vinculat al UUID_EVENT
    alt Persistència correcta
        G->>DB: COMMIT comprovat
        G-->>C: Resultat
    else Excepció
        G->>DB: ROLLBACK si actiu
        G->>DB: Intent separat FAILED/REJECTED vinculat
        G-->>C: Excepció original
    end
    R->>DB: Buscar REQUESTED antics i classificar
    opt Falta terminal o parella ambigua i mode apply
        R->>DB: Incidència i journal idempotents, sense tocar diners/events
    end
```

## Límits de tancament

La continuació [workers, exportacions i productors](02-workers-exportacions-i-productors-2026-10-26.md)
substitueix el pendent anterior d'adopció al worker canònic, quarantena signada,
CLI d'entitat USOC i exportacions d'evidència UC-002/023. També cobreix els cinc
CLI Redsys directes i els CLI de crèdit, compensació, traspàs, reversió i devolució.

El [dossier 08](08-tancament-desenvolupament-2026-10-26.md) completa els pendents
d'adopció dels canals operatius revisats i aporta l'inventari de 66 entrades.
El control estàtic protegeix aquest inventari; no certifica qualsevol eina
històrica externa ni futurs consumidors.
No s'han executat proves de hosting DEV/PRE, Redsys real, AEAT, SMTP ni desplegament.
La traça no resol propostes fiscals/comercials pendents de la fitxa històrica.
**DOCUMENTAT / IMPLEMENTAT / PROVAT LOCALMENT** per a l'abast lliurat;
**VERIFICAT AL HOSTING / DESPLEGAT: NO**.
