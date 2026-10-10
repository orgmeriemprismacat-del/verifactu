# UC-108 — Frontera de sessió MySQL estricta i prova de dos clients

**Data:** 10/10/2026 · **Branca:** `fix/uc-108-strict-read-session-2026-10-10`  
**Estat:** implementat a `web/` i provat amb doble de connexió; MySQL real i endpoint pendents. **NO-GO funcional.**

## 1. Incidència resolta al component candidat, no al legacy

La classe `codi-drive/web-actual/ConnexioBBDD_PreparedStatment.php` (SHA `bd0b05e6bfabd748a024fb8ecc2b69720e6327d0`) conté `releaseNamedLock` que executa `SELECT RELEASE_LOCK(?)` però **no comprova el valor retornat** i acaba sense retornar estat a l'orquestrador. `rollbackTransaction` també ignora el booleà retornat de la sessió nativa. Això impedeix que `Uc108AtomicEnrollment` (PR #411) detecti aquests errors si utilitza directament la classe històrica.

S'ha creat **`web/Uc108StrictReadSession.php`** per encapsular la *mateixa instància* `mysqli` de la connexió legacy via `fromLegacy($legacy)`. No crea una segona sessió dins de la transacció; el caller continua responsable del connect/disconnect. No altera `original/`, `codi-drive/`, `sif/`, cap handler o esquema SQL.

## 2. Comportament desenvolupat

| Mètode | Contracte |
|---|---|
| `prepare(sql)` | Accepta exclusivament les quatre sentències `SELECT` literalment utilitzades per `Uc108LegacyRegistrationReadModel` (amigable, reptes i dues formes de documents). Bloqueja `INSERT`, `UPDATE`, `DELETE`, `SELECT ... INTO OUTFILE` i SELECT no coneguts. Aquesta allowlist **no substitueix permisos MySQL de només lectura**. |
| `reserveNamedLock(key,timeout)` | Exigeix una clau `UC108:` + 58 dígits hex i timeout 0–30. Executa `SELECT GET_LOCK(?, ?)` parametrat i exigeix resultat `1`. Rebutja reservar la mateixa clau dues vegades en el mateix adaptador. |
| `releaseNamedLock(key)` | Només allibera claus adquirides pel mateix adaptador. Executa `SELECT RELEASE_LOCK(?)` sobre el mateix `mysqli`, exigeix resultat `1`, i tracta `0`, `NULL` o consulta fallida com a errors. |
| `beginTransaction/commitTransaction/rollbackTransaction` | Invoca directament `mysqli::begin_transaction/commit/rollback` i exigeix `true`, per no ocultar `false` de l'embolcall històric. |
| `fromLegacy($legacy)` | Refusa una connexió no `mysqli` o no connectada. No s'invoca encara des de cap endpoint. |

**Important:** la garantia d'absència d'escriptures requereix també un usuari MySQL amb permisos mínims i el control dels SQL executats. La sessió de lectura és un adaptador candidat per a `Uc108EnrollmentReadCoordinator::inspect()`, no una implementació de l'INSERT futur.

## 3. Evidències executades sobre bytes idèntics a GitHub

| Element | SHA blob Git | Evidència |
|---|---|---|
| `web/Uc108StrictReadSession.php` | `19f9630840294f4207a86eee29c657c93c060e7e` | PHP 8.4 `php -l` OK |
| `web/tests/uc108_strict_read_session_test.php` | `fc85ed08eda16f3403fee9551c62f9d3fad3a23c` | `php -l` OK; **48/48** comprovacions fake MySQL |
| `web/tools/uc108_mysql_two_session_lock_probe.php` | `1b60a6fffd3e01ce1cf3f803eb10be84252775da` | `php -l` OK; gate sense autorització i gate sense ext `mysqli` retornen codi 2 |

La suite inclou a més comprovacions d'allowlist per evitar `SELECT INTO OUTFILE` i consultes SELECT no previstes. També cobreix `GET_LOCK` i `RELEASE_LOCK` amb valors `1`, `0`, `NULL`, errors de prepare/bind/execute/bind_result/fetch, tancament de statement, identitat/clau invàlida, ús repetit, comprovació de retorn `false` en begin/commit/rollback i bloqueig de DML per API. El runner `web/tests/run_uc108_backend_boundary_checks.sh` incorpora aquests 43 tests i els lints.

