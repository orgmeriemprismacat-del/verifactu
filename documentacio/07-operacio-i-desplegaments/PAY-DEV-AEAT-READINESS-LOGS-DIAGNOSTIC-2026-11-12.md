# PAY-DEV — diagnòstic de logs del preflight AEAT (12/11/2026)

## Símptoma

Després d'integrar l'inspector operatiu del worker AEAT, una execució a Comvive no ha renovat els dos fitxers privats esperats:

- private/logs/postpayment-aeat-readiness-last.json
- private/logs/aeat-preflight-last.json

**No hi ha evidència d'enviament AEAT ni cal executar-ne cap per investigar-ho.** El codi nou de l'inspector no modifica els escriptors d'aquests dos informes. Si falten tots dos, cal revisar l'entrada del cron i les condicions prèvies a executar el preflight.

## Scripts i fitxers exactes

| Script PHP CLI (sense arguments) | Informe esperat |
| --- | --- |
| scripts/comvive-postpayment-aeat-readiness.php | Els dos: postpayment-aeat-readiness-last.json i aeat-preflight-last.json |
| scripts/preflight-aeat-worker.php | Només aeat-preflight-last.json |
| scripts/comvive-postpayment-aeat-test.php | Només postpayment-aeat-test-last.json (OFF per defecte, amb flag d'enviament separat) |
| scripts/comvive-aeat-readiness-log-diagnostic.php | Només aeat-readiness-log-probe-last.json; imprimeix també JSON en stdout |

Les rutes dels logs són **relatives a l'arrel del SIF desplegat**, dins de la seva carpeta privada: no copiar-les a public/, ni canviar permisos globals, ni crear una segona base de dades.

## Primera comprovació segura: CLI de diagnòstic

Desplegar la correcció de logs de la PR corresponent (la nova entrada ja consta al manifest PAY), i executar des de Comvive **sense arguments** el fitxer:

  scripts/comvive-aeat-readiness-log-diagnostic.php

No utilitza DB, AEAT, SMTP, certificats ni secrets en el JSON de sortida. Comprova si:

- La configuració de l'entorn es pot carregar, SIF_ENV és development i AEAT és test;
- Hi ha el wrapper, el preflight canònic i l'inspector AEAT;
- Existeix la carpeta private i no és un enllaç simbòlic, i coincideix amb la ruta canònica;
- Es pot crear/utilitzar private/logs i escriure un JSON atòmic amb permisos 0600;
- Els dos fitxers habituals ja existien (només booleans, no contingut).

**Resultat esperat:** stdout mostra diagnostic_version=AEAT_READINESS_LOG_PROBE_V1, status=LOG_WRITE_PROBE_OK, checks.probe_saved=true i ok=true. El mateix resum s'haurà desat a private/logs/aeat-readiness-log-probe-last.json. No és un preflight fiscal ni una autorització per enviar cap factura.

**Altres resultats:** RUNTIME_CONFIG_UNAVAILABLE, NOT_DEV_ENVIRONMENT, PRIVATE_ROOT_UNAVAILABLE_OR_NONCANONICAL, PRIVATE_LOG_DIRECTORY_UNAVAILABLE, PRIVATE_LOG_WRITE_FAILED, AEAT_MODE_NOT_TEST, REQUIRED_AEAT_SCRIPT_MISSING o PROBE_TARGET_UNSAFE. Si el fitxer privat no es pot escriure, el codi apareix tant al JSON de stdout com a l'error de la tasca Comvive, sense revelar rutes ni credencials.

## Segona comprovació: preflight real, encara sense enviament

Si LOG_WRITE_PROBE_OK:

1. Confirmar que la tasca Comvive s'executa en **PHP CLI** i apunta a scripts/comvive-postpayment-aeat-readiness.php de la versió actual (no al direct preflight ni al worker d'enviament).
2. Executar-lo sense arguments i mantenir SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED=0. Aquest flag no cal per a la consulta de lectura.
3. Recuperar els dos JSON privats. Fins i tot un error d'auditoria AEAT hauria de deixar la seva evidència de bloqueig si el bootstrap i la carpeta de logs funcionen.
4. Si cap s'actualitza, mirar el codi retornat per la tasca Comvive: AEAT_READINESS_CONFIG_BOOTSTRAP_FAILED, AEAT_READINESS_REPORT_ARM_FAILED, AEAT_READINESS_PREFLIGHT_BOOTSTRAP_FAILED o AEAT_READINESS_SETUP_FAILED.
5. Si el diagnòstic nou ha passat però el wrapper continua sense deixar cap evidència, verificar **la ruta real de la tasca cron i el paquet FTP desplegat**: executar un script antic o un altre wrapper no executarà la nova lògica. No corregir-ho alterant fiscal_queue, ledger, triggers o globals MySQL.

## Garanties

Cap nou entorn ni base de dades, cap DDL/DML fiscal, cap accés de xarxa, cap enviament ni activació AEAT. El diagnòstic només crea el seu **propi** fitxer privat separat i no falsifica ni sobreescriu els dos informes del preflight. Les proves offline es troben a sif/tests/run-aeat-readiness-logs-no-db.php i no substitueixen l'execució real del cron.
