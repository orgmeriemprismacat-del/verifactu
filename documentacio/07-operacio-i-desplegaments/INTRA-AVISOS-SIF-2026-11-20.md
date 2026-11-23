> **Sincronització 23/11/2026:** incorporats els dos commits nous de `main` a la branca de la PR #1957 mitjançant merge `6a95fec23643e327d4c1aa83d2904b9ce9116ca8`. L'únic fitxer solapat era `00-control/01-governanca/registre-decisions.md`: ambdós costats només havien prependat entrades, i s'han conservat explícitament les entrades dels dos orígens sense modificar l'històric anterior. Verificat `compare main...branch` amb `behind=0`. La PR continua DRAFT/NO-GO, sense alterar `main`.

## Fase 6 · Protecció del destinatari a la frontera SMTP i resguard (23/11/2026)

S'ha comprovat el comportament **original** de `sendMsgAvisCursosPendents()` al mirall `codi-drive/intranet-actual/Intranet.php`: el correu individual acadèmic i el resguard de Secretaria utilitzen el **mateix cos i assumpte**; els headers canvien d'un destinatari a l'altre. En el resguard el Reply-To és el correu de l'alumne; per a l'alumne és el compte SMTP de Secretaria recuperat per `getAuthSMTP_Secretaria()`, que s'ha de verificar al hosting. **La bústia `resguard.secretaria@prisma.cat` no és el Reply-To de l'alumne**.

El `IntranetPendingNoticeQaMailTransport` ja no forma per si mateix el missatge; passa per `IntranetPendingNoticeQaEnvelope`, que confirma `idempotency_key`, estat `COVERED`, absència d'annex de pagament i `RECIPIENT_SHA256` exactament igual al guardat a l'outbox. L'outbox inclou aquest hash precisament perquè la clau d'idempotència **no canvia** quan l'alumne modifica l'adreça. El worker transporta els dos valors des del CLAIM fins al transport, evitant que una crida directa al sender es pugui saltar la comprovació del destinatari.

Ambdós headers SMTP reals de les simulacions (To i Reply-To) són **només la bústia QA**, mentre que al cos de prova s'indica de manera escapada qui hauria estat el destinatari. La còpia de Secretaria es marca com a `Resguard intern` però manté el mateix text acadèmic. No es fa cap còpia per BCC ni es posa l'alumne al Reply-To real de QA. El remitent SMTP real de Secretaria encara s'ha de verificar en el futur cutover; no s'ha d'inventar.

**Evidència local sobre fitxers exactes de GitHub:** `php -l` correcte i **28/28 tests PHP 8.4.24 PASS** de `intranet/tests/intra-pending-notice-qa-envelope-no-db.php`, amb els blobs comprovats (`Envelope`: `fb679fda4c4d0748f96125682118ac0c33523843`; `OutboxPolicy`: `b4fc9083aefddacfe092934a3e9a6664c3e5e0b0`; test: `161d54871d967d6844f26e2d2271670dbc7f50cc`). L'assaig de PHP no obre MySQL, no connecta SMTP i no envia cap missatge. El canvi de callback worker → transport és revisat estructuralment però **pendent de la prova real integrada** a Comvive.

**NO-GO continua:** esquema i credencials encara no aplicats, flags OFF, cap cron, cap SMTP, ni actualització de `correu_pendent_inici`.

---

### Diagnòstic SQL previ al DDL — 22/11/2026

Abans de pujar/aplicar cap taula, hi ha una consulta **només SELECT**, sense modificació de dades, en `intranet/database/diagnostics/PENDING_COURSE_NOTICE_PREFLIGHT_READ_ONLY_20261122.sql`. Des de phpMyAdmin o el client DBA sobre `intra_dev`, inspecciona la identitat de BD, l'existència i motor InnoDB de les taules requerides, el permís `ROLS_ENVIAR_MSG` de la ruta de l'apartat, l'existència de l'outbox, columnes, índexs i triggers. El DBA ha d'executar la consulta de triggers amb visibilitat suficient. **No s'ha executat a Comvive**; no crea ni migra taules. La creació de la cua segueix en la migració candidata separada i requereix aprovació, còpia i comprovacions.

---

## Preflight sense arguments per a Comvive — 22/11/2026

**Entrada preferent per al panell Cron de Comvive (PHP CLI, fitxer sense arguments):**

```text
intranet/scripts/qa-pending-course-notice-check.php
```

Aquesta ruta és **del repositori**, no és una ruta absoluta ja validada al servidor. El fitxer no és una URL pública, no accepta GET, no crea ni reclama intents ni envia missatges. El mode manual anterior `qa-pending-course-notice-worker.php --check` continua existint per a operadors amb CLI i reutilitza exactament el mateix preflight.

`IntranetPendingNoticeQaPreflight` comprova `SIF_ENV=development`, configuració privada/PHPMailer, `pdo_mysql`, `mysqli`, compte MySQL dedicat, identitat `intra_dev`, taula i contracte estructural, i compta només els alumnes i resguards QA preparats. **Els flags `INTRA_PENDING_NOTICE_QUEUE_ENABLED` i `INTRA_PENDING_NOTICE_SMTP_QA_ENABLED` poden continuar tots dos a `0`**. No estableix connexió SMTP; comprova que hi hagi la llibreria, no l'acceptació SMTP per part del servidor.

Si el DDL no està aplicat, el preflight **falla tancat**; no se n'ha d'utilitzar la fallada com a motiu per activar flags, pujar migracions sense còpia prèvia o intentar `--once`. L'operador ha de validar les claus i els permisos DBA abans.

La primera prova de només lectura s'ha d'executar una sola vegada i revisar-ne el resultat. El mode d'enviament QA `--once` és una altra acció, amb els dos flags explícitament actius, un destinatari QA autoritzat i un operador que ha revisat el resultat de `--check`. **No s'ha configurat ni executat cap cron ni cap SMTP.**

