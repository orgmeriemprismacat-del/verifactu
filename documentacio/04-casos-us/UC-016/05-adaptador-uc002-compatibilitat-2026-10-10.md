# UC-016 — Adaptador pur del pla de fraccions al contracte UC-002 (10/10/2026)

**Estat: IMPLEMENTAT COM A PEÇA PURA / PROVAT PHP LOCAL / NO CONNECTAT / NO-GO PERSISTÈNCIA, WORKER, PREPRODUCCIÓ I PRODUCCIÓ.**

**Base de creació:** `main@0b7fa1800b36ffb9d112b3254fe3e1d447ab2681`. Aquesta branca `feat/uc-016-enrollment-payload-adapter-2026-10-10` no porta els fitxers de #407 ni modifica els de #215, Redsys, web o `original/`. El paquet principal de fitxa i UML s'ha integrat via [#394](https://github.com/orgmeriemprismacat-del/verifactu/pull/394), i l'auditoria transversal via [#436](https://github.com/orgmeriemprismacat-del/verifactu/pull/436).

## 1. Punt exacte d'integració pendent P07

A `main`, `sif/src/Service/RedsysGroupInvoiceService.php:71-193` (blob `9e9b58d747de0c310900f050162f7bd9370cbbcf`) registra la primera factura i els cobraments posteriors, però **no persisteix moviments EXTERNAL_ALLOCATION per inscripció**.

