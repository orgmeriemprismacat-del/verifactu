# UC-015 — validació de forma del POST i avisos d'alta (18/10/2026)

**Abast:** codi propi de l'alta PACK i l'idempotència acadèmica RID/RH1, sense modificar la confirmació fiscal, `PackPaymentGate`, el worker SIF, el manifest PAY, `original/` ni `codi-drive/`. **Canvi executable en [PR #1138](https://github.com/orgmeriemprismacat-del/verifactu/pull/1138), DRAFT i no integrat a main.** Referència principal: [dossier 37](37-repartiment-exacte-i-notificacions-postcommit-2026-10-18.md); aquest és un increment, no una nova decisió fiscal.

## Regles i decisions vigents

- `DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01`: IDPAG de comptador persistent WEB, els **tres SMTP interns de recuperació previs als INSERT** es conserven. No es restaura `MAX(IDPAG)+1`, ni s'allibera una matrícula ja confirmada per una fallada auxiliar.
- `DEC-FRAC-2026-10-11-01..06` i `DEC-INT-PACK-GRUP-2026-10-12-01`: preu original/descompte/net en cèntims, i cobertura fiscal governada per SIF. La factura única general de #240 continua **SUPERADA PER** la decisió de cobertura.
- `UC-107`: la mateixa alta no canvia de fingerprint material sense conflicte i un nou REQUEST_ID amb la mateixa matrícula acadèmica ha de respectar els locks i rebuts existents. El nou helper no genera ni modifica IDPAG, `inscripcions`, `requestId`, `RH1` ni documents.

## Defecte POST i correcció

**Origen (main):** `web/ajax/enviarInscripcioPack.php@2a9199efa57bdeca8ddc9ebe7b03cbd95f59d3e5`, funcions `uc015PackRequestPayload`/`uc015PackRequestHash`. L'expressió `trim((string) ($request[$field] ?? ''))` convertia un valor de forma array en la cadena ambigua `Array` amb warning PHP. Dos arrays diferents obtenien el mateix valor de camp al fingerprint; aquest tractament tampoc distingia explícitament l'entrada malformada abans de reservar recursos.

**Candidata #1138:**
- `web/inc/PackEnrollmentRequestFingerprint.php@7752a841766dbedbe59a71321e6ffc7ad95a9de4`: exactament els 19 camps històrics, `trim`, normalització `CRLF/CR → LF`, `ksort`, el mateix `json_encode(JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION)`, i `sha256`. Mateix hash **byte a byte** per a totes les entrades escalars vàlides.
- Arrays, objectes i dades amb codificació JSON invàlida → excepció tipificada `422`, abans d'obrir `ConnexioBBDDSTMT`, abans de bloquejos, reserva d'IDPAG, qualsevol SMTP o escriptura WEB. Ni els camps ni els secrets es mostren en l'error.
- La signatura de les funcions procedimentals originals continua present com a wrapper perquè cap consumidor intern canviï d'API. La comprovació del `REQUEST_ID` UUID v4, els locks `Uc107EnrollmentBatchScope` i el replay sobre les files `RID/RH1` es mantenen.
- No s'ha canviat la regla de negoci del fingerprint: el `requestId` no és un camp comercial inclòs en la seva entrada; si l'intent és el mateix, el fingerprint continua lligat al mateix conjunt de dades.

## Ordre correcte dels correus

**SUPERADA PARCIALMENT** l'ordenació inicial del dossier 37: els tres avisos **postcommit** ara es preparen i s'intenten enviar **immediatament després del commit i de retornar el token**, abans de les operacions auxiliars `mailing` i `poblacions`. Els tres correus de recuperació **pre-INSERT** continuen al seu lloc, d'acord amb DEC-IDPAG. Les credencials i la identitat d'emissor dels avisos postcommit es reutilitzen de les lectures preparatòries autoritzades, sense una segona consulta auxiliar que pogués fallar abans de notificar.

El transport injectat `PackEnrollmentPostCommitMailer` continua amb gestió independent de cada avís i error sense PII; **no** és un outbox durable. Si el procés mor després del commit i abans de l'SMTP, la recuperació fiable continua sent una dependència oberta de notificacions, no resolta per aquest lot.

## Proves executades i classificació

**Natives PHP 8.4.24 locals, fitxers exactes GitHub verificats per SHA Git blob:**

- `php -l` de `PackEnrollmentRequestFingerprint.php` i `uc015_pack_request_fingerprint_no_db.php`: **PASS**.
- `php web/tests/uc015_pack_request_fingerprint_no_db.php`: **2.024 PASS / 0 FAIL**, inclosos 2.000 vectors deterministes diferenciats del hash legacy, sis fixtures d'equivalència, negatives d'array/objecte/UTF-8 i canonicalització.
- Mateixa prova amb `php -n`: **2.024 PASS / 0 FAIL**.
- Suites prèvies de la mateixa candidata reexecutades localment (no BD): HMAC 22/22, preu 44/44, propietats de distribució 10.000/10.000, SMTP postcommit 20/20, també sota `php -n`.

**Revisió estàtica:** punt de crida del fingerprint anterior a connexió WEB, preparació del preu abans d'IDPAG, tres mails previs al `INSERT`, tres confirmacions postcommit abans de tasques auxiliars; noms, imports i destinataris del lot exactes.

**NO EXECUTAT:** `php -l` de tot el writer PHP actualitzat, peticions HTTP al writer, MySQL 8/dues connexions i tancament/rollback real, execució del job Actions amb passos, enviament SMTP físic, Redsys, retorn per intent, PDF/QR/AEAT, DEV/PRE/PROD, `--require-complete` o qualsevol desplegament. Els errors de GitHub Actions amb `steps=[]` no són proves PHP fallides.

## Dependències i propietat

- `web/ajax/enviarInscripcioPack.php`: adaptat a la PR #1138; resta d'UC107/journal existent preservat.
- `sif/config/pay-domain-deployment.json`: **propietat #1099, no editat**. Ha d'incloure **tres** helpers canònics `inc/PackEnrollmentMoneyAllocator.php`, `inc/PackEnrollmentPostCommitMailer.php`, `inc/PackEnrollmentRequestFingerprint.php` a `webRuntimeFiles` abans de qualificar qualsevol paquet PAY. [Handoff versió 3](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099#issuecomment-6243320804).
- `web/inc/PackPaymentGate.php`: **propietat #1099, no editat**. Manté pendent el defecte de reconstrucció del descompte a partir del percentatge informatiu: [reproducció 0,02 €](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099#issuecomment-6243114827).
- `sif/src/Service/RedsysPackPaymentIntentService.php` i multi-receptor F-01: **propietat #856**, manca encara l'executor legítim N F1/1 CHARGE i validació fiscal. No s'ha obert un segon executor.

**Estat final:** codi del writer **IMPLEMENTAT EN BRANCA**, regressions pures PHP **PASS**, però integració entre PAY–WEB–SIF i E2E **NO VERIFICATS**, desplegament **NO** i la UC-015 **encara no tancada**.


## Continuació — recuperació postcommit del rebut acadèmic UC-107 (18/10/2026)

**Defecte revalidat en el writer canònic i en la candidata:** `$connexio->commitTransaction()` precedeix `$uc107Batch->confirmPersisted($idInserit)`, i només després es fixa `$uc107Acknowledged=true`. Una excepció de `confirmPersisted` quan la BD ja ha confirmat les N files entrava al `catch` per la condició `$uc107Attempted && !$uc107Acknowledged`, que suggeria que la inscripció no s'havia confirmat, encara que la transacció ja fos persistent.

**Correcció en `web/ajax/enviarInscripcioPack.php@f7d3c509ea83181e36407dbff864027ce6e7154e`:** es classifica **abans** aquest cas com a `$packEnrollmentCommitted && !$uc107Acknowledged`; registra `UC015_PACK_COMMITTED_RECEIPT_REVIEW` sense dades personals ni secrets i retorna HTTP 409 amb indicació inequívoca que la inscripció **ja està registrada però necessita verificació de secretaria abans de repetir-la**. No es força rollback, no es crea segon IDPAG, no es genera una segona matrícula, no s'emet cap factura ni es dona per conciliat el rebut UC107. Si el `commit` no s'havia produït, continua el tractament d'error anterior i el cleanup. La generació normal del token d'alta només passa quan `confirmPersisted` no ha fallat.

També es valida `requestId` amb `is_string` abans de `trim`; una array no genera l'avís PHP «Array to string conversion», i el UUID malformat obté el mateix 422 de forma controlada.

**Proves:** 11 comprovacions estàtiques executades contra el blob real (ordre de commit/ACK, mail després de commit, mail abans d'auxiliars, 3 SMTP interns i tipus exactes mysqli) PASS. El contracte source-only `web/tests/uc015_pack_enrollment_writer_contract.cjs` inclou ara la precedència de la branca de recuperació. **NO EXECUTAT:** lint PHP de tot el writer, HTTP real amb ACK injectat, MySQL, journal UC107 ni concurrència; el comportament només queda verificat per traça de font, no per una prova E2E.

**Límit:** no es resol automàticament una inconsistència acadèmica postcommit ni es promet un token quan falla l'ACK. L'operació passa a revisió de secretaria i exigeix comprovació del journal abans de qualsevol reintenció.


## Continuació — COMMIT de MySQL amb resultat incert

La crida de `commitTransaction()` pot llençar una excepció si es perd la connexió quan la confirmació està en trànsit. La resposta d'error no és prova que la BD hagi desfet les files: un segon alta/IDPAG automàtic seria insegur. **Implementació candidata `web/ajax/enviarInscripcioPack.php@f55357e2bf459a2222b07f82e59834aed9bfeecf`:** marca `packCommitAttempted=true` immediatament abans de cridar MySQL; si s'ha intentat `COMMIT` i la confirmació local no s'ha acreditat, classifica la resposta com a **resultat desconegut**, amb codi d'auditoria `UC015_PACK_COMMIT_OUTCOME_UNKNOWN`, HTTP 409 i indicació expressa de consultar secretaria abans de repetir. No inventa un rollback completat ni un cobrament, no reutilitza nou IDPAG, i deixa les recuperacions efectives a la conciliació del journal/BD.

**Prioritat de la recuperació:** (1) COMMIT acreditat però ACK UC107 pendent → `UC015_PACK_COMMITTED_RECEIPT_REVIEW`; (2) COMMIT intentat amb desenllaç desconegut → `UC015_PACK_COMMIT_OUTCOME_UNKNOWN`; (3) error anterior al commit → rollback/local guard i missatge habitual. Les fallades auxiliars després del commit no desfan l'alta. Aquesta és una classificació defensiva de l'estat, **no** una reconciliació automàtica ni una aprovació per reintentar banc/SMTP.

**Proves:** estructurals de font actualitzades (`web/tests/uc015_pack_enrollment_writer_contract.cjs`), sense alterar els tests natius 22/44/10.000/20/2.024. **NO EXECUTAT**: interrupció de connexió MySQL en el commit de múltiples files, dos processos concurrents ni HTTP real; no atribuir un PASS d'entorn a aquest mecanisme.
