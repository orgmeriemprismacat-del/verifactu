# UC-108 — Frontera transaccional per persona+tastet (09/10/2026)

**Base de treball:** `main@2235b2d2f86e6960253caf463a55180f4eaeddea`.  
**Branca:** `audit/uc-108-atomic-enrollment-2026-10-09`.  
**Semàfor:** codi auxiliar desenvolupat i **provat aïlladament**, **NO-GO** per a l'alta web completa.

## 1. Context contrastat abans d'implementar

- Les PR #291 (validador pur), #310 (transport frontend) i #319 (parser POST) ja estan fusionades i no es reimplementen.
- `codi-drive/web-actual/ajax/enviarInscripcioTastet.php` manté el SHA `bb3696857375a521a01105c155f3c4a6e1e55d0f` i els defectes B01/B03/B04: variables locals absents, connexió no inicialitzada i flux mailing/try/echo inconsistent.
- `codi-drive/web-actual/ConnexioBBDD_PreparedStatment.php` ja disposa de `reserveNamedLock()`, `releaseNamedLock()`, `beginTransaction()`, `commitTransaction()` i `rollbackTransaction()`. Es reutilitza aquest contracte sense copiar la classe ni modificar-la.
- L'inventari de fitxers SQL del repositori conté migracions del SIF, **no una evidència de DDL live de `inscripcions_reptes`**. Sense `SHOW CREATE TABLE`, no és lícit donar per provat cap índex únic, columna o migració legacy.

## 2. Implementat a web/, sense connexió a cap endpoint

`web/Uc108AtomicEnrollment.php`, `Uc108AtomicEnrollment::run(db, courseCode, documentType, document, callback, timeoutSeconds=10)`:
- Rep una **connexió ja oberta** compatible amb `ConnexioBBDDSTMT`; el caller manté la responsabilitat d'obrir-la i tancar-la.
- Genera un named lock `UC108:` + 58 caràcters d'un SHA-256 del triple curs/tipus-document/document. No inclou DNI visible ni altre PII en la clau.
- Normalitza NIF/NIE per als formats equivalents; **Altres** manté una comparació exacta després de `trim`, política de normalització pendent de validar.
- Reserva el bloqueig; inicia transacció; executa callback; fa commit; intenta rollback si cal; sempre intenta release en `finally` si s'ha reservat.
- Retorna el resultat del callback només si `commitTransaction()` ha retornat correctament.
- No conté SQL, no llegeix `$_POST`, no envia correus, no modifica Moodle, no crea cap factura, no genera token i no és invocat pel handler actual.

**El callback futur és la part PENDENT:** dins del mateix bloqueig i transacció haurà de comprovar el tastet actiu, resoldre la persona, detectar una inscripció prèvia i la seva situació, executar INSERT només si correspon i, si s'aprova, persistir els avisos en outbox abans de commit. La funció de transacció NO garanteix per si sola unicitat quan hi ha altres writers legacy que no reserven el mateix lock. Cal un índex adequat, o control complet dels writers.

## 3. Identitat i prova, sense inventar SQL

| Recurs | SHA blob verificat a la branca | Tipus d'evidència |
|---|---|---|
| `web/Uc108AtomicEnrollment.php` | `20ef20a1ddde1070ab98d99ab3a5651b93602fc1` | PHP 8.4 lint OK, bytes idèntics a GitHub |
| `web/tests/uc108_atomic_enrollment_test.php` | `b222b2b3a45b8e392ebddfca8e153caeeeba0fd0` | 22/22 assercions, PHP 8.4 lint OK, bytes idèntics a GitHub |
| `web/tests/run_uc108_backend_boundary_checks.sh` | SHA en fitxa de PR | Runner preexistent ampliat, inclou validador, parser i frontal transaccional |

