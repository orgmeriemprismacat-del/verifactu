# UC-003 / UC-052 · Incidència de rellotge de la cua Redsys (09/11/2026)

**Estat:** defecte de codi acreditat per inspecció; correcció preparada en branca. Sense desplegament ni liquidació de PAY-DEV. Validació d'entorn pendent: #1135 i #1085. No es modifica cap decisió fiscal ni s'autoritza el replay manual de terminals INCIDENT (#1139).

## Evidència PAY-DEV / sif_dev
- DS_ORDER 373172386332, IDPAG 2000021, CURS, 80,00 EUR; Redsys sandbox VALIDATED / SIGNATURE_VALID=1 / RESPONSE_CODE=0000 / HMAC_SHA512_V2.
- redsys_callback_queue: QUEUED, ATTEMPTS=0, AVAILABLE_AT=2026-11-09 19:50:17; UUID_PAYMENT i UUID_FACTURA absents.
- payment_transaction per DS_ORDER: cap fila en la consulta aportada. Cal contrastar també factura, fact_rels i course_payment_fiscal_link abans de reprendre.
- A les 20:04:15 de MySQL: NOW()=20:04:15 i UTC_TIMESTAMP()=19:04:15. El job és vençut per MySQL però no per l'hora UTC. La zona efectiva de PHP CLI i el cron del hosting no s'han verificat.
- redsys_payment_intent.STATUS=PENDING després de VALIDATED no és per si sol un error: és compatible amb el lector de curs. EXPIRES_AT és UTC però CREATED_AT prové del rellotge MySQL; comparar-ne les cadenes directament és incorrecte.

## Diagnòstic i límits
La taula redsys_callback_queue crea AVAILABLE_AT amb MySQL CURRENT_TIMESTAMP. Abans del fix, process-redsys-callback-queue.php passava al worker new DateTimeImmutable(), dependent de la zona horària PHP. RedsysCallbackQueueRepository comparava aquest valor amb AVAILABLE_AT en claimNext/claimByDsOrder, i l'utilitzava també per LOCKED_AT, PROCESSED_AT, RETRY i recuperació de claims. Inspectors i health feien la mateixa comparació incoherent.

Amb MySQL UTC+1 i PHP UTC, el claim pot endarrerir-se una hora. Però ATTEMPTS=0 també pot indicar cron no configurat, fallada de bootstrap/connexions SIF i WEB abans del claim, o backlog; el desfasament no demostra per si sol que el cron s'hagi executat.

## Correcció de codi
1. RedsysCallbackQueueClock::now($db) llegeix SELECT NOW() de la mateixa connexió MySQL que guarda les dates de la cua, valida el format i falla tancat.
2. process-redsys-callback-queue.php refresca aquesta hora cada iteració i la passa al worker existent. Preserva reaper, retry, fencing per DS_ORDER, idempotència, resultat i registres fiscals.
3. Els CLI inspect-redsys-callback-queue.php i verify-redsys-callback-queue-health.php utilitzen el mateix rellotge.
4. Manifest PAY inclou el nou servei; prova offline exercita el cas UTC/PHP vs MySQL, elegibilitat, intervals, data invàlida i dependències.

**No és una migració global UTC.** El DateTimeImmutable del helper representa una cadena local MySQL sense zona horària, amb un fus fix per efectuar aritmètica; no és un instant UTC vàlid per AEAT, Redsys o factura. No aplicar SET time_zone='+00:00' a cegues ni editar files històriques. Una migració global posterior exigiria conversió controlada de DATETIME i validació DST.

## Per què existeix una cua asíncrona

El registre canònic del 19/06/2026 estableix un receptor HTTP curt que valida la signatura, fa commit de la notificació i crea el job. La resposta a Redsys NO pot dependre de facturació ni de consultes legacy. UC-003/00 i UC-003/23 prohibeixen mutació fiscal des del callback HTTP. La separació permet deduplicació, recuperació de caigudes, leases i reintents sense un segon CHARGE ni factura.

La proposta provisional de liquidar directament dins callback.php s'ha RETIRAT de la branca: contradeia la decisió i, sense un consumidor posterior, un timeout després de la notificació tornaria a deixar el cobrament pendent. No substituir un problema operatiu per un canvi que deteriora la recuperació. Cal una font independent i durable de processament.

## Operació permanent de la cua sense Bash

La captura del panell de Comvive permet seleccionar un fitxer PHP, però no mostra arguments. L'adaptador privat `sif/scripts/comvive-redsys-queue-cron.php` permet programar **un únic cron cada minut** per a tota la cua (no un procés per cada pagament). És DEV-only i només accepta PHP CLI: si el panell fa servir un SAPI diferent, falla tancat.

- Mode per defecte: `PREFLIGHT` (lectura, sense crear factura ni cobrar).
- Mode operatiu, després de preflight/GO: `SIF_REDSYS_CRON_DEV_MODE="RUN"` i `SIF_REDSYS_CRON_DEV_ENABLED="1"` a `htdocs/private/config/runtime-secrets.ini`.
- `RUN` activa el processador canònic, amb un màxim de 10 jobs per lot: `QUEUED`, `RETRY` vençut i recuperació de `PROCESSING` obsolet quan no hi ha lock viu. `PROCESSED` no es repeteix; `INCIDENT` segueix pendent de revisió autoritzada.
- No cal un segon cron de reintents. Per a anomalies de custòdia signada que no generen job, cal conciliació/alerta independent, **mai** una factura automàtica basada en evidència ambigua.
- **Advertiment de seguretat operativa:** activar `RUN` processarà també els jobs pendents **anteriors**, incloent-hi la prova `DS_ORDER=373172386332`. La responsable ha indicat no completar-la de moment. No activar fins decidir explícitament el tractament d'aquesta fila, sense eliminar-la o canviar-la per SQL.

## Runbook de comprovació no destructiva

1. Fixar SHA desplegat a PAY-DEV, configuració i manifest; Git main no acredita FTP.
2. Després de desplegar la PR, en el panell Comvive seleccionar `Ejecutar un archivo PHP` → `htdocs/scripts/comvive-redsys-queue-cron.php` amb la lupa. L'arrel del domini és `/furanet/sites/pay-dev.prisma.cat/web/`; l'adaptador i el worker són **fora de public/**.
3. Comprovar en mode `PREFLIGHT` que Comvive realment executa PHP CLI i que SIF/WEB i migracions són accessibles. No obrir cap URL pública ni invocar scripts econòmics per GET.
4. Abans d'activar `RUN`, conciliar les notificacions i jobs pendents, especialment `373172386332`, amb payment_transaction, payment_allocation, factura, fact_rels i course_payment_fiscal_link. No modificar dates, estats ni generar altra intenció per SQL.
5. Amb preflight correcte i decisió operativa sobre els jobs antics, habilitar `RUN`, cada minut. Verificar que la cua progressa a `PROCESSED`, els UUID existeixen i les assignacions coincideixen; revisar `RETRY` i `INCIDENT` i la salut del cron. PDF/AEAT/SMTP són processos separats.

## Resultat privat i observabilitat del preflight (09/11/2026)

El cron privat de Comvive en mode `PREFLIGHT` conserva un JSON de només lectura a `/furanet/sites/pay-dev.prisma.cat/web/htdocs/private/logs/redsys-preflight-last.json`, consultable per FTP. El fitxer s'ha de crear automàticament quan s'executi el primer preflight i es reemplaça a cada execució, sense exposar contrasenyes ni dades bancàries. `ok=true` significa que s'han superat les comprovacions codificades del preflight (no una liquidació), `ok=false` inclou `failed` i `errors` sanejats. La marca `checked_at_utc` permet detectar un cron inactiu o una versió antiga del fitxer. Si no apareix, investigar l'arrencada de Comvive, la configuració i els permisos, sense habilitar RUN.

## Diagnòstic del bloqueig WORKER_SETUP (09/11/2026)

El fitxer real `redsys-worker-last.json` aportat per la responsable indica `mode=RUN`, `status=FAILED`, `stage=WORKER_SETUP`, inici i final `2026-11-09T22:48:01Z`. Les connexions SIF i WEB s'havien completat, però el procés falla construint serveis, abans del primer claim. Això és coherent amb `redsys_callback_queue` en `QUEUED / ATTEMPTS=0`; el JSON no indica encara quina classe o constructor falla.

La correcció de diagnòstic identifica subfases de configuració del worker (`WORKER_SETUP_INVOICE`, `WORKER_SETUP_HANDLERS`, `WORKER_SETUP_UC047_WRITER`, `WORKER_SETUP_PROCESSOR`, `WORKER_SETUP_RUNNER`) i, si estan disponibles, `setup_error_kind`, `setup_source_file` (nom del PHP sense ruta) i `setup_source_line`. Són dades limitades: no es publiquen missatges d'excepció, SQL, traces, secrets, ni identificadors de cobrament. Només es diagnostica; no s'altera cap registre econòmic ni el callback. Un cop desplegat el codi actualitzat, el proper `RUN` fallit identificarà el punt d'inicialització.

**No fer cap segon pagament Redsys** per corregir aquesta fallada. Una vegada reparat el problema, el treball signat anterior continuarà elegible perquè el cron ordinari el processi; contrastar el cobrament i la factura abans de qualsevol altra prova.
## Diagnòstic de compatibilitat PHP i paritat d'arxiu (10/11/2026)

El registre de `redsys-worker-last.json` situava la fallada de `WORKER_SETUP_HANDLERS` a `RedsysGroupInvoiceService.php:502`, amb categoria genèrica `PHP_ERROR`. La captura del fitxer desplegat mostra `catch (\\InvalidArgumentException)` al mateix punt que el blob canònic de GitHub, però això no certifica la sintaxi de tot el fitxer ni la versió PHP CLI. El fragment és vàlid en PHP 8.4. No alterar l'algorisme econòmic GRUP.

A partir d'aquesta revisió, el worker preserva al seu JSON privat el subtipus `PARSE_ERROR` o `COMPILE_ERROR`, la versió numèrica de l'intèrpret, i el hash de tipus Git blob del fitxer real que ha originat l'excepció. El recorder només desa un hash SHA-1 de 40 hex, una versió numèrica i camps de tipus/fitxer/línia verificats. El hash esperat de `sif/src/Service/RedsysGroupInvoiceService.php` al tall analitzat de `main` és `28a03a3f33d00aaa3f76fd5466da0c57c50ed558`. Si el servidor informa un hash diferent, és una diferència de bytes/deploy; si és idèntic i el tipus és `PARSE_ERROR`, revisar la versió PHP CLI i el missatge exacte en un canal segur, sense reemetre factures.

## Refactor d'aïllament per origen en el worker (10/11/2026)

**Evidència que motiva el canvi:** el pagament sandbox del CURS `DS_ORDER=373172386332` tenia una notificació signada i una feina `QUEUED/0`. El cron Comvive estava a `RUN` però fallava a `WORKER_SETUP_HANDLERS`, abans del primer `claim`, per un error de càrrega de la classe GRUP `RedsysGroupInvoiceService.php:502`. Això no indica que el curs s'hagi tractat com a grup; el codi carregava tots els handlers anticipadament, independentment del `SOURCE_TYPE` de la feina.

**Decisió expressa:** [DEC-UC003-LAZY-REDSYS-DISPATCH-2026-11-10-01](../../../00-control/01-governanca/DEC-UC003-LAZY-REDSYS-DISPATCH-2026-11-10-01.md). Es registren factories de CURS/PACK/GRUP/REGAL/USOC_ALUMNE i la modalitat opcional WITHDRAWN_COURSE_DEBT, sense instanciar-ne les classes. Després que el worker canònic hagi reclamat, verificat lease/auditoria i custòdia signada, el delegat `RedsysDeferredCallbackDispatcher` crea només el tipus del job i n'invoca el `RedsysCallbackDispatcher` existent, que manté intacta la validació del snapshot immutable i la crida fiscal. La falla d'un handler seleccionat entra als `RETRY/INCIDENT` normals; no hi ha fallback de GRUP a CURS ni cap classe GRUP carregada durant una feina CURS.

**Proves d'aïllament:** model PHP 8.4 de la classe nova amb original dispatcher i PDO simulat: 18 PASS/0 FAIL, amb GRUP sintètic no carregable, normalització de curs, cache, validació de snapshots i origen desconegut, opt-in de baixa, PACK/REGAL/USOC. El test versionat és `sif/tests/run-uc003-deferred-handler-dispatch-no-db.php`. MySQL8, Redsys real, cursos sandbox, PDF/QR/SMTP, desplegament a Comvive i efectes econòmics: **no executats des d'aquesta sessió**. El fitxer GRUP problemàtic no s'ha modificat ni es considera reparat.

**Pas al servidor:** actualitzar `htdocs/scripts/process-redsys-callback-queue.php` i afegir `htdocs/src/Service/RedsysDeferredCallbackDispatcher.php` des de `main`, sense modificar el cron programat, flags ni la BD. Qualsevol job `QUEUED` anterior (especialment `373172386332`) es podrà reclamar després d'aquest canvi si el cron continua en RUN. No crear un segon cobrament: conciliar els UUID econòmics i les notificacions abans de noves proves.

## Observabilitat de RUN per FTP (09/11/2026)

Després de la integració UC-003 del recorder, quan el cron entra en `RUN` crea a `/furanet/sites/pay-dev.prisma.cat/web/htdocs/private/logs/redsys-worker-last.json` un marcador `STARTED` i, en acabar, `SUCCEEDED` o `FAILED`. Guarda només hora UTC d'inici/acabament, `mode=RUN`, recomptes agregats o `error_code`/`stage` segurs. Si el worker retorna error a la connexió WEB abans d'agafar cap treball, el fitxer identifica `WEB_DATABASE`; si retorna `ok=true` amb `claimed=0`, ha finalitzat el lot sense cap reclamació. Un fitxer `STARTED` antic pot indicar mort abrupta del procés. Si s'ha demanat RUN però el flag privat ENABLED no és `1`, queda `BLOCKED` amb `REDSYS_CRON_DISABLED`, sense tocar la cua. No s'hi inclouen identificadors de pagament, claus, secrets o excepcions.

La manca de `redsys-worker-last.json` després de desplegar aquesta millora indica que la tasca no ha arribat al recorder: comprovar PHP CLI, mode/flags efectius, selecció del fitxer a Comvive, versions desplegades i permisos de `private/logs`. `redsys-preflight-last.json` és normal que deixi d'actualitzar-se en mode RUN. Cap d'aquests diagnòstics és prova automàtica d'una factura correcta; cal comparar la cua, el CHARGE i la factura a SIF.


Inspecció estàtica de codi i SQL aportat: sí. Tests offline / PHP natiu: registrar resultat al PR. Cron PHP real, MySQL de Comvive, dades econòmiques DEV i E2E Redsys: no executats des d'aquest canal. Ni merge a main ni FTP ni canvis de BD queden implícits.
