# UC-054 — Estat de desenvolupament de la branca, sense tancament operatiu

**Revalidació:** 21/10/2026. **Integració candidata:** [#1147](https://github.com/orgmeriemprismacat-del/verifactu/pull/1147) `cfecf6b472dcf1c642ebe386930ff43559c0064e` (OPEN/DRAFT, **no merged**). **Main consultat:** `bcfd8979c3c7f8a9a10d81f66076e7b21f823d04`. Font UC-054 separada [#924](https://github.com/orgmeriemprismacat-del/verifactu/pull/924) encara OPEN/DRAFT; evitar fusionar-la a banda. Aquesta nota no adopta decisions pendents.

## Codi de la UC-054 consolidat en candidata, no a main

- `sif/src/Service/AeatQueueOperationalAlerts.php` blob `8e2e91957c0331562014dbe771dcd1f8f1352c86`: alertes `REVIEW`, capçal `DEAD_LETTER`, HOLD i límit d'intents esgotat, validació fail-closed de comptadors i llindars.
- `sif/src/Repository/FiscalQueueMetricsRepository.php` blob `4c6e0224d30705312ed244bada23bc3c8ace785c`: lectura SELECT de cua, capçal per ordre ID, HOLD, mètriques estrictes, rellotge MySQL i DATETIME amb rang.
- `sif/scripts/preflight-aeat-worker.php` blob `39e97bc18bb6191c318fa94a251f1a1d8006cb71` i `sif/public/api/aeat/operations.php` blob `9b7213207fc157e552a821bb0568434fffe3884b`: diagnòstic read-only coherent, sense claims ni reenviaments.
- **Complement nou en aquest xat:** `sif/scripts/run-aeat-worker.php` blob `e5777a32ce0ab11dae72f4f64ae92d1622d5e9fb` protegeix bootstrap INI/config, gate release i preflight de traces d'excepció abans del transport. No modifica `SerialWorker`, `FiscalQueueProcessor`, la cadena fiscal ni cap dada persistent.
- `sif/config/pay-domain-deployment.json` blob `79c091920828b57bf8abb20568887ca0dbd646d1`: **968** rutes SIF, **124** WEB i **676** WEB-runtime; el worker, el CLI, la política i el repositori de mètriques figuren al manifest, sense entrades SIF duplicades. Aquesta inspecció de contingut no és un build físic qualificat.
- `intranet/sif-registres-aeat.php` i `intranet/ajax/sif/sifAeat.php` conserven **HTTP 503 incondicional**. Cap activació de pantalla/API operativa en hosting.

## Proves executades, proves escrites i gates

- **PASS d'aquesta continuació:** PHP 8.4.24, `git hash-object` **2/2** exactes per worker i runner, `php -l` **2/2**, runner `sif/tests/run-uc054-worker-bootstrap-no-db.php` **7/7 PASS** amb dependències de configuració de prova sintètiques, sense BD/SOAP. El test inicial de variable buida a subprocess va ser substituït per espais perquè `proc_open` en aquest entorn la normalitzava a absent; el test de configuració del mateix procés continua sent la coberta adequada per a `''`. [Manifest exacte](../../05-proves-i-evidencies/UC-054/2026-10-21-worker-bootstrap-offline.json).
- L'evidència de **83/83** proves offline del pressupost d'intents i parsers és **històrica i vinculada als SHA documentats del 20/10**; no es presenta com una reexecució de la branca composta d'avui.
- **CI del HEAD observat:** workflow UC-054 run `39533376813`, job `119004270588`, GitHub `failure` amb `steps=[]` i `logs_url=null`; **NO** ha executat els asserts. L'estat de CI no valida ni invalida la implementació PHP.
- **NO EXECUTAT:** checkout complet i runner amb `sif/config/sif.php` íntegre, PHP/MySQL integrat, concurrència/locks, HTTP/HMAC/RBAC/CSRF, navegadors, evidència SMTP, AEAT TEST, release PAY físic, PRE/PROD i desplegament.

## Dependències de codi fora d'aquest lot i decisions

- **UC-077/#922:** `sif/src/Service/FiscalQueueProcessor.php::recoverStaleLocks` encara calcula el tall horari amb PHP mentre el lock s'escriu amb MySQL. Main i candidata tenen el mateix blob `4f0e52916def2356de34888830f3bfb5fc8c9263`. No es duplica la modificació al processador fiscal d'un altre front; cal prova MySQL i reconciliació de canvis del propietari.
- **Política pendent:** `PROP-UC054-QUEUE-HEAD-2026-10-18-01`: no hi ha ratificació expressa del comportament d'alerta per `DEAD_LETTER` posterior al capçal. La PR draft no és aprovació. No alterar el llindar ni obrir un retry fins a decisió versionada.
- **UC-009 integradora:** la candidata antiga de #1147 no està fusionada amb `main` actual. Reconciliació del HEAD conjunt/manifest, CI i proves d'integració requerides abans de valorar el merge, separat de la validació d'entorn.
- **No fer:** merge, rebase, FTP, DDL, migracions, flags, retirada de 503, secrets, certificats, SMTP, SOAP real o desplegament sense autorització.

**Conclusió delimitada:** el codi de diagnòstic UC-054 i les correccions de bootstrap detectades en aquest lot estan *desenvolupades en branca*, amb proves offline acotades. **No declarar UC-054 implementada globalment/operativa/validada** mentre faltin la dependència UC-077, la decisió operativa i la integració/proves. **NO-GO PRE/PROD.**

## Regressió del contracte d'errors genèrics de l'API (21/10/2026)

A la prova de font `AeatOperationsPreflightContractTest::testUnexpectedInternalFailuresDoNotLeakDatabaseOrReleaseSecrets`, el predicat antic era tautològic: comprovava la presència de `catch (SifException)` i alhora només fallava si no existia aquest mateix `catch`. Per tant, no detectava una futura regressió que retornés una excepció no prevista dins el `catch (Throwable)` genèric. **SUPERADA PER** aquest contracte ampliat: comprova l'ordre de handlers, examina únicament el bloc genèric i exigeix `JsonResponse::send` amb error fix i HTTP 500, rebutjant referències a `$exception`, `fromThrowable`, `getMessage` i `getTrace`.

**Sense canvis runtime** d'API, SOAP, worker, permisos, error codes de negoci o BD. El mètode ja és a `run-uc054-preflight-contract-no-db.php` i el workflow UC-054. Revisió estàtica del patró nou feta; execució PHP del runner s'ha de certificar separadament, no declarar PASS sense executar-la. L'API continua amb catch genèric redactat i la pàgina d'Intranet 503. NO-GO PRE/PROD, sense merge o desplegament.


## Execució offline del lector actual i política — 21/10/2026

**SUPERADA PER aquesta execució** la referència antiga «runner PDO de mètriques codificat, no executat» exclusivament per al runner específic `run-uc054-metrics-fail-closed-no-db.php` en els blobs aquí consignats. S'ha reproduït exactament el codi Git i els quatre hashes han coincidit amb `git hash-object`; `php -l` **4/4 PASS**. **Runner oficial PHP 8.4.24: 38/38 PASS, exit 0**, amb PDO simulat, incloent els capçals PROCESSING sense lock i amb zero intents. Dues bateries locals addicionals sobre classes exactes: política **27/27 PASS** i mètriques **19/19 PASS**, amb solapaments, **no** 84 casos únics. [Evidència detallada i SHA](../../05-proves-i-evidencies/UC-054/2026-10-21-execucio-real-38-metrics-policy.json).

**No superat:** checkout complet, contractes CLI/API/manifest sobre HEAD compost, MySQL real/concurrència, Actions amb passos, AEAT, HTTP, SMTP i hosting. La prova offline **no ratifica** `PROP-UC054-QUEUE-HEAD-2026-10-18-01`, no integra #1147 amb main ni autoritza retirar 503 o enviar a producció.


### Segona execució amb runners oficials exactes — 21/10/2026

S'han afegit dues suites oficials als 38 casos del lector: **9/9 PASS** a `php sif/tests/run-uc054-attempt-budget-gap-no-db.php` (blob `909ae154f9c1bc791cb6d39b3e0724c01ca6c297`) i **5/5 PASS** a `node sif/tests/run-uc054-release-manifest-no-db.cjs --self-test` (blob `0d4ee0cd80ae99d8e4af4d9c7dca45b65c0cc7a7`). Amb els **38/38** de mètriques sumen **52/52 PASS en tres runners oficials** sobre fitxers byte-exact. PHP lint del runner d'intents i `node --check` també PASS. [Evidència JSON ampliada](../../05-proves-i-evidencies/UC-054/2026-10-21-execucio-real-38-metrics-policy.json).

**No implica** que el manifest PAY complet hagi superat `--check-current`, ni acredita la resta de suites, PHP/MySQL, HTTP/AEAT, Actions o desplegament. Els 27 i 19 casos suplementaris són fum local amb solapaments i no es compten dins els 52 oficials. Estat de desenvolupament i autorització separats.


### Tercera execució: cinc runners UC-054 complets en l'arbre offline verificat

Les dues suites pendents de política/lectura pura també s'han executat: `php sif/tests/run-uc054-queue-alerts-pure.php` **54/54 PASS** (blob `9d3d60d0e9179869ce35fc39bdb7327fb8a5bfe9`) i `php sif/tests/run-uc054-queue-head-no-db.php` **6/6 PASS** (blob `0f3bb8d4c923fbe43794bcf120f63da04e34aa7b`). Total **112/112 PASS** en **cinc runners oficials**. Els vuit fitxers utilitzats han coincidit byte a byte amb els SHA Git; `php -l` de set fitxers i `node --check` d'un fitxer PASS. [JSON d'evidències versionat](../../05-proves-i-evidencies/UC-054/2026-10-21-execucio-real-38-metrics-policy.json).

Els 112 casos són exclusivament offline sobre el subconjunt pertinent reproduït. No inclouen `sif/config/sif.php` complet, contractes CLI/API sobre checkout complet, `--check-current` del manifest físic, MySQL, AEAT ni HTTP. Cap merge, FTP, flags o desplegament.
