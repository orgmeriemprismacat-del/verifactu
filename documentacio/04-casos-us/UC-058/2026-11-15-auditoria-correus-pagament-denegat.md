# UC-058 · Pagament TPV denegat: auditoria de l'enviament (15/11/2026)

## Petició i decisió vigent

La responsable vol que un pagament **realment denegat pel banc** provoqui l'avís per correu com al circuit original. Ja està acordat a `DEC-UC058-LEGACY-SMTP-I-AVISOS-2026-11-10-01`; aquesta revisió no canvia l'acord ni implica cap autorització automàtica d'SMTP, desplegament o PROD.

La referència `codi-drive/pay-prisma-cat-canvis-verifactu/doit.php` mostra els correus originals al comprador, a Gestió i a Resguard. El callback SIF nou, en canvi, guarda el KO signat com `redsys_notifications.STATUS='ERROR'` sense `CHARGE` ni factura i **no envia SMTP** dins de la transacció bancària.

## Diagnosi del codi de main

- `CourseLegacyNoticeOutboxPlanner` prepara `COURSE_TPV_DENEGAT_COMPRADOR`, `COURSE_TPV_DENEGAT_GESTIO` i `COURSE_TPV_DENEGAT_RESGUARD` per a `SOURCE_TYPE='CURS'`. Cal signatura, intent congelat, import coherent, absència de CHARGE i tall temporal.
- `comvive-course-legacy-notice-plan.php` és **INSPECT** per defecte. Només encola si s'activa expressament `SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED=1`. No és un enviament SMTP.
- `comvive-course-legacy-notice-mail.php` necessita el seu **cron privat**, `SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED=1`, `SIF_NOTIFICATION_SMTP_ENABLED=1`, cutoff vàlid i destinatari QA. A DEV tots els destinataris originals es redirigeixen a `SIF_DEV_SMTP_TEST_RECIPIENT`.
- Amb aquests dos processos sense executar/configurar, la denegació queda a `redsys_notifications`, **però no hi ha garantia de correu**. L'estat `SENT` de l'outbox és imprescindible per afirmar que l'SMTP va acceptar el missatge; el lliurament final a la bústia es comprova també a QA.
- Ni PACK, ni GRUP, ni REGAL tenen els tres missatges de denegació equivalents dins d'aquest planificador CURS. PRE/PROD no estan autoritzats pel cron DEV-only.

**Defecte de classificació detectat:** el planificador acceptava genèricament tot `RESPONSE_CODE >= 100`, inclosos resultats transitoris `9997–9999` o 3DS `8210/8220`. La candidata restringeix tant l'encolament com la **revalidació immediata anterior a SMTP** als rebutjos terminals coneguts `0101–0299`, `9754` i `9915`. Aquesta regla prové del contracte de refusos finals ja delimitat a la PR #1774; no incorpora la seva funció de reintents de cobrament.

## Via immediata proposada després de l'ACK Redsys — PR #1801

Arran de la petició posterior de la responsable, es prepara també un **intent d'enviament immediat** de dos avisos CURS: un a l'adreça congelada del comprador i un a `resguard.gestio@formacio.prisma.cat`. Gestió continua sent propietat del cron existent, que també revalida la presència dels dos altres rols.

La ruta canònica `sif/public/api/redsys/callback.php`, després de validar la signatura i confirmar la transacció, primer allibera el lock `DS_ORDER` i envia la resposta JSON a Redsys. **Només després**, si PHP-FPM confirma `fastcgi_finish_request()`, invoca `RedsysDeniedImmediateNotice` sense tornar a tocar el cobrament. El servei reconsulta una denegació definitiva coherent, encola en una transacció independent dues notificacions idempotents i intenta processar els dos UUID amb el worker privat original.

Això no significa fer SMTP dins la transacció ni dins de l'ACK bancari: l'acceptació de Redsys ja ha estat retornada quan comença la preparació de correus. Una caiguda en aquesta continuació pot deixar el lot sense preparar; per això **el cron original del planificador i el del worker segueixen essent necessaris com a recuperació**. `SENT` indica acceptació SMTP, `SENDING` ambigu mai es repeteix automàticament. Els flags, el cutoff, la taula de credencials i la redirecció QA no se salten. La versió DEV no envia al destinatari real.

Cal afegir `src/Service/RedsysDeniedImmediateNotice.php` al desplegament FTP, juntament amb les classes del planificador/compositor/política i `public/api/redsys/callback.php`. L'entrada s'ha afegit a `sif/config/pay-domain-deployment.json`; els tests nous es mantenen fora del runtime de producció.

**Proves pendents abans d'un GO a DEV:** PHP syntax/runner `sif/tests/run-uc058-denied-postack-wiring-no-db.php`, builder/manifest PAY, callback HTTP signat real després de commit i `fastcgi_finish_request`, encolament de dos missatges exactes, duplicat sense reenvio, SMTP QA i cron de recuperació. No hi ha prova de desplegament ni enviament real en aquesta auditoria.

