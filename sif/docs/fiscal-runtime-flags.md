# Flags fiscals independents (candidat, NO-GO PROD)
 
Configurar al runtime privat PAY/SIF de cada entorn (DEV, TEST, PRE, PROD). WEB i INTRANET no són autoritats fiscals independents.

```ini
SIF_AEAT_ENABLED="0"
SIF_FISCAL_QR_ENABLED="0"
```

Valors 0/1, absència conserva el comportament anterior. El flag AEAT és una barrera addicional: no substitueix ni relaxa mode, endpoint, flags de cron o release gate. El worker serial i el lot s'aturen abans de tocar la cua, i els transports impedeixen enviar amb el flag desactivat. No s'interromp una petició que ja està en vol.

El QR de noves altes es congela al payload ALTA abans del hash quan està desactivat. Les altes antigues sense marcador mantenen el QR. El PDF omet imatge i llegenda; no altera documents custodiats. No es modifica l'emissió, la numeració, l'IVA ni el circuit de pagaments.

**NO-GO producció:** aquesta primera PR és una base tècnica, no l'aprovació del mode transitori. La cua i la cadena continuen registrant-se com abans. No reactivar l'enviament si s'han emès factures durant el període desactivat fins a decidir la classificació de registres, el tall de cadena i la política de cua; mai enviar automàticament el backlog transitori. Pendent validar consumidors del model de consulta, preflight, els fluxos que emeten ALTA fora d'InvoiceRepository si existeixen, dependències runtime i proves de PDF real, reintents, DB, cron i entorns. No canviar els valors reals ni integrar fins a acceptació.

Proves candidates: php sif/tests/run-fiscal-runtime-flags-no-db.php; php sif/tests/run-pdf-fiscal-unit.php; php sif/tests/run-uc004-branded-fiscal-pdf-no-db.php; proves de worker serial i lot amb bandera off i sense mutació SQL/SOAP.

## Segona capa de protecció

Els workers serial/lot20 i FiscalQueueProcessor també retornen sense accés SQL ni recuperació de bloquejos amb AEAT desactivat. El cron lot20 registra AEAT_SEND_DISABLED. El model de consulta verifica el hash de l'ALTA original (no l'últim registre correctiu) i retorna `fiscal_qr_enabled=false` i `qr=null` quan correspon, independentment del runtime actual. El runner sense BD inclou les quatre combinacions i sentinelles contra accés SQL/transport. La prova d'integració del model comprova reactivació posterior. Proves pendents d'execució; no és autorització de desplegament.

## Auditoria 01 — barrera pròpia de FlowControlledTransport (02/12/2026)

`send()` comprova `FiscalRuntimeFlags::aeatEnabled()` abans del HOLD persistent, de qualsevol SQL i de delegar al transport. Si està desactivat, llança `AeatNotSentException('AEAT_SEND_DISABLED')` fora dels blocs de captura: no modifica `NEXT_SEND_AT`, no aplica el delay de 60 s i no envia. Configuració invàlida també falla abans dels efectes. Amb AEAT habilitada es preserva el control de flux UC-077, inclosos HOLD, espera i tractament de respostes incertes. El QR és independent. Proves de regressió candidates amb PDO i transport sentinella; execució pendent. No autoritza reactivació, merge ni desplegament.

## Inicialització privada en invocacions directes

`FiscalRuntimeFlags` carrega el mateix `config/load-runtime-secrets.php` que el bootstrap normal, abans de llegir qualsevol flag runtime, fins i tot si el consumidor només ha carregat l'autoloader. Es manté la resolució existent (fitxer explícit, PAY pla o niat), una única càrrega per procés i el comportament anterior si no hi ha fitxer o flag. La càrrega incompleta o un valor invàlid no poden donar pas a l'enviament. La lectura del marcador immutable de QR històric no depèn de l'entorn actual. Els release gates no canvien.

Proves de regressió a executar en processos CLI independents (sense BD ni HTTP):

```sh
php sif/tests/run-fiscal-runtime-private-bootstrap-no-db.php off
php sif/tests/run-fiscal-runtime-private-bootstrap-no-db.php legacy
php sif/tests/run-fiscal-runtime-private-bootstrap-no-db.php invalid
php sif/tests/run-fiscal-runtime-private-bootstrap-no-db.php malformed
```

No implica canviar els valors reals ni autoritzar el desplegament.

## Auditoria 03 · preflight i enviament independent (02/12/2026)

`technical_ready` conserva totes les comprovacions prèvies de cada canal; `aeat_send_enabled` reflecteix el flag del PAY/SIF; `ready_to_send` exigeix ambdós. `ready` legacy del servei/API i `ok`/exit 0 del CLI continuen conservadors per evitar falsos GO. El CLI amb preparació correcta i flag 0 retorna `AEAT_SEND_DISABLED`, exit 1 i diagnòstic tècnic correcte. El JSON privat canònic i el resum Comvive preserven les dues dimensions. El probe de logs no acredita preparació tècnica; els helpers web només comproven configuració/certificat i sempre retornen ready_to_send=false. La Intranet no infereix l'activació si falta el camp (API antiga). Cap diagnòstic autoritza una remissió, ni relaxa gates de cron, schema, cadena, F3, HOLD o release; flag malformat continua fail-closed. No s'ha decidit el backlog transitori. Proves candidates: AeatPreflightTest, AeatWorkerPreflightScriptTest, AeatOperationsPreflightContractTest i matriu CLI/API/Comvive/Intranet amb flag 0/1 i error tècnic. No executades.
