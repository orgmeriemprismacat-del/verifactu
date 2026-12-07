# UC-028 — Auditoria i consolidació del recorregut, 28/10/2026

**Fotografia històrica de l'auditoria inicial. SUPERADA PARCIALMENT PER
`EXEC-UC028-DESENVOLUPAMENT-2026-10-28-02`**, exclusivament en les absències de
codi que resol la continuació. El [dossier 03](03-desenvolupament-recorregut-complet-2026-10-28.md)
identifica les peces noves i el bloqueig compartit que continua; no s'alteren
els SHA, observacions o resultats d'aquest tall inicial.

**Execució:** `EXEC-UC028-AUDITORIA-CONSOLIDACIO-2026-10-28-01`.
Encàrrec exprés: auditoria nova de UC-028, consolidació del codi/documentació possible, sense duplicar fronts i sense merge, desplegament, FTP, migracions o activació de flags. Aquest registre aplica contractes existents; no aprova cap nova regla fiscal o prova de titularitat.

## 1. Tall i abast

- Repositori: `orgmeriemprismacat-del/verifactu`.
- Main: `ebc252d5fbe687741405b14262c1feddb821b272`; arbre `60d4e64bfb154c302c0308201e93bf0f9b494949`.
- AGENTS: blob `8ece6077a291e927a528219a3fc70a4564fadaef`; registre de decisions `9241a4e444d0f6b583f7456cf87acbe3a2f671cf`; protocol `cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`.
- Llegits README general, de documentació, SIF i Intranet, plantilla de PR, fitxa/UML UC-028, decisions i dossiers directes UC006/029/086, i PR relacionades.
- Comparats canals canònics amb `codi-drive/intranet-actual`, `codi-drive/intranet-nova-canvis-verifactu` i `original/intranet` només per al recorregut afectat. [Matriu de procedència](02-matriu-consolidacio-2026-10-28.md).
- Inventari dels paths modificats de **192/192 PR obertes, zero errors**. No és una auditoria funcional de les 192 PR. [Evidència dels solapaments](../../05-proves-i-evidencies/UC-028/2026-10-28/open-pr-overlaps.json).
- Revalidació final a 28/10/2026 00:06:24 UTC: mateix main, cap PR oberta nova, cap solapament nou; #1295 només ha avançat documentalment. [Tall final dels fronts](../../05-proves-i-evidencies/UC-028/2026-10-28/final-owner-refresh.json).

## 2. Separació integrada / branca / absent

| Peça | Estat al tall |
| --- | --- |
| Builder, `ManualRefundService`, `PaymentService`, claims externes, assignació i estat de cobrament | Integrats a main. |
| Sortida de fons per inscripció, procedència, reutilització i aïllament de lots per factura | Integrats; el problema d'atomicitat de la composició es corregeix en aquest lot. |
| CLI auditat i consumidor de baixa/canvi/USOC | Integrats i cablejats; no equivalen a execució al hosting ni a una UI general UC-028. |
| Correcció transaccional i veto Redsys del wrapper manual | Candidata d'aquesta auditoria, no integrada a main. |
| Guard de Redsys en baixa ordinària | PR #905 oberta; absent a main. No es modifica aquí. |
| Atestat extern signat i consumidor de descompte tardà | PR #1295 oberta; no integrats. La parella d'auditoria de pagaments d'aquest consumidor resta pendent. |
| Pantalla/API general de registre de retorn acreditat, amb aprovació versionada i recuperació | No localitzades al perímetre canònic auditat. Els subfluxos existents no cobreixen automàticament aquest contracte general. |
| Retorn bancari automàtic, verificació general del titular i de l'execució externa | No implementats per `ManualRefundService`; cap afirmació d'operativa real a partir d'un REFUND SIF. |

## 3. Entrades i consumidors reals

Les rutes següents són les del repositori; a PAY, `sif/public/` és el DocumentRoot i les API s'exposen sota `/api/`.

