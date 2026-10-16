# UC-002 — Confirmació de rebut manual, cua privada i recuperació

**Data:** 2026-10-17 (Europe/Madrid) · **Candidata propietària:** [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903) · **Base revisada:** `main@89859625f94629c56d83649cf7c62358a962f22d`.

**Estat:** IMPLEMENTAT EN BRANCA, PROVAT LOCALMENT EN PART, **NO INTEGRAT / NO ACTIVAT / NO DESPLEGAT**. UC-002 global PARCIAL. Les entrades HTTP del workspace continuen amb 503 incondicional; els mutadors GET retirats continuen en 410. Cap secret, flag ni paràmetre real modificat.

## Regla de negoci revalidada

El cobrament manual/transferència és un **CHARGE CONFIRMED** que ja té `UUID_PAYMENT`, una única assignació fiscal `INVOICE_PAYMENT` i un moviment `EXTERNAL_ALLOCATION` vinculat a la línia fiscal positiva de la matrícula. El SIF és l'únic escriptor econòmic. **Desar un cobrament i enviar-ne la confirmació són operacions diferents**. Una fallada de WEB o correu no pot registrar un segon CHARGE, modificar la factura o convertir una resposta HTTP ambigua en "no s'ha cobrat".

`CoursePaymentNotificationService` i el worker CURS de main són propis de cobrament Redsys i exigeixen `DS_ORDER`; no s'inventa cap ordre Redsys per cobraments manuals. Un missatge d'observacions/fraccionament procedent del modal legacy tampoc no és automàticament una confirmació de rebut. Aquest lot **no** modifica #969 (productor/worker CURS), #902 (PACK/REGAL), #929 (fraccions), #911 (reclamacions) ni #946 (projecció documental).

**Decisions:** DEC-GOV-2026-10-11-01 (registre immutable i separació estats), DEC-IDEMP-2026-10-12-01 (replay i referència), DEC-FRAC-2026-10-11-01/03/05 (factura abans de pagar, descomptes i traça de fons). No es proposa cap nou criteri fiscal: els casos d'altres receptors i excepcions queden **PENDENT VALIDACIÓ FISCAL** i en rutes especials.

## Recorregut de codi afegit

1. `ManualCourseReceiptNoticeService::preview`: SELECT de `payment_transaction`, `payment_allocation`, `factura`, `factura_linia`, `fact_rels`, `enrollment_fund_movement` i `inscripcions` WEB. Només una matrícula ordinària, una factura ISSUED, una assignació exacta, un moviment CONFIRMED de fons, un origen INSCRIPCIO directe i una línia fiscal positiva coincidint amb `ID_FACTURA_LINIA`; qualsevol buit o ambigüitat falla tancat. No accedeix a `original/` ni `codi-drive/`.
2. `ManualCourseReceiptNoticePlan::build`: contracte pur, UUID estrictes, import de cèntims exacte, pagador/matrícula vinculats, correu WEB vàlid. Construeix una única clau `NOTIFY|MANUAL_COURSE_RECEIPT|PAYMENT:<UUID_PAYMENT>` i hash SHA-256 del destinatari i de la referència externa. No persisteix correu ni banc en text pla al payload d'outbox.
3. `ManualCourseReceiptNoticeService::queue`: transacció SIF pròpia amb `NotificationOutboxRepository::enqueue` i rollback per qualsevol error, sense iniciar cap cobrament, factura, PDF/QR o enviament. Reintentar l'encuatge reutilitza la mateixa identitat o dona conflicte material. No hi ha cua automàtica per un cobrament silenciós; és **opt-in** explícit.
4. `ManualCourseReceiptMailComposer::prepare`: valida el tipus/versió i torna a llegir font econòmica, titular i correu WEB abans de preparar el missatge, contrastant tot l'outbox i la referència bancària via hash. La plantilla diu que el rebut no garanteix haver liquidat tot el deute. No adjunta documents fiscals: són una altra operació de custòdia/permisos.
5. `ManualCourseReceiptDeliveryWorker::processOne`: inspecció per defecte, revisió del PENDING, preparació abans del claim, relectura després de claim exclusiu, SMTP només després de nou contrast. SENDING/FAILED/SENT/CANCELLED no es reenviaran automàticament. Si SMTP és ambigu, conserva SENDING per revisió; si falla abans del transport, es pot registrar FAILED_PRE_SEND. Transport `NotificationPhpMailerTransport` redirigeix a bústia QA en DEV.
6. CLI `queue-uc002-manual-receipt-notice.php` / `process-uc002-manual-receipt-notice.php`: exclusives de consola, inspecció per defecte, parella de BD real revalidada `sif_dev/web_dev`, `sif_pre/web_pre` o fixtures TEST `sif_test_uc002_notice/sif_test_uc002_notice_web`, producció prohibida; enqueue requereix `SIF_UC002_MANUAL_RECEIPT_NOTICE_ENABLED=1` i enviament real només DEV amb `SIF_UC002_MANUAL_RECEIPT_SMTP_ENABLED=1` addicional. **Cap flag habilitada** ni credencial creada.

