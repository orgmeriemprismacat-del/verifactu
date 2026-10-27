# UC-058 — Tancament de la implementació del perímetre vigent (27/10/2026)

**ESTAT DE CODI: IMPLEMENTACIÓ ACABADA EN CANDIDATA — PENDENT DE VALIDACIÓ.**
No confondre aquest estat amb integració a `main`, acceptació de l'entorn, homologació SMTP o desplegament. La PR [#1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331) roman **OPEN/DRAFT/NO-GO** per a merge, activació i FTP.

## 1. Reconciliació final, propietat i fonts

- Main auditat: `1597450897953a9b8f4252aebec943292a21376b` (26/10/2026). Composició de codi en la PR #1331: `102132681d65939b7e2e733dc399d8de9fc381b7`, amb `main` com a segon pare, **0 commits darrere** al tall. Només s'han reescrit selectivament els dos fitxers amb solapament: `registre-decisions.md` i `pay-domain-deployment.json`. Tots els altres 51 paths de la candidata han mantingut els blobs d'origen. `main` no ha estat modificat.
- Branca d'arxiu original: `archive/uc058-1331-before-main159745-20261027` (abans de la reconciliació), sense force-push.
- **UC-047 [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946) ja està fusionada a main**, no és un bloqueig de codi pendent: `LegacySyncService.php` i `RedsysLegacySyncingProcessor.php` es preserven amb blobs `179400a29c2f7229294065aa897426dd9c7593d4` i `af08f9c5f8c03b18fe6553ea60f7c4dbe79c23cd`.
- Manifest PAY composat: **1.198** `sifFiles`, **131** `webFiles` i **696** `webRuntimeFiles` sense duplicats. Es preserven especialment els dos fitxers incorporats recentment per UC-087 i totes les entrades WEB acadèmiques; s'hi retenen els helpers `Uc002OrdinaryManualReceiptPostcommitRuntime.php` i `Uc023FamilyPostcommitRecovery.php`.

## 2. Matriu de responsabilitats implementades

| Notificació | Productor | Consumidor autoritzat | Estat de codi |
| --- | --- | --- | --- |
| `COURSE_PAYMENT_CONFIRMED` | `CoursePaymentNotificationService` | CLI `process-course-notification-outbox.php` | A `main` |
| `PACK_PAYMENT_CONFIRMED` / `PACK_RECEIPT_CONFIRMED` | `PackPaymentNotificationService` | `PrivatePaymentNotificationWorker` | A `main` |
| `GROUP_RECEIPT_CONFIRMED` | `GroupPaymentNotificationService` | `PrivatePaymentNotificationWorker` | A `main` |
| `GIFT_PAYMENT_CONFIRMED` | `GiftPaymentNotificationService` | `PrivatePaymentNotificationWorker` | A `main` |
| `COURSE_CHANGE_CONFIRMED` USOC | Productor propietari de canvi USOC | `PrivatePaymentNotificationWorker` amb compositor específic | A `main` |
| `USOC_VALIDATION_*_ALUMNE` | `UsocSecretaryNotificationPlan` | CLI `process-usoc-secretary-notifications.php` | A `main` |
| `MANUAL_COURSE_RECEIPT` / `MANUAL_INSTALLMENT_RECEIPT` | `ManualCourseReceiptNoticeService` després del COMMIT SIF/UC-047 | `ManualCourseReceiptDeliveryWorker` i CLI privat | Integrat només a la candidata #1331 |

Els productors de venda CURS/PACK/GRUP/REGAL estan connectats al callback Redsys canònic, sense inventar segones rutes de pagament. La propietat SMTP de CURS i la dels rebuts manuals no se superposen. El worker genèric no consumeix els tipus de CURS, rebuts manuals, reserva/bescanvi REGAL o docent novell que no són de la seva propietat.

## 3. Regles que tanquen el tram manual UC-002/023/047/058

