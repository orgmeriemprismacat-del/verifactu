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

## Auditoria 05 — cua acumulada i activació fiscal (02/12/2026)

Decisió: [#2119](https://github.com/orgmeriemprismacat-del/verifactu/issues/2119) recull la feina ajornada fins a la preparació de l'activació definitiva de VeriFactu. No s'ha de mantenir l'AEAT TEST activa durant el transitori. Es preveu estudiar una validació puntual a TEST just abans del tall fiscal, preferiblement en una còpia aïllada si és viable. No s'autoritza ara enviar dades reals a TEST ni habilitar TEST des de PROD.

Configuració de referència segura per al transitori PROD:

```ini
SIF_AEAT_ENABLED="0"
SIF_FISCAL_QR_ENABLED="0"
SIF_AEAT_PRODUCTION_ENABLED="0"
SIF_POSTPAYMENT_AEAT_PRODUCTION_CRON_ENABLED="0"
```

Els registres, hashes i la cua es continuen generant sense modificar el FIFO, els repositoris ni els estats. Les barreres existents de release i cron es mantenen. L'activació de l'enviament per si sola no és una classificació fiscal: **NO-GO per a la reactivació fiscal de PROD fins a tancar #2119**, definir la cadena, conciliar intents previs i acreditar la política del backlog i la separació TEST/PROD. No marcar registres com SENT fictíciament ni eliminar-los. No modificar els secrets desplegats. Aquesta decisió no aixeca els altres controls de la PR #2000 ni autoritza el seu merge o desplegament sense acceptació tècnica. Els exemples no són un mecanisme persistent de bloqueig del backlog; aquesta protecció específica queda a #2119.

## Pausa voluntària i alertes operatives (punt 04)

Amb `SIF_AEAT_ENABLED=0`, el preflight CLI/API no aplica el llindar ordinari `DUE_QUEUE_THRESHOLD` (es conserva el recompte due). No significa que els registres estiguin acceptats ni que es puguin enviar en reactivar el flag. La lectura de cua continua activa: reintents i PENDING amb intents previs, intents STARTED/UNCERTAIN més recents, PROCESSING, REVIEW, DEAD_LETTER, intents esgotats, locks caducats i flow-control HOLD mantenen avisos. Les mètriques de pausa són obligatòries per no silenciar una cua desconeguda. Els avisos persistits d'integritat, publicació al panell i correu de suport són independents i no es desactiven.

CLI: `technical_ready` reflecteix la comprovació tècnica i d'incidències; `ok` i `ready_to_send` són false durant la pausa; el report privat DEV mostra `AEAT_SEND_DISABLED` només si no hi ha errors. API: `ready=false` i `aeat_send_enabled=false`; el panell mostra un avís informatiu separat. Un error real manté el preflight KO. Amb flag actiu es recupera la política original de llindars. Cap mutació de cua, ledger ni configuració real. Pendent validar en MySQL 8 i coordinar la integració amb els altres punts de la PR #2000; no s'autoritza cap reactivació automàtica.

## Auditoria 03 · preflight i enviament independent (02/12/2026)

`technical_ready` conserva totes les comprovacions prèvies de cada canal; `aeat_send_enabled` reflecteix el flag del PAY/SIF; `ready_to_send` exigeix ambdós. `ready` legacy del servei/API i `ok`/exit 0 del CLI continuen conservadors per evitar falsos GO. El CLI amb preparació correcta i flag 0 retorna `AEAT_SEND_DISABLED`, exit 1 i diagnòstic tècnic correcte. El JSON privat canònic i el resum Comvive preserven les dues dimensions. El probe de logs no acredita preparació tècnica; els helpers web només comproven configuració/certificat i sempre retornen ready_to_send=false. La Intranet no infereix l'activació si falta el camp (API antiga). Cap diagnòstic autoritza una remissió, ni relaxa gates de cron, schema, cadena, F3, HOLD o release; flag malformat continua fail-closed. No s'ha decidit el backlog transitori. Proves candidates: AeatPreflightTest, AeatWorkerPreflightScriptTest, AeatOperationsPreflightContractTest i matriu CLI/API/Comvive/Intranet amb flag 0/1 i error tècnic. No executades.

## Consolidació 24/12/2026 — mode transitori

[DEC-SIF-TRANSITORI-FLAGS-2026-12-24-01](../../00-control/01-governanca/DEC-SIF-TRANSITORI-FLAGS-2026-12-24-01.md): reconciliació selectiva de #2000 i #2115–#2118 sobre main 5e9d8b939e53a516494735e95199a2b83823a021. Mostres completes SIF 0/0; fitxers reals no modificats. Els workers de PDF i preview fan lazy el codificador; el manifest incorpora les dues classes noves. Matriu sintètica tFPDF/Dompdf F1, R1-I, R1-S i multipàgina amb/sense QR (16 variants); readback amb ABSÈNCIA acreditada per ALTA original. Diagnòstics sintètics de capacitat QR no són emissió fiscal.

El correu de CURS conserva els gates de recipient i hash PDF. Nova excepció només amb pausa runtime i marcador immutable d'emissió AEAT OFF (independent del QR), estat PENDING, una ALTA i una cua sense intents/lock. No altera estats ni concedeix remissió. El marcador no resol classificació de backlog: #2119 continua bloquejant qualsevol reactivació. El preflight separa technical_ready, aeat_send_enabled i ready_to_send; un KO tècnic no es converteix en pausa voluntària. No modificar els secrets de cap entorn.

Proves candidates: run-fiscal-runtime-flags-no-db.php (matriu i sentinelles de transports/cua/correo); run-fiscal-runtime-private-bootstrap-no-db.php; run-lazy-qr-worker-no-db.php; run-uc054-queue-alerts-pure.php; FiscalInvoiceDocumentModelBuilderTest (persistència de la pausa i QR, reactivació i intents); AeatRuntimeTemplatesTest; AeatWorkerPreflightScriptTest, AeatOperationsPreflightContractTest; verify-pdf-qr-matrix.php. Execució PHP/MySQL/readback real pendent.

### Revisió de continuïtat del correu i diagnòstic (24/12/2026)

No es modifica cap plantilla, transport SMTP, destinatari, política DEV/PRE, outbox ni flux original de correu. El guard existent de CURS continua sent l'única excepció nova a l'espera d'acceptació AEAT: l'ALTA transitòria acreditada encara ha d'esperar un PDF privat READY i tornar a verificar destinatari i hash després del claim. La resta de correus de pagament no depenen d'aquesta excepció. No es canvien els criteris de DEC-SIF-TRANSITORI-FLAGS-2026-12-24-01.

El diagnòstic privat postpagament conserva ara les tres dimensions de preflight i exposa separadament el flag QR per a **noves** factures; la inicialització del codificador continua sent un diagnòstic de capacitat, no un requisit per a una alta sense QR ni un criteri per reclassificar documents antics. Cap canvi addicional a la funcionalitat o ACL de la intranet.

Evidència local: Node --check del JS PASS; comprovació estàtica de manifest únic, quatre mostres 0/0, tres fàbriques lazy i sis barreres d'enviament PASS; consulta de prova de cua executada amb SQLite sintètic (sense intents, amb intent previ, múltiples registres i múltiples cues) PASS. Això no acredita MySQL ni l'execució del guard PHP. S'han alineat les regressions UC014/UC058 amb ACCEPTED_WITH_ERRORS i amb la pausa explícita; la prova d'integració comprova WAIT_AEAT per al PENDING històric o intentat i WAIT_PDF per a l'ALTA transitòria sense PDF. Pendents d'execució PHP/MySQL i readback PDF real, sense desplegament ni activació.
