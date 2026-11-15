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

## Decisió final: worker independent per a CURS, PACK i GRUP — PR #1801

La responsable ha substituït la proposta postcallback: **no fer SMTP des de PHP-FPM**, ni tan sols amb `fastcgi_finish_request()`. El callback Redsys torna al codi canònic original de `main` i **no s'ha de modificar per enviar correus**.

El nou `sif/scripts/comvive-postpayment-denied-mail.php` té les dues etapes en una única tasca CLI: `RedsysDeniedPaymentNoticePlanner` reconcilia els intents bancaris definitius signats i persisteix tres avisos per `DS_ORDER`; després, el consumidor `PrivatePaymentNotificationWorker` reclama exclusivament els nou templates de denegació i registra l'acceptació SMTP. Les dues etapes tenen flags separats. Les notificacions CURS ja encolades amb les claus antigues es **reutilitzen**, mai es reemeten. El worker existent `comvive-course-legacy-notice-mail.php` queda acotat als avisos positius de CURS.

| Cas original | Correu intern Gestió | Correu destinatari | Resguard | Complement |
| --- | --- | --- | --- | --- |
| CURS KO | `gestio@prisma.cat` | `inscription.CORREU` congelat | `resguard.gestio@formacio.prisma.cat` | Sense factura |
| PACK KO | `gestio@prisma.cat` | comprador validat en `items[].inscription.CORREU` | mateixa bústia Resguard | Sense factura |
| GRUP KO | `gestio@prisma.cat` | `responsible.CORREU` congelat | mateixa bústia Resguard | No enviar a tots els membres |

L'evidència signada exigeix `redsys_signed_callback_evidence.STATUS='CAPTURED'`, signatura i imports/ordre/terminal coincidents, sense `payment_transaction`, sense vincle fiscal de CURS i sense feina bancària pendent; no comptar `9998/9999`, 3DS intermedi o HTTP 503 com a denegació. El productor i el consumidor tornen a comprovar la prova bancària.

### Revisió dels correus POSITIUS originals — bretxes identificades

En els tres fitxers originals `original/web/realitzaPagamentAutomatic.php`, `realitzaPagamentPackAutomatic.php` i `realitzaPagamentGrupAutomatic.php`, el resultat **acceptat** enviava correu a Gestió, al comprador (o responsable) i al resguard. CURS també en comunicava un a Suport. Si una inscripció morosa quedava del tot liquidada, s'enviava un altre avís a `secretaria@prisma.cat`.

En el SIF actual, `comvive-postpayment-course-mail.php` genera la confirmació fiscal CURS i `CourseLegacyNoticePolicy` defineix els missatges interns CURS a Gestió/Suport i el condicional de Secretaria. `comvive-postpayment-receipt-mail.php` gestiona el comprador/responsable i la còpia Resguard per PACK/GRUP. **No s'ha acreditat en aquesta revisió un productor positiu equivalent per als correus interns a Gestió de PACK/GRUP ni l'avís de morositat liquidada d'aquests dos tipus**. S'han de revisar i recuperar en un increment específic del circuit positiu, sense tocar ara les plantilles de correu aprovades ni duplicar el rebut ni adjuntar PDFs a destinataris no fiscals. No declarar paritat positiva completa fins a aquesta validació.

El codi original de PACK conté diversos missatges de depuració de prova; no s'han de recuperar. Les instruccions de transferència i els enllaços de pagament dels correus KO originals no s'han copiat literalment perquè els IBAN, permisos i URL actuals han de ser verificats abans de poder-se mostrar en el nou circuit. Es conserva el curs/pack/grup, import, comanda, codi de denegació i contacte de suport informàtic.

### Configuració del nou worker a Comvive — NO activada

Comanda privada CLI proposada, amb execució **cada minut** després de validar la cadència disponible:

```bash
php-cli /furanet/sites/pay-dev.prisma.cat/web/htdocs/scripts/comvive-postpayment-denied-mail.php > /dev/null
```

És una sola tasca per als tres tipus, no tres crons ni un cron per destinatari. En DEV, abans de permetre l'encolament:
- `SIF_ENV=development`, base `sif_dev`; posar una data de tall fiable a `SIF_COURSE_LEGACY_NOTICES_START_AT` després de les fonts originals, sense reactivar històrics ja comunicats
- `SIF_PAYMENT_DENIED_NOTICE_ENQUEUE_DEV_ENABLED=1` per desar les notificacions (per defecte només inspecciona)
- `SIF_PAYMENT_DENIED_NOTICE_SMTP_DEV_ENABLED=1`, `SIF_NOTIFICATION_SMTP_ENABLED=1` i `SIF_DEV_SMTP_TEST_RECIPIENT` vàlid per habilitar SMTP real **només a QA**
- Perfil actiu únic `web_dev.params.autentificacioPagament` i política `WEB_DEV_SMTP_MODE` compatible; no revelar credencials ni eliminar els intents Redsys

La falta de flag, perfil, cron o banc signat **no s'ha d'informar com a correu enviat**. `SENT` a outbox significa ACK SMTP, però cal verificar també la recepció a QA. Davant `SENDING` ambigu no es repeteix automàticament. A PRE/PROD el cron DEV-only es bloqueja.

**Proves definides i pendents d'execució al checkout real:** `run-uc058-denied-payment-policy-no-db.php`, `run-uc058-denied-worker-contract-no-db.php`, `run-uc058-implementation-offline.php`, PHP lint, builder manifest, MySQL8, callbacks signats CURS/PACK/GRUP, una reentrada idempotent, monitor Comvive i correus a QA. La PR #1801 continua DRAFT/NO-GO de desplegament.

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
