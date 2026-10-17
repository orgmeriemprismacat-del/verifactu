# UC-107 · Diagrama de classes ACTUAL / FINAL — codi WEB verificat

**Tall:** \`main@2d96380637cbbe4161d45033ea33ce8bbbc0ec27\` (18/10/2026).  
**ACTUAL històric** = responsabilitats llegades abans d'integrar el nucli, **no** classes inventades per al futur. **FINAL en codi** = classes PHP existents a \`web/inc/\`, no runtime del hosting ni migracions aplicades.

## 1. ACTUAL històric: PHP procedural i detector no transaccional

\`\`\`mermaid
classDiagram
direction LR
class LegacyInscriptionAjax {
  <<procedural PHP>>
  +inscripcioDuplicada()
  +enviarInscripcio()
  +enviarInscripcioAfiliat()
  +enviarInscripcioTaller()
}
class LegacyWebConnection {
  <<WEB mysqli>>
  +query()
  +prepare()
}
class LegacyEnrollmentRows {
  <<WEB inscripcions>>
  +DNI
  +CURS
  +ANY
  +MES
  +INSC_CURS
  +IDPAG
}
LegacyInscriptionAjax ..> LegacyWebConnection : legacy SQL
LegacyWebConnection ..> LegacyEnrollmentRows : consulta/escriu
\`\`\`

Aquest és un **model de responsabilitats procedurals**, no una afirmació de l'existència d'una classe PHP \`LegacyInscriptionAjax\`. L'antic endpoint anònim no garantia locks dins dels POST i ara està retirat (HTTP 410). El dibuix d'origen que posava \`EnrollmentDuplicateDetectionService\` com a futur executor no correspon a cap classe canònica.

## 2. FINAL integrat: mutex, reintents i rebuts individuals

\`\`\`mermaid
classDiagram
direction LR
class Uc107EnrollmentMutex {
  +run(store,identity,persistCallback,timeout) array
  +normalize(identity) array
  +lockName(key,selectedDb) string
}
class Uc107EnrollmentMutexStore {
  <<interface>>
  +databaseScope() string
  +acquire(lock,timeout) bool
  +assertOwned(lock) void
  +hasMatchingEnrollment(key) bool
  +release(lock) void
}
class Uc107EnrollmentConnectionBoundStore {
  <<interface>>
  +assertSameConnection(mysqli) void
}
class Uc107MysqliEnrollmentMutexStore {
  +assertSameConnection(mysqli) void
  +databaseScope() string
  +acquire(lock,timeout) bool
  +assertOwned(lock) void
  +hasMatchingEnrollment(key) bool
  +release(lock) void
}
class Uc107EnrollmentWriteScope {
  +begin(store,identity,timeout,journal,automaticJournal) Uc107EnrollmentWriteScope
  +acquire(store,identity,timeout,journal,automaticJournal) Uc107EnrollmentWriteScope
  +startJournal() void
  +assertOwned() void
  +noteIdpag(idpag) void
  +confirmPersisted(idInsc) void
  +release(error) void
}
class Uc107EnrollmentReceipt {
  +begin(encryptionKey) string
  +start() void
  +startBatch(mysqli,receipts) void
  +assertStartAllowed() void
  +recordIdpag(idpag) void
  +complete(idpag,idInsc,key) string
  +completeComponent(idpag,idInsc) void
  +enrollmentId() int
}
class Uc106EnrollmentAttemptJournal {
  +start(lockKey) string
  +reserved(attemptId,idpag) void
  +persisted(attemptId,lockKey,idInsc) void
  +review(attemptId,errorKind) void
}
class Uc107ConfirmationTokenV2 {
  +issue(idInsc,masterKey,scope) string
  +decode(token,masterKey,scope) int
}
Uc107EnrollmentConnectionBoundStore --|> Uc107EnrollmentMutexStore
Uc107MysqliEnrollmentMutexStore ..|> Uc107EnrollmentConnectionBoundStore
Uc107EnrollmentMutex ..> Uc107EnrollmentMutexStore : lock acadèmic
Uc107EnrollmentWriteScope --> Uc107EnrollmentMutexStore : manté el lock
Uc107EnrollmentWriteScope ..> Uc106EnrollmentAttemptJournal : journal individuals
Uc107EnrollmentReceipt ..> Uc107EnrollmentMutex : clau acadèmica
Uc107EnrollmentReceipt ..> Uc107ConfirmationTokenV2 : V2 individual
Uc107EnrollmentWriteScope ..> Uc107EnrollmentReceipt : invocat pels POST
\`\`\`

**Precisió important:** \`Uc107EnrollmentMutex::run()\` existeix com a helper genèric, però **els cinc escriptors canònics fan servir \`Uc107EnrollmentWriteScope\` o \`Uc107EnrollmentBatchScope\`**, no un servei hipotètic de detecció \`EnrollmentDuplicateDetectionService\`. La comprovació de lock passa per \`Uc107MysqliEnrollmentMutexStore\` i el valor SQL conserva els camps originals.

## 3. FINAL integrat: PACK i GRUP

\`\`\`mermaid
classDiagram
direction LR
class Uc107EnrollmentBatchScope {
  +begin(store,identities) Uc107EnrollmentBatchScope
  +assertOwned() void
  +startReceipts(db,channel,requestKey,payloadHash) void
  +recordIdpag(idpag) void
  +completeReceipt(identity,idInsc) void
  +confirmPersisted(lastId) void
  +release(error) void
}
class Uc107EnrollmentWriteScope {
  +begin(store,identity,timeout,journal,auto) Uc107EnrollmentWriteScope
  +assertOwned() void
  +release(error) void
}
class Uc107EnrollmentReceipt {
  +startBatch(db,receipts) void
  +completeComponent(idpag,idInsc) void
  +recordIdpag(idpag) void
}
class Uc107EnrollmentConnectionBoundStore {
  <<interface>>
  +assertSameConnection(db) void
}
Uc107EnrollmentBatchScope "1" --> "1..*" Uc107EnrollmentWriteScope : locks en ordre fix
Uc107EnrollmentBatchScope "1" --> "1..*" Uc107EnrollmentReceipt : rebut per participant
Uc107EnrollmentBatchScope ..> Uc107EnrollmentConnectionBoundStore : mateixa sessió mysqli
\`\`\`

No hi ha un token COURSE nou per a cada membre del PACK/GRUP. Els \`ID_INSC\` han de ser diferents i el \`IDPAG\` és compartit legítimament; el producte conserva el seu propi contracte de replay.

## 4. FINAL integrat: reemissió V2 i dos canals d'identitat

\`\`\`mermaid
classDiagram
direction LR
class Uc107RecoveryPrivateClient {
  +portal(principal,idInsc) string
  +secretary(actor,roles,idInsc,reference,verified) string
  +staffAuthorized(roles) bool
  +prepare(channel,payload,timestamp,nonce) array
}
class Uc107RecoverySignedProtocol {
  +sign(channel,body,secret,timestamp,nonce) array
  +verify(server,body,now) array
}
class Uc107ConfirmationRecovery {
  +forStudent(db,principal,idInsc,hash) string
  +forSecretary(db,idInsc,actor,roles,ref,verified,hash) string
}
class Uc106VerifiedCampusAccess {
  +assertBoundEnrollment(db,principal,idInsc,forUpdate) array
}
class Uc107ConfirmationTokenV2 {
  +issue(idInsc,masterKey,scope) string
  +decode(token,masterKey,scope) int
}
Uc107RecoveryPrivateClient ..> Uc107RecoverySignedProtocol : HMAC PORTAL/SECRETARIA
Uc107ConfirmationRecovery ..> Uc106VerifiedCampusAccess : només PORTAL, VERIFIED
Uc107ConfirmationRecovery ..> Uc107ConfirmationTokenV2 : emissor únic WEB
\`\`\`

El cURL privat ha de comprovar que **totes** les opcions HTTPS/TLS/timeout/redirect/límit s'han aplicat; el broker WEB revalida HMAC, hostname i flags. La reemissió desa l'**hash** del bearer a \`uc107_confirmation_reissue_audit\` abans de retornar l'URL en fragment. \`params.keyEncriptar\` no s'exporta al portal o a la Intranet. Els lectors de PAY fan servir la validació V2, no una acceptació retroactiva de CBC V1.

## 5. Responsabilitats de persistència per classe

| Element de codi | Llegeix / escriu | Garantia i límit |
| --- | --- | --- |
| \`Uc107MysqliEnrollmentMutexStore\` | WEB \`inscripcions\`, GET_LOCK/IS_USED_LOCK | Només predicat acadèmic \`0/1\`; lock no equival a pagament |
| \`Uc107EnrollmentWriteScope\` | Journal UC106, control del mateix mysqli | Marca intent i confirma persistència; no crea cobrament/factura |
| \`Uc107EnrollmentReceipt\` | WEB \`uc107_enrollment_receipt\` + \`inscripcions\` | REQUEST_HASH, fingerprint, \`STARTED/ID_RESERVED/COMMITTED\` |
| \`Uc107EnrollmentBatchScope\` | Rebuts membres PACK/GRUP | INSERT inicial atòmic, IDs únics, mateix IDPAG i connexió |
| \`Uc107ConfirmationRecovery\` | WEB \`inscripcions\`, binding UC106 i \`uc107_confirmation_reissue_audit\` | V2 de l'ID original, auditoria i recuperació sense nova alta |
| \`Uc107RecoveryPrivateClient\` | Cap BD directament; cURL privat | HMAC de canal, TLS, URL d'origen fixa; no token master WEB |
| \`Uc107DuplicateCandidateClassifier\` | **Model de lectura pur**, no BD | Diagnòstic de candidates; no autoritza inserció/TPV/AEAT |

**No són classes UC-107 integrades:** \`EnrollmentDuplicateDetectionService\` o \`LegacyEnrollmentLookupGateway\` del disseny antic. Tampoc no s'ha traslladat la persistència dels rebuts a \`sif_audit_event\` o \`commercial_operation\`: aquests pertanyen a dominis diferents.

## 6. Contrastos i verificació pendent

Les classes enumerades i signatures dels mètodes estan contrastades contra les fonts \`web/inc/Uc107*.php\` i \`web/inc/Uc106EnrollmentAttemptJournal.php\` de \`main\` del tall indicat. No s'ha executat un diagrama com a aplicació: les migracions, bases de dades reals, rol del portal, permisos de Secretaria i \`UC107-FIN-01..17\` continuen **pendents**.

[Fitxa funcional](../06-fitxes-funcionals/uc-107.md) · [casos d'ús](uc-107-detectar-inscripcio-duplicada.md) · [seqüències](uc-107-sequencies-actual-final.md) · [activitats](uc-107-activitats-pagines-actual-final.md) · [estats i BD](uc-107-estats-dades-components.md).
