# UC-058 — Guard d'entorn del consumidor de notificacions CURS (candidata)

**Data:** 16/10/2026. **Base immutable revisada:** `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`.
**Estat:** correcció tècnica proposada en branca, pendent de revisió i d'autorització de merge. NO equival a proves SMTP, desplegament o UC-058 completa.

## Fonts i decisions vigents

- `AGENTS.md`, `README.md`, `sif/README.md`, `sif/config/ENVIRONMENTS.md` i `sif/scripts/README.md`.
- `00-control/01-governanca/registre-decisions.md` i `PROTOCOL-DECISIONS-2026-10-11.md` (DEC-GOV-2026-10-11-01).
- DEC-UC014-REDSYS-EMAIL-WEB-2026-10-14-03: el correu CURS en DEV exigeix bústia de proves abans del claim i no s'envia a l'alumne.
- DEC-UC014-PAY-PHPMAILER-2026-10-14-04: PHPMailer propi de PAY/SIF; no dependència d'execució amb WEB.
- PR integrades #909, #951 i #952. PR obertes #902 (PACK/REGAL; no CURS) i #882 (productor GRUP); els seus fitxers no es toquen.

**Proposta tècnica acotada:** rebutjar el lliurament de CURS en `local`, `test` o qualsevol mode desconegut; normalitzar el mode `development` abans d'aplicar el desviament a la bústia QA. No es canvia la política de PRE/PROD ni s'aprova l'activació del transport. Si es considera que aquesta defensa modifica una regla tècnica aprovada, l'acceptació formal queda **PENDENT DE DECISIÓ**; aquesta PR és draft.

## Defecte comprovat al codi de main

El worker `sif/scripts/process-course-notification-outbox.php` només executava el desviament QA quan `getenv('SIF_ENV') === 'development'`. En `local`, `test` i modes desconeguts continuava cap al destinatari original quan existien credencials SMTP. Amb `SIF_ENV=DEVELOPMENT` o espais, el guard no reconeixia DEV literal i també podia ometre la redirecció. El fitxer `sif/config/sif.php` ja normalitza el mode per a la selecció de fixtures, però retornava `config['env']` sense normalitzar; calia un guard explícit al worker.

## Correcció selectiva

1. La lectura CLI d'un UUID existent amb `SENT`, `SENDING`, `FAILED` o `CANCELLED` continua sent de només lectura i retorna sense obrir WEB ni SMTP.
2. Una notificació `PENDING` obté el mode normalitzat de `config['env']`; només `development`, `preproduction` o `production` són entorns candidats. `local`, `test`, buit o qualsevol valor desconegut fallen abans de `ConnectionFactory::makeLegacy`, de carregar PHPMailer, de `claim` o de `send`.
3. `development` obliga a `SIF_DEV_SMTP_TEST_RECIPIENT` i envia només a la bústia de proves, independentment de les majúscules o espais al mode configurat.
4. Els camins PRE/PROD no s'han activat ni ampliat: el seu eventual ús efectiu requereix gates i autorització separada. El comportament preexistent de configuració no és una prova d'autorització operativa.
5. El `claim` transaccional, el journal UC-111, `notification_delivery_attempt`, els estats i la recuperació de resultat SMTP ambigu es preserven íntegrament.

## Procedència / matriu de promoció

| Font | Classificació |
| --- | --- |
| `sif/scripts/process-course-notification-outbox.php` a main, blob `191537d9479b36836d36429fbec5cd25cd6c3162` | **ADAPTAT EN BRANCA**, guard nou abans de WEB/SMTP/claim; no integrat |
| `sif/tests/Contract/uc058-course-preclaim-pure.php` a main, blob `123af484b6d0fa23676f9a94582fdb939a58b1d7` | **ADAPTAT EN BRANCA**, nou ordre/normalització a verificar posteriorment |
| `sif/src/Repository/NotificationOutboxRepository.php`, blob `40e45329e0ce462b345871d7519d4a52abc56282` | **JA CONSOLIDAT**, sense canvis |
| `sif/src/Service/NotificationOutboxDeliveryService.php`, blob `635a8767f80a9d8749b7c7062c2bfe478f0f28ad` | **JA CONSOLIDAT**, sense canvis |
| `codi-drive/web-actual/MailSMTPComvive.php`, blob `8fd9d1f625a2045cdd628df88b906d6d7f6894df` | **SUBSTITUÏT COM A PATRÓ SIF**, send dins constructor |
| `original/web/MailSMTPComvive.php`, blob `012059c0c2a08b19b1662c77a4097c76810ae7cd` | **HISTÒRIC IMMUTABLE**, send dins constructor |
| `web/MailSMTPComvive.php`, blob `a94b99f3219e5c91923721722d3acc64a2125c33` | **CANAL WEB** amb polítiques DEV pròpies; no promocionar ni retirar en aquest lot |
| `sif/scripts/run-payment-notifications.php` i transports associats de #902 | **PENDENTS DE PROMOCIÓ PER UN ALTRE FRONT**, excloure d'aquesta PR |
| `GroupPaymentNotificationService.php` de #882 | **EN BRANCA, UN ALTRE FRONT**, no duplicar |

