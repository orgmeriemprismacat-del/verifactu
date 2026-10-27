# UC-058 — Gestionar l'outbox de notificacions

> **27/10 · Ledger central de lliurament: ACK PDO i una fila per mutació (candidata #1331)**: [dossier i dependència compartida UC-111](2026-10-27-core-outbox-pdo-ack-guards.md), [evidència](../../05-proves-i-evidencies/UC-058/2026-10-27-core-outbox-pdo-ack-guards.json). Corregits els helpers de `NotificationOutboxDeliveryService` perquè no retornin `CLAIMED/CANCELLED/SENT/FAILED` si falla silenciosament un `SELECT`, el càlcul de `ATTEMPT_NO` o un `INSERT/UPDATE` de fila única. Prova de regressió directa als mètodes preparada; **21/21 comprovacions PHP 8.4.24 sobre còpia local exacta dels tres helpers** i 3 mutacions negatives detectades; el test versionat complet no executat. **Gate de 19 suites, NO executat completament**. Sense merge, SMTP, DDL, flags o DEV; #1239 pendent.

> **27/10 · Worker privat: SELECT i WAIT_DOCUMENT fail-closed (candidata #1331)**: [dossier de correcció](2026-10-27-private-worker-pdo-select-fail-closed.md) i [evidència de fonts/proves](../../05-proves-i-evidencies/UC-058/2026-10-27-private-worker-silent-pdo-entry-fences.json). El lot ja no confon errors `prepare/execute/fetchAll` amb cap notificació pendent; la lectura individual no retorna `NOT_FOUND` per un SQL fallit. L'ajornament per PDF pendent exigeix un `UPDATE` confirmat i **exactament una fila afectada**, inclòs el cas de concurrència. Nova regressió `run-uc058-private-read-silent-pdo-no-db.php` amb 12 escenaris preparada; **12/12 controls estructurals** sobre blobs GitHub i **12/12 comprovacions locals dels fragments de mètode** amb PHP 8.4.24 (no el worker complet). El gate de referència és ara de **18 suites, NO executades en checkout complet**; MySQL8/SMTP/DEV i validació conjunta #1239 pendents. No merge, flags ON, DDL, FTP ni enviaments.

> **27/10 · Reintent pre-SMTP auditat davant d'errors PDO silenciosos, només candidata #1331:** [correcció del guard d'historial i dels `UPDATE` amb evidència de prova](2026-10-27-retry-silent-pdo-audit.md). El comptatge de seguretat `COUNT(*)` només accepta `0` real (mai `false`); l'actualització d'auditoria de l'operador ha d'haver escrit una fila **abans** de canviar `FAILED -> PENDING`. Conciliació SMTP exigeix també `execute()===true`. **24/24 casos PHP 8.4.24 fake-PDO PASS**, **18/18 del CLI aïllat PASS** i 3 mutacions negatives detectades, però el **gate complet de 17 suites NO executat**; MySQL8/SMTP/DEV pendents #1239. Sense merge, desplegament, canvi de flags ni nous cobraments.

> **27/10 · ACK transaccional de recuperació manual, candidata #1331:** `NotificationPreSendRetryService` i `NotificationManualAcceptanceReconciliationService` ara exigeixen `BEGIN` i `COMMIT` confirmats, fan rollback best-effort si l'ACK és incert i **mai retornen requeue/SENT com a èxit** després de `commit() === false` o una excepció. Els dos mètodes rebutgen UUID no canònics encara que se'ls invoqui fora del CLI; `--attempt` es valida abans de secrets/connexió. Test fake-PDO `sif/tests/run-uc058-operator-transaction-fences-no-db.php` per `BEGIN false/throw`, `COMMIT false/throw` i camí positiu: **12/12 PASS PHP 8.4.24 aïllat**. El test del CLI amb modes invàlids registra **18/18 PASS PHP aïllat** (runner/fitxers exactes, predicat UUID reproduït en classe mínima), [evidència i SHA](../../05-proves-i-evidencies/UC-058/2026-10-27-operator-cli-transaction-native-php84.json); **17 suites del gate preparades, però NO executades sobre checkout complet**. Sense reintents de SMTP ambigu, sense efectes econòmics, FTP, flags ON o merge a main. 

> **27/10 · CLI operatiu amb errors fail-closed (#1331)**: `run-payment-notifications.php` rebutja `--send-real` combinat amb `--dry-run` en qualsevol ordre i `--dry-run` combinat amb requeue/reconciliació (que són escriptures); comprova el scope **abans de carregar secrets**. L'execució retorna codi de sortida 1 per `UNSUPPORTED_TEMPLATE_REVIEW`, `NOT_FOUND`, `SENDING`, `FAILED` i `CANCELLED`, a més dels estats de revisió que ja fallaven. Test real d'arguments invàlids sense BD/SMTP: `sif/tests/run-uc058-cli-operator-safety-no-db.php`; el gate offline conté **16 suites preparades, NO executades** sobre el checkout complet. Fixat sobre `main@85f5205795b3e4051810d6a3d2fc499ae1733cfb`, sense merge, desplegament, flags ON, SMTP o moviment econòmic.

> **27/10 · UUID canònic i SMTP abans de SQL**: [correcció implementada a la PR #1331](2026-10-27-uuid-transport-preclaim-guards.md). El worker privat i les tres accions del CLI validen un UUID complet abans de consultar SIF; enviar amb un transport no configurat falla **abans de qualsevol SQL, compositor o claim**, tant per UUID com per lot. [Evidència](../../05-proves-i-evidencies/UC-058/2026-10-27-uuid-transport-entry-fences.json): 17/17 casos PHP del mètode exacte i 3/3 proves aïllades de frontera, sense BD/SMTP. El gate vigent és de **15 suites, encara NO executades sobre el checkout complet** (les xifres de 12/13/14 d'aquesta fitxa són fotografies històriques). Reconciliada amb `main@ef40b909`, sense merge/FTP/flags/SMTP.

> **INCREMENT UC-058 27/10 — rebut manual i resum fiscal de factura única**: [correccions i regressions a la PR #1331](2026-10-27-manual-postclaim-one-invoice-guards.md). Després del `claim`, un rebut manual que ja no sigui `SENDING` retorna `REVIEW_REQUIRED` sense SMTP ni `complete(false)`; UC-023/047/058 només admeten un resum de **1 factura original verificada**, no 2 o més. [Evidència de codi i proves acotades](../../05-proves-i-evidencies/UC-058/2026-10-27-manual-postclaim-one-invoice-guards.json): **34/34 + 10/10 PHP 8.4.24 aïllat**; el gate oficial incorpora **14 suites, pendents d'execució completa**. Cap fusió a main, DDL, FTP, flags, SMTP ni cobrament.

> **CONTINUACIÓ TÈCNICA 27/10 — guard postclaim de l'estat SMTP**: [defecte reproduïble i correcció en candidata #1331](2026-10-27-postclaim-state-guard.md). El worker compartit exigeix `STATUS=SENDING` després del `claim`; qualsevol canvi retorna `REVIEW_REQUIRED/POSTCLAIM_STATUS_CHANGED` sense SMTP, `FAILED` nou ni altre `complete()`. Nou runner PHP amb 9 variants d'estat i ordre abans del transport. [Evidència acotada](../../05-proves-i-evidencies/UC-058/2026-10-27-postclaim-state-guard.json): **9/9 PHP aïllat**, font exacta comprovada; **gate complet actual de 13 suites PENDENT** (supera el recompte històric de 12). Branca reconciliada amb `main@1232ce69`, sense merge, flags, DDL, FTP ni SMTP.

> **TANCAMENT DE CODI ACOTAT · 27/10/2026:** [Implementació del perímetre vigent completada a la PR #1331, pendent de validació](2026-10-27-tancament-implementacio-codi-main159745.md). Reconciliada amb `main@15974508`, inclosa UC-047 #946 ja fusionada, preservant 1.198 SIF / 131 WEB / 696 WEB-runtime. [35/35 controls estructurals de codi](../../05-proves-i-evidencies/UC-058/2026-10-27-tancament-codi-main159745-control-fonts.json) correctes, **NO** execució PHP/MySQL/SMTP. Gate de 12 suites preparat; no es reenvien missatges amb SMTP incert. **DRAFT/NO-GO de merge i desplegament**, sense flags, FTP, DDL, SMTP ni diners. `SAVE_SEND` de notes UC-002 #1237 i les notificacions REGAL de reserva/bescanvi i UC-111 mantenen les seves fronteres.

> **Tancament de codi · 26/10/2026 — perímetre actual UC-058:** [dossier de tancament en candidata](2026-10-26-tancament-implementacio-candidata.md). La #1331 incorpora #946 ja fusionada a main, productor→outbox→consumidors CURS/PACK/GRUP/compra REGAL/USOC i rebut manual, amb guard de resum fiscal original i no reintent de CHARGE. [Evidència 23/23 controls **només estructurals**](../../05-proves-i-evidencies/UC-058/2026-10-26-coverage-implementation-structural.json) i [gate offline de 12 suites preparat](../../../sif/tests/run-uc058-implementation-offline.php). **Implementat en branca / NO-GO:** sense PHP natiu del nou HEAD, MySQL8, SMTP, HTTP, builder ni DEV; sense merge, flags o desplegament. Reserva/bescanvi REGAL i docent novell mantenen propietats externes i no es donen per enviats.

> **TALL D'IMPLEMENTACIÓ · 26/10/2026:** la [PR conjunta #1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331) s'ha reconciliat selectivament amb `main@46da4326` sense sobreescriure l'auditoria de pagaments ni el manifest PAY. [Dossier, tres solapaments, recuperació i límits](2026-10-26-implementacio-postcommit-reconciliada-main46da.md). La cua de rebut manual conserva la identitat F1/CHARGE original, resum UC-047 i email revalidat; `beginTransaction()` incert es talla abans de cap enqueue (`a3dbac10`), amb [runner sintètic preparat](../../../sif/tests/run-uc058-manual-notice-begin-no-db.php) i [22 controls estructurals PASS, no proves PHP](../../05-proves-i-evidencies/UC-058/2026-10-26-1331-main46da-structural-checks.json). **DRAFT, NO-GO:** la implementació conjunta segueix només en branca, proves ajornades #1239 i dependència UC-047 #946; no s'ha fet merge a main, SMTP, DDL, FTP, activació ni desplegament. `SAVE_SEND` de notes #1237 és independent del rebut manual.


> **Increment UC-002 ordinari · 26/10/2026, només candidata #1331:** ara existeix el cablejat `register.php` (SIF COMMIT) → `Uc002WebPaymentProjectionRuntime` (`PROJECTED`) → `Uc047PostcommitInvoiceSummaryRuntime` (journal `VERIFIED`) → `ManualCourseReceiptNoticeService` (outbox, cap SMTP inline). L'orquestrador restringeix ID fiscal original, una matrícula, cèntims exactes i rebut manual. El productor/pla de rebut rebutja també una F1/A rectificada o un tipus/serie aliè per a `INVOICE_PAYMENT`. [Dossier de codi i flags OFF](2026-10-26-uc002-ordinary-postcommit-outbox.md). **No es crea** `manual-notice.php` ni es permet `SAVE_SEND` de notes; 503/410 i flags OFF, tests PHP/MySQL/HTTP/SMTP ajornats (#1239). La UC global continua NO-GO.



> **REVALIDACIÓ conjunta 26/10/2026 · candidata #1331:** la nota històrica inferior que deia que `recover-uc023-web-family.php` no reprenia UC-047/UC-058 queda **SUPERADA PER** [la composició selectiva](../UC-002/2026-10-26-recuperacio-postcommit-uc023-047-058.md). El CLI existent ara orquestra WEB→resum versionat→outbox sense segon CHARGE/F1 ni SMTP, amb IDPAG i import original revalidats. Aquestes peces existeixen **EN BRANCA #1331**, no a `main`. 24 comprovacions JS/V8 de font; PHP/MySQL/SMTP/HTTP i DEV **NO EXECUTATS** (#1239). Encara hi ha altres dependències i barreres de release, de manera que no s'atorga GO ni compleció global UC-058.


> **Increment 26/10/2026, només en #1221:** s'ha corregit el guard postclaim del `ManualCourseReceiptDeliveryWorker`: el JSON del payload es compara després de revalidar semànticament la font SIF/WEB, no per ordre/bytes de l'objecte; les altres identitats persisteixen estrictes i no es canvia SMTP ni cap cobrament. [Dossier i prova estructural preparada](2026-10-26-postclaim-json-revalidation.md). **8/8 verificacions JS/V8 estructurals PASS; PHP, MySQL, SMTP i DEV NO EXECUTATS (#1239).** Aquesta anotació no certifica el conjunt UC-002/023/047/058 ni autoritza merge, flags, FTP o retirada de 503/410.

> **REVALIDACIÓ 24/10/2026 — `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`; candidata UC-058 #1221 reconciliada:** el productor CURS, worker, inspector privat, contracte de consumidors i manifest PAY **ja existeixen a main** amb els blobs exactes de la candidata antiga, inclosos guards fiscals CHARGE/CONFIRMED, `course_payment_fiscal_link`, opt-in SMTP i estat `SENDING` ambigu. Les tres proves de replay històric d'`sif/tests/Unit/CoursePaymentNotificationContractTest.php` estan preparades en aquesta PR però **NO INTEGRADES a main**. La decisió de lots preclaim i rebut històric de 16/10 es registra additivament a la mateixa candidata. Consulta el [dossier de decisions](2026-10-16-decisions-lot-rebut-historic.md) i l'[auditoria de reconciliació #1294](https://github.com/orgmeriemprismacat-del/verifactu/pull/1294). **SUPERADES PER aquest tall** les anotacions antigues d'aquesta pàgina que donaven productor/worker/inspector per no integrats. El paquet UC-002/023/047/058 continua **NO-GO** per dependències i acceptació ajornada [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239); cap enviament, migració o desplegament acreditats.


> **Actualització d'integració · 16/10/2026 · `main@7953aaea0cf8ab52aa799a7030ce5b412f9967b9`:** #909 i #951 estan **fusionades**. El consumidor CURS ja prepara SMTP abans de `claim(PENDING)` i retorna els estats terminals sense necessitar configuració SMTP ni WEB. No es reclamen ni es reenvien automàticament notificacions `SENT`, `SENDING`, `FAILED` o `CANCELLED`. Les frases més avall que deien «correcció en branca, no a main» són antecedents **SUPERATS PER aquesta nota**. Proves i lliurament SMTP reals continuen ajornats; això no tanca globalment UC-058, que cobreix més tipus de notificació.



> **ESTAT ACTUAL REVALIDAT · 16/10/2026 · `main@ec5b776ce2a7c9146a2577744c2adc0c705aa092`:** [#909](https://github.com/orgmeriemprismacat-del/verifactu/pull/909) és **FUSIONADA**; el consumidor CLI de CURS i la regressió de preflight ja són a `main`. El límit de consulta d'un missatge `SENT` sense SMTP continua al codi integrat. La [correcció de consulta terminal](2026-10-16-consulta-terminal-curs-sense-smtp.md) és un canvi posterior **en branca, no integrat**. L'afirmació inferior «adaptat en branca» de #909 queda **SUPERADA PER aquest estat**; es conserva com a antecedent. No hi ha evidència de lliurament SMTP real ni d'E2E.

**Data:** 15/10/2026. **Main revisat:** d2ce24affc851bea13b449323e6aaa77aab842ba (tree 617343fe7f43ab89467941340d197a924d02fd7b).
**Estat:** implementació parcial a main, una correcció en aquesta branca i altres transports en PR; **no verificat ni desplegat**. Aquesta fitxa no autoritza merge, enviament ni cutover.

## Fonts, governança i antecedents

Consultats AGENTS.md, el registre de decisions i el protocol DEC-GOV-2026-10-11-01, el README general i el de SIF, ENVIRONMENTS.md, els serveis de main, i les PR #841, #902, #882 i #817. La fitxa històrica documentacio-pendent-validacio/06-fitxes-funcionals/uc-058.md (blob fd190dfb5fb0fef7edbb65b70a729db25792e5fb) es conserva. El diagnòstic històric «[DISSENY] / NOT_COMPLETE» **queda SUPERAT PER aquesta revalidació només pel que fa a les peces acreditades a main**: no equival a tancament global. Cap política funcional o fiscal nova ha estat aprovada en aquest lot.

La UC governa notificacions persistents i intents SMTP, sense executar noves factures, pagaments ni canvis a AEAT. Un missatge pendent no demostra cobrament confirmat ni lliurament efectiu. El productor s'ha de sincronitzar amb el resultat real de l'operació que notifica, preferiblement dins la mateixa transacció SIF quan és possible.

## Recorregut real a main (estàtic)

1. **Entrades / productors:** CoursePaymentNotificationService, PackPaymentNotificationService, GiftPaymentNotificationService, GiftReservationNotificationService i GiftRedemptionNotificationBundleService produeixen missatges tipificats. La classe sola no acredita la connexió de totes les rutes comercials ni el lliurament.
2. **Persistència:** NotificationOutboxRepository::enqueue exigeix clau idempotent, codi i versió de plantilla, hash de destinatari, payload JSON i correlació; només reutilitza una clau quan el contingut concorda. Taules notification_outbox i notification_delivery_attempt, dins la BD SIF.
3. **Claim i recuperació:** NotificationOutboxDeliveryService::claim utilitza transacció, bloqueig de fila, intent i estat SENDING; consulta el journal UC-111 quan és aplicable. SENT, SENDING ambigu, FAILED, CANCELLED i PENDING no vençut no es tornen a enviar. complete confirma SENT després d'acceptació acreditada; FAILED no admet retry automàtic.
4. **Consumpció CURS:** sif/scripts/process-course-notification-outbox.php és CLI privat. Selecciona exclusivament COURSE_PAYMENT_CONFIRMED, rellegeix ID/IDPAG a inscripcions, verifica SHA-256 del correu contra RECIPIENT_HASH, usa PHPMailer privat de sif/vendor/phpmailer/src i configuració SIF_SMTP_*. En development exigeix SIF_DEV_SMTP_TEST_RECIPIENT, i envia a la bústia de prova. No equival a evidència de correu real o PDF annex.
5. **Errors:** validació o configuració fallida abans de claim ha de preservar PENDING. Timeout o excepció després d'iniciar SMTP, o caiguda posterior a acceptació, són SENDING amb resultat ambigu i requereixen conciliació humana amb evidència externa; no reenviar automàticament.
6. **Altres canals:** #902 prepara només PACK i compra REGAL. La reserva i el bescanvi REGAL mantenen responsabilitat WEB/API signada fins a cutover específic; no activar consumidors duplicats. GRUP (#882), USOC, TALLER, UC-111 i la safata de notificacions INTRANET no queden certificats aquí.

## Defecte i correcció selectiva (aquesta branca)

En el main revisat, el worker CURS reclamava PENDING → SENDING abans de buildMailer i del renderitzat HTML/text. Credencials SMTP absents o plantilla invàlida deixaven SENDING tot i que no s'havia cridat PHPMailer::send. **Correcció:** preparar el transport i el missatge complet abans de claim; el send real es manté després del claim. No s'ha modificat cap servei fiscal, callback, import, schema, flag ni lliurament WEB.

**Límit conscient:** una consulta de missatge ja SENT amb configuració SMTP incompleta pot fallar en el preflight abans de consultar claim. La BD preserva idempotència, però abans de donar el cas per complet cal provar si convé una ruta d'estat de només lectura que no exigeixi SMTP. No ocultar aquesta diferència.

Test nou de contracte estàtic sense BD ni xarxa: sif/tests/Contract/uc058-course-preclaim-pure.php. Comprova l'ordre guard DEV → preparació SMTP → HTML/text → claim → send i un sol send. Comanda prevista: php sif/tests/Contract/uc058-course-preclaim-pure.php. No substitueix proves de concurrència, de PHPMailer ni d'excepcions en execució.

## Matriu de fitxers i procedència

| Fitxer o família | Estat |
|---|---|
| sif/src/Repository/NotificationOutboxRepository.php (blob 40e45329...) | **JA CONSOLIDAT** a main; no duplicar la persistència |
| sif/src/Service/NotificationOutboxDeliveryService.php (blob 635a8767...) | **JA CONSOLIDAT** a main; preservar lock, UC-111 i SENDING ambigu |
| sif/tests/Integration/NotificationOutboxDeliveryServiceTest.php (blob 6111a563...) | **JA CONSOLIDAT**; prova definida per at-most-once, SENT idempotent, FAILED i CANCELLED; no reexecutada en MySQL |
| sif/scripts/process-course-notification-outbox.php (main blob f34edf04...) | **ADAPTAT EN BRANCA**; no a main |
| sif/tests/Contract/uc058-course-preclaim-pure.php | **NOU EN BRANCA** |
| sif/scripts/run-payment-notifications.php, NotificationMailComposer.php, NotificationPhpMailerTransport.php, NotificationPreSendRetryService.php, NotificationManualAcceptanceReconciliationService.php, tests i manifest | **PENDENT PROMOCIÓ / PROPIETAT #902**, no copiar en aquest lot |
| GiftReservationNotificationService.php i GiftRedemptionNotificationBundleService.php | **PRODUCTORS CONSOLIDATS**; transport WEB no acreditat per l'existència de l'outbox |
| codi-drive/web-actual/MailSMTPComvive.php (8fd9d1f6...), codi-drive/intranet-actual/MailSMTPComvive.php (d21b85ae...) | **SUBSTITUÏTS COM A PATRÓ SIF**; send() dins constructor, no promocionar |
| original/web/MailSMTPComvive.php (012059c0...), original/intranet/MailSMTPComvive.php (7caeb11c...) | **HISTÒRIC** amb send() al constructor: immutable |
| web/MailSMTPComvive.php (a94b99f3...) | **CANAL WEB**, conserva send() al constructor: fora del lot, no retirar abans d'auditar consumidors |

## Dependències que no es dupliquen

- PR #841: **tancada sense merge**, font de consumidor SMTP. Contraposició 15/10: duplicaria CURS, divergència de configuració SMTP, sink DEV i manifest FTP.
- PR #902: **oberta / draft**, consumidor suplementari PACK i compra REGAL, reconciliacions, tests i manifest; cap dels seus paths s'edita en aquesta branca.
- PR #882: **oberta / draft**, productor GRUP en un altre front; no és un consumidor SMTP verificat.
- PR #817: font històrica tancada sense merge; journal/guards UC-111, no demostració d'enviament.
- Issue #793: CI amb jobs steps=[] equival a **NO EXECUTAT**, no a PASS ni a regressió per asserció.

## Proves i acceptació pendent

**Revisió estàtica:** rutes i codi de main, fitxa històrica, comparativa original/codi-drive i solapaments #902; inspecció del nou ordre.
**Prova local de sintaxi:** el nou PHP de contracte ha superat php -l en una còpia de treball.
**NO EXECUTAT contra checkout complet:** test de contracte en el repositori complet, php -l del worker remot, proves MySQL amb pdo_mysql, concurrència, captura SMTP, E2E Redsys→outbox→document→correu, paritat REGAL, HOSTING/FTP i prova efectiva de configuració. No s'ha enviat cap missatge real.

**Gates futurs:** test de fallada preclaim conservant PENDING; dos workers simultanis sense doble enviament; timeout i crash post-acceptació sense retry; SENT ja persistent amb credencial absent; hash i destinatari/sink DEV; proves de PDF READY/SHA i de paritat per template; confirmar propietat única del transport, dades SIF/WEB TEST aïllades i autorització expressa per qualsevol cutover. Separar codi integrat, test executat, evidència de preproducció i desplegament.


## 24/10/2026 — gate local UC-047 VERIFIED abans de l'outbox UC-058

La primera F1 manual ja segueix `Uc023FirstManualSettlementDispatcher` → SIF COMMIT → projecció WEB UC-023 → resum `Uc047PostcommitInvoiceSummaryRuntime` → avís `Uc023PostcommitManualNoticeRuntime`. La comprovació de resum verificat al dispatcher **no era una precondició del servei d'avís mateix**: una futura crida amb `PROJECTED` i flags autoritzats podia arribar a encolar sense aportar l'ACK UC-047. La candidata #1221 exigeix també en el servei l'ACK tipificat `VERIFIED`, `UUID_PAYMENT` original, `invoice_count > 0` i absència d'efectes monetaris. En cas contrari retorna `PENDING`/`UC058_UC047_SUMMARY_NOT_VERIFIED` sense obrir WEB, fer claim, SMTP o repetir pagament.

La connexió existent del dispatcher transmet ara el resum real; manté el gate previ i la separació de propietaris. `sif/tests/run-uc058-postcommit-summary-guard-no-db.php` és una regressió **escrita, NO EXECUTADA** (ajornament #1239). Codi només en candidata, sense merge, DDL, flags, enviament ni desplegament. Aquesta addenda amplia i **no substitueix** les notes històriques. Recuperació `recover-uc023-web-family.php` continua en #1218 i encara no encadena explícitament el resum/avís després de tornar a projectar WEB.


## Traçabilitat del resultat idempotent (24/10/2026)

El valor `QUEUED_OR_REUSED` **no distingeix per si sol** una notificació nova d'una notificació que ja era `SENT` o `SENDING`. El runtime UC-058 exposa ara `outbox_status` **només després d'un resultat tipificat vàlid**, sense consultar ni tornar a enviar SMTP. El dispatcher privat copia els camps `notification_uuid`, `notification_outbox_status` i `notification_idempotency_reused` al resultat de la primera F1; si no hi ha outbox acreditat, són `null` i `notification_queued=false`. `SENT` significa acceptació anterior del transport, **mai lliurament a bústia**.

Aquest canvi és de traçabilitat del rebut ja confirmat, no afegeix un consumidor ni un estat fiscal. Els casos de regressió sintètica cobreixen `PENDING` nou, `SENT` reutilitzat i terminals falsament declarats com a nous. Proves PHP reals **NO EXECUTADES** per #1239.


**Precisió del gate UC-023/058 (24/10/2026):** `PROJECTED` per si sol és insuficient per a UC-058: el runtime exigeix la forma tipificada de `Uc023WebPaymentProjectionRuntime` (`uuid_factura`, `inscription_id`, `projected_payment`, `retry_payment=false`) abans de validar el resum UC-047 del cobrament. El servei d'outbox continua validant la identitat SIF/WEB i el destinatari. Regressions escrites al runner offline, NO EXECUTADES per #1239. Sense canvis a flags, DDL, 503/410, SMTP ni F1/CHARGE.


### 24/10/2026 — excepcions UC-047/058 després del COMMIT fiscal

El dispatcher conserva ara l'ACK monetari confirmat si un consumidor opcional falla en construir-se o executar-se després del COMMIT. El resum UC-047 i la notificació UC-058 disposen de `try/catch (\\Throwable)` independents i fallbacks `PENDING` tipificats que preserven el `UUID_PAYMENT`, no creen un altre F1/CHARGE ni autoritzen SMTP. Vegeu [el dossier de contenció postcommit](2026-10-24-excepcions-postcommit-f1-uc047-uc058.md). El runner de regressió és només font preparada, **NO EXECUTADA en PHP** per #1239. L'aprovació de l'outbox exigeix igualment els ACK WEB/UC-047 tipificats i l'idempotència preexistent.


**UC-058 — codis privats de recuperació postcommit (24/10/2026):** la resposta de primera F1 inclou `web_summary_code` i `notification_code` només quan provenen de la whitelist d'incidències UC-047/058. Són codis operatius estables, no errors SQL ni dades bancàries; `null` si no hi ha codi autoritzat. Manté `safe_to_repeat_settlement=false` i `smtp_attempted=false`. La regressió estàtica s'ha preparat a #1221, proves natives ajornades #1239.


**UC-058 · 24/10/2026 — vinculació amb el rebut fiscal del COMMIT:** el runtime exigeix, a més de `PROJECTED` i `VERIFIED`, que `uuid_factura`, `inscription_id` i `uuid_payment` coincideixin amb els valors originals de la F1+CHARGE. Una prova absent/contradictòria retorna `PENDING / UC058_UC023_RECEIPT_IDENTITY_NOT_VERIFIED`, sense SMTP ni pagament nou. [Dossier del gate](2026-10-24-guard-resum-uc047-postcommit.md). Tests natius i MySQL **NO EXECUTATS** per #1239; codi només a #1221 fins a autorització de merge.


## 26/10/2026 — identitat del payload independent de l'ordre JSON

Corregit en candidata #1221 el composer de rebut manual: ordena només les claus del payload pla abans de comparar tipus i valors estrictament. Una reordenació JSON no invalida per si sola un rebut; camps absents/addicionals o alterats continuen fallant. Regressions afegides al runner manual existent, **NO EXECUTADES en PHP**. [Dossier i límits](2026-10-26-manual-receipt-json-object-order.md). No canvia idempotència, destinatari, SMTP, flags, pagaments ni recuperador #1218. Sense merge o desplegament.
