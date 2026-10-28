# UC-028 — Matriu de consolidació i procedència

**Tall històric inicial, preservat.** La classificació del canal general com
a pendent queda **SUPERADA PARCIALMENT PER
`EXEC-UC028-DESENVOLUPAMENT-2026-10-28-02`** i pel manifest individual de fitxers
de la continuació. La dependència compartida de sortides indirectes no queda
resolta per la promoció del lot propi; vegeu dossier 03 i dossier 06.

Tall canònic: `ebc252d5fbe687741405b14262c1feddb821b272`, 28/10/2026. Abast: registre de devolució i dependències directes identificades al [recorregut](01-auditoria-recorregut-2026-10-28.md). No és un inventari de tota la Intranet o de tots els fitxers de les PR dependents.

## 1. Criteri de classificació

- **Ja consolidat:** fitxer necessari present al destí canònic, dependència/consumidor identificat i funció revalidada dins aquest abast; no significa UC completa o entorn verificat.
- **Adaptat:** el destí preserva el contracte actual amb diferències justificades respecte de l'origen. La diferència no és un defecte per si mateixa.
- **Pendent de promoció:** implementació necessària que només existeix en una branca/front identificat. Cal completar-ne els gates i integrar-la amb el propietari; aquest estat no autoritza copiar-la.
- **Substituït:** via històrica retirada o reemplaçada. No s'ha de restaurar per aconseguir igualtat de carpetes.
- **Pendent de determinar:** manca contracte, dependència o revalidació suficient per decidir una promoció operativa.

Prioritats: **P1** integritat econòmica/auditoria abans d'habilitar el subflux; **P2** completar canal i recuperació; **P3** traçabilitat i documentació. Els SHA de les còpies canòniques materialitzades i dels quatre fitxers PHP candidats figuren al [manifest](../../05-proves-i-evidencies/UC-028/2026-10-28/source-manifest.json); els de les fonts llegades comparades consten aquí. Els fitxers sense equivalent llegat són dependències natives del SIF, no promocions pendents per defecte.

## 2. Nucli canònic i dependències

Paths relatius al repositori. Cap fitxer d'aquesta taula es pren de `original/` o de `codi-drive/` per sobreescriure main.

