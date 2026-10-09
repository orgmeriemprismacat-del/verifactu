# UC-108 — P-TAS-03, revalidar duplicitat dins del bloqueig MySQL

**Data:** 9/10/2026. **Base inicial:** `main@a3f576f8cd0b55eb55b566a14543aaab14440860`.
**Branca:** `audit/uc-108-recheck-sota-lock-2026-10-09`.
**Semàfor:** DESENVOLUPAT i PROVAT amb doble de consulta; **NO-GO de persistència i producció**.

## 1. Reutilització i superfície ACTUAL

Els components de les PR #291, #310, #319, #336, #355, #363 i #374 ja existeixen a `main`. No es reimplementen. A la còpia de contrast `codi-drive/web-actual/ajax/enviarInscripcioTastet.php` (SHA `bb3696857375a521a01105c155f3c4a6e1e55d0f`) continuen B01/B03/B04: variables `$input`/`$esPost` i connexió no inicialitzades, blocs mailing i token duplicats, SELECT/INSERT sense unicitat.

- `web/Uc108SubmissionBoundary::parse`: valida POST i ruta `/tastets/{slug}`.
- `web/Uc108LegacyRegistrationReadModel::inspect`: tres consultes preparades read-only a `amigable`, `reptes`, `inscripcions_reptes`. Sense coincidència retorna `CANDIDATE_UNVERIFIED`, no una alta.
- `web/Uc108AtomicEnrollment::run`: obté GET_LOCK del curs+tipus+document, BEGIN, callback, COMMIT/ROLLBACK i RELEASE_LOCK.
- `web/Uc108LegacySchemaReadiness`: informe read-only que sempre retorna NO_GO, i no s'ha executat contra MySQL real.