- El `CHARGE` SIF i la F1 original estan confirmats prèviament; cap excepció postcommit pot convertir un cobrament confirmat en un error que provoqui repetir un càrrec.
- La projecció WEB ha de ser `PROJECTED` per al rebut original i el resum UC-047 ha de retornar `VERIFIED` amb el **mateix `UUID_PAYMENT`**, factura i inscripció, i factura única en els punts aplicables.
- El CLI de recuperació UC-023 respecta el límit de 100 rebuts i només reprèn resum i outbox, no F1, cobrament, compensació o SMTP.
- L'outbox de rebut és idempotent. Un `beginTransaction()` de notificació amb resposta incerta es rebutja i intenta rollback si la transacció pogués estar oberta, sense començar SELECT/encolament/COMMIT econòmics. Un COMMIT incert d'outbox es reconcilia per la clau original, mai amb un cobrament nou.
- El compositor revalida SIF, WEB, identitat fiscal, import exacte, hash del destinatari i equivalència semàntica estricta del JSON postclaim. Una resposta SMTP incerta conserva `SENDING`/REVIEW; **no hi ha reenviament automàtic**. L'SMTP real només està previst sota autorització i a DEV es redirigeix a la bústia QA.
- Flags i barreres d'entorn continuen OFF; no es retiren 503/410 ni s'exposen endpoints privats al navegador.

## 4. Auditoria realitzada i proves pendents