**Proves natives addicionals:** `intra-pending-notice-qa-preflight-no-db.php`: **15/15 PASS**, hash GitHub guardat `ae239f28b61d1571ce7e127249bf07ad8bd15783` (test) i `f8b5ff51998151437d446c8997fe209ddf0d5c83` (classe), verificats amb `git hash-object` abans d'executar PHP 8.4.24. L'assaig no obre MySQL ni SMTP. Prova amb el Cron Comvive encara pendent.

---

## Revisió de seguretat de la cua — 22/11/2026

**Correcció del mode d'inspecció:** `qa-pending-course-notice-worker.php --check` es pot executar en PHP **CLI**, amb `SIF_ENV=development`, la configuració privada SMTP i PDO i **els dos flags `INTRA_PENDING_NOTICE_QUEUE_ENABLED=0` i `INTRA_PENDING_NOTICE_SMTP_QA_ENABLED=0`**. El mode de consulta passa `readOnlyPreflight=true` exclusivament a la comprovació del transport i a la connexió, sense reclamar files ni invocar `send()`. El mode `--once` segueix exigint **ambdós flags a 1**, recupera el worker i només envia a QA. La configuració privada ha d'existir també per a `--check`; aquest mode no comprova connectivitat SMTP, només credencials ben formades i PHPMailer disponible.

**Nou control estructural obligatori:** `IntranetPendingNoticeOutboxSchemaGuard::assertReady()` s'invoca tant al preparador com al worker. Verifica que la BD és `intra_dev`, InnoDB, els camps/ENUM esperats, `ascii_bin`/longitud de 64 per als hashes, `utf8mb4_bin` per al curs, `PRIMARY(ID)`, índex UNIQUE d'una sola columna sobre `IDEMPOTENCY_KEY`, i rebutja qualsevol trigger **visible** a `information_schema.TRIGGERS`. Aquest control és de només lectura i falla tancat, però la visibilitat de triggers depèn dels permisos MySQL; el **DBA ha de verificar independentment que no n'hi ha cap**, així com les columnes, els índexs i els GRANTS. No pressuposa que el DDL s'hagi executat.

**Prova PHP nativa:** `intranet/tests/intra-pending-notice-outbox-schema-guard-no-db.php`, executada amb PHP 8.4.24 amb **18/18 PASS**, amb blobs verificats de GitHub (`IntranetPendingNoticeOutboxSchemaGuard.php` SHA `3774733db551ad95060c7086aec7846d396d1abf`; test SHA `874fa95cfa4d06d59ccd13383b5ce37a18051a0e`). Cap connexió a base de dades ni SMTP. Les suites de configuració `--check` ampliades estan escrites però encara no hi ha prova amb Comvive.

**Continuem en NO-GO:** sense migració executada, flags activats, cron configurat ni correus enviats. Abans de qualsevol `--once`, cal validar `--check`, els permisos d'accés de l'usuari, el destinatari QA i les proves d'integració MySQL + SMTP.

---

### Preflight disponible per a l'operació amb FTP/Cron de Comvive (21/11/2026)

Com que no es disposa de SSH, la primera comprovació s'ha de poder llançar **com una tasca PHP CLI puntual des del panell Cron de Comvive** (només si el hosting admet executar PHP amb arguments), sense activar cap enviament:

```bash
php /ruta/privada/intranet/scripts/qa-pending-course-notice-worker.php --check
```

