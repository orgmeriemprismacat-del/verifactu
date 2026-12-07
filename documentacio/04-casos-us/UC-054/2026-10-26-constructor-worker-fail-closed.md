# UC054 · Entrada directa al worker: configuració invàlida rebutjada abans de BD

**Base candidata #1297:** `216b265883907f6fd27c8cf48d7d732ebb0304ee`. **Main reconsultat:** `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`. Canvi sobre la mateixa candidata, sense front competidor, merge ni activació.

## Defecte i implementació

El CLI/config ja rebutja max_attempts<1, base_retry_seconds<1 i max_retry_seconds<base. El consumidor que instancia `SerialWorker` directament no passava per aquesta frontera: el constructor acceptava valors invàlids i runOnce arribava a GET_LOCK i INSERT IGNORE d'aeat_worker_state abans que `FiscalQueueProcessor` els rebutgés. No s'acredita un incident en hosting; és una via executable de configuració incorrecta.

**Corregit a `sif/src/Aeat/SerialWorker.php`:** el constructor aplica la mateixa validació existent abans de ledger, locks, inicialització d'estat o transport. No canvia llindars, tipus admesos pel contracte PHP, backoff, configuració vàlida, destí, context ledger ni gates de producció. El processador conserva la validació pròpia per als seus consumidors directes; no es crea una classe o worker alternatiu ni una nova política fiscal.

**Prova nova:** `php sif/tests/run-uc054-worker-constructor-no-db.php`. Worker i autoload reals amb PDO doble que prohibeix query/prepare/exec i transport que prohibeix enviar. Sis configuracions invàlides i quatre vàlides, incloent límits enters. Abans: sis FAIL i quatre PASS, exit 1. Després: deu PASS, exit 0. Regressions CLI bootstrap, retry config i contracte CLI/API executades també; veure [evidència exacta](../../05-proves-i-evidencies/UC-054/2026-10-26-constructor-worker-offline.json). No es prova runOnce ni SQL real amb aquests dobles.

Workflow UC054 ampliat amb trigger, lint i execució d'aquest runner. Manifest de procedència repinat: 176/176 pins coherents (73 fonts + 103 auxiliars); SerialWorker ja és al manifest PAY i no cal afegir runtime ni canviar la seva clausura. Configuració efectiva, secrets, 503 i PROD OFF intactes.

## Vigència i límits

**SUPERADA PER aquesta correcció en branca** qualsevol lectura de la validació de CLI com a garantia suficient per al constructor directe. Els PASS anteriors continuen vinculats als seus SHA; no s'atribueixen al nou HEAD automàticament. La continuació tanca aquesta manca de codi de l'entrada directa, no ratifica PROP-UC054-QUEUE-HEAD-2026-10-18-01 ni certifica la UC global integrada.

MySQL, concurrència, gate global UC009 #1309, HTTP/auth, AEAT TEST, SMTP i hosting continuen **NO EXECUTATS / AJORNATS**. Cap SQL/migració, merge, FTP, flag, retirada de 503, certificat o desplegament.
