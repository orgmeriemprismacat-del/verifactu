# DEC-UC058-DENIED-PRE-SMTP-RECOVERY-2026-11-17-01 — Recuperació segura del correu TPV denegat

**Data:** 17/11/2026
**Estat de decisió:** ACORDADA PER OBJECTIU (la responsable vol que el worker existent enviï els correus denegats).
**Abast:** UC-058, CURS/PACK/GRUP; exclusivament PAY-DEV amb SIF_ENV=development i BD sif_dev.
**Estat de lliurament:** DOCUMENTAT i IMPLEMENTAT EN BRANCA. Proves reals MySQL8, SMTP QA, Comvive, HTTP/FTP/OPcache, recepció i PRE/PROD: **NO verificades ni desplegades**.

## Símptoma i diagnòstic

El 17/11/2026 la comanda Redsys 842212755186 (CURS, resposta 9915, signatura vàlida) disposa dels tres avisos idempotents en notification_outbox (COMPRADOR, GESTIO, RESGUARD) però tots són FAILED. Els tres intents notification_delivery_attempt tenen ATTEMPT_NO=1, STATUS=FAILED, ERROR_CODE=PRE_SEND_CONFLICT, al voltant de les 19:43:01 h. El worker de correu sí ha actuat, però la preparació o revalidació pre-SMTP ha fallat. No és evidència d'acceptació SMTP, i el motiu exacte intern encara no consta en el ledger.

El motor existent selecciona exclusivament PENDING i deixa FAILED per a revisió; executar el cron sense cap correcció **no** recupera aquests tres avisos.

## Regla aprovada de funcionament

1. Mantenir el worker Comvive de denegacions, separat dels altres workers i sense enviament SMTP des del callback de Redsys.
2. Quan l'única evidència és FAILED + PRE_SEND_CONFLICT de tots els intents d'un avís, és una fallada prèvia al transport (no ambigua). El worker de DEV pot revalidar el correu sense SMTP i recuperar-lo en el mateix cicle, amb un màxim de dues recuperacions (tres intents totals). Cada destinatari manté el mateix UUID_NOTIFICATION i IDEMPOTENCY_KEY.
3. Per recuperar-lo, cal revalidar la negativa signada, absència de CHARGE/enllaç fiscal/cua contradictòria, codi bancari definitiu, snapshot, destinació congelada, permisos, saldo i URL segura; després revalidar que la fila i els intents no han canviat sota lock SQL. Les comprovacions de preparació abans/després del claim SMTP no es relaxen.
4. Mai recuperar automàticament SENDING, SENT, SMTP ambigu, FAILED d'un altre ERROR_CODE, un historial barrejat, tres intents esgotats, un pagament liquidat o una denegació sense prova bancària fiable. Sense dades completes es conserva FAILED i es registra un motiu d'operació acotat.
5. Registrar en el JSON privat del cron comptadors pre_send_recovered, pre_send_blocked i un reason classificat (no excepcions crues, mails, tokens ni SQL). El supervisor Comvive conserva els flags d'activació actuals.
6. A DEV totes les sortides SMTP continuen redirigides a la bústia QA declarada; no habilitar destinataris reals ni moure aquest mecanisme a PRE/PROD.
7. El cron no crea ordres Redsys, factures, CHARGE, retira intents, ni altera el callback ni les dades fiscals.

## Alternatives descartades

- Canviar manualment els tres FAILED a PENDING sense revisar l'historial i el contingut.
- Reintentar automàticament SENDING amb SMTP incert; es podrien duplicar correus.
- Reenviar a cegues un email sense signatura verificada o amb destinatari/enllaç no validat.
- Ampliar el conjunt de codis Redsys denegat per evitar un error de preparació.

## Validació

- Test pur: sif/tests/run-uc058-denied-pre-send-recovery-no-db.php: motius normalitzats, límit, estats permesos/prohibits, wiring i manifest.
- Gate: sif/tests/run-uc058-implementation-offline.php.
- Confirmar en PAY-DEV les dependències originals de sif/private/checkout-release i la versió PHP/OPcache; veure el runbook d'incident.
- Executar cron únic sif/scripts/cron/correus-pagaments-denegats.php; comprovar postpayment-denied-mail-last.json i la còpia amb nom llegible. SENT vol dir acceptació SMTP, no lliurament a la bústia.

## Relació amb decisions prèvies

Complementa DEC-UC058-KO-ASSUMPTE-IBANS-REINTENT-2026-11-16-02 (URL real, plantilles i IBAN originals) i les regles d'idempotència SMTP, **sense superar** el bloqueig d'SMTP ambigu. No modifica #1928 sobre el reintent de checkout CURS.

**Traçabilitat:** incidència 842212755186 → UC-058 → RedsysDeniedPaymentPreSendRecovery + cron/recorder → test no DB → PR de recuperació → validació QA/FTP pendent.


## Diagnosi tècnica ampliada (18/11/2026)

La revisió del codi confirma dos defectes de composició anteriors a SMTP:

- RedsysDeniedPaymentRetryLink::paymentKey tenia una barrera de 8 bytes inconsistent amb CoursePaymentContinuationLink::url i LegacyPaymentToken, que admeten la clau antiga del WEB de CURS. S'elimina només aquesta barrera artificial en CURS (clau no buida, no blanca i màxim 512); PACK/GRUP mantenen el codec GP2 original amb mínim 32 bytes. No es canvia cap clau.
- Gestió feia servir inútilment el generador d'URL i la plantilla privada de transferència encara que el seu missatge intern no les mostra. Ara GESTIO continua comprovant evidència i destinatari bancari però no depèn d'aquestes dues peces del comprador.

La **longitud real de la clau a web_dev i la disponibilitat física de les plantilles PAY no s'han verificat**: el defecte de codi és cert, però encara no es pot atribuir de manera concloent la incidència al mateix sense el diagnòstic sobre la instal·lació. S'afegeix un CLI de lectura sense SMTP (scripts/diagnose-denied-payment-mail-preflight.php) per identificar errors classificats per plantilla sense exposar dades personals. La PR no reenvia RESGUARD/COMPRADOR si no es pot validar el destinatari o l'enllaç de pagament.

L'aplicació de la PR no és un desplegament: tests PHP/Comvive/MySQL/SMTP QA continuen pendents.
