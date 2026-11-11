# PAY-DEV · Verificar conjuntament AEAT TEST, PDF/QR i correu després de Redsys — 10/11/2026

## Cas concret

Per `375760856418` i `622133539556`, els cobraments `CONFIRMED` i factures `A2026/002923` i `A2026/002922` `ISSUED` ja estan al SIF. L'outbox de correu va passar a `PENDING` en la recuperació #1675. Les dues factures figuren amb `ESTAT_AEAT=PENDING` i zero files a `factura_documents`. Els diagnòstics privats del 10/11/2026 **sí** acrediten feines `fiscal_queue` i `document_job` en `PENDING`, amb **0 intents**, per a totes dues factures; els crons i el seu estat de desplegament no es poden inferir de la BD. A `postpayment-aeat-test-last.json`, l'executor figura `BLOCKED_OR_FAILED` amb `status=UNKNOWN`: era una limitació del report antic, no una resposta de l'AEAT. **No tornar a cobrar ni reemetre F1**.

## Diagnòstic únic, segur, sense SSH ni arguments

El codi inclou el nou script privat `sif/scripts/comvive-postpayment-pipeline-inspect.php`, per seleccionar-lo a Comvive «Ejecutar un archivo PHP» de manera puntual. Utilitza la llista de DS_ORDER ja configurada a `SIF_UC058_COURSE_RECOVERY_DEV_ORDERS` (màxim cinc, mai POST/navegador), i desa:

`htdocs/private/logs/postpayment-pipeline-last.json`

Els resultats inclouen per factura:
- `aeat.invoice_state`, `aeat.queue_state`, attempts i si hi ha `ALTA`; `MISSING_AEAT_JOB` indica absència de feina i no s'ha de fabricar cap registre. El resum `configs.aeat.queue_global` també mostra capçalera FIFO, `unresolved_dead_letter` i `flow_control_hold`: una factura PENDING pot quedar bloquejada per un registre fiscal anterior. Les dades provenen de `FiscalQueueMetricsRepository` sense reclamar la cua.
- `pdf.queue_state`, attempts i `pdf.ready_documents`; `MISSING_PDF_JOB` exigeix conciliació documental (hi ha `recover-missing-pdf-jobs.php` que per defecte és read-only).
- `mail.status` i `frozen_billing_recipient_matches`; en `PENDING`, la recuperació del correu no significa lliurament real.
- Configuració sense secrets: `configs.aeat.preflight.ready` i checks faltants, `configs.pdf.document_root_private_and_writable`, inicialització dels motors PDF/QR, SMTP QA/PHPMailer i flags. El script **no pot confirmar la programació del cron a partir de la BD**.
- No fa cap escriptura en SIF/WEB, no obre SMTP, no transporta a AEAT, no crea documents. Si la consulta falla, `REVIEW_REQUIRED`. El report de mode READ_ONLY tampoc no acredita readback del QR.

## Adaptadors Comvive per a operació ordinària (tots els jobs nous)

Cal desplegar els scripts següents a `htdocs/scripts/` i el recorder a `htdocs/src/Service/`, juntament amb les dependències del manifest. Són wrappers **privats CLI**, cadascun delega al servei canònic, no a un segon emissor.

| Adaptador Comvive sense arguments | Executor canònic | Flag privats (OFF per defecte) | Log privat |
| --- | --- | --- | --- |
| `comvive-postpayment-aeat-readiness.php` | `preflight-aeat-worker.php` (lectura) | Cap, no envia | `postpayment-aeat-readiness-last.json` |
| `comvive-postpayment-aeat-test.php` | `run-aeat-worker.php --send-test` | `SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED=1` | `postpayment-aeat-test-last.json` |
| `comvive-postpayment-pdf.php` | `run-document-worker.php` | `SIF_POSTPAYMENT_PDF_DEV_ENABLED=1` | `postpayment-pdf-last.json` |
| `comvive-postpayment-course-mail.php` | `process-course-notification-outbox.php` | `SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED=1` | `postpayment-course-mail-last.json` |

