# DEC-AEAT-INCIDENT-WEB-QA-2026-11-16-01 · Bústia WEB única per als avisos AEAT en DEV

**Data:** 16/11/2026  
**Estat:** ACORDADA per indicació expressa de la responsable en el seguiment de la PR #1841: «he afegit en el runtime-secrets del sif WEB_DEV_SMTP_MODE WEB_DEV_SMTP_TEST_RECIPIENT pero el SIF_DEV_SMTP_TEST_RECIPIENT no hauria de ser necessari».  
**Abast:** exclusivament `sif/scripts/comvive-aeat-incident-mail.php` en `SIF_ENV=development`. No s'aplica a altres workers, INTRA, enviaments a alumnes, AEAT SOAP o PRE/PROD.

## Problema confirmat al codi

La PR #1841 havia substituït les **credencials** de `SIF_SMTP_*` pel perfil `web_dev.params.autentificacioSecretaria`, però havia conservat la **bústia QA** de `SIF_DEV_SMTP_TEST_RECIPIENT` i la comprovació de `SIF_NOTIFICATION_SMTP_ENABLED`. A més, el carregador privat compartit `load-runtime-secrets.php` posa aquest últim flag a `0` si falta `SIF_DEV_SMTP_TEST_RECIPIENT`, fins i tot si `WEB_DEV_SMTP_MODE=redirect` i `WEB_DEV_SMTP_TEST_RECIPIENT` estan configurats. En aquest estat l'avís AEAT no arriba ni a projectar el seu outbox; es distingeix d'una denegació SMTP o d'un rebuig fiscal nou.

## Regla aprovada (excepció específica AEAT)

1. **Credencials SMTP**: a DEV continuar llegint el perfil autenticat de Secretaria de `web_dev.params`, amb `TIPUS='autentificacioSecretaria'`, una sola fila vigent, `SIF_LEGACY_DB_*` només lectura i comprovació `DATABASE()=web_dev`. Sense fallback a `SIF_SMTP_*`.
2. **Bústia efectiva en DEV**: la determina `WEB_DEV_SMTP_TEST_RECIPIENT` del runtime privat de **PAY**, només quan `WEB_DEV_SMTP_MODE=redirect`. `mock`, `sink`, mode absent, adreça buida/invàlida, CR/LF/controls o font WEB absent impliquen **NO SEND**, sense cap destinatari alternatiu.
3. **Autorització DEV**: `SIF_AEAT_INCIDENT_MAIL_ENABLED=1` continua obligatori. En DEV aquest worker no depèn de `SIF_DEV_SMTP_TEST_RECIPIENT` ni de `SIF_NOTIFICATION_SMTP_ENABLED`, perquè la política global deriva aquest darrer exclusivament del primer. L'autorització específica + el mode `redirect` i destinatari WEB validats formen el gate efectiu dels **avisos AEAT**, no un desbloqueig general.
4. **Aïllament**: no modificar `load-runtime-secrets.php`, `NotificationPhpMailerTransport` ni `CourseLegacyNoticePolicy` per la correcció; els altres workers continuen amb els seus gates vigents. El transport rep `dev_test_recipient` explícit i reté redirecció de `To` i `Reply-To` a QA.
5. **PRE/PROD**: preservar la seva exigència de `SIF_NOTIFICATION_SMTP_ENABLED=1`, `SIF_NOTIFICATION_ALLOW_PRODUCTION=1` i els perfils `SIF_SMTP_*` fins a una decisió separada.
6. **Cicle fiscal**: no reenviar registres AEAT, no mutar `fiscal_queue`, `factura`, el seu hash, intents AEAT ni moviments de pagament. Els avisos romanen idempotents per esdeveniment i receptor; un resultat SMTP ambigu continua requerint revisió manual.

## Alternatives descartades

- Obligar a repetir el mateix correu QA en variables `SIF_DEV_*` i `WEB_DEV_*`: produeix deriva i bloqueig incorrecte d'aquest worker.
- Fer que el carregador global accepti `WEB_DEV_SMTP_TEST_RECIPIENT` com a reemplaçament genèric per a tots els workers: ampliaríem permisos SMTP d'altres fluxos sense autorització ni proves.
- Treure la validació del destinatari de DEV o utilitzar el destinatari original com a fallback: no permès.

## Relació amb decisions anteriors

**COMPLEMENTA amb una excepció limitada** `DEC-DEV-MAIL-REDIRECT-2026-10-26-01` (segueix vigent per la resta de SIF) i `DEC-UC058-LEGACY-SMTP-I-AVISOS-2026-11-10-01` (font original de credencials sense duplicar-les). Manté els dos avisos del productor AEAT #1802 i la correcció #1841.

## Traçabilitat i acceptació

- Font: `sif/src/Service/AeatIncidentDevMailPolicy.php`, `sif/scripts/comvive-aeat-incident-mail.php`.
- Proves: `sif/tests/run-aeat-incident-email-no-db.php` i `php -l` de fonts afectades; confirmació DEV posterior del cron privat amb 2 incidents `AEAT_REJECTED`, dues projeccions per incident, quatre avisos redirigits a QA, idempotència en reexecució i absència d'efectes AEAT/financers.
- Operació: `sif/docs/aeat-incident-email-alerts.md`.
- **DOCUMENTAT/IMPLEMENTAT** en la PR de correcció; **PROVAT/VERIFICAT/DESPLEGAT** només segons l'evidència efectivament obtinguda. Una fusió a main no publica FTP ni envia SMTP.

## Actualització posterior de destinatari i presentació (16/11/2026)

**SUPERADA PARCIALMENT PER [DEC-AEAT-INCIDENT-SUPORT-VISUAL-LECTURA-2026-11-16-02](DEC-AEAT-INCIDENT-SUPORT-VISUAL-LECTURA-2026-11-16-02.md):** l'afirmació històrica que es mantenen dos avisos lògics deixa de ser vigent. Ara només es notifica per correu a Suport, amb plantilla blava, descripció operativa de l'AEAT i consulta SIF de només lectura per actor individual autoritzat. La política DEV d'identitat SMTP, redirecció a WEB_DEV_SMTP_TEST_RECIPIENT i tots els controls fiscals d'aquesta decisió es conserven íntegrament.
