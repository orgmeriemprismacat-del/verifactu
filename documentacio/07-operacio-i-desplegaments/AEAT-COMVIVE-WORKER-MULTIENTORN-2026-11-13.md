# Worker AEAT Comvive: un sol nom a DEV, TEST, PRE i PROD

Data: 13/11/2026. Disseny de llançament sense arguments CLI per als dominis PAY de PrisMa.

## Nom únic

Als quatre entorns, la ruta relativa dins de PAY és:

    scripts/comvive-postpayment-aeat-worker.php

Comvive ha de programar el PHP CLI sense arguments, cada minut només quan
l'entorn estigui autoritzat. No programar simultàniament run-aeat-worker.php ni
comvive-postpayment-aeat-test.php: són peces internes del mateix circuit.

El llançador no canvia de nom quan es trasllada un release d'un entorn a l'altre.
Interpreta estrictament la configuració privada, no els arguments del cron ni
les peticions HTTP.

| SIF_ENV | Destinació | Selecció interna | Flag Comvive independent | Estat inicial |
| --- | --- | --- | --- | --- |
| development | AEAT TEST | Wrapper comvive-postpayment-aeat-test.php, que crida --send-test | SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED | Segons DEV existent |
| test | AEAT TEST | run-aeat-worker.php --send-test | SIF_POSTPAYMENT_AEAT_TEST_TEST_ENABLED | 0 (OFF) |
| preproduction | AEAT TEST | run-aeat-worker.php --send-test | SIF_POSTPAYMENT_AEAT_TEST_PRE_ENABLED | 0 (OFF) |
| production | AEAT PROD | run-aeat-worker.php --send-production | SIF_POSTPAYMENT_AEAT_PRODUCTION_CRON_ENABLED | 0 (OFF) |

L'accés HTTP al llançador està bloquejat. No accepta arguments; el target el
determina exclusivament SIF_ENV i SIF_AEAT_MODE amb endpoint oficial pinat.
Una discrepància falla abans de cap operació fiscal.

## Què fa cada component

- comvive-postpayment-aeat-worker.php: selector segur del destí i comprovació
  d'autorització del cron.
- AeatComviveEnvironmentPolicy: comprovació exacta d'entorn, mode, endpoint,
  flag, i connexió a la BD esperada. TEST ha d'usar sif_test, PRE sif_pre, PROD
  factures; tots tres exigeixen credencials SIF_DB_* explícites.
- comvive-postpayment-aeat-test.php: wrapper DEV validat anteriorment; manté
  private/logs/postpayment-aeat-test-last.json, sense regressions.
- AeatComviveWorkerResultRecorder: log per TEST/PRE/PROD, sense NIF, dades
  de factura, XML, credencials, certificats o release_id. Escriu de forma atòmica
  a private/logs/postpayment-aeat-worker-last.json.
- run-aeat-worker.php: motor SIF compartit, que valida per segona vegada el
  mode/endpoints i certificats, el preflight, l'esquema i la cadena fiscal;
  el worker reclama 1 registre per execució i aplica bloqueig per emissor.
- AeatReleaseGate i SoapTransport: a PROD només, validen el release aprovat,
  l'endpoint oficial i els permisos en el moment de construir/enviar.

## Política de PRODUCCIÓ

**La integració del codi mai autoritza per si sola enviaments en producció.**
S'han de superar totes aquestes condicions independents:

1. SIF_ENV=production i SIF_AEAT_MODE=production.
2. SIF_DB_DSN de factures amb SIF_DB_USER/SIF_DB_PASSWORD explícits.
3. SIF_POSTPAYMENT_AEAT_PRODUCTION_CRON_ENABLED=1, autoritzat per operacions.
4. SIF_AEAT_PRODUCTION_ENABLED=1, independent del cron.
5. SIF_AEAT_RELEASE_ID vàlid i fitxer privat SIF_AEAT_RELEASE_GATE_FILE amb
   aprovació, identitat, mode, endpoint i release ID verificats.
