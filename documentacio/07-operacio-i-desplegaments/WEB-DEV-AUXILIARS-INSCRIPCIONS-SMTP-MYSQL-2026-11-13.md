# WEB-DEV · USOC/Afiliat, TALLER i BESCANVIA — paritat SMTP i mysqli (13/11/2026)

La decisió [DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01](../../00-control/01-governanca/DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01.md) estableix `WEB.params.TIPUS='autentificacioInscripcioCopiaInscripcionsFormacio'` per al correu curt, com CURS. L'altra identitat `WEB.params.TIPUS='autentificacioInscripcio'` es conserva.

## Correccions revisades sobre el codi actual

Els tres PHP reutilitzaven la mateixa SELECT preparada de `params` sense drenar el cursor abans de recuperar el segon compte. El nou codi fa `store_result()`, comprova exactament una fila activa per cada clau i els tres camps `username|password|nameUser`, `free_result()` abans del segon `execute()`, i denega credencials incompletes. **No** llegeix credencials des de variables d'entorn i conserva `MailSMTPComvive` i les destinacions originals.

- **Afiliat/USOC:** s'elimina el `fetch()` post-INSERT de `inscripcions` abans de la fotografia comercial `UsocFinancingTariff::freeze`, i el `fetch()` després d'INSERT a `poblacions_validar`.
- **TALLER:** s'eliminen els `fetch()` després d'INSERT de `mailing` i `poblacions_validar`.
- **BESCANVIA:** mateixos dos `fetch()` post-INSERT eliminats. Cinc crides incorrectes `mysqli_stmt->num_rows()`/`$stmtParam->num_rows()` passen a la propietat `->num_rows` real de `mysqli_stmt`.

Es conserven, respectivament, 7, 6 i 6 llocs estàtics d'enviament `MailSMTPComvive`, els mateixos assumptes, plantilles, adreces, IDPAG, UC107 i regles comercials.

## Verificació

`node web/tests/web_enrollment_auxiliary_mysql_smtp_hygiene_no_db.cjs` verifica 36 invariants de font; `node web/tests/web_enrollment_mail_formacio_no_db.cjs` n'inclou el perfil SMTP. Són comprovacions de fonts, no enviament real. Abans d'activar aquests fluxos a DEV: `php -l` dels tres fitxers PHP, execució nativa Node/PHP, revisió de les dues files vigents de `web_dev.params` sense consultar `VALOR`, configuració `WEB_DEV_SMTP_MODE=redirect`, validació send-as i prova de bústia QA. **No** repetir un POST per reenviar correus d'una matrícula ja registrada; no activar PRE/PROD sense evidència.


## Estat real de la integració
**INTEGRACIÓ A MAIN (13/11/2026):** PR [#1748](https://github.com/orgmeriemprismacat-del/verifactu/pull/1748) **MERGED** per commit `595cac7e08c672eaeb54911a3f4a181dc39eacbb`. Implementació de codi a MAIN comprovada rellegint els set escriptors/lectors (clau `autentificacioInscripcioCopiaInscripcionsFormacio`, sense clau anterior com a selector). Proves de contracte 221/221 en V8 sintètic; **NO PROVAT en PHP/Node natius ni en WEB-DEV/MySQL8/SMTP Comvive/FTP**. Els checks GitHub no han executat passos; no es presenten com a tests passats. Enviament real i bústia QA pendents.
