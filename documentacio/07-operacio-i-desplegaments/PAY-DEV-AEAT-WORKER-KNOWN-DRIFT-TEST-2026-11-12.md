# PAY-DEV — AEAT TEST amb discrepància coneguda de migracions (NO-GO fins al preflight)

**Data:** 12/11/2026. **PR:** #1724 (Draft). **Abast autoritzat:** adaptar el worker perquè pugui provar l'enviament AEAT TEST sense crear cap base de dades nova i sense registrar fictíciament migracions/seed. **Cap enviament executat ni activat.**

## El problema real

El worker canònic `run-aeat-worker.php` i el preflight es detenen a `MigrationRunner::inspect()` quan una sola comprovació és `false`. PAY-DEV té 145 SQL històrics al V3 amb 60 migracions registrades/hash coincident, 85 absents, i un seed sense registre. La PR afegeix 2 SQL *font* noves, que NO s'apliquen: al desplegar les fonts de la candidata, s'esperen 147 SQL i **88 errors de registre** (87 SQL + 1 seed). La causa d'aquest gate de treball no és SOAP ni certificat.

La V5 i `SHOW GRANTS` acrediten 0 triggers UC010 a DEV amb visibilitat efectiva. Això **no** és equivalent a un SIF VeriFactu completament conforme, i l'excepció que segueix **no** es pot utilitzar per declarar-lo així.

## Canvis de codi de la PR

- `src/Database/AeatDevTestKnownDriftGate.php` (nova): validació de la discrepància exacta, aïllada a DEV/TEST i desactivada per defecte.
- `scripts/run-aeat-worker.php`: manté el gate complet en qualsevol entorn normal. Amb bandera expressa i només DEV/AEAT TEST, accepta la via especial **només si** el nou validador supera totes les comprovacions. No es modifiquen `SerialWorker`, `FiscalQueueProcessor`, `SoapTransport`, `MigrationRunner::inspect()` ni les garanties d'evidència de pagaments.
- `scripts/preflight-aeat-worker.php`: utilitza el **mateix** validador; segueix informant `schema_ready=false` quan el registre global no està complet. La via especial produeix el resultat privat `LIMITED_DEV_TEST_READY_NO_SEND`, mai `SCHEMA_READY`.
- `config/pay-domain-deployment.json`: inclou la classe nova i les dues SQL additives com a **fonts**, sense executar-les. Les 85 SQL històriques continuen inalterades.
- `tests/run-aeat-dev-known-drift-gate-no-db.php`: prova de política amb PDO simulat, sense SQL real ni xarxa.

### Condicions indispensables de la via especial

1. `SIF_ENV=development`, `aeat.mode=test`, esquema exacte `sif_dev`, compte exacte `sif_env_dev@localhost`, més `SIF_AEAT_DEV_KNOWN_DRIFT_TEST_ENABLED=1` a configuració privada. Les dues banderes d'habilitació són **independents**: el flag de drift no envia res; el flag d'enviament continua desactivat.
2. Catàleg **exacte** de les 85 SQL V3 encara pendents i les 2 SQL noves de PR #1724, amb els **87 identificadors de contingut Git verificats** (no només els noms). 60 hashes registrats vàlids, 0 seeds registrats, cap SQL nou desconegut ni discrepància de hash, cap error addicional d'esquema. Una modificació del contingut de qualsevol SQL pendent provoca NO-GO; els identificadors no són prova de migració executada.
3. Les 16 proteccions UC010 encara absents, i cap versió/declaració/activació d'UC010 (singleton ID=1 inicial coherent); qualsevol estat parcial fa NO-GO.
4. Taules InnoDB, columnes/longituds i tipus fiscals crítics, FKs i claus úniques de registres, cua i intents AEAT correctes. Cap dels errors històrics excusats pot encobrir una fallada física d'aquest contracte.
5. **Verificació completa de la cadena fiscal** amb `FiscalAuditChainVerifier` en una transacció MySQL8 `REPEATABLE READ, READ ONLY`. Rebutja qualsevol hash/predecessor/ordre incorrecte, escaneig incomplet o estat no PASS. La cua confirma a més el payload congelat i la possessió del claim abans d'HTTP.
6. El preflight continua exigint certificat, esquema XML signat, identificació de SIF, URL AEAT TEST literal, tipus de factures (F3 absent), alertes de cua i controls de retenció. Producció i PRE continuen amb l'auditoria completa original.

**No és un bypass genèric:** el menor canvi a l'estat conegut del ledger, a la configuració, al compte MySQL, a les condicions de governança, als índexs/FKs o a la cadena torna a bloquejar el worker. Els triggers continuen pendents de reparació separada i s'ha de tancar l'històric de migracions/seed abans de considerar el SIF finalitzat.

