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

## Runbook de comprovació no destructiva

1. Fixar SHA desplegat a PAY-DEV, configuració i manifest; Git main no acredita FTP.
2. Confirmar l'execució regular del consumidor privat scripts/process-redsys-callback-queue.php. El panell Comvive mostra Executar un archivo PHP però sense arguments; el script CLI actual NO es pot seleccionar directament. No publicar-lo per URL. L'adaptador Comvive provisional s'ha retirat d'aquesta PR.
3. Fer preflight de només lectura i verificar dependències MySQL SIF i WEB legacy, PHP CLI, logs protegits i rellotge. Sense processament fiable, NO-GO per a nous pagaments que s'esperin liquidar automàticament.
4. Abans de recuperar DS_ORDER 373172386332, conciliar redsys_signed_callback_evidence, redsys_notifications, redsys_callback_queue, payment_transaction, payment_allocation, factura, fact_rels i course_payment_fiscal_link. No canviar dates/estats SQL ni generar altra intenció.
5. Quan hi hagi executor verificat i autorització operativa DEV, fer represa idempotent d'aquest DS_ORDER i verificar PROCESSED, UUID_PAYMENT, UUID_FACTURA, import 80,00 EUR, assignació i estat CONFIRMED. PDF/AEAT/SMTP són processos separats.
## Estat de validació
Inspecció estàtica de codi i SQL aportat: sí. Tests offline / PHP natiu: registrar resultat al PR. Cron PHP real, MySQL de Comvive, dades econòmiques DEV i E2E Redsys: no executats des d'aquest canal. Ni merge a main ni FTP ni canvis de BD queden implícits.
