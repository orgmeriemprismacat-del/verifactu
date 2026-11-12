# EXEC-AEAT-DEV-KNOWN-DRIFT-TEST-2026-11-12-03

**Data:** 12/11/2026. **Estat:** AUTORITZAT PREPARAR EL CODI / NO-GO DESPLEGAMENT I ENVIAMENT.

## Mandat

La responsable ha indicat que **no vol crear cap base de dades addicional** i que es faci el necessari per poder executar el worker AEAT, modificant-lo si cal perquè no quedi bloquejat únicament per la discrepància coneguda del registre de migracions.

Això amplia expressament l'abast preparatori de la PR #1724: a diferència de la decisió anterior, ara és lícit **preparar canvis al codi del worker i del seu preflight**. No autoritza per si sol un desplegament, un enviament real, una alteració de registres fiscals o fer desaparèixer els 85 pendents del ledger.

## Solució autoritzada per a revisió

A `sif_dev` i **només AEAT TEST**, l'excepció està desactivada per defecte i exigeix bandera `SIF_AEAT_DEV_KNOWN_DRIFT_TEST_ENABLED=1` al runtime privat. Rebutja qualsevol discrepància que no sigui exactament les 85 migracions V3 més les 2 noves de la PR, el seed sense registre, el govern UC010 sense cap activació ni trigger parcial, els tipus/índexs/FKs operatius incorrectes o una cadena fiscal global no verificada sobre transacció de només lectura.

El preflight continua exposant `schema_ready=false` mentre el ledger sigui incomplet, encara que permeti una resposta específica `LIMITED_DEV_TEST_READY_NO_SEND` quan l'operativa TEST és íntegra. `SerialWorker` i el transport mantenen les garanties de claim, idempotència, hash, fiscal_queue, intent pre-SOAP, certificat mTLS, evidència privada i tractament `REVIEW` d'enviaments incerts.

El gate original `MigrationRunner::inspect()` continua **sense canvis** i és obligatori per a PROD, PRE i qualsevol cas que no coincideixi exactament. No es pot interpretar aquest mecanisme com una homologació VeriFactu ni com una conciliació completa de les migracions.

## Límits

- Cap DB nova, ni clons, ni proves destructives a `sif_dev`.
- Cap `INSERT` de SHA retrospectiu, cap execució de les 85 migracions, cap seed aplicat o registrat, cap instal·lació de triggers, cap `root` o `SET GLOBAL`.
- Cap desplegament ni activació de flags. El flag d'enviament `SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED` continua independent i ha de romandre a `0` fins que preflight i autorització ho permetin.
- Cap fusió a `main` fins a testació del codi i revisió de la PR; l'evidència V3/V4/V5 resta immutable com a observació del servidor.

**Traçabilitat:** procediment `documentacio/07-operacio-i-desplegaments/PAY-DEV-AEAT-WORKER-KNOWN-DRIFT-TEST-2026-11-12.md`, PR #1724.

## Decisió successora — 12/11/2026, separació de responsabilitats

Aquest enfocament de **llista específica de migracions conegudes** ha estat substituït abans de desplegar-se, perquè la responsable demana explícitament una funció exclusiva per al worker que no depengui de `MigrationRunner::inspect()` per a AEAT TEST a DEV.

La nova decisió `EXEC-AEAT-OPERATIONAL-READINESS-2026-11-12-04` implementa `AeatOperationalReadinessInspector` per al contracte fiscal. La llista rígida de 87 SQL i la bandera `SIF_AEAT_DEV_KNOWN_DRIFT_TEST_ENABLED` **queden retirades**. La part històrica continua en `MigrationRunner` i els diagnòstics de migració, i l'auditoria estricta addicional es conserva provisionalment a PRE/PROD. **Mai no es va desplegar ni executar el prototip anterior.**
