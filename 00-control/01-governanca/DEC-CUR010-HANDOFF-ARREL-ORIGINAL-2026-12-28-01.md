# DEC-CUR010-HANDOFF-ARREL-ORIGINAL-2026-12-28-01 · Traspàs del fill ordinari des de l'arrel persistent

- **Data:** 28/12/2026.
- **Aprovació i abast:** instrucció de Meriem de corregir el circuit d'anul·lació fins al final i integrar a main, en mode transitori i sense activar flags. Correcció tècnica CUR-010, amb integració interna UC-006/FAC-044; cap nova regla econòmica.
- **Evidència real comunicada:** DEV, `OWNER_STEP · PREVIEW_UNAVAILABLE_OR_EXECUTION_BLOCKED · OWNER_PREPARE_CANONICAL_HANDOFF · SifInternalApiClient.php:2084`, referència 11f8df2e5dcb3054. La línia del client converteix una resposta HTTP o estructura no vàlida de `course_cancellation_child` en excepció genèrica; aquesta evidència no identifica el motiu HTTP de PAY.

## Decisió tècnica

L'arrel immutable del lot ja és llegida o creada de manera durable per `open` al canal HMAC de CUR010 i retornada per `EditionCancellationManifestRepository::decode` sota la mateixa concessió d'admissió de l'edició. El canal antic de lectura de baixa individual té ACL i gates independents; repetir aquest accés en el traspàs no és una prova addicional del lease. Tampoc s'ha de canviar el canal antic ni relaxar la seva autorització.

- Conservar arrel i mapa de peticions UC006 persistides durant el callback actiu; comprovar digest, ordre del cens, estats originals, claus i correspondència exacta de totes les peticions. Acceptar cens buit.
- El lector privat d'INTRA selecciona exclusivament el fill ORDINARY del mateix actor i petició original, sota el mateix lease i marcador d'admissió. `CourseCancellationBatchExecutor` manté el pla de fets reavaluat i `runCourseCancellationChild` manté `batchBinding` i fence abans/després dels efectes. FAC044 usa el mateix binding amb les seves pròpies comprovacions i ACL.
- PAY continua rellegint els fills i els rebuts durables, sota les seves transaccions, i no es confia un resultat HTTP com a ACK. Cap nova crida a PAY des del lector dins d'una transacció WEB bloquejada. No sintetitzar una petició perduda ni reassignar una matrícula. Netejar la memòria de l'arrel en sortir del callback.
- Conservar les autoritzacions UC006, FAC044, especialistes, reconciliació històrica, owner fiscal, idempotència, notificacions i controls per entorn. Diagnòstic segur `CUR010_CHILD_BINDING_UNVERIFIED` per identitat persistent incoherent o fence no vigent. No modificació d'API pública, ni SQL, migració, cron ni flags.

**Alternatives descartades:** activar el flag de la ruta antiga o ampliar-ne l'ACL; crear una nova arrel; inferir el fill a partir de WEB; consultar un segon endpoint HMAC enmig d'un bloqueig WEB. Cap d'aquestes alternatives cal per al traspàs ni aporta acreditació superior al lot original.

## Evidència i estat

IMPLEMENTAT i PROVAT localment (PHP WASM, sense BD): 18 contractes nous de binding/identitat, lint dels cinc fitxers PHP, `test-course-status-execution-bridge-no-db.php`, `test-course-status-integrated-contract-no-db.php`, `test-course-status-ui-no-db.php`, `test-course-status-no-db.php`, `cur010-final-circuit-no-db.php`, `cur010-web-admission-fence-no-db.php` (contracte offline amb PDO de prova), `sif/tests/cur010-hmac-economics-no-db.php`, Node `cur010-workspace-regression.cjs` PASS. No operacions econòmiques o acadèmiques simulades com a prova d'entorn; les proves són locals, no acceptació de DEV. MySQL/HTTP/SMTP real i desplegament FTP NV.

## Desplegament DEV i recuperació

Pujar conjuntament els quatre fitxers de `intranet/app/`: `Cur010IntranetBatchOwner.php`, `CourseCancellationBatchExecutor.php`, `CourseStatusExecutionBridge.php`, `Cur010CommandDiagnostics.php`. Aquesta correcció no necessita cap fitxer nou a PAY ni WEB; mantenir les versions prèvies compatibles, inclosa la conciliació històrica de PR #2672 si encara no està desplegada. En LOGO 01/2027 recuperar la referència original `b9d3ae7f38c3b72f84b67bac139e87a6` com a Developer, sense crear una altra anul·lació. Revisar els rebuts durables i resum, sense inferir baixa, devolució o enviament per la desaparició de l'error. PRE/PROD no qualificats.