| Fitxer canònic | Classificació | Dependències, acció i prioritat |
| --- | --- | --- |
| `sif/src/Service/ManualRefundService.php` | Adaptat en aquesta candidata | P1. Partint del blob main `cf41203e3c743cd48adc18751a881773d35ed986`, mou REFUND_EXIT/procedència a `afterPersist`; PaymentService, fons i TransactionRunner ja integrats. Manté claus, correlació, notes i resultat. |
| `sif/src/Service/ManualRefundActionService.php` | Adaptat en aquesta candidata | P1. Partint de `554fd8a526fbcafc64283c7962b6219802fbed24`, rebutja Redsys manual sense evidència i tipus no textuals dins el gateway. No canvia el builder compartit ni inventa un canal verificat. |
| `sif/src/Service/ManualRefundPayloadBuilder.php` | Ja consolidat | P1. Import exacte, INVOICE_REFUND, origen i claus. Redsys és un valor de payload, no prova del proveïdor. Fallback heretat conservat; canvi de contracte pendent. |
| `sif/src/Repository/ManualPaymentInvoiceRepository.php` | Ja consolidat | P1. Factura existent per UUID/número; no emet factures. Reutilitzat sense canvis. |
| `sif/src/Service/PaymentService.php` | Ja consolidat | P1. Savepoints i callback d'alta/reús; equivalència econòmica/claus/receipt. No s'edita: front #903. |
| `sif/src/Repository/PaymentRepository.php` | Ja consolidat | P1. Payment/allocation/claims i projecció d'estat de cobrament; sense escriptura fiscal antiga. |
| `sif/src/Repository/EnrollmentFundMovementRepository.php` | Ja consolidat | P1. REFUND_EXIT, límit per pagament, lots de mateixa factura i procedència. No s'edita: dependència compartida del front #903. |
| `sif/src/Database/TransactionRunner.php` | Ja consolidat | P1. Errors BEGIN/COMMIT i ACK incert; reutilitzat sense modificar fronts #927/#1316. |
| `sif/src/Service/PaymentActionGateway.php` | Ja consolidat | P1. REQUESTED durable i transacció d'economia/terminal. Front UC086 preservat. |
| `sif/src/Service/PaymentActionAttempt.php` | Ja consolidat | P1. Identitat única, enllaç REQUESTED/terminal i errors; sense canvi. |
| `sif/src/Repository/PaymentActionEventWriter.php` | Ja consolidat | P1. Interfície usada pel gateway; prova amb implementació simulada d'aquesta interfície, sense substituir serveis de domini. |
| `sif/src/Repository/PaymentActionEventRepository.php` | Ja consolidat | P1. Persistència real del ledger d'auditoria. Inspecció estàtica; SQL no executat en aquest lot. |
| `sif/src/Service/PaymentAuditContextFactory.php` | Ja consolidat | P1. Actor de servidor/CLI i context d'auditoria; no actor arbitrari aportat per pantalla. |
| `sif/src/Service/PaymentCliReportAudit.php` | Ja consolidat | P2. Auditoria del preview; no executa devolució ni prova el banc. |
| `sif/src/Service/PaymentPayloadValidator.php` | Ja consolidat | P1. Validació general de payment/allocation; executada a través de les classes reals. |
| `sif/src/Domain/PaymentStatusCalculator.php` | Ja consolidat | P1. Projecció econòmica de l'estat de factura; no substitueix la rectificativa. |
| `sif/src/Domain/ExactSqlDecimal.php` | Ja consolidat | P1. Dependència exacta de decimals ja present a main; no es copia ni es modifica. |
| `sif/scripts/process-manual-refund.php` | Ja consolidat | P1. CLI no productiu, origen requerit i wrapper auditat. Hereta la correcció; no s'edita ni es presenta com a UI general. |
| `sif/scripts/preview-manual-refund.php` | Ja consolidat | P2. Preview de payload no productiu; no bloqueja saldo ni crea aprovació versionada. |
| `sif/tests/Unit/ManualRefundPayloadBuilderTest.php` | Ja consolidat | P1. 12 tests existents executats sense modificar; preservat Redsys per als callers verificats. |
| `sif/tests/Unit/TransactionRunnerFailureTest.php` | Ja consolidat | P1. 5 tests existents executats sense modificar. |
| `sif/tests/Unit/ManualRefundTransactionBoundaryTest.php` | Adaptat: prova nova canònica | P1. Classes productives reals, PDO/statement i persistència d'events simulats; failures, replay, provenance i guard. No edita el fitxer propietat de #1338. |
| `sif/tests/run-uc028-refund-transaction-no-db.php` | Adaptat: runner nou canònic | P1. Executa només aquest conjunt, sense TestDatabase, DDL o serveis externs. |
| `sif/tests/Integration/ManualRefundServiceTest.php` | Ja consolidat; ampliació en branca | P1. Test existent llegit; ampliació propietat de #1338. No modificat ni executat contra MySQL aquí. |
| `sif/tests/Integration/ManualRefundActionServiceTest.php` | Ja consolidat | P1. Cobertura d'integració existent; no confondre amb execució SQL en aquest lot. |
| `sif/tests/Integration/ManualRefundPreviewScriptTest.php` | Ja consolidat | P2. Inspeccionat; assertions sobre fonts no acrediten execució real de CLI/hosting. |
| `sif/tests/Integration/ManualRefundPreproductionScriptTest.php` | Ja consolidat | P2. Inspeccionat; no s'invoca el writer contra dades reals. |

## 3. Consumidors, canals i fronts que s'han de conservar

