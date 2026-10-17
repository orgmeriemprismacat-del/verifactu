# UC-107 · Diagrames d'estats, dades i components WEB / PAY / Moodle

**Font:** `main@2d96380637cbbe4161d45033ea33ce8bbbc0ec27` · migracions WEB **preparades, NO aplicades**. Les relacions d'aquest document són **lògiques**, no declaracions de claus foranes inexistents.

## 1. Estat del rebut individual i del component PACK/GRUP

```mermaid
stateDiagram-v2
    [*] --> STARTED: start / startBatch atomic
    STARTED --> ID_RESERVED: recordIdpag positive
    ID_RESERVED --> COMMITTED: complete + ID_INSC exact + transactional commit
    STARTED --> RECONCILED_ABORTED: explicit DEV/PRE operator with evidence
    ID_RESERVED --> RECONCILED_ABORTED: explicit DEV/PRE operator with evidence
    COMMITTED --> COMMITTED: validated replay (same request and identity)
    RECONCILED_ABORTED --> RECONCILED_ABORTED: old capability retired
```

- `STARTED`: hi ha `REQUEST_HASH`, `ACADEMIC_KEY`, `PAYLOAD_HASH`, canal; **encara** sense IDPAG acreditat.
- `ID_RESERVED`: `IDPAG` reservat persistentment, **no** implica matrícula confirmada ni cobrament.
- `COMMITTED`: `ID_INSC`/IDPAG verificats i rebut registrat; individus CURS/USOC/TALLER poden tenir `RETURN_TOKEN` V2. Components PACK/GRUP no creen bearer COURSE.
- `RECONCILED_ABORTED`: canvi d'operador amb comprovació prèvia, només des d'un rebut incomplet elegible (script limitat a DEV/PRE), sense suposar que qualsevol STOP significa una operació bancària anul·lada.
- Un intent `COMMITTED` **no s'expira automàticament**. Un canvi de curs o una baixa no es dedueixen de la presència d'aquest rebut.

**Important:** `complete()` marca COMMITTED *a la transacció del writer*; això **no acredita** per si sol el resultat físic posterior al COMMIT. El reconeixement final del callback i del journal és separat i els resultats incerts han de continuar en revisió.

## 2. Estat del journal operatiu UC-106 usat pels individuals

```mermaid
stateDiagram-v2
    [*] --> STARTED: start(lockKey) on independent connection
    STARTED --> STARTED: reserved(attemptId,IDPAG)
    STARTED --> PERSISTED: verify committed enrollment, persisted()
    STARTED --> REVIEW_REQUIRED: failure/uncertain result, review()
    PERSISTED --> REVIEW_REQUIRED: later recorded error, if explicitly invoked
    REVIEW_REQUIRED --> REVIEW_REQUIRED: manual reconciliation pending
```

La migració limita els valors a `STARTED`, `PERSISTED` o `REVIEW_REQUIRED`. No és el mateix journal que `uc107_enrollment_receipt`; registra l'intent operatiu sobre **connexió independent** i pot conservar l'evidència d'un error encara que el writer hagi fet rollback. No es dibuixa un automàtic `REVIEW_REQUIRED → PERSISTED` sense prova de conciliació.

## 3. Vinculació Moodle UC-106 i auditoria de reemissió

```mermaid
stateDiagram-v2
    [*] --> PENDING: binding created by separately authorized identity process
    PENDING --> VERIFIED: human evidence + verifier + timestamp + snapshots
    VERIFIED --> REVOKED: explicit revocation
    PENDING --> REVOKED: explicit revocation when allowed
    REVOKED --> REVOKED: no implicit restoration
```

**Nota de model, no estat d'implementació:** les transicions administratives s'il·lustren com a contracte de la taula **UC-106** `uc106_campus_enrollment_binding`, no com a funcions UC-107 ja implementades per crear/revocar bindings. El codi lector UC107 només confia en `VERIFIED` amb origen, ID estable Moodle, referència hash, prova/actor, instantànies WEB i absència de revocació. El procediment de qui pot acreditar/revocar i les vinculacions reals no estan aprovats/executats en aquesta auditoria.

La taula `uc107_confirmation_reissue_audit` és **append-only en el recorregut**: `REQUEST_HASH` únic anti-replay, `CHANNEL` PORTAL/SECRETARIA, `ENROLLMENT_ID`, `ACTOR_ID`, `VERIFICATION_REF`, `TOKEN_SHA256`. Es persisteix **abans de retornar** l'URL; no guarda el bearer, DNI o clau AES en clar. En error de COMMIT el client rep resposta denegada o incerta, no un token amb èxit garantit.

## 4. Model de dades lògic WEB (no FKs implícites)