| Entrada | Traça executiva | Controls i límits |
| --- | --- | --- |
| `sif/scripts/preview-manual-refund.php` | CLI → `PaymentCliReportAudit` → factura → builder → JSON dry-run | Rebutja producció; exigeix inscripció. És preview de payload, no aprovació versionada d'un saldo retornable ni prova del banc. |
| `sif/scripts/process-manual-refund.php` | CLI → `ManualRefundActionService` → `PaymentActionGateway` → `ManualRefundService` | Actor de procés/rol SYSTEM; origen obligatori; REQUESTED i terminal LINK_REFUND. El nou wrapper rebutja Redsys manualment declarat. La validació prèvia a connexió no té encara traça durable quan falla abans d'accedir al SIF. |
| `intranet/alumnes-baixa-sif.php` i `ajax/alumnes/sifBaixa.php` / `confirmacioBaixaSif_DonarBaixa.php` | JS → `EnrollmentCancellationEndpoint` → workflow → client HMAC → `sif/public/api/enrollment-cancellations/manage.php`, `execute` → `CompositePaymentActionService` → `executeInTransaction` → refund | Flag UI, sessió/ACL, mateix origen, CSRF i actor del servidor; a SIF rol i propietat del cas, acció CANCEL_OPERATION. Guard Redsys pendent de #905. |
| `sif/public/api/course-changes/manage.php`, `economic_complete` | HMAC → gateway REALLOCATE → `CourseChangeCommandService` → `CourseChangeEconomicExecutionService::executeRefund` → refund | Rols d'escriptura; factura única, referència/data i banc en transferència. Redsys declarat per operador ja es rebutja a main. |
| `sif/public/api/usoc/manage.php`, `execute_cancellation` | HMAC → `UsocCancellationExecutionService::executePayer` → gateway LINK_REFUND → refund | Gates/rols separats de baixa i devolució; checkpoints per pagador, commits independents del procés general. Resposta `bank_settlement_verified=false`, `requires_bank_reconciliation=true`. |
| `sif/public/api/payments/reconcile.php`, `reconcile_tpv_file` | HMAC → gateway RECONCILE → `TpvReconciliationService::reconcileInTransaction` | Concilia files, no és l'ordre de sortida bancària ni la pantalla general de devolució. L'adaptador Intranet de codi-drive requereix promoció coordinada amb el front TPV. |

**Vies que no s'han de confondre amb consumidors UC-028:** `/api/payments/register.php` rebutja explícitament REFUND; `SifPaymentWorkspace` només admet PAY/REALLOCATE/SPLIT/UNALLOCATE. El tombstone d'`anularFactura_Factures.php` i el guard intern d'`Intranet::anularFactura()` retornen 410 abans de mutar. `NovicePromotionRootRefundExecutionService` tracta conseqüències promocionals d'un retorn ja acreditat; no crida el writer REFUND ni executa el banc.

## 4. Serveis, persistència i transacció

1. `ManualPaymentInvoiceRepository` resol UUID o número visible; factura absent → 422. No es crea factura per continuar.
2. `ManualRefundPayloadBuilder` fixa REFUND/INVOICE_REFUND, import positiu exacte DECIMAL(12,2), data i origen quan es proporciona. Rebutja imports aproximats/tercer decimal, IDs no enters, tipus d'assignació aliè i claus massa llargues. Conserva el format de claus existent.
3. `PaymentService` compara clau/hash V1/V2, referència externa i assignacions abans del reús. Les claims `BANK_REFERENCE`/alias, `DS_ORDER` o `PROVIDER_REF` són infraestructura comuna; el builder manual transmet referència/banc, però no converteix automàticament una referència de text en evidència Redsys ni transporta un DS_ORDER/provider_ref verificat.
4. `PaymentRepository` crea/reutilitza `payment_transaction`, `payment_allocation` i `payment_external_receipt_claim`, i recalcula únicament `factura.ESTAT_COBRAMENT`.
5. Amb origen, `EnrollmentFundMovementRepository::insertOrReuseRefundExit` exigeix REFUND confirmat, límit per pagament i fons disponibles. `enrollment_fund_movement_provenance` limita el consum als lots de la mateixa factura i preserva altres pagadors/traspassos mitjançant els guards existents. No és prova de titularitat bancària.
6. En aquesta candidata, el punt 5 s'executa **dins el callback `afterPersist`**, cobert pels savepoints de PaymentService tant en alta com en reús. Si el servei posseeix la transacció, `TransactionRunner` confirma BEGIN/COMMIT; si ja existeix, n'utilitza la mateixa connexió i deixa el commit al consumidor.
7. El gateway escriu `payment_action_event` REQUESTED abans del treball; el terminal d'èxit/reús i l'economia comparteixen commit. Rebuig funcional → REJECTED; error tècnic → FAILED quan la persistència d'auditoria és disponible. REQUESTED orfe requereix reconciliació UC-086, no un terminal inventat.

El camí intern heretat sense `source_enrollment_id` continua disponible per compatibilitat i no crea REFUND_EXIT. El wrapper auditat i el CLI exigeixen origen. No s'ha de donar aquest camí intern per autoritzat com a canal operatiu general.