La ruta és orientativa, no una ruta validada del servidor. Aquest mode exigeix les configuracions privades del worker QA (els flags no s'activen amb el codi), comprova `pdo_mysql`, `mysqli`, PHPMailer, connexió i taula a `intra_dev`, i executa només consultes `SELECT COUNT(*)` sense PII. Resultat esperat: `INTRA_NOTICE_QA_PREFLIGHT_OK`, comptadors `QUEUED_STUDENT_NOTICES`/`QUEUED_QA_SECRETARIA_COPIES`, `SMTP_NOT_CALLED`, `DB_NOT_MUTATED`, `WEB_FLAG_UPDATED NO`. Si el panell Cron no admet PHP CLI amb arguments, aquest mode no és executable mitjançant una URL HTTP i cal resoldre el mètode de QA, sense obrir un endpoint d'enviament públic.

**No programar execució periòdica:** revisar resultat i desactivar la tasca puntual després de la prova. Només després de revisió manual, DBA i autorització de QA, una altra tasca puntual pot fer `--once`, que sí executaria un enviament real **només a la bústia QA**. No s'ha executat cap dels dos modes a Comvive. El script i la seva sintaxi PHP 8.4.24 han estat verificats localment contra SHA GitHub `034d474ce8a70de7720719aa796b3c1a6bcfd4f5`.

---

## Fase 5 · Contracte de pagament per correu i rebase de main — 21/11/2026

La branca `feat/intra-dev-notices-economic-preview-20261120` de la PR #1957 s'ha actualitzat amb el `main` del 21/11/2026 mitjançant un **merge de dos pares** (SHA `50d7e7054f5eff36286d3a83448a70cd4fd2d52e`), després de confirmar **zero fitxers coincidents** entre els canvis de cada branca. Verificació: `compare main...branch` va retornar `behind=0` immediatament després. No s'ha alterat main.

**Bloqueig nou confirmat al WEB:** el productor `ExistingCoursePaymentAccess::secretaryLink()` d'UC106 genera el format `https://pay-<entorn>.prisma.cat/pagament/#v1...` amb `CourseCheckoutToken::TTL_SECONDS=1800` (30 minuts). És un enllaç útil per a Secretaria en ús immediat però no un enllaç apte per a un correu que es llegirà més tard. UC107 confirmació V2 no porta aquest TTL però exigeix **verificació explícita de la identitat** en el seu circuit de Secretaria. No s'ha d'emetre automàticament a partir d'un registre de cua.

- Nova classe `IntranetPendingNoticePaymentLinkPolicy`: distingeix l'URL UC106 temporal, UC107 V2 subjecte a comprovació del titular, i una URL desconeguda. No valida criptogràficament tokens ni aprova cap d'aquests formats per correu.
- `IntranetRoutinePaymentInstructions::append()` torna intacte el missatge quan no cal pagar, i per a pagament pendent bloqueja qualsevol URL fins que existeixi un contracte explícitament aprovat de **pagament per correu amb codi d'accés**, vinculat a matrícula i destinatari i amb una caducitat adequada.
- `IntranetPendingNoticeOutboxPolicy`: `HOLD_PAYMENT_LINK` ara justifica `DURABLE_EMAIL_PAYMENT_ACCESS_NOT_APPROVED`; no pot tornar a `QUEUED` per un token UC106 de 30 minuts.
- El llistat de Secretaria ha d'identificar els enllaços UC106 com a temporals, no com a contingut del correu.
- **PHP 8.4.24, tests executats localment:** `intranet/tests/intra-pending-notice-payment-link-policy-no-db.php` **33/33 PASS** i `intranet/tests/intra-routine-payment-instructions-no-db.php` **14/14 PASS**, contrastant cada blob amb la referència GitHub mitjançant `git hash-object`. S'ha corregit una errada de sintaxi detectada al test de plantilla.
- Les proves DB/HTTP/SMTP, migració SQL, comptes Comvive, flags i cron segueixen **sense executar ni habilitar**. La branca continua DRAFT, no integrada.

**Per desbloquejar els correus pendents de pagament:** aprovar i verificar un enllaç durador del mateix entorn que demani codi d'accés i revalidi al servidor la inscripció, el destinatari i l'import WEB; provar també revocacions, pagaments confirmats i enviaments endarrerits. [Decisió pendent](../../00-control/01-governanca/DEC-INTRA-AVISOS-ENLLAC-PAGAMENT-CORREU-2026-11-21-06.md).

---

### Fase 4 · Worker manual CLI només per a bústia QA DEV (preparat; no desplegat)

- Afegit `intranet/scripts/qa-pending-course-notice-worker.php --once` (un únic destinatari per execució, **sense cron**). Exigeix `SIF_ENV=development`, els dos flags privats `INTRA_PENDING_NOTICE_QUEUE_ENABLED=1` i `INTRA_PENDING_NOTICE_SMTP_QA_ENABLED=1` i credencials separades de BD i SMTP.
- Transport `IntranetPendingNoticeQaMailTransport` amb PHPMailer de la instal·lació privada de la intranet, autenticació SMTP/TLS i **única destinació real** `INTRA_PENDING_NOTICE_SMTP_QA_TO`. Mai fa `addAddress()` per a alumnes ni resguard real; també prohibeix configurar com a QA el destinatari original de l'avís.
- Abans del `CLAIM`, el CLI fa preflight de les credencials i de PHPMailer. `IntranetPendingNoticeQaOutboxRepository` reclama amb `SELECT ... FOR UPDATE`, comptador d'intents = 1 i COMMIT; després el worker rellegeix la matrícula WEB i valida la identitat, l'edició, el hash del destinatari i el saldo `COVERED`. **Els `HOLD_PAYMENT_LINK` no es poden enviar**.
- Una acceptació SMTP **de QA** es registra només com `QA_SENT`, diferenciada de `SENT` real. El resguard de Secretaria queda `QA_QUEUED` i s'envia també a la **mateixa bústia de proves** amb un intent independent. No hi ha cap UPDATE de `correu_pendent_inici` / `correu_pendent_inici_gen` ni cap cobrament/factura.
- Qualsevol lliurament SMTP dubtós o ACK fallit passa a `REVIEW` o conserva `CLAIMED`, **mai es reintenta automàticament**. La migració candidata encara NO executada inclou estats QA i un índex per a la cua de Secretaria.
- **22/22 tests PHP 8.4 executats** sobre els blobs exactes de `IntranetPendingNoticeQaDeliveryPolicy` (`5249756ced3ad5a206efb3f41fa1e35972bdb45b`), `IntranetPendingNoticeOutboxPolicy` (`e1edc915cd85f971a46018b33794437b56e7a4c6`), `IntranetPendingNoticeQaWorker` (`8aaaddf6bc3011ae3a07627af4bf17d61bdcdded`) i el test `intra-pending-notice-qa-delivery-no-db.php` (`2e0bb47fe1d20f3a5e996ee2537acc31e9ca2d15`). Els fitxers es van comparar amb `git hash-object`; el test utilitza stubs **només** per a dependències de BD no exercitades.
- **18/18 comprovacions estructurals** addicionals sobre fitxers recuperats de GitHub i comprovació de sintaxi del JS. Les suites de configuració SMTP/DSN estan creades però **encara no executades**.
- **No hi ha proves de MySQL, connexió SMTP, navegador/HTTP o Comvive, ni cap enviament, desplegament o fusió a main**. Els flags continuen OFF.

## Fase 4 · Worker SMTP QA exclusiu de DEV — NO ACTIVAT (20/11/2026)

**Codi preparat** a PR #1957: `intranet/scripts/qa-pending-course-notice-worker.php` exigeix ser cridat a mà per CLI amb l'argument literal `--once`. No hi ha cron. Només tracta **1 destinatari QA per execució**, mai els alumnes ni l'adreça real de resguard de Secretaria.

- `IntranetPendingNoticeQaMailTransport` utilitza el PHPMailer privat existent `intranet/private/vendor/PHPMailerAutoload.php`, SMTP autenticat/TLS amb configuració privada, i **només fa `addAddress()` per a la bústia QA autoritzada**. Preflight de llibreria i credencials **abans** de reclamar cap fila.
- `IntranetPendingNoticeQaWorkerConnection`: compte MySQL separat del preparador i dels lectors WEB/INTRA, amb `SELECT,UPDATE` només a `intra_dev.intra_pending_course_notice_outbox`; identitat BD comprovada abans de treballar.
- `IntranetPendingNoticeQaOutboxRepository`: `SELECT ... FOR UPDATE` + `UPDATE` en una transacció per reclamar el missatge, fent `COMMIT` abans d'SMTP. Un cop acceptat per QA, reconeixement en una **nova** transacció. Si el procés cau després de reclamar, la fila roman `CLAIMED` i no pot ser reclamada de nou.
- El missatge de l'alumne es reconstrueix després de reclamar, consultant matrícula/curs WEB i verificant **id, curs, any, mes, hash destinatari i clau idempotent**. Només es permet `COVERED` sense instruccions de pagament. Per a `PENDING/HOLD_PAYMENT_LINK`, `REVIEW` o dades canviades, no s'envia ni a QA.
- Un SMTP QA acceptat passa a `STUDENT_STATUS='QA_SENT'` i habilita el `SECRETARIA_STATUS='QA_QUEUED'` separat. La còpia és també un enviament a la mateixa bústia QA, mai a Secretaria real. L'ACK de còpia queda `QA_SENT`.
- **`QA_SENT` NO és `SENT` real.** No canvia `web.inscripcions.correu_pendent_inici` (ni `correu_pendent_inici_gen`), no envia cap correu real a alumnes, no crea enllaços, no fa cobrament/factura.
- Error SMTP o ACK incert: `REVIEW` o `CLAIMED`, **no reintentar automàticament**. El `Message-ID` estable és diagnòstic, no garantia de deduplicació del proveïdor.

### Configuració privada candidata (no aplicar abans de preflight)

Variables ja acceptades per l'allowlist del runtime de la intranet, per a `intra_dev` exclusivament:

```ini
INTRA_PENDING_NOTICE_QUEUE_ENABLED=0
INTRA_PENDING_NOTICE_SMTP_QA_ENABLED=0
INTRA_PENDING_NOTICE_WORKER_DB_DSN=mysql:host=127.0.0.1;dbname=intra_dev;charset=utf8mb4
INTRA_PENDING_NOTICE_WORKER_DB_USER=USUARI_DEDICAT_WORKER
INTRA_PENDING_NOTICE_WORKER_DB_PASSWORD=VALOR_PRIVAT
INTRA_PENDING_NOTICE_SMTP_HOST=SMTP_AUTORITZAT
INTRA_PENDING_NOTICE_SMTP_USER=USUARI_SMTP
INTRA_PENDING_NOTICE_SMTP_PASSWORD=VALOR_PRIVAT
INTRA_PENDING_NOTICE_SMTP_FROM=REMETENT_AUTORITZAT
INTRA_PENDING_NOTICE_SMTP_QA_TO=BUSTIA_QA_AUTORITZADA
```

Els valors majúsculs són marcadors, **no credencials reals**. No escriure secrets a GitHub. Mantenir els flags desactivats fins a aprovar el DDL, els permisos DBA i les proves.

### QA pendent (ordre segur)

1. Revisar l'esquema candidat amb els nous estats `QA_SENT`, `QA_QUEUED`, `QA_CLAIMED` i confirmar còpia/permís SEND del rol. Fer backup i aplicar DDL només a `intra_dev` si el DBA ho aprova.
2. Crear credencials separades: preparador (`SELECT/INSERT`) i QA worker (`SELECT/UPDATE`) només de la taula. Confirmar absència de permisos sobre WEB/SIF i clients SMTP fora del CLI.
3. Executar proves pures `php intranet/tests/intra-pending-notice-qa-delivery-no-db.php`, `.../intra-pending-notice-qa-smtp-settings-no-db.php`, `.../intra-pending-notice-qa-worker-connection-no-db.php` i la prova general d'arquitectura abans de fer cap SMTP.
4. Validar PHPMailer existent a Comvive, SMTP i bústia QA; confirmar que aquesta no coincideix amb cap destinatari original. Habilitar temporalment els dos flags **només** en DEV.
5. Preparar un cas `COVERED` no avisat; fer una única prova controlada `php intranet/scripts/qa-pending-course-notice-worker.php --once`; confirmar `QA_SENT` amb `correu_pendent_inici=0`, i una altra execució per al resguard QA. Els `HOLD_PAYMENT_LINK` no s'han d'enviar.
6. Provocar interrupció després del CLAIM, fallada SMTP i ACK no disponible; confirmar que el registre es reté i no es reenvia. Documentar captures/consultes, sense dades personals innecessàries.
7. Desactivar flags després del test. **No programar cap cron** ni implantar el sender real fins a proves de PRE, token UC-106 vàlid i registre de còpia i recuperació.

**Estat actual verificable:** només codi a GitHub i proves noves preparades. **No s'ha executat PHP contra la BD real, el DDL, SMTP ni el worker.**

---

> **Control operatiu de la fase 3:** existeix `intranet/scripts/pending-course-notice-queue-inspect.php`, només CLI i només lectura. Mostra comptadors per `STUDENT_STATUS/SECRETARIA_STATUS`, no inclou correus/identificadors i no invoca SMTP. Per funcionar requereix primer DDL aprovat, compte d'outbox dedicat i l'activació explícita del flag de **preparació**, que no equival a habilitar enviament. No s'ha executat a Comvive ni programat a cap cron.

## Fase 3 · Cua d'avisos individuals en preparació, encara sense SMTP (20/11/2026)

**Motiu:** el `MailSMTPComvive` original envia dins del constructor, sense resguard de resultat SMTP ni control d'idempotència. No reutilitzar-lo per reactivar els avisos.

**Nova frontera de preparació:**
- `intranet/database/migrations/2026_11_20_000001_pending_course_notice_outbox_dev.sql` defineix una taula a `intra_dev` amb clau única per matrícula/edició; **l'SQL no s'ha aplicat**. Les files tenen només identificadors i hash del destinatari, **mai** cos del missatge, token de pagament ni credencials SMTP.
- `IntranetPendingNoticeOutboxPolicy` calcula la clau idempotent i només posa en `QUEUED` els avisos coberts/gratuïts sense instruccions de pagament. Si falta l'enllaç UC-106 d'una matrícula pendent, `HOLD_PAYMENT_LINK`; si hi ha incertesa econòmica, `HOLD_REVIEW`. No interpretar `QUEUED` com a enviat.
- `IntranetPendingNoticeOutboxConnection` exigeix `SIF_ENV=development`, `INTRA_PENDING_NOTICE_QUEUE_ENABLED=1`, credencials `INTRA_PENDING_NOTICE_DB_DSN/USER/PASSWORD` dedicades a `intra_dev`, diferents dels comptes de lectura, amb SQL preparat i connexió PDO.
- `IntranetPendingNoticeOutboxRepository::prepare()` insereix una vegada per clau i només reinterpreta un duplicat si matrícula, edició i hash del destinatari no han canviat. **Mai reemmarca un avís enviat, ni actualitza el flag al WEB, ni genera un nou idempotency_key després d'un error SMTP.**
- `IntranetPendingNoticeAccess::assertMayPrepareSend()` requereix a més del permís READ de la pantalla un permís real de `apartats.ROLS_ENVIAR_MSG`, consultat de nou a `intra_dev`.
- El POST `/ajax/avisos-cursos-pendents-preparar.php` comprova sessió, CSRF, origen, lot de màxim 30, edició exacta i rellegeix cada matrícula abans de registrar-la. Respon amb intents preparats/reutilitzats/retinguts i `emails_sent_by_request: 0`. La UI només exposa el botó **«Registrar a la cua (sense enviar correus)»** quan el flag i el permís real ho autoritzen.
- `IntranetPendingNoticeDeliveryPolicy` modela els dos destinataris de forma separada: **ESTUDIANT** primer i **resguard de Secretaria** després de confirmar l'acceptació SMTP de l'estudiant. Un intent reclamat o d'acceptació incerta passa a revisió i **no es reenvia automàticament**. Només una acceptació de l'estudiant permet una futura projecció `correu_pendent_inici=1` al WEB.
- **No hi ha cap worker d'email operatiu nou**, cap credencial SMTP nova, cap configuració d'enviament activada ni mutació WEB/SIF. Les taules i els flags són candidats, no un desplegament.

### DBA i QA — passos obligatoris abans de cap activació

1. Verificar que el codi de la PR és compatible amb el `main` vigent. Validar l'estructura real d'`intra_dev` i `web_dev`, els entorns, els rols de Secretariat i els botons de pantalla.
2. Revisar, aprovar i executar expressament la migració SQL **només a intra_dev**, amb còpia prèvia i comprovació posterior de claus úniques/InnoDB.
3. Crear a Comvive un compte **separat** amb `SELECT`, `INSERT` estrictament a `intra_pending_course_notice_outbox`. No donar al compte ni `UPDATE` del WEB ni `CREATE` fiscal.
4. Configurar els tres secrets `INTRA_PENDING_NOTICE_DB_*` al fitxer privat, mai en públic ni a Git. Verificar que el flag `INTRA_PENDING_NOTICE_QUEUE_ENABLED` es manté `0` per defecte; habilitar només després d'aprovar el DDL, permís `ROLS_ENVIAR_MSG` i la QA.
5. Executar `php intranet/tests/intra-pending-notice-outbox-policy-no-db.php`, `.../intra-pending-notice-delivery-policy-no-db.php`, `.../intra-pending-notice-outbox-connection-no-db.php` i `.../intra-pending-notice-static-contract-no-db.php`. Aquests tests són **preparats**, no considerats superats fins que es registri la sortida del PHP real.
6. QA transaccional amb PDO/MySQL8: petició repetida, dues sol·licituds simultànies, canvis d'adreça entre cues, fracàs de la connexió i retorn 1062 de la clau única, revalidació d'actors sense permís SEND, intents no enviats i absència total de SMTP.
7. **Fase posterior diferenciada:** adaptar un worker privat amb redirecció obligatòria a una bústia QA en DEV, registre d'acceptació, resguard de Secretaria, projecció `correu_pendent_inici` només després de l'acceptació de l'alumne i recuperació sense segon enviament en casos incerts. No connectar aquest worker a un cron sense proves de lliurament.
8. Mantenir `correu_pendent_inici_gen` i els avisos de tutors com un altre flux (pendent), sense reutilitzar l'estat individual.

**NO-GO en producció i en QA externa:** les funcionalitats implementades són preparació, no enviament d'avisos. La cua no és el SIF ni substitueix la facturació. Les credencials PDO no estan configurades aquí i el contenidor local de verificació no disposa del driver MySQL, per tant **no s'ha executat cap prova d'integració de DB**.

---

## Revisió de paritat del codi original — 20/11/2026, fase 2

**Confirmat per lectura de `codi-drive/intranet-actual/Intranet.php` i del JS original:**
- L'apartat **«Avís de cursos pendents» és acadèmic**, no una llista general de morosos: cursos de `curs` amb `ESTAT='P'` i `CURS NOT LIKE '%0%'`; matrícules amb `inscripcions.`INSC CURS`='0'`.
- L'avís individual usa `correu_pendent_inici`; l'avís a tots usa **un altre indicador**, `correu_pendent_inici_gen`, i inclou avisos a tutors, data límit i observacions històriques des de fitxers CSV. No es poden fondre aquests dos fluxos en un sol indicador.
- El codi original tramet un correu a l'alumne i un resguard a `resguard.secretaria@prisma.cat`, i després canvia l'indicador al WEB. Per al desplegament nou cal un **outbox idempotent amb resultat per destinatari, worker i gestió de lliurament incert**; els antics GET SMTP no són reutilitzables.
- Els `A_PAGAR`/`PAGAMENT` només condicionen el **bloc addicional de com pagar**, sense convertir el comunicat acadèmic en una reclamació formal.
- `getDataObertura()` obria l'aula quatre dies abans si el curs comença dilluns/dimarts, o dos dies abans en altres dies. El compositor de l'avís individual conserva aquest calendari i impedeix preparar un text que ja pressuposa una data d'obertura passada.

**Nou codi candidat a la PR #1957:**
- `IntranetPendingNoticeCourseReader::pendingEditions()` ofereix les edicions realment pendents, i `listForEdition()` mostra només alumnes d'aquells cursos amb `correu_pendent_inici`, estat de pagament, observacions i data d'inscripció; límit de 30 files per pàgina.
- `IntranetPendingCourseMailComposer::composeIndividual()` prepara un text normalitzat del correu original amb noms, títols, dates i correus escapats. Elimina marques HTML defectuoses i fórmules relatives de data que podrien ser falses.
- `IntranetPendingCourseNoticeDraftReader::draft()` torna a consultar matrícula i curs al WEB a cada petició i retorna el text i la decisió del bloc de pagament, sense confiar en noms/imports rebuts del navegador.
- El POST nou `/ajax/avisos-cursos-pendents-esborrany.php` accepta fins a 30 ID de matrícula i comprova que pertanyen a **la mateixa edició exacta**. Els errors es retinguen individualment; el client mostra el text via `textContent`, mai executa HTML rebut.
- `IntranetRoutinePaymentInstructions` és només un compositor per a **enllaços ja produïts i vinculats al destinatari pel circuit autoritzat**. La comprovació de domini que fa per si sola **no acredita la validesa del token**, per això el mailer futur ha d'obtenir-lo i revalidar-lo a UC-106 abans d'SMTP.
- **Sense endpoint d'enviament, SMTP, còpia a Secretaria, mutacions del flag ni cron de correus nous.** La PR continua en esborrany i els enviaments segueixen desactivats.

**QA pendent o executada diferenciadament:** s'ha comprovat sintàcticament el JavaScript amb V8 i s'han fet 19 comprovacions estructurals sobre els blobs nous del recorregut. El test PHP pur `intranet/tests/intra-pending-course-mail-composer-no-db.php` està preparat, **sense execució nativa acreditada en aquesta fase**, i cal executar-lo amb PHP 8.4. La consulta `curs`/WEB real, cursos amb dates caducades, flag individual `0/1`, adreces i permisos requereixen HTTP/MySQL a Comvive.

---

> **Criteri transversal vigent:** [DEC-INTRA-CONSULTES-PAGAMENTS-WEB-FIRST-2026-11-20-03](../../00-control/01-governanca/DEC-INTRA-CONSULTES-PAGAMENTS-WEB-FIRST-2026-11-20-03.md). Prioritzar `A_PAGAR`/`PAGAMENT` del WEB sempre que la funcionalitat només necessiti una lectura ordinària fiable; consultar el SIF només quan les dades no siguin suficients o el cas requereixi l'autoritat fiscal. No implica habilitar altres pantalles ni enviar correus.

# INTRA DEV · Recuperació dels avisos de cursos pendents — WEB-first (20/11/2026)

**Decisió vigent:** [DEC-INTRA-AVISOS-WEB-FIRST-2026-11-20-02](../../00-control/01-governanca/DEC-INTRA-AVISOS-WEB-FIRST-2026-11-20-02.md). La proposta inicial de lectura obligatòria SIF ha quedat parcialment superada.

## Abast actual de la PR #1957 (candidata)

La pantalla recupera la **consulta individual i el llistat paginat d'alumnes per curs/any/mes**, amb selecció i previsualització dels annexos de pagament (mai enviament), a la mateixa ruta històrica de Secretaria `/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php` i dins del shell DEV.

- Llegeix **`inscripcions.A_PAGAR`, `PAGAMENT`**, `IDPAG`, `TIPUS_INSC` i `INSC CURS` a `web_dev` mitjançant `ConnexioWeb` (SELECT-only).
- Accepta només matrícula ordinària, amb ID exacte i no compartint IDPAG; calcula imports en cèntims, no amb floats.
- Resultats: `UNPAID`, `PARTIAL`, `PAID`, `NO_PAYMENT_REQUIRED` i `REVIEW` per dades incoherents o casos especials.
- Si hi ha pendent comercial, mostra l'import orientatiu. Només s'ofereix l'accés a la pàgina d'enllaç de Secretaria si consta IDPAG vàlid/no compartit.
- **Sense factura SIF obligatòria:** un pagament inicial pendent pot no tenir factura. El WEB pot estar desactualitzat si la projecció de cobrament falla; les reclamacions formals, canvis, baixes, devolucions, rectificatives i incoherències han d'anar al SIF.
- **Llistat incorporat:** `IntranetPendingNoticeCourseReader` consulta `CURS`, `ANY` i opcionalment `MES`, amb paginació per ID en blocs de 30 i detecció de pagadors compartits. Només presenta les dades necessàries a l'usuari autenticat i reutilitza la mateixa política WEB-first del detall.
- **Selecció i esborrany:** el client pot seleccionar fins a 30 inscripcions de la mateixa consulta amb correu vàlid i estat determinable. Previsualitza per alumne si cal el **bloc addicional de com pagar**. L'esborrany encara no és el missatge original complet ni substitueix la seva plantilla: l'enllaç individual encara no està incorporat. **No es fa cap enviament, ni s'afegeix text a correus reals.**
- **Composició condicionada del bloc original:** `IntranetRoutinePaymentInstructions::append()` reutilitza `templates/inscripcions/pagaments/missatgeTextManeresPagar.php`, conserva intacte el missatge principal si no hi ha pendent, i incorpora el bloc original només amb un enllaç individual **obtingut prèviament del circuit UC-106 i validat per a l'entorn**. Rebutja casos `REVIEW`, URL absents, hosts incorrectes i annexos duplicats. Aquest helper **no està connectat encara a cap enviament real**; la pantalla de previsualització no genera tokens ni URLs.
- Els controls originals d'observacions, enviaments individuals o massius i tutors continuen pendents. Els GET antics que enviaven correus no es restauren.

## Condicions tècniques

- `SIF_ENV=development`, vhost `intranet-dev.prisma.cat`, DocumentRoot `intranet/public/`, PHP 8.4.
- `INTRA_PENDING_NOTICE_PREVIEW_ENABLED=1` en configuració privada (OFF per defecte); **no exigeix** `SIF_STUDENT_ECONOMIC_READ_ENABLED`, `SIF_STUDENT_ECONOMIC_API_URL`, ni grant SIF FULL.
- `SIF_LEGACY_DB_DSN/USER/PASSWORD` correctes per `web_dev`, lector SELECT-only; `SIF_LEGACY_INTRANET_DB_*` per l'ACL del menú.
- Fila original exacta a `intra_dev.apartats` amb `ROLS_VISUALITZAR` concedit. No es crea ni canvia cap rol des d'aquesta PR.
- POST JSON amb CSRF, verificació de sessió/origen, control de mètode i gateway públic fix.
- La ruta de Secretaria UC-106 revalida de manera independent el seu permís i la generació del token.

## QA abans d'activació

1. `php -l` als PHP nous i editats.
2. `php intranet/tests/intra-pending-notice-economic-policy-no-db.php` per a imports zero, parcials, complets, nul, import negatiu, matrícula especial, IDPAG compartit i lectura aliena.
3. `php intranet/tests/intra-pending-notice-course-list-no-db.php` per filtrar curs/any/mes, cursor, valors injectats i límits.
4. `php intranet/tests/intra-routine-payment-instructions-no-db.php` per a plantilla original, imports, URL per entorn i escapament HTML.\n5. `php intranet/tests/intra-pending-notice-static-contract-no-db.php` per comprovar els dos lectors WEB, CSRF, paginació i absència d'enviaments GET/SMTP.
6. Validar el `web_dev` físic: `inscripcions` amb columnes indicades; credencial de lectura, tipus reals i una fila per ID.
7. HTTP DEV: sessió vàlida/expirada, rols, CSRF absent/correcte, origen aliè, GET/POST, ID absent/no vàlid, matrícula normal i especial; cap URL de PRODUCCIÓ hardcoded.
8. Verificar una matrícula de pagament complet, parcial, pendent, gratuïta, un IDPAG compartit, una baixa i un cas amb pagament SIF confirmat però WEB encara no projectat.
9. Verificar que no hi ha cap enviament SMTP, INSERT/UPDATE, emissió de factura, CHARGE, enllaç nou ni crides AEAT.
10. Comparar els recursos desplegats a Comvive i registrar resultats abans d'habilitar el flag.

## Fases pendents

| Grup | Estat | Proper pas |
|---|---|---|
| Avís de cursos pendents individual | Consulta WEB + llistat per edició + selecció/previsualització en branca, no enviament | Completar el text original, dades d'edició i enviar per POST amb outbox, destinatari i plantilla |
| Avís de cursos pendents (tots) / tutors | Sense migrar | Cua, destinatari i idempotència |
| Comunicats de Secretaria | Sense migrar | Reutilitzar plantilles i AJAX autenticats, sense SIF si no hi ha obligació econòmica |
| Inici de cursos (correus/campus/foto) | Sense migrar | Paritat WEB/Moodle |
| Final de cursos, certificats i tutorització | Sense migrar | Mantenir separats els requisits acadèmics i econòmics |
| Recordatoris, morositat i reclamacions formals | Sense migrar | Contrastar SIF i pagador abans de reclamar |
| Passar pagaments, Factures, Consulta info, Canvi de curs | Fora d'abast | Fluxos propis |

**Proves efectivament executades:** PHP 8.4.24 sobre els blobs exactes de `IntranetPendingNoticeCourseReader.php` (`70e43605aa9162c814f169083dbea13d522fe675`), `app/ajax/avisos-cursos-pendents-llistat.php` (`180f8c3fb9f48b87cfaf3db54e079a86bd295c3d`) i `tests/intra-pending-notice-course-list-no-db.php` (`0cb45a91dd8d82541befbc4ec68534340b28ffdc`): **17 comprovacions PASS**, lint PHP PASS, sense obrir cap BD. Els dos scripts JS de la pantalla s'han validat sintàcticament en V8, però **no** s'han executat en un navegador real. S'hi afegeixen **20/20 comprovacions PASS** de la plantilla original i el compositor condicionat `IntranetRoutinePaymentInstructions.php` (blob `ffbc62465fab43f1144686e5fd7d3afba42fd050`) i el test `intra-routine-payment-instructions-no-db.php` (blob `83f393ac1c3da4a2634ebe87a7996b00fbbd9505`); fitxer original de la plantilla verificat per SHA `34b14be5b11a7ebb4fcd62b61083dbf45b1d23aa`. S'ha eliminat una dependència accidental de `mbstring`. Les proves de la BD, sessió, ACL, DOM i correus reals són pendents.

**Estat:** implementació parcial a PR #1957 DRAFT, sense activació, QA real a Comvive ni desplegament. Les dades WEB no substitueixen l'autoritat fiscal del SIF.

## 23/11/2026 · Revisió addicional del preflight i de l'ACK (PR #1957, encara DRAFT)

- **Arrencada Comvive CLI corregida:** `IntranetPendingNoticeQaPreflight::inspect()` comprova abans de tot `PHP_SAPI === 'cli'`, carrega la configuració privada amb `IntranetRuntimeEnvironment::load()` i **després** verifica `SIF_ENV=development`. El fitxer `qa-pending-course-notice-check.php` no pressuposa ara que Cron hereti `SIF_ENV`. Els flags d'enviament segueixen OFF.
- **Esquema del worker completat:** `IntranetPendingNoticeOutboxSchemaGuard` exigeix també `LAST_ERROR_CODE VARCHAR(80) NULL`. És un camp que el worker escriu en fer ACK/revisió d'un enviament QA; la seva absència o una definició més restrictiva es detecta abans de reclamar cap correu. El DDL candidat ja incloïa aquesta columna.
- **Proves afegides/actualitzades:** `intranet/tests/intra-pending-notice-outbox-schema-guard-no-db.php` conté tres casos negatius nous (camp absent, massa curt, NOT NULL). `intranet/tests/intra-pending-notice-qa-private-boot-no-db.php` simula un procés CLI sense `SIF_ENV` heretat, carrega un INI temporal DEV i comprova que el preflight s'atura per una configuració SMTP intencionadament invàlida **abans de tocar PHPMailer, BD o xarxa**. És una prova de desenvolupament a executar en PHP CLI aïllat; no és el preflight d'operació.
- **Evidència en aquesta continuació:** 14/14 comprovacions estructurals sobre els blobs actuals del repositori. **No s'han executat els tests PHP natius, ni MySQL8, ni HTTP, ni SMTP ni Cron de Comvive.** El codi continua sense desplegar, sense DDL aplicat, sense enviar correus ni canviar `correu_pendent_inici`.
- **Seqüència següent:** reconciliar la branca amb `main` vigent (que ha avançat després de la PR #1961); executar primer les dues proves PHP sense BD, verificar metadades amb SQL de només lectura i compte operador, crear esquema/comptes només amb autorització de migració i, finalment, executar `qa-pending-course-notice-check.php` per PHP CLI. **No executar `--once`** fins a tenir evidències del preflight, remitent i bústia QA validats; mai enviar als alumnes en aquesta fase.

## 23/11/2026 · Sincronització final de la branca i verificació funcional estàtica

- **Main incorporat a la branca, sense modificar `main`:** commit de fusió `0f01757c6248bc4f5b87567e786f2767c37414f7`, pares `3ba3ba926bff00a7332a23a8e8d3767540479663` i `8b2a787838e0d7ef1e48d77ddc009f81e7190289`. Comparació posterior: `behind=0`, `ahead=217`, 68 fitxers de la PR conservats. No solapaments en els fitxers modificats per `main`. Conservats íntegrament els canvis de confirmació WEB/PAY de la PR #1961 i l'apartat INTRA.
- **Revisió del recorregut, només sobre el codi:** llistat limitat a `curs.ESTAT='P'` i `INSC CURS='0'`; paginació 30+1; estats de `correu_pendent_inici`; lectura comercial `A_PAGAR/PAGAMENT` de WEB; casos especials/receptor compartit en `REVIEW`; previsualització individual sense SMTP; permís de preparació `ROLS_ENVIAR_MSG`; idempotència per matrícula/edició i hash del destinatari; `HOLD_PAYMENT_LINK` per manca d'accés durador amb codi; relectura WEB abans de QA; entrega SMTP exclusivament a una bústia de prova; `QA_SENT` no es converteix en `SENT` ni marca `correu_pendent_inici`.
- **Defecte de navegació corregit en un commit posterior:** `app/ajax/avisos-cursos-pendents.php` deixava veure l'enllaç temporal de Secretaria només perquè la matrícula fos pagable, sense comprovar si l'usuari podia accedir a la ruta `/enllac-pagament-curs.php`. Aquesta ruta valida `/alumnes/mostrar-alumne/` via `LegacyInvoiceReadContext`. Ara l'AJAX revalida explícitament el mateix permís READ i només mostra l'enllaç si existeix; si no, manté intacta la consulta econòmica i oculta l'acció. No s'alteren l'ACL de destí, l'emissió del token ni els pagaments.
- **Prova estàtica de regressió:** afegida a `intranet/tests/intra-pending-notice-static-contract-no-db.php` per exigir el control READ del destinatari. Verificats 20/20 contractes estructurals del llistat/previsualització/cua, 19/20 del worker/interfície més un comparador amb fals negatiu per majúscules corregit en una comprovació posterior, i 9/9 comprovacions específiques del nou gate. **Això no és l'execució dels PHP natius ni validació funcional HTTP/MySQL/SMTP.**
- **Situació d'explotació:** DRAFT/NO-GO. Sense DDL, flags, correus, Cron, desplegament FTP o canvis WEB/SIF. Encara s'han d'executar els PHP tests natius (inclòs el bootstrap CLI), preflight SQL amb DBA, `qa-pending-course-notice-check.php` al PHP CLI de Comvive i proves autenticades de rols/CSRF, llistat, imports, observacions i previsualització amb dades DEV. Els missatges amb pagaments pendents continuen retinguts fins a un accés de correu durador verificat.
