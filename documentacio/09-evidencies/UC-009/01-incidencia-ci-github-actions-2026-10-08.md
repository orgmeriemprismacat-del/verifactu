# UC-009 · Incidència de GitHub Actions — 2026-10-08

**Objectiu:** separar una fallada de CI abans d'arrencar el job d'una regressió funcional del UC-009.

## 1. Evidència comparativa

### Últim tall observat amb execució real del job UC-009

PR #192, HEAD `25fecae354b7f891a58d43a26bde87833e3282f5`.

Workflow `UC-009 AEAT audit`:
- run: `37234719235`;
- inici: 2026-10-04 21:06:16 UTC;
- final: 2026-10-04 21:20:15 UTC;
- conclusió: **SUCCESS**;
- passos creats i executats:
  1. Set up job;
  2. Initialize containers;
  3. checkout;
  4. PHP 8.4 extensions;
  5. Prepare legacy test DB;
  6. lint PHP/JS;
  7. runner focalitzat UC-009;
  8. post-checkout;
  9. stop containers;
  10. complete job.

En el mateix HEAD, els workflows SIF/UC relacionats també consten en SUCCESS.

### Primer tall observat amb fallada abans de passos

PR #194, HEAD `8379c72cd896522250edcad59375fbc7e5ca453f`.

Workflow `UC-009 AEAT audit`:
- run: `37247416515`;
- inici: 2026-10-05 00:24:43 UTC;
- final: 2026-10-05 00:24:46 UTC;
- conclusió: **FAILURE**;
- `steps = null`.

`SIF PHP MySQL tests` del mateix HEAD:
- run: `37247416433`;
- mateix interval temporal aproximat;
- conclusió: **FAILURE**;
- sense execució observable de passos.

Tots els workflows del mateix HEAD que es van crear van acabar en FAILURE.

### Patró posterior

El mateix patró `failure + steps=null` apareix almenys en:
- PR #196;
- PR #197;
- PR #201;
- PR #202;
- PR #203;
- PR #213.

Al PR #213, el run `UC-009 AEAT audit` `37704630888` s'ha reexecutat manualment:
- attempt 1: FAILURE abans de passos;
- attempt 2: FAILURE abans de passos;
- segon intent: 2026-10-08 07:39:46–07:39:51 UTC;
- jobs: `steps=null`.

## 2. Conclusió tècnica

La fallada observada **no arriba als passos del workflow**. Per tant, amb aquesta evidència no es pot atribuir a:
- `php -l`;
- MySQL del servei;
- `run-uc009-tests.php`;
- la prova nova de `ENVIRONMENT`;
- `AeatReleaseGateTest`;
- JavaScript;
- cap assertion concreta del UC-009.

El primer tall observat amb el patró és posterior a un run UC-009 completament verd del mateix repositori i del mateix workflow.

La causa exacta d'admissió/runner/Actions no és visible des dels logs disponibles i **no s'ha d'inventar**. L'estat auditable és:

> CI GitHub Actions no executable fins a passos / causa d'infraestructura o admissió no determinada.

## 3. Conseqüència per a l'auditoria

- No marcar el HEAD del PR #213 com a PASS.
- No marcar les modificacions del PR #213 com a FAIL funcional.
- Conservar els PASS històrics (#133, #184, #192) només per als commits corresponents.
- Exigir una execució real de passos abans de merge/release si el CI torna a estar disponible.
- Producció continua NO-GO independentment d'aquesta incidència.

## 4. Verificacions estàtiques complementàries del PR #213

S'ha comprovat documentalment/codi que:
- el constructor nou de `SerialWorker` és retrocompatible perquè el nou paràmetre té default;
- `AeatSubmissionAttemptRepository` també manté default `preproduction`;
- la taula `aeat_submission_attempt` defineix `ENVIRONMENT VARCHAR(20) NOT NULL`, compatible amb `preproduction` i `production`;
- TEST deriva `submissionEnvironment=preproduction`;
- PROD deriva `submissionEnvironment=production`;
- `SoapTransport` usa la mateixa semàntica a la metadata d'evidència;
- les plantilles runtime TEST/PROD utilitzen els endpoints canònics exigits pel transport;
- PROD continua tancat per `AeatReleaseGate`.

Aquestes comprovacions no substitueixen l'execució de tests.