```mermaid
sequenceDiagram
    participant C as Consumidor autoritzat
    participant G as Gateway d'auditoria
    participant R as ManualRefundService
    participant P as PaymentService
    participant D as SIF
    C->>G: Comanda amb context de servidor
    G->>D: REQUESTED durable i BEGIN
    G->>R: Factura, import, origen i referència
    R->>P: registerPaymentInTransaction i afterPersist
    P->>D: SAVEPOINT, alta o reús verificat
    P->>R: afterPersist amb UUID_PAYMENT
    R->>D: REFUND_EXIT i procedència
    alt Error econòmic o de procedència
        P->>D: ROLLBACK TO SAVEPOINT
        P-->>G: Error
        G->>D: ROLLBACK i terminal de fallada
    else Registre coherent
        P->>D: RELEASE SAVEPOINT
        R-->>G: UUID i resultat
        G->>D: Terminal i COMMIT
        G-->>C: Resultat confirmat
    end
```

## 5. Defectes corregits i recuperació

### U028-TX — devolució parcial després d'un error capturat

En main el servei invocava PaymentService, alliberava el seu savepoint i després escrivia REFUND_EXIT/procedència. Si el consumidor havia obert la transacció, capturava una excepció de fons i feia COMMIT per conservar altra feina, podien persistir REFUND, assignació, claim, estat PARTIALLY_REFUNDED i fins i tot una procedència parcial.

La prova executa les classes reals amb PDO simulat, injecta fallades de lectura/escriptura/procedència, captura l'error i confirma des del consumidor. La candidata conserva tota la feina aliena i desfà exclusivament el subprocés fallit; un REFUND històric reutilitzat no s'esborra quan falla la reparació de procedència. [Logs abans/després](../../05-proves-i-evidencies/UC-028/2026-10-28/README.md).

### U028-ACK — inici/commit no confirmat i connexió heretada

Main ignorava els retorns boolean de BEGIN/COMMIT en el camí amb origen. Amb COMMIT=false podia retornar `ok=true`, incloent el cas incert d'un commit durable amb resposta perduda. Ara reutilitza el runner canònic: 503, cap repetició automàtica, rollback només si la connexió continua en transacció. El camí sense origen ja no intenta BEGIN intern sobre una transacció aliena ni usa una altra connexió del PaymentService.

### U028-RDS-MANUAL — mètode Redsys declarat al CLI

El builder admet Redsys per als consumidors que aportin autoritat externa, però l'entrada manual no en comprova cap. El wrapper ara aplica T006-06/gate 4 abans de cridar el writer i dins el gateway: 409 amb REQUESTED/REJECTED i zero efectes econòmics. No s'accepten booleans de caller com a prova. El mètode no nul ha de ser text; un objecte Stringable, array, enter o booleà es rebutja amb 422 abans de qualsevol conversió, evitant un bypass des d'un caller PHP intern. La denegació també afecta el replay manual d'un registre Redsys històric: conservar-lo i revisar-lo/consultar-lo; no canviar la clau per crear-ne un altre. Completar un canal de recuperació Redsys autoritatiu és un pendent separat.

### Recuperació segons el punt de fallada

| Situació | Comportament / límit |
| --- | --- |
| Validació o guard abans del writer | Rebuig auditat si s'ha entrat al gateway; sense REFUND. Errors anteriors a connexió no poden garantir event durable. |
| Fallada de fons/procedència amb transacció aliena | Savepoint desfà el subprocés; la candidata permet que el consumidor conservi altra feina. |
| Fallada del terminal d'auditoria | El gateway desfà tota l'economia i el terminal provisional; intenta conservar la parella de fallada. |
| Banc executat però SIF no confirmat | Conservar identitat/evidència externa, consultar primer, reprendre el mateix fet amb clau equivalent; cap segon retorn bancari automàtic. El workflow general de reconciliació encara no està complet. |
| COMMIT durable amb ACK perdut | No retornar èxit ni repetir el writer; verificar el mateix moviment/assignacions/procedència abans de continuar. |
| Economia confirmada i fallada acadèmica/notificació | Reprendre el checkpoint del procés consumidor; no repetir el REFUND. USOC conserva commits independents i baixa/canvi tenen fases pròpies. |

## 6. Documents, comunicació i fiscalitat

El nucli UC-028 no emet PDF/QR, rectificativa ni correu i no projecta el llegat. Això és correcte per al registre econòmic. UC005/074 decideix i executa el tractament fiscal; la factura original roman immutable excepte la projecció econòmica de cobrament.