Les classes formen encara un **candidat dins web/**; el PHP de `codi-drive/` no les importa ni existeix cutover a plantilla.

## 2. Desenvolupament efectiu: coordinador sense escriptures

Fitxer `web/Uc108EnrollmentReadCoordinator.php` (SHA blob Git `541fcddf7c0d675daad3b67f2676efbdcdd38890`).

`Uc108EnrollmentReadCoordinator::inspect($db, $command, $timeoutSeconds=10)` rep una connexió ja oberta i un comandament normalitzat del parser; **mai executa INSERT, UPDATE, emails, Moodle, SIF ni genera token**.

1. **Preflight sense lock:** consulta els tres SELECT legacy per resoldre el curs actiu **des de la BD**, no des del camp `codiCurs` del navegador. Si troba duplicat, estat històric, curs/ruta invàlids o qualsevol resultat desconegut, retorna una decisió de consulta `phase=PREFLIGHT_ONLY` i `writeAllowed=false`. Aquest resultat pot ser obsolet i no pot justificar cap mutació.
2. Només si retorna `CANDIDATE_UNVERIFIED` i un codi de curs server-side vàlid, utilitza `Uc108AtomicEnrollment::run` amb el curs resolt i la identitat del comandament.
3. **Amb el named lock i la transacció actius:** torna a executar la consulta completa i torna a comprovar ruta, tastet actiu, curs i situació de l'alumne. Un duplicat o una baixa entre lectures prevalen.
4. Si el curs canvia entre les dues consultes, `REVIEW_COURSE_CHANGED_UNDER_LOCK`; si apareix un resultat desconegut, `REVIEW_INVALID_RECHECK`. Si persisteix l'absència, `CANDIDATE_UNVERIFIED`, **encara `writeAllowed=false`**.
5. Les excepcions de reserva, inici de TX, consulta i commit es propaguen; el mòdul transaccional intenta rollback i desbloqueig, amb el límit de la seva implementació compartida. No es fan side effects.
6. `writeAllowed=false` apareix **en qualsevol resposta**. No existeix cap camí, ni en simulació, que retorni autorització de persistència.

### Taula de decisions

| Lectura prèvia | Relectura dins TX | Resposta del coordinador | Alta autoritzada |
|---|---|---|---|
| `DUPLICATE_ACTIVE` | No s'executa | `DUPLICATE_ACTIVE`, `PREFLIGHT_ONLY` | No |
| `REVIEW_INACTIVE_REGISTRATION` | No s'executa | Revisió manual | No |
| `CANDIDATE_UNVERIFIED` | `DUPLICATE_ACTIVE` | Duplicat detectat sota lock | No |
| `CANDIDATE_UNVERIFIED` | `REVIEW_INACTIVE_REGISTRATION` | Revisió manual | No |
| `CANDIDATE_UNVERIFIED` | Mateix curs i cap fila | `CANDIDATE_UNVERIFIED`, `UNDER_LOCK` | **No** |
| `CANDIDATE_UNVERIFIED` | Canvi de curs | `REVIEW_COURSE_CHANGED_UNDER_LOCK` | No |
| Error d'accés DB o transacció | No aplicable | Excepció, rollback/release segons cas | No |

## 3. Evidències i proves

`web/tests/uc108_enrollment_read_coordinator_test.php` SHA Git `9250c12645c0ead0a5885d889809a51d58885432`.

Comprovació **real local** amb PHP 8.4.24:
- `php -l` dels dos fitxers nous: **2/2 sense errors**.
- `php web/tests/uc108_enrollment_read_coordinator_test.php`: **32/32 comprovacions correctes**.
- `git hash-object` dels dos fitxers executats coincideix amb els blobs de GitHub.
- La prova utilitza **Uc108AtomicEnrollment real** (blob `20ef20a1ddde1070ab98d99ab3a5651b93602fc1`, reproduït byte a byte) i una **doble de consulta** que subministra decisions sense obrir cap base de dades. El SQL read model real té una suite independent de 34 casos; **no** s'ha executat una prova E2E conjunta amb MySQL.

Els casos verifiquen ordre `preflight → GET_LOCK → BEGIN → recheck → COMMIT → RELEASE_LOCK`, clau opaca de curs/document, diferència preflight vs recheck, canvis de curs, resultats inesperats que forcen revisió, errors a lock/begin/commit i lectura, rollback, unlock, timeout i el valor constant `writeAllowed=false`.

Runner actualitzat `web/tests/run_uc108_backend_boundary_checks.sh`, sense evidència de CI verda. El fitxer de proves no executa MySQL real.

## 4. UML ACTUAL/DESENVOLUPAT/FINAL

### Classes DESENVOLUPAT (no runtime)

```mermaid
classDiagram
    class Uc108EnrollmentReadCoordinator {
      +inspect(db,command,timeoutSeconds)$
      -allowKnownDecision(decision,fallback)$
      -response(decision,phase)$
    }
    class Uc108LegacyRegistrationReadModel {
      +inspect(db,command)$
    }
    class Uc108AtomicEnrollment {
      +run(db,course,type,document,callback,timeout)$
    }
    class ConnexioBBDDSTMT {
      +reserveNamedLock(key)
      +beginTransaction()
      +commitTransaction()
      +rollbackTransaction()
      +releaseNamedLock(key)
    }
    Uc108EnrollmentReadCoordinator ..> Uc108LegacyRegistrationReadModel : preflight + recheck
    Uc108EnrollmentReadCoordinator ..> Uc108AtomicEnrollment : TX + lock
    Uc108AtomicEnrollment ..> ConnexioBBDDSTMT : contracte
```

### Seqüència DESENVOLUPAT aïllada, FINAL d'integració pendent

```mermaid
sequenceDiagram
    participant H as Handler POST futur
    participant C as Uc108EnrollmentReadCoordinator
    participant R as Uc108LegacyRegistrationReadModel
    participant A as Uc108AtomicEnrollment
    participant DB as MySQL
    H->>C: inspect(db,comanda)
    C->>R: inspect() preflight
    R->>DB: SELECT ruta,curs,inscripció
    DB-->>R: resultat inicial
    R-->>C: CANDIDATE_UNVERIFIED
    C->>A: run(db,curs,tipus,document)
    A->>DB: GET_LOCK i BEGIN
    A->>R: inspect() revalidació
    R->>DB: SELECT ruta,curs,inscripció
    DB-->>R: resultat actual
    R-->>A: decisió de revisió o candidat
    A->>DB: COMMIT (sense escriptures) + RELEASE
    A-->>C: resposta writeAllowed=false
    C-->>H: sense autorització de persistència
    Note over H,DB: Cap d'aquests passos no està connectat a l'endpoint real
```

### Activitat de la frontera de lectura

```mermaid
flowchart TD
    A[Comanda validada] --> B[Consulta preliminar ruta + curs + inscripció]
    B --> C{És candidat sense coincidències?}
    C -->|No| D[Retornar estat provisional sense permís d'alta]
    C -->|Sí| E[GET_LOCK per curs + document]
    E --> F[BEGIN]
    F --> G[Repetir consulta del tastet i duplicats]
    G --> H{Curs igual i sense registres?}
    H -->|Sí| I[Candidat no verificat: writeAllowed=false]
    H -->|No| J[Duplicat / revisió / curs canviat]
    I --> K[COMMIT sense DML i RELEASE_LOCK]
    J --> K
```

## 5. Gates indispensables

- **No hi ha DDL real verificat** d'`inscripcions_reptes`, ni consulta sobre MySQL controlat. L'inventari read-only de fitxa 08 encara s'ha d'executar amb usuari de lectura i entorn documentat.
- `GET_LOCK` és cooperatiu i l'índex cru de NIF no representa necessàriament el document normalitzat; només els writers que comparteixen protocol o un índex canònic poden evitar curses. El preflight fora del lock **pot ser obsolet**.
- Definir semàntica `INSC_CURS=0`, altes repetides després de baixa, identitat `USUARI_MDL`, tipus `DATA_INSC`, canvi de curs i errors de commit.
- L'adaptador **INSERT + outbox en TX** encara no existeix. Cal prova amb dues sessions MySQL, revocacions, falles de commit, replays, SMTP i mailing UC-125 abans de connectar el handler.
- Confirmació v2/POST, TTL DEC-108-01, antiabús, secretaria Moodle i finestra de set dies: pendents. No desplegar, ni copiar fragments defectuosos de `codi-drive/`.


## 6. Evidència addicional de composició REAL de classes (09/10/2026)

Després de la PR #385 s'ha afegit `web/tests/uc108_composed_read_transaction_test.php` (SHA blob `086f55258563cb4a2ee5f2a28d88476286027d28`). A diferència de la suite anterior de 32 casos, aquest test **carrega les quatre classes PHP reals** sense substituir-ne cap: `Uc108Validation`, `Uc108LegacyRegistrationReadModel`, `Uc108AtomicEnrollment` i `Uc108EnrollmentReadCoordinator`. Només simula la connexió MySQL i els statements preparats.

**Evidència local PHP 8.4.24:** 1/1 lint OK i **17/17 comprovacions PASS**; `git hash-object` de tots cinc fitxers implicats coincideix amb els blobs exactes de GitHub. El test inspecciona realment l'SQL `SELECT` i el bind de `/tastets/neuro`, l'ID de ruta enter, el document NIF normalitzat, els statements tancats, i la seqüència `3 SELECT → lock → BEGIN → 3 SELECT → COMMIT → unlock`. Prova duplicitat o estat 0 sobrevinguts, curs canviat, tastet revocat, preflight amb duplicat i document no vàlid. Cap INSERT és admissible pel fake.

**Límits:** les 17 proves no substitueixen la verificació d'un MySQL real, el DDL, la concurrència entre dos processos, el comportament d'altres writers, el callback d'INSERT/outbox ni la integració HTTP/SMTP/Moodle. `NO-GO` de cutover inalterat. El runner existent ara inclou aquest test.
