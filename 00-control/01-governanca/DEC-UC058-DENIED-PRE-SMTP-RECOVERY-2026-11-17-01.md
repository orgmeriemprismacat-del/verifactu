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

- RedsysDeniedPaymentRetryLink::paymentKey tenia una barrera de 8 bytes inconsistent amb CoursePaymentContinuationLink::url i LegacyPaymentToken, que admeten la clau antiga del WEB de CURS. S'elimina la barrera artificial per als tokens legacy (clau no buida, no blanca i màxim 512); GP2 conserva el mínim de 32 bytes només quan està activat el seu cutover. No es canvia cap clau.
- Gestió feia servir inútilment el generador d'URL i la plantilla privada de transferència encara que el seu missatge intern no les mostra. Ara GESTIO continua comprovant evidència i destinatari bancari però no depèn d'aquestes dues peces del comprador.

La **longitud real de la clau a web_dev i la disponibilitat física de les plantilles PAY no s'han verificat**: el defecte de codi és cert, però encara no es pot atribuir de manera concloent la incidència al mateix sense el diagnòstic sobre la instal·lació. S'afegeix un CLI de lectura sense SMTP (scripts/diagnose-denied-payment-mail-preflight.php) per identificar errors classificats per plantilla sense exposar dades personals. La PR no reenvia RESGUARD/COMPRADOR si no es pot validar el destinatari o l'enllaç de pagament.

L'aplicació de la PR no és un desplegament: tests PHP/Comvive/MySQL/SMTP QA continuen pendents.

## Auditoria transversal i compatibilitat V1/GP2 (18/11/2026)

**Acord de la responsable:** ja s'havia detectat el problema de la clau legacy en més llocs; demana revisar-lo i corregir-lo transversalment, sense imposar un mínim de 8 bytes inexistent al lector PAY. És el mateix criteri resolt a PR #1894 (integrada a main) per UC020b/UC116 i CoursePaymentContinuationLink.

**Defecte addicional verificat en el codi:** quan SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED és OFF, WEB encara genera i accepta V1 amb la clau keyEncriptar original. Tanmateix, RedsysDeniedPaymentRetryLink havia imposat **sempre** GP2 amb mínim 32 bytes als correus KO de PACK/GRUP. Això podia bloquejar el correu abans d'SMTP si la clau activa era la legacy de 6 bytes.

**Regla corregida:**
- CURS: AES/HMAC V1 amb la mateixa clau i codec que el lector de PAY; cap mínim arbitrari de 8 bytes.
- PACK/GRUP amb cutover OFF: V1 amb Uc118GroupLegacyConfirmationEncoder, exactament com fa WEB. L'enllaç es publica al fragment PAY /pagaments/# i el token s'encoda a la URL, no al log ni a la ruta del servidor.
- PACK/GRUP amb cutover ON: únicament GP2 amb la política d'expiració i **mínim 32 bytes**, sense degradar a V1 quan el secret és massa curt. La incompatibilitat de clau en aquest cas requereix que l'entorn corregeixi el seu secret/pla de migració abans d'activar GP2.
- Una única clau WEB activa, verificació del pagament, revocacions, evidència bancària signada i render pre/post SMTP es mantenen. Sense rotació automàtica ni manipulació de la BD.
- La memòria de la URL al worker separa V1 i GP2, evitant reutilitzar un bearer després de canviar de mode.

**SUPERACIÓ PARCIAL expressa de DEC-UC058-KO-ASSUMPTE-IBANS-REINTENT-2026-11-16-02:** el requisit d'usar GP2 incondicionalment per PACK/GRUP se substitueix per respectar el cutover real del checkout WEB. La resta (assumpte, IBAN, destinatari, URL funcional i controls de seguretat) continua intacta.

**Controls:** test de recorregut amb PDO sintètic de clau de 6 bytes per CURS, PACK i GRUP V1; 32 bytes per GP2 i denegació de GP2 amb 6; nou audit de fonts PHP actives run-uc058-key-encriptar-repository-audit-no-db.php per impedir que reentri un mínim arbitrari de 8 bytes. Sense execució contra el hosting ni garantida recepció SMTP.

**PENDENT:** validació del valor i del flag real a PAY-DEV, que pot haver variat després de la comprovació del 17/11; executar el gate i el cron de QA després d'un FTP coherent.