La continuació real dels consumidors s'ha rellegit estàticament al mateix main:

| Consumidor | Fase acadèmica i persistència posterior | Comunicació/document i recuperació |
| --- | --- | --- |
| Baixa ordinària UC006/027/072 | `EnrollmentCancellationWorkflow` → `EnrollmentCancellationRuntime::academic()` → `EnrollmentCancellationAcademicService` + `UsocMoodleCourseWithdrawal`. L'acció SIF `academic` → `EnrollmentCancellationFinalizeService::recordAcademic()` persisteix l'event a `AcademicEconomicStateEventRepository` i l'expedient a `EnrollmentCancellationCaseRepository`. | Després d'ACADEMIC_APPLIED, `communicate()` encola a `NotificationOutboxRepository` la plantilla ENROLLMENT_CANCELLATION_RESULT/v1, clau `NOTIFY\|ENROLLMENT_CANCELLATION\|{requestId}`, o registra SUPPRESSED explícit. Una fallada d'outbox permet reprendre aquesta fase sense repetir Moodle ni REFUND. La finalització inspeccionada no genera PDF/QR; l'evidència fiscal es resol abans/separadament. |
| Canvi de curs UC006/071 | L'acció `academic_complete` → `CourseChangeCommandService::completeAcademic()` verifica `academic_result`, matrícula destí i ACADEMIC_PENDING, i registra la fase mitjançant `CourseChangeRepository::transition/appendPhase`. Aquesta funció SIF no executa Moodle. | Dins la transacció acadèmica encola COURSE_CHANGE_CONFIRMED/UC071-V1 amb clau `{IDEMPOTENCY_KEY}\|NOTIFY\|{índex}`. Registra COMMUNICATIONS/QUEUED i COMPLETED; no genera documents en aquest mètode. La fiscalitat precedeix la finalització econòmica. |
| Baixa USOC UC013 | `intranet/ajax/alumnes/sifUsoc.php`, `complete_cancellation_academic` → `UsocCourseChangeAcademicRuntime::createCancellation()` → `UsocCancellationAcademicService::complete()`. Consulta `cancellationExecutionStatus`, exigeix COMPLETED i actor/cas correctes, executa `UsocMoodleCourseWithdrawal` i marca WEB.inscripcions amb SIF_USOC_CANCELLATION_PENDING / SIF_USOC_CANCELLATION_COMPLETE. | Aquest tram no escriu outbox ni envia confirmació acadèmica posterior a SIF; el límit no queda resolt per corregir el REFUND. No genera documents. Si s'ha decidit RECTIFY, el camí fiscal anterior al REFUND és `UsocCancellationFiscalCommandBridge` → `RectificationCommandService` amb `DocumentJobRepository`. |

Blobs de les peces de finalització rellegides: `EnrollmentCancellationFinalizeService` `a1db2d3889c67e19b294534785131bb4618139c4`; `CourseChangeCommandService` `731a89036109fe44f0b14239d4f5bf78ca2963e2`; `sifUsoc.php` `9730a92ee3810deeeab76974e5a90b287b639426`; `UsocCancellationAcademicService` `c1cf17e2780e7037c1406669d7e887d0724601aa`.

COMPLETED/QUEUED acredita la petició de comunicació persistida —o la supressió explícita—, no el lliurament SMTP. El worker de transport i la generació final del document fiscal no s'han executat en aquest lot. La presència d'una outbox en aquests consumidors no demostra notificació en el CLI ni un canal general UC-028. No s'ha enviat cap correu, cridat AEAT/Redsys ni consultat dades bancàries reals. La notificació general d'un retorn acreditat, destinataris i plantilla continuen pendents de consolidar amb el workflow corresponent.

## 7. Fronts respectats i defectes traslladats documentalment