La consulta i el registre poden consumir `UUID_PAYMENT` que ja existeix després del commit; cap trucada de notificació crea `payment_transaction`. L'executor SMTP no corre en background, ni cap worker està programat o activat.

## Reproducció prevista (NO EXECUTAR sobre entorns reals sense autorització)

```bash
# Inspecció privada: read-only
php sif/scripts/queue-uc002-manual-receipt-notice.php UUID_PAYMENT
# Opt-in amb credencials/grants i autorització posteriors: només insereix outbox
php sif/scripts/queue-uc002-manual-receipt-notice.php UUID_PAYMENT --enqueue
# Simulació de compositor i destinatari: cap SMTP, cap claim
php sif/scripts/process-uc002-manual-receipt-notice.php UUID_NOTIFICATION
# --send NOMÉS és possible després d'habilitació DEV/QA separada; no s'ha executat.
php sif/tests/run-uc002-manual-notice-offline.php
```

## Proves de la continuació

**Proves realment executades localment (PHP 8.4.24, fonts exactes comprovades per Git blob SHA):**
- Pla pur i invariants: **24 PASS / 0 FAIL**.
- Servei SELECT/queue/rollback amb PDO simulat: **10 PASS / 0 FAIL**.
- Compositor i worker dry-run, canvis de destinatari, SENDING sense resend i bloqueig d'enviament: **9 PASS / 0 FAIL**.
- **Total 43 PASS / 0 FAIL**; tests dirigits en harness temporal, no suite del repositori complet. `php -l` dels quatre serveis materialitzats exactes: **PASS**.
- `sif/tests/run-uc002-manual-notice-offline.php`: **22 escenaris escrits a #903, encara NO EXECUTAT en el checkout remot complet**. No traslladar els 42 casos del harness com si fossin un PASS d'aquest runner.

**NO EXECUTAT:** MySQL 8/InnoDB dues connexions, outbox real, grants WEB SELECT-only, enviament QA, SMTP, pàgina autenticada/rol/CSRF/HMAC, navegador, entrades 503, flags, migracions, producció, PR completa i GitHub Actions verd. L'error de runner Actions pre-step conegut tampoc no és prova d'una regressió funcional.

## Procedència, regressions i límits

- Reutilitza `NotificationOutboxRepository`, `NotificationOutboxDeliveryService`, `NotificationPhpMailerTransport` i `SifException` ja integrats; cap modificació compartida.
- La projecció econòmica ordinària WEB, l'ACK estricte, el ledger, la idempotència i la recuperació de postcommit continuen sent responsabilitat de #903.
- Els nous serveis, CLI i runner són **nous canònics en #903**, no una restauració de fonts legacy. No hi ha escriptura fiscal antiga ni modificació d'`original/`/`codi-drive/`.
- **SUPERADA PER aquest lot:** l'absència total d'un contracte separat per a la confirmació de rebut manual sense DS_ORDER. **NO SUPERADA:** el modal save/send d'observacions/fraccionament, el cutover/activació de l'acció de notificació intranet (ja implementada però protegida amb 503), la publicació operativa de l'endpoint, les proves d'entorn, el tractament PACK/GRUP/USOC/UC-023/024 i la validació de fiscals especials.
- Un canvi d'email després d'encuar es considera REVIEW i no envia el mateix correu a una altra persona; cal valoració operativa abans de reenviar.
- Rols reals, destinataris, consentiments, etiquetatge de plantilles, FKs/migracions existents i cutover són portes independents abans de cap GO.

**Dictamen:** documentació + codi preparats en PR #903. UC-002 **NO ACABADA**, sense merge ni desplegament.

