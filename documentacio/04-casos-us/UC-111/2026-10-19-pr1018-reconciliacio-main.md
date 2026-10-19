# UC-111 — PR #1018: consolidació selectiva amb main (19/10/2026)

**Font revisada:** `065f9be966fa115570e88a4e1165b5c67b7ec13c` · **main de contrast:** `2e896a69ed75921cf65d157b1264f8590341eec5` (arbre `12cc1e74e4843dcc7f6fd946b56f555fb83e7342`) · **base històrica comuna:** `055e37d75ff5981290f998a5560f0a9eaeb0a670`.

**Estat: candidata DRAFT, OFF/NO-GO.** És la reconciliació de codi, no un merge a main. No canvia fiscalitat, envia SMTP, executa SQL/DDL, migra BD, publica FTP, desplega ni activa flags.

## Governança i decisions

Revisats `AGENTS.md`, `registre-decisions.md`, el protocol DEC-GOV-2026-10-11-01, `README.md` i els dossiers UC-111. Contractes:
- `DEC-USOC-JASOM-SALDOS-2026-10-15-01` **ACORDADA**: aprovar una titulació no concedeix saldo; només JASOM íntegrament facturat i conciliat crea benefici nominatiu, una sola vegada, parcialment consumible i amb caducitat. Benefici promocional ≠ caixa.
- `DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02` **ACORDADA**: `Moodle.$USER->username` correspon automàticament a `WEB.inscripcions.USUARI` per a l'autoservei acadèmic; no és per si sol una prova de `canonical_party_key` global.
- `DEC-DOC-QUATRE-AMBITS-2026-10-17-01`: aquest dossier és documentació interna de desenvolupament, no certificat de compliment fiscal ni de versió de producte.
- **PENDENT** font personal i fiscal d'alta JASOM: [#1173](https://github.com/orgmeriemprismacat-del/verifactu/issues/1173). No s'aprova cap política fiscal implícita.

## Contrast i procedència

Els **sis fitxers modificats** ja existents a main tenen el mateix SHA que al merge-base `055e37d75ff5981290f998a5560f0a9eaeb0a670`. Es preserva el delta de #1018 sobre aquesta base exacta, sense reintroduir fitxers antics. Els altres **14 fitxers** eren absents als mateixos paths de main i es recuperen amb blobs exactes. Head històric arxivat a `archive/uc111-pr1018-before-main-reconcile-065f9be-20261019` abans de substituir la branca, sense restaurar arrels d'altres PR.

