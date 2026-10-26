# UC077 / UC054 · Recuperació de locks amb el rellotge de MySQL

Implementació a la mateixa branca propietària #922; base `c0b0b9353e3ea1a88b2dc05b97514030f313ab56`, main contrastat `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`. Integradora de consum #1297, base `1e4fb98122bf6eb7a30c267d7eb4e96aa3d02a6b`. No es crea un processador competidor ni es fa merge.

## Canvi executable

`FiscalQueueProcessor::recoverStaleLocks` ja no deriva el límit del rellotge ni de la zona PHP. Dins de la transacció calcula una sola vegada `SELECT DATE_SUB(NOW(), INTERVAL ? SECOND)` en la mateixa sessió que escriu LOCKED_AT. Reutilitza el DATETIME retornat tant en SELECT/FOR UPDATE com en l'UPDATE del repositori. Una fallada del rellotge o un resultat absent/malformat falla abans d'accedir a la cua i provoca rollback.

El paràmetre opcional `$now` continua disponible per a proves deterministes: representa un **instant absolut**, es vincula com Unix timestamp i MySQL el converteix a la zona de sessió amb FROM_UNIXTIME abans de restar el llindar. Les fixtures de dates fixes dels tests d'integració especifiquen ara la zona corresponent (UTC o el +02:00 de Madrid el 04/10). No es canvia la configuració d'una BD operativa.

Es preserven el mínim de 60 segons, PROCESSING→REVIEW, l'intent STARTED→UNCERTAIN, fencing, journal atòmic amb actor SYSTEM, correlació i idempotència. No hi ha RETRY nou, SOAP, emissió, renumeració, cobrament ni cap operació sobre evidència remota.

## Proves i procedència

La regressió `sif/tests/run-uc054-recovery-clock-no-db.php` procedeix de #1327@`66c2e69be4d2f672b3d00c4ee0a9b93348569df3`; s'adapta perquè observi tant la consulta anterior com la nova. Per al mateix instant UTC/Honolulu exigeix SQL i binds idèntics. `sif/tests/run-uc077-recovery-clock-no-db.php` executa el processador i repositori reals amb PDO doble: 10 casos sobre clock SQL runtime, reutilització d'un únic límit, zones PHP, clock injectat, llindar mínim i errors amb rollback abans de cua.

**Executat amb PHP natiu en contenidor sense xarxa, arbre read-only:** les dues proves retornen exit 1 sobre el blob anterior del processador `4f0e52916def2356de34888830f3bfb5fc8c9263`; les mateixes proves retornen exit 0 amb la correcció (1 invariant + 10 casos PASS). Lint de processador, dos runners i dos tests d'integració: 5/5 PASS. [Evidència](../../05-proves-i-evidencies/UC-077/2026-10-26-recovery-before-after.json).

**Escrita, NO EXECUTADA:** `FiscalQueueProcessorTest::testStaleRecoveryUsesDatabaseClockAcrossPhpAndSessionTimezones`, sessions MySQL +00:00/+05:30 amb PHP Honolulu, lock de 3.600s i de 60s, recuperació esperada només de l'antic. No s'ha executat TestDatabase::fresh, SQL ni migracions. MySQL/concurrència/journal real i E2E romanen ajornats a #1309/#712; no s'apropia evidència d'una altra UC.

**SUPERADA PER aquest canvi en branca:** la dependència «codi de recuperació pendent de corregir el rellotge PHP» del dossier UC054/#1327, exclusivament després de portar aquests blobs a la candidata. El FAIL històric sobre main continua correcte al seu SHA. Main no queda corregit abans d'un merge expressament autoritzat. La proposta operativa PROP-UC054-QUEUE-HEAD-2026-10-18-01 segueix pendent; no es ratifica aquí.

Cap merge, DDL/migració, FTP, flag, desactivació de 503, SMTP, enviament AEAT o desplegament. Desenvolupament corregit **en branca**, verificació d'entorn i activació separades.

## Camí d'error: termini RETRY amb el mateix rellotge

La revisió del recorregut ha localitzat el mateix defecte a `failure`: NEXT_RETRY_AT es calculava amb PHP però `claimNext` compara amb NOW() de MySQL. **Corregit en aquesta mateixa branca propietària:** DATE_ADD(NOW(), INTERVAL ? SECOND) dins la transacció, deadline retornat per BD reutilitzat en UPDATE i resultat del servei; error/NULL del rellotge → rollback abans d'actualitzar la cua. DEAD_LETTER no consulta un termini que no necessita. Backoff equivalent però amb enters saturats fins al màxim configurat, sense exponent/float ni overflow per un ATTEMPTS elevat; cap augment del pressupost d'intents.

`run-uc077-retry-clock-no-db.php`: 11 casos offline amb el failure handler i repositori reals (Reflection només per accedir a la branca privada, PDO doble), zones PHP, intervals 60/120/cap i límit d'enter, deadlines invàlids i rollback. Nova `testRetryDeadlineUsesDatabaseSessionClock` escrita per a MySQL +05:30/PHP Honolulu, **NO EXECUTADA**, com la resta de proves d'entorn ajornades. [Evidència complementària](../../05-proves-i-evidencies/UC-077/2026-10-26-retry-clock-offline.json).

## Continuació: fallada SQL en la comprovació immutable

Corregit el pendent de taxonomia de §6 del README UC077: `PDOException` durant la lectura del registre immutable segueix `failure()` i el pressupost existent (3 intents totals per defecte), en lloc de declarar immediatament corrupció fiscal. Encara no ha començat cap intent remot: no hi ha SOAP ni duplicació. Els conflictes immutables demostrats conserven la quarantena original. Regressió específica d'implementació amb PDO doble: abans dos FAIL, després dos PASS (intents 1 i 2, rollback de lectura, RETRY i zero transport/incidència prematura). [Evidència](../../05-proves-i-evidencies/UC-077/2026-10-26-integrity-read-retry.json). No és una prova SQL ni d'entorn.