## Seqüència segura de desplegament i verificació (sense BD nova)

**1. Validació de codi, sense Comvive:** executar, quan es disposi de PHP CLI, `php sif/tests/run-aeat-dev-known-drift-gate-no-db.php`, `php sif/tests/run-aeat-dev-test-physical-contract-no-db.php`, `php sif/tests/run-uc009-release-controls-no-db.php` i els tests de worker UC054. El primer test fa servir un directori temporal de **fitxers SQL copiats**, però **no crea cap base de dades**, i comprova que alterar els bytes d'una migració coneguda produeix un NO-GO. El segon prova el contracte físic amb PDO simulat (tipus, FK, índexs i UC010). **Aquesta PR encara no acredita que els tests PHP s'hagin executat.** Les comprovacions estructurals de fonts realitzades no substitueixen PHP lint ni MySQL8 funcional.

**2. Desplegar fonts de la PR #1724** a PAY-DEV de manera coherent amb el manifest i sense executar `run-migrations.php`, seeds o cap SQL de triggers. No barrejar fitxers de versions diferents. Mantenir la PR en Draft fins a completar les comprovacions.

**3. Prova sense enviament:** deixar `SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED="0"` (desactivat), afegir **només** al fitxer INI privat de DEV `SIF_AEAT_DEV_KNOWN_DRIFT_TEST_ENABLED="1"` i executar `scripts/comvive-postpayment-aeat-readiness.php` des de Comvive, sense arguments. És un preflight de lectura, no un worker d'enviament. No afegir flags nous a PRE/PROD.

**4. Recuperar amb FTP** `htdocs/private/logs/postpayment-aeat-readiness-last.json` i `htdocs/private/logs/aeat-preflight-last.json`. Confirmar `schema_failed_total=88`, `dev_test_known_drift_gate=true`, estat `LIMITED_DEV_TEST_READY_NO_SEND`, `ready_to_send=true`, comprovació de la cadena completa i absència de bloquejos de cua; si falta qualsevol condició, **NO enviar**. El resultat del test de preflight no significa auditoria global de migracions resolta.

**5. Només amb preflight positiu i autorització d'enviament AEAT TEST:** es pot activar de forma temporal el flag separat `SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED="1"` i executar el wrapper existent `scripts/comvive-postpayment-aeat-test.php`. Processa el cap de cua serialitzadament amb la resta de garanties originals. En cas d'intent incert o `REVIEW`, investigar i conciliar evidències abans de qualsevol repetició; no fer reintents manuals cecs.

**6. Finalitzar la prova:** tornar els dos flags a `0`, inspeccionar de forma privada registres d'intents, evidències mTLS, respostes AEAT TEST i el preflight posterior. No deduir acceptació AEAT d'un `exit=0` de cron sense l'estat de cua i el SOAP.

## Diagnòstic del preflight i descripció dels fitxers privats

El wrapper `comvive-postpayment-aeat-readiness.php` continua sent de només lectura. `PostPaymentCronResultRecorder` conserva `worker_result.dev_test_known_drift_gate=true` i l'estat específic `LIMITED_DEV_TEST_READY_NO_SEND` (mai no publica contrasenyes, NIFs, XML ni hashes de factures). El preflight també conserva `checks.schema_ready=false` per no confondre aquesta via de TEST amb una conciliació completa de les migracions.

El diagnòstic `sif-migration-drift-last.json` i l'última fotografia V5 continuen sent vàlids com a referència, però el nou gate farà comprovacions addicionals en temps real. Un resultat nou `DEV_TEST_KNOWN_DRIFT_GATE_REJECTED` indica que s'ha detectat una discrepància nova; **no** s'ha d'arreglar augmentant una llista blanca sense reauditar-la.

## Limitacions honestes i NO-GO

- No s'han creat ni es crearan bases noves de proves. L'excepció es limita al DEV existent.
- No s'han executat encara els tests PHP/SQL sobre el servidor, i la connexió real pot rebutjar el contracte de tipus, els índexs o la cadena fiscal. **És acceptable que segueixi bloquejat si alguna comprovació és falsa.**
- No s'ha executat el worker ni s'ha fet cap enviament SOAP. No s'ha canviat la configuració de Comvive.
- No s'han instal·lat els triggers UC010, aplicat UC087, escrit les 85 migracions ni registrat el seed, i no s'ha fet servir `root`.
- L'excepció de test **no** formalitza la conformitat legal del SIF i no activa enviaments a producció.

**Decisió:** avançar amb un test operatiu delimitat sense reescriure l'històric ni relaxar la protecció de PRODUCCIÓ; el tancament formal d'UC010/85 migracions/seed manté el seu procediment de conciliació independent.