| Fitxer / destí | Classificació | Dependències, acció i prioritat |
| --- | --- | --- |
| `intranet/alumnes-baixa-sif.php` | Adaptat ja integrat | P2. Entrada actual de baixa amb controls i flag UI; no restaurar el modal llegat. |
| `intranet/ajax/alumnes/sifBaixa.php` | Adaptat ja integrat | P1. Adaptador al context de servidor, workflow/client SIF. |
| `intranet/ajax/alumnes/confirmacioBaixaSif_DonarBaixa.php` | Adaptat ja integrat | P1. Adaptador del flux de baixa existent; no equival a prova bancària. |
| `intranet/EnrollmentCancellationEndpoint.php` | Ja consolidat | P1. Sessió/ACL, mateix origen, CSRF i dispatch. La capacitat efectiva depèn de configuració d'entorn. |
| `intranet/EnrollmentCancellationWorkflow.php` | Ja consolidat | P1. Orquestració del client/cas; no és ordre bancària. |
| `intranet/EnrollmentCancellationRuntime.php` | Ja consolidat | P1. Dependències i configuració runtime del canal. |
| `intranet/SifInternalApiClient.php` | Adaptat ja integrat | P1. Transport HMAC; conservar millores de main i fronts #903/#1218, sense obrir el cobrament general a REFUND. |
| `sif/public/api/enrollment-cancellations/manage.php` | Ja consolidat | P1. Rols/propietat, execute i gateway compost CANCEL_OPERATION. |
| `sif/src/Service/EnrollmentCancellationDecisionValidator.php` | Ja consolidat amb límit conegut | P1. A main `refund_confirmed=true` no és evidència externa. No considerar suficient aquesta validació per a Redsys. |
| `sif/src/Service/EnrollmentCancellationExecutionService.php` | Ja consolidat; correcció pendent de promoció | P1. Baixa integrada, però guard Redsys propietat de #905 encara no integrat. Documentat fitxer, prova requerida i dependència al dossier. |
| `sif/src/Service/CancellationRedsysRefundEvidenceGuard.php` | Pendent de promoció | P1. Existeix en #905, absent a main. No es crea un guard competidor ni es copia parcialment sense el seu executor/proves. |
| `sif/src/Service/CompositePaymentActionService.php` | Ja consolidat | P1. Context/terminal de l'acció composta; conservat. |
| `sif/public/api/course-changes/manage.php` | Ja consolidat | P1. economic_complete, rols i gateway REALLOCATE. |
| `sif/src/Service/CourseChangeCommandService.php` | Ja consolidat | P1. Propietat de la transacció d'economia del canvi de curs. |
| `sif/src/Service/CourseChangeEconomicExecutionService.php` | Ja consolidat | P1. Caller real amb rebuig Redsys declarat ja a main. No es modifica. |
| `sif/public/api/usoc/manage.php` | Ja consolidat | P1. Execute_cancellation amb gates i rols separats; cap flag activat. |
| `sif/src/Service/UsocCancellationExecutionService.php` | Ja consolidat | P1. LINK_REFUND per pagador; commits/checkpoints propis. No verifica liquidació bancària. |
| `intranet/EnrollmentCancellationAcademicService.php` | Ja consolidat | P2. Fase acadèmica posterior al resultat econòmic, amb retirada Moodle; no és part del commit REFUND. |
| `intranet/UsocMoodleCourseWithdrawal.php` | Ja consolidat | P2. Dependència de retirada acadèmica compartida; no executada contra Moodle en aquest lot. |
| `sif/src/Service/EnrollmentCancellationFinalizeService.php` | Ja consolidat | P2. recordAcademic/communicate: expedient, event acadèmic i outbox o SUPPRESSED; permet reprendre comunicació sense repetir refund. |
| `sif/src/Repository/AcademicEconomicStateEventRepository.php` | Ja consolidat | P2. Persistència de la fase posterior, inspecció estàtica. |
| `sif/src/Repository/EnrollmentCancellationCaseRepository.php` | Ja consolidat | P2. Estat d'expedient i transicions de finalització. |
| `sif/src/Repository/CourseChangeRepository.php` | Ja consolidat | P2. Fases i transicions del canvi de curs, també ACADEMIC/COMMUNICATIONS. |
| `sif/src/Repository/NotificationOutboxRepository.php` | Ja consolidat | P2. Petició idempotent de comunicació; no certifica lliurament SMTP. |
| `intranet/ajax/alumnes/sifUsoc.php` | Ja consolidat | P2. complete_cancellation_academic crida runtime acadèmic USOC, després del resultat SIF. |
| `intranet/UsocCourseChangeAcademicRuntime.php` | Ja consolidat | P2. createCancellation injecta client, WEB i retirada Moodle. |
| `intranet/UsocCancellationAcademicService.php` | Ja consolidat amb límit conegut | P2. Marcadors acadèmics WEB; aquest tram no encola notificació ni confirma després la fase a SIF. No donar el procés global per complet. |
| `sif/tests/Integration/UsocCancellationExecutionServiceTest.php` | Ja consolidat; ampliació en branca | P1. Front #1338 preservat, MySQL no executat aquí. |
| `sif/public/api/payments/register.php` | Ja consolidat; REFUND rebutjat | P1. El canal genèric rebutja REFUND. No s'amplia per esquivar el workflow especialitzat. |
| `intranet/SifPaymentWorkspace.php` | Ja consolidat; no consumidor REFUND | P2. PAY/REALLOCATE/SPLIT/UNALLOCATE; no prova d'una UI general UC028. |
| `sif/public/api/payments/reconcile.php` | Ja consolidat | P1. HMAC/gateway RECONCILE; concilia fitxer, no crea ordre de devolució bancària. |
| `sif/src/Service/TpvReconciliationService.php` | Ja consolidat | P1. Distingir conciliació d'una transacció existent de nou REFUND. |
| `sif/src/Repository/TpvReconciliationRepository.php` | Ja consolidat | P1. Persistència del registre conciliat; SQL/hosting pendents. |
| `sif/src/Service/LateDiscountAttestedRefundSettlementService.php` | Pendent de promoció | P1. Només en #1295; atestat verificat i refund intern, però falta REQUESTED/terminal del ledger de pagaments. No es duplica. |
| `sif/public/api/late-discount/settle-refund.php` | Pendent de promoció | P1. Només en #1295, mateix defecte de wiring d'auditoria. Importador/atestor/UI i gates són del front UC090. |
| Canal general UC028 de retorn acreditat i recuperació | Pendent de determinar | P2. No es dedueix que existeixi a partir de les classes anteriors. Cal contracte d'evidència/titular, proposta versionada i recuperació. |

