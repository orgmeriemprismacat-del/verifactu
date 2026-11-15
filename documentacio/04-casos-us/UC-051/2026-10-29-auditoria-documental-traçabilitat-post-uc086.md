# UC-051 — Auditoria documental i matriu de traçabilitat post-UC-086

> **PRECEDÈNCIA 02/11/2026:** aquest dossier audita `main@6a92f061...` (29/10). El [nou contrast sobre `main@dd9fb575...`](2026-11-02-revalidacio-main-manifest-i-gates.md) verifica que els blobs principals del receptor no han canviat, però el **manifest PAY sí**: ara 1.505 SIF / 150 WEB / 760 WEB-runtime. Utilitzar el nou contrast per a l'estat de release; conservar els 963/124/673 només com a fotografia històrica.


**Data de tall:** 29/10/2026. **Main auditat:** [6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7](https://github.com/orgmeriemprismacat-del/verifactu/commit/6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7).
**Estat:** DOCUMENTACIÓ PARCIAL a main; aquest document és una proposta documental pendent de merge. **Cap afirmació de QA d'entorn o desplegament.**
**Propietat:** UC-051, recepció/qualificació de callback Redsys anòmal. UC-003/052 són propietàries de cua i worker; UC-086, de l'auditoria d'accions de pagament.
**Objectiu del delta:** posar al dia la relació entre els documents del 18/10 i els canvis de codi a main del 26/10, sense duplicar l'especificació històrica ni establir decisions noves.

## Documents complementaris de consolidació (mateixa PR, no main)

- [Especificació funcional vigent, pre/postcondicions i contracte HTTP](2026-10-29-especificacio-funcional-i-contracte-http.md).
- [Criteris d'acceptació i matriu detallada de proves](2026-10-29-criteris-acceptacio-matriu-proves.md).
- [Runbook d'observabilitat i recuperació només de lectura](2026-10-29-runbook-observabilitat-i-recuperacio.md).
- [Encaix Veri*Factu / SIF, exigències legals globals i límits d'UC-051](2026-10-29-encaix-verifactu-sif-i-control-documental.md).
- [Cinc diagrames Mermaid contrastats](2026-10-29-uml-contrastat-post-uc086.md).

**Cobertura documental de main a la data del tall: 9/15 apartats (60%).** Aquesta continuació omple textualment els sis àmbits pendents **a la PR**, però encara requereix revisió, indexació canònica i merge; no converteix en PASS els tests/entorns no executats. El README d'UC-051 continua reservat a la reconciliació amb PR #1158.

## 1. Precedència i fonts verificades

1. [AGENTS.md](../../../AGENTS.md), [protocol de decisions](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [registre canònic](../../../00-control/01-governanca/registre-decisions.md), [criteri dels quatre àmbits](../../../00-control/01-governanca/DEC-DOC-QUATRE-AMBITS-2026-10-17-01.md).
2. [Contracte Redsys caducat i primer REVIEW](../../03-contractes-i-integracions/REDSYS-CALLBACKS-CADUCATS-2026-10-12.md), DEC-REDSYS-2026-10-12-01 i DEC-REDSYS-REVIEW-FIRST-2026-10-12-01; DEC-FRAC-2026-10-11-01/05. No es canvien decisions.
3. [Dossier postmerge 18/10](2026-10-18-estat-postmerge-main.md), [dossier de composició](2026-10-18-composicio-receptor-manifest-main.md), [README UC-051](README.md) i [evidència històrica 120 PASS](evidencia-php-8-runners-2026-10-17.json). La informació de 18/10 és una **fotografia**, no prova que els blobs de 29/10 siguin idèntics.
4. [UC-086: workers i quarantena signada](../UC-086/02-workers-exportacions-i-productors-2026-10-26.md) i [integració a main](../UC-086/09-integracio-main-2026-10-26.md).
5. [UML històric no validat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-051-callback-redsys-anomal.md) i [fitxa genèrica històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-051.md) **NO PROMOGUTS**: contenen estats/fites superats per codi posterior.
6. [Diagrames contrastats d'aquest tall](2026-10-29-uml-contrastat-post-uc086.md).
7. PR [#968](https://github.com/orgmeriemprismacat-del/verifactu/pull/968) MERGED (bdc13ab8); [#1148](https://github.com/orgmeriemprismacat-del/verifactu/pull/1148) MERGED (055e37d7); [#1158](https://github.com/orgmeriemprismacat-del/verifactu/pull/1158) OPEN (nova evidència de 25 PASS, no integrada); [#917](https://github.com/orgmeriemprismacat-del/verifactu/pull/917) CLOSED, NO MERGED, recuperació històrica documentada; [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) OPEN, front GRUP independent; [issue #1085](https://github.com/orgmeriemprismacat-del/verifactu/issues/1085) OPEN, QA/entorn.
8. **Canvis posteriors als dossiers UC-051:** commit [819af725](https://github.com/orgmeriemprismacat-del/verifactu/commit/819af725a6783fbf72b795e8ef61d1c03f636e81) de 26/10 modifica el callback, RedsysCallbackService i RedsysSignedCallbackReviewService (UC-086); commit [ce67d9bf](https://github.com/orgmeriemprismacat-del/verifactu/commit/ce67d9bfe22dccaf8389e0e46a4039b032992bba) modifica el guard de liquidació de l'evidència signada (UC-013).

### Blobs actuals inspeccionats, NO els del dossier 18/10

| Implementació (main auditat) | Blob actual | Relació |
| --- | --- | --- |
| [sif/public/api/redsys/callback.php](../../../sif/public/api/redsys/callback.php) | 07933f95ec31767e2db47a9ad97d2229d6b09546 | Adaptador HTTP, custòdia, gateway d'auditoria, quarantena |
| [sif/src/Service/RedsysSignedCallbackReviewService.php](../../../sif/src/Service/RedsysSignedCallbackReviewService.php) | 3fefc01d207a359650ab041868b09325f4b11771 | Barrera REVIEW independent, reparació/reús incident i auditoria UC-086 |
| [sif/src/Service/RedsysCallbackService.php](../../../sif/src/Service/RedsysCallbackService.php) | 49fa0c87b45ec30e387896a8bd90d35fc7fe364b | Estat intenció, notificació, duplicats, incidència i cua |
| [sif/src/Service/RedsysSignatureValidator.php](../../../sif/src/Service/RedsysSignatureValidator.php) | d61a1cbcd7d5dd35697ed7859f6b73cacb60b889 | Signatures V1/V2 i normalització |
| [sif/src/Repository/RedsysSignedCallbackEvidenceRepository.php](../../../sif/src/Repository/RedsysSignedCallbackEvidenceRepository.php) | 34f7ce049eb23759a123c869aa7c7bc5a98ddb6b | Custòdia signada, col·lisions, barrera del worker |

**Desajust documental concret:** el dossier postmerge del 18/10 cita blobs del callback 9f9f95b3... i del servei REVIEW 14e98d9f...; aquests dos blobs **no** són els de main auditat. Les seves conclusions bàsiques continuen essent útils, però ometen la nova auditoria UC-086 i el guard posterior UC-013.

## 2. Fitxa funcional de la frontera real

**Identificador i nom:** UC-051 — callback Redsys denegat, tardà, duplicat o contradictori. **Finalitat:** conservar el rebut bancari signat i impedir que un callback que no sigui acceptat legítimament generi feina econòmica/fiscal automàtica. **Actors:** Redsys (emissor HTTP), adaptador PAY/SIF, serveis de recepció, custòdia, incidents i auditoria; equip autoritzat de conciliació en una UC separada. WEB, INTRANET i AEAT **no** són escriptors directes d'aquesta recepció.

**Entrada pública:** POST a /api/redsys/callback.php amb Ds_SignatureVersion, Ds_MerchantParameters i Ds_Signature; es valida MAC (HMAC_SHA256_V1 o HMAC_SHA512_V2), codi de comerç, ordre, import, moneda i terminal. L'endpoint protegeix tipus d'entrada i límits de 16.384 bytes per merchant parameters i 256 per signatura; la validació tracta formes JSON malformades. Les credencials V1 retirades s'accepten exclusivament com a evidència de revisió, mai com a liquidació normal.

**Precondicions d'acceptació automàtica:** ordre/intenció coherent, import/divisa/terminal concordants, signatura vigent, primera autorització amb intenció PENDING i no caducada. El valor NULL històric d'EXPIRES_AT no és per si mateix caducitat. El servei rellegeix intenció i notificació amb bloqueig a BD. Una notificació ja VALIDATED pot ser duplicat legítim després de la caducitat sense reprocessar.

**Flux concret inspeccionat:**
1. Denegar mètode no POST (405), verificar tipus i mida de camps, iniciar bootstrap/configuració, validar signatura i mercat.
2. Bloquejar la DS_ORDER amb RedsysOrderCriticalSection. RedsysSignedCallbackEvidenceRepository::archiveVerified desa l'evidència signada en una **transacció pròpia i confirmada** abans de la classificació canònica; el mateix DS_ORDER/hash és idempotent i la col·lisió d'identitat es rebutja.
3. Si la clau és V1 retirada o l'evidència existent ja és REVIEW_REQUIRED, anar a quarantena. RedsysSignedCallbackReviewService confirma primer REVIEW_REQUIRED en transacció pròpia i després cerca/reutilitza/obre la incidència, actualment amb PaymentActionGateway/PaymentActionEventRepository en el camí HTTP.
4. En la via ordinària, PaymentActionGateway encapsula receiveAuthorizedCallbackInTransaction: cerca la intenció per ordre, comprova import/divisa/terminal i compara la notificació existent.
5. **Primera autorització PENDING, coherent i vigent:** notificació VALIDATED i job únic a redsys_callback_queue. **Denegació bancària:** notificació ERROR, sense job. **Primera autorització no PENDING/caducada:** notificació REVIEW i incidència REDSYS_CALLBACK_LATE_AUTHORIZED, sense job. **Duplicat exacte:** consulta el job existent sense recrear-lo. **Contradicció/ordre desconeguda/desajust** classificats al callback: rollback de la fase canònica, preservació de la custòdia prèvia, quarantena i incidència.
6. Si la transacció retorna REVIEW, marcar el journal REVIEW_REQUIRED. Alliberar el lock i emetre una única resposta JSON; errors crítics es sanejen com REDSYS_CALLBACK_FAILED (500). L'early 405 no comparteix el mateix cos JSON. Un HTTP o JSON favorable **no** acredita cobrament ni factura completats.

**Sortida de la via ordinària:** ok, duplicate, ds_order, status, queue_status i, quan hi ha job, uuid_job. La via de quarantena retorna status REVIEW i queue_status null, subjecte a la persistència crítica i a l'alliberament del lock. No atribuir un HTTP 200 garantit davant d'errors d'infraestructura.

**Postcondicions i regles:** signatura invàlida no es registra com a rebut bancari de confiança; el rebut signat reconegut es custodia sense esborrar-lo; REVIEW preserva evidència i impedeix liquidació automàtica, **no** inicia reemborsament, anul·lació fiscal ni emissió. VALIDATED només admet feina de cua; el processador posterior i la factura són responsabilitat d'altres UC. No deduplicar dues ordres diferents com si fossin una; fraccions legítimes, factura prèvia i cobertura d'empresa es validen en les fronteres econòmiques propietàries.

**Recuperació:** el commit de custòdia és independent del commit de notificació/incident. Un crash després d'arxivar no implica perdre el rebut; la marca REVIEW_REQUIRED també es confirma independentment de la reparació d'incidència. La reutilització de l'incident de late authorization exigeix concordança de DS_ORDER, hash, notificació REVIEW signada i identitat de l'incident. La recuperació/conciliació bancària humana d'un REVIEW terminal **no és implementada per UC-051**.

## 3. Persistència, APIs i dependències

| Peça | Propietari / responsabilitat | Notes d'auditoria |
| --- | --- | --- |
| redsys_payment_intent | UC-063/checkout, lectura UC-051 | UUID_INTENT, DS_ORDER, STATUS, EXPIRES_AT, import esperat, origen; [migració](../../../sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql) |
| redsys_notifications | UC-051/003 | Una notificació canònica per DS_ORDER; STATUS VALIDATED/ERROR/REVIEW i hash; [migració d'enduriment](../../../sif/database/migrations/2026_06_19_000004_harden_redsys_notifications.sql) |
| redsys_signed_callback_evidence | UC-051 | DS_ORDER+PAYLOAD_HASH únic, SIGNED_PAYLOAD_JSON privat, CAPTURED/REVIEW_REQUIRED; [migració](../../../sif/database/migrations/2026_10_14_000001_add_redsys_signed_callback_evidence.sql) |
| redsys_callback_queue | UC-003/052 | Job idempotent per notificació acceptada; [migració](../../../sif/database/migrations/2026_06_19_000003_create_redsys_callback_queue.sql) |
| redsys_payment_intent_revocation | UC-013 i retirades | [migració](../../../sif/database/migrations/2026_10_12_000010_add_redsys_intent_revocation.sql); el guard del worker consulta CANCELLED/REVIEW/revocació |
| errors_verifactu i payment_action_event | Incidents UC-051 / auditoria UC-086 | Distingir incidència operativa d'un registre fiscal AEAT. El gateway UC-086 no és una segona factura ni un segon CHARGE |
| factura, payment_transaction, payment_allocation, fact_rels, fiscal_queue, documents | UC fiscals i workers downstream | **Cap alta directa en el callback UC-051**; verificar a UC-003/002/014/015/016/036/AEAT segons canal |

**Contractes complementaris:** /api/redsys/intents/create.php i el guard [RedsysGenericIntentSourceGuard](../../../sif/src/Service/RedsysGenericIntentSourceGuard.php) són ingressos d'intenció previs a aquesta UC, no una segona ruta de callback. [process-redsys-callback-queue.php](../../../sif/scripts/process-redsys-callback-queue.php), RedsysCallbackWorker, dispatcher, handlers de CURS/PACK/GRUP/USOC i ReleaseManifest són dependències de consum/release, no acreditació de liquidació. PAY-DEV/PRE/PROD: contracte de [configuració d'entorns](../../../sif/config/ENVIRONMENTS.md), no verificació de secrets/cron/configuració efectiva.

**Seguretat i observabilitat:** el journal desa un sobre signat amb dades sensibles per a custòdia interna; limitar accés i exportació, no incorporar PAN/CVV, clau, signatures o payload complet a logs d'errors i canvis auditats. L'auditoria UC-086 fa servir request_id/correlation_id i terminals amb els límits de commit descrits al dossier UC-086. Falta verificació de permisos reals, retenció/backup, inspecció d'errors en hosting i evidència de reconciliació.

## 4. Matriu de requisits → documentació → UML → codi → prova → estat

**Estats:** INTEGRAT = documentació/codi observats a main; PROVA HISTÒRICA = PASS registrat en un SHA anterior; PENDENT = no verificat en el tall actual. Cap PASS d'aquest quadre significa E2E real.

| Req. | Documentació de main | UML | Codi main auditat | Prova/evidència | Estat |
| --- | --- | --- | --- | --- | --- |
| C51-01 Validar MAC V1/V2, ordre i format | Dossier 18/10 i contracte Redsys | Diagrama activitat nou | RedsysSignatureValidator; callback.php | run-uc051-signature-offline, signed-json-shapes; 120 PASS històrics | INTEGRAT, E2E pendent |
| C51-02 Custòdia signada abans del callback canònic | Dossier 18/10; migració 14/10 | Seqüència/ER nous | archiveVerified | run-uc051-callback-recovery-no-db; MySQL pendent | INTEGRAT, persistència real no revalidada |
| C51-03 REVIEW tardà, no PENDING, clau retirada | DEC-REDSYS i dossier | Activitat/estats nous | callback.php, RedsysCallbackService | Tests offline històrics, sandbox pendent | INTEGRAT, QA entorn pendent |
| C51-04 Replay idèntic i incidència canònica única | Dossier replay 17/10 | Seqüència/estats nous | RedsysSignedCallbackReviewService | run-uc051-canonical-review-replay-no-db | INTEGRAT, concurrència real pendent |
| C51-05 Duplicat VALIDATED sense reenqueue | Contracte Redsys 12/10 | Activitat/ER nous | RedsysNotificationRepository, queue, callback service | Regressions històriques | INTEGRAT, MySQL actual pendent |
| C51-06 Denegació/contradicció/desajust | Dossier 18/10 | Activitat/seqüència nous | RedsysCallbackService i quarantena HTTP | Offline parcial; inputs i resposta real pendents | PARCIAL |
| C51-07 Auditoria REQUESTED/terminal sense copiar sobre bancari | **Delta UC-086 no recollit al dossier UC-051 anterior**; UC-086 sí documentat | Seqüència nova | PaymentAuditContextFactory, PaymentActionGateway, PaymentActionEventRepository | Evidència UC-086 del 26/10; no repetida aquí | DOC COMPARTIT; QA específica UC-051 pendent |
| C51-08 Revocació entre cua i liquidació | UC-013 i UC-086, no dossier original UC-051 | Seqüència + estats nous | assertWorkerMaySettle (UC-013) | Prova segregada dependent | DOC COMPARTIT, integració/E2E pendent |
| C51-09 Cap mutació fiscal directa en REVIEW | DEC-REDSYS i dossiers UC-051 | Activitat/seqüència nous | Receptor només notificació/cua/incidència | Test zero-job offline; factura/CHARGE downstream pendent | INTEGRAT, proves de frontera pendents |
| C51-10 Manifest PAY i entorns | Dossier 18/10 (963/124/673, **tall antic**) | Desplegament UC compartit | pay-domain-deployment.json | run-uc051-release-manifest-contract.php / build complet pendents segons #1085 | NO VERIFICAT AL SHA ACTUAL |
| C51-11 Conciliació REVIEW i cobrament real | Issue #1085 i UC-052 | Diagrama tracta humana com a fora d'UC-051 | Sense replay manual nou en aquesta UC | Banc/CSV/sandbox no executats | PENDENT; no atribuir compleció |
| C51-12 Seguretat, secrets, logs i retenció | AGENTS, UC-086 i dret de custòdia | Diagrama de components | Guards d'entrada, journal, auditoria | Revalidació hosting/accés absent | PARCIAL |

## 5. Cobertura dels 15 apartats funcionals exigits

Criteri conservador: un punt és **COMPLET** només si el comportament verificat a main està descrit adequadament a documents integrats o compartits; un document només existent en PR no puntua. Tall abans de fusionar aquesta auditoria.

| Apartat | Estat actual a main | Motiu / treball pendent |
| --- | --- | --- |
| 1. ID, nom, objectiu, abast | COMPLET | README i dossiers UC-051 |
| 2. Actors/sistemes | COMPLET | Redsys, PAY/SIF, conciliació separada |
| 3. Pre/postcondicions | PARCIAL | Actualitzar contracte d'auditoria posterior |
| 4. Flux principal detallat | PARCIAL | Dossier 18/10 omet noves fases UC-086 |
| 5. Alternatives | COMPLET | REVIEW, denegació, duplicat, contradicció |
| 6. Errors/excepcions | COMPLET | Dossiers i codi amb límits; QA pendent separada |
| 7. Regles de negoci | COMPLET | DEC-REDSYS i revisió first REVIEW |
| 8. Entrada/sortida | PARCIAL | Falta contracte HTTP actual documentat en fitxa integrada |
| 9. Estats i transicions | COMPLET | Dossiers, codi; UML vigent no integrat |
| 10. Dependències UC | COMPLET | UC-003/052/063 i fronts econòmics identificats |
| 11. Criteris d'acceptació | PARCIAL | Issue #1085, sense certificació entorn |
| 12. Casos límit | COMPLET | Tardà, caducitat NULL, múltiple ordre, duplicate i REVIEW |
| 13. Matriu proves | PARCIAL | Suites/evidència, sense matriu completa al SHA actual |
| 14. Estat real dev/validació | PARCIAL | Dossier 18/10 precedent als canvis UC-086/013 |
| 15. Fitxers implementació | COMPLET | Dossier, repositoris, tests i aquesta comparació |

**Cobertura base: 9/15 = 60% dels apartats funcional-documentals completament descrits a main.** És un indicador d'apartats, **no** proporció de fitxers ni puntuació de compliment legal. No comptar la candidata d'aquesta PR fins al merge i la revisió de coherència. La presència d'una suite no acredita la seva execució.

## 6. Diagrames, migracions, tests i estats pendents

- UML necessari per mantenir aquesta frontera complexa: **activitat**, **seqüència** amb commits independents/UC-086, **estats** de custòdia/notificació, **components**, **ER mínim**. Es versionen com a Mermaid al [document de diagrames](2026-10-29-uml-contrastat-post-uc086.md). Diagrama de casos d'ús pot reutilitzar la relació UC-003/052 després de contrast; desplegament propi no justificat (PAY general).
- L'[UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-051-callback-redsys-anomal.md) diu que caducitat no està verificada: **DESACTUALITZAT** davant de RedsysCallbackService::intentExpired. La [fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-051.md) parla de previsualització, usuari que confirma i mutació de pagament en UC-051: **no és el contracte HTTP actual**.
- Migracions SQL **presentes al repositori** (vegeu taula anterior); **no** comprovada aplicació ni DDL efectiu a sif_dev/sif_pre.
- Runners propis a main: run-uc051-offline.php i 8 runners individuals, run-uc051-release-manifest-contract.php i run-redsys-callback-review-tests.php; **el darrer requereix BD segregada** i pot preparar/recrear dades. No executar en cap BD amb dades operatives.
- Evidència **històrica**: 120/120 PASS PHP 8.4.24 sense pdo_mysql, 8 runners/17 blobs (17/10); la PR #1158 presenta 25/25 sobre 7 fonts al tall del 18/10 i continua oberta. **No reexecutat en aquesta auditoria el conjunt sobre main@6a92f061**, ni MySQL real, concurrència, sandbox Redsys, build PAY, AEAT, PDF/QR, SMTP, PRE/PROD o desplegament.
- No atribuir a UC-051 declaració responsable individual. [Documentació de compliment del SIF](../../06-compliment-aeat/README.md) és compartida. [Índex de compliment per versió](../../00-governanca-documental/02-compliment-fiscal.md) identifica un **esborrany no signable ni vigent** de declaració responsable global a documentacio-pendent-validacio. No consta aquí la verificació d'una declaració final de la versió desplegada.

## 7. Naturalesa fiscal i normativa — NO és certificació de compliment

**Classificació UC-051:** impacte **fiscal indirecte**. Una notificació Redsys / incidència REVIEW no és una factura ni un registre d'alta/anul·lació fiscal. UC-051 no determina tipus fiscal F/R, numeració, IVA, hash de facturació, PDF/QR o XML AEAT; els productors i controls són compartits amb altres UC. El hash PAYLOAD_HASH del rebut bancari **no és** l'empremta encadenada exigida als registres fiscals.

Fonts oficials contrastades a la data:
- [RD 1007/2023 — text BOE](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840).
- [Ordre HAC/1177/2024 — BOE](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138).
- [AEAT: modalitats VERI*FACTU / no VERI*FACTU](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/modalidades-cumplimiento-obligaciones.html).
- [AEAT: registre d'esdeveniments](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html): obligatori segons la modalitat SIF **no VERI*FACTU**, no confondre amb el journal Redsys o l'auditoria interna.
- [AEAT: conceptes i factures](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/cuestiones-generales-conceptos-definiciones.html).

**Legalment exigible:** requisits del **SIF global** segons la modalitat i versió efectiva, documents/factures i registres que pertoquin; declaració responsable del sistema/versió, no una per UC. **Enginyeria interna:** evidència signada Redsys, DS_ORDER idempotent, UML, matrius de proves i dossiers UC com a mitjans de control i demostració, no substituts automàtics de la documentació legal. La correlació UC-051 amb requisits fiscals globals ha de quedar a la matriu comuna de compliment després de validar la versió. Qualsevol pretensió de GO fiscal continua **PENDENT VALIDACIÓ FISCAL/ENTORN**.

## 8. Accions de tancament — sense canvis funcionals

1. Revisar i integrar aquest **delta de codi/documentació** i els Mermaid de la mateixa branca, després de comprovar l'evolució de main i els SHA dels 5 blobs.
2. Reconciliar amb PR #1158: incorpora índex README, dossier del 18/10 i 25 proves; **no modificar en paral·lel** els seus tres paths. Afegir enllaç al nou delta al README només quan es decideixi l'ordre d'integració.
3. Reexecutar només proves segures sense BD sobre checkout de SHA final; actualitzar evidències per blob/versió; després MySQL segregat, col·lisions/replays, dues sessions/workers, HTML/HTTP real i sandbox Redsys sota #1085.
4. Verificar contracte PAY, build físic i permisos/secrets; diferenciar migracions versionades de migracions aplicades.
5. Validar UC-086 (pair REQUESTED/terminal), UC-013 (revocació entre enqueue i settlement), UC-003/052 (job, reaper, recuperació), i fronteres de COBRAMENT/FACTURA/PDF/AEAT a les seves UC; no declarar E2E únic provat pel callback.
6. No activar replay manual REVIEW, devolució ni nou settlement sense decisió separada aprovada. No tocar original/, codi-drive/, migracions, entorns ni main des d'aquesta auditoria.

**Veredicte documental del tall:** **PARCIAL a main**. Aquesta branca **PREPARA** matriu, especificació i UML per a una futura revisió/integració. **La documentació es pot qualificar de COMPLETA encara que quedin proves funcionals o d'entorn NO EXECUTADES**, sempre que aquests pendents, la seva cobertura i els riscos estiguin descrits de manera coherent, correcta i navegable a `main`. El bloqueig documental restant és la verificació del contingut/diagrames, la precedència amb #1158 i la integració; el **NO-GO de QA/entorn** és independent i es manté a #1085.


## 9. Revalidació de navegació i procedència — 29/10/2026

**Verificació executada sobre la branca documental:** inventari de **66 referències Markdown internes**, corresponents a **35 paths únics**. Cada path de destinació s'ha consultat a GitHub en el ref `docs/uc051-auditoria-20261029-post-uc086` i s'ha confirmat existent, inclosos els documents candidats, serveis PHP, fitxers de governança, fonts històriques i migracions. **Resultat de resolució de paths: 35/35 EXISTENTS; 0 enllaços interns trencats observats.**

**Abast exacte:** és una prova d'existència i resolució del repositori, **no** una comprovació del renderer Mermaid de GitHub, no un test PHP, ni un test de seguretat, permisos operatius, migracions aplicades, consistència del contingut dels altres fronts o accés a l'entorn. Per enllaços a webs oficials s'han consultat l'AEAT i el BOE, sense extreure'n un certificat fiscal de PrisMa.

**Control de precedència de PR concurrents:**

| Font | Situació verificada | Decisió documental segura |
| --- | --- | --- |
| PR #1158 | OPEN/DRAFT, 3 paths: README UC-051, dossier del 18/10 i JSON de 25 PASS històrics | **No tocar** els tres paths des de #1421. El seu tall de 18/10 és anterior a UC-086/UC-013; preservar-lo i indicar `SUPERADA PARCIALMENT` per a estat dels blobs, no per a l'evidència realment executada |
| PR #1421 | OPEN/DRAFT, sis Markdown afegits dins UC-051 | És **complementària** de #1158, no en duplica el JSON, no en modifica els fitxers, i documenta els canvis posteriors |
| PR #968 i #1148 | MERGED | Constitueixen la base documental i de codi anterior, no la revisió post-26/10 |
| Issue #1085 | OPEN | Valida entorn/worker/banc més endavant; cap canvi documental converteix els pendents en PASS |

**Seqüència d'integració proposada, NO executada:** revisar PR #1158 i decidir-ne la integració; contrastar el README resultant amb els sis fitxers nous; incorporar-hi els enllaços i la precedència; després revisar la PR #1421 contra el nou SHA de main. Si no s'integra #1158, conservar la seva evidència com a `NOMÉS EN PR` i navegar directament des de la PR #1421. No fer merge ni reescriptura automàtica del README que l'altre front edita.

**Punt de qualitat no tancat:** verificar renderització dels cinc Mermaid en GitHub, nomenclatura dels camps del diagrama ER contra el DDL de la versió efectiva, compatibilitat amb els contractes de worker i auditoria, i reexecutar proves al SHA definitiu amb enregistrament reproduïble. El 60% és **fotografia de main abans de la integració**, no el percentatge de contingut preparat en aquesta PR.

**Estat resultant:** annexos redactats i enllaçables, però `DOCUMENTACIÓ COMPLETA` només després de reconciliació, integració i última auditoria; `QA/ENTORN` separada a #1085.