**NO programar-los com RUN fins revisar el report i les cues.** Les tres flags OFF poden romandre absents o valdre `0`. Comvive només admet «Executar un fitxer PHP» sense paràmetres; per això l'adaptador AEAT injecta exclusivament el paràmetre fix `--send-test`, i el propi worker valida el certificat, el mode i l'endpoint oficial abans de transport. Mai s'utilitza `--send-production`.

L'executor PDF no genera F1 ni crida AEAT, només consumeix `document_job.PENDING/RETRY` amb custòdia privada immutable i QR fiscal. Si hi ha factura sense job, usar el recuperador documental **després de confirmar-ne l'elegibilitat**; no crear el job manualment.

L'executor de correu DEV envia exclusivament a la bústia QA de `SIF_DEV_SMTP_TEST_RECIPIENT`, per més que `confirmed_billing.email` sigui el destinatari congelat. El consumidor CURS comprova que el CHARGE existeix, que el destinatari coincideix amb el contacte fiscal ALTA, que `ESTAT_AEAT=ACCEPTED` i que `factura_documents` té un únic PDF `READY` amb hash i contingut verificats. Prepara l'adjunt abans del claim, repeteix controls després i no lliura res si el PDF/AEAT estan pendents. No converteix un resultat SMTP ambigu en un reenviament automàtic.

## Diagnòstic nou del bloqueig AEAT / PDF / correus (continuació 11/11/2026)

El preflight anterior de `PostPaymentPipelineInspector` comprovava sobretot la configuració AEAT, i deia `ready=true`; **això NO acreditava l'esquema complet de les migracions**. `run-aeat-worker.php` també executa `MigrationRunner::inspect` sobre els fitxers SQL versionats abans de començar a consumir la cua. Una migració pendent, hash alterat o columna absent pot impedir l'enviament encara que el certificat i l'endpoint TEST siguin correctes.

**Primer executar únicament el fitxer privat** `htdocs/scripts/comvive-postpayment-aeat-readiness.php` a Comvive com a tasca puntual `Ejecutar un archivo PHP`. Sense paràmetres, sense modificar flags i amb el mode AEAT TEST vigent. No executa cap enviament ni crea intents, i deixa l'informe sanejat:

`htdocs/private/logs/postpayment-aeat-readiness-last.json`

Interpretació dels camps de `worker_result`: `ready_to_send`, `configuration_failed_checks`, `schema_ready`, `schema_failed_count`, `schema_failed_checks` (fins a 30 noms tècnics, sense SQL ni valors), `queue_head_status`, `queue_due`, `queue_unresolved_dead_letter`, `alerts` i `error_stage`. Si `schema_ready=false`, **no executar encara AEAT**: corregir exclusivament les migracions requerides, sense alterar hashes ni recrear factures. Si `ready_to_send=true`, encara cal l'autorització operacional de la tasca real i verificar que el cap FIFO és processable.

Quan s'autoritzi explícitament `SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED=1`, l'executor `comvive-postpayment-aeat-test.php` continuarà delegant al worker original amb `--send-test`; si falla durant l'execució, `postpayment-aeat-test-last.json` podrà mostrar `stage` i `reason` sanejats. Fases: `TRANSPORT_SETUP`, `SIF_DATABASE`, `SCHEMA_AUDIT`, `INVOICE_TYPE_SCOPE`, `SERIAL_WORKER_SETUP` o `QUEUE_PROCESS`. Aquestes fases **no són codis de resposta de l'AEAT**. No reintentar sobre `REVIEW` / `DEAD_LETTER` o una operació remota amb confirmació incerta.