6. Certificat de producció usable, esquema SIF i chain audits complets,
   preflight vàlid i release provat en PRE.

La bandera d'AEAT TEST mai serveix per habilitar PROD. No hi ha fallback de
PROD cap a l'endpoint de proves ni de TEST/PRE cap al de producció.

TEST i PRE també són OFF fins que s'autoritzin independentment:
SIF_POSTPAYMENT_AEAT_TEST_TEST_ENABLED=1 i
SIF_POSTPAYMENT_AEAT_TEST_PRE_ENABLED=1, respectivament.
PRE conserva l'auditoria completa de migracions i cadena existent al motor.

## Desplegament i crons

Exemples d'ordres (un cron per entorn; canvia només el domini):

    php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-postpayment-aeat-worker.php > /dev/null
    php-cli /furanet/sites/pay-test.prisma.cat/web/htdocs/scripts/comvive-postpayment-aeat-worker.php > /dev/null
    php-cli /furanet/sites/pay-pre.prisma.cat/web/htdocs/scripts/comvive-postpayment-aeat-worker.php > /dev/null
    php-cli /furanet/sites/pay-prod.prisma.cat/web/htdocs/scripts/comvive-postpayment-aeat-worker.php > /dev/null

La ruta dels dominis TEST/PRE/PROD és una convenció de desplegament a verificar
al panell Comvive de cada domini, no una ruta observada directament.

DEV, si el cron és actiu, es pot mantenir com està després de publicar la mateixa
versió del fitxer. TEST/PRE/PROD no s'han d'activar fins que s'hagin revisat
els resultats del preflight i les bases de dades respectives.
No hi ha cap activació real ni càrrega FTP efectuada en aquesta PR.

## Diagnòstic del resultat

TEST, PRE, PROD: private/logs/postpayment-aeat-worker-last.json.
DEV: private/logs/postpayment-aeat-test-last.json.

- status=BLOCKED: la tasca està desactivada o el release no és admissible.
- status=BLOCKED_OR_FAILED: fallada de configuració, transport, auditoria o cua.
- status=SUCCEEDED: el CLI ha executat correctament un pas del worker; no implica
  que l'AEAT hagi ACCEPTED el registre.
- worker_result.aeat_status=ACCEPTED / ACCEPTED_WITH_ERRORS / REJECTED: estat
  fiscal real si hi ha hagut un intent completat.
- worker_result.processed_job=false: no s'ha enviat cap registre en aquell pas.

Mai modificar fiscal_queue o factura_registres manualment per continuar, no
alterar HASH_FACT/FechaHoraHusoGenRegistro i no reintentar un REVIEW incert.
La política de continuïtat davant un REJECTED definitiu segueix les comprovacions
ja incorporades en FiscalQueueSchedulingHead.

## Proves preparades

- sif/tests/run-aeat-comvive-multi-env-policy-no-db.php: env/mode/endpoint,
  flag de cada domini, DSN explícit i prevenció d'herència DEV -> PROD.
- sif/tests/run-aeat-comvive-multi-env-launcher-no-db.php: execució aïllada del
  mateix llançador, stub de worker, release gate denegat, log sense dades
  privades i rebuig d'arguments extra.

No equivalen a una connexió AEAT ni a proves E2E. Validar primer en DEV i TEST,
després PRE; per a PROD requerir validació operativa expressa.

### Actualització de ruta (24/12/2026)
La tasca llegible individual de Comvive és `htdocs/scripts/cron/aeat/factures-enviar-registres-aeat.php`; delega al llançador multientorn documentat, sense modificar les autoritzacions. Els exemples anteriors de llançador directe són històrics/compatibilitat, no una segona tasca. En mode transitori la tasca continua pausada i no s'activa cap flag. S'ha de conservar la separació DEV/TEST/PRE/PROD i resoldre el backlog (#2119) abans d'autoritzar reactivació fiscal.
