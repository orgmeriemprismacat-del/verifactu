# UC-058 — Auditoria de consolidació i contracte d'exclusivitat de consumidors

**Tall:** 21/10/2026 · **main** `38b9f05253c668960c848f3a91224ff63683ff0a` · AGENTS.md blob `8ece6077a291e927a528219a3fc70a4564fadaef`.
**Àmbit d'aquesta PR:** únicament regressió offline additiva i traça de consolidació; ni worker nou, ni servei fiscal, ni canvi de manifest, ni activació. La UC global segueix **PARCIAL / NO-GO**.

## Governança i propietat

Llegits `AGENTS.md`, `README.md`, `documentacio/README.md`, `sif/README.md`, `sif/config/ENVIRONMENTS.md`, `00-control/01-governanca/registre-decisions.md` (main blob `334080c60b6196afdd782317c412134e278f18b3`) i `PROTOCOL-DECISIONS-2026-10-11.md`. La fitxa històrica `documentacio-pendent-validacio/06-fitxes-funcionals/uc-058.md` (blob `fd190dfb5fb0fef7edbb65b70a729db25792e5fb`) i l'UML `.../07-uml-integrat/uc-058-gestionar-outbox-notificacions.md` són antecedents, **no promocionats sense revalidació**.

- **PR #969, CURS**: OPEN/DRAFT, HEAD `0c453c9540709fc103aab0f225e39085a5aa853e`. El worker, productor CURS, proves, documentació i les decisions `DEC-UC058-BATCH-PRECLAIM-2026-10-16-01` i `DEC-UC058-HISTORICAL-RECEIPT-2026-10-16-02` són del seu front. Aquestes decisions consten en branca; **no** en el registre integrat a main d'aquest tall.
- **PR #1020, inspecció privada**: OPEN/DRAFT, HEAD `dc16d5ead813c8b548d273bdd910b38a5a4e5d8d`. Lector, CLI, tests i dues entrades addicionals del manifest PAY pertanyen a aquesta PR; issue #1165 identifica el gate de publicació.
- Compare GitHub main→#969: **35 ahead / 56 behind, 30 paths**; main→#1020: **16 ahead / 56 behind, 16 paths**, merge-base `e97d239b3d015990aad70b7411b7ee55629d55ae`. Entre aquest merge-base i main, 56 commits/49 paths sense solapament de path amb les dues PR al tall consultat. Això **no és aprovació de merge** ni prova de compatibilitat funcional.
- **#902, #909 i #951** ja fusionades; **#841** tancada sense merge. **#882** encara oberta per la dependència de productor GRUP; no se n'assumeix la integració.
- No es creen implementacions competidores ni s'editen les branques #969/#1020.

## Recorregut contrastat (lectura de font, no E2E)

1. Després del fet econòmic/fiscal confirmat, els productors especialitzats encolen amb `NotificationOutboxRepository::enqueue` (`notification_outbox`, `IDEMPOTENCY_KEY`, plantilla/versió, hash de destinatari, payload i correlació). **Una fila encolada no demostra un cobrament ni el lliurament SMTP.**
2. El `NotificationOutboxDeliveryService::claim` integrat a main (`635a8767f80a9d8749b7c7062c2bfe478f0f28ad`) valida estat i venciment sota transacció/lock; registra `notification_delivery_attempt` i `SENDING`. `complete` només marca `SENT` quan s'acredita acceptació del transport; el resultat SMTP ambigu queda `SENDING` i requereix revisió.
3. **CURS:** `process-course-notification-outbox.php` a main (blob `191537d9479b36836d36429fbec5cd25cd6c3162`) selecciona només `COURSE_PAYMENT_CONFIRMED`. #969 proposa lot màxim 20, `--dry-run`, gates opt-in d'entorn, terminal i pendent futur read-only, rebut històric immutable, doble relectura SIF de `CHARGE/CONFIRMED` i `course_payment_fiscal_link` abans/després del claim, comprovació WEB de receptor/hash i tractament conservador de resultats SMTP ambigus. Cap d'aquests increments és encara a main.
4. **PACK/GRUP/compra REGAL:** `run-payment-notifications.php` (blob `97380ad456a3082632f93f93e4121efb3f856c34`) delega a `PrivatePaymentNotificationWorker` (blob `a8010159691ac8535b056471772ad7f711c0dd4f`), que **exclou CURS** de `APPROVED_CODES`, tant al selector de lot com per UUID. El worker deixa en revisió l'ambigüitat i requereix aprovació explícita per l'enviament real.
5. **Inspecció/recuperació:** #1020 ofereix un inspector amb dos SELECTs i màxim 5 intents, sense payload ni destinatari; `SENT` significa acceptació del canal, no recepció. `FAILED` només admet reintent manual quan hi ha evidència pre-SMTP; `SENDING` incert no s'allibera automàticament. No hi ha endpoint HTTP d'inspecció.
6. **Dependències no certificades per aquest lot:** permisos reals de CLI, productor GRUP #882, reserva/bescanvi REGAL en els seus canals, USOC, UC-111, disponibilitat documental PDF/QR i autorització d'accés, configuració WEB/SIF, curses concurrent i acceptació de preproducció.

