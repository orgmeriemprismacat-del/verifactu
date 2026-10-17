# UC-107 · Seqüències ACTUAL / FINAL — alta, lot, replay i recuperació V2

**Tall de codi:** `main@2d96380637cbbe4161d45033ea33ce8bbbc0ec27`.  
**ACTUAL històric:** WEB original, sense el lock integral UC107 als writers. **FINAL en codi:** implementat al repositori; configuració, BD física, identitats i desplegament NO acreditats.  
**Regla:** [DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01](../../00-control/01-governanca/DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01.md).

## SQ107-01 · ACTUAL històric: consulta abans d'una alta sense lock del POST

```mermaid
sequenceDiagram
autonumber
actor A as Persona a WEB
participant JS as Formulari WEB llegat
participant Q as ajax/inscripcioDuplicada.php
participant W as Writer llegat
participant DB as WEB.inscripcions
A->>JS: Introduir DNI, curs i edició
JS->>Q: Consulta anònima (abans del 410)
Q->>DB: SELECT DNI/CURS/ANY/MES amb estat 0 o 1
DB-->>Q: Coincidència eventual
Q-->>JS: Sí / no
Note over JS,DB: La consulta no bloquejava el POST concurrent ni acreditava titularitat
A->>JS: Confirmar alta
JS->>W: POST inscripció
W->>DB: INSERT segons flux llegat
Note over W,DB: Dos POST independents podien arribar entre consulta i INSERT
```

**Superat per `main`:** consulta anònima retirada amb **HTTP 410**; els writers UC107 resolen sota mutex server-side. Aquest diagrama no és el comportament actual integrat.

## SQ107-02 · FINAL: CURS, USOC o TALLER — alta única i replay privat

```mermaid
sequenceDiagram
autonumber
actor A as Alumne WEB
participant JS as uc107-request.js
participant POST as POST CURS/USOC/TALLER
participant Scope as Uc107EnrollmentWriteScope
participant Store as Uc107MysqliEnrollmentMutexStore
participant Receipt as Uc107EnrollmentReceipt
participant J as Uc106EnrollmentAttemptJournal
participant Alloc as WEB idpag_sequence
participant DB as WEB inscripcions
participant V2 as Uc107ConfirmationTokenV2
A->>JS: Confirmar petició
JS->>JS: Reutilitzar requestToken per mateix payload/canal
JS->>POST: Formulari amb requestToken
POST->>Scope: acquire(store, dni+curs+any+mes)
Scope->>Store: GET_LOCK academic key + BD WEB
Store-->>Scope: propietat acreditada
POST->>Receipt: begin(clau de WEB)
Receipt->>Receipt: Preflight InnoDB, autocommit, journal i lock
Receipt->>DB: llegir rebut, inscripció i estats sota lock
alt Replay exacte, rebut i matrícula concordants
  Receipt->>V2: validar token original o recuperar V2 de la mateixa matrícula
  Receipt-->>POST: token V2 previ o refet sobre mateix ID_INSC
  POST->>Scope: confirmPersisted(ID_INSC) i release()
  POST-->>JS: confirmació anterior, cap alta nova
else Petició nova sense rebut
  POST->>POST: guards comercials i admissió del canal
  POST->>Receipt: start() amb comprovació academic 0/1
  Receipt->>DB: INSERT receipt STARTED (durable)
  POST->>Scope: startJournal()
  Scope->>J: start(academic_lock_key)
  POST->>Alloc: reserveIdPag() al comptador WEB
  Alloc-->>POST: IDPAG persistent
  POST->>Scope: noteIdpag(IDPAG)
  POST->>Receipt: recordIdpag(IDPAG)
  Receipt->>DB: STATUS=ID_RESERVED
  POST->>DB: BEGIN + INSERT de matrícula/instantànies segons variant
  DB-->>POST: ID_INSC real
  POST->>Receipt: complete(IDPAG, ID_INSC, clau WEB)
  Receipt->>DB: comprovar matrícula exacta i guard COMMITTED
  Receipt->>V2: issue(ID_INSC,COURSE o TALLER)
  POST->>DB: COMMIT del writer
  POST->>Scope: confirmPersisted(ID_INSC)
  Scope->>J: persisted des de connexió independent postcommit
  Scope->>Store: RELEASE_LOCK
  POST-->>JS: confirmació V2 del nou ID_INSC
else Duplicat o resultat incert
  Receipt--xPOST: DUPLICATE/REVIEW_REQUIRED/LOCK_UNAVAILABLE
  POST->>Scope: release(causa) i eventual REVIEW_REQUIRED al journal
  POST-->>JS: error neutre sense alta cega
end
Note over POST,DB: No hi ha autorització de cobrament o factura en aquesta seqüència
Note over POST,J: Un SMTP pre/poscommit incert no permet repetir la matrícula automàticament
```