## Selecció temporal dels reintents pendents

El `nextCourseNotification` de `main` utilitzava `NEXT_ATTEMPT_AT <= CURRENT_TIMESTAMP(6)` i, per tant, depenia del fus de sessió MySQL. El guard bloquejant `NotificationOutboxDeliveryService::claim` compara `NEXT_ATTEMPT_AT` amb un `DateTimeImmutable('now', Europe/Madrid)`. Amb MySQL en UTC, els dos filtres podien discrepar i retardar la recuperació d'una notificació elegible.

La migració `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql` defineix `notification_outbox.NEXT_ATTEMPT_AT` com a `DATETIME(6)` (sense fus horari incorporat), cosa que reforça la necessitat de comparar amb el domini temporal que utilitza el servei de claim.

**Canvi de codi en aquesta mateixa branca:** seleccionar amb consulta preparada i paràmetre `$nowMadrid` de `Europe/Madrid`, el mateix domini temporal que el servei de claim. No altera valors de BD, schema, `NEXT_ATTEMPT_AT`, SMTP ni la política de reintents; només alinea el filtre previ. La prova de contracte estàtic detectarà la reintroducció de `CURRENT_TIMESTAMP(6)` en la selecció CURS. Prova amb sessió MySQL UTC/Madrid, canvi d'hora d'estiu i instant de venciment **NO EXECUTADA**; ajornada.

## Errors, límits i recuperació

