# UC-074 → UC-075/UC-076 · Contracte d'aprovació de registres fiscals

**Data:** 24/10/2026. **Base revisada:** `main@175bb506144a2b13223f310a83e5a79e8eb4536f`. **Branca:** `feat/uc074-fiscal-record-approval-boundary-20261024`. **Estat:** IMPLEMENTACIÓ EN BRANCA / NO-GO runtime i desplegament.

## Decisions canòniques que preserva el lot

El registre de decisions (18/06/2026) ja va aprovar substituir l'antiga opció «anul·lar factura» per una classificació basada en **la causa real**; la documentació AEAT canònica de 10/10 diferencia factura rectificativa, `RegistroAnulacion`, `RegistroAlta` de subsanació i recuperació de transport. Els rols funcionals que poden aprovar classificacions ordinàries són Secretaria, Gestió i Facturació, segons decisió expressa del 24/10 incorporada **només a la PR #1296** fins que es reconcilïi a `main`.

Aquesta candidata **no aprova nous motius**. `FiscalRecordUc074ApprovalService` exigeix llista de causes aprovades explícitament **per tipus de registre**; si és buida o no inclou la causa, rebutja. Tampoc no dedueix `ANULACIO` d'una baixa ni `SUBSANACIO` d'un error econòmic. Les modalitats AEAT existents les valida `FiscalRecordPayloadBuilder` i `FiscalRecordTransitionValidator`.

## Recorregut real proposat (no exposat per HTTP)

1. Un actor autenticat i autoritzat amb `InternalFiscalRecordApprovalScopeResolver` proposa `ANULACIO` o `SUBSANACIO`, l'entrada completa i la justificació. El productor exigeix política i entorn server-owned, causa explicitada, evidència jurídica/fàctica i una `approval_request_id` estable.
2. `FiscalRecordUc074ApprovalService::approve()` adquireix el lock funcional UC074, consulta l'original i l'últim registre fiscal amb `FOR UPDATE`, llegeix la cua AEAT, construeix l'entrada fiscal, comprova la transició i guarda un `FISCAL_CORRECTION_CLASSIFIED` amb `decision=REGISTER_CANCELLATION` o `REGISTER_SUBSANATION` a `sif_audit_event`, sense afegir registres fiscals ni pagaments.
3. La classificació congela `source_fingerprint`, `request_fingerprint`, `record_type`, `record_mode`, `source_fiscal_order`, estat AEAT, cua/ATTEMPTS, entorn, versió de política i evidència humana. Reintents equivalents recuperen el mateix `UUID_EVENT`. Una reutilització de clau amb dades diferents és conflicte 409.
4. Per executar, `FiscalRecordService::createApprovedCancellationByUuid()` o `createApprovedSubsanationByUuid()` rep l'UUID d'aprovació **separat** del payload d'entrada. Dins la **mateixa transacció** del motor fiscal existent, torna a bloquejar factura i registre anterior i comprova l'esdeveniment UC074, tipus/mode/motiu, factura, entorn, política, fingerprints, estat AEAT/cua/ATTEMPTS i actor autoritzat abans de generar res.
5. L'escriptura continua al **mateix** `FiscalRecordRepository` (hash/cadena/cua AEAT i `ESTAT_FACTURA=CANCELLED` si és anul·lació). El nou registre conserva `uc074_classification_event_uuid` com a enllaç explícit immutable. Idempotència exacta reutilitza el registre existent, sense nova cadena, petició AEAT o cobrament.

**Important:** les API aprovades s'han afegit al servei existent de forma **additiva**. Els mètodes locals CLI històrics `createCancellationByUuid` i `createSubsanationByUuid` no han estat eliminats ni transformats per aquest lot per no trencar proves i eines existents. `process-fiscal-record.php` continua rebutjant PRODUCTION per defecte. Aquest lot **no imposa encara** la prova UC074 a tots els possibles callers històrics: cal inventari i cutover de les entrades abans del GO, especialment en entorns amb dades reals.

## Fitxers canviats

- `sif/src/Service/FiscalRecordUc074Fingerprint.php` — hash exacte del tipus i de les dades de negoci; exclou metadades server-owned i UUID de classificació.
- `sif/src/Service/InternalFiscalRecordApprovalScopeResolver.php` — rols humanament aprovats, explícits, separats de l'execució UC005 i de l'enviament AEAT.
- `sif/src/Service/FiscalRecordUc074ApprovalService.php` — productor humà auditat, idempotència, lock, política/causes, preflight de la transició.
- `sif/src/Service/FiscalRecordUc074EvidenceGuard.php` — resol aprovació `sif_audit_event` dins la transacció del writer i prova contra dades SIF de servidor.
- `sif/src/Service/FiscalRecordService.php` — dues entrades aprovades, guard amb originals bloquejades i referència d'auditoria en el registre; reutilitza la implementació fiscal existent.
- `sif/tests/run-uc074-fiscal-record-approval-no-db.php` — 11 escenaris purs: fingerprints, canvis de motiu/mode, tres rols, rols falsificats i scope separat.
- `sif/tests/Integration/FiscalRecordUc074BoundaryTest.php` — set escenaris MySQL: aprovació i reús d'anul·lació, fingerprint canviat, tipus incorrecte, original mutat, subsanació d'alta rebutjada, intent de reutilitzar un registre legacy sense UUID d'aprovació i servei no configurat.
- `sif/tests/run-uc074-record-approval-mysql.php` — runner exclusivament opt-in amb `SIF_ENV=test`, `SIF_UC074_ALLOW_DESTRUCTIVE_TESTS=1`, DSN MySQL localhost `sif_test*` i lock de suite.

