# UC-054 — Mètriques de cua AEAT: valors invàlids fail-closed (20/10/2026)

**Estat:** correcció de codi desenvolupada a [PR #1147](https://github.com/orgmeriemprismacat-del/verifactu/pull/1147), NO fusionada a main. **Main consultat:** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. **Candidat immediat anterior:** `1218199123ccf0aac3e760c3c063fa0516dbaffc`. Cap DDL, reenviament, flag, FTP ni desplegament.

## Defecte i impacte

`FiscalQueueMetricsRepository::snapshot(PDO)` llegia diversos resultats SQL mitjançant conversions `(int)` *abans* de passar-los a la política `AeatQueueOperationalAlerts`. Per a una lectura anòmala o un doble de PDO defectuós, `'bad'` podia convertir-se silenciosament en `0`, i un nombre més gran que `PHP_INT_MAX` podia saturar-se. També es podia perdre un `STATUS` repetit a l'agregat, o un `head.ATTEMPTS` malformat podia convertir-se en zero. Això podia produir un diagnòstic `ready` indegudament optimista **en lloc d'un error fail-closed**. En MySQL real `COUNT(*)` és numèric, però la frontera de dades no ha de pressuposar dades correctes en qualsevol retorn de PDO.

## Contracte nou

La lectura del repositori accepta els tipus habituals de PDO (enter no negatiu o cadena decimal, incloent zeros inicials), comprova overflow abans de convertir, i rebutja:

- status desconeguts, duplicats o camps agregats absents;
- comptadors `COUNT(*)` / `due` / `stale_locks` amb tipus no numèric, negatius, decimals, booleans o overflow;
- capçal no array, `ID` zero/malformat, `ATTEMPTS` negatiu/invalid/overflow, `STATUS` invàlid o timestamps de tipus inesperat.

**Resultat en error:** `UnexpectedValueException` genèrica, mai default `0`; preflight CLI retorna error redaccionat i `ready_to_send=false`, i API retorna error genèric sense SOAP. No es modifica cap fila de cua ni el worker. La política de `REVIEW`, `DEAD_LETTER`, HOLD, llindars i `AEAT_HEAD_ATTEMPTS_EXHAUSTED` es manté exactament igual. `FiscalQueueMetricsRepository::snapshot` segueix executant **només SELECT**; les lectures separades no formen snapshot transaccional i només el worker pot reclamar tasques amb lock.

## Fitxers i proves

- `sif/src/Repository/FiscalQueueMetricsRepository.php`: comprovacions numèriques estrictes i protecció de status/head abans de projectar.
- `sif/tests/run-uc054-metrics-fail-closed-no-db.php`: 18 casos sobre la **classe real** amb PDO doble, sense MySQL ni efectes; inclou tres casos vàlids i quinze rebutjos.
- `sif/tests/run-uc054-queue-head-no-db.php`: 6 regressions existents de capçal/HOLD i SQL amb rellotge MySQL, reexecutades contra el repositori nou.
- `.github/workflows/uc054-queue-preflight.yml`: inclou la suite nova i `php -l`; no canvia jobs MySQL ni forca reexecució de CI.
- [Evidència amb SHA exactes i límits](../../05-proves-i-evidencies/UC-054/2026-10-20-metrics-fail-closed-offline.json).

**Executat localment amb PHP 8.4.24 i blobs Git exactes:** 18/18 del nou runner PASS, 6/6 del runner anterior PASS, `php -l` 3/3 PASS. **NO EXECUTAT:** MySQL amb dues connexions, dades corruptes al hosting, AJAX/HMAC/rols/CSRF, AEAT TEST, SMTP, navegador, PRE/PROD o verificació de release. Les proves offline només acrediten el codi exacte indicat al manifest; els PASS històrics tenen altres SHA.

## Propietat i dependències

El canvi s'aplica únicament a la **lectura operativa UC-054** ja inclosa en la integradora #1147. No es recupera `codi-drive` ni `original`, ni es duplica `FiscalQueueProcessor::recoverStaleLocks()` de UC-077/#922; aquest darrer continua amb la dependència de rellotge PHP vs MySQL. El panell/bridge intranet continua HTTP 503 (UC-009), i `PROP-UC054-QUEUE-HEAD-2026-10-18-01` segueix **PENDENT DE RATIFICACIÓ**.

**DOCUMENTAT/CODIFICAT/PROVAT OFFLINE** a la PR draft; **NO VERIFICAT D'ENTORN, NO DESPLEGAT, NO-GO PRE/PROD**.

## Adaptació del contracte de font — 20/10/2026

La prova estàtica preexistent `AeatOperationsPreflightContractTest::testHeadSnapshotIsReadOnlyAndMatchesSerialWorkerOrdering` encara exigia la conversió antiga `'queue_id' => (int) $headRow['ID']`. Aquesta expectativa queda **SUPERADA PER** la projecció validada: `nonNegativeInteger(ID)`, `nonNegativeInteger(ATTEMPTS)`, seguida de `'queue_id' => $id` i `'attempts' => $attempts`. El contracte s'ha actualitzat al mateix lot que el lector, sense relaxar la comprovació de `ORDER BY ID`, SQL read-only, rellotge MySQL i absència de payload. El runner complet continua marcat **NO EXECUTAT** si no s'ha reconstruït tot el checkout.


## Addenda de coherència del capçal PROCESSING — 21/10/2026

El diagnòstic anterior acceptava un `head.STATUS='PROCESSING'` amb `LOCKED_AT=NULL`. El `SerialWorker` i `FiscalQueueRepository::claimNext` canònics creen `PROCESSING` juntament amb `LOCKED_AT=NOW()`; la recuperació de locks el treu de PROCESSING i el reté en REVIEW, sense deixar aquest estat intermedi com a lectura persistent legítima. **SUPERADA PER aquesta addenda** l'acceptació silenciosa d'un capçal PROCESSING sense marca de lock.

`FiscalQueueMetricsRepository::snapshot` ara llança `UnexpectedValueException` genèrica per a aquesta projecció impossible, conservant tots els SELECT, el capçal per ID i el rellotge MySQL. El CLI/API converteixen l'excepció en diagnòstic no preparat/redactat. **No es modifica** `FiscalQueueProcessor`, `SerialWorker`, `claimNext`, estats ni drets de reintent.

Proves **codificades** al runner existent de PDO simulat: un capçal `PROCESSING/LOCKED_AT=NULL` ha de fallar tancat i un capçal `PROCESSING/LOCKED_AT` vàlid s'ha de continuar llegint; el contracte de font exigeix el guard. **NO EXECUTADES sobre un checkout íntegre** en aquesta addenda. MySQL, concurrència i AEAT continuen ajornats. La proposta pendent `PROP-UC054-QUEUE-HEAD-2026-10-18-01` no s'interpreta com a ratificada.


### Addenda de reclamacions amb zero intents — 21/10/2026

**SUPERADA PER aquest refinament** la formulació que només comprovava el timestamp: `FiscalQueueRepository::claimNext` canònic incrementa `ATTEMPTS` en la mateixa instrucció SQL que fixa `STATUS='PROCESSING'` i `LOCKED_AT=NOW()`. Per tant, `PROCESSING/ATTEMPTS=0` també és un capçal inconsistent encara que `LOCKED_AT` sigui una data vàlida. El diagnòstic UC-054 el rebutja amb excepció genèrica, sense modificar la cua ni insinuar acceptació AEAT. La regressió PDO incorpora el cas negatiu amb lock existent i intents zero; també es preserva el cas positiu amb intents no nuls. Tests de branca **CODIFICATS, NO EXECUTATS** en aquest lot.