- Rebuig abans de claim: l'outbox roman `PENDING`, sense intent `SENDING` nou.
- Destinatari/hashes invàlids, plantilla invàlida o SMTP no configurat: segueixen fallant abans de claim segons el guard existent #909.
- Fallada de transport després de claim: `SENDING` ambigu i conciliació manual, mai reenviament cec.
- `SENT/FAILED/CANCELLED/SENDING`: consulta informativa sense efecte (fix #951), no prova lliurament real.
- **Límit pendent d'acord:** el consumidor CURS no té encara el mateix opt-in doble ni el mode dry-run per defecte que proposa #902 per PACK/REGAL. No inventar una aprovació PRE/PROD, ni activar cron o SMTP en aquesta PR.
- **Dependència externa pendent:** cobertura SMTP GRUP, REGAL reserva/bescanvi, USOC, TALLER i altres tipus no acreditada. No ampliar el lot.

## Defecte pendent d'un altre front: notificació de compra REGAL

El `main` revisat de `sif/src/Service/RedsysGiftInvoiceService.php` (blob `5d0fa6645c9d2cd3361ead2e799cb64d0b0c2fca`) crida `InvoiceService::issueInvoice()` i, **després** que aquest mètode retorni, fa `GiftPaymentNotificationService::enqueue()` en una operació separada. Una fallada entre els dos passos pot deixar la factura emesa sense l'outbox esperada. La PR #902 ja ho assenyala com a gate de revisió, però **no implementa aquí aquest canvi de productor**.

**Fitxer afectat:** `sif/src/Service/RedsysGiftInvoiceService.php` (no modificat en aquesta PR; propietat pendent d'acordar amb el front REGAL/UC-017). **Prova a afegir pel propietari:** forçar una excepció d'`enqueue` després d'un `issueInvoice` confirmat, repetir la mateixa ordre i acreditar recuperació idempotent d'una sola factura, un sol CHARGE i una sola notificació `PENDING`, sense SMTP ni duplicació. **Estat:** pendent de correcció/validació, no defecte reparat per #969.

## Replays Redsys CURS amb saldo acumulat posterior

**Defecte estàtic addicional (main, abans d'aquesta branca):** `RedsysLegacySyncingProcessor::process` torna a projectar el saldo WEB amb `CourseLegacyPaymentSyncService::sync` en cada retry del mateix `DS_ORDER`; el saldo és acumulat sobre tots els CHARGE/REFUND/COMPENSATION confirmats. Si entre la notificació inicial i el retry hi ha un segon rebut, `CoursePaymentNotificationService::enqueue` reconstruïa `confirmed_amount`, `projected_payment`, `remaining_after` i `payment_status` amb els valors nous. `NotificationOutboxRepository` els comparava amb la mateixa clau `NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:{DS_ORDER}` i rebutjava el replay com un payload diferent, fins i tot amb la mateixa factura, el mateix `UUID_PAYMENT`, el mateix destinatari i el mateix import del cobrament inicial. El worker podria acabar en incidència després d'haver persistit un correu vàlid.

**Correcció en aquesta branca, sense tocar #946:** `sif/src/Service/CoursePaymentNotificationService.php` construeix i valida primer el contracte actual, i consulta si el mateix outbox ja està registrat. En aquest cas recupera de la instantània persistent *només* els quatre camps acumulatius esmentats. A continuació passa el missatge complet a `NotificationOutboxRepository::enqueue`, que **continua verificant estrictament** totes les dades, incloent `UUID_FACTURA`, `UUID_PAYMENT`, hash de destinatari, `DS_ORDER`, IDPAG, ID_INSC, import del rebut, curs i plantilla. Ni actualitza una fila `SENT`, ni la torna a `PENDING`, ni modifica saldo, factura o CHARGE. Qualsevol altra discrepància segueix fallant tancada.

**Fitxers / propietat:**

| Fitxer | Estat d'aquest lot |
| --- | --- |
| `sif/src/Service/CoursePaymentNotificationService.php` (main blob `945c7c8be60f951d1670d2df5d994d5e27c587fb`) | **ADAPTAT EN #969**, congelació de quatre camps de projecció en replay |
| `sif/tests/Unit/CoursePaymentNotificationContractTest.php` (main blob `efd6a87e0beaf2e5e6ea6fde08e18d1a181267d3`) | **ADAPTAT EN #969**, casos sense BD de replay després de fraccionament, canvi d'identitat i corrupció |
| `sif/src/Repository/NotificationOutboxRepository.php` (main blob `40e45329e0ce462b345871d7519d4a52abc56282`) | **JA CONSOLIDAT I INTACTE**, conserva comparació íntegra |
| `sif/src/Service/RedsysLegacySyncingProcessor.php` (main blob `9465957d4b90405398ce73223e9e507bd584b639`) | **NO TOCAT; PROPIETAT #946 (UC-047)**; la projecció postcommit no s'ha reimplementat |

**Regla aplicada:** el contingut de la notificació d'un cobrament confirmat queda congelat a la primera persistència; no es recalcula el text històric del primer rebut després del segon pagament. Això implementa la idempotència ja vigent, però s'ha de revisar funcionalment la lectura d'un missatge diferit que anunciï un saldo històric. **PENDENT DE VALIDACIÓ FUNCIONAL** abans de fusionar, sense inferir aprovació nova.

**Runner pur previst (NO EXECUTAT):** `php sif/tests/run-uc058-replay-pure.php`, que només carrega el test unitari amb PDO simulat. No substitueix les integracions. Prova estàtica independent: `php sif/tests/Contract/uc058-course-preclaim-pure.php` (també NO EXECUTADA).

**Regressions escrites, no executades:** test amb primer rebut parcial i segona fracció posterior que dona saldo complet; `SENT` reutilitzat amb UUID únic; quatre divergències materials que han de fallar (UUID_PAYMENT, import del rebut, correu, títol); payload històric incomplet que falla abans de `enqueue`. Gates posteriors: MySQL sobre 2 DS_ORDER i dues connexions, fallada de `markProcessed` rere `enqueue`, replay amb missatge ja `SENDING`/`SENT`, conciliació WEB i no doble SMTP. No s'executa cap prova ajornada en aquesta fase.

## Límit de recuperació operativa: cua PENDING amb registre no preparable

**Detectat a main i no resolt per #969:** `nextCourseNotification()` pren el primer `PENDING` vençut de `COURSE_PAYMENT_CONFIRMED` ordenat per `CREATED_AT, ID` amb `LIMIT 1`. Si aquest UUID té payload, destinatari/hash, plantilla o SMTP no preparables, l'excepció exterior surt amb `ERROR` sense claim ni canvi de `NEXT_ATTEMPT_AT`: és coherent amb no marcar `SENDING` abans de `send`, però execucions automàtiques successives poden tornar a seleccionar el mateix registre i impedir avançar a altres notificacions `PENDING`. El CLI admet un UUID explícit perquè un operador pugui tractar un altre missatge sense modificar el bloquejat, però això no és recuperació automàtica del backlog.

**PENDENT DE DECISIÓ D'OPERACIÓ:** definir si cal ajornament `PENDING` amb data, estat d'incidència sense claim, cua per destinataris o tria explícita del següent UUID, amb permisos/auditoria. No declarar `FAILED` per un error anterior al SMTP sense criteri aprovat, ni habilitar reintents cecs de `SENDING`. **Prova diferida:** inserir primer un registre PENDING invàlid i després un de vàlid, invocar el selector en dues execucions controlades i comprovar que no es produeixi cap doble SMTP i quin és el tractament autoritzat del primer. No es modifica el servei ni l'esquema en aquesta PR.

## Proves i evidència

**Revisió estàtica:** lectura directa de `main` i de fonts de contrast, inspecció del guard i del lloc de `claim`, comparació dels paths de #902/#882. Aquesta evidència no equival a PASS d'execució.

**NO EXECUTAT per ajornament exprés:** `php -l sif/scripts/process-course-notification-outbox.php`; `php sif/tests/Contract/uc058-course-preclaim-pure.php`; PHP amb mode `local`, `test`, `DEVELOPMENT` i `development`, configuració SMTP falsa; MySQL, dos workers, timeout/acceptació ambigus, captura QA, PDF READY/SHA, Redsys E2E i hosting.

**Gate de revisió/acceptació:** quan es reprenguin proves, verificar que un `PENDING` en TEST no arriba a `claim/send`, que un `DEVELOPMENT` no arriba al correu original, que els UUID terminals es poden consultar sense credencials SMTP, i que no hi ha regressions CURS/UC-111. Després, revisar la política explícita PRE/PROD i la unificació d'autorització amb #902. Sense GO de merge, FTP, migracions, flags o enviament real.