## Handoff HTTP autenticat preparat en aquesta continuació

**SUPERADA PER la continuació del 17/10 únicament l'absència de wiring intranet de notificació de rebut.** No supera els 503 ni el flux separat d'observacions del modal.

- `intranet/js/alumnes-pagaments.js`: la cronologia només mostra **Preparar avís de rebut** a l'editor amb lectura econòmica íntegra sobre un CHARGE CONFIRMED INTRANET MANUAL/TRANSFERENCIA i assignació INVOICE_PAYMENT. Aquest botó és **posterior i independent** a l'acció de registrar pagament: no transmet import, referència ni email, només UUID del rebut i factura. El pagament no es torna a registrar en cas d'error de notificació.
- `intranet/ajax/alumnes/enviarRebutManual.php`: nova entrada amb **503 incondicional abans d'includes**, seguida de contracte POST JSON, sessió refrescada, ACL d'escriptura d'`/alumnes/pagaments/`, mateixa procedència, CSRF del workspace, lectura completa SIF signada i cerca de la parella factura/rebut CONFIRMED no ambigua. Error o timeout d'encuatge → `notice_queued=null` i `notice_recovery_required=true`, mai `mutation_performed=false` per al CHARGE.
- `intranet/SifInternalApiClient::queueManualReceiptNotice`: reutilitza el transport signat HMAC/nonce/actor/rol de `requestTo()` i construeix l'URL del mateix host PAY que `registerPayment`, amb path propi. No es modifica el mètode de cobrament ni el payload idempotent.
- `sif/public/api/payments/manual-notice.php`: endpoint PAY propi, **503 incondicional abans de dependències**, amb contracte posterior de només un UUID_PAYMENT signat, rol `payments.write_roles`, parella SIF/WEB revalidada, flag de notificació desactivada per defecte i exclusió de producció. La ruta només encua un missatge idempotent; retorna `mail_sent=false` explícit. No registra CHARGE, no envia SMTP ni introdueix nova factura.
- `intranet/tests/uc002-read-integrity-ui.test.cjs`: tres regressions noves (botó només en rebut confirmat/editor, lector sense botó, ni Redsys ni refund ni reclamació). `intranet/tests/uc002-http-boundaries.py`: cinc combinacions de mètode més per a l'AJAX 503. `sif/tests/run-uc002-manual-notice-offline.sh`: lint de nou PHP i comprovació GET/POST/PUT/HEAD dels dos nous endpoints desactivats, més runner offline; no crida `run-tests.php` destructiu.

**Proves locals afegides fora del checkout remot:** V8 ha compilat el JS canònic de la PR i ha executat sis casos reals sobre `paymentRowsHtml`: **6 PASS / 0 FAIL** (autoritzat, lector, PENDING, REDSYS, REFUND, CLAIM). Comprovació estàtica SHA de les dues capçaleres PHP: els 503 apareixen abans de qualsevol require, consulta de config o autenticació (PASS). El runner de 22 casos i les proves noves de HTTP/Node del repositori complet **continuen NO EXECUTAT en aquesta sessió**; no convertir la inspecció en proves de servidor.

**Límit deliberat:** encara no existeix cap prova d'E2E real amb un operador, WEB/SIF MySQL, sessió, HMAC i SMTP. El botó visible en el codi desenvolupat no serà accessible mentre el workspace general continuï en 503. La correcció del test de font canònica és la PR separada #1016, sense solapament; ha de reexecutar-se amb la versió final de #903. El token de CSRF no substitueix el rol HMAC al SIF. Cap activació ni merge feta.

## Lector WEB separat i verificació final del lot

Per evitar una elevació de permisos del connector llegat, les dues CLI i l'API PAY han deixat d'utilitzar `ConnectionFactory::makeLegacy` i invoquen la nova `Uc002ManualNoticeWebReader::connect`. El lector exigeix una connexió privada explícita i no pot reutilitzar el DSN del SIF ni el del legacy genèric. Variables **a configurar només durant la fase d'entorn, fora de Git**:

```text
SIF_UC002_WEB_NOTICE_READER_DSN
SIF_UC002_WEB_NOTICE_READER_USER
SIF_UC002_WEB_NOTICE_READER_PASSWORD
```