## 4. Comparació canònica / codi-drive / original

En aquesta taula, **O** és `original/intranet/`, **D** és `codi-drive/intranet-actual/` i **C** és `intranet/`. S'ha comparat el comportament necessari per UC028, no s'han certificat totes les funcions dels monòlits.

| Fitxer relatiu | SHA de les fonts | Classificació, acció i dependència |
| --- | --- | --- |
| `Intranet.php` | O `2aa4eeb9ced56f196c6119463623752e74c73356`; D `1c264f683a9030c3e9954e0dd69dd6b42aeeef17`; C `0d6b91ef0951d6eb0a6877965343b5a526ac960f` | **Adaptat; mètode de devolució substituït**, P1. `anularFactura` llegat feia factura R negativa/numeració màxima i escriptures fiscals/directes. C l'atura amb 410 abans de connexió; no reactivar el cos històric inaccessible. |
| `ajax/alumnes/anularFactura_Factures.php` | O `3b619093356a8de0f20f68bd71b4d93fb5ae20f9`; D `3b9828ad37771a1b465dd14e0188f2107472ddeb`; C `291830a5443da1c4bafbd10c6ff6bd4a5e0b79e6` | **Substituït**, P1. L'antic GET+unserialize+writer és un tombstone 410 sense sessió/BD. Preservar C. |
| `ajax/alumnes/guardarDadesFactura_Factures.php` | O `bf502220098c3f5151bc28c80b36c27ec0dc77b2`; D `9c460c5f50cc575f85dbb93b0a492a7ce01bf812`; C `20548601e3e226e056567daea0d6f6125ac2d7e2` | **Substituït**, P1. 410; no restaurar edició fiscal llegada. |
| `js/alumnes-factura.js` | O `4bbe64ccd7434c8aa907d04cb26c8a096be58422`; D `967395873d063b2b6564c331878c4b9e6a7a02bf`; C `bf2bf0c56edf8b5c0dd56fd3dae83f3185a74710` | **Adaptat**, P1. `.anula-factura`/modal/GET retirats; preservar vies actuals SIF i millores d'UC005. |
| `alumnes-factura.php` | O `ce505f9bf1e61ae46cac804a5a69fdbe8d18e5c9`; D `46c272b09ac4a0cd288e5c31d1dcf4ae208fa4cc`; C `7780fe35a1d10997f7d2b53658786998f24524f2` | **Adaptat**, P2. Consumidors UC001/005/007/049 ja presents; no representa una UI general de refund verificat. |
| `css/alumnes-factura.css` | O = D = C `e8a8ec6d225f7736895a0d9c863677d33ae7d65f` | **Ja consolidat**, P3. Igualtat exacta; cap promoció necessària. |
| `ajax/alumnes/mostrarModalAnulaFactura_Factures.php` | O `35ff5fb35083f8820a8f79ce26e9beb5b1309876`; D `b4e57599e88a35bd8734a3466e98b55d6967fa27`; C absent | **Substituït**, P1. Modal de la via retirada amb els consumidors retirats; absència deliberada, no fitxer a promocionar. |
| `SifAuthenticatedActor.php` | D = C `74f5970bf8bb12ff68cf00cce93b71d19b10f4b7` | **Ja consolidat**, P1. Context actual d'actor; identitat de sessió no prova titularitat bancària. |
| `LegacyInvoiceReadContext.php` | D `9aa7ac23ae848ec992e417392b457e4f33f58067`; C `d9454dffa94b5344d2380c75c4357a61f579d755` | **Adaptat**, P2. Resolució/read context millorat a main; no regressar al D. |
| `ajax/alumnes/efectuarPagament.php` | O `ff46d67acc3e3a85ccca76b13b9add6f3d55deb3`; D `c8494ae641e924352e5cb92b81bfd1278761c659`; C `53f33abbaad228a314784f9623ef79434beee384` | **Adaptat**, P1. Conservar gate 503 de cobrament; no obrir-lo com a via refund ni duplicar front UC002. |
| `ajax/alumnes/analitzarFitxerTPV.php` | O `53eec59f457333b8c110ea432d9cc8bc0202cb01`; D `eb105544b12a77c7d52750dc07b5c8d64a77b3e0`; C absent | **Pendent de determinar**, P2. D adapta POST/rols/upload/hash/actor/parser cap a `reconcileTpvFile`, sense crear pagaments/factures ni TXT llegat. Promoció a coordinar amb front TPV/UC010/025 i client canònic; no és el writer UC028 ni es copia aïlladament. |

