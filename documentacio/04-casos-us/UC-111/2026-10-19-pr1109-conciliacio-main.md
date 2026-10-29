# UC-111 A111-01 — Conciliació amb main 19/10/2026

**Font main revisada:** `2e896a69ed75921cf65d157b1264f8590341eec5`. **HEAD font PR #1109:** `8ae83b654c763ce845dfecafec8a01b187790a5d`.
**Arxiu preservat:** `archive/uc111-pr1109-before-main-2e896-8ae83b-20261019`.
No s'ha fet merge, deploy, SQL, DDL, FTP, SMTP o activació de flags.

## Comparació i trasllat
La diferència des de `main@ae658a01e82964281ab362dd01c89dd441b589c4` fins al nou main contenia 34 commits i canvis de custòdia documental, decisions i releases d'altres UC. Cap fitxer del manifest de 26 paths de la #1109 hi solapa. El productor `web/ajax/enviarInscripcio.php` a main encara partia del mateix blob `1268f890a1018eb9e694fc6420eb4a186c57c9d9`; es conserva el writer de #1109 `642a15ab8c7aae43bb9aa4b19d578d7ecaa49ff8` i els altres 25 blobs sense copiar `original/` ni `codi-drive/`. Tots els blobs particulars del lot s'han preservat exactament.

## Dependències externes i límits
- #1018: client `web/inc/SifNoviceEnrollmentStageClient.php` (blob `db91b5a17196239670b53f40d73ed09f0285af14`), `stageCommitted(int,string,array)`, PAY `stage.php` i recovery. Continua DRAFT, no és a main. La #1109 injecta un objecte de transport que exigeix `stageCommitted`, sense copiar/activar el client de #1018.
- #915: Secretaria en branca DRAFT; #1046: concessió postpagament en branca; #965/#1044: custòdia/bridge documental en branca. No atribuir funcionalitat integrada.
- #1173 P0 **pendent de codi i decisió**: proveïdor real de persona canònica i preu/fiscalitat immutable JASOM. No substituir per DNI, USUARI Moodle, valor de formulari, hash de l'intent ni instantània de checkout posterior. El selector batch de #1109 continua sense entrada CLI ni execució autoritzada.
- DEC-USOC-JASOM-SALDOS-2026-10-15-01: el saldo promocional només es concedeix després de validació i cobrament íntegre conciliat. DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02 és correspondència de titular acadèmic, no acreditació fiscal de persona.
- Proves **NO EXECUTADES en aquesta reconciliació**: PHP del HEAD nou, MySQL, HMAC HTTP, dues sessions, worker, E2E i hosting. Els 62 PASS de remeses pertanyen al HEAD anterior i no es traslladen automàticament.

**Estat:** desenvolupament de matrícula/outbox/batch en PR; integració de les dependències i font d'autoritat pendents; verificació i deploy ajornats; UC-111 global NO ACABADA.

## 19/10/2026 — vista de recuperació WEB↔PAY sense cap mutació

**Increment nou en la mateixa PR #1109** (sobre `main@2e896a69ed75921cf65d157b1264f8590341eec5`):

- `web/inc/Uc111JasomStageRecoveryPreview.php` — blob `626bbef814f80ed9402e4e00b149f78f3df97c73`. Classe inerta sense entrypoint: exigeix PHP CLI, `SIF_ENV=test|development` i `SIF_NOVICE_STAGE_RECOVERY_ENABLED=1` (OFF per defecte). Constructor tipat amb `SifNoviceEnrollmentStageClient` **de #1018**, encara DRAFT/no main. No s'importa ni se'n duplica el codi.
- `web/tests/uc111_jasom_recovery_preview_fake_mysqli.php` — blob `0a5aa44d4fafe5af8fc7f36cd3fb8c997ff4270f`. Nou runner offline amb `mysqli` i transport PAY sintètics.