```mermaid
erDiagram
    INSCRIPCIONS {
        BIGINT ID PK
        BIGINT IDPAG
        VARCHAR DNI
        VARCHAR CURS
        INT ANY
        VARCHAR MES
        VARCHAR INSC_CURS
        VARCHAR USUARI
        VARCHAR TIPUS_INSC
    }
    UC107_ENROLLMENT_RECEIPT {
        CHAR REQUEST_HASH PK
        VARCHAR ACADEMIC_KEY
        CHAR PAYLOAD_HASH
        VARCHAR CHANNEL
        VARCHAR STATUS
        BIGINT IDPAG
        BIGINT ID_INSC
        TEXT RETURN_TOKEN
        JSON RESOLUTION_JSON
    }
    COURSE_ENROLLMENT_ATTEMPT_JOURNAL {
        CHAR ATTEMPT_ID PK
        CHAR ACADEMIC_LOCK_KEY
        VARCHAR STATE
        BIGINT IDPAG
        BIGINT ID_INSC
        VARCHAR ERROR_KIND
    }
    IDPAG_SEQUENCE {
        TINYINT ID PK
        BIGINT LAST_IDPAG
    }
    UC106_CAMPUS_ENROLLMENT_BINDING {
        BIGINT ENROLLMENT_ID PK
        BIGINT IDPAG_SNAPSHOT
        VARCHAR WEB_OWNER_SNAPSHOT
        VARCHAR MOODLE_ORIGIN
        BIGINT MOODLE_USER_ID
        VARCHAR STATUS
        CHAR VERIFICATION_REF_SHA256
    }
    UC107_CONFIRMATION_REISSUE_AUDIT {
        BIGINT AUDIT_ID PK
        CHAR REQUEST_HASH UK
        VARCHAR CHANNEL
        BIGINT ENROLLMENT_ID
        VARCHAR ACTOR_ID
        VARCHAR VERIFICATION_REF
        CHAR TOKEN_SHA256
    }
    INSCRIPCIONS ||--o{ UC107_ENROLLMENT_RECEIPT : "logical ID_INSC"
    INSCRIPCIONS ||--o{ COURSE_ENROLLMENT_ATTEMPT_JOURNAL : "logical ID_INSC"
    INSCRIPCIONS ||--o| UC106_CAMPUS_ENROLLMENT_BINDING : "logical ENROLLMENT_ID"
    INSCRIPCIONS ||--o{ UC107_CONFIRMATION_REISSUE_AUDIT : "logical ENROLLMENT_ID"
```

Les migracions exactes preparades són:
- `web/database/migrations/2026_10_14_idpag_sequence.sql`
- `web/database/migrations/2026_10_16_uc107_enrollment_receipt.sql`
- `web/database/migrations/2026_10_16_course_enrollment_attempt_journal.sql`
- `web/database/migrations/2026_10_16_uc107_confirmation_reissue_audit.sql`
- `web/database/migrations/2026_10_17_uc106_verified_campus_binding.sql`

**Relacions no acreditades com a FK:** les migracions d'aquesta UC no defineixen una FK entre `inscripcions` i tots els rebuts; en particular no inventar una FK perquè `inscripcions` llegat pot tenir un motor no compatible. `IDPAG_SEQUENCE` és un comptador singleton de WEB compartit entre canals legítims; no un identificador únic per inscripció de GRUP/PACK ni una reserva del SIF.

## 5. Mapa físic de components i confiances

```mermaid
flowchart LR
 subgraph Browser[Navegador WEB]
   Form[Formularis de matrícula]
   TokenJS[uc107-request.js token en sessió]
 end
 subgraph WEB[Servidor WEB i BD WEB]
   Writers[POST CURS USOC TALLER PACK GRUP]
   Mutex[Uc107 mutex + receipts + journal]
   Broker[HMAC recovery endpoint]
   Issuer[Uc107ConfirmationRecovery + AEAD V2]
   DB[(WEB: inscripcions, receipts, audit, binding)]
 end
 subgraph Moodle[Portal alumne Moodle]
   Sess[Session + sesskey + VERIFIED]
   PortalClient[HMAC PORTAL]
 end
 subgraph Intranet[Intranet de gestió]
   Staff[Staff role + CSRF + identity check]
   StaffClient[HMAC SECRETARIA]
 end
 subgraph PAY[Canal PAY/SIF]
   Reader[Confirmació V2, fragment privat]
   Payment[Checkout/TPV/fiscal d'altres UC]
 end
 Form --> TokenJS --> Writers
 Writers --> Mutex --> DB
 Sess --> PortalClient --> Broker
 Staff --> StaffClient --> Broker
 Broker --> Issuer --> DB
 Issuer --> Reader
 Writers --> Reader
 Reader -. "accés al checkout separat" .-> Payment
```

**Fronteres:**
- El secret master V2 `WEB.params.keyEncriptar` és autoritat de WEB per emissió; no es posa al JS, portal ni Intranet.
- El client privat utilitza HMAC de canal, HTTPS/TLS verificat, sense redireccions i sense enviar dades civils al navegador.
- PAY és un **canal separat** per a confirmació i pagament; no conté el writer acadèmic UC107 ni rep un `GET` amb el token V2.
- SIF/AEAT/cobrament no estan implicats en el simple check de duplicat. Les rutes de TPV/factura necessiten els gates d'altres UC.

## 6. Invariants i validació pendent

| Invariant | Evidència de codi | Prova final ajornada |
| --- | --- | --- |
| `0/1` defineix duplicació activa | `Uc107MysqliEnrollmentMutexStore::hasMatchingEnrollment` | MySQL real, collation i concorrència |
| Mateixa WEB i mateixa connexió per lock + rebut | `Uc107EnrollmentBatchScope`, `Uc107EnrollmentWriteScope` | Dues sessions/BD físics |
| IDPAG reservat abans de nous efectes | `reserveIdPag`, `recordIdpag` | Seqüència inicialitzada i locks |
| Reemissió PORTAL només binding VERIFIED | `Uc106VerifiedCampusAccess` + `Uc107ConfirmationRecovery` | Verificació humana i grants |
| Auditar hash del token, no bearer | `uc107_confirmation_reissue_audit` i HMAC | SQL/HTTP real |
| No V1 CBC en lector V2 | `Uc107ConfirmationTokenV2` | PAY navegador fragment/cookie |

Cap DDL ni consulta real executada per documentar aquest model. `UC107-FIN-01..17` continuen íntegrament **PENDENT · FINAL**.

[Fitxa funcional](../06-fitxes-funcionals/uc-107.md) · [classes](uc-107-classes-actual-final.md) · [seqüències](uc-107-sequencies-actual-final.md) · [activitats](uc-107-activitats-pagines-actual-final.md).