La variant `codi-drive/intranet-nova-canvis-verifactu/Intranet.php` (blob `85ba427e683281a9649163cf1dc225be7ae098bb`) conserva el mateix cos de `anularFactura` que O/D: l'absència d'una implementació segura allà no justifica restaurar numeració, factura negativa ni escriptura fiscal antiga. No s'ha modificat cap font O/D, copiat secrets o reactivat una via retirada.

## 5. Documentació revalidada, històric i promoció

| Font / destí | Classificació | Acció i evidència |
| --- | --- | --- |
| `documentacio-pendent-validacio/06-fitxes-funcionals/uc-028.md`, blob `85a5d33025477bab375321e3cea35307a1df9ceb` | Adaptat documentalment; històric preservat | P3. Estat històric STRUCTURED_DRAFT_NEEDS_CASE_REVIEW / NOT_COMPLETE; no es promociona íntegre. El README nou identifica només els punts SUPERADA PER aquesta revalidació. |
| `documentacio-pendent-validacio/07-uml-integrat/uc-028-registrar-devolucio.md`, blob `43bfdd95341c3367ae6c79c9ed66a01a1f4eb32e` | Adaptat documentalment; històric preservat | P3. Seqüència actual i errors/recuperació revalidats al dossier nou, mantenint font antiga. |
| `documentacio/04-casos-us/UC-028/README.md` | Adaptat: dossier canònic nou | P3. Contracte vigent, límits, referències de decisions i estats separats. No declara nova aprovació fiscal. |
| `documentacio/04-casos-us/UC-028/01-auditoria-recorregut-2026-10-28.md` | Adaptat: auditoria canònica nova | P3. Traça, rutes, persistència, errors, fronts, SHA i pendents comprovats. |
| `documentacio/04-casos-us/UC-028/02-matriu-consolidacio-2026-10-28.md` | Adaptat: aquesta matriu | P3. Origen/destí, dependència, estat, acció, prioritat i evidència del lot. |
| `documentacio/05-proves-i-evidencies/UC-028/2026-10-28/` | Adaptat: evidència nova | P1/P3. Logs abans/després, manifest de blobs i tall dels fronts; distingeix estàtica, PHP simulat i entorn no executat. |

La consolidació publicada és el sublot independent de codi i documents anterior. Els fronts oberts, decisions i verificacions d'entorn continuen pendents; cap d'aquests estats es converteix en «ja desplegat» o «UC completa».
