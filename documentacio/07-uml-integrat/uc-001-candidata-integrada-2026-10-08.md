# UC-001 · Candidata integrada d'entrega — 2026-10-08

**Base:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`  
**Branca:** `integration/uc-001-delivery-candidate-2026-10-08`

Aquesta branca no substitueix ni fusiona automàticament els PR individuals. Serveix per demostrar que les correccions UC-001 es poden reconciliar en una única fotografia tècnica abans de tocar `main`.

## 1. Correccions integrades

| Troballa | PR origen | Estat a la candidata |
| --- | --- | --- |
| F-112 · doble mapper AEAT executable | #207 | **Integrat**: `InvoiceService` ja no executa `Service\\AeatFiscalMapper::sealAndMap()`; el mapper canònic és `FiscalSnapshotFactory -> Aeat\\FiscalMapper -> RegistrationSnapshot`. |
| F-107 · any fiscal = any acadèmic | #220 | **Integrat**: `FiscalYearResolver`, guard transversal a `InvoiceService`, builders i rectificatives separen any fiscal d'edició. |
| F-114 · coverage comercial entre claus/operacions | #225 | **Integrat**: cobertura bloquejada amb `FOR UPDATE` abans de `FiscalSequenceRepository::next()` quan existeix `uuid_operation`. |
| F-115 · cutover legacy només documentat | #226 | **Integrat**: preflight UC-001 i go/no-go de preproducció exigeixen guard de mutació llegada + consulta UC-007. |
| F-116 · CURS Redsys normal sense staging comercial | #230 | **Integrat**: operació/participant/línia per esdeveniment de pagament; retries reutilitzen intenció; fraccions post-reconciliació creen un nou event legítim. |
| F-117 · PACK Redsys sense staging comercial multillínia | #231 | **Integrat**: compra `IDPAG+ID_PACK`, payer i línies per ordinal; retry reutilitza DS_ORDER; worker materialitza totes les línies i el verifier exigeix evidència comercial. |
| F-118 · GRUP Redsys sense separació obligació/cobraments | #232 | **Integrat**: una operació/factura `GRUP_INVOICE+IDPAG`, línia per participant, primer callback emet i els següents registren UC-002; UC-004 compatible es reutilitza; coverage parcial/divergent falla tancat; verifier reforçat acredita parts/línies/links, saldo acumulat, registre fiscal/cua i projecció legacy; replay asíncron no duplica efectes. |
| F-119 · REGAL Redsys sense staging comercial previ | #238 | **Integrat**: `GIFT_PURCHASE` per `regal.ID` es crea abans de la intenció, transporta operació/línia fins al core, materialitza el link fiscal i després origina l'entitlement; retry pendent corregit amb `\\DateTimeImmutable`. |
| F-120 · USOC doble facturació sense coverage comercial separat | #239 | **Integrat**: dues obligacions independents `USOC_ALUMNE` i `USOC_ENTITAT`; cadascuna crea operació/línia pròpia abans de numerar i la pota alumne pot vincular-se a la intenció Redsys. El cutover web queda completat per F-122. |
| F-121 · manuals CURS/PACK/GRUP/REGAL bypassaven coverage comercial | candidata #229 | **Integrat**: els manuals reutilitzen els stagers dels mateixos fets comercials que Redsys, materialitzen línies abans de numerar i bloquegen intents cross-channel incompatibles. GRUP reutilitza factura existent via `PaymentService`. |
| F-122 · USOC web no congelava split/identitat abans de Redsys | #241 | **Integrat**: `course-intent.php` detecta `TIPUS_DESC=4`, resol `preu` + `descomptes TIPUS=4` server-side, stageja `USOC_ALUMNE`, congela base/alumna/entitat i retorna billing autoritatiu al checkout. |
| F-123 · `Passar pagaments` mantenia CSRF implícit i dos bypass GET legacy | #242 | **Integrat**: workspace POST/SIF exigeix CSRF de sessió, rol i same-origin; les dues mutacions GET antigues són `410 Gone` sense dependències ni side effects; preflight bloqueja desplegaments amb bypass. |

## 2. Pipeline final combinat

```text
caller/adaptador autoritzat
    -> InvoicePayloadValidator
    -> FiscalYearResolver
    -> TransactionRunner
       -> idempotency lock
       -> CommercialOperation coverage lock (si uuid_operation)
       -> FiscalSequenceRepository
       -> fiscal chain lock
       -> InvoiceRepository
          -> factura / factura_linia
          -> FiscalSnapshotFactory
          -> Aeat\FiscalMapper
          -> RegistrationSnapshot / RecordFactory
          -> factura_registres / factura_registre_control
          -> fiscal_queue
          -> fact_rels / operation_line_invoice_link
       -> commercial_operation.UUID_FACTURA
       -> payment inicial opcional
       -> operational_event / sif_audit_event
    -> resposta amb estats independents