El worker PDF conserva l'algoritme original però ara retorna errors de fase `PRIVATE_STORAGE`, `SIF_DATABASE`, `RENDERER_SETUP`, `PROCESSOR_SETUP` o `DOCUMENT_QUEUE` al seu informe privat, en lloc d'imprimir l'excepció completa. L'inspector `postpayment-pipeline-last.json` afegeix `first_unfinished_stage` i `configs.cron.{aeat_test_dev_enabled,pdf_dev_enabled,course_fiscal_smtp_dev_enabled}`. Així `PENDING` amb 0 intents i flag `false` es pot distingir d'un processador fallit. Els correus fiscals només podran sortir quan `factura.ESTAT_AEAT=ACCEPTED`, el PDF privat consti `READY` i el contacte de facturació congelat coincideixi; les alertes del preflight no justifiquen enviar-los abans.

## Si no apareix cap log d'AEAT (diagnosi sense enviament)

**No confondre tres registres diferents:** `fiscal_queue` i els intents AEAT de MySQL, els resultats privats de les tasques Comvive, i les possibles respostes SOAP de l'AEAT. L'informe real de 10/11/2026 `postpayment-aeat-test-last.json` ja existia però mostrava `BLOCKED_OR_FAILED / UNKNOWN`; el mateix tall fiscal mostrava `fiscal_queue.PENDING` i `ATTEMPTS=0`. **No hi ha evidència que s'hagi contactat amb l'AEAT.**

- **Primer comprovar el desplegament FTP:** el nou `htdocs/scripts/comvive-postpayment-aeat-readiness.php` i les dependències del manifest estan només a la branca PR #1684 fins que es despleguin. Abans d'executar-lo, `htdocs/private/logs/postpayment-aeat-readiness-last.json` **no existeix**; no és cap fallada AEAT.
- **Si la tasca no s'executa:** revisar al panell de Comvive la ruta exacta a `htdocs/scripts/`, l'opció d'execució PHP i la sortida/error de la tasca. Un accés web HTTP a aquests scripts retorna 404 expressament; no és el procediment d'execució.
- **Si ha executat però no hi ha JSON:** revisar si existeixen `htdocs/private/` i `htdocs/private/logs/`, propietari i permisos d'escriptura del PHP CLI. El registrador exigeix rutes canòniques privades (sense symlinks), fitxer final sense symlink, i escriu atòmicament un JSON de només lectura per a l'operador. Si falla, el codi actualitzat emet `POSTPAYMENT_PRIVATE_REPORT_WRITE_FAILED` a stderr de Comvive; no envia credencials ni paths.
- **Si falla durant la configuració:** els wrappers AEAT carreguen ara el registrador **abans** de `config/sif.php`, de manera que `AEAT_CONFIG_BOOTSTRAP_FAILED` o `AEAT_READINESS_CONFIG_BOOTSTRAP_FAILED` queda registrat, si `private/logs` és escrivible. Això distingeix un `runtime-secrets.ini` incorrecte o absent d'una resposta del servidor AEAT.
- **Si la tasca AEAT queda sense JSON de sortida:** `postpayment-aeat-test-last.json` identifica `NO_MACHINE_RESULT / AEAT_WORKER_EXITED_BEFORE_RESULT`. El següent pas és executar **només el preflight de lectura**; no forçar `RETRY`, ni tocar `fiscal_queue`, ni tornar a registrar les factures.

El fitxer de read-only readiness no genera cap XML, resposta SOAP ni correu; aquests registres només apareixeran en el seu circuit quan una tramesa autoritzada realment arribi a executar-se. **Totes les comprovacions d'aquesta secció són de DEV i no autoritzen PROD.**

## Comprovació de cron quan no hi ha ni un sol JSON (11/11/2026)

Si **tots dos** `aeat-preflight-last.json` i `postpayment-aeat-readiness-last.json` no existeixen malgrat disposar dels scripts, no és possible atribuir l'error a l'AEAT. Abans de provar qualsevol transport, hi ha dos punts de sortida del codi observables només via tasca/servidor:

- Tots dos scripts tenen `PHP_SAPI !== 'cli'` i acaben abans del registrador. Cal que el panell Plesk/Comvive utilitzi **«Ejecutar un script PHP / Run a PHP script»**, ruta al PHP directament (no URL ni comanda `php`) i la **versió PHP seleccionada per a la tasca** compatible amb PAY; la del lloc web pot no ser la del cron.
- `preflight-aeat-worker.php` omet expressament la persistència privada si `SIF_ENV` no és `development`; si el runtime falla abans de carregar-la no tindrà aquest log. Els wrappers intenten registrar bootstrap abans de carregar SIF, però igualment requereixen un `private/` i `private/logs/` reals i escrivibles.

Per determinar el motiu sense la càrrega de cap dependència, s'ha creat **una prova temporal d'un únic fitxer**: `sif/scripts/comvive-aeat-cron-bootstrap-diagnose.php` → FTP `htdocs/scripts/comvive-aeat-cron-bootstrap-diagnose.php`. Seleccionar exclusivament aquest fitxer com a tasca PHP puntual. **No utilitza configuració privada ni llegeix el contingut de cap INI; no connecta a MySQL, AEAT, Redsys, SMTP, PDF ni crea cobraments.** Per evitar exposició web, si detecta una petició HTTP acaba amb 404. Només escriu el seu informe a:

`htdocs/private/logs/aeat-cron-bootstrap-last.json`

Si `private/logs` no és utilitzable, ho intenta a `htdocs/private/aeat-cron-bootstrap-last.json` com a alternativa; sempre imprimeix també el JSON a la **sortida de la tasca de Comvive** (sense secrets). Dins del JSON:

- `sapi`: `CLI`, `CGI_FCGI` o `OTHER`; només `CLI` és admès pels workers fiscals actuals.
- `php_version` / `php_82_or_later`: és **la versió de PHP del cron**, no la versió del navegador. Corregir-la a la tasca, no canviar el sistema fiscal.
- `entrypoint_layout_valid` i `required_files`: permeten identificar un script seleccionat en una carpeta incorrecta o dependències no desplegades.
- `runtime_ini_present` i `runtime_ini_readable`: només comprova existència/lectura, no mostra valors; `env_already_development=false` **no és necessàriament un error**, perquè el loader canònic encara no s'ha executat.
- `private_directory_usable`, `logs_directory_writable` i `report_written_to`: diferencien problemes de permisos/symlinks, `PRIVATE_LOGS`, `PRIVATE_ROOT` o `NONE`.

Si **ni el JSON ni la sortida de la tasca** existeixen, comprovar a Plesk/Comvive que s'ha fet **«Ejecutar ahora»** realment i consultar l'error de la tasca: molt probablement PHP no ha arribat a executar el fitxer correcte o hi ha una fallada d'arrencada prèvia al codi. Aquest probe es retira després d'identificar la causa; mai és un substitut dels crons originals ni autoritza els enviaments.

## 11/11/2026 · Correcció del diagnòstic Comvive que no generava JSON

En comparar amb `comvive-course-notice-recovery.php`, `comvive-redsys-queue-cron.php` i `comvive-postpayment-pipeline-inspect.php` s'ha observat una diferència real: la primera versió del `comvive-aeat-cron-bootstrap-diagnose.php` abandonava l'execució **si existia qualsevol** de `HTTP_HOST`, `REQUEST_METHOD` o `REMOTE_ADDR`, independentment del `PHP_SAPI`. Aquestes variables poden ser heretades per un procés PHP CLI; el script podia acabar en silenci abans d'escriure res. Els scripts canònics utilitzen `PHP_SAPI` per distingir peticions web.

**Correcció:** el diagnòstic només descarta contextos web reals quan `PHP_SAPI !== 'cli'` i hi ha indicadors conjunts de petició HTTP. En CLI, les variables HTTP heretades ja no fan sortir l'script. Informa `cli_http_environment_inherited` al JSON perquè aquest cas sigui identificable. Si falla l'escriptura privada, mostra `AEAT_CRON_PROBE_PRIVATE_WRITE_UNAVAILABLE` a stderr de Plesk, i sempre intenta mostrar el resum a stdout. Les altres salvaguardes i el caràcter de només lectura es conserven.