**Lectura correcta:** les tres variants invoquen `Uc107EnrollmentReceipt::begin()` abans de crear una nova alta. El client no pot reutilitzar una altra matrícula sense el **mateix** hash de capacitat i payload i verificació de la BD. La lògica SMTP real queda sota el writer/producte i requereix les proves finals.

## SQ107-03 · FINAL: PACK i GRUP — claim multi-matrícula atòmic

```mermaid
sequenceDiagram
autonumber
actor A as Comprador/Responsable grup
participant P as Writer PACK o GRUP
participant Batch as Uc107EnrollmentBatchScope
participant Store as MutexStore mateix mysqli
participant Receipt as Uc107EnrollmentReceipt
participant DB as WEB inscripcions + receipts
participant Alloc as idpag_sequence
participant Prod as Journal de producte PACK/GRUP
A->>P: Confirmar conjunt de participants/edicions
P->>Prod: Validar replay/identitat original del producte
alt Replay de producte ja acreditat
  Prod-->>P: resultat del producte original
  P-->>A: No duplicar participants ni càrrecs
else Intent nou
  P->>Batch: begin(identitats participants)
  Batch->>Batch: descartar clau duplicada i ordenar locks
  Batch->>Store: adquirir locks acadèmics en ordre fix
  Batch->>Store: assertSameConnection(mysqli writer)
  P->>Batch: startReceipts(canal,requestKey,payloadHash)
  Batch->>Receipt: startBatch() INSERT múltiple atòmic STARTED
  P->>Alloc: reserveIdPag() únic del producte
  Alloc-->>P: IDPAG compartit persistent
  P->>Batch: recordIdpag(IDPAG)
  P->>DB: BEGIN producte
  loop Per cada participant legítim
    P->>DB: INSERT inscripcions
    DB-->>P: ID_INSC distincte
    P->>Batch: completeReceipt(identitat,ID_INSC)
    Batch->>Receipt: verificar DNI/CURS/ANY/MES + IDPAG + ID
  end
  P->>DB: COMMIT del producte
  P->>Batch: confirmPersisted(últim ID_INSC)
  Batch->>Batch: exigir rebuts complets, IDs únics i últim correcte
  Batch->>Store: release locks en ordre invers
  P-->>A: token/journal original del producte
end
opt Fallada abans o després de commit
  P->>Batch: release(error) o marcar revisió
  P-->>A: conflicte/revisió, mai token individual alternatiu
end
Note over Receipt,DB: Diversos ID_INSC poden compartir IDPAG, sense UNIQUE(IDPAG)
```

No és correcte dibuixar una `Uc107ConfirmationTokenV2::issue()` individual per cada participant PACK/GRUP. Les variants de producte són propietàries del seu token i del seu replay.

## SQ107-04 · FINAL: recuperació de comprovant per alumne Moodle

```mermaid
sequenceDiagram
autonumber
actor A as Alumne Moodle
participant UI as pagaments-cursos.php
participant Portal as obtenirUrlConfirmacio.php
participant Bind as Uc106VerifiedCampusAccess
participant Client as Uc107RecoveryPrivateClient
participant HMAC as Uc107RecoverySignedProtocol
participant WEB as WEB/uc107ConfirmationRecoveryInternal.php
participant Issuer as Uc107ConfirmationRecovery
participant DB as WEB inscripcions/binding/audit
participant PAY as PAY confirmacio
A->>UI: Sol·licitar nou enllaç de confirmació
UI->>Portal: POST same-origin idInsc + sesskey
Portal->>Portal: validar sessió Moodle i confirm_sesskey
Portal->>Bind: assertBoundEnrollment(db,principal,idInsc)
Bind->>DB: binding VERIFIED per origen + ID Moodle estable
alt Sense propietat VERIFIED
  Bind--xPortal: 403/409
  Portal-->>A: error neutre / acudir a Secretaria
else VERIFIED
  Portal->>Client: portal(principal estable,idInsc)
  Client->>HMAC: sign(PORTAL,body,secret separat)
  Client->>WEB: POST HTTPS privat i HMAC, sense redirects
  WEB->>HMAC: verify(headers,body,timestamp,nonce)
  WEB->>Issuer: forStudent(db,principal,idInsc,requestHash)
  Issuer->>DB: preflight InnoDB, BEGIN, binding FOR UPDATE i matrícula
  Issuer->>DB: comprovar IDPAG individual, estat 0/1, clau WEB
  Issuer->>DB: INSERT audit REQUEST_HASH únic + TOKEN_SHA256
  Issuer->>DB: COMMIT
  Issuer-->>WEB: URL PAY en fragment uc107v2
  WEB-->>Client: URL, sense enviar secret mestre
  Client-->>Portal: URL validada mateix PAY entorn
  Portal-->>UI: URL
  UI-->>A: obrir PAY confirmació per fragment
end
Note over Client,WEB: La identitat no és WEB.USUARI igual a username Moodle
Note over Issuer,PAY: No nova inscripció, IDPAG, TPV ni factura
```