| Fitxer | Blob SHA de la font #1018 | Classificació |
| --- | --- | --- |
| `documentacio/04-casos-us/UC-111/03-proves-evidencies-i-bloquejos.md` | `8b86677cd519f983b22fad02b1624216930184b6` | adaptat: base de main idèntica |
| `documentacio/04-casos-us/UC-111/2026-10-16-guard-estat-legacy-auditoria.md` | `2f8ee4edb0a3d8a73f7f4d987e828a72953ddcb2` | nou, històric conservat |
| `documentacio/04-casos-us/UC-111/2026-10-17-recuperacio-staging-pay-web.md` | `d955f7f51fce718dece35b49164784aa7a2e9e73` | nou, contracte revalidat |
| `documentacio/04-casos-us/UC-111/2026-10-18-reconciliacio-pr1018-stage.md` | `1573f2158d4ae17243b0a8c30d6b2f0b37801a9c` | nou, instantània històrica |
| `sif/public/api/novice-promotion/recovery.php` | `1189cb822c82407a368274377d906d325b60c916` | nou: receptor HMAC de consulta |
| `sif/public/api/novice-promotion/stage.php` | `292e07f05555b1766dd6edd8c239d11f9d7defab` | nou: receptor HMAC OFF |
| `sif/src/Repository/NoviceSecretaryDecisionJournalRepository.php` | `f088d5ade0c5cb2ae139862750ea3de443d9628e` | adaptat: estat cru estricte |
| `sif/src/Service/NovicePromotionDecisionReconciler.php` | `13ebf3bb0f421be6e76ddf9131a2d97574f197ee` | adaptat: reconciliador estricte |
| `sif/src/Service/NovicePromotionEnrollmentStager.php` | `b05289ce8592ab08f34047cdef57adc5160ac39e` | adaptat: estat pendent estricte |
| `sif/src/Service/NovicePromotionLegacyStatus.php` | `5efcfa7ed2715d83e19812fca07942fdc5855af6` | nou: parser sense conversions |
| `sif/src/Service/NovicePromotionSecretaryDecisionProjector.php` | `afce182e3c694ffd388699eeae9b5cdf40411f27` | adaptat: aprovació/denegació exactes |
| `sif/src/Service/NovicePromotionSecretaryNotificationService.php` | `e9b33fa8aa6c1e216361a7d07057cb0a469a50ce` | adaptat: revalidació destinatari |
| `sif/src/Service/NovicePromotionStageRecoveryReader.php` | `99f742adaba053cc5d3fb41dd18e26c5348dd2f7` | nou: read-only, no replay |
| `sif/tests/Unit/NovicePromotionLegacyStatusTest.php` | `947d7bf300124bc7c59276e23977a0ea620f1891` | nou: tests parser |
| `sif/tests/run-uc111-legacy-status-pure.php` | `2117baac643c0960f852b97c03d3c56db3e3379c` | nou: runner pur |
| `sif/tests/run-uc111-stage-input-pure.php` | `32266ef6fefbe8b6bd3fb4ee4669bdce2f168a91` | nou: runner endpoint OFF |
| `sif/tests/run-uc111-stage-recovery-pure.php` | `9337e94bab0c7480b5e569db8df7b88facb478fb` | nou: fake PDO |
| `web/inc/SifNoviceEnrollmentStageClient.php` | `a467ef35b0964b6501eb4fd413cfeb53631f1695` | nou: HMAC HTTPS sense retry |
| `web/tests/uc111-enrollment-stage-client-pure.php` | `6bcd76ff75ef27de517f5f4fd4172f997d5a3cfd` | nou: host/origen |
| `web/tests/uc111-novice-stage-recovery-client-offline.php` | `b4b52ef9cac42fca22935678d2d818a46ca8966c` | nou: fake cURL HMAC |

La branca #1109 de productor/outbox/selector ja està separadament reconciliada, **no integrada a main**; HEAD de contrast `8ae83b654c763ce845dfecafec8a01b187790a5d`. No s'importa aquí. La #915 també modifica `NoviceSecretaryDecisionJournalRepository`, el reconciliador/projector/notificació; **cal reconciliació amb #915 en el seu front propietari abans d'integració conjunta**, no donar cap part de #915 per integrada. #878, #965, #1044 i #1046 continuen en branques independents. No s'ha tocat `original/` ni `codi-drive/`.

## Recorregut real i recuperació

1. WEB #1109, després del commit acadèmic, crea una intenció `NOVICE_JASOM_STAGE_REQUESTED` a `web_sif_integration_outbox`. **Això no és un registre fiscal ni prova que PAY hagi rebut res**.
2. El consumidor backend #1109 exigeix `Uc111JasomStageTrustedContextSource` verificat (encara absent), revalida origen i fiscalitat i fa claim CAS. Només llavors `SifNoviceEnrollmentStageClient::stageCommitted` de #1018 crea **una sola crida POST** per HTTPS amb HMAC, actor/rol de canal, host del mateix entorn i sense redireccions/reintents.
3. `sif/public/api/novice-promotion/stage.php`: mètode POST, flag `SIF_NOVICE_ENROLLMENT_STAGE_ENABLED` OFF per defecte, autenticació signada i rol explícit `NOVICE_ENROLLMENT_CHANNEL`; rellegeix WEB `inscripcions/recent_titulat`, recalcula imports nets i crea o reutilitza `commercial_operation` i `discount_validation=PENDING`. No crea factura, saldo, correu ni dret.
4. Quan WEB no coneix el resultat d'un POST, **no el repeteix**. `SifNoviceEnrollmentStageClient::lookupCommitted` fa una consulta HMAC a `recovery.php` (un altre flag OFF); `NovicePromotionStageRecoveryReader` només retorna estats d'ACK segur, origen absent o avançat. PAY existent però WEB ACK incert exigeix revisió, no una nova matrícula o grant.
5. Els guards `NovicePromotionLegacyStatus` fan lectura exacta de `VALIDAT` (int/string canònics 0/1/2); cap `1garbage`, booleà ni notació exponencial passa per aprovació. Secretaria/correus segueixen en #915; JASOM només concedeix saldo després del cobrament integral i confirmat, al front de grants.

