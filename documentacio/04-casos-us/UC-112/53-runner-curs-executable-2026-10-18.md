# UC-112/53 · Gate PHP natiu CURS amb checkout parcial

> **ACTUALITZACIÓ DE SEGURETAT D'ABAST · 18/10/2026 — SUPERADA PER aquest bloc només la versió anterior del runner i els SHA de stdout.** El runner propietari passa a `3147a8863bc984fff49a94f87562a056e1b20cef` **Prova red/green real del contracte d'abast:** en una còpia local, retirar un test CURS deixa 6/8 i retorna `exit 2` sense executar cap procés; retirar un test del gate general deixa 33/34 i també retorna `exit 2`. La restauració del blob `3147a886…` es confirma amb `git hash-object`, i `--course-only` torna a **8/8 PASS**. [Evidència amb stdout/stderr i hashes](../../05-proves-i-evidencies/UC-112/2026-10-18-runner-scoped-8-34-contract.json). (commit [`7fea9018`](https://github.com/orgmeriemprismacat-del/verifactu/commit/7fea9018c93db086d775a0661e4b963a69fc85f1)): imposa exactament **8 processos CURS** o **34 multicanal** i marca `exit 2` si la definició d'abast canvia sense revisió. La sortida distingeix explícitament `CURS-only (GRUP/PACK not run)` i `all-channels`. **PHP 8.4.24 executat sobre el blob exacte:** `php -l` PASS; `--self-test-status` **8/8 PASS**; `--course-only` **8/8 PASS, 0 FAIL, 0 NO EXECUTAT, exit 0**, en UTC/Madrid/Tokyo, `stderr` buit i stdout SHA-256 idèntic `9d2b6898db7ed320b54f68497d52f227ddab44f01705140f857e6faa03064b2e`. Mode general en checkout parcial: **8 PASS / 26 NO EXECUTAT, exit 2**, stdout SHA-256 `061f0dad34d96084a7c6c42197d18dc21b41e3f5ba74fce1729fe944a69343b9`. [Evidència nova versionada](../../05-proves-i-evidencies/UC-112/2026-10-18-runner-scoped-8-34-contract.json). La prova de 20.379 assercions PHP continua vigent (mateixes classes i regressions), però no és E2E ni suposa GO de GRUP/PACK.


**Tall:** 18/10/2026, `main@2e896a69ed75921cf65d157b1264f8590341eec5`; propietari únic [PR #1096](https://github.com/orgmeriemprismacat-del/verifactu/pull/1096), oberta en **DRAFT / NO MERGED**. **Estat UC global: PARCIAL / NO-GO E2E.**

## Canvi implementat, sense duplicar l'owner

El runner canònic existent `sif/tests/run-uc112-selective-offline.php` s'ha ampliat amb el mode **`--course-only`**, sense crear un segon runner ni tocar cap servei de producció, manifest PAY, dades, secrets o flags. Commit [`77cca4608aa3145bac4471fc01ff5bc9235d7ff8`](https://github.com/orgmeriemprismacat-del/verifactu/commit/77cca4608aa3145bac4471fc01ff5bc9235d7ff8); blob Git del runner `5b7979089210a8df127aa2929f1c031971b1b62d` (confirmat byte a byte amb el fitxer local executat).

- **Mode sense paràmetres:** manté intactes els **34 subprocessos** de lint, regressions UC-112 multicanal i zones horàries; triestat `0=PASS complet`, `1=FAIL real`, `2=NO EXECUTAT/incomplet`.
- **`--course-only`:** filtra exclusivament **5 lints** (els dos serveis CURS i els tres tests originals) i **3 execucions PHP** (snapshot sense descompte, saldo comercial i reús amb PDO simulat). No executa per error les variants de GRUP/PACK ni afirma paritat del flux conjunt.
- **`--self-test-status`:** afegeix dos casos triestat sobre el subconjunt de vuit, mantenint els sis casos existents.

## Comprovacions reals executades

Sobre un **arbre local parcial reconstruït de blobs GitHub exactes**, PHP 8.4.24, sense xarxa ni BD:

| Ordre | Resultat natiu | Sortida |
| --- | --- | --- |
| `php -l sif/tests/run-uc112-selective-offline.php` | **PASS**, exit 0 | Sintaxi del nou blob |
| `php sif/tests/run-uc112-selective-offline.php --self-test-status` | **8/8 PASS**, exit 0 | stdout SHA-256 `b8751d3eae625f28e6b7f565b4e47cc6196f8a5f11fac349ce5a905957dd464f` |
| `php sif/tests/run-uc112-selective-offline.php --course-only` | **8/8 subprocessos PASS**, 0 FAIL, 0 NO EXECUTAT; exit 0 | stdout SHA-256 `767929546630067037fb00a003376fa96ddb6d01dff44e167df90ebd802e9dcd`, stderr buit |
| `php sif/tests/run-uc112-selective-offline.php` | 8 PASS / 0 FAIL / **26 NO EXECUTAT**; exit 2 | Els 26 fitxers d'altres circuits no són al checkout parcial |

**Focalització multi-TZ executada:** el mode `--course-only` s'ha reexecutat amb PHP `-d date.timezone=UTC`, `Europe/Madrid` i `Asia/Tokyo`: **8/8 subprocessos PASS a cada zona**, exit 0, `stderr` buit i el mateix SHA de stdout (`767929546630067037fb00a003376fa96ddb6d01dff44e167df90ebd802e9dcd`). També s'han reexecutat els **50/50 controls de font** en V8 amb els blobs actuals del runner i serveis; 6/6 fixtures PASS. Aquests controls no demostren la gestió de caducitat amb banc real.

Els tres subprocessos funcionals del mode CURS executen **20.379 assercions PHP / 0 FAIL** sobre el runtime original (inclosos els **57 PASS** de replay després de la correcció SQLSTATE `23000/1062` del [dossier 52](52-integritat-sql-replay-curs-2026-10-18.md)). Aquests 20.379 casos **no se sumen una altra vegada** als vuit subprocessos, que inclouen els mateixos runners. L'evidència del triple-temps i mutació red/green també es conserva als dossiers [51](51-runners-php-natius-curs-2026-10-18.md) i 52.

**Evidència nova:** [8/8 + 8 autoproves + 34 incomplet, amb SHA exactes](../../05-proves-i-evidencies/UC-112/2026-10-18-runner-course-only-8-subprocesses.json).

## Decisions i cobertura que NO canvien

Continua **ACORDADA** [DEC-UC112-RENEWAL-2026-10-16-01](../../../00-control/01-governanca/DEC-UC112-RENEWAL-2026-10-16-01.md): no crear una altra ordre per expiració, KO de navegador o absència de callback; només per comprovació bancària explícita, definitiva, privada i auditada de tancament sense cobrament. DEC-UC106 conserva matrícula i IDPAG. **UC-115 està PAUSADA**: `CAPACITY_SNAPSHOT_JSON = null` no és una reserva efectiva.

Els components de GRUP #976, PACK/F-01 #856, F-03 i la resta de consumidors propietaris no s'han reimplementat. La integració selectiva de #1077 i #1151 a main continua diferenciada del codi nou CURS **només en #1096**.

**NO EXECUTAT:** suite mare **34/34** en checkout complet; MySQL 8 real amb dues sessions; Redsys/banc i HMAC HTTP; worker CHARGE, factures, AEAT, PDF/QR, outbox/SMTP; DEV/PRE/PROD; migracions, paquet físic i desplegament. No són FAIL del mode CURS ni PASS d'entorn.

**SUPERADA PER aquest dossier** la frase històrica que no es podia executar cap porta PHP completa i zero-skip sobre els fitxers CURS sense tots els tests multicanal. **No supera** les mancances d'integració de la UC sencera. Cap merge a main, DDL, flags, operació bancària, FTP o deploy.
