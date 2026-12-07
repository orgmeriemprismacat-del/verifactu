# WEB-DEV · PACK — SMTP de WEB.params com CURS (13/11/2026)

La decisió [DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01](../../00-control/01-governanca/DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01.md) substitueix la clau anterior de còpia, però **no** canvia el funcionament del PACK, les plantilles, `IDPAG`, Redsys ni SIF.

**Credencials:** les dues files vigents de `WEB.params` són `autentificacioInscripcioCopiaInscripcionsFormacio` (correu curt) i `autentificacioInscripcio` (Secretaria), amb `username|password|nameUser`. Reader estricte abans de reservar IDPAG, `store_result()/free_result()` entre SELECTs i sense fallback a clau antiga, `WEB_SMTP_*` o `SIF_SMTP_*`. La configuració DEV `WEB_DEV_SMTP_MODE` i bústia `WEB_DEV_SMTP_TEST_RECIPIENT` es comproven també abans d'IDPAG; `redirect` només lliura a QA.

**Sis correus originals:** tres avisos interns de recuperació **pre-INSERT**, més tres avisos de confirmació **post-COMMIT**. El correu curt intern va a `inscripcions@formacio.prisma.cat`; resguard `resguard.secretaria@formacio.prisma.cat`; es conserva Secretaria, `inscripcions.prisma@gmail.com` i l'alumne. Se'n comprova el resultat `enviat()`/batch i es generen diagnòstics segurs. L'èxit SMTP no garanteix lliurament a bústia. No es fa cap reintent automàtic.

**Correccions de CURS que s'han traslladat:** buidatge de cursor de `params`, eliminació de `fetch()` incorrecte després dels INSERT auxiliars `mailing` i `poblacions_validar`, buffer de resposta AJAX perquè un error real no retorni un fals 200 i etiquetes `UC015_PACK_SQL_FAILURE` i `UC015_PACK_MAIL_STATUS` sense dades personals. La matrícula acadèmica ja confirmada no es desfà per un error auxiliar.

**Diagnosi de WEB-DEV sense nova alta:** verificar de manera privada `WEB_DEV_SMTP_MODE=redirect`, `WEB_DEV_SMTP_TEST_RECIPIENT` i permís send-as del remitent `inscripcions@formacio.prisma.cat`. Consultar només la presència de `params` (mai `VALOR`):

```sql
SELECT TIPUS, COUNT(*) AS actives
FROM params
WHERE TIPUS IN ('autentificacioInscripcioCopiaInscripcionsFormacio', 'autentificacioInscripcio')
  AND DATAI <= CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)
GROUP BY TIPUS;
```

Exigir exactament una fila de cada clau. Abans de repetir cap acció, conciliar `inscripcions`, `IDPAG`, el `requestId` i rebuts UC107. **No repetir el POST** per forçar correus de la matrícula existent.

Regressions: `node web/tests/uc015_pack_enrollment_writer_contract.cjs`, `node web/tests/uc015_pack_smtp_credentials_diagnostics_no_db.cjs`, `node web/tests/web_enrollment_mail_formacio_no_db.cjs`, `php web/tests/uc015_pack_postcommit_mail_no_db.php` i `php -l web/public/ajax/enviarInscripcioPack.php`. Sense MySQL8/SMTP/FTP/HTTP real no es marca VERIFICAT ni DESPLEGAT.


## Estat real de la integració
**INTEGRACIÓ A MAIN (13/11/2026):** PR [#1748](https://github.com/orgmeriemprismacat-del/verifactu/pull/1748) **MERGED** per commit `595cac7e08c672eaeb54911a3f4a181dc39eacbb`. Implementació de codi a MAIN comprovada rellegint els set escriptors/lectors (clau `autentificacioInscripcioCopiaInscripcionsFormacio`, sense clau anterior com a selector). Proves de contracte 221/221 en V8 sintètic; **NO PROVAT en PHP/Node natius ni en WEB-DEV/MySQL8/SMTP Comvive/FTP**. Els checks GitHub no han executat passos; no es presenten com a tests passats. Enviament real i bústia QA pendents.