## Matriu de procedència / acció

| Fitxer o família | Blob/main o branca | Estat i acció |
| --- | --- | --- |
| `sif/src/Repository/NotificationOutboxRepository.php` | main `40e45329` | **Ja consolidat**; no duplicar taules ni `enqueue` |
| `sif/src/Service/NotificationOutboxDeliveryService.php` | main `635a8767` | **Ja consolidat**; preservar bloqueig, UC-111 i estats ambigus |
| `sif/scripts/run-payment-notifications.php`, `PrivatePaymentNotificationWorker.php` | main `97380ad4`, `a8010159` | **Ja consolidats**, consumidor complementari, exclusió CURS |
| `sif/scripts/process-course-notification-outbox.php`, `CoursePaymentNotificationService.php` | main `191537d9`, `945c7c8b`; #969 `9c3c0325`, `1203153a` | **Adaptats a #969; pendents de promoció**, propietat del front CURS |
| `NotificationOutboxStatusInspector.php`, `inspect-notification-outbox.php` | absents a main; #1020 | **Pendents de promoció**, propietat de l'inspector |
| `sif/config/pay-domain-deployment.json` | main `5472b4dc` (965 rutes); #1020 `b4e86dd7` (967) | **Adaptat en branca**; 2 entrades privades addicionals, sense sobrescriure manifest compartit |
| `codi-drive/web-actual/MailSMTPComvive.php`, `original/web/MailSMTPComvive.php` | `8fd9d1f6`, `012059c0` | **Substituïts com a patró SIF**: `send()` al constructor i sense claim; fonts intactes |
| `documentacio-pendent-validacio/.../uc-058.md` i UML | `fd190dfb`, `8946000b` | **Històric a revalidar**, sense promoció cega |
| `sif/tests/Contract/uc058-consumer-ownership-no-db.php` | nova branca d'aquest lot | **Afegit**: gate de codi/packaging que falla si dos consumidors comparteixen CURS |

## Canvi executable mínim i evidència

S'afegeix `sif/tests/Contract/uc058-consumer-ownership-no-db.php`: contracte purament estàtic que llegeix els PHP i el manifest existents, comprova la separació de `APPROVED_CODES`, les dues rutes CLI privades, el filtre CURS, el claim transaccional, el bloqueig de `SENDING` i la unicitat de les rutes al release. **No carrega els workers, no connecta cap BD, no escriu, no envia SMTP i no necessita secrets**. És una cobertura offline complementària a `PrivatePaymentNotificationWorkerTest::testDryRunAndCourseOwnershipLeaveOutboxUnchanged`, que sí requereix MySQL.

- **PASS / revisió estructural executada amb JS/V8 sobre blobs GitHub**: 19 comprovacions / 0 FAIL, incloent separació dels consumidors, exclusivitat CURS, gates #969, propietats read-only #1020, 965→967 entrades del manifest i comparació del patró legacy.
- **NO EXECUTAT expressament**: PHP -l, el nou contracte PHP complet, runners PHP/Node de #969/#1020, MySQL/PDO/PHPMailer sintètics, dos workers reals, builder PAY, SMTP, PDF, Redsys/AEAT i E2E. Aquestes verificacions consten com ajornades als fronts propietaris. Quan es reprenguin: `php sif/tests/Contract/uc058-consumer-ownership-no-db.php`, després els runners dels fronts i les suites d'entorn.
- **FAIL reproduït:** cap en les 19 comprovacions estructurals; no deduir-ne que no hi hagi defectes d'execució.

## Condicions per a una futura integració / entorn

Revalidar SHA de main i compare de #969/#1020, resolució de comentaris/revisions, conservar el registre de decisions amb addicions de #969 (no substituir el de main), comprovar totes les entrades addicionals del manifest PAY i els fitxers privats reals, executar PHP/Node natius quan es permeti i proves sintètiques MySQL/SMTP sense enviament real. Després, amb autorització independent: fixtures aïllades DEV/TEST, doble worker, error preclaim, SMTP acceptat però ACK BD fallit, destinatari canviat, document READY/hash, gates de PRE i permisos d'operador.

