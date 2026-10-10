# UC-014 · Contracte amb el worker Redsys compartit i gates d'integració — 2026-10-10

**Naturalesa:** revisió funcional/tècnica de dependències; no és una certificació E2E o de producció.  
**Base MAIN comprovada:** `74eb7b3b3c063623ef2f48cc8b5552e3d1025d6a` (capçat 09/10/2026 20:29 UTC).  
**Candidat principal:** [PR #340](https://github.com/orgmeriemprismacat-del/verifactu/pull/340) `fix/uc-003-redsys-fencing-result-2026-10-09@0a5b595bd495530c4d772d3f2cd651af6b6f04f4`, **DRAFT/NO MERGE**.  
**Alternatives històriques:** [#227](https://github.com/orgmeriemprismacat-del/verifactu/pull/227) inclou part d'aquest fencing dins 68 fitxers divergents; [#314](https://github.com/orgmeriemprismacat-del/verifactu/pull/314) té el guard del resultat però no el conjunt integrat. **No duplicar les seves edicions sobre #340.**

## 1. Contrast exacte del codi

| Invariant | MAIN examinat | Candidat #340 | Conclusió UC-014 |
| --- | --- | --- | --- |
| Propietat del claim | `sif/src/Repository/RedsysCallbackQueueRepository.php` blob `8f0f0b7547dad76947835e39b402b35f0eceac8c`, `markProcessed:98-121`, `markRetry:124-140`, `markIncident:143-154`: `WHERE ID=? AND STATUS='PROCESSING'` | blob `c2cdd9de9da44ba44ec1aa46f9696e4f8ec64780`, `markProcessed:156-192`, `markRetry:194-213`, `markIncident:215-227`: afegeix `LOCKED_BY=? AND ATTEMPTS=?` i excepció de claim obsolet | Reutilitzar #340 (propietat UC-003), no fer una altra implementació al `sif/` de UC-014 |
| Resultat terminal | `sif/src/Service/RedsysCallbackWorker.php` blob `122f305eec4303619ad53d0a647b07c201e9b409`, `runOne:21-55`: no valida abans de `markProcessed` que hi hagi `ok=true` i dos UUID | blob `3c74bfda34425b5874e526620eaf3102c223824e`; `assertCompletedResult:147-165` i `processClaimedJob:59-66`. El repositori també ho comprova, lín. `158-166` | Cal demostrar compatibilitat amb el resultat real del handler `CURS` i les rutes UC-004, no només amb un resultat de fixture |
| Worker obsolet | MAIN pot completar/reintentar per ID+STATUS en una generació aliena | #340 propaga `StaleRedsysJobClaimException`, no obre incidència ni toca el nou claim (`Worker:69-73`) | Fins proves de 2 connexions MySQL, el resultat és **candidat implementat**, no concurrència verificada |
| Compatibilitat ordre dirigit | Runner de MAIN no confirma el conjunt final amb `--ds-order` i guards de #340 | #340 aporta `runOneForDsOrder` i `claimByDsOrder` (`Queue:104-154`) | És una funcionalitat **compartida** amb UC-015; no migrar-la des del cas de curs |
| Integritat fiscal real | GUID a les dues columnes de cua no és una FK per si sol | #340 valida tipus/contingut, però no l'existència referencial en BD | [Issue #368](https://github.com/orgmeriemprismacat-del/verifactu/issues/368): **NO VERIFICAT** fins comprovar vinculació real i integritat |

### Compatibilitat amb el handler CURS ja desenvolupat

- `sif/src/Service/InvoiceService.php` blob `4aeade7dd04290d1cb8fd815e40679f7f05cb52d`: `createOrReuseInvoice:81-128` retorna `ok=true`, `uuid_factura`, `num_visible` i `uuid_payment` només quan hi ha `payment` real. La branca idempotent (`existingResultWithPaymentIfPresent:340-384`) no inventa cobrament si manca: conflicte quan s'esperava el pagament i no es pot trobar.
- `sif/src/Service/RedsysCourseInvoiceService.php` blob `8f4694a387731ed83b60d2f76287769c7d7cffa4`, `issueFromValidatedNotification:41-66` delega a `InvoiceService` i després al processament posterior al commit, incloent atribució (`afterCommittedCourseInvoice:77-88`).
- `sif/src/Service/RedsysLegacySyncingProcessor.php` blob `ce1768529b8223aaf0d2c21ed0978b89a23a92ec`, `process:18-69`: el worker rep un resultat després de sincronitzar/proposar outbox CURS, **però** no està demostrat el success E2E de totes les variants en el candidat #340.
- `sif/src/Service/RedsysCoursePaymentStatusService.php` blob `3c0777719b170d5e3104215b56da5f1b89b9664e`, `status:62-84`: `CONFIRMED` només si job `PROCESSED` i `UUID_FACTURA + UUID_PAYMENT` no buits; amb job incident/incomplet exposa `REVIEW`.
- `sif/src/Service/CourseEnrollmentFundAllocationService.php` blob `533122cb1856e1cddd0cef48ffc50deb0b005dfe` atribueix càrrec i factura al moviment d'inscripció; no s'ha de substituir per `PAGAMENT` del navegador.

**Observació crítica:** una factura UC-004 prèviament emesa ha de tenir **CHARGE nou associat a la mateixa UUID_FACTURA**, no una segona factura. El guard de #340 rebutja correctament un terminal sense `uuid_payment`, però això per si sol **no prova** que la ruta `RedsysCoveredInvoicePaymentService` de #156 estigui integrada o funcioni. Aquest escenari segueix separat i pendent.

## 2. Matriu de regressió requerida abans del merge funcional #340

| Gate | Escenari i resultat esperat | Proves ja escrites | Execució acreditada en el HEAD |
| --- | --- | --- | --- |
| W-01 | `ok!==true`, factura/payment buits o no string → INCIDÈNCIA, mai `PROCESSED` | `RedsysCallbackGuardUnitTest` i `RedsysCallbackWorkerTest` a #340 | **7 unit PHP PASS** segons dossier #340; MySQL pendent |
| W-02 | Claim A → recuperació → claim B; A no pot `PROCESSED/RETRY/INCIDENT` | `testOldWorkerCannotCompleteOrRetryClaimReacquiredByAnotherWorker`, `testClaimGenerationRejectsSameWorkerIdAfterRecovery` | Integració MySQL **NO EXECUTADA** |
| W-03 | `runOneForDsOrder` només processa el `DS_ORDER` demanat | `testTargetedWorkerNeverClaimsAnotherDsOrder` | Integració MySQL **NO EXECUTADA** |
| CUR-01 | Curs complet: callback duplicat → 1 factura + 1 CHARGE + 1 atribució + sync correcta | `RedsysCourseEndToEndSimulatedTest::testFullPaymentAndDuplicateCallbackStayIdempotentThroughLegacySync` a main | Evidència històrica; no run del HEAD #340 |
| CUR-02 | Fraccionat: 50+70 sobre 120; acumulació, dues operacions legítimes, cap cobrament extra | `RedsysCourseEndToEndSimulatedTest::testPartialThenCompletePaymentProjectsConfirmedLedgerTotalToLegacy` | Evidència històrica; no run del HEAD #340 |
| CUR-03 | Després de `PROCESSED`: retorn `CONFIRMED` amb UUIDs; incident→`REVIEW` | `RedsysCoursePaymentStatusServiceTest` de main | **NO EXECUTAT** sobre HEAD #340 |
| CUR-04 | Factura UC-004 anterior, callback paga total o parcial sense emetre 2a factura | Contracte de PR #156 i proves UC-004; comparar sense importar en massa | **NO VERIFICAT** a #340 |
| CUR-05 | `EXTERNAL_ALLOCATION` i outbox un cop; error SMTP no perd cobrament ni factura | `CourseEnrollmentFundAllocationServiceTest`, `CoursePaymentNotificationService`, E2E simulat | **NO EXECUTAT** sobre HEAD #340 |
| CUR-06 | Cua `INCIDENT`, cap `UUID_PAYMENT` fals, retry sense duplicació després d'error post-commit | Worker + handler CURS + sync | **NO VERIFICAT** amb dues BDs |
| CORE-01 | Allò compartit amb PACK, GRUP, REGAL, USOC no canvia de contracte per la transició guardada | Suite global, UC-015 i altres | **NO VERIFICAT** |
| CORE-02 | Dues connexions MySQL i consistència de claus fiscal/econòmica amb constraints reals | 18 tests d'integració descrits al PR #340 + issue #368 | **NO VERIFICAT** |

Per executar la suite, exigir entorn de prova MySQL aïllat, sense connectar a PRE/PROD. `php sif/tests/run-uc014-tests.php` del main, així com el runner UC-003 de #340, han de tenir resultat associat al **mateix SHA**. L'execució antiga 841/0 o 125/0 no serveix com a certificat nou.

## 3. Dependències que no es poden fusionar a cegues

| PR | Àmbit | Decisió |
| --- | --- | --- |
| [#340](https://github.com/orgmeriemprismacat-del/verifactu/pull/340) | Worker/repo compartits, doble guard i DS_ORDER dirigit | **Candidata preferent** per fencing; mantenir draft mentre falti MySQL |
| [#227](https://github.com/orgmeriemprismacat-del/verifactu/pull/227) | Checkout navegador, token, callback tardà, host i també un fencing anterior | Portar **només** blocs UC-014 no substituïts per #340, basant-se en diff main |
| [#293](https://github.com/orgmeriemprismacat-del/verifactu/pull/293) | Col·lisió `DS_ORDER` en intenció | Propietat UC-063; proves concurrència MySQL i col·lació pendents |
| [#156](https://github.com/orgmeriemprismacat-del/verifactu/pull/156) | Factura UC-004 prèvia i cobrament Redsys | No fusionar en massa; extraure el contracte després de rebase i regressió |
| [#216](https://github.com/orgmeriemprismacat-del/verifactu/pull/216) | Worker per `DS_ORDER` i PACK/GRUP | Vigilar signatures dels mètodes del repo/worker i regressions compartides |

## 4. UML de concurrència — FINAL candidat #340

```plantuml
@startuml
title UC-014 + UC-003 | Protegir el claim Redsys (FINAL pendent MySQL)
participant "Worker A (intent 1)" as A
participant "RedsysCallbackQueueRepository" as Q
database "redsys_callback_queue" as DB
participant "Worker B (intent 2)" as B
A -> Q : claimNext(workerA)
Q -> DB : SELECT ... FOR UPDATE; ATTEMPTS=1, LOCKED_BY=A
DB --> A : job/claim A
... lock caduca ...
B -> Q : recoverStaleLocks(); claimNext(workerB)
Q -> DB : RETRY i claim ATTEMPTS=2, LOCKED_BY=B
DB --> B : job/claim B
A -> Q : markProcessed(id, result, workerA, 1)
Q -> DB : UPDATE ... WHERE LOCKED_BY=A AND ATTEMPTS=1
DB --> Q : rowCount=0
Q --> A : StaleRedsysJobClaimException
note over A,B : A no pot esborrar ni marcar el claim B
B -> Q : markProcessed(id, result, workerB, 2)
Q -> DB : UPDATE ... WHERE LOCKED_BY=B AND ATTEMPTS=2
DB --> B : PROCESSED quan ok + UUID_FACTURA + UUID_PAYMENT
@enduml
```

**Límit del diagrama:** demostra el contracte de transicions que pretén #340, no que el processament fiscal anterior a la transició sigui atòmic amb els locks. Cal garantir idempotència del SIF i reconciliació post-commit fins quan A ja ha creat efectes abans de perdre el claim.

## 5. Resultat

**Contrast estàtic executat:** blobs de main i #340 llegits per funció/línia; inventari de tests comparat entre main, #227 i #340.  
**Canvi funcional en aquest lot:** cap: deliberadament no es duplica codi compartit que ja té propietari.  
**Documentació UC-014:** aquesta addenda vinculada a fitxa i traçabilitat canòniques.  
**Tests nous de main/HEAD #340 executats en aquesta revisió:** cap; l'entorn disponible té PHP 8.4.24 i `PDO` però manca `pdo_mysql`, el client MySQL i el checkout privat del repositori.  
**Gate merge #340:** **NO-GO funcional**, fins als MySQL i regressions CURS + altres variants.  
**GO-LIVE UC-014:** **NO-GO**, cap desplegament real verificat.