```

El caller no pot seleccionar una seqüència fiscal d'un altre any ni aportar estructures AEAT natives.

## 3. Invariants combinades

Abans de numerar:

1. payload estructural i imports validats;
2. any fiscal = any d'expedició server-side en `Europe/Madrid`;
3. mateixa K reutilitza només payload equivalent;
4. si hi ha `uuid_operation`, l'origen comercial es bloqueja i ha d'estar lliure de cobertura fiscal;
5. només després es reserva número i cadena.

Durant la persistència:

6. `uuid_operation_line` ha de pertànyer a la mateixa operació;
7. `commercial_operation_line.NET_AMOUNT` ha de quadrar amb la línia fiscal;
8. snapshot fiscal i mapping AEAT es construeixen server-side;
9. payment inicial necessita `movement_date` estable;
10. auditories i projecció d'estats formen part de la mateixa transacció.

## 4. Històric

`HistoricalInvoiceMigrationService` queda fora del guard de “current fiscal year”.

La migració històrica preserva:
- número visible;
- sèrie;
- any i seqüència originals;
- data d'expedició original;
- estat `HISTORICAL / NO_VERIFACTU`.

No es renumeren factures antigues.

## 5. Cutover de la intranet

Per considerar preproducció candidata a GO:

```text
SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1
SIF_UC007_QUERY_ENABLED=1
```

El preflight i el go/no-go ho comproven explícitament.

Això no substitueix l'E2E: encara s'ha de demostrar en l'entorn que editar/anul·lar una factura governada pel SIF via endpoint llegat retorna 409 i que una fallada de consulta SIF no obre un bypass.

## 6. Proves incorporades a la candidata

La candidata conserva les proves de F-107 i afegeix les de F-112/F-114/F-116/F-117/F-118/F-119/F-120/F-121/F-122/F-123:

- PREPRODUCTION amb identitat AEAT completa -> snapshot/RegistroAlta server-side;
- any fiscal incompatible -> 422 sense consumir seqüència;
- canvi d'any Europe/Madrid;
- curs/pack/grup/regal/USOC acadèmic d'un any i factura fiscal d'un altre;
- rectificativa emesa en any posterior a l'original;
- mateixa operació + nova clau fiscal -> 409 abans de numerar;
- dues operacions diferents amb el mateix origen, una ja facturada -> 409 abans de numerar;
- preflight/go-no-go del cutover legacy;
- staging comercial CURS abans d'intent;
- retry del mateix estat pendent -> mateixa operació/intenció;
- callback ja rebut -> 409 fins reconciliació;
- nova fracció després d'avançar `PAGAMENT` -> nou event comercial;
- materialització `commercial_operation_line -> factura_linia` des del worker Redsys;
- PACK: staging `IDPAG+ID_PACK`, payer i línies per ordinal;
- PACK: retry adopta el DS_ORDER canònic i callback existent falla tancat;
- PACK: worker E2E materialitza totes les línies comercials;
- PACK: verifier falla si manca qualsevol link comercial;
- GRUP: una sola factura per `IDPAG` amb N cobraments Redsys;
- GRUP: retry del mateix `PAID_BEFORE` reutilitza intent i import divergent falla tancat;
- GRUP: `paid_before>0` abans de la primera factura SIF -> 409 + rollback;
- GRUP: després de la primera factura, cobraments posteriors passen per UC-002 sense nova seqüència fiscal;
- GRUP: projecció legacy acumulada és idempotent i fail-closed si el legacy va per davant;
- GRUP: verifier de preproducció comprova `GRUP_INVOICE`, 1 payer + N participants, cardinalitat snapshot/línies, links materialitzats, cobrament actual i saldo acumulat `paid_before + import`;
- GRUP: verifier exigeix 1 registre fiscal + 1 cua AEAT i projecció legacy coherent; accepta `SOURCE_CHANNEL=INTRANET` només per factura UC-004 `EMESA_ABANS_COBRAMENT=1`;
- GRUP: replay asíncron d'un cobrament parcial manté 1 factura, 1 payment, 1 registre fiscal, 1 cua AEAT i projecció legacy sense doble suma;
- GRUP + UC-004: coverage completa a una única factura compatible -> reutilització sense segon número fiscal;
- GRUP + UC-004: coverage parcial/múltiple/divergent -> 409 abans d'intent;
- GRUP: saldo net SIF i projecció legacy han de coincidir abans d'obrir una nova fracció;
- REGAL: staging `GIFT_PURCHASE` abans d'intent amb payer i línia comercial;
- REGAL: retry pendent reutilitza intent i DS_ORDER canònic, inclosa validació de caducitat;
- REGAL: worker E2E manté 1 factura, 1 payment, 1 operació i 1 entitlement en replay;
- REGAL: `operation_line_invoice_link` i `ORIGIN_UUID_OPERATION` de l'entitlement apunten a la mateixa compra;
- USOC alumne: operació `USOC_ALUMNE`, payer/participant, línia comercial, link fiscal i intent Redsys coherent;
- USOC entitat: operació separada `USOC_ENTITAT`, receptor explícit, participant alumne i línia/link propis;
- USOC E2E: exactament 2 factures, 2 operacions, 2 línies comercials i 2 links, sense col·lisió entre potes;
- manuals CURS/PACK/GRUP/REGAL: operació comercial compartida amb el canal web, links comercials complets, retry exacte i fencing davant intenció Redsys en vol;
- USOC web: split base/alumna/entitat derivat de `preu` + `descomptes TIPUS=4`, `A_PAGAR` reconciliat, intent `USOC_ALUMNE`, retry canònic i billing server-side;
- USOC web: import manipulat, descompte no validat, pagament reprès o preu ambigu -> fail closed abans de crear una nova intenció;
- Passar pagaments: token CSRF de sessió + `X-CSRF-Token`, autorització abans de mutació, endpoint actual/nova equivalent;
- Passar pagaments: els dos mutadors GET antics responen 410 i no carreguen sessió, BD ni mètodes legacy.

## 7. Estat de verificació

**Implementació combinada:** preparada en aquesta branca.

**CI:** no es pot considerar verificat encara. Al head actual de la candidata, `SIF checks`, `SIF PHP MySQL tests`, `UC-014 SIF course checks` i `UC-015 SIF pack checks` acaben en `failure`, però els jobs `php-and-sif-tests`, `sif-tests`, `uc014-tests` i `uc015-tests` retornen `steps=null`. És el mateix patró d'infraestructura observat en branques no relacionades. Classificació: **CI_BLOCKED / NO TEST EXECUTION EVIDENCE**. No és prova de regressió funcional, però tampoc permet marcar PASS.

## 8. Pendent real després d'aquesta candidata

1. Execució real de la suite PHP/MySQL sobre la candidata integrada.
2. Completar conciliació bancària/TPV i reassignació transversal (UC-22/23/25/56/105) sense crear moviments de diners des de l'anàlisi.
3. Definir la clau de coverage específica de cada família quan un mateix origen pugui generar obligacions fiscals legítimament diferents.
4. E2E de preproducció: emissió, reús, conflicte, AEAT, documents, cutover legacy i rollback.
5. Evidència externa AEAT/preproducció abans de producció.
6. Deutes Redsys adjacents (especialment fencing) al seu UC.

## 9. Criteri d'entrega

**DOCUMENTACIÓ:** reconciliada fins a la candidata 08/10.  
**CORE UC-001:** implementat a nivell de codi en la candidata.  
**VERIFICACIÓ:** pendent de CI executable i preproducció.  
**PRODUCCIÓ:** **NO-GO**.

Aquesta és la fotografia que s'ha de revisar abans de fusionar els PR individuals.
