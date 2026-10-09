# UC-108 · Lectura SQL segura per preparar una alta idempotent

**Data:** 09/10/2026. **Base:** `main@36d26dcdb73bcf325120bfd16884cb4f02a84349`.  
**Branca:** `audit/uc-108-legacy-read-model-2026-10-09`.  
**Estat:** desenvolupat i **provat aïlladament amb connexió simulada**. Cap INSERT, cap canvis sobre les taules originals, cap cutover. **NO-GO** funcional.

## 1. Fonts reals contrastades i condicionants

| Element i font | Contracte documentat per codi | Risc que no es pot obviar |
|---|---|---|
| `codi-drive/web-actual/inc/buscarPaginaStmt.php` | `SELECT ID FROM amigable WHERE URL=?` | El codi original obre una connexió independent; l'adaptador nou conserva la connexió de la transacció |
| `codi-drive/web-actual/ajax/obtenirCodiTastet.php` | `SELECT CODI_CURS FROM reptes WHERE ID_URL=? AND ESTAT=1` | El codi del navegador només és una declaració; el curs s'ha de resoldre per URL activa |
| `codi-drive/web-actual/ajax/enviarInscripcioTastet.php` | `SELECT TITOL FROM reptes WHERE CODI_CURS=? AND ID_URL=? AND ESTAT=1` i SELECT per duplicat `CURS,DNI,INSC_CURS=1` | SELECT/INSERT actuals no són atòmics; SQL incompatible amb el parser i mailing defectuós |
| `codi-drive/web-actual/PaginaConfirmacioTastet.php` | `INSC_CURS='0' OR INSC_CURS='1'` | **No** és lícit assumir que estat 0 es pot reinserir automàticament |
| `web/Uc108AtomicEnrollment.php` | GET_LOCK persona+tastet, BEGIN, callback, COMMIT/ROLLBACK, RELEASE | La unicitat no es pot declarar resolta sense DDL, índex i els altres writers |
| `web/Uc108LegacySchemaReadiness.php` | Gate read-only de tipus i índexs MySQL | No hi ha evidència d'execució sobre MySQL real ni DDL validat |

Fonts en `main` de la còpia legacy, no equivalen a la producció desplegada. No s'ha modificat `original/`, `codi-drive/`, `sif/` ni les classes SQL compartides.

## 2. Implementat: model SQL **només de lectura**

`web/Uc108LegacyRegistrationReadModel.php`, funció `inspect($db, $command)`. **SHA blob:** `570aa3a5f606f956f6e5158a5914d1f4bc5e5a5c`.

El caller ha de lliurar el **comandament ja validat** per `Uc108SubmissionBoundary::parse()` i una connexió preparada. La funció es dissenya per executar-se **dins de la transacció i del bloqueig** de `Uc108AtomicEnrollment`, però aquesta connexió entre components encara no està implementada.

Operacions, totes via `prepare/bind_param/execute/store_result/bind_result/fetch/close`, amb límit 2 per detectar ambigüitats:

1. Resoldre `amigable.URL=/tastets/{slug}` a `ID`. Si falta o existeix més d'una coincidència, retornar `REVIEW_ROUTE_NOT_UNIQUE_OR_MISSING`.
2. Consultar `reptes.ID_URL` amb `ESTAT=1`; exigir un únic `CODI_CURS` vàlid. Si el curs declarat pel navegador difereix del resolt a BD, retornar `REJECT_COURSE_MISMATCH`.
3. Consultar `inscripcions_reptes` per `CURS` i document; per NIF/NIE, aplicar `UPPER` i `REPLACE` de punts, guions i espais com el codi legacy. Per altres documents, coincidència literal (amb la col·lació MySQL que cal verificar). **No es filtra `INSC_CURS=1`**: es vol detectar també l'estat 0 i qualsevol altre estat i impedir altes precipitades.

### Taula de decisions proposada (no resposta HTTP final)

| Dades llegides | Decisió interna | Pot activar INSERT? |
|---|---|---|
| Ruta absent o ambigua | `REVIEW_ROUTE_NOT_UNIQUE_OR_MISSING` | No |
| Curs inactiu o ambigu | `REVIEW_COURSE_NOT_UNIQUE_OR_INACTIVE` | No |
| Codi declarat no concordant | `REJECT_COURSE_MISMATCH` | No |
| Registre existent amb `INSC_CURS=1` | `DUPLICATE_ACTIVE` | No |
| Registre amb `INSC_CURS=0` | `REVIEW_INACTIVE_REGISTRATION` | No |
| Estat inesperat o més d'una fila | `REVIEW_UNKNOWN_ENROLLMENT_STATE` / `REVIEW_MULTIPLE_REGISTRATIONS` | No |
| Sense coincidències | `CANDIDATE_UNVERIFIED` | **No**, només candidata pendent de DDL i concurrència |