**No s'ha connectat a MySQL real, ni s'ha executat el probe de dos clients.** En l'entorn de proves local PHP 8.4 falta l'extensió `mysqli`. No atribuir un PASS d'integració DB.

## 4. Prova opcional i reproduïble en un MySQL controlat

L'script `web/tools/uc108_mysql_two_session_lock_probe.php` és exclusivament CLI. Obre dues connexions **independents**, reserva un `GET_LOCK` amb una clau sintètica, comprova que la segona connexió el rebutja amb timeout 0, allibera el bloqueig i comprova que la segona ja el pot adquirir i alliberar.

Amb usuari/credencials d'un **MySQL controlat no productiu** i permisos mínims, injectats per un gestor de secrets:

```bash
# Configuració privada, mai al repositori ni als logs
# UC108_LOCK_HOST, UC108_LOCK_DB, UC108_LOCK_USER, UC108_LOCK_PASS
# UC108_LOCK_PORT (opcional, per defecte 3306)
UC108_LOCK_PROBE_ACK=CONTROLLED_MYSQL php web/tools/uc108_mysql_two_session_lock_probe.php
```

La prova no executa SELECT sobre dades de clients, INSERT, UPDATE, DELETE ni DDL. En cas d'error tanca les connexions en `finally` perquè MySQL alliberi els named locks que puguin quedar oberts. No publicar credencials, informació identificativa ni sortida no revisada.

## 5. UML DESENVOLUPAT vs FINAL

```mermaid
classDiagram
 class ConnexioBBDDSTMT {
  +connexio : mysqli
  +connectarBD()
 }
 class Uc108StrictReadSession {
  +fromLegacy(legacy)$
  +prepare(sql)
  +reserveNamedLock(key,timeout)
  +releaseNamedLock(key)
  +beginTransaction()
  +commitTransaction()
  +rollbackTransaction()
 }
 class Uc108AtomicEnrollment {
  +run(db,curs,tipus,document,callback)
 }
 class Uc108EnrollmentReadCoordinator {
  +inspect(db,command)
 }
 ConnexioBBDDSTMT --> Uc108StrictReadSession : mateixa mysqli, ús FUTUR
 Uc108EnrollmentReadCoordinator ..> Uc108StrictReadSession : consum previst, NO connectat
 Uc108EnrollmentReadCoordinator ..> Uc108AtomicEnrollment : coordinació ja desenvolupada
```

```mermaid
sequenceDiagram
 participant C as Caller futur
 participant S as Uc108StrictReadSession
 participant A as MySQL mateixa sessió
 participant B as Segona sessió controlada
 C->>S: reserveNamedLock(k,0)
 S->>A: SELECT GET_LOCK(k,0)
 A-->>S: 1
 B->>A: GET_LOCK(k,0)
 A-->>B: 0
 C->>S: releaseNamedLock(k)
 S->>A: SELECT RELEASE_LOCK(k)
 A-->>S: 1
 B->>A: GET_LOCK(k,0)
 A-->>B: 1
 Note over C,B: Seqüència de prova opcional preparada, NO EXECUTADA en MySQL real
```

## 6. Gates crítics pendents

1. Executar la prova opcional amb dues sessions MySQL reals i recollir els logs de prova sense dades personals.
2. Comprovar DDL de `inscripcions_reptes`, índex normalitzat, estats `INSC_CURS` i altres writers que no respecten named locks. L'adaptador **no demostra unicitat global**.
3. Provar `fromLegacy()` i `Uc108EnrollmentReadCoordinator` junts en un MySQL controlat; confirmar timeout real, excepcions MySQL, vida de connexió i estat de release després de fallada.
4. Fer el futur SQL INSERT/outbox amb idempotència i gestió del `COMMIT_OUTCOME_UNKNOWN` sense reintents cecs; l'actual adaptador és deliberadament de només lectura.
5. Corregir handler POST, token de confirmació, mailing/baixes UC-125 i procés Moodle/secretaria. **No desplegar la UC-108.**