La PR [#407](https://github.com/orgmeriemprismacat-del/verifactu/pull/407) aporta `GroupPaymentAllocationPlanner::plan($invoiceLines, $paidBefore, $paidAfter)` i retorna deltes positius amb `id_insc`, `amount`, `attributed_before`, `attributed_after`.

La PR [#215](https://github.com/orgmeriemprismacat-del/verifactu/pull/215) desenvolupa `PaymentEnrollmentFundAllocationService::allocate()` (blob `0caa8da6ee34a3c79be6334d55d3a6dd2bde52e5`, `:60-199`), que espera `paymentPayload['enrollment_allocations']` amb files `uuid_factura`, `id_insc`, `amount`, `order` i un `UUID_PAYMENT` real. `normalizePlan()` (`:203-282`) valida el format; les rutines de persistència i reús resideixen al repositori UC-002. **La #215 continua en draft; no copiar aquest servei a la UC-016.**

## 2. Fitxers nous i frontera

| Fitxer | Funció | Git blob verificat |
|---|---|---|
| `sif/src/Service/GroupPaymentAllocationPayloadAdapter.php` | `adapt(string $uuidFactura, array $plan): array`, únicament transforma el pla pur en files del contracte UC-002 | `85d117d15a24e45e1cc87167eb637b0eab568d84` |
| `sif/tests/run-uc016-group-payload-adapter-tests.php` | 15 proves sense BD | `fc3d67726e91f53099b69513c39603427bc99f0a` |

La classe valida també el format UUID fiscal de 36 caràcters (8-4-4-4-12) i rebutja imports no decimals exactes, interval no creixent, `payment_amount=0`, sobrepagament, IDs invàlids/duplicats/desordenats, deltes participants incongruents i divergència de sumes. Les files de retorn es poden utilitzar **com a candidat** per a `enrollment_allocations`; no es creen `UUID_PAYMENT`, moviments, drets de reemborsament ni propietaris de fons.

**Font de dades obligatòria del futur consumidor:** factura/línies fiscals congelades, imports acumulats de pagaments SIF confirmats, identificador `UUID_FACTURA` verificat, mateixa transacció i origen/creditor resolt. Aquest adaptador **no** certifica aquests requisits i mai no ha de consumir POST d'import com a font fiable.

## 3. Evidència executada en PHP 8.4.24

- `php -l` dels dos fitxers: **2/2 PASS**.
- `php sif/tests/run-uc016-group-payload-adapter-tests.php`: **15 PASS / 0 FAIL / exit 0**.
- SHA-256 exacte de sortida: `f348a73e86ebf90a21e3515c5ae81fbc657811838e320d9baedb13b0ae99cd2f`.
- Amb la còpia de `GroupPaymentAllocationPlanner.php` de #407 (Git blob `f68b507afe64b0cf991944999ed808514d5600b1`), una prova de composició local sobre membres 801/802 (100/100 €) ha retornat **PASS**: primera fracció 80 € → una fila UC-002 de 80 €; segona fracció 120 € → dues files UC-002 de 20 € i 100 €. Cap crida a BD.
- L'entorn de la reexecució retorna `PDO::getAvailableDrivers() = []`; **cap prova MySQL/CI/E2E** ni índex idempotent ha estat executada.

Els 15 casos cobreixen primers i segons cobraments, replay pur, import total fals, camp absent, interval regressiu, delta zero, mismatch per membre, IDs repetits i desordenats, decimals i floats, ID invàlid, UUID de factura buit/amb espais/malformat i suma diferent del pagament.

## 4. Seqüència FINAL candidata P07 — expressament NO implementada a main

```mermaid
sequenceDiagram
    actor Redsys
    participant Worker as RedsysCallbackWorker (UC-003)
    participant Group as RedsysGroupInvoiceService
    participant Payment as PaymentService (UC-002)
    participant Planner as GroupPaymentAllocationPlanner (#407)
    participant Adapter as GroupPaymentAllocationPayloadAdapter (aquesta PR)
    participant Attribution as PaymentEnrollmentFundAllocationService (#215)
    participant DB as SIF MySQL
    Redsys-->>Worker: callback signat i validat (DS_ORDER)
    Worker->>Group: route GRUP, idempotency i fencing
    Group->>DB: lock operació, factura i totals pagaments
    Group->>Planner: plan(línies congelades, paid_before, paid_after)
    Planner-->>Group: deltes per ID_INSC
    Group->>Adapter: adapt(UUID_FACTURA, pla)
    Adapter-->>Group: enrollment_allocations
    Group->>Payment: registrar cobrament CHARGE amb pla validat
    Payment->>DB: INSERT/reuse payment_transaction i payment_allocation
    Payment->>Attribution: afterPersist en LA MATEIXA transacció
    Attribution->>DB: lock+insert/reuse enrollment_fund_movement
    DB-->>Group: commit o rollback complet
```

Aquest diagrama mostra el **contracte FINAL**, no crides en execució avui. El primer callback és actualment responsable de crear la factura amb `InvoiceService`; cal provar **també** la inserció d'atribucions en aquest primer cobrament. La seqüència de recuperació del sync legacy entre dues BDs és independent, amb reintents i incidència.

## 5. Gates abans de connectar i fusionar codi funcional

| Gate | Condició | Estat |
|---|---|---|
| P07-G1 | Política d'ordre de repartiment, participants a 0 €, creditor i refunds aprovada | PENDENT |
| P07-G2 | Reconciliar implementació definitiva #215 i #407 amb main sense duplicació de `EnrollmentFundMovementRepository` ni `PaymentService` | PENDENT |
| P07-G3 | Factura inicial i pagaments següents amb exactament un `UUID_FACTURA` i un moviment idempotent per `UUID_PAYMENT/UUID_FACTURA/ID_INSC` | PENDENT MySQL |
| P07-G4 | Reentrades callback/worker amb #293/#340 i corrupció de snapshot, rollback/commit atòmic | PENDENT MySQL+worker |
| P07-G5 | Reemborsaments parcials i baixes UC-016B via UC-027/072, sense disposar fons d'un altre creditor | PENDENT |
| P07-G6 | PHP suite completa, CI, navegador/rols, preproducció i estat desplegat | NO VERIFICAT |

**Decisió:** deixar aquesta PR en **DRAFT**, sense tocar `RedsysGroupInvoiceService`, `PaymentService`, `EnrollmentFundMovementRepository`, scripts Redsys, flags de cutover ni SQL fins que es validin contracte i comportament transaccional. No desplegar.

## 6. CI GitHub — execució remota no acreditada

Després de crear la PR, GitHub Actions ha registrat **set workflows** sobre el HEAD `a52ff60fc297719ea9bb04a8db61b77405bc8135`, tots `completed/failure`: `UC-004 SIF secure flow checks` (38021270526), `UC-014 SIF course checks` (38021270528), `UC-015 SIF pack checks` (38021270540), `SIF checks` (38021270548), `UC-111 integration verification` (38021270547), `UC-006 SIF economic flow checks` (38021270554), `SIF PHP MySQL tests` (38021270555).

Els jobs recuperats estan tots com a `failure`, però els tres inspeccionats (114122574311, 114122574121, 114122573937) retornen **`steps=[]`** i GitHub nega els logs amb `404 BlobNotFound`. Les execucions de `SIF checks` i `SIF PHP MySQL tests` han passat de `run_started_at=2026-10-10T03:38:23Z` a un registre final de `03:38:26Z`/`03:38:27Z`; sense passos no es pot atribuir el resultat a una línia PHP concreta ni demostrar la causa de l'error. **Estat correcte: CI FALLIT / CAUSA NO DETERMINADA / NO VERIFICAT FUNCIONALMENT.** No reetiquetar com a PASS ni com a defecte funcional demostrat.

Aquesta evidència **és diferent** de les 15 proves PHP locals sobre blobs exactes. Cap condició de GO, merge funcional ni desplegament queda satisfeta per les proves locals.

## 7. Doble camí del cobrament: evidència P0 revalidada el 10/10/2026

Aquest apartat concreta el **gate de connexió** de l'adaptador, no l'activa. Font: blobs reconsultats de `main` mentre altres UC continuaven treballant; el SHA del blob és més estable que el HEAD global.

| Camí | Entrada real / blob main | Escriptura real | Punt atòmic CANDIDAT, encara no connectat |
|---|---|---|---|
| Primer cobrament + emissió | `RedsysGroupInvoiceService::issueOrRegisterPayment()`, `sif/src/Service/RedsysGroupInvoiceService.php:71-120`, blob `9e9b58d747de0c310900f050162f7bd9370cbbcf` | `InvoiceService::issueInvoice($payload)`; `createInitialPaymentIfPresent()` crida **directament** `PaymentRepository::createPayment()` a `sif/src/Service/InvoiceService.php:227-245`, blob `4aeade7dd04290d1cb8fd815e40679f7f05cb52d` | `InvoiceService::issueInvoice($payload, $beforeCommit)`, callback en la mateixa transacció, amb `uuid_factura` i `uuid_payment` ja creats |
| Segon cobrament i següents | `RedsysGroupInvoiceService::registerFollowUpPayment()`, `:121-193`, mateix blob | `PaymentService::registerPayment($payload)`, `sif/src/Service/PaymentService.php:20`, blob `5cc1bee0a6910bd9c0ba4c3a3daec10208119093` | `PaymentService::registerPayment($payload, $afterPersist)`; `finalizeResult()` invoca el hook dins del `TransactionRunner` |

La comprovació del primer camí confirma que la **creació del payment precedeix** `runBeforeCommit()` en `InvoiceService::createOrReuseInvoice()` (`:79-130`). Aquest hook es torna a cridar quan `findByIdempotencyKey()` retorna factura anterior i quan es reutilitza després d'un conflicte d'unicitat (`:291-312`), amb recuperació del `UUID_PAYMENT` original a `:340-385`. Aquesta propietat permet dissenyar replay **idempotent**, però no prova que el futur coordinador faci la verificació amb MySQL.

**P0 més concret:** avui `RedsysGroupInvoiceService` no passa el callback a cap dels dos mètodes i `InvoiceService::buildInitialPaymentPayload()` (`:248-270`) només serialitza la `payment_allocation` per factura, no l'atribució per `ID_INSC`. Per tant, afegir únicament `enrollment_allocations` al cobrament posterior deixa el primer CHARGE sense moviments `EXTERNAL_ALLOCATION`. Cal resoldre **tots dos** camins en la mateixa integració segura i provar també el replay de factura abans de donar P07 per tancat.

### Contracte persistent a reutilitzar

- Base DDL ja versionada, **no recrear cap taula**: `sif/database/migrations/2026_09_30_000030_add_enrollment_fund_movement.sql`, blob `33d0ea03d945dd792af903d9942ab63b8eed43a1`. Defineix `enrollment_fund_movement`, índex únic `IDEMPOTENCY_KEY`, claus externes de `UUID_PAYMENT`, `UUID_FACTURA`, `ID_FACTURA_LINIA` i `IMPORT DECIMAL(12,2) > 0`. La migració `2026_10_04_000034_extend_enrollment_fund_exits.sql`, blob `1b22f3b99328257369e4fafc398e3125ad34c9b1`, amplia les sortides de fons. **DDL al repositori no equival a migració aplicada a cap entorn.**
- La PR #215 conté `PaymentEnrollmentFundAllocationService` blob `0caa8da6ee34a3c79be6334d55d3a6dd2bde52e5` i `EnrollmentFundMovementRepository` ampliat blob `26636d1d8bc484cd734c0368139968b88fc22744`; no tractar-los com a `main` fins merge verificat. El repositori a `main`, blob `0f8198c55fba6c43c745ae6a8be8ffb7164d8eb8`, té `insertOrReuseExternalAllocation` però no les consultes de reús/reconciliació de #215.
- Invariant atòmic abans de commit: `sum(enrollment_allocations per UUID_PAYMENT)=payment_transaction.IMPORT=sum(payment_allocation per UUID_PAYMENT)`; `UUID_FACTURA`, `ID_FACTURA_LINIA` i `ID_INSC` han de referir-se a la mateixa factura amb línia d'origen `INSCRIPCIO`. En el replay, reobtenir el mateix moviment o rebutjar pla divergent; **mai** recrear un CHARGE ni la factura.
- Cal distingir la *destinació de l'atribució* del **creditor/titular del dret a devolució**. L'ordre `ID_INSC` ascendent és provisional i imita la projecció històrica; requereix aprovació comercial/fiscal. No assumir que el participant és el pagador.

### GATE final abans del wiring (NO-GO mentre falti evidència)

1. Executar en MySQL 8 **primer callback** de 80 €, assegurant factura N línies, payment 80 i ledger 80 en la mateixa transacció. Forçar error en `insertOrReuseExternalAllocation`: exigir rollback conjunt de factura, payment i ledger.
2. Processar **segon callback** de 120 €: el mateix `UUID_FACTURA`, segona fila `payment_transaction`, ledger nou de 20 + 100, total d'atribucions 200. Verificar que el primer moviment no canvia.
3. Repetir primer i segon `DS_ORDER` (incloent reús via `InvoiceService::existingResultWithPaymentIfPresent` i `PaymentService::registerPayment`). Exigir zero factures, cobraments i moviments nous, i pla idèntic.
4. Simular dos workers i peticions concurrents, conflicte de snapshot, import diferent, callback antic i pagament històric ja conciliat; exigir una única intenció i un únic cobrament econòmic.
5. Avaluar pagaments UC-004 previs, línies bonificades a 0 €, rectificativa/reemborsament parcial i creditor real abans d'activar UC-016B. Comprovar que cap `REFUND_EXIT` supera els fons atribuïts a la línia i origen corresponents.
6. Reconciliar #215/#407/#452 i #293/#340, CI amb logs reals, i SHA desplegat de **desenvolupament/test/preproducció**. Desplegament i producció explícitament fora d'abast.

**Execució en aquesta revisió:** comprovació estàtica via GitHub de les crides, signatures, ordre del callback, replay i dues migracions; **cap consulta a MySQL i cap nova execució E2E**. La #452 continua **DRAFT / NO-GO**.

## 8. Enduriment validat: UUID_FACTURA canònic i 15 proves reexecutades (10/10/2026)

L'adaptador ja **no accepta** un identificador arbitrari com `F-200` o un UUID sense separadors: ara valida la forma `8-4-4-4-12` amb hexadecimal (`GroupPaymentAllocationPayloadAdapter::adapt()`). Aquesta validació és compatible amb `UuidGenerator::generate()` de `sif/src/Domain/UuidGenerator.php` (blob `7576a02193023ac92b6385964a7a40986fac3d23`) i amb el camp fiscal `UUID_FACTURA CHAR(36)`. Comprova només el **format**, no la presència ni la titularitat real de la factura a MySQL.

**Reexecució PHP 8.4.24 dins d'un directori temporal aïllat** reconstruït amb arxius `byte a byte` dels blobs GitHub. Identitat acreditada amb `git hash-object`:

- Adaptador: `85d117d15a24e45e1cc87167eb637b0eab568d84` (igual que GitHub).
- Runner: `fc3d67726e91f53099b69513c39603427bc99f0a` (igual que GitHub).
- Log complet del runner: `documentacio/04-casos-us/UC-016/evidencies/uc016-payload-adapter-php-2026-10-10.txt`, Git blob `349ced6c72489c78536572089cdeea103bb98f2d` **igual a la sortida PHP local**; SHA-256 `f348a73e86ebf90a21e3515c5ae81fbc657811838e320d9baedb13b0ae99cd2f`.
- Autoload de main: `90a706911186688d3f4e81cdcd3ef137dddadbd8` (igual que GitHub).
- Excepció de main: `666b776e462322f5112b52908a178e9a026cc979` (igual que GitHub).

`php -l` adaptador i runner: **2/2 PASS**. `php sif/tests/run-uc016-group-payload-adapter-tests.php`: **15 PASS / 0 FAIL / exit 0**; SHA-256 de la sortida: `f348a73e86ebf90a21e3515c5ae81fbc657811838e320d9baedb13b0ae99cd2f`.

**Abast exacte:** tests purs del mapping i rebuig d'UUID invàlid; **no** SQL, MySQL, callbacks, ni ledger real. La PR continua en **DRAFT** i no se'n deriva cap GO funcional. La seqüència FINAL de dos camins s'ha incorporat ja al document UML vigent de `main` via [PR #471](https://github.com/orgmeriemprismacat-del/verifactu/pull/471).