**Límit crític:** #1018 confia en una identitat/snapshot transmesos per un canal servidor verificat; no aporta el proveïdor autoritatiu que demostri un titular global ni la foto fiscal immutabilitzada. **És desenvolupament absent (#1173), no un test o una configuració de servidor pendent.**

## Estat de proves i gates

- **Revisió estàtica del nou main:** els 6 blobs base són idèntics i els 14 paths nous no hi són; les 20 fonts de #1018 són propietàries. Comparar el diff final després de moure la PR, exigint pare directe de main, 1 ahead/0 behind i exactament 21 fitxers (20 de la font més aquest dossier).
- **Proves històriques:** les 26 comprovacions pures del parser documentades al HEAD anterior i les suites fake-PDO/fake-cURL pertanyen a aquella fotografia; **NO s'atribueixen automàticament** a aquest commit rebasat.
- **NO EXECUTAT en aquesta reconciliació a l'entrada:** PHP de tot el checkout, MySQL 8, dues connexions, HMAC/HTTP, rols i sessió real, PAY staging, E2E, SMTP, AEAT, Redsys, DDL i hosting. Qualsevol execució purament local addicional es registrarà amb SHA i resultat verificables, no com a E2E.

## Sortida i decisions pendents

- Publicar només en PR #1018 DRAFT; **no merge sense autorització**. La disponibilitat del receptor/lector a Git no constitueix un cutover.
- #1173 persona/preu congelat, #1109 consumidor CLI autoritzat, #915 journal/decisió secretaria, #965/#1044 custòdia i #1046 processador de grants continuen com a dependències. Cal proves HMAC, resposta perduda, estat avançat, concurrència, permisos i entorn aïllat abans de GO.
- Preservar els antecedents de 16–18/10. **SUPERADA PARCIALMENT PER AQUEST DOSSIER** només la fotografia de `main` i l'afirmació d'endarreriment de commits a la documentació anterior; no els contractes funcionals.

**Estats separats:** DOCUMENTAT sí; IMPLEMENTAT en PR, no en main; PROVAT només allò reexecutat explícitament; VERIFICAT hosting/E2E no; DESPLEGAT no; **UC-111 no acabada**.

## Evidència nativa posterior al rebase — 19/10/2026

**PHP CLI 8.4.24, còpia local fidel de la font exacta de #1018:**
- `sif/src/Service/NovicePromotionStageRecoveryReader.php` → `99f742adaba053cc5d3fb41dd18e26c5348dd2f7`.
- `sif/tests/run-uc111-stage-recovery-pure.php` → `9337e94bab0c7480b5e569db8df7b88facb478fb`.
- `git hash-object` dels dos arxius locals: **coincidència byte a byte amb els blobs remots**. `php -l` dels dos: **2 PASS**.
- Execució literal `php sif/tests/run-uc111-stage-recovery-pure.php`: **65 PASS / 0 FAIL** amb fals `PDO`/sentències SQL. Cobreix un únic staging pendent, idempotència, operació absent i amb clau diferent, ambiguïtat, estats avançats, divergència participant, valors d'ID invàlids, errors de consulta i transacció heretada.
- Intent `php -n` del mateix runner: **NO EXECUTABLE** en aquesta configuració, perquè `PDOStatement` no està disponible amb `-n` (error fatal de prerequisit abans dels tests). El runner documenta `php` sense `-n`; l'execució correcta anterior el supera. Aquest incident no prova cap fallada funcional.

