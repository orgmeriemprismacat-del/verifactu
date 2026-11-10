# DEC-UC058-POSTCOMMIT-NOTICE-RECOVERY-2026-11-10-01 · Recuperació d'avisos sense repetir Redsys ni factures

**Data:** 10/11/2026. **Estat:** implementació tècnica DEV, derivada de [DEC-UC058-PAY-BILLING-EMAIL-2026-11-10-01](DEC-UC058-PAY-BILLING-EMAIL-2026-11-10-01.md). No concedeix autorització d'executar escriptures a PAY-DEV, enviar correus ni canviar incidències econòmiques. Cap norma fiscal nova.

## Evidència

La responsable acredita `notification_outbox` sense notificacions per a les comandes CURS `375760856418` i `622133539556`, totes dues `redsys_callback_queue.STATUS=INCIDENT`. `payment_transaction` confirma CHARGE Redsys per 80 EUR i 180 EUR i les factures `A2026/002923` i `A2026/002922` estan `ISSUED` (AEAT `PENDING`). El correu triat a PAY consta a `redsys_payment_intent.SNAPSHOT_JSON.confirmed_billing.email`. La fallada `Invalid course notification recipient` és al productor postcommit de l'outbox, no al banc ni al creador de factures.

## Contracte de recuperació

1. `INSPECT`: només lectura de BD. Verifica la intenció Redsys, notificació signada i validada, error terminal específic i incidència oberta vinculada al job; contrasta `DS_ORDER`, `IDPAG`, `SOURCE_ID`, moneda, import i correu de facturació immutable.
2. Prova també un únic `CHARGE CONFIRMED REDSYS`, assignació fiscal original, factura `ISSUED`, `course_payment_fiscal_link`, `fact_rels` i projecció WEB. **Limitat voluntàriament al cas simple d'un únic cobrament i una sola assignació sense saldo anterior**. Rebuts mixtos/fraccionats històrics, devolucions o altres moviments exigeixen una conciliació individual i es rebutgen.
3. `APPLY`: opt-in privat doble `SIF_ENV=development` + `SIF_UC058_COURSE_RECOVERY_DEV_ENABLED=1` i llista d'ordres explícita. Repeteix totes les proves sota una transacció SIF i crea **només un registre `PENDING` de `notification_outbox`** amb el servei canònic `CoursePaymentNotificationService` i la clau `NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:{DS_ORDER}`. Duplicats o notificacions anteriors `SENT/SENDING/PENDING` queden sense modificar i es marquen per revisió.
4. No invoca `issueInvoice`, `registerPayment`, `RedsysCallbackWorker`, SMTP, document worker, AEAT, ni modifica factures, pagaments, WEB, `redsys_callback_queue`, `errors_verifactu` o registres fiscals. Un avís PENDING no és un missatge enviat; el seu enviament continua subjecte als controls UC-058 i mode de proves DEV/QA.
5. L'outbox i el resum privat preserven la traçabilitat de la recuperació puntual. No tanquen ni amaguen l'incident original, que requereix conciliació administrativa separada.

## Ús sense SSH a Comvive

El llançador privat CLI sense arguments `sif/scripts/comvive-course-notice-recovery.php` es pot seleccionar a «Ejecutar un archivo PHP», fora de `public/`. Al fitxer privat `htdocs/private/config/runtime-secrets.ini`:

```ini
SIF_UC058_COURSE_RECOVERY_DEV_ORDERS="375760856418,622133539556"
SIF_UC058_COURSE_RECOVERY_DEV_MODE="INSPECT"
SIF_UC058_COURSE_RECOVERY_DEV_ENABLED="0"
```

El resum de l'última execució es desa a `htdocs/private/logs/course-notice-recovery-last.json`, mode 0600 i substitució atòmica. `APPLY` requereix substituir mode per `APPLY` i flag per `1` **després de veure INSPECT**. És una eina puntual, no un nou cron permanent de cobrament o missatgeria.

## Addenda 10/11/2026 — causa d'arrencada oculta en INSPECT

L'operadora aporta `course-notice-recovery-last.json` amb `status=BLOCKED`, `error_code=RECOVERY_STARTUP_FAILED`, `mode=INSPECT`, `environment=development`, `results=[]`, sense `source_parity`. Revisió del codi: els camps mode/entorn eren literals inicials, no valors d'entorn verificats, i un `catch(Throwable)` etiquetava múltiples fallades de configuració amb el mateix codi. **No es pot concloure que el mode i `SIF_ENV` fossin realment llegits del `runtime-secrets.ini`** ni que hagués començat la consulta.

S'acorda una millora *purament diagnòstica*: `diagnostic_version`, `startup_stage`, codis de fallada enumerats i booleans de presència d'opcions sense exposar valors o secrets. Cap canvi al mode segur per defecte (`INSPECT`), a l'opt-in doble d'`APPLY`, als imports, al codi bancari, ni als permisos de fitxers privats. Prova regressiva sense BD afegida al runner UC-058. Ni FTP ni MySQL ni SMTP executats; cal desplegar el llançador actualitzat per obtenir la nova telemetria.

## Tests i límits

Fitxers: `sif/src/Service/CoursePaymentPostcommitNoticeRecovery.php`, `sif/scripts/comvive-course-notice-recovery.php` i `sif/tests/run-uc058-course-notice-recovery-no-db.php`, amb el manifest PAY. Els tests sense BD comproven idempotència i negative cases. Cap test real de MySQL, bank, FTP, SMTP, PDF ni AEAT s'ha executat, ni cap efecte econòmic. Aquesta decisió no autoritza tornar a executar Redsys ni generar F1. És només codi en desenvolupament fins a integrar-se i desplegar-se per separat.

## Addenda tècnica de diagnòstic de desplegament — 10/11/2026

La responsable confirma que l'error de destinatari continua apareixent. Una incidència antiga conserva `LAST_ERROR` encara que el codi nou funcioni: no és evidència per si sola d'una fallada nova. A més, el merge GitHub #1672 no garanteix FTP actualitzat. Per això, abans de qualsevol recuperació, el llançador `INSPECT` comprova en mode només lectura les empremtes Git blob de quatre fonts privades: el productor de l'outbox, el resolver del correu PAY, el consumidor SMTP i el recuperador postcommit. El JSON privat informa exclusivament `source_parity` amb `MATCH` o `MISMATCH_OR_MISSING`; no mostra codi, paths, secrets ni correus.

Si hi ha desajust, informa `RECOVERY_DEPLOYMENT_VERSION_MISMATCH` i bloqueja tant la inspecció funcional com `APPLY` **abans de crear cap connexió de BD**. No s'admet reparar l'outbox amb un productor antic ni ocultar una diferència de bytes entre GitHub i Comvive. Comprovar-ho no reencua treballs, no envia correus, no crea factures i no modifica la BD. El llançador actualitzat també s'ha de desplegar per FTP; si el JSON no conté `source_parity`, la còpia del mateix llançador és anterior.

Aquesta addenda és una mesura de verificació de codi desplegat, no una decisió fiscal ni l'autorització d'executar el mode `APPLY`.