Les credencials han de ser d'un compte WEB amb **SELECT exclusivament sobre els camps necessaris d'inscripcions** i metadades imprescindibles, sense UPDATE ni privilegis sobre SIF, GESTIO o INTRANET. La funció revalida la parella real de noms de base de dades: DEV `sif_dev / web_dev`, PRE `sif_pre / web_pre`, TEST sintètic aïllat `sif_test_uc002_notice / sif_test_uc002_notice_web`. L'entorn production és prohibit. La validació de grants, servidors, DSN, esquema físic i existència de les dades **NO EXECUTAT**. Les variables actuals no s'han creat ni activat.

### Evidència complementària de codi i barreres (mateix 17/10)

S'han tornat a consultar els blobs exactes de GitHub i materialitzat selectivament els fitxers executables en un directori de proves temporal; `git hash-object` ha coincidit amb els blobs publicats, inclosos planificador, servei, compositor, worker, lector, dues CLI i dos endpoints. Amb **PHP 8.4.24**:

| Abast real | Resultat |
| --- | --- |
| Funcions pures (import, UUID, hash, replay i errors) | **24 PASS, 0 FAIL** |
| Servei d'origen, encolat, rollback i anchor amb PDO sintètic | **10 PASS, 0 FAIL** |
| Compositor, destinatari, dry-run, SENDING sense doble SMTP | **9 PASS, 0 FAIL** |
| Lector dedicat: prod prohibida, secrets absents, DSN SIF prohibit | **3 PASS, 0 FAIL** |
| Javascript de cronologia real executat en V8 (editor/lector/PENDING/Redsys/REFUND/CLAIM) | **6 PASS, 0 FAIL** |
| HTTP loopback GET/POST/PUT/HEAD/DELETE sobre els dos PHP exactes, sense sessió | **10 PASS, 0 FAIL** |
| `php -l` sobre nou serveis/CLI/endpoints exactes | **9 PASS, 0 FAIL** |

**No sumar aquests resultats com si fossin 70 proves independents:** els 9 lints i les 8 invocacions CLI de barreres verifiquen propietats ja incloses en part a les altres proves; total de proves dirigides de comportament **46 PHP + 6 JS + 10 HTTP**, sense afirmar suite GitHub completa. Les execucions amb PDO sintètic no acrediten SQL real, FKs, locks d'InnoDB, transport SMTP o sessió autenticada. El runner GitHub de 21 escenaris i l'script agregador de lint/503 s'han publicat però **NO EXECUTAT aquí sobre el checkout complet de #903**.

El consumidor JS presenta PENDING com «en cua, no enviat», SENT com «ja consta notificat» i SENDING/FAILED/CANCELLED com «requereix revisió», sense reintentar el cobrament. La comprovació addicional de la línia fiscal requereix coincidència d'`ID_FACTURA_LINIA` amb una línia positiva de la mateixa matrícula; `receipt_reference_hash` forma part del snapshot outbox per detectar alteracions del rebut original. Aquestes garanties ja estan a la candidata, **no** al main revisat.

**NO EXECUTAT** després de la darrera composició: tests reals HMAC+ACL+CSRF després de retirar les barreres 503, HTML/DOM de navegador, fonts/receptors multiinscripció, MySQL8/concurrència de 2 connexions, SMTP DEV cap a QA, directoris/configuració del hosting, BDs separades i CI executable. Cap prèvia es reetiqueta com a PASS general ni com a permís de deploy.

**Revalidació del main:** després de `main@89859625...`, s'ha observat `main@f7a85d919c9f53d51771c89d99b6684b4ed0d483`; comparació amb 92 commits i 65 paths de delta, **cap dels 17 paths propis de notificació coincidents**. #929 i #946 continuen avançant independentment; no se n'ha absorbit cap delta. No executar merge sense permís.

**Estat de tancament:** el **codi preparatori del rebut manual opt-in** està desenvolupat, documentat i amb proves dirigides sobre fonts exactes. **NO GO operatiu i UC-002 global encara PARCIAL** mentre continuïn 503, modal legacy save/send, variants d'altres UCs, dependències compartides i proves d'entorn.

**Enduriment final:** el número visible de factura no pot contenir CR/LF ni altres caràcters de control que arribarien a un subject SMTP. El runner nou incorpora una regressió dirigida; font PHP i test local efectivament reexecutats i coincidents amb el blob Git. Cap SMTP real executat.