El repositori fiscal compartit `FiscalRecordRepository::findQueuedResult()` té ara un cinquè argument opcional `approvedEventUuid`: quan la petició prové del circuit UC-074, només reutilitza un registre si el `PAYLOAD_JSON` immutable conté el **mateix** `uc074_classification_event_uuid`. No es confon un resultat legacy que contingui textualment l'UUID dins del hash amb un registre aprovat.

No s'ha escrit a `original/`, `codi-drive/`, configuració d'entorn real, flags ni dades. Les PR #1296 i #1313 continuen independents; aquest lot no modifica `classify-correction.php`, `rectify.php` ni `sif/config/sif.php` perquè ja són propietat de les candidates anteriors.

## Proves, errors i recuperació

- **Revisió estàtica:** la verificació UC074 es troba després de relectura bloquejada de factura/registre i abans de `FiscalRecordRepository::create`; la transició AEAT existent es conserva; el mode i la cua s'obtenen del SIF; no hi ha nou writer fiscal.
- **Proves PHP/MySQL de la branca:** preparades però **NO EXECUTADES** en un checkout integral. El runner MySQL és destructiu (migracions/seed/TRUNCATE via `TestDatabase::fresh`) i requereix autorització d'un esquema de proves local aïllat.
- **NO EXECUTAT:** `php -l` de tots els PHP d'aquest HEAD, suite pura, suites UC075/076 originals, concurrència de dos processos, fallada SQL/rollback, HMAC/HTTP/UI, validació de la causa real, reintents AEAT, PRE/PROD, PDF/QR i comunicacions.
- Una aprovació absent, d'una altra factura, d'un altre tipus o mode, d'un altre entorn, amb política o font obsoleta, o sense rol/justificació provoca denegació abans del writer. Un ACK perdut després de registre existent es recupera per la mateixa clau/payload; no relança una operació fiscal diferent.

## Dependències obligatòries abans de dir UC-074 completada

1. Reconciliar el guard de política de l'altra via de rectificatives (#1296) i el productor `NO_FISCAL_EFFECT` (#1313) sense conflictes de fitxers ni permisos.
2. Integrar una entrada autenticada HMAC i una pantalla del front propietari per fer servir **l'aprovació de registres**, amb `write_roles` de SECRETARIA/GESTIO/FACTURACIO reals i gate OFF fins a validació. No s'exposa una API nova en aquest lot.
3. Auditar i adaptar totes les entrades UC075/076 encara accessibles (especialment scripts CLI) per impedir l'execució sense aprovació quan arribi el cutover; no assumir que l'existència de les noves funcions ja cobreix tots els callers.
4. Executar proves MySQL8, concurrència, AEAT TEST i validar legalment les causes i modalitats abans de qualsevol activació. L'«anul·lació de factura» de la intranet és un front de pantalla separat; NO tornar als AJAX GET mutadors.

**No merge, FTP, DDL/migració, activació de flags o desplegament. Estat global UC074: PARCIAL / NO-GO.**

## Revisió estàtica final del lot

Les comprovacions sobre els blobs exactes GitHub de la branca han resultat **23 PASS / 0 FAIL ESTÀTICS**: presència de les dues entrades aprovades, guard dins la transacció i abans del writer, `FOR UPDATE`, identitat/rol/política, fingerprints d'origen i petició, estat AEAT/cua, referència explícita UC074 al registre immutable, protecció del replay, preflight AEAT existent i runner MySQL opt-in. Aquests són controls de codi **no** tests PHP executats; la sintaxi PHP, MySQL i HTTP encara resten **NO EXECUTATS**. [Evidència estàtica](../../../documentacio/05-proves-i-evidencies/UC-074/2026-10-24-record-approval-static.md).


## Addenda 24/10 · API signada, configuració segregada i estat actual

**SUPERADA PARCIALMENT per aquesta addenda** l'afirmació anterior «No s'exposa una API nova en aquest lot»: s'ha implementat la ruta `POST /api/factures/fiscal-record-correction.php` amb dues accions `approve_record` i `execute_record`. En tots dos casos l'actor s'autentica per HMAC; els rols d'aprovar i executar i els gates són independents, per defecte OFF. [Contracte actual](2026-10-24-04-api-registres-signada.md).

**Subsanació HTTP NO-GO deliberat:** manca un resolver autoritatiu que construeixi els `corrected_fields` internament; `SUBSANACIO` és refusada (503) pel parser signat. El servei intern de UC075/076 només és un contracte preparatori; no es publica una via AEAT nativa controlable des de navegador.

**Sense solapament de configuració amb PR #1313:** la configuració d'aquest lot es troba a `sif/config/uc074-fiscal-record.php`. El fitxer compartit `sif/config/sif.php` conserva el blob de main `0d258c927044dcd265a0d4a4af2aa2524963d4bc`; la nova ruta utilitza l'HMAC amb la ruta signada definida al fitxer dedicat.

**PHP realment executat en local:** 15/15 proves del runner HTTP pur, 5/5 lints exactes de classes, runner, endpoint i config, i verificació que tots els flags continuen desactivats. No MySQL, HTTP/HMAC, AEAT TEST ni E2E. [Evidència](../../../documentacio/05-proves-i-evidencies/UC-074/2026-10-24-record-http-no-db.md).