## Verificació read-only a `sif_dev`

```sql
SELECT i.DS_ORDER, i.SOURCE_TYPE, n.RESPONSE_CODE,
       n.STATUS AS ESTAT_REDSYS, n.SIGNATURE_VALID,
       o.TEMPLATE_CODE, o.STATUS AS ESTAT_CORREU, o.CREATED_AT AS CREAT_CORREU
FROM redsys_payment_intent AS i
JOIN redsys_notifications AS n
  ON n.DS_ORDER = i.DS_ORDER AND BINARY n.DS_ORDER = BINARY i.DS_ORDER
LEFT JOIN notification_outbox AS o
  ON o.CORRELATION_ID = CONCAT('REDSYS|', i.DS_ORDER)
 AND o.TEMPLATE_CODE IN (
   'COURSE_TPV_DENEGAT_COMPRADOR',
   'COURSE_TPV_DENEGAT_GESTIO',
   'COURSE_TPV_DENEGAT_RESGUARD'
 )
WHERE i.SOURCE_TYPE = 'CURS'
  AND n.STATUS = 'ERROR' AND n.SIGNATURE_VALID = 1
ORDER BY n.ID DESC, o.ID DESC LIMIT 30;
```

Interpretació: absència d'outbox → no preparat; `PENDING` → no enviat; `SENDING` → ambigu, conciliar sense repetir; `FAILED` → revisar abans de reintentar manualment; `SENT` → SMTP acceptat pel worker, no prova de recepció final. L'absència de files de Redsys signades no permet deduir una denegació de la pàgina KO del navegador.

## Activació de prova a Comvive (NO executada)

1. Comprovar en PAY-DEV la versió de codi, la BD correcta i l'origen SMTP `web_dev.params.autentificacioPagament` en lectura; no mostrar `VALOR`. Comprovar igualment que no es manté actiu un emissor legacy que enviï el mateix avís.
2. Fixar `SIF_COURSE_LEGACY_NOTICES_START_AT` **després** de l'última notificació potencialment enviada per l'original, conforme al rellotge `DATETIME` de MySQL SIF. No inventar una data de tall ni permetre una recuperació indiscriminada de correus antics.
3. Executar només el preflight read-only `htdocs/scripts/comvive-course-legacy-notice-preflight.php`, revisar `htdocs/private/logs/course-legacy-notice-preflight-last.json`, sense posar cap flag ON fins que sigui `ready=true`.
4. Planificador privat `htdocs/scripts/comvive-course-legacy-notice-plan.php`: sense flag fa inspecció; amb `SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED=1` encola idempotentment fins a 20 denegacions per lot. Verificar `course-legacy-notice-plan-last.json` i les tres files `PENDING` de cada DS_ORDER.
5. Worker privat `htdocs/scripts/comvive-course-legacy-notice-mail.php`: autoritzar `SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED=1`, `SIF_NOTIFICATION_SMTP_ENABLED=1` i la mateixa bústia QA de WEB-DEV quan `WEB_DEV_SMTP_MODE=redirect`. Verificar `course-legacy-notice-mail-last.json`, `notification_delivery_attempt`, `notification_outbox.STATUS='SENT'` i la recepció en QA.
6. Configurar les dues tasques CLI a Comvive amb un ritme operatiu adequat; **la presència de scripts al GitHub no és prova que el cron existeixi**. Fer una denegació bancària de prova signada (sense realitzar cap cobrament), i conservar-ne la traça i el correu a QA.

**No habilitar SMTP real als alumnes a DEV**: la política `DEC-DEV-MAIL-REDIRECT-2026-10-26-01` obliga a redireccionar els correus de proves. PRE/PROD requereixen una activació específica validada, no simplement copiar aquestes flags.

## Criteri de tancament

- Un refus bancari final de CURS amb notificació signada, sense CHARGE/factura: tres avisos únics per DS_ORDER, QA `SENT` i prova de recepció.
- Un callback repetit: cap duplicació.
- Resposta intermèdia `9998/9999`, resultat ambigu, signatura invàlida o comanda sense custòdia: cap correu «denegat».
- PACK/GRUP/REGAL: cobertura de denegació pendent per separat. No declarar paritat fins a les proves.
- Sense resultat del hosting (flags, cron i SMTP) no es pot afirmar **ENVIAT**; aquesta candidata només tanca la classificació de codi, no l'activació ni l'E2E.

## Proves i estat

`sif/tests/run-uc058-course-legacy-notice-policy-no-db.php` i `run-uc058-course-legacy-notice-composer-no-db.php` contenen regressions de classificació. **Execució PHP nativa del HEAD, MySQL8, SMTP, FTP i E2E no acreditats en aquesta auditoria.** `original/` i `codi-drive/` romanen immutables.
