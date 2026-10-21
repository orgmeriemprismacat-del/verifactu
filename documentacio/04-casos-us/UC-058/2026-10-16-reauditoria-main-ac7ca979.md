# UC-058 — Reauditoria de main i dependències, 16/10/2026

## Tall i abast

Revisió nova del circuit d'outbox, amb traçat efectiu CURS i contrast dels fronts de transport relacionats. No pressuposa la validesa d'auditories anteriors ni certifica tots els canals.

- **main revisat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.
- **#969 revisada:** `bfcd02a8ac7f6899e2cb66c337d5c6361f45c504`, oberta/draft.
- Comparació GitHub main...#969: **17 ahead / 247 behind / 7 paths**. L'antic «0 behind» queda **SUPERAT PER aquest tall**. No s'ha fet merge, rebase ni substitució de codi.
- #909 fusionada: merge `ec5b776ce2a7c9146a2577744c2adc0c705aa092`.
- #951 fusionada: merge `7953aaea0cf8ab52aa799a7030ce5b412f9967b9`.

Llegits AGENTS.md (blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`), README general, documentacio/README.md, sif/README.md, scripts/README.md, ENVIRONMENTS.md, registre i protocol de decisions, plantilla PR i fitxa històrica UC-058 (blob `fd190dfb5fb0fef7edbb65b70a729db25792e5fb`). Apliquen DEC-GOV-2026-10-11-01, DEC-UC014-REDSYS-EMAIL-WEB-2026-10-14-03 i DEC-UC014-PAY-PHPMAILER-2026-10-14-04. No s'aprova cap regla funcional nova. Es conserva l'ajornament exprés PHP/MySQL/SMTP/E2E consignat a #969 i al seu dossier; aquesta passada no el revoca.

## Recorregut comprovat per lectura

1. `sif/scripts/process-redsys-callback-queue.php` injecta `CoursePaymentNotificationService` i el repositori d'outbox al `RedsysLegacySyncingProcessor`; el wiring existeix, no és només una classe aïllada.
2. La branca CURS del processor rep el resultat del processador SIF, rellegeix identitat de snapshot, executa `CourseLegacyPaymentSyncService::sync` i després `courseNotifications->enqueue`. La projecció WEB i l'outbox són posteriors al settlement; no formen una transacció distribuïda. Una fallada posterior al cobrament necessita replay del callback, sense repetir factura/CHARGE.
3. `CoursePaymentNotificationService::enqueue` valida DS_ORDER, identitat inscripció/IDPAG, email, UUID factura/payment, imports decimals, curs i estat/saldo. Persisteix plantilla `COURSE_PAYMENT_CONFIRMED/v1`, hash del destinatari i correlació `REDSYS|DS_ORDER`.
4. `NotificationOutboxRepository::enqueue` exigeix idempotència amb comparació íntegra del contingut. La mateixa clau amb contingut material diferent falla. #969 adapta només quatre camps acumulatius en replay; **aquest canvi encara no és main**.
5. El CLI privat `process-course-notification-outbox.php [UUID]` selecciona un únic PENDING vençut o consulta un UUID explícit. Carrega la fila; SENT/SENDING/FAILED/CANCELLED retornen abans de WEB/SMTP. Per PENDING rellegeix `inscripcions WHERE ID=? AND IDPAG=?`, exigeix una sola fila i verifica el SHA-256 de l'email.
6. Prepara PHPMailer propi de PAY, configuració `SIF_SMTP_*`, destinatari DEV i HTML/text **abans de claim**. El claim bloqueja fila i crea `notification_delivery_attempt` amb SENDING dins transacció pròpia; aplica el journal UC-111 quan correspon.
7. Només un claim positiu arriba a `send()`. Acceptació seguida de complete marca SENT; retorn false marca FAILED. Excepció SMTP deixa SENDING ambigu. Caiguda després de l'acceptació i abans de complete també pot deixar SENDING: conciliació externa, mai reenviament automàtic.
8. El consumidor CURS **no adjunta PDF** ni comprova document READY/SHA. Mostra número de factura al text. La dependència documental de #902 no s'ha de donar per implementada a CURS.

## Troballes i propietat: no crear implementacions competidores

| ID | Evidència i impacte | Propietat / situació |
| --- | --- | --- |
| UC058-ENV | main només reconeix DEV literal; local/test/desconegut pot continuar cap a SMTP configurat | Guard normalitzat candidat de #969; no integrat |
| UC058-CLOCK | Selector main usa CURRENT_TIMESTAMP(6), claim usa Europe/Madrid | Alineació candidata de #969; no provada amb MySQL |
| UC058-REPLAY | Un segon rebut modifica saldo acumulat i pot fer fallar el replay del primer payload | Congelació de quatre camps candidata #969; semàntica del correu històric pendent de validació |
| **UC058-VERSION** | **Nou:** el worker llegeix TEMPLATE_VERSION al SELECT però no la valida ni selecciona renderer per versió. Tant main com #969 tenen una sola ocurrència del camp, només al SELECT. Una fila CURS amb versió desconeguda podria usar el renderer v1 i arribar al claim | **Fitxer ja propietat #969: no modificat aquí.** Cal guard de versions suportades abans de preparar/enviar PENDING; no cal reactivar ni reenviar estats terminals |
| UC058-BACKLOG | Primer PENDING invàlid pot quedar seleccionat repetidament per LIMIT 1, sense avançar la cua | Política de postposició/quarantena pendent de decisió, ja indicada a #969 |
| UC058-GIFT | RedsysGiftInvoiceService::issueSnapshot crida issueInvoice, entitlement i després enqueue, sense atòmic conjunt acreditat | Front REGAL/UC-017 i gate #902; no corregit en aquest lot |

**Prova requerida per UC058-VERSION, encara NO EXECUTADA:** amb PDO/transport falsos, oferir files PENDING de COURSE_PAYMENT_CONFIRMED amb versions `v1`, `v2`, buida i desconeguda. La suportada conserva el camí nominal; les no suportades han de fallar abans de claim/send, amb zero intents nous i PENDING intacte. Comprovar també consulta SENT sense SMTP. No injectar aquestes dades en una BD compartida ni declarar aquest cas PASS a partir d'una cerca textual.

## Matriu de consolidació i procedència

| Fitxer/família | Classificació al tall |
| --- | --- |
| NotificationOutboxRepository.php; NotificationOutboxDeliveryService.php | **JA CONSOLIDATS** a main; persistència, lock, cancel·lació i complete preservats |
| process-course-notification-outbox.php; uc058-course-preclaim-pure.php | **JA CONSOLIDATS** per #909/#951, amb **ADAPTACIONS EN BRANCA #969**; no confondre els dos estats |
| CoursePaymentNotificationService.php; CoursePaymentNotificationContractTest.php; run-uc058-replay-pure.php | Servei main existent; modificacions i runner **EN BRANCA #969**, no certificats |
| RedsysLegacySyncingProcessor.php (blob `9465957d4b90405398ce73223e9e507bd584b639`) | Main preservat; adaptacions postcommit **PROPIETAT #946**, no duplicades |
| run-payment-notifications.php, composer, transport i serveis de recuperació suplementaris | **PENDENTS DE PROMOCIÓ #902**, sense copiar ni activar |
| Productor GROUP_RECEIPT_CONFIRMED | **PENDENT DE CONSOLIDACIÓ ENTRE #862/#882**; no prova transport GRUP |
| codi-drive/web-actual/MailSMTPComvive.php (`8fd9d1f625a2045cdd628df88b906d6d7f6894df`) | **SUBSTITUÏT COM A PATRÓ SIF**; send al constructor, no promoure |
| original/web/MailSMTPComvive.php (`012059c0c2a08b19b1662c77a4097c76810ae7cd`) | **HISTÒRIC IMMUTABLE**, mateix patró de send immediat; no editar |
| Fitxa històrica UC-058 | **PENDENT DE REVALIDACIÓ COMPLETA**, no promocionada; dossier actualitzat amb fonts verificades |

La diferència del SIF respecte del correu legacy és deliberada: persistència i claim abans del transport. No es restaura l'enviament immediat ni cap escriptura fiscal legacy.

## Dependències fixades per SHA

| PR oberta, no fusionada al tall | HEAD revisat | Responsabilitat |
| --- | --- | --- |
| #902 | `7bd5c3344b1dd2eb8cb10776cbb77b44ed3b34e1` | PACK/compra REGAL; dry-run, PDF i recuperació SMTP candidats |
| #882 | `2eadce6db2aa0f5c8c7e531a8e16fb552a156231` | Productor GRUP |
| #862 | `a876f93e44c43fbddb2c61458db3963ba12c49db` | Productor GRUP també candidat: acordar propietat |
| #946 | `fd058ee01f7279bb1d7ba51ba54f81b7560c2b69` | Projecció postcommit; no tocar processor compartit |

Les descripcions de #862/#882 encara apunten a #841; no acrediten transport GRUP vigent. Reserva/bescanvi REGAL, USOC, TALLER, operació del panell i notificacions internes requereixen traçat propi abans d'afirmar cobertura global.

## Proves i canvi concret d'aquesta passada

**Consolidat en la mateixa candidata #969:** aquesta reauditoria i una capçalera vigent al README, amb precedència explícita sobre afirmacions històriques. Cap nou runtime: tots els fitxers de correcció identificats tenen front actiu i la instrucció d'abast exigeix documentar defecte, fitxer, prova i dependència.

**PASS de comprovació estructural JS/V8 sobre textos GitHub:** tant main com candidata tenen consulta terminal abans de WEB, render abans de claim abans de send i una sola crida send. Contrast textual addicional: una sola referència a TEMPLATE_VERSION i cap addAttachment, en ambdues versions. Són comprovacions de text executades, no proves del comportament PHP.

**FAIL de revisió estàtica:** contracte de versió de plantilla sense guard (UC058-VERSION). **NO EXECUTAT:** PHP lint, runners PHP, MySQL, doble worker real, HTTP, SMTP, PDF, Redsys, AEAT, hosting i E2E. No s'ha reexecutat ni atribuït cap PASS històric.

Després: reconciliar #969 amb main sense perdre canvis, corregir VERSION en el front propietari, validar fotografia històrica i tractament de backlog, completar propietat GRUP i gate REGAL; després executar les verificacions ajornades quan correspongui. Configuració real, credencials privades, bústia QA, BD coherents/aïllades i acceptació d'entorn són posteriors. Les notes antigues de BD buida no acrediten l'estat actual: no reinicialitzar dades ni repetir migracions per deducció.

**UC-058 = PARCIAL / NO-GO de tancament.** Sense merge, desplegament, FTP, migracions ni flags. Aquesta actualització no converteix una candidata divergent en una release revisada.
