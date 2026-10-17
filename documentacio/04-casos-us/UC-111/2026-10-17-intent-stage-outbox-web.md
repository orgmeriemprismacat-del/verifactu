# UC-111 / A111-01 — intenció durable de staging WEB→PAY després de matrícula JASOM

**Tall de treball:** 17/10/2026. **Propietari:** PR #1109, basada originalment en `main@e61fb18b00840cf59219fb6d20077e73304e186c`, per sobre de l'alta JASOM atòmica de la mateixa PR. Estat **IMPLEMENTAT EN BRANCA, OFF/NO-GO**. Sense cap merge, DDL, activació de flags, HTTP, SMTP, SQL real ni desplegament. No altera `original/`, `codi-drive/`, UC-020a/b/c/d ni el mòdul de secretaria.

## Raó de la correcció

Una transacció WEB atòmica de matrícula i `recent_titulat` (#1109) no garanteix per si sola que PAY rebi mai el staging després de la confirmació WEB. Fer POST a PAY abans del `COMMIT` seria pitjor: mantindria locks acadèmics mentre es fa una operació de xarxa i podria crear operacions SIF sense matrícula confirmada. Tampoc és segur confiar en un callback Redsys ni en un navegador per repetir el staging.

La BD WEB objectiu ja defineix la **taula genèrica** `web_sif_integration_outbox` a `web/database/schema-next/web_dev_greenfield_2026-10-10.sql`: `REQUEST_UUID`, `SOURCE_KIND`, `SOURCE_ID`, `EVENT_KIND`, `IDEMPOTENCY_KEY` única, `SNAPSHOT_SHA256`, `STATUS`, `CLAIM_TOKEN`, `ACK_RESOURCE_UUID`, intents, retries i dates. **No es crea una segona cua fiscal/JASOM ni es duplica DDL.** El bootstrap WEB històric encara pot no tenir aquesta taula, i `recent_titulat` pot ser MyISAM: cal comprovar la BD física abans d'autoritzar cap alta.

## Contracte del productor

1. Si l'alta és `JASOM` amb `novell=yes`, després d'obtenir el mutex UC-107 però **abans del journal/IDPAG/correus**, el writer exigeix `inscripcions`+`recent_titulat` InnoDB (#1109) i `web_sif_integration_outbox` InnoDB amb **dues claus UNIQUE completes d'una sola columna** (`REQUEST_UUID` i `IDEMPOTENCY_KEY`), les columnes bàsiques i permisos de lectura. Una fallada de preflight bloqueja l'operació, no la transforma en una alta sense staging.
2. Dins la mateixa transacció WEB, després d'`inscripcions` i `recent_titulat`, el productor escriu **exactament una** fila `PENDING` a `web_sif_integration_outbox` abans de `Uc107EnrollmentReceipt::complete()` i del `COMMIT`. Un error d'`execute` o de clau única fa rollback de la transacció conjunta; mai `INSERT IGNORE` ni `ON DUPLICATE KEY UPDATE`.
3. `SOURCE_KIND='INSCRIPCIO'`, `SOURCE_ID=ID_INSC`, `EVENT_KIND='NOVICE_JASOM_STAGE_REQUESTED'`, `IDEMPOTENCY_KEY='UC111|JASOM|INSCRIPCIO:'+ID_INSC`. `REQUEST_UUID` és aleatòria v4. **No es guarden DNI, correu, noms, import o tokens** dins l'outbox. `SNAPSHOT_SHA256` és la **petjada tècnica de la intenció** (ID_INSC + IDPAG + versió), **NO una instantània fiscal ni un preu autoritatiu**. Cap consumidor no pot presentar aquest hash com si fos `trusted_price_snapshot`.
4. El replay UC-107 d'una matrícula amb `novell=yes` exigeix una fila d'outbox concordant. `PENDING` i `PROCESSING` amb `ACK_RESOURCE_UUID=NULL` són recuperables; `ACKNOWLEDGED` requereix UUID SIF v4. `FAILED`, `REVIEW_REQUIRED`, absència, duplicat o ACK corrupte imposen revisió; no crea una matrícula, una operació SIF ni una nova cua.
5. El commit WEB **NO fa crida remota** a PAY, SMTP ni AEAT. La sortida HTTP d'alta és un rebut de matrícula i no acredita staging SIF ni dret promocional. Qualsevol fallada d'enviament posterior roman a l'outbox i s'ha de reconciliar.

## Consum i dependències expressament pendents

- PR #1018 aporta `sif/public/api/novice-promotion/stage.php` i `web/inc/SifNoviceEnrollmentStageClient.php`, HMAC i idempotència al SIF, però **no té encara un emissor comercial provat** que obtingui `canonical_party_key` estable per persona i `trusted_price_snapshot` fiscal verificat de fonts de servidor. Aquests valors **no es poden derivar de `inscripcions.USUARI`, DNI, `$_POST`, ni del hash d'outbox**. Per tant, aquest increment **no marca `ACKNOWLEDGED`, no envia POST i no activa cap worker**: la intenció és durable però el consumidor complet continua pendent.
- Un consumidor futur ha de reclamar de manera atòmica amb `CLAIM_TOKEN`, verificar l'origen immutable sota la seva política, cridar el client PAY **fora de la transacció WEB**, marcar `ACKNOWLEDGED` només si PAY confirma la mateixa operació i conservar l'error incert per a revisió. Després d'un timeout, comparar la idempotència SIF; **mai** donar per perduda una resposta i crear nova operació/segon dret. Cal prova amb dos consumidors, deadlock i resposta perduda abans d'activació.
- PR #973/#978/#1052/#1000 continuen editant `web/ajax/enviarInscripcio.php`. Cal forward-port **selectiu** dels dos helpers i del petit delta de writer, una sola vegada, conservant preu/horari/descomptes/USOC i el mutex UC-107. No posar-se al seu davant per força. #915 secretaria; #965/#1044 justificant; #1046 concessió i #970/#1061 consulta no es modifiquen.
- El contracte d'esquema de `web_sif_integration_outbox` existeix **al bootstrap greenfield**, no prova que WEB-DEV/PRE/PROD real l'hagi creat. Diagnòstic només SELECT a `web/database/diagnostics/2026_10_17_uc111_stage_outbox_readonly.sql`. No s'ha fet cap DDL ni consulta contra dades reals. El que s'hagi de migrar a producció requereix inventari, aprovació i proves separades.

## Proves i estats

`web/tests/uc111_jasom_stage_outbox_fake_mysqli.php` executat amb PHP 8.4.24 `-n`: **72 PASS / 0 FAIL** (helper de producció exacte amb `mysqli` sintètic), inclou InnoDB/MyISAM, índexs únics vs prefix/composició, preparació i escriptura, errors, replay i ACK. `php -n -l` dels dos PHP nous: PASS. El contracte de wiring s'ha de contrastar contra el writer de la PR publicat; no s'atribueix a aquesta suite el rollback real. **NO EXECUTAT:** MySQL 8, dues connexions, transacció efectiva/commit incert, HMAC/HTTP, preflights físics, DEV/PRE/PROD, altres writers, SMTP, E2E ni CI amb passos acreditats.

**NO-GO:** falta l'esquema físic, un consumidor segur amb fonts fiscal/identitat, integració de branques i proves d'entorn. Documentat no implica activat ni desplegat.

## Increment posterior — estats exclusius del futur consumidor

S'afegeix `web/inc/Uc111JasomStageOutboxDelivery.php` com a **transició executable**, no com un cron/transport activat. `claim()` fa un únic `UPDATE` CAS (`PENDING → PROCESSING`) amb `CLAIM_TOKEN` v4, `ATTEMPTS < 5`, `NEXT_ATTEMPT_AT` vençuda i `ACK_RESOURCE_UUID IS NULL`: només una reclamació obté **exactament una fila afectada**. Un competidor perd; el procés no fa cap segon POST ni recrea una inscripció.

`acknowledge()` accepta només el resultat positiu amb `status=PENDING_VALIDATION`, `idempotency_reused` booleà i UUID v4 d'operació i validació SIF. El CAS de confirmació exigeix el mateix `CLAIM_TOKEN` i `PROCESSING` i persisteix només `ACK_RESOURCE_UUID` d'operació com a vincle de la cua, sense inventar cap dret, factura, correu o token. `requireReview()` resol resultats de xarxa **incerts**, resposta desconeguda, font modificada o context no acreditat com a `REVIEW_REQUIRED` amb codi de revisió en llista tancada, mai auto-retry. Un `PROCESSING` abandonat per caiguda tampoc no es reinicia automàticament: exigeix reconciliació PAY per clau d'idempotència.

**Proves locals addicionals, PHP 8.4.24 amb `-n`:** `web/tests/uc111_jasom_stage_outbox_delivery_fake_mysqli.php`, helper de producció exacte, **74 comprovacions PASS** de claims CAS, curses, límit, validació de retorn PAY, ACK i review; inclou els **72 PASS previs del productor**, per un total conjunt de **146 comprovacions offline PASS / 0 FAIL**. Lints dels dos nous PHP PASS. Cap MySQL, HMAC, HTTPS, hostname, SIF real, dues connexions, cron, E2E, flags o entorn executats. El test del writer íntegre continua sense executar-se en un checkout PHP complet.

**Falta integrar** el consumidor que revalida identitat canònica i fiscalitat del servidor i lliga `#1018` al claim/ACK. Sense aquest proveïdor **no es pot autoritzar** `--execute`, ni configurar scheduler. No confondre aquesta màquina d'estats amb staging realment consumit.
