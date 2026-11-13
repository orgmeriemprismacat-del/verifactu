# WEB-DEV · UC-118 / UC-016 — paritat de correus d'inscripció GRUP amb CURS (13/11/2026)

## Línia base i decisions que es conserven

Comparació contra `web/public/ajax/enviarInscripcio.php` (CURS), `web/public/ajax/enviarInscripcioPack.php` (PACK), `web/app/DescompteGrup.php` (GRUP) i les fonts de `codi-drive/web-actual/`, sense copiar codi històric en bloc.

**Connexió SMTP original obligatòria:** `Uc118GroupSmtpCredentialsReader` consulta **només** `WEB.params`, amb les claus `autentificacioInscripcioCopiaInscripcions` i `autentificacioInscripcio`, valors `username|password|nameUser`. `MailSMTPComvive` conserva SMTP Comvive, autenticació i els deu punts d'enviament del codi grupal actual. Els controls `WEB_DEV_SMTP_MODE` i `WEB_DEV_SMTP_TEST_RECIPIENT` **només** aïllen el lliurament DEV i no substitueixen les credencials. No s'han modificat subjectes, remitents, destinataris o plantilles.

L'ordre acadèmic i comercial UC091/UC107 roman intacte. Els missatges GRUP només es poden iniciar **després** del COMMIT i confirmació de rebuts acadèmics. Els intents confirmats es recuperen amb `consultarInscripcioConfirmada()`; mai no s'envien missatges nous ni es reserva IDPAG en una recuperació.

## Defectes comprovats

1. **Patró mysqli 2014 dins transacció:** `web/app/DescompteGrup.php` feia `$stmt->fetch()` després d'INSERT a `inscripcions` i `poblacions_validar`. Es repeteix després del COMMIT en INSERT de `mailing` i `poblacions_validar`. Com al CURS (#1587 / candidata #1596), l'INSERT no retorna un cursor de SELECT; aquestes crides són incorrectes i poden desembocar en errors de cicle de resultats. S'han retirat les quatre crides, mantenint `execute()` i afegint verificació d'errors als dos INSERT auxiliars.
2. **Configuració de proves tardana:** abans no es comprovava explícitament `WEB_DEV_SMTP_MODE` i la bústia de proves al writer de GRUP. Ara es valida en DEV **abans de reservar IDPAG**, després del punt de replay confirmat i sense consultar secrets a variables d'entorn.
3. **Errors auxiliars interrompien correus:** un error de subscripció de mailing o de poblacions després del COMMIT podia impedir els avisos a la persona de contacte i als alumnes. Ara es tracta com a incidència auxiliar independent; no s'anul·len la matrícula ni els correus pendents per una fallada d'aquestes taules.
4. **Diagnòstic insuficient:** s'afegeixen `UC118_GROUP_SQL_FAILURE stage=... errno=N sqlstate=XXXXX` (fase fixa, sense SQL/PII), `UC118_GROUP_POSTCOMMIT_AUX_REVIEW` i `UC118_GROUP_POSTCOMMIT_REVIEW stage=...`. Només en DEV, les capçaleres HTTP mostren `Mail-Mode` i `Mail-Handoff`, sense destinatari ni token.
5. **HTTP 200 fals amb output prematur:** l'endpoint POST del GRUP conserva l'estat HTTP utilitzant buffer de sortida, com CURS i PACK. Error de configuració DEV pre-IDPAG es retorna com a 503 segur.

## Limitació explícitament no modificada

**No hi ha outbox per missatge individual al GRUP.** Si el primer enviament SMTP falla, el circuit encara atura els següents i marca `NOTIFICATION_STATUS=REVIEW_REQUIRED`, sense reintent automàtic. Aquesta política fail-fast evita reenviaments parcials cecs; no s'ha de prometre que tots els membres han rebut l'email quan el primer SMTP ha fallat. Per garantir la recuperació de cadascun caldria un outbox per inscripció+plantilla+destinatari, amb idempotència i conciliació de transports; no s'inventa en aquest patch.

També hi ha diferències **històriques de credencial SMTP**: `original/web/` referencia `...CopiaInscripcionsFormacio`, mentre `codi-drive/web-actual/` i les decisions del 04/11 exigeixen `...CopiaInscripcions`. El CURS a `main` usa actualment la variant `...Formacio`; PACK i GRUP preserven la variant aprovada per a aquests dos fluxos. **No substituir claus silenciosament** sense comprovar quina fila activa hi ha al hosting i el permís de `send-as`.

Els remitents/destinataris originals del GRUP encara fan servir en alguns casos `@prisma.cat`; la decisió `DEC-WEB-INSCRIPCIONS-SMTP-FORMACIO-2026-11-04-01` és per als cinc writers WEB enumerats, no autoritza per si sola una substitució massiva al GRUP. Cal decisió separada si es vol migrar-los.

## Comprovació segura (sense nova inscripció)

### Configuració de WEB-DEV
- `SIF_ENV=development`; `WEB_DEV_SMTP_MODE=redirect`; `WEB_DEV_SMTP_TEST_RECIPIENT` és una única adreça privada vàlida, no un alumne.
- Revisar només comptadors de files `params` vigents, sense llegir-ne el contingut:

```sql
SELECT TIPUS, COUNT(*) AS actives
FROM params
WHERE TIPUS IN (
  'autentificacioInscripcioCopiaInscripcions',
  'autentificacioInscripcioCopiaInscripcionsFormacio',
  'autentificacioInscripcio'
)
  AND DATAI <= CURRENT_TIMESTAMP
  AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)
GROUP BY TIPUS;
```

- Confirmar matrícula/composició, `group_enrollment_attempts` (REQUEST_KEY i estats, sense exposar el token), `respGrups`, IDPAG i rebuts UC107. No fer un segon POST per forçar correus, ni executar DDL o reenviament manual a cegues.
- Després de revisar, executar regressions `node web/tests/uc118_group_smtp_parity_no_db.cjs`, `node web/tests/uc118_group_postcommit_smtp_contract.cjs`, `php -n web/tests/uc118_group_smtp_credentials_fake_mysqli_no_db.php`, i `php -l` dels dos PHP modificats. Confirmar `php -l` del propi reader original.
- Després de desplegar a WEB-DEV, una prova amb **alta legítimament nova** permet inspeccionar headers `X-Prisma-Enrollment-Mail-Mode`, `X-Prisma-Enrollment-Mail-Handoff` i els logs de fase, i consultar únicament la bústia QA. `TRANSPORT_ACCEPTED_NOT_DELIVERED` no acredita recepció final.

## Estat del lliurament

DOCUMENTAT / IMPLEMENTAT EN BRANCA; proves de coherència estructural sobre HEAD GitHub. **NO VALIDAT** amb PHP/Node natius, MySQL8, SMTP Comvive, navegador, FTP o bústia. No hi ha integració a main, desplegament o enviament real amb aquest treball. NO-GO de producció fins a proves de regressió i dades d'entorn.