**Flux real del nou servei:** SELECT preparat per clau `UC111|JASOM|INSCRIPCIO:{ID}` a WEB (`LIMIT 2`), una única fila amb kind/event/ID i coherència `STATUS`/`CLAIM_TOKEN`/`ACK_RESOURCE_UUID`; una sola consulta signada `lookupCommitted(ID_INSC)` del client #1018; segon SELECT WEB i contrast de l'estat tècnic; `Uc111JasomStageRecoveryAssessment::classify` de #1109. El retorn té **només** `classification` i `manual_review`, sense UUID, DNI, nom, preu ni excepcions remotes. Una diferència d'estat entre lectures, font o resposta PAY no fiable retorna codi d'error estable **sense ACK, claim, reenviament ni modificació de dades**. `ALREADY_ACKNOWLEDGED_NO_ACTION` només és classificable quan WEB ja tenia ACK que correspon a PAY; no és una autorització per crear-ne un.

**Proves executades al perímetre local**: PHP CLI 8.4.24 `php -n -l` als dos fitxers nous **2/2 PASS** i `php -n web/tests/uc111_jasom_recovery_preview_fake_mysqli.php` **60 PASS / 0 FAIL**. Els dos fitxers nous locals coincideixen byte a byte amb els blobs publicats (git hash-object); per executar el runner local es va usar una còpia de treball del classificador existent `Uc111JasomStageRecoveryAssessment` de la #1109, no se n'ha acreditat identitat de blob en la còpia local. El checkout GitHub fa `require_once` del fitxer canònic preexistent. **NO EXECUTAT:** client cURL/HMAC real de #1018, MySQL, dues connexions, proveïdor persona/preu #1173, operativa privada, E2E, CI acreditada o hosting.

**Abast pendent:** aquesta peça és *preview de recuperació*, no un CLI operatiu i no resol el reconeixement manual d'una operació existent després d'un timeout, que requereix autoritat de persona/preu i un procediment separat abans de qualsevol ACK. El processament batch nou continua OFF; no activem flags ni fem merge, DDL, FTP o desplegament. La UC-111 completa és **PARCIAL/NO-GO**. Els antecedents d'estat de la reconciliació conservats més amunt són una fotografia anterior a aquest increment.

## 20/10/2026 — Correcció real de l'UUID i demostració de procedència abans de consultar PAY

**Main de contrast:** `2e896a69ed75921cf65d157b1264f8590341eec5`; **PR propietària #1109**, encara DRAFT/sense merge. Decisions de negoci i fiscalitat sense canvis; la font autoritativa de persona/snapshot fiscal continua pendent a [#1173](https://github.com/orgmeriemprismacat-del/verifactu/issues/1173). Aquest increment només afecta **recuperació de staging**, no atorgament de saldo, cobrament ni facturació.

### 1. Defecte de codi reproduït i corregit

`Uc111JasomStageRecoveryAssessment::uuid()` (blob anterior `757aae0e404283ec7b715d636790a485f75a1cb5`) exigia erròniament **tres** caràcters al tercer grup de l'UUID. Un UUIDv4 real com `a981d09c-f820-4f54-93aa-e33a17ab2012` no hi entrava i una resposta PAY correcta es rebutjava abans de classificar-la. **Corregit** a tercer grup `4[0-9a-f]{3}`, coherent amb el client de #1018 i la validació de `Uc111JasomStageRecoveryPreview`. Blob nou `543e29595194ccf69d9883431f8480402995ac00`. Proves afegides al runner `web/tests/uc111_jasom_stage_recovery_assessment_offline.php`, blob `f0e6d6a91f8359b20b84e71c0b8c89e24fbb9548`: UUIDv4 acceptat; UUIDv1, tercer grup curt/llarg i variant no vàlida rebutjats.

### 2. Defecte de seguretat/coherència corregit a la vista read-only

Abans, `Uc111JasomStageRecoveryPreview::readWebState()` consultava exclusivament sis camps de `web_sif_integration_outbox`; podia retornar `ALREADY_ACKNOWLEDGED_NO_ACTION` davant de fila amb UUID PAY idèntic però **sense acreditació del vincle amb la matrícula i el rebut acadèmic**. No autoritzava una escriptura, però era una classificació d'estat amb procedència insuficient.