Les 22 proves locals cobreixen: longitud/opacitat clau, equivalència NIF normalitzat, diferència curs/identitat/tipus, arguments invàlids, execució en ordre, resultat després de commit, errors a lock/begin/callback/commit, rollback i desbloqueig després d'error, timeout negatiu, rollback que falla conservant excepció original. Totes amb fake de BD. **No hi ha prova MySQL d'aquests bloquejos ni serialització real de dues connexions.** El runner conjunt no s'ha executat al checkout de GitHub.

## 4. UML d'aquest tall

### Classes DESENVOLUPAT vs adaptador PENDENT

```mermaid
classDiagram
  class Uc108SubmissionBoundary {
    +parse(method, post)
  }
  class Uc108AtomicEnrollment {
    +lockName(course, type, document)
    +run(db, course, type, document, callback, timeout)
  }
  class ConnexioBBDDSTMT {
    +reserveNamedLock(key)
    +releaseNamedLock(key)
    +beginTransaction()
    +commitTransaction()
    +rollbackTransaction()
  }
  class Uc108RegistrationSqlAdapter {
    <<pendent>>
    +createOrRetrieve(command)
  }
  Uc108RegistrationSqlAdapter ..> Uc108SubmissionBoundary : valida
  Uc108RegistrationSqlAdapter ..> Uc108AtomicEnrollment : orquestra
  Uc108AtomicEnrollment ..> ConnexioBBDDSTMT : contracte preexistent
```

### Seqüència FINAL esperada, no desplegada

```mermaid
sequenceDiagram
  actor P as Participant
  participant H as Handler POST pendent
  participant A as Uc108AtomicEnrollment
  participant DB as ConnexioBBDDSTMT MySQL
  participant O as Outbox futur
  P->>H: POST dades (sense PII a query)
  H->>H: Parsejar i verificar slug/codi curs
  H->>DB: Connectar
  H->>A: run(db, curs, tipus, document, callback)
  A->>DB: GET_LOCK(key)
  A->>DB: BEGIN
  A->>DB: Callback consulta duplicat i INSERT si escau
  Note over DB,O: Outbox dins de la TX encara pendent d'implementar
  A->>DB: COMMIT
  A->>DB: RELEASE_LOCK(key)
  A-->>H: CREATED/DUPLICATE (després commit)
  H-->>P: Resposta única, sense activació Moodle
```

### Activitat en fallida, DESENVOLUPAT aïlladament

```mermaid
flowchart TD
  A[Identitat canònica validada] --> B[Reservar GET_LOCK]
  B --> C{Lock obtingut?}
  C -->|No| F[Error sense callback]
  C -->|Sí| D[Iniciar transacció]
  D --> E{Callback i COMMIT reeixits?}
  E -->|Sí| G[Alliberar bloqueig i retornar resultat]
  E -->|No| H[Intentar ROLLBACK]
  H --> I[Alliberar bloqueig i propagar error]
```

## 5. Gates de lliurament

**P0:** prova sintàctica i refactor definitiu del handler legacy abans de promoure'l; validar CREATE TABLE amb MySQL controlat, restriccions, tipus de DATA_INSC i USUARI_MDL, criteri d'INSC_CURS, semàntica de reactivació i alias documents.

**P0:** en el SQL adapter provar dues connexions simultànies, replays idèntics i divergents, errors de commit, indisponibilitat DB, i registres previs creats per altres canals. No donar per suficient un named lock si altres writers no el fan servir.

**P1:** persistir outbox i suprimir reenviaments; política UC-125 amb baixa i segona inscripció; tokens confirmació v2 amb política de TTL i compatibilitat DEC-108-01; protecció antiabús/CSRF.

**P2:** validació SMTP, Moodle manual i termini 7 dies des de l'activació, conciliació i evidència de producció. DEC-108-06 SIF no resolta.

**Separació d'estats:** ORIGINAL immutable; ACTUAL PRODUCCIÓ no verificat; DESENVOLUPAT implementació pura i fake tests; FINAL previst en UML; DESPLEGAT no acreditat.
