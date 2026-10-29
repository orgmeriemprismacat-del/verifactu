# UC-003 — Auditoria documental i contracte verificat (29/10/2026)

**Estat:** DOCUMENTACIÓ PARCIAL al tall de main; aquest document és una consolidació documental candidata, no evidència d'E2E ni de desplegament.  
**Main auditat:** `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (29/10/2026).  
**Abast:** nucli asíncron de recepció Redsys, custòdia signada, notificació, cua, worker, terminal, recuperació i dependències de liquidació; no certifica totes les variants comercials ni la fiscalitat global.  
**Convenció:** [AGENTS.md](../../../AGENTS.md), [protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [registre](../../../00-control/01-governanca/registre-decisions.md), [decisions de fraccionament](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md). No es crea ni s'aprova una decisió nova.

## 1. Fonts i prioritat

- Executable i SQL canònic: `sif/` al SHA fixat; no és una constatació del servidor real.
- [Dossier UC-003](README.md) i [consolidació postmerge 18/10](23-consolidacio-postmerge-2026-10-18.md) són antecedents; els fitxers [00](00-fitxa-funcional-quatre-estats.md), [01](01-inventari-traçabilitat-i-reorganitzacio.md), [02](02-uml-contrastats.md) i [03](03-proves-riscos-i-gates.md) descriuen explícitament main del 09/10 i **no són representacions actuals del codi**.
- [UML viu proposat](25-uml-vigent-2026-10-29.md), [fiscal/proves/acceptació](26-fiscal-proves-i-evidencies-2026-10-29.md), [contracte executable i estats](27-contracte-runtime-estats-i-recuperacio-2026-10-29.md) i [QA reproduïble](28-pla-acceptacio-i-evidencia-reproduible-2026-10-29.md) i [reconciliació PR històriques](29-reconciliacio-documental-pr211-pr156-2026-10-29.md) amb [matriu H01–H32](30-matriu-32-oracles-historics-vs-main-2026-10-29.md) complementen, sense substituir ni duplicar les decisions i guies globals.
- Històrics `original/`, `codi-drive/` i `documentacio-pendent-validacio/`: contrast, no font executable, no editar.

## 2. Fitxa funcional i límits

**ID i nom:** UC-003 — Processar cobrament Redsys asíncron.

**Objectiu i abast:** rebre un POST bancari validat, conservar una prova signada, correlacionar-lo amb la intenció SIF i crear/reutilitzar un sol job fiscal; un worker reclama el job i delega la factura i el cobrament als serveis SIF de les UC propietàries. El retorn del navegador **no** confirma un cobrament.

**Actors:** Redsys (notificador), WEB/checkout (productor d'intenció a través de UC-063), receptor HTTP PAY, operador de cua/incident amb permisos propis, worker CLI, BD SIF i serveis emissors de factura/cobrament; WEB/INTRANET participen només en les integracions de consum i projecció corresponents.

**Precondicions:** ruta PAY correcta; POST amb camps de signatura escalar i de longitud admissible; clau/merchant configurats al servidor; signatura i dades Redsys vàlides; per a liquidació automàtica, intenció `PENDING` no caducada i coherent amb DS_ORDER, import, divisa i terminal; esquemes i permisos SIF desplegats (encara no verificat en cap entorn en aquesta auditoria). El callback amb clau retirada o intenció caducada va a quarantena/revisió, no a liquidació automàtica.

**Entrades i sortides:** POST `Ds_SignatureVersion`, `Ds_MerchantParameters`, `Ds_Signature`; dins del payload signat, ordre, import en cèntims, resposta, transacció, moneda i terminal. Sortida JSON d'ingrés amb `ok`, `duplicate`, `ds_order`, `status`, `queue_status` i, si correspon, `uuid_job`. Retorns 405 per no POST, errors de validació, o 500 genèric; els casos signats anòmals coneguts poden retornar `status=REVIEW` després de quarantena. Cap resposta HTTP d'ingrés és justificant fiscal.

**Flux principal actual al commit:**
1. `sif/public/api/redsys/callback.php` valida mètode i envelope, carrega configuració i `RedsysSignatureValidator::decodeAndVerify` (V2 o V1 només si la configuració l'admet).
2. Adquireix un `GET_LOCK` per DS_ORDER amb `RedsysOrderCriticalSection`; conserva `redsys_signed_callback_evidence` en un commit durable separat.
3. Clau retirada, contradicció signada, absència d'intenció, incoherència o caducitat: quarantena/revisió governada pel receptor; **no es converteix** en job fiscal automàtic.
4. `PaymentActionGateway` obre la transacció canònica; `RedsysCallbackService::receiveAuthorizedCallbackInTransaction` bloqueja intenció, comprova correspondència i desa notificació. Resposta VALIDATED encua un job; resposta denegada ERROR no encua; replay idèntic consulta el job ja existent.
5. El worker CLI `process-redsys-callback-queue.php` recupera leases caducats, reclama amb `LOCKED_BY + ATTEMPTS` i revalida propietat després d'adquirir el lock per DS_ORDER i la custòdia signada abans de qualsevol efecte econòmic.
6. `RedsysCallbackDispatcher` deriva el `SOURCE_TYPE` amb el `SNAPSHOT_JSON` als handlers CURS, PACK, GRUP, REGAL, USOC_ALUMNE o el flux de deute retirat habilitat, segons configuració; el servei propi decideix facturar o reutilitzar i registrar CHARGE/assignacions SIF.
7. `RedsysLegacySyncingProcessor` executa les projeccions postcommit que siguin aplicables. `RedsysCallbackWorker` exigeix `ok===true`, `uuid_factura` i `uuid_payment` no buits, classifica el terminal i persisteix `PROCESSED` amb fencing.
8. Errors transitoris: `RETRY` amb esperes 1, 5, 15 i 60 minuts segons intent; conflictes funcionals 409/422 o esgotament: `INCIDENT`, journal i dades redaccionades. Un claim perdut no pot modificar el propietari nou.

**Postcondicions:** notificació i custòdia bancària correlacionables; com a màxim un job per notificació; `PROCESSED` només amb els dos UUID i estat coherent. La **unicitat econòmica end-to-end** depèn també de les UC-001/002/004/014/015/016 i del model de dades real: no queda demostrada per la sola comprovació dels dos UUID.

**Errors i casos límit:** signatura, merchant, divisa o transacció no vàlids; camps arrays/oversize; import/terminal diferents; clau històrica; ordre d'identitat binària diferent malgrat col·lació SQL; ordre desconeguda; autorització caducada; notificació duplicada o contradictòria; worker doble/caducat; resultat `ok=false` o incomplet; error després de commit SIF; release de lock fallit pre/post terminal; DB inaccessible; variants no admissibles/multireceptor; projecció WEB no disponible. La classificació `REVIEW` no autoritza autoemissió.

**Regles pròpies:** autenticació del callback servidor-servidor per MAC i credencials del comerciant; cap factura en HTTP; DS_ORDER signat exacte; custòdia durable anterior a liquidació; mutex DS_ORDER; fencing de claim i idempotència SIF; prohibició de fals terminal; separació entre cobrament, factura, rectificació i projecció; dades sensibles redaccionades. Per a fraccions i receptors, prevalen les decisions transversals i la UC propietària, no una regla inventada aquí.

**Dependències:** UC-063 (intenció), UC-014/015/016 (CURS/PACK/GRUP), UC-017 (REGAL, sense activació), UC-019/013 (consum segons variant), UC-001/002/004 (factura/cobrament/cobertura), UC-008/051/052/081 (incidències, quarantena i operació), UC-047 (projecció WEB), UC-054/074/075 i serveis SIF globals (registre fiscal, emissió, AEAT, documents), UC-086 (auditoria de pagament), UC-088 (receptor mixt). No s'atribueix a UC-003 el comportament d'aquestes altres UC sense verificació separada.

## 3. Inventari de codi i contractes reals

| Component / ruta relativa a arrel | Contracte verificat per lectura | Estat |
|---|---|---|
| [callback.php](../../../sif/public/api/redsys/callback.php) | POST/405, control d'envelope, V1 retirada en quarantena, journal, PaymentActionGateway, REVIEW/JSON | MAIN |
| [RedsysSignatureValidator.php](../../../sif/src/Service/RedsysSignatureValidator.php) | V2 HMAC_SHA512, compatibilitat V1, merchant, moneda 978, transacció 0, import en cèntims | MAIN |
| [RedsysCallbackService.php](../../../sif/src/Service/RedsysCallbackService.php) | `receiveAuthorizedCallbackInTransaction`, intent FOR UPDATE, duplicat/expiry/ERROR/REVIEW/QUEUED | MAIN |
| [RedsysNotificationRepository.php](../../../sif/src/Repository/RedsysNotificationRepository.php) | `findByDsOrder` amb `BINARY`; relectura exacta després de MySQL 1062 | MAIN |
| [RedsysSignedCallbackEvidenceRepository.php](../../../sif/src/Repository/RedsysSignedCallbackEvidenceRepository.php) | `archiveVerified`, `assertWorkerMaySettle`, custòdia/guard REVIEW | MAIN |
| [RedsysSignedCallbackReviewService.php](../../../sif/src/Service/RedsysSignedCallbackReviewService.php) | quarantena i incidència d'evidència signada | MAIN |
| [RedsysOrderCriticalSection.php](../../../sif/src/Service/RedsysOrderCriticalSection.php) | `GET_LOCK/RELEASE_LOCK` de sessió sobre hash DS_ORDER | MAIN |
| [RedsysCallbackQueueRepository.php](../../../sif/src/Repository/RedsysCallbackQueueRepository.php) | claim, reaper, `LOCKED_BY+ATTEMPTS`, transicions i resultat terminal defensiu | MAIN |
| [RedsysCallbackWorker.php](../../../sif/src/Service/RedsysCallbackWorker.php) | preflight de claim, journal, processament, normalització de fiscal_status, terminal/retry/incident | MAIN |
| [RedsysWorkerResultClassifier.php](../../../sif/src/Service/RedsysWorkerResultClassifier.php) | estats terminals i dos UUID obligatoris per èxit | MAIN |
| [RedsysCallbackDispatcher.php](../../../sif/src/Service/RedsysCallbackDispatcher.php) | dispatch per `SOURCE_TYPE` i `SNAPSHOT_JSON` | MAIN |
| [RedsysLegacySyncingProcessor.php](../../../sif/src/Service/RedsysLegacySyncingProcessor.php) | postcommit WEB/outbox; gate `SIF_UC047_WEB_WRITE_ENABLED` | MAIN, activació no acreditada |
| [CLI worker](../../../sif/scripts/process-redsys-callback-queue.php) | només CLI, `--worker-id`, `--limit=1..100`, `--ds-order`; gate PROD explícit | MAIN |
| [PAY manifest](../../../sif/config/pay-domain-deployment.json) | llista de codi a empaquetar; **no acredita build físic ni hosting** | MAIN |

**Límit transaccional clau:** el journal signat té commit propi abans de l'operació canònica; la reclamació del job i el registre SIF tenen fronteres diferents; la projecció WEB és posterior a efectes econòmics confirmats; la transició terminal també pot fallar i s'ha de recuperar sense repetir diners. Una transacció MySQL no és una transacció distribuïda WEB+SIF+Redsys.

**SQL versionat:** [intenció](../../../sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql), [cua](../../../sif/database/migrations/2026_06_19_000003_create_redsys_callback_queue.sql), [hardening notificació](../../../sif/database/migrations/2026_06_19_000004_harden_redsys_notifications.sql), [custòdia signada](../../../sif/database/migrations/2026_10_14_000001_add_redsys_signed_callback_evidence.sql), [revocacions](../../../sif/database/migrations/2026_10_12_000010_add_redsys_intent_revocation.sql). No hi ha prova en aquest tall que aquests DDL s'hagin aplicat íntegrament a sif_dev/sif_test/sif_pre/factures. `redsys_payment_intent.DS_ORDER` és UNIQUE amb col·lació unicode_ci al DDL inicial: comparar amb exactitud al codi és una garantia diferent de disposar d'una restricció física binària. No assumir claus foranes no declarades.

**Seguretat/privadesa:** hash/custòdia de payload signat amb accés restringit; no replicar MAC, secrets ni dades bancàries en documentació/logs/changesets. Les credencials històriques en `original/` exigeixen comprovació de revocació fora del Git; no reproduir-les ni modificar la font original. Cal validar fitxers/config reals i rol de l'operador en TEST/PRE.

## 4. PR i issues contrastades

| Referència | Estat GitHub revisat | Interpretació |
|---|---|---|
| #587, #602, #750, #901, #994, #1014, #1043, #1112, #966 | MERGED | components del nucli, health, proves i/o documentació recuperats |
| #898, #968, #1042, #946, #838 | MERGED | dependències compartides: journal signat, quarantena, preflight, WEB/projecció |
| #211, #156, #267, #314, #340 | CLOSED, NO MERGED | fonts històriques, **no** prova d'integració directa |
| #976 i #856 | OPEN, NO MERGED | variants GRUP i multireceptor: documentar com a dependències de les seves UC |
| [issue #1135](https://github.com/orgmeriemprismacat-del/verifactu/issues/1135) | OPEN | validació TEST/PRE, MySQL8, Redsys sandbox, manifests/hosting, E2E pendents |
| issues #721, #752, #368 | **OPEN** | #721/#752: deltes de PR històriques no declarables absorbits; **#368:** verificació física de factura, pagament i assignacions quan job és PROCESSED; cap es tanca per inferència |

## 5. Auditories de coherència i discrepàncies

| ID | Descripció | Evidència / impacte | Decisió documental |
|---|---|---|---|
| DOC-003-01 | Fitxa 00, inventari 01, UML 02 i gates 03 descriuen mancança de fencing i fals `PROCESSED` | main actual inclou `assertCompletedResult`, classifier i `LOCKED_BY+ATTEMPTS` | **DESACTUALITZATS** com a descripció actual; conservar com a històric |
| DOC-003-02 | UML antic omet journal signat, lock compartit ingress/worker, auditoria UC086 i guard preefecte | callback, worker i repositories actuals | actualitzar la vista amb [25](25-uml-vigent-2026-10-29.md) |
| DOC-003-03 | Dossier 23 indica 23 dependències principals + 2 projecció del manifest | [runner actual](../../../sif/tests/run-uc003-release-manifest-contract.php) declara **30** principals + 2 projecció, verificació del manifest només estàtica | retallar afirmació a fotografia 18/10; **no** repetir recompte com a actual |
| DOC-003-04 | El README cita #968/#1042/#946 com a fronts no absorbits | estats GitHub ara MERGED; #976/#856 encara OPEN | diferenciar estats actuals, no alterar ownership comercial |
| DOC-003-05 | Docs inicials traten callback contradictori principalment com error 409 | receptor actual captura anomalies signades conegudes i retorna REVIEW/quarantena; errors no classificats propaguen | contracte JSON detallat en aquest dossier i [26](26-fiscal-proves-i-evidencies-2026-10-29.md) |
| DOC-003-06 | Hi ha tests escrits i resultats locals històrics | no s'ha executat PHP, MySQL ni callback a cap entorn per aquesta auditoria | no declarar PASS nou; [matriu](26-fiscal-proves-i-evidencies-2026-10-29.md) |
| DOC-003-07 | Aplicació real SQL/flags/cron i deploy desconeguts | llista de migracions i manifests no prova host real | mantenir NO VERIFICABLE operatiu |
| DOC-003-08 | Dos UUID de resultat poden ser strings no buits però referencialment inexistents o desvinculats | [issue #368](https://github.com/orgmeriemprismacat-del/verifactu/issues/368) **OPEN**; DDL de job sense FK a factura/payment | **PENDENT prova referencial MySQL** amb invoice, payment i assignacions; no certificar integritat econòmica global |
| DOC-003-09 | El guard del worker permet 0 evidències signades en jobs previs al desplegament de custòdia | `RedsysSignedCallbackEvidenceRepository::assertWorkerMaySettle` retorna en consulta buida per compatibilitat; no s'ha delimitat cohort real | Registrar excepció històrica i prova #1135; **no afirmar custòdia obligatòria en tot job de qualsevol època** |
| DOC-003-10 | Declaració general del SIF no és absent, però només hi ha esborrany 1.0.0 en documentació pendent de validar | [Esborrany SIF](../../../documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md), «NO SUSCRIBIR»; UC-046/083 de versió/activació històriques | Classificar ESBORRANY PRESENT / formalització i accessibilitat pendents, sense declaració específica per UC |
| DOC-003-11 | Les PR #211 i #156 tancades no acrediten absorció ni paritat de 32 oracles històrics | [Matriu de procedència 29](29-reconciliacio-documental-pr211-pr156-2026-10-29.md): 71/37 rutes, 24/11 sense mateixa ruta a main | Documentar dependència #721/#752 per comportament i prova; no recrear classes obsoletes |

## 6. Matriu requisit → documentació → UML → codi → prova → estat

| Requisit | Documentació | UML | Codi/SQL | Prova existent (no reexecutada) | Estat evidenciat |
|---|---|---|---|---|---|
| R01 signatura/merchant/versió i envelope | 24 §2–3 | 25 seq ingress | SignatureValidator, callback.php | RedsysCallbackTest; SignatureValidatorTest | IMPLEMENTAT, test existent |
| R02 primera custòdia signada / quarantena | 24 §2–3, 26 | 25 seq ingress/estats | SignedCallbackEvidenceRepository, ReviewService, migration 10/14 | RedsysIngressRecoveryTest; SignedCallbackEvidenceTest | IMPLEMENTAT, E2E pendent |
| R03 identitat DS_ORDER exacta / replay 1062 | 24 §3 | 25 ingress/ER | NotificationRepository | run-uc003-notification-order-exact-no-db.php | IMPLEMENTAT, test històric PASS #1112 |
| R04 no cobrar en HTTP i deduplicar cua | 24 §2–3 | 25 seq ingress/ER | CallbackService, QueueRepository | RedsysCallbackTest, AsyncFlowTest | IMPLEMENTAT, MySQL pendent |
| R05 expiració, clau retirada, REVIEW | 24 §2–3 | 25 ingress/estats | callback, CallbackService, ReviewService | RedsysCallbackTest, IngressRecoveryTest | IMPLEMENTAT, E2E pendent |
| R06 fencing claim/reaper/concurrència | 24 §2–3 | 25 worker/estats | QueueRepository, OrderCriticalSection, Worker | RedsysCallbackWorkerTest, IngressRecoveryTest | IMPLEMENTAT, dues sessions reals pendents |
| R07 terminal tècnic dos UUID + status | 24 §2–3 | 25 worker/estats | Worker, Classifier, QueueRepository | run-uc003-queue-terminal-contract.php, WorkerTest | IMPLEMENTAT; **integritat referencial #368 NO verificada** |
| R08 release lock pre/postterminal | 24 §2–3 | 25 worker/estats | Worker | run-uc003-postterminal-release-no-db.php | IMPLEMENTAT, test històric PASS #1043 |
| R09 liquidació comercial factura+CHARGE | 24 §2 + decisions frac | 25 worker/components | Dispatcher i handlers UC-014/015/016/002 | EndToEndSimulatedTest i tests variants | COMPARTIT; E2E no acreditat |
| R10 recuperació postcommit i projecció WEB | 24 §2–3 | 25 worker/components | LegacySyncingProcessor + UC-047 | ingress recovery i regressions de variant | PARCIAL com a certificació global |
| R11 fiscal hash/AEAT/PDF/QR | 26 i dossier global SIF | 25 fronteres component | UC-001/054/074/075, no el callback | tests SIF d'altres UC | INDIRECTE; no verificar aquí |
| R12 release segura i migracions | 24 §3, 26 + 28 | 25 ER + shared deployment | manifest, migracions, runner release | run-uc003-release-manifest-contract.php | NOMÉS DECLARAT; host/BD no verificats |
| R13 excepció prejournal històrica | 27 §3 | 25 worker/estats + nota | SignedEvidenceRepository::assertWorkerMaySettle | RedsysIngressRecoveryTest; prova històrica específica pendent | DESCRIT, validació de cohort real pendent |
| R14 declaració del SIF per versió | 26 §1 i esborrany global històric | NO APLICABLE UML propi | UC-046/083 de versió i activació | verificació d'artefacte i signatura pendent | ESBORRANY GLOBAL PRESENT, sense conformitat acreditada |
| R15 oracles històrics de cobertura UC-004/multiorigen | 29 §5 | 25 seq worker/ER | CoveredInvoicePaymentContract, CourseSettlementHandler, handlers variants | 32 mètodes històrics #211 vs tests main comparats nominalment | PARCIAL, equivalència i MySQL pendents |

La columna de prova indica **existència versionada** o PASS històric expressament identificat, mai PASS del SHA actual si no s'ha reexecutat.

## 7. Cobertura documental al tall preconsolidació

**Unitat de càlcul:** 12 blocs obligatoris, cadascun puntua 1 només si el conjunt anterior és complet, actual, coherent i traçable **en main**; parcial/desactualitzat/no verificable puntuen 0. Blocs: (1) identitat/actors **COMPLET**, (2) pre/post/flux **PARCIAL**, (3) alternatius/errors **PARCIAL**, (4) regles i I/O **PARCIAL**, (5) estats **DESACTUALITZAT**, (6) dependències **PARCIAL**, (7) API/seguretat **PARCIAL**, (8) transaccions/SQL **PARCIAL**, (9) proves/acceptació **PARCIAL**, (10) UML **DESACTUALITZAT**, (11) pont fiscal **PARCIAL**, (12) governança/separació estats **COMPLET**. **Cobertura estricta inicial: 2/12 = 16,7%.** Això no significa absència del 83,3% de fitxers: mesura *completitud actual*, no presència.

**Cobertura del paquet documental de la PR #1422 (després de la consolidació, no integrada a main):** els mateixos **12/12 blocs** disposen ara d'una secció explícita, referències al codi de `main@6a92f061...`, UML o justificació d'ús compartit, i d'una matriu de proves o de pendents corresponent als documents 24–30. Aquesta dada és **100% de presència estructurada dels blocs documentals en PR**, **NO** 100% de correcció funcional, d'equivalència amb els oracles antics, de compliment tributari ni de cobertura de tests executats. La cobertura *estricta integrada a main* roman **2/12 = 16,7%** al SHA auditat mentre la PR sigui pendent. Per certificar **DOCUMENTACIÓ COMPLETA**, cal encara integrar-la, comprovar render UML i revisar les qüestions materials obertes #368/#721/#752 i la traça del SIF global, o deixar-ne els límits acceptats formalment; no donar per fet aquest tancament per la mera presència de text.

**UML:** sis perspectives necessàries: cas d'ús, activitats, seqüència, estats, components/classes i ER. El document 02 conté les cinc primeres en forma històrica però **no actual**; l'ER no es troba com a diagrama específic UC-003 en el dossier revisat. [25](25-uml-vigent-2026-10-29.md) cobreix les sis com a candidata; no comptar integrada fins merge. Topologia física compartida a [ENVIRONMENTS](../../../sif/config/ENVIRONMENTS.md), sense duplicar diagrama de desplegament.

**Pendent material #368:** l'existència dels camps `UUID_FACTURA` i `UUID_PAYMENT` al job i la condició de no-buits no imposen FK a `factura` i `payment_transaction`. El tancament ha d'acreditar amb consultes i proves MySQL8 que la factura existeix, que el CHARGE existeix i que les assignacions corresponen al pagament i a l'origen correctes, incloses fraccions i multiinscripció. No es canvia ara el codi ni es considera resolta la issue. Aquest pendent impedeix certificar la integritat E2E només amb el test terminal.

**Límit del tancament:** els nous documents reconcilien allò inspeccionat, però la consistència de totes les variants comercials, la declaració responsable global, QA d'entorn i els documents d'altres UC s'han de revisar al seu propietari. La PR documental no acredita cap millora del codi, ni E2E, ni autoritza deploy.

## 8. Accions i estat final

1. Publicar 24, 25 i 26 només en branca documental, indexar al README; preservar snapshots 00–23 i evidències.
2. Revisar la PR i comparar-la amb main actual abans de merge; fer validació de Mermaid/rutes, comprovar que només hi ha Markdown.
3. Mantenir #1135 com a tracker de proves d'entorn i contrastar #721/#752/#368 sense tancar-los automàticament.
4. Reutilitzar la [declaració responsable candidata 1.0.0 del SIF](../../../documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md), actualment **esborrany pendent de validar i subscriure**, i el circuit global de versions/activació UC-046/083. **No** crear declaració individual UC-003 ni moure/finalitzar l'esborrany en aquesta PR.
5. Verificar aplicació real de migracions, flags, credencials, cron, bundle i proves en TEST/PRE en un procés separat autoritzat.

**Veredicte documental preintegració: PARCIAL.** Si aquesta PR s'obre, l'actualització està **PREPARADA EN PR**, no integrada a main. L'estat de desenvolupament del nucli i el GO operatiu són dimensions independents.
