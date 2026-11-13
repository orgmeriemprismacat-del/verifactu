# WEB-DEV · GRUP — SMTP de WEB.params com CURS (13/11/2026)

La decisió [DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01](../../00-control/01-governanca/DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01.md) estableix la clau de còpia `autentificacioInscripcioCopiaInscripcionsFormacio` també al GRUP i els avisos interns `@formacio`. No canvia els correus de la persona responsable ni dels alumnes, les plantilles, tarifes, `IDPAG` o les regles de COMMIT.

**Comptes SMTP:** `Uc118GroupSmtpCredentialsReader` llegeix una sola vegada les dues identitats vigents de `WEB.params`: `autentificacioInscripcioCopiaInscripcionsFormacio` (correu curt) i `autentificacioInscripcio` (Secretaria). Manté `username|password|nameUser` i `MailSMTPComvive`. Un compte absent, duplicat o malformat falla **abans** de l'IDPAG, sense fallback a `autentificacioInscripcioCopiaInscripcions`. `WEB_DEV_SMTP_MODE=redirect` i la bústia QA controlen exclusivament la destinació de DEV.

**Destinacions:** el correu curt intern surt de i arriba a `inscripcions@formacio.prisma.cat`; el resguard intern és `resguard.secretaria@formacio.prisma.cat`. Es conserva `secretaria@prisma.cat` per l'altre compte, `inscripcions.prisma@gmail.com` i els correus propis de contacte/participants. Es preserven 10 punts estàtics de SMTP en el writer original: 6 avisos independents més 4 per participant, **sempre després del COMMIT acadèmic**.

**Correccions:** es retiren quatre `mysqli_stmt->fetch()` post-INSERT (dos a la transacció de participants/poblacions, dos postcommit a mailing/poblacions); es comproven errors auxiliars sense impedir la resta de correus. S'afegeix preflight DEV abans d'IDPAG, diagnòstics de fase `UC118_GROUP_SQL_FAILURE`, `UC118_GROUP_POSTCOMMIT_REVIEW` i `UC118_GROUP_POSTCOMMIT_AUX_REVIEW` sense PII, i buffer de sortida al POST per conservar HTTP 409/503.

**Límit de recuperació:** un error del primer SMTP interromp els següents i marca el journal `NOTIFICATION_STATUS=REVIEW_REQUIRED`. Sense outbox individual és insegur tornar a enviar-los tots; els replays de GRUP només recuperen el token sense segona matrícula ni SMTP. Una acceptació del transport no garanteix recepció final.

**Preflight `web_dev.params`** (només comptador, mai contrasenya ni `VALOR`):

```sql
SELECT TIPUS, COUNT(*) AS actives
FROM params
WHERE TIPUS IN ('autentificacioInscripcioCopiaInscripcionsFormacio', 'autentificacioInscripcio')
  AND DATAI <= CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)
GROUP BY TIPUS;
```

Comprovar exactament una fila vigent per compte, send-as de `inscripcions@formacio.prisma.cat`, `WEB_DEV_SMTP_MODE=redirect` i bústia QA. Conciliar abans els rebuts UC107, `group_enrollment_attempts`, `respGrups/inscripcions` i IDPAG; no repetir cap POST.

Regressions: `node web/tests/uc118_group_smtp_parity_no_db.cjs`, `node web/tests/uc118_group_postcommit_smtp_contract.cjs`, `node web/tests/web_enrollment_mail_formacio_no_db.cjs`, `php -n web/tests/uc118_group_smtp_credentials_fake_mysqli_no_db.php`, `php -l web/app/DescompteGrup.php` i `php -l web/public/ajax/enviaDades_DescompteGrup.php`. Sense MySQL/SMTP/FTP/HTTP real no es marca VERIFICAT.


## Estat real de la integració
**INTEGRACIÓ A MAIN (13/11/2026):** PR [#1748](https://github.com/orgmeriemprismacat-del/verifactu/pull/1748) **MERGED** per commit `595cac7e08c672eaeb54911a3f4a181dc39eacbb`. Implementació de codi a MAIN comprovada rellegint els set escriptors/lectors (clau `autentificacioInscripcioCopiaInscripcionsFormacio`, sense clau anterior com a selector). Proves de contracte 221/221 en V8 sintètic; **NO PROVAT en PHP/Node natius ni en WEB-DEV/MySQL8/SMTP Comvive/FTP**. Els checks GitHub no han executat passos; no es presenten com a tests passats. Enviament real i bústia QA pendents.
