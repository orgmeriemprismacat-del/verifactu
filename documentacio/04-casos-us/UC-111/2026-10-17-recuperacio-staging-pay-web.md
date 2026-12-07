# UC-111 — Consulta HMAC de recuperació de staging WEB→PAY

**Data:** 17/10/2026 · **Propietari:** PR #1018 (receptor PAY/WEB) · **Estat:** DRAFT / NO-GO.

## Necessitat i límits

Una resposta perduda de `POST /api/novice-promotion/stage.php` no acredita que PAY no hagi creat l'operació. La cua WEB de PR #1109 marca `REVIEW_REQUIRED` o preserva `PROCESSING` quan el resultat és incert; no ha de fer un segon POST sense reconciliació. Aquest lot afegeix una consulta HMAC diferenciada de l'alta. **No és un worker activat ni un permís per reintentar.**

## Codi

- `sif/src/Service/NovicePromotionStageRecoveryReader.php` fa consultes de negoci SELECT sobre `commercial_operation`, `discount_validation` i `commercial_operation_party` amb la clau exacta `NOVICE|JASOM|INSCRIPCIO:<id>`. Exigeix `SOURCE_CHANNEL=WEB`, origin `CURS`, producte `JASOM`, operació `ENROLLMENT`, classificació pendent, `DISCOUNT_TYPE=NOVICE_TEACHER`, rol `PARTICIPANT`, claus subjecte/participant iguals, UUID v4 i **una única** combinació vàlida. Si falta aquesta clau però existeix una operació amb el mateix origen i una clau diferent, és **conflicte**, no absència. Dues files o dades inconsistents també són conflicte.
- Si no existeix res, retorna `found=false, ack_eligible=false, manual_review=true` i **no autoritza cap nou POST**. Si la validació ja és `VALIDATED`/`REJECTED` o l'operació ha avançat, retorna `found=true, ack_eligible=false, manual_review=true` **sense UUID**. Només l'operació amb estat `PENDING_VALIDATION` i validació `PENDING` proporciona el parell d'UUID d'operació/validació, `idempotency_reused=true` i `ack_eligible=true`; **això no substitueix la conciliació amb l'outbox/identitat/preu de WEB**.
- `sif/public/api/novice-promotion/recovery.php` és POST HMAC auditat per `InternalApiAuthenticator`, amb **flag independent OFF per defecte** `SIF_NOVICE_STAGE_RECOVERY_ENABLED=1`, cos JSON màxim de 512 bytes, actor signat WEB amb rol inclòs explícitament a `SIF_NOVICE_ENROLLMENT_STAGE_ROLES` i sortida genèrica en error. Només aporta estat: no fa mutacions comercials ni fiscals. L'autenticació canònica sí que registra el `REQUEST_ID` a `internal_api_request` per evitar replays; per tant és read-only **de negoci**, no read-only absolut sobre totes les taules.
- `web/inc/SifNoviceEnrollmentStageClient.php` reutilitza el transport autenticat de `stageCommitted()` per afegir `lookupCommitted()`: HTTPS host PAY exacte per entorn, HMAC de cos i ruta, request ID nou, TLS sense redireccions, 5/10 s de timeout, cap retry cec. El client rebutja respostes incoherents i pot mostrar únicament els estats interns de recuperació. La nova ruta no envia `canonical_party_key`, DNI ni preu fiscal.

## Proves reals d'aquesta preparació

- PHP 8.4.24 local: `sif/tests/run-uc111-stage-recovery-pure.php` → **65 PASS / 0 FAIL** sobre el servei de producció amb PDO sintètic (origen absent, clau incompatible, multiplicitat, propietari discordant, validació passada, errors SQL i replay de la consulta). No accedeix a cap BD real.
- PHP 8.4.24 `-n`: `web/tests/uc111-novice-stage-recovery-client-offline.php` → **42 PASS / 0 FAIL** amb cURL fals, incloent HMAC recalculat, HTTPS/TLS, ruta separada, mode OFF, cos sense dades personals, desconegut/conflictiu, timeout i resposta invàlida.
- `php -l` als **cinc fitxers PHP** (reader, endpoint, client i dos tests) **PASS**.

**PENDENT / NO EXECUTAT:** HMAC real i rol a PAY, connexió MySQL, accés a dades WEB/SIF reals, trasllat del HEAD de #1018 sobre `main`, entorns DEV/PRE/PROD, cURL HTTPS, dues sessions, temps d'espera perdut i operació que canvia entre lectures, integració operator de #1109. També continua pendent la procedència aprovada del `canonical_party_key` d'alumnat i del snapshot fiscal JASOM immutable. **Cap merge, DDL, flag, cron, SMTP, pagament, saldo, factura o desplegament real.**
