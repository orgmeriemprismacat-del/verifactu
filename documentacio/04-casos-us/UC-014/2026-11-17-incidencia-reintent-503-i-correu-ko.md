# 17/11/2026 · PAY-DEV: 503 en reintentar un CURS denegat i avís KO absent

## Fets observats (logs de PAY-DEV)

- `POST /efectPagAuto/` → HTTP 503, traça `ca937e3aa5650e9b`, 17/11/2026 19:45 h Europe/Madrid.
- La petició interna de CURS crea un error SIF 500: `UC014_SIF_COURSE_INTENT_FAILED ... phase=CREATE_SIF_INTENT reason=PHP_METHOD_UNAVAILABLE ... source_file=SignedDeniedCourseIntentProof.php source_line=55`.
- La línia 55 feia una crida a `CourseLegacyNoticePolicy::isVerifiedFinalUnpaidResponseForRetry()`. Aquest mètode **sí existeix a main**. Un PHP que no el troba indica fitxers desplegats desalineats o una versió de PHP/OPcache encara en ús; no demostra un segon rebuig bancari ni un cobrament.
- L'absència de correu denegat és una incidència independent. Sense l'output del cron negatiu i el resultat de `notification_outbox` no es pot atribuir a SMTP, flags, cutoff, evidència bancària o plantilla.

## Correcció de codi

- La classificació de respostes bancàries definitives per a **reintents CURS signats** resideix ara a `SignedDeniedCourseIntentProof::isVerifiedFinalUnpaidResponseForRetry()`; el verificador ja no depèn d'un mètode nou de la política de correu legacy, que pot haver quedat antic durant una actualització FTP parcial.
- `CourseLegacyNoticePolicy::isVerifiedFinalUnpaidResponseForRetry()` **es conserva sense cap modificació**, perquè un FTP escalonat en qualsevol ordre no introdueixi una nova dependència. Tests de paritat protegeixen els dos classificadors. Conservar la llista exacta de denegacions i totes les altres barreres: `SIF_ENV=development`, `sif_dev`, prova Redsys signada única, import/identitat/terminal, cap CHARGE/factura/cua, transacció i locks. No es canvia classificació del worker SMTP ni `RedsysCallbackService`.
- Tests offline de paritat entre classificador nou i entrada antiga, i control estructural que la línia de validació no torna a invocar la política de correu. **No acreditar** prova HTTP/SMTP/MySQL8/FTP sense executar-la.

## Desplegament a PAY-DEV (no fet per aquesta PR)

1. Publicar una **versió coherent** dels fitxers privats `htdocs/src/Service/SignedDeniedCourseIntentProof.php`, `CourseLegacyNoticePolicy.php`, `SignedDeniedCourseIntentRetirement.php`, `RedsysCoursePaymentIntentService.php` i dependències del mateix release de main; no copiar només el fitxer nou del reintent. El manifest `sif/config/pay-domain-deployment.json` ja inclou les classes.
2. Comprovar si hi ha una versió antiga a OPcache i, si cal, refrescar PHP-FPM des del hosting. No deshabilitar controls de signatura ni ajustar directament `redsys_payment_intent`, `commercial_operation` o `payment_transaction`.
3. Repetir només **després de verificar** que el resultat anterior és bancàriament denegat i no hi ha un cobrament pendent o confirmat. El segon intent ha de generar un `DS_ORDER` nou, mantenir la prova de l'antic i no crear factura ni cobrament per la denegació.

## Evidència disponible del cron negatiu (anterior a aquesta incidència)

- `postpayment-denied-mail-last.json`, executat 15/11/2026 23:38:01 UTC, contenia `status=BLOCKED`, `error_code=DENIED_CUTOFF_REQUIRED`; en aquell moment faltava el cutoff vàlid.
- `postpayment-denied-mail-last(20261116-232935).json`, executat 16/11/2026 23:29:01 UTC (= 17/11/2026 00:29:01 CET), contenia `status=SUCCEEDED`, `worker_result.status=BATCH_COMPLETED`, `scanned=0`, `enqueued=0`, `processed=0`, `review=0`. El bloqueig per cutoff ja no consta en aquell registre, però no s'havia escanejat cap denegació.
- La denegació reportada el **17/11 a les 19:45 CET** és posterior a aquests fitxers; cal un JSON actualitzat i el ledger SIF. No afirmar que continuï bloquejat per cutoff ni que l'SMTP hagi fallat.