El servei, ara blob `132a7338a68a936b0ccdf0e88740935bfc276be0`, consulta per `ID_INSC` i clau d'idempotència amb JOIN **`inscripcions` + `recent_titulat` + `uc107_enrollment_receipt`**, comprova les quatre taules InnoDB i exigeix **una única fila**. `validateEvidence()` verifica:
- `SOURCE_KIND=INSCRIPCIO`, `SOURCE_ID` canònic, `EVENT_KIND=NOVICE_JASOM_STAGE_REQUESTED`, estat i consistència ACK/claim;
- matrícula `CURS=JASOM`, `recent_titulat.VALIDAT` cru i canònic 0/1/2 (permet consulta de recuperació després que Secretaria hagi decidit, sense tornar-la a decidir);
- rebut UC-107 `CHANNEL=CURS`, `STATUS=COMMITTED`, mateix `IDPAG` enter positiu i canònic;
- `SNAPSHOT_SHA256=SHA256('uc111:stage-intent:v1|' + ID_INSC + '|' + IDPAG)` com a **petjada d'intent**, **mai** com a snapshot fiscal autoritzat; `ATTEMPTS` canònic 0–5, amb mínim 1 per `PROCESSING`/`ACKNOWLEDGED`.
- repeteix el JOIN després de l'únic lookup signat PAY i compara també fingerprint, IDPAG, estat docent i nombre d'intents. Qualsevol anomalia impedeix classificació favorable, amb errors genèrics, **sense un segon POST, ACK, canvi de cua, SMTP o moviment de saldo**.

**Front #1018:** `SifNoviceEnrollmentStageClient::lookupCommitted()` continua en PR DRAFT independent; aquest lector només exigeix la classe real per injecció de tipus. No s'ha copiat o fusionat cap component d'aquesta PR. La lectura de la procedència WEB **no certifica identitat personal global ni dades fiscals**; tampoc estableix una transacció distribuïda entre dues BD: queden les carreres entre lectures i les comprovacions de PAY/MySQL/E2E.

### 3. Regressions publicades i execució nativa delimitada

| Font exacta a #1109 | SHA blob | Execució |
|---|---|---|
| `web/inc/Uc111JasomStageRecoveryAssessment.php` | `543e29595194ccf69d9883431f8480402995ac00` | PHP lint PASS |
| `web/tests/uc111_jasom_stage_recovery_assessment_offline.php` | `f0e6d6a91f8359b20b84e71c0b8c89e24fbb9548` | **36 PASS / 0 FAIL** |
| `web/inc/Uc111JasomStageRecoveryPreview.php` | `132a7338a68a936b0ccdf0e88740935bfc276be0` | PHP lint PASS |
| `web/tests/uc111_jasom_recovery_preview_fake_mysqli.php` | `66de251d588203eb11fa19a306f8e4f8c8bc68e4` | **60 PASS / 0 FAIL** |
| `web/tests/uc111_jasom_recovery_origin_fake_mysqli.php` | `f8fba9dcaa0c424999f027e8e7ae99376186a816` | **69 PASS / 0 FAIL** |

**PHP CLI 8.4.24 `php -n`**, execució dels tres runners exactes, 165/165 comprovacions offline PASS, 5/5 lints PASS. `git hash-object` de les cinc fonts executades = mateix SHA que els blobs de GitHub; no es reinterpreten PASS històrics. En el test integrat **`mysqli` és un simulador determinista i PAY és un stub**, no cURL/HMAC/HTTP ni MySQL real. Prova nova: remesa incoherent, matrícula no JASOM, validació docent corrupta, rebut UC107 absent/amb IDPAG divergent, petjada esbiaixada, intents invàlids, canvi de decisió/intents després de PAY, lectures duplicades, errors SQL i falta de xarxa; prova antiga de 60 casos preservada i adaptada als 14 camps del JOIN.

**NO EXECUTAT / NO ACREDITAT:** suites globals, CI amb passos realment executats, MySQL8 dues sessions i nivell d'aïllament real, HTTPS/HMAC de #1018, retenció, entorns WEB/PAY, dades personals, flux Secretaria→concessió, DDL, desplegament. No s'ha activat cap flag, fet merge, FTP, SMTP, Redsys ni AEAT. Estat: **IMPLEMENTAT en PR #1109; PROVAT offline dins l'abast; VERIFICAT E2E NO; DESPLEGAT NO; UC-111 global PARCIAL / NO-GO**. Aquest increment **SUPERa PARCIALMENT** el contracte anterior de lectura només de la cua, sense eliminar-ne l'històric.

## Continuació 20/10/2026 — UC107 replay / coherència de l'outbox JASOM