Inspecció del codi de la composició amb **35/35 controls estructurals correctes** agrupats en: 10 de productors/consumidors i propietat, 11 de contractes postcommit/UC-047, 14 de fronteres runtime/manifest. Resultats i SHA de codi de referència a [l'evidència versionada](../../05-proves-i-evidencies/UC-058/2026-10-27-tancament-codi-main159745-control-fonts.json). **Aquestes comprovacions NO han executat PHP natiu ni serveis**; acrediten connexions de codi, no l'acceptació del circuit.

El gate `php sif/tests/run-uc058-implementation-offline.php` amb 12 suites ja és present i està **PREPARAT, NO EXECUTAT EN EL SHA ACTUAL**. Per la planificació [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239), estan pendents les proves PHP/lint del checkout complet, MySQL8 amb aïllament, cursa de dos workers, HTTP/HMAC/CSRF, Redsys TEST, SMTP fake o bústia QA, PDF i E2E DEV. La verificació d'UC-047 de la PR #946 és evidència històrica del seu SHA i no es trasllada com a PASS funcional de la candidata nova.

## 5. Exclusions i criteri de signatura

- **No cobertes pel worker genèric UC-058:** reserva i bescanvi REGAL (`GIFT_RESERVATION_*`, `GIFT_REDEEM_*`), que conserven propietat de WEB/API fins a cutover específic; `NOVICE_DECISION_*` subjecte al circuit UC-111. No afirmar que els missatges d'aquestes famílies ja s'hagin lliurat.
- `SAVE_SEND` de les notes de Consulta Alumne és una comunicació d'acord **diferent del rebut manual**. La política i pantalla estan a [#1237](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237) i no es poden activar substituint-les per `MANUAL_COURSE_RECEIPT`.
- TALLER/REGAL comercial i altres casuístiques fiscals pertanyen als seus fronts; la implementació de la cua no demostra la seva acceptació.

**TANCAMENT D'IMPLEMENTACIÓ DE CODI ACOTADA: SÍ en la PR #1331.**  
**INTEGRADA A MAIN LA COMPOSICIÓ MANUAL: NO.**  
**PROVADA EN EXECUCIÓ EN EL NOU SHA: NO, només controls de font.**  
**VERIFICADA A DEV / DESPLEGADA: NO.**  
**GO DE MERGE / SMTP / FTP / DDL / FLAGS / COBRAMENT / AEAT: NO.**

La següent fase és la validació de l'arbre complet amb les suites versionades i la publicació controlada a DEV quan s'autoritzi. No ampliar el perímetre d'UC-058 amb altres notificacions sense decisió canònica.


## 6. Continuació de validació offline acotada · 27/10/2026

**PHP real disponible en un entorn aïllat:** 8.4.24, sense checkout complet del repositori privat. S'han copiat i comparat amb el blob GitHub exacte els mètodes `ManualCourseReceiptNoticeService::queue`, `Uc023PostcommitManualNoticeRuntime::verifiedUc023Projection`, `verifiedUc047Summary` i `confirmedQueueResult` (FNV1a32 de cada cos i SHA de blob). En harnesses sintètics:
- BEGIN incert, rollback, propietat de transacció, absència d'escriptures: **29/29 assercions PHP PASS**.
- Identitat fiscal original, import/UUID/inscripció, resum UC-047, ACK outbox i estats reutilitzats: **31/31 assercions PHP PASS**.
- Els dos harnesses fan `php -l` PASS, sense PDO real/MySQL/SMTP/HTTP.

[Registre de prova, hashes, evidències i límits](../../05-proves-i-evidencies/UC-058/2026-10-27-php84-ack-smoke-60-assertions.json). **No és l'execució del gate de 12 suites ni del codi complet amb autoload**; no transferir el PASS a altres serveis.

**Gate de 12 suites:** verificats a GitHub els 12 fitxers del runner, però **no executats nativament al checkout**. Els subrunners UC-047 utilitzen `proc_open` per a contractes offline addicionals; cal avaluar-ne la sortida completa. El CI remot comprovat ([run 40421480955](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/40421480955)) té dos jobs `failure` amb `steps=[]`; és un bloqueig d'execució no classificable com a regressió o PASS del codi.

Es preserva la decisió d'ajornar MySQL8, concurrència, HTTP, Redsys i SMTP/DEV fins a la fase conjunta de [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239). Cap merge, canvi de flags, FTP, DDL, pagament, correu real o AEAT.


## 7. Continuació implementació UC-058 / receptor UC-088 (27/10/2026)

Reconciliació selectiva amb `main@a1479e8ff1f309ab423f37f13edd19d4c4a82b05`, commit de composició `e56f740c37bc2eca8917788f152f8b6169141fb0`. S'ha conservat el consumidor `RECIPIENT_SCOPED_RECEIPT_CONFIRMED` integrat per UC-088, sense duplicar-lo ni portar versions anteriors del compositor o la liquidació. Manifest resultant: **1.232 SIF / 135 WEB / 702 WEB-runtime** (entrades úniques). Backup: `archive/uc058-1331-before-main-a147-20261027`.

**Defecte de codi corregit:** `PrivatePaymentNotificationWorker` comparava `PAYLOAD_JSON` literalment després del claim. Dos objectes JSON equivalents amb claus en un altre ordre podien convertir-se en un fals `PRE_SEND_CONFLICT`, deixant la notificació en estat terminal `FAILED` abans d'SMTP. La branca aplica `samePayloadJson` i `canonicalJsonValue` estrictes (tipus, camps, llistes, objecte vs array, imports) i compara també l'**HTML** després de re-renderitzar, sempre abans de `send()`. No s'amplia cap plantilla ni se salta la relectura autoritativa SIF/WEB.

**Cobertura i propietat:** el contracte `sif/tests/Contract/uc058-active-template-coverage-no-db.php` inclou el productor, el compositor i el consumidor **per receptor fiscal** d'UC-088, PDF del mateix receptor i protecció contra consumidor duplicat. `COURSE_PRICE_UPDATED_ALUMNE` d'UC-020b continua explícitament fora del worker genèric fins a autorització de transport propi; REGAL reserva/bescanvi, UC-111 i notes `SAVE_SEND` no s'atribueixen a aquesta implementació.

**Regressió afegida:** `php sif/tests/run-uc058-supplemental-postclaim-json-no-db.php` aporta 21 fixtures semàntiques i dues comprovacions d'ordre/identitat. El gate de desenvolupament `php sif/tests/run-uc058-implementation-offline.php` passa de **12 a 13 suites preparades**. En l'entorn aïllat PHP 8.4.24, el helper equivalent ha passat **21/21** casos; no s'ha executat el runner complet de GitHub ni el gate de 13 suites sobre checkout complet. [Evidència específica, hashes i límits](../../05-proves-i-evidencies/UC-058/2026-10-27-postclaim-shared-json-html-offline.json).

**Estat vigent:** implementació de codi acotada en candidata, independent de validació funcional. PR #1331 DRAFT/NO-GO; ni merge a `main`, ni flags, DDL, FTP, SMTP real, AEAT o cobrament. Proves natives completes, MySQL8, HTTP, concurrència, SMTP QA i DEV pendents dins #1239.
