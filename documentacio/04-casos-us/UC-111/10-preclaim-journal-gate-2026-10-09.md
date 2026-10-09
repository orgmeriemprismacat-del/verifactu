# UC-111 · A111-03 — Gate de lliurament SMTP abans del claim (candidat dependent, NO CUTOVER)

**Data:** 09/10/2026. **Branca:** `fix/uc-111-preclaim-journal-gate-2026-10-09`, filla de la DRAFT [PR #364](https://github.com/orgmeriemprismacat-del/verifactu/pull/364).  
**Estat:** CANDIDAT NO MERGED / tests MySQL 8 PENDENTS / cap HTTP, cron, SMTP real ni desplegament.

## Troballa P0 contrastada

En el `main` inicial, `sif/src/Service/NotificationOutboxDeliveryService.php`, blob `3f3ea85f74809c0f764808453a5114ec29391465`, `claim()` fa un `SELECT ... notification_outbox ... FOR UPDATE` i, si el missatge és `PENDING`, crea l'intent i canvia a `SENDING`. **No consultava el journal UC-111.** Per tant, un worker genèric podria fer `claim` d'un email JASOM abans de `OUTBOX_QUEUED`, malgrat que `confirmOutbox()` només acrediti la concordança després.

## Codi candidat i comportament DESENVOLUPAT

- `sif/src/Service/NoviceSecretaryOutboxDeliveryGate.php`: intercepte exclusivament claus `NOTIFY|UC111|DECISION|<UUID>|ALUMNE/SECRETARIA` o templates `NOVICE_DECISION_*`. Exigeix clau exacta, journal `OUTBOX_QUEUED`, decisió/operació, UUID d'avís d'aquest destinatari, hash congelat, plantilla/versió, correlació i payload JASOM exacte, sense PII o codis addicionals. Si falta la migració, **503** i cap intent d'SMTP; si l'estat no concorda, **409**.
- `sif/src/Service/NotificationOutboxDeliveryService.php`: lectura prèvia d'outbox sense lock, bloqueig de fila del journal via `FOR UPDATE` i **després** bloqueig d'outbox. Si la fila canvia entre les dues lectures, **409**. Els avisos NO UC-111 conserven la seva semàntica, amb una consulta SQL prèvia més per reclamació.
- `sif/database/migrations/2026_10_09_000038_add_novice_secretary_decision_journal.sql` (només candidata #364, no aplicable sobre MAIN isoladament): afegeix `STUDENT_RECIPIENT_HASH` i `SECRETARY_RECIPIENT_HASH`. La migració pendent no havia estat aplicada, i es modifica **només a la branca DRAFT dependent**; mai editar una migració ja aplicada.
- `sif/src/Repository/NoviceSecretaryDecisionJournalRepository.php`: `confirmOutbox()` grava aquests dos digest SHA-256 després de contrastar-los amb BD WEB i configuració interna de secretaria. El gate posterior els comprova abans de `claim`.
- `sif/tests/Integration/NovicePromotionSecretaryOutboxDeliveryGateTest.php`: sis casos MySQL preparats: absència de journal, estat `REQUESTED`, journal confirmat amb primer claim/replay, manipulació de digest/payload després del checkpoint, transició a `REVIEW_REQUIRED`, i notificació genèrica no afectada. **No s'han executat sobre MySQL real.**

**Una comparació PHP d'objectes JSON no pot dependre de l'ordre de les claus:** el gate ordena les claus de les dades i de l'esquema esperat amb `ksort` abans del contrast estricte, atès que MySQL pot reordenar-les.

### Seqüència UML · ABANS (MAIN sense gate) / FINAL candidat

```plantuml
@startuml
title UC-111 A111-03 · claim SMTP condicionat al journal
actor "Worker intern" as W
participant "NotificationOutboxDeliveryService::claim" as D
participant "NoviceSecretaryOutboxDeliveryGate" as G
database "SIF: novice_secretary_decision_journal" as J
database "SIF: notification_outbox" as O
W -> D : claim(uuidNotification)
D -> O : SELECT preflight (sense FOR UPDATE)
alt no és UC-111
 D -> O : SELECT FOR UPDATE
 D --> W : contracte genèric existent
else clau/template UC-111
 D -> G : lockReady(preflight)
 G -> J : SELECT UUID_OPERATION FOR UPDATE
 alt journal manca/no coincideix/no està OUTBOX_QUEUED
  G --> D : 409 o 503 (fail closed)
  D --> W : no claim, no SMTP
 else estat i empremtes concordants
  G --> D : llest, lock journal mantingut
  D -> O : SELECT outbox FOR UPDATE
  alt preflight ha canviat
   D --> W : 409, rollback
  else PENDING encara vigent
   D -> O : INSERT delivery_attempt + UPDATE SENDING
   D --> W : should_send=true
  end
 end
end
@enduml
```

## Proves, riscos i gates pendents

| Escenari | Prova escrita | Execució acreditada |
| --- | --- | --- |
| Journal absent, sense claim | Sí | **NO (MySQL pendent)** |
| Journal REQUESTED, sense claim | Sí | **NO** |
| OUTBOX_QUEUED amb digests congelats, claim únic | Sí | **NO** |
| Canvi del RECIPIENT_HASH/PAYLOAD_JSON després del checkpoint | Sí | **NO** |
| REVIEW_REQUIRED impedeix nous claims | Sí | **NO** |
| Notificacions ordinàries conservades | Sí | **NO** |
| Concurrència claim vs confirmOutbox amb 2 connexions MySQL | **PENDENT** | **NO** |
| Crash, SMTP acceptat però resposta incerta, timeout | **PENDENT** | **NO** |
| Rols/CSRF i actor del handler | **PENDENT** | **NO** |
| Compatibilitat del runner CI | **PENDENT** | **NO** |

**Limitacions importants:** una fila de journal `OUTBOX_QUEUED` no demostra atomicitat entre SIF i legacy ni garanteix exactly-once d'SMTP. La verificació del gate és contra les dades SIF congelades; una revocació concurrent en una altra BD requereix un procés reconciliador. `complete()` d'un intent ja reclamat no anul·la un correu que el proveïdor hagués acceptat. L'ús de hash SHA-256 no és anonimització perfecta davant diccionaris d'emails.

**Condicions d'integració:** aquesta PR depèn de la #364 i del seu esquema additiu; no fusionar amb `main` de manera independent. No activar el worker UC-111 mentre journal, mapper privat de correus, plantilla, sender backend i gestió de resultats SMTP no superin proves conjuntes. PR #290, #327, #349 i issue P0 #311 continuen bloquejades. Cap còpia de `original/` ni `codi-drive/` modificada.
