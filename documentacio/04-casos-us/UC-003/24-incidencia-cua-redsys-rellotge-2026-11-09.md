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

## Runbook abans de liquidar l'ordre
1. Fixar SHA i paritat de fitxers al hosting DEV. Confirmar SIF_ENV=development, runtime privat, connexió SIF_DB i SIF_LEGACY_DB (WEB).
2. Des del panell gràfic de Comvive (sense SSH ni terminal), revisar si ja existeix un cron per al worker de PAY-DEV i evitar duplicar-lo. El panell de hosting ha de permetre executar un procés PHP en mode CLI amb arguments, no una URL HTTP ni PHP-CGI. Validar ruta absoluta de PHP CLI, ruta privada real del script (sif/scripts; mai public/), periodicitat i registres protegits; si el panell no admet arguments/CLI, deixar el cron inactiu i preparar un adaptador privat sota revisió, o sol·licitar a suport el tipus d'executor admès. Si el worker retorna REDSYS_CALLBACK_QUEUE_PROCESSING_FAILED, consultar el camp segur stage: BOOTSTRAP, SIF_CONFIGURATION, SIF_DATABASE, WEB_DATABASE, WORKER_SETUP o CLAIM_OR_PROCESS; no es publiquen errors de connexió ni secrets.
3. Executar només lectura: preflight-redsys-callback-queue.php; verify-redsys-callback-queue-health.php; inspect-redsys-callback-queue.php --ds-order=373172386332.
4. Conciliar custòdia signada, notificació, cua, payment_transaction, payment_allocation, factura, fact_rels i course_payment_fiscal_link. No generar segona intenció Redsys ni forçar STATUS.
5. Només amb comprovació favorable i autorització operativa DEV: configurar al panell una execució temporal **dirigida a l'ordre**, no activar encara la tasca periòdica global, acotada a l'ordre exacta:
   php /RUTA_PRIVADA_REAL/sif/scripts/process-redsys-callback-queue.php --worker-id=pay-dev-operator --limit=1 --ds-order=373172386332
   **Aquesta comanda pot emetre factura i registrar cobrament**, no és un preflight. La ruta és orientativa, no confirmada.
6. Validar el mateix DS_ORDER amb PROCESSED, UUID_PAYMENT, UUID_FACTURA, assignació, import de 80,00 EUR, projecció WEB i CONFIRMED. Comprovar PDF/AEAT/SMTP per separat. Si apareix RETRY o INCIDENT, no reencuar manualment.

## Estat de validació
Inspecció estàtica de codi i SQL aportat: sí. Tests offline / PHP natiu: registrar resultat al PR. Cron PHP real, MySQL de Comvive, dades econòmiques DEV i E2E Redsys: no executats des d'aquest canal. Ni merge a main ni FTP ni canvis de BD queden implícits.