| PR | SHA revisat | Estat i dependència |
| --- | --- | --- |
| #1357 UC006 | `7a0b39d928e3c7b5fc5c5ba5f519b7121f5ea3aa` | MERGED per `0d5b08197dd7e6683f7cd8f1ba5e721f71e2190f`; baixa ordinària integrada. No implica que #905 ho estigui. |
| #905 UC006 | `35a2034ca0f7aedef40b892c0a2b28eb3ed9e9b0` | OPEN/DRAFT. Propietària d'EnrollmentCancellationExecutionService i guard Redsys. A main el validator admet confirmació declarada i el servei no té el guard. Prova requerida: RETURN/PARTIAL Redsys declarat → 409, zero refund/fons/avanç acadèmic. No executada aquí. |
| #1295 UC090 | `ff877dc79ed3aef19c98ff0b35d66dbe1190ab36` | OPEN/DRAFT; també revisats `e54ba085fe27e4bb8194ec1a09c70ea649632fd6` i `ea4adb44beee3340efbb933846dff75f3cc97e3c`. Els dos fitxers de refund són idèntics als tres talls. Atestat signat, importador, UI i executor en branca, no a main. |
| #903 UC002 | `34b1f6907ce37698620e2a2b7a8b9590fe3537fe` | OPEN/DRAFT; PaymentService, fons i client Intranet es preserven. |
| #927 UC086 | `1753c435c067dd1785e5679d4e4717f8e1a0bbf1` | OPEN/DRAFT; gateway/traça i TransactionRunner es reutilitzen tal com són a main. |
| #1316 | `8e888c791caeab0a881b5202a217b3f07411905b` | OPEN/DRAFT; TransactionRunner no s'edita. |
| #1218 UC002 | `3c6ccb1621ddd2c50a8fab5607657d26b1225ba7` | OPEN/DRAFT; client/canal de cobrament no s'amplia a REFUND ni s'activa el 503. |
| #1338 regressions | `a420989fe463aaf21115ee7e48ef64138edf2889` | OPEN/DRAFT; ManualRefundServiceTest i UsocCancellationExecutionServiceTest no es modifiquen. Prova UC028 nova independent. |
| #1358 UC005 | `37df55be2ecb27d1801d26392b03376993c1987f` | MERGED per `a1479e8ff1f309ab423f37f13edd19d4c4a82b05`; promoció fiscal selectiva. #880/#1296 obertes no s'importen íntegrament ni es donen per fusionades. |

**Defecte del consumidor #1295:** `LateDiscountAttestedRefundSettlementService.php` (blob `641a19ff5abae6a8df92b31ada38442b8f4fe974`) crida directament ManualRefundService; `sif/public/api/late-discount/settle-refund.php` (blob `7671996c27b1db76f55a98e18c408b4497704205`) tampoc l'embolcalla amb PaymentActionGateway. Un `sif_audit_event` d'èxit no substitueix la parella de `payment_action_event` requerida. Prova a implementar al front propietari: confirmació/replay/rebuig amb REQUESTED/terminal correlacionats; terminal i REFUND correcte mateix commit; rollback sense diners ni SUCCEEDED. Revisió estàtica, cap execució de la branca #1295 en aquest lot. No s'hi ha creat una implementació competidora.

## 8. Pendents reals i treball posterior

**Codi/integració:** workflow general d'operador amb evidència externa, identitat del titular, proposta versionada i consulta/recuperació; conciliació de referències entre canals/proveïdors; devolució conjunta amb múltiples inscripcions/assignacions sense múltiples retorns ficticis; notificació general; promoció coordinada del canal TPV; #905 i traça #1295. El preview CLI no n'és un substitut.

**Decisions/contractes:** font autoritativa i procediment d'acreditació del retorn/titular per cada canal; tractament de referències absents o que col·lideixen. El fallback heretat factura/data/import/banc es conserva i pot identificar com el mateix fet dos retorns realment diferents; no es canvia silenciosament la decisió de 12/06. No atribuir titularitat a receptor fiscal/alumne ni inventar aprovació fiscal. Les variants de rectificació i expedients reals mantenen **PENDENT VALIDACIÓ FISCAL** quan correspongui.

**Configuració/dades/entorn, després de l'autorització pertinent:** connexió SIF de l'entorn, esquema/migracions ja requerits per pagaments/fons/claims/auditoria, backfill i consistència de lots antics, rols HMAC/ACL/CSRF, private evidence store i proveïdor verificat. Per USOC, gates separats `SIF_USOC_CANCELLATION_EXECUTION_ENABLED` / `SIF_USOC_REFUND_REGISTRATION_ENABLED` i els rols corresponents; per baixa, flag UI existent. Cap valor, permís o flag s'ha modificat.

**Proves d'entorn pendents:** MySQL amb savepoints reals i dues connexions; suma de refund/saldo/transferència concurrent; SQL/constraints i errors de commit/connexió; HTTP autenticat Intranet→SIF, denegacions i ACK perdut; fixtures amb diversos pagadors i factures; correspondència amb prova real/sandbox del banc; recuperació acadèmica/outbox/PDF/AEAT del consumidor. Les verificacions ajornades no s'han reinterpretat com a PASS ni s'han executat migracions per aquest lot.

Resultat: correccions pròpies publicables i provades dins el seu abast, auditoria traçable i **UC-028 global encara parcial**.