## Correu denegat: verificació independent

- A Comvive, una sola tasca `htdocs/scripts/cron/correus-pagaments-denegats.php` (o el llançador antic `scripts/comvive-postpayment-denied-mail.php`, **mai els dos**). Recomanat cada minut; processa fins a 20 avisos per execució.
- A `private/config/runtime-secrets.ini`: `SIF_ENV=development`, `SIF_COURSE_LEGACY_NOTICES_START_AT` amb data de tall posterior al flux antic, `SIF_PAYMENT_DENIED_NOTICE_ENQUEUE_DEV_ENABLED=1`, `SIF_PAYMENT_DENIED_NOTICE_SMTP_DEV_ENABLED=1`, `SIF_NOTIFICATION_SMTP_ENABLED=1`, `SIF_DEV_SMTP_TEST_RECIPIENT` vàlid i política `WEB_DEV_SMTP_MODE` compatible. Activar només després de validar cutoff i destinatari de prova. A DEV el destinatari **és QA**, no el correu real de l'alumne.
- Consultar `htdocs/private/logs/correus-pagaments-denegats-last.json` si s'executa l'àlies nou, o `postpayment-denied-mail-last.json` si és l'antic. Comptar `scanned`, `enqueued`, `selected`, `processed`, `review` i la raó de bloqueig.
- Comprovar la cua amb aquesta consulta **només de lectura** a `sif_dev`:

```sql
SELECT i.DS_ORDER, i.SOURCE_TYPE, n.RESPONSE_CODE,
       n.STATUS AS ESTAT_REDSYS, n.SIGNATURE_VALID,
       o.TEMPLATE_CODE, o.STATUS AS ESTAT_CORREU, o.CREATED_AT AS CREAT_CORREU
FROM redsys_payment_intent i
JOIN redsys_notifications n
  ON n.DS_ORDER = i.DS_ORDER AND BINARY n.DS_ORDER = BINARY i.DS_ORDER
LEFT JOIN notification_outbox o
  ON o.CORRELATION_ID = CONCAT('REDSYS|', i.DS_ORDER)
 AND o.TEMPLATE_CODE IN (
   'COURSE_TPV_DENEGAT_COMPRADOR','COURSE_TPV_DENEGAT_GESTIO','COURSE_TPV_DENEGAT_RESGUARD',
   'PACK_TPV_DENEGAT_COMPRADOR','PACK_TPV_DENEGAT_GESTIO','PACK_TPV_DENEGAT_RESGUARD',
   'GROUP_TPV_DENEGAT_RESPONSABLE','GROUP_TPV_DENEGAT_GESTIO','GROUP_TPV_DENEGAT_RESGUARD'
 )
WHERE i.SOURCE_TYPE IN ('CURS','PACK','GRUP')
  AND n.STATUS = 'ERROR' AND n.SIGNATURE_VALID = 1
ORDER BY n.ID DESC, o.ID DESC LIMIT 30;
```

- Sense `notification_outbox` → no s'ha encolat; `PENDING` → encara no enviat; `SENDING` → incert i **no reenviar** automàticament; `FAILED` → revisar el transport; `SENT` → ACK del servidor SMTP, comprovar bústia QA.
- Atenció: la política **actual** de correu només classifica 0101–0299, 9754 i 9915 com a denegacions finals. La política de **reintent** reconeix addicionalment una llista acotada de 9xxx. Si l'error bancari concret és un d'aquests 9xxx, la manca d'avís pot ser per la classificació — no ampliar SMTP a codis desconeguts ni convertir un 503/3DS en «denegat» sense provar l'estat.

## Validació pendent

PHP CLI offline, MySQL8 amb intent Redsys signat, validació dels dos `DS_ORDER`, verificació d'absència de CHARGE duplicat, cron Comvive, SMTP de QA i comprovació de recepció. La PR no fa desplegament ni activa flags.
