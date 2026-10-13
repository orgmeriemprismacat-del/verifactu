# UC-111 · A111-03 — Gate de lliurament SMTP abans del claim (candidat dependent, NO CUTOVER)

**Data:** 09/10/2026. **Branca:** `fix/uc-111-preclaim-journal-gate-2026-10-09`, filla de la DRAFT [PR #364](https://github.com/orgmeriemprismacat-del/verifactu/pull/364).  
**Estat:** CANDIDAT NO MERGED / tests MySQL 8 PENDENTS / cap HTTP, cron, SMTP real ni desplegament.

## Troballa P0 contrastada

En el `main` inicial, `sif/src/Service/NotificationOutboxDeliveryService.php`, blob `3f3ea85f74809c0f764808453a5114ec29391465`, `claim()` fa un `SELECT ... notification_outbox ... FOR UPDATE` i, si el missatge és `PENDING`, crea l'intent i canvia a `SENDING`. **No consultava el journal UC-111.** Per tant, un worker genèric podria fer `claim` d'un email JASOM abans de `OUTBOX_QUEUED`, malgrat que `confirmOutbox()` només acrediti la concordança després.

## Codi candidat i comportament DESENVOLUPAT

- `sif/src/Service/NoviceSecretaryOutboxDeliveryGate.php`: detecta claus `NOTIFY|UC111|DECISION|<UUID>|ALUMNE/SECRETARIA`, templates `NOVICE_DECISION_*` **i correlacions `NOVICE|DECISION|*`** per impedir que un canvi parcial del productor esquivi el gate. Exigeix clau exacta, journal `OUTBOX_QUEUED`, decisió/operació, UUID d'avís d'aquest destinatari, hash congelat, plantilla/versió, correlació, payload JASOM exacte **i relectura bloquejada del SIF** (estat comercial, `discount_validation` i `SUBJECT_PARTY_KEY` coherent), sense PII o codis addicionals. Si falta la migració, **503** i cap intent d'SMTP; si l'estat no concorda, **409**.
- `sif/src/Service/NotificationOutboxDeliveryService.php`: lectura prèvia d'outbox sense lock, bloqueig de fila del journal via `FOR UPDATE` i **després** bloqueig d'outbox. Si la fila canvia entre les dues lectures, **409**. Els avisos NO UC-111 conserven la seva semàntica, amb una consulta SQL prèvia més per reclamació.
- `sif/database/migrations/2026_10_09_000038_add_novice_secretary_decision_journal.sql` **es preserva intacta** respecte a #364 (blob Git `10b5186f42efa0a64cbf42926c06d454a6842ccf`). Els digest nous es creen a `sif/database/migrations/2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql`, **migració additiva posterior**. El `MigrationRunner` verifica el SHA-256 de les migracions ja aplicades; modificar la 000038 invalidaria el ledger.
- `sif/src/Repository/NoviceSecretaryDecisionJournalRepository.php`: `confirmOutbox()` grava aquests dos digest SHA-256 després de contrastar-los amb BD WEB i configuració interna de secretaria. El gate posterior els comprova abans de `claim`.
- `sif/tests/Integration/NovicePromotionSecretaryOutboxDeliveryGateTest.php`: tretze casos MySQL preparats: absència de journal, estat `REQUESTED`, journal confirmat amb primer claim/replay, manipulació de digest/payload després del checkpoint, transició a `REVIEW_REQUIRED`, i notificació genèrica no afectada. **No s'han executat sobre MySQL real.**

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

### Revisió 10/10/2026 — historial de migracions i segona comprovació SIF

- Es recupera exactament la versió de la migració `000038` de la PR #364 i s'hi afegeix `000039` amb `ALTER TABLE` per als dos hashos. **Cap dada real ni migració aplicada ha estat modificada**.
- `NoviceSecretaryOutboxDeliveryGate::applies()` considera també `CORRELATION_ID` de decisió JASOM. Un avís on canvien accidentalment `IDEMPOTENCY_KEY` i `TEMPLATE_CODE` però resta la correlació no s'envia com a genèric.
- El gate revalida `commercial_operation`, `discount_validation` i `commercial_operation_party` **després de bloquejar el journal i abans de bloquejar l'outbox**. Una denegació canviada, `PARTY_KEY` divergent o una operació cancel·lada bloquegen la reclamació d'SMTP.
- S'hi afegeixen regressions sobre correlació disfressada, deriva SIF/participant després de `OUTBOX_QUEUED` i contracte d'historial de migracions. Ara són **13 casos d'integració MySQL i 3 classes de prova** (2 unitàries i 1 conjunt de 8 integracions), però **cap dels nous tests s'ha executat amb un MySQL 8 real**.
- Encara queda risc de deriva a la BD WEB durant el claim: aquest gate usa SIF i els digests congelats, no és una transacció distribuïda. El reconciliador i un cutover del legacy sense SMTP continuen com a **P0 NO-GO**.

**Prova de concurrència incorporada (10/10, NO EXECUTADA):** `testAConcurrentJournalLockPreventsClaimUntilReleased()` usa dues connexions `PDO` reals i només una BD local `sif_test*`. La primera reté `SELECT ... FOR UPDATE` del journal; la segona té `innodb_lock_wait_timeout=1` i ha de rebre `SifException` 503 sense crear cap `notification_delivery_attempt` ni moure `PENDING`. Després del `ROLLBACK` de la primera, la segona ha de poder reclamar una única vegada. És **prova escrita, no resultat acreditat**.

**Precaució en desplegaments parcials:** si una futura instal·lació aplica primer la migració 000038 i avança algun journal a `OUTBOX_QUEUED` abans que s'apliqui la 000039 amb els digest, aquests valors poden ser `NULL`. El gate refusarà correctament el claim. Un eventual reprocessament ha de revalidar l'alumne, la secretaria, el payload i la decisió abans de registrar cap digest, i requereix un procediment explícit i auditat; **no fer backfill automàtic**.

### Auditoria 10/10 · correspondència d'email i payload sense camps ocults

**Font legacy revalidada:** `codi-drive/intranet-actual/Intranet.php::sendMsgValidatCurosProfessorNovell()` utilitza `ConnexioWeb` i la consulta `buscarInfoInscripcions`; en les consultes de la BD WEB es fa servir `inscripcions.CORREU`. La lectura `SELECT i.CORREU` del journal correspon a aquest camp del codi, però el **valor, la connexió real i l'unicitat a producció no s'han validat amb MySQL**. `original/` i `codi-drive/` no es modifiquen.

**Defecte de contracte detectat:** abans d'aquest canvi, `NoviceSecretaryDecisionJournalRepository::confirmOutbox()` comprovava camps coneguts però tolerava camps addicionals de `PAYLOAD_JSON`; podia marcar `OUTBOX_QUEUED` malgrat que `NoviceSecretaryOutboxDeliveryGate` posteriorment rebutgés el mateix JSON com a no canònic.

**Correcció només a la PR #390:** `confirmOutbox()` construeix les sis claus exactes segons `NovicePromotionSecretaryNotificationPlan::build()`, ordena els objectes associatius i compara el JSON descodificat de manera estricta. Un `alternate_recipient` o qualsevol camp extra impedeix el checkpoint, sense cap intent d'SMTP. Regressió MySQL `testExtraOrMaliciousOutboxPayloadCannotAdvanceJournal()` incorporada a `NovicePromotionSecretaryJournalRepositoryTest.php` (**9 casos en aquesta classe, no executats**).

**Gate de transport pendent:** la comprovació de hashes al `claim` no resol l'adreça SMTP final en clar. El futur adaptador d'enviament ha de demostrar que l'email real que donarà al proveïdor coincideix amb el `RECIPIENT_HASH` congelat, i que es revisa l'estat del journal. Fins que aquest adaptador existeixi i tingui proves d'enviament simulat, és **NO-GO** afirmar que s'ha eliminat el risc d'enviament a un destinatari canviat o equivocat.

### Contracte de l'adreça SMTP efectiva (desenvolupat, **NO CONNECTAT**)

La PR #390 incorpora el nou `sif/src/Service/NoviceSecretarySmtpRecipientGuard.php`. És un validador **read-only**, no un worker. `authorize(PDO $sifDb, string $uuidNotification, string $uuidDeliveryAttempt, string $resolvedEmail): string`:

- Exigeix un UUID de notificació i d'intent vàlids, i una adreça resolta **internament** amb format correcte.
- Localitza exactament una notificació `SENDING`, un intent `SENDING` concordant i el journal `OUTBOX_QUEUED`, amb UUID d'avís, rol i plantilla `v1` correctes.
- Verifica que `hash('sha256', strtolower(trim($resolvedEmail)))` coincideixi amb **els dos hashos persistits**, tant `notification_outbox.RECIPIENT_HASH` com el camp congelat ALUMNE/SECRETARIA al journal.
- Torna a comprovar `commercial_operation`, `discount_validation` i `commercial_operation_party`; un estat cancel·lat, una decisió inversa, un subjecte o titular canònic canviat són conflictes.
- **Retorna l'adreça normalitzada que el transport SMTP haurà de fer servir**. No resol de forma autònoma l'adreça ni fa SMTP, no escriu cap fila ni intenta repetir enviaments.

Les regressions de `NovicePromotionSecretaryOutboxDeliveryGateTest.php` inclouen comprovació de l'adreça correcta, canvi d'adreça, intent inexistent, expedient passat a revisió, intent acabat com a fallit i canvi de decisió/titular després del primer `claim`. **Són proves escrites, NO executades amb MySQL8.**

**P0 restant:** no existeix encara un adaptador de correu de secretaria revisat que invoqui obligatòriament aquest mètode **just abans** de l'API SMTP i lliuri al proveïdor exactament el valor retornat. El sistema té una comprovació candidata, però no s'ha demostrat que tot enviament de producció la utilitzi. Entre la lectura i l'enviament extern també pot haver-hi una cursa de revocació; sense transacció distribuïda ni confirmació de transport inequívoca, la recuperació ha de continuar essent conservadora i auditable.

### Contrastos de l'esquema i enduriment del claim, 10/10/2026

S'ha localitzat la definició SQL real de `notification_outbox` i `notification_delivery_attempt` a la migració de `main` `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql`. **Confirmat per lectura de fitxer:** `UUID_NOTIFICATION`, `IDEMPOTENCY_KEY`, `TEMPLATE_CODE`, `TEMPLATE_VERSION`, `RECIPIENT_TYPE`, `RECIPIENT_HASH`, `PAYLOAD_JSON`, `CORRELATION_ID`, `STATUS`, `UUID_DELIVERY_ATTEMPT`, `ATTEMPT_NO` i `CHANNEL` existeixen com a columnes. **No equival a execució contra MySQL.**

Dues escletxes s'han corregit a la branca #390:

1. **Deriva del JSON després de reservar el missatge:** `NoviceSecretarySmtpRecipientGuard::authorize()` ara consulta `notification_outbox.PAYLOAD_JSON` i el compara estrictament amb els sis camps canònics. Una modificació de la decisió o un camp addicional abans de l'enviament retorna `409`, sense executar SMTP. Prova MySQL escrita `testSmtpRecipientGuardDetectsPostClaimDecisionPayloadDrift()`.
2. **Eliminació simultània dels tres marcadors UC-111:** `NoviceSecretaryOutboxDeliveryGate::hasJournalBinding()` fa una consulta per UUID de notificació contra les dues columnes del journal (ALUMNE/SECRETARIA), inclús si la clau, plantilla i correlació ja semblen genèriques. `NotificationOutboxDeliveryService::claim()` denega qualsevol avís conegut pel journal que hagi perdut tots els marcadors, amb `409`. Si la taula journal encara no existeix, només es conserva el comportament genèric per error MySQL 1146/SQLSTATE 42S02; altres errors de consulta són `503`.
3. Per mantenir cost acotat, una **nova migració additiva** `2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql` crea índexs en `STUDENT_UUID_NOTIFICATION` i `SECRETARY_UUID_NOTIFICATION`. Ni la `000038` de #364 ni la `000039` de #390 es modifiquen retroactivament.
4. Regressions MySQL escrites per payload alterat després del claim i per avís del journal amb tres marcadors substituïts; la prova unitària de migracions també comprova que els índexs estan en un fitxer nou. **Cap d'aquestes proves no ha estat executada contra MySQL en aquesta sessió.**

**Risc residual:** abans que un registre estigui vinculat al journal, un missatge que perdi deliberadament *tots* els marcadors encara és indistingible d'un missatge genèric sense un atribut immutable addicional. Per tant, el cutover exigeix escriptura controlada del productor, autorització de workers i prova de concurrència del flux complet. No s'ha modificat `original/`, `codi-drive/` ni `main`.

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