**Validació local de la causa:** amb PHP 8.4, `REQUEST_METHOD`, `HTTP_HOST`, `REMOTE_ADDR` i `SERVER_PROTOCOL` sintètics donaven `old_guard_blocks_cli=YES` i `new_guard_blocks_cli=NO`. S'ha afegit un test del fitxer real `run-aeat-cron-bootstrap-probe-no-db.php` que injecta aquests valors en una execució CLI. L'entorn Comvive continua sense verificar; aquest canvi no demostra que sigui l'únic problema real del hosting.

**Prova d'aïllament:** actualitzar **només aquest mateix fitxer** amb la versió de `main` a `htdocs/scripts/`; reutilitzar la configuració d'una tasca PHP que ja hagi generat `postpayment-pipeline-last.json`, canviant únicament el fitxer seleccionat. Executar una vegada amb «Run now», i observar stdout o `private/logs/aeat-cron-bootstrap-last.json` (fallback `private/aeat-cron-bootstrap-last.json`). Si no hi ha ni stdout ni fitxer, s'ha de revisar la ruta efectiva de la tasca i el resultat del panell; no té relació provada amb AEAT. **No executar el worker AEAT de transmissió en aquesta prova.**

## Ordre d'activació proposat

1. Després de desplegar, executar només `comvive-postpayment-pipeline-inspect.php` i revisar l'informe conjunt. Qualsevol AEAT `REVIEW/DEAD_LETTER` o PDF `ERROR` requereix conciliació específica, no un retry forçat.
2. Si el PDF job existeix `PENDING/RETRY` i el motor PDF/QR/arrel privada estan preparats, es pot activar el cron documental. Comprovar `factura_documents.READY` i executar lectura independent del QR final abans de qualificar-lo.
3. Si hi ha feina fiscal `PENDING/RETRY`, preflight `ready=true`, `SIF_AEAT_MODE=test`, endpoint de TEST oficial i cadena no bloquejada, autoritzar cron AEAT TEST, respectant controls de flux, evidència/CSV i incidències. Un `PENDING` no és necessàriament un error.
4. Només quan la cadena fiscal/documental s'hagi verificat, activar el cron de correu QA. `COURSE_PAYMENT_CONFIRMED` es mantindrà `PENDING` amb `WAIT_AEAT/WAIT_PDF` si aquests requisits no estan satisfets. Les proves SMTP DEV s'envien a QA, no a alumnes.
5. Tornar a inspeccionar fins observar `aeat.invoice_state=ACCEPTED`, `pdf.ready_documents>0` i `mail.status=SENT` en els dos casos. Els incidents Redsys originals queden per resoldre en el seu flux auditable i no es reencuen. Deixar el recuperador especial `SIF_UC058_COURSE_RECOVERY_DEV_ENABLED=0`.

**No recomanar executar AEAT TEST sobre dades d'una altra BD o passar el servidor al mode production per obtenir un PASS.** Ni els UUID del report, ni un job `COMPLETED`, ni la inclusió del QR com a PNG són prova de lliurament o verificació del PDF final: continua vigent `DEC-PDF-QR-FINAL-2026-10-12`.

## Estat i traçabilitat

PR de l'operativa: [DEC-UC014-POSTPAYMENT-PIPELINE-2026-11-10-01](../../../00-control/01-governanca/DEC-UC014-POSTPAYMENT-PIPELINE-2026-11-10-01.md). Prova offline: `sif/tests/run-uc014-postpayment-pipeline-offline.php`. La implementació és codi i dependències; **no acredita** FTP, cron Comvive, certificat AEAT TEST, motor PDF, transport SMTP ni E2E de les dues factures.