**NO-GO:** aquest canvi no fa merge, FTP, migracions, flags ni enviaments. La fitxa antiga `UC-058/README.md` manté antecedents **SUPERATS PER** les notes posteriors de #969/#1020, però no es modifica aquí perquè #969 n'és propietària. Cap decisió funcional o fiscal nova introduïda.


## Addenda de consolidació de branca · 21/10/2026 (SUPERADA PER aquesta addenda: cobertura feble inicial per UUID)

La primera versió del contracte de la #1220 només cercava la cadena literal `COURSE_PAYMENT_CONFIRMED` en tot el fitxer. **Aquest indicador era insuficient:** una cadena present al selector de lot no prova que l'entrada directa per UUID rebutgi una plantilla d'un altre worker.

**Correcció implementada dins la mateixa #1220:** `sif/tests/Contract/uc058-consumer-ownership-no-db.php` extreu per límits de mètode les seccions `PrivatePaymentNotificationWorker::runBatch`, `::processOne`, `NotificationOutboxDeliveryService::claim`, el selector CURS i `loadCourseNotification`. Exigeix la validació de `TEMPLATE_CODE` **dins de la ruta per UUID**, abans del `claim`, i prova la resposta defensiva del consumidor complementari. Per a CURS comprova la comparació explícita `!== COURSE_PAYMENT_CONFIRMED` amb conflicte, no la mera presència del text. Preserva la verificació de la separació de `APPROVED_CODES`, les dues rutes CLI privades, transacció i lock de claim i unicitat del manifest PAY.

**Compatibilitat amb promocions futures comprovada estàticament:** `main` empra `nextCourseNotification()` i #969 `pendingCourseNotifications()`; el contracte accepta **només aquests dos selectors coneguts**, exigint sempre `TEMPLATE_CODE = COURSE_PAYMENT_CONFIRMED`. Això evita introduir un fals FAIL en integrar la #969. El contracte també accepta la inclusió additiva de les dues rutes privades de #1020 al manifest, sense exigir que ja estiguin a `main`.

**Mutacions negatives sintètiques, només en memòria:** el mateix predicat operatiu de cada comprovació ha de rebutjar (1) afegir la plantilla CURS als codis del worker complementari, (2) retirar el guard per UUID del complementari, (3) substituir per PACK la validació per UUID CURS i (4) duplicar una ruta declarada al manifest. No s'escriu cap fixture en cap carpeta, no es carrega cap servei PHP i no s'obre cap connexió.

**Revalidació executada:** 18/18 comprovacions estructurals JS/V8 amb contingut llegit per la connexió GitHub, incloent (a) worker CURS `main` blob `191537d9479b36836d36429fbec5cd25cd6c3162`; (b) worker CURS #969 blob `9c3c032568bccd3961509f6bd61c1d66c9476c72`; (c) `PrivatePaymentNotificationWorker` blob `a8010159691ac8535b056471772ad7f711c0dd4f`; (d) manifests PAY de main i #1020. El PHP publicat conté **16 assercions**, però les comprovacions JS/V8 **no acrediten** que aquest fitxer PHP s'hagi executat ni que les 16 assercions hagin passat amb l'intèrpret PHP.

**Proves natives expressament ajornades:** PHP lint i runner del contracte, runners PHP/Node #969/#1020, MySQL, concurrència, SMTP i E2E. Manté `NO EXECUTAT` per aquests punts, sense canviar l'autorització d'entorn ni ampliar l'abast. Quan s'autoritzi l'execució del contracte propi: `php -l sif/tests/Contract/uc058-consumer-ownership-no-db.php` i `php sif/tests/Contract/uc058-consumer-ownership-no-db.php`; qualsevol FAIL s'ha de reparar abans d'integrar.

**Estat final del lot propi:** implementació de codi i documentació en branca, sense solapaments coneguts, **pendent de prova nativa i review abans de merge**. Això **no tanca** el desenvolupament separat de #969/#1020 ni el conjunt global UC-058.

## Addenda final de packaging de l'inspector #1020 · 21/10/2026

**Defecte de cobertura a #1220, resolt en branca:** la versió anterior només comprovava les quatre rutes dels dos consumidors ja integrats. No detectava una promoció incompleta de l'inspector #1020: fitxer sense manifest, manifest sense fitxer, una sola de les dues dependències o ruta duplicada.

