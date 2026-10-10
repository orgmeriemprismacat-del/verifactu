# UC-108 — Prova de lectura real controlada (no efectua cap alta)

**Data:** 10/10/2026 · **Branca:** `test/uc-108-controlled-read-flow-cli-2026-10-10`.
**Estat:** CLI desenvolupat, validació d'accés i sintaxi provades; **NO executat contra MySQL real**.

## 1. Per què cal

Després de les PR #428 i #447, les cinc classes del flux de lectura i la detecció de contenció disposen de proves unitàries i d'integració **amb mysqli simulada**. Falta verificar les consultes `amigable`, `reptes` i `inscripcions_reptes` contra el DDL real, a més d'exercir GET_LOCK/BEGIN/recheck/COMMIT/RELEASE sobre una mateixa sessió MySQL controlada.

La prova de dues connexions existent `web/tools/uc108_mysql_two_session_lock_probe.php` verifica únicament la contenció dels named locks. Aquest nou CLI complementari **verifica el recorregut de lectura de les cinc classes** amb un tastet existent però una identitat no personal sintètica.

## 2. Codi desenvolupat

`web/tools/uc108_mysql_controlled_read_flow_probe.php` (Git blob `5d8deb27912fc586fdce8bd20c6314b9d360ae2a`).

- Només executa en CLI; exigeix `UC108_READ_PROBE_ACK=CONTROLLED_MYSQL_READ_ONLY`.
- Comprova l'existència de l'extensió `mysqli`, la configuració de connexió i que la ruta sigui `/tastets/{slug}` sense fragments o escapes.
- Construeix una connexió `mysqli` única i estableix `utf8mb4`.
- Genera una identitat `Altres` aleatòria amb 128 bits d'entropia: prefix `UC108PROBE` + 32 dígits hexadecimals. No accepta documents d'alumnes com a entrada.
- Utilitza `Uc108StrictReadSession`, `Uc108LegacyRegistrationReadModel`, `Uc108AtomicEnrollment` i `Uc108EnrollmentReadCoordinator`, amb `Uc108Validation` carregada. El curs es resol **des de la BD** i no es pren d'una petició navegador.
- Fa la consulta preliminar, `GET_LOCK(timeout=0)`, `BEGIN`, nova consulta, `COMMIT` i `RELEASE_LOCK`. **Només quatre SQL SELECT literals autoritzades** al read model, a més de `SELECT GET_LOCK`/`RELEASE_LOCK`. Cap INSERT/UPDATE/DELETE, correu, token, outbox ni Moodle.
- Només emet un resultat positiu si retorna `decision=CANDIDATE_UNVERIFIED`, `phase=UNDER_LOCK`, `writeAllowed=false`.
- La sortida d'èxit es limita a booleans de capacitat i `status=READ_FLOW_VERIFIED`; **no imprimeix** la ruta, el codi de curs, el document sintètic, IDs, correus o secrets.
- En errors imprimeix un missatge genèric; tanca la connexió en `finally` abans d'acabar amb codi 3. No considera el pas de lectura com a `productionReady`, ni com a prova de dos clients o índexs.

## 3. Com executar-lo únicament en entorn controlat

Amb un MySQL de proves **no productiu**, usuari amb permisos mínims read-only i credencials injectades per un gestor de secrets (mai commitejades ni copiades al xat):

```bash
# Variables requerides: UC108_READ_HOST, UC108_READ_DB,
# UC108_READ_USER, UC108_READ_PASS i UC108_READ_ROUTE=/tastets/<slug-valid>
# Opcional: UC108_READ_PORT (3306 per defecte).
UC108_READ_PROBE_ACK=CONTROLLED_MYSQL_READ_ONLY \
  php web/tools/uc108_mysql_controlled_read_flow_probe.php
```

**Codi de sortida:** `0` = només lectura sota una sessió verificada en l'entorn que s'ha executat; `2` = no autoritzat/configuració incorrecta/dependència absent; `3` = la lectura SQL/transacció/connexió/activitat del tastet no s'ha pogut verificar. Aquesta eina no pot saber si el servidor és realment no productiu: **l'operador ha de garantir-ho externament**.

## 4. Evidència real d'aquest tall

- `php -l` de l'script executat localment a PHP 8.4.24: PASS. SHA local `git hash-object` = `5d8deb27912fc586fdce8bd20c6314b9d360ae2a`, idèntic al publicat.
- Execució **sense ACK**: exit 2, sense cap connexió.
- Execució **amb ACK però sense extensió mysqli**: exit 2, sense cap connexió.
- Runner `web/tests/run_uc108_backend_boundary_checks.sh` incorpora **només el lint** de l'script. És deliberat: no s'executa una connexió MySQL al runner ni al workflow remot.
- **No hi ha evidència d'èxit amb dades reals**, ni de prova de dues sessions, ni d'esquema verificat. No afirmar MySQL PASS, CI verda ni cutover.

## 5. UML

```mermaid
sequenceDiagram
    actor O as Operador entorn controlat
    participant CLI as uc108_mysql_controlled_read_flow_probe.php
    participant DB as MySQL controlat
    participant C as Uc108EnrollmentReadCoordinator
    participant S as Uc108StrictReadSession
    O->>CLI: ACK + configuració de proves + ruta tastet
    CLI->>CLI: generar document sintètic random
    CLI->>S: nova sessió mysqli
    CLI->>C: inspect(session,command)
    C->>S: 3 SELECT de preflight
    S->>DB: SELECT ruta, curs, inscripcions
    C->>S: GET_LOCK + BEGIN
    C->>S: 3 SELECT de recheck
    S->>DB: SELECT ruta, curs, inscripcions
    C->>S: COMMIT + RELEASE_LOCK
    CLI-->>O: READ_FLOW_VERIFIED, writeAllowed=false
    CLI->>DB: Tancar sessió
    Note over CLI,DB: Seqüència de prova preparada, NO EXECUTADA amb MySQL real
```

## 6. Gates restants

Cal executar primer l'inventari de DDL i els índexs `web/tools/uc108_schema_inventory.php` amb credencials read-only, després aquest probe controlat i el de dues sessions. Encara s'han de validar `INSC_CURS`, els altres writers i el codi real desplegat, implementar INSERT/outbox idempotent, completar el handler POST, confirmació, mailing/UC-125 i activació Moodle. **UC-108 continua NO-GO.**