No retorna DNI, correu ni ID de registres a la capa de resposta. No envia notificacions i no emet tokens. Els errors SQL es propaguen amb missatges genèrics, i el statement es tanca fins i tot quan falla la consulta.

## 3. Proves executades en aquesta auditoria

Test: `web/tests/uc108_legacy_registration_read_model_test.php`, **SHA blob `b8cee255fa23890f96257fea69e4852e98e3d809`**.

**PHP 8.4.24 local:** 2/2 fitxers nous passen `php -l`; **34/34** casos de fake DB passen en executar `php web/tests/uc108_legacy_registration_read_model_test.php`. També s'ha verificat `web/Uc108Validation.php` byte a byte contra `main` (blob `bc2498fedd8b64c8707b3333ac4c285fb61e7487`), i s'ha repetit el test amb aquest fitxer exacte.

La suite verifica SELECT-only, parametrització i valors vinculats, document NIF normalitzat, codi de curs servidor, decisió de revisió per estats 0/1/desconeguts, rutes/cursos ambigus, absència de PII en la resposta, rebuig de paràmetres invàlids i tancament d'statements en errors de bind, execute, store, bind_result i fetch.

Runner backend ampliat: `bash web/tests/run_uc108_backend_boundary_checks.sh`. L'execució conjunta del runner i la CI remota no s'ha verificat en aquest tall.

## 4. UML

### Classes DESENVOLUPAT i dependència FINAL

```mermaid
classDiagram
  class Uc108SubmissionBoundary {
    +parse(method, post)
  }
  class Uc108AtomicEnrollment {
    +run(db, course, type, document, callback)
  }
  class Uc108LegacyRegistrationReadModel {
    +inspect(db, command)
    -select(db, sql, types, values, columns)
  }
  class ConnexioBBDDSTMT {
    +prepare(sql)
    +beginTransaction()
    +reserveNamedLock(name)
  }
  Uc108LegacyRegistrationReadModel ..> ConnexioBBDDSTMT : consulta sense escriure
  Uc108SubmissionBoundary ..> Uc108LegacyRegistrationReadModel : comanda validada, integració pendent
  Uc108AtomicEnrollment ..> Uc108LegacyRegistrationReadModel : callback FINAL, no connectat
```

### Seqüència FINAL objectiu

```mermaid
sequenceDiagram
  actor P as Participant
  participant H as Handler POST pendent
  participant B as Uc108SubmissionBoundary
  participant DB as MySQL
  participant A as Uc108AtomicEnrollment
  participant Q as Uc108LegacyRegistrationReadModel
  P->>H: POST de tastet
  H->>B: parse()
  B-->>H: comanda validada
  H->>DB: resoldre codi inicial del tastet
  H->>A: run(db, course, tipus, document, callback)
  A->>DB: GET_LOCK i BEGIN
  A->>Q: inspect(db, command)
  Q->>DB: 3 SELECT preparats
  DB-->>Q: fila, estat o cap registre
  Q-->>A: decisió conservadora
  Note over A,H: INSERT + outbox encara no implementats
  A->>DB: COMMIT sense canvis i RELEASE_LOCK
  A-->>H: resultat intern
```

## 5. Gates NO-GO

- **DDL live:** executar inventari `web/tools/uc108_schema_inventory.php` amb usuari read-only sobre MySQL controlat, amb evidència de taules/tipus/índexs reals. Encara no fet.
- **Correcció handler:** refactor B01/B03 i inicialització de connexió; no promoure el PHP defectuós. Afegir contracte HTTP i proteccions.
- **Consistència:** resoldre el codi de curs abans del lock i revalidar-lo dins de la mateixa transacció; obtenir prova de concurrència real de dues sessions.
- **Idempotència:** decidir com tractar `INSC_CURS=0`, altres writers, resoldre índex normalitzat i errors de commit; no equiparar `CANDIDATE_UNVERIFIED` amb permís d'alta.
- **Efectes:** outbox, SMTP, mailing/baixes UC-125, tokens v2 i 7 dies Moodle; no hi ha E2E ni desplegament.