**Nou contracte implementat:** `sif/tests/Contract/uc058-consumer-ownership-no-db.php` comprova la parella privada `src/Service/NotificationOutboxStatusInspector.php` i `scripts/inspect-notification-outbox.php` (relativa a `sif/`). Admet exactament dos estats: (a) totes dues fonts absents i 0/2 entrades al manifest PAY (main actual); (b) totes dues fonts presents i 2/2 entrades úniques a `sifFiles` (candidata #1020). Rebutja estats parcials, entrades òrfenes, duplicats i exposició del CLI en `public/`.

**Sense competència:** la #1220 no edita els dos PHP de #1020 ni el manifest; verifica el packaging amb fixtures sintètiques en memòria i no introdueix cap nou worker ni endpoint.

**Fonts SHA contrastades:** manifest main blob `5472b4dcab7afdc9d0f47d026742b43758fb6b7d` (965 rutes), manifest #1020 `b4e86dd775ce5dc54ef1a28db87711ef7f25f5ec` (967 rutes). Els PHP només existeixen en #1020 en el tall revisat.

**Resultat executat:** 12/12 comprovacions estructurals JS/V8 PASS sobre blobs llegits de GitHub i fixtures de packaging (inclou absent/complet/partial/orfe/duplicat, no-execució de SQL al contracte i 22 etiquetes úniques de comprovació). El fitxer PHP conté ara **22 assercions**, però **NO S'HAN EXECUTAT 22 proves PHP**.

**NO EXECUTAT per ajornament:** `php -l`, execució del contracte PHP, PHP/Node de #969/#1020, MySQL/PDO, concurrència, SMTP, builder PAY, PDF, E2E i hosting. Sense activacions, DDL, FTP ni desplegament.

**Estat:** implementació i documentació d'aquest lot propi completades **en branca**, no integrades. PR #1220 OPEN/DRAFT fins a revisar i executar els gates ajornats. Les PR #969 i #1020 continuen com a fronts propietaris i la UC-058 global no es declara tancada.

## Addenda de protecció dels retorns i estats terminals · 21/10/2026

**SUPERADA PER aquesta addenda:** la versió anterior de la prova per UUID que només buscava el guard i la cadena `UNSUPPORTED_TEMPLATE_REVIEW` en qualsevol punt del mètode. Aquella comprovació podia passar malgrat que la branca del guard deixés de fer un `return` protector. També quedava insuficient el control específic del sol estat `SENDING`, que no revalidava conjuntament `SENT`, `FAILED`, `CANCELLED` ni `PENDING` futur.

**Implementació pròpia publicada:** s'endureix `sif/tests/Contract/uc058-consumer-ownership-no-db.php` (commit `50131f9fdadab1c69cde845688f1782d3c26dd67`). Ara `checkDirect` inspecciona únicament la branca del guard de `PrivatePaymentNotificationWorker::processOne` i requereix que hi aparegui el `return` de `UNSUPPORTED_TEMPLATE_REVIEW` abans de qualsevol `claim`. La mateixa funció de comprovació rebutja en memòria retirar el guard o substituir el retorn per `PENDING`.

`NotificationOutboxDeliveryService::claim` es contrasta amb un predicat per estat que exigeix, per separat, `should_send=false` i el motiu correcte per a `SENT`, `SENDING`, `FAILED`, `CANCELLED`, abans de l'INSERT de l'intent. També es comprova que un `PENDING` amb `NEXT_ATTEMPT_AT` futur retorni `NOT_DUE_YET` abans de crear cap intent i mantingui el rellotge Europe/Madrid. Una mutació negativa del motiu terminal ha de fallar.

**Prova realment feta:** inspecció estructural JS/V8 sobre els blobs obtinguts de GitHub (12/12 PASS, 0 FAIL), incloent comparació del selector CURS i del guard per UUID de `main` i de #969, les quatre branques terminals i dues mutacions negatives addicionals. La prova PHP versionada té **25 assercions** identificables, però **no se n'ha executat cap amb PHP**. Aquest resultat de JS/V8 no és prova d'igualtat semàntica en totes les transformacions de codi ni d'un enviament SMTP.

**Persistència i fronteres inalterades:** `NotificationOutboxRepository`, `NotificationOutboxDeliveryService`, el worker CURS, el worker suplementari, els seus manifests, la base de dades i qualsevol escriptura fiscal no s'han modificat. Es mantenen la propietat de #969/#1020, la documentació històrica i les decisions de les PR, sense promocionar-les a `main`.

**NO EXECUTAT per ajornament exprés:** `php -l`, contracte PHP, altres runners PHP/Node, MySQL, concurrència, SMTP, E2E i entorns. Estat de la PR #1220: implementació de proves/documentació en branca, pendent d'aquestes verificacions i revisió; sense autorització de merge ni desplegament.

## Addenda de connexió al circuit de proves · 21/10/2026 (estat vigent per a #1220)

**Defecte funcional del lot de proves descobert en continuar:** `sif/tests/run-tests.php` carrega només `Database/*Test.php`, `Integration/*Test.php` i `Unit/*Test.php` després d'exigir MySQL i cridar `TestDatabase::fresh()`. El fitxer `sif/tests/Contract/uc058-consumer-ownership-no-db.php` és un script standalone i **no s'executa automàticament** en aquesta suite. El validador general `sif/scripts/validate-consolidated-main.php` pot lintar-lo, però no el crida com a contracte. Les notes anteriors de «contracte versionat» no implicaven una ruta d'execució integrada.

**Correcció implementada i publicada dins la mateixa PR:** afegit `sif/tests/run-uc058-contracts-no-db.php` com a punt d'entrada dedicat, amb guarda `PHP_SAPI === cli`, sense arguments, `require` exclusiu del contracte de propietat, sense `tests/bootstrap.php`, sense `TestDatabase::fresh`, PDO, migracions, workers, SMTP ni shell. Manté el codi 0/1 del contracte i retorna 2 per mal ús/fitxer absent. La suite general destructiva **no** s'ha modificat.

**Descobriment i documentació operativa:** afegit un apartat de UC-058 a `sif/tests/README.md` amb tres ordres segures per quan s'aixequi l'ajornament: `php -l sif/tests/run-uc058-contracts-no-db.php`, `php -l sif/tests/Contract/uc058-consumer-ownership-no-db.php`, `php sif/tests/run-uc058-contracts-no-db.php`. El README de main anterior es preserva literalment abans i després del bloc additiu, sense tocar les instruccions de MySQL ni reinterpretar proves antigues.

**Inspecció estructural executada:** 11 comprovacions inicials del nou runner/README van presentar 10 PASS i 1 fals negatiu del propi inspector (s'havia comprovat erròniament que l'antic README fos un sufix continu, en comptes de preservar el prefix i la cua al voltant del bloc inserit). La comprovació corregida de preservació exacta del prefix i la cua ha donat **PASS**. Cap defecte real d'escriptura del README: original de main preservat. No imputar aquest fals negatiu a les proves PHP.

**NO EXECUTAT explícitament:** PHP natiu, lint, 25 assercions del contracte, proves MySQL/SMTP, concurrència, E2E, builder/host i desplegament. El runner no s'ha executat ni ha certificat cap connexió. La PR #969 és propietària del worker CURS i la #1020 de l'inspector/manifest; aquest canvi és exclusivament de cobertura i accés a les proves de #1220.

**Estat d'implementació d'aquest lot:** codi, runner i documentació completats **en branca**, pendents de proves PHP ajornades i revisió abans de merge. No es declara finalitzada UC-058 global ni integrada #969/#1020. Sense merge, flags, SMTP, FTP, BD ni desplegament.

## Revalidació final independent del contracte offline · 21/10/2026

Amb HEAD de la branca anterior a aquesta nota `5fe0f149813308680bac2e68bd8d5b16b27278b9` i main `38b9f05253c668960c848f3a91224ff63683ff0a`, s'han llegit novament via GitHub els blobs exactes del contracte, els dos workers, el servei de claim i el manifest PAY. S'ha reconstruït independentment en JavaScript/V8 el predicat de **cadascuna de les 25 assercions estàtiques** del contracte PHP: resultat **25/25 PASS, 0 FAIL**. Això cobreix selectors per lot i UUID, guards i retorns, bloqueig de `SENDING`, `PENDING` futur, separació CURS/PACK/GRUP/REGAL, packaging pre/post #1020 i les fixtures negatives de mutació.

**Límit d'aquesta evidència:** la comprovació JS és reproducció estructural dels predicats sobre fitxers llegits, no execució de l'intèrpret PHP ni evidència CI, runtime, MySQL, SMTP, concurrència o hosting. El fitxer natiu manté l'estat **25 assercions PHP NO EXECUTADES** per ajornament expressament preservat. El runner offline `sif/tests/run-uc058-contracts-no-db.php` queda preparat i documentat sense contacte amb bases de dades.

**Tancament de la revisió d'implementació pròpia:** no s'identifiquen altres defectes de codi del lot #1220 en aquesta revalidació; la PR es conserva OPEN/DRAFT amb execució nativa i revisió pendents. Això no aprova un merge ni qualifica la UC-058 global o els fronts #969/#1020. No s'ha fet cap canvi de configuració, facturació, SMTP, migració ni desplegament.