**Main fixat:** `2e896a69ed75921cf65d157b1264f8590341eec5` (sense incorporació de #1109). **Canvi propietari:** només #1109, no #1018/#915 ni original/codi-drive. Governança i regla `DEC-USOC-JASOM-SALDOS-2026-10-15-01` intactes: decisió Secretaria ≠ concessió de saldo, grant després del cobrament íntegre conciliat.

**Defecte executiu detectat:** el replay del rebut UC107 per a una sol·licitud JASOM novell invocava `Uc111JasomStageOutbox::assertReplayQueued()`, però el SELECT de cinc columnes de la cua només contrastava `SOURCE_KIND`, `SOURCE_ID`, `EVENT_KIND`, `STATUS` i `ACK_RESOURCE_UUID`. Es podia retornar el token acadèmic d'un replay malgrat una petjada incompatible amb l'IDPAG real, un rebut UC107 no concordant, un estat `PROCESSING` sense claim, o un `ACKNOWLEDGED` sense intents/propietat verificables. Això no emetia una factura, però ocultava una incoherència operativa que necessita revisió, no un replay aparentment correcte.

**Codi publicat:**
- `web/inc/Uc111JasomStageOutbox.php`: blob anterior `cda8a850a28842245c9847a65491810953a5e0ea`, nou `f3de0c4cd76699795a5522b3ad9e468088b5d939`.
- `web/tests/uc111_jasom_stage_outbox_fake_mysqli.php`: blob anterior `96b1d78c17e7fdd0e3eb9840d40ed848a6a7ddc2`, nou `420b4b9e9468880ccce620687e5d5b82e34de14a`.

**Nou contracte de lectura de replay, sense mutació:** el SELECT SQL preparat `(ID_INSC, IDEMPOTENCY_KEY)` uneix `web_sif_integration_outbox`, `inscripcions`, `recent_titulat` i `uc107_enrollment_receipt`; exigeix quatre taules InnoDB i cardinalitat exactament una. Comprova JASOM, inscripció acadèmica activa (0/1), `VALIDAT` cru canònic 0/1/2 (una validació/denegació posterior **no** invalida un rebut acadèmic existent), `CHANNEL=CURS`, `STATUS=COMMITTED` i IDPAG positiu idèntic al rebut. La petjada de la cua ha de ser exactament `SHA256('uc111:stage-intent:v1|' + ID_INSC + '|' + IDPAG)`, que **no** és una foto de preu/tax. L'estat `PENDING` exigeix claim/ACK nuls i menys de cinc intents; `PROCESSING` exigeix claim UUIDv4 i intents 1–5; `ACKNOWLEDGED` exigeix ACK UUIDv4, claim nul i intents 1–5. Qualsevol altre estat (`REVIEW_REQUIRED`, `FAILED`, corrupció, duplicat o manca de fila) exigeix revisió abans de retornar el token UC107. No hi ha POST PAY, reparació automàtica de cues, nova matrícula, SMTP ni canvi fiscal.

**Tests de regressió incorporats**, al mateix runner fake-mysqli de #1109: casos positius PENDING, PROCESSING, ACKNOWLEDGED, VALIDAT 0/1/2, i denegació de curs equivocat, rebut no COMMITTED, IDPAG compartit/malformat, hash fals, estats corruptes, claims nuls, UUID invàlids, límit d'intents, duplicats i fallades de consulta. El runner comprova també ordre de paràmetres `is` i les unions SQL. **Encara NO EXECUTAT nativament en aquesta passada sobre un checkout dels blobs nous**; per tant, **NO es declara PASS** del runner reescrit. La revisió estàtica de fonts/blobs via GitHub és l'única evidència nova disponible fins a executar-lo; els PASS previs pertanyen al HEAD anterior.

**Pendent inalterat de desenvolupament:** #1173 proveïdor autoritatiu de persona i snapshot fiscal real (absent), #1018 client HMAC en PR separada, entrada CLI/worker real, #915 Secretaria i #1046 grant. Aquest reforç no acredita entorn MySQL, nivells d'aïllament, dues connexions, HTTP HMAC/TLS, hosting ni E2E. **Documentat i implementat EN PR, PROVAT nativament en aquest HEAD: NO, VERIFICAT entorn: NO, DESPLEGAT: NO**. No merge, DDL, FTP, activació de flags o execució amb dades reals. **UC-111 global PARCIAL / NO-GO.**
