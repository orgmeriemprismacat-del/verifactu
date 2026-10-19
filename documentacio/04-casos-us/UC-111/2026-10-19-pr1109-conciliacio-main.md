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