## SQ107-05 · FINAL: recuperació per Secretaria

```mermaid
sequenceDiagram
autonumber
actor S as Operador Secretaria
participant I as intranet/confirmacio-matricula.php
participant Client as Uc107RecoveryPrivateClient
participant WEB as Endpoint WEB HMAC privat
participant Issuer as Uc107ConfirmationRecovery
participant DB as WEB inscripcions + audit
S->>I: Consultar matrícula amb sessió vigent
I->>I: exigir permisos, rol de recuperació i CSRF
S->>I: Atestar identitat comprovada + ref cas
I->>Client: secretary(actor,roles,idInsc,ref,verified)
Client->>WEB: POST HMAC SECRETARIA via HTTPS
WEB->>WEB: validar canal, signatura i política de secrets
WEB->>Issuer: forSecretary(db, idInsc, actor,roles,ref,verified,hash)
Issuer->>DB: preflight InnoDB; BEGIN
Issuer->>DB: matrícula original 0/1 i IDPAG individual
Issuer->>DB: INSERT auditoria única + hash bearer
Issuer->>DB: COMMIT
Issuer-->>I: enllaç V2 PAY del mateix ID_INSC
I-->>S: enllaç per comunicar al titular verificat
Note over Issuer,DB: No requereix binding Moodle per aquesta via
Note over S,I: La verificació humana real depèn del procediment operatiu autoritzat
```

## SQ107-06 · FINAL: accident, reintents i operació de conciliació

```mermaid
sequenceDiagram
autonumber
actor O as Operador tècnic DEV/PRE
participant CLI as reconcile-uc107-receipt.php
participant Store as Uc107MysqliEnrollmentMutexStore
participant DB as WEB receipts/inscripcions/journal UC106
O->>CLI: --read-only + request-hash
CLI->>DB: preflight esquema InnoDB i seleccionar ACADEMIC_KEY
CLI->>Store: GET_LOCK clau acadèmica
CLI->>DB: BEGIN + SELECT receipt FOR UPDATE
CLI->>DB: comprovar IDPAG, matrícula i altres receipts siblings
CLI->>DB: comprovar journal UC106 inclòs STARTED/REVIEW
CLI->>CLI: calcular eligible_for_operator_abort
CLI->>DB: ROLLBACK (només lectura)
CLI->>Store: RELEASE_LOCK
CLI-->>O: dictamen sense bearer ni dades sensibles
opt Ordre humana posterior: --commit-abort + actor + motiu
  O->>CLI: autorització expressa sobre hash
  CLI->>DB: rellegir sota lock i revalidar absència d'efectes
  alt elegible i sense evidència d'alta/cobrament incert
    CLI->>DB: UPDATE receipt RECONCILED_ABORTED + resolució
    CLI->>DB: COMMIT
    CLI-->>O: rebut retirat de manera auditada
  else no elegible o estat ambigu
    CLI-->>O: REVIEW_REQUIRED, no mutar ni crear IDPAG
  end
end
```

L'operador no pot declarar un `RECONCILED_ABORTED` si hi ha una alta, intent UC106, sibling o efecte persistent pendent de conciliació. No és un automatització de recompra.

## 7. Contrastes, límits i traça

- **Implementació WEB:** `web/ajax/enviarInscripcio.php`, `enviarInscripcioAfiliat.php`, `enviarInscripcioTaller.php`, `enviarInscripcioPack.php`, `web/DescompteGrup.php`.
- **Serveis:** `Uc107EnrollmentWriteScope`, `Uc107EnrollmentBatchScope`, `Uc107EnrollmentReceipt`, `Uc107ConfirmationRecovery`, `Uc107RecoverySignedProtocol`, `Uc107RecoveryPrivateClient`.
- **Persistència:** `inscripcions`, `uc107_enrollment_receipt`, `course_enrollment_attempt_journal`, `idpag_sequence`, binding UC106 i audit de reemissió.
- **Punts d'acceptació:** `UC107-FIN-01..17` [expressament ajornats](../05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md); migracions, DDL, permisos, identitats Moodle, correu, TPV i PAY no verificats en entorn.

[Cas d'ús](uc-107-detectar-inscripcio-duplicada.md) · [classes](uc-107-classes-actual-final.md) · [activitats](uc-107-activitats-pagines-actual-final.md) · [estats de dades](uc-107-estats-dades-components.md).