**Prova local separada, no runner oficial del repositori:** `NovicePromotionLegacyStatus.php` blob exacte `5efcfa7ed2715d83e19812fca07942fdc5855af6`, PHP 8.4.24 amb SifException mínima compatible: **28 comprovacions pures PASS** per 0/1/2 numèrics o textuals i 22 entrades corruptes; no confondre-les amb les 26 comprovacions històriques del test Unit. És una fixture independent i no acredita PDO/MySQL real.

**CI del nou HEAD de la PR:** GitHub comunica checks `failure`, inclòs `uc111-tests`; consulta del job `117927090577` i de `pure` `117927074547` retorna `steps=[]`. Sense passos de test ni logs amb error funcional verificable, **CI NO ACREDITAT**, no es pot afirmar ni regressió PHP ni suite verda.

**Continua NO EXECUTAT:** tests del receptor `stage.php` amb HMAC HTTP real, client `SifNoviceEnrollmentStageClient` amb TLS/cURL real, MySQL8, 2 sessions, persistència/journal, contingut fiscal autoritzat, SMTP, AEAT, hosting, E2E. No habilitar cap flag per superar-ho. Proveïdor persona/preu #1173 absent; #1109 i #915 segueixen en les seves branques. **UC-111 parcial, NO-GO operatiu**.

## Enduriment funcional de recovery i regressió WEB — 19/10/2026

**Defecte reproduïble de contracte:** `SifNoviceEnrollmentStageClient::lookupCommitted()` validava el tipus booleà d'`idempotency_reused` quan PAY retornava `found=true`, `ack_eligible=true`, `manual_review=false`, però acceptava tant `true` com `false`. Això no coincideix amb `NovicePromotionStageRecoveryReader::lookup()`, que retorna **exclusivament `true`** si acredita el registre recuperat; tampoc amb `Uc111JasomStageRecoveryAssessment::classify()` de #1109, que exigeix `true`. Un consumidor futur directe del client no ha de considerar ACK-safe un resultat que no acredita reutilització de l'operació existent.

**Correcció al front propietari #1018:** després de `assertOperation()` s'exigeix `$status['operation']['idempotency_reused'] === true` per a un resultat ACK-eligible; qualsevol altre valor genera excepció local sense mutar WEB, crear staging ni repetir el POST. S'ha afegit una regressió explícita de resposta amb `ack_eligible=true` i `idempotency_reused=false`.

**Proves executades sobre els blobs exactes de Git** amb PHP CLI 8.4.24:
- `web/inc/SifNoviceEnrollmentStageClient.php`: blob `db91b5a17196239670b53f40d73ed09f0285af14`.
- `web/tests/uc111-novice-stage-recovery-client-offline.php`: blob `5d74518d144cb0fd215fa02226a0b5b9e5256e42`.
- `git hash-object` dels fitxers locals: **2 coincidències exactes**. `php -n -l` dels dos: **2 PASS**.
- `php -n web/tests/uc111-novice-stage-recovery-client-offline.php`: **43 PASS / 0 FAIL**; casos de POST stage, recuperació segura, flags OFF, origen HTTPS de DEV, headers/HMAC, redireccions prohibides, cURL/TLS, respostes incertes i marcador de reutilització falsificat.
- El test anterior `php sif/tests/run-uc111-stage-recovery-pure.php` segueix **65 PASS / 0 FAIL** amb PDO simulat, sobre els blobs de PAY `99f742ad...` i `9337e94b...`.

**NO EXECUTAT:** cURL/TLS real, PAY HTTP/HMAC verificat en xarxa, MySQL 8, dues sessions, workflow del navegador, identitat/preu aprovats, Secretaria, SMTP, DDL, flags, DEV/PRE/PROD i E2E. Proves fake-cURL/fake-PDO i GitHub `mergeable=true` **no habiliten** el cutover; falta font autoritativa #1173 i consum #1109, a més del front de Secretaria #915. Aquest canvi **no** altera política econòmica ni concessió de saldo.
