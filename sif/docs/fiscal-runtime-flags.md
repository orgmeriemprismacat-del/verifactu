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
