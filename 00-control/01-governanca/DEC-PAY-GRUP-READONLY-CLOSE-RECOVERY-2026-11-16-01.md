# DEC-PAY-GRUP-READONLY-CLOSE-RECOVERY-2026-11-16-01 — Recuperació acotada d'un tancament duplicat al lector GRUP/PACK

- **Data:** 16/11/2026.
- **Estat de decisió:** ACORDADA per objectiu: la responsable insisteix que cal resoldre el 1501 real de la pàgina de pagament GRUP/PACK, després de múltiples correccions sense resultat. L'estratègia concreta és una reparació tècnica acotada; la seva eficàcia continua **PENDENT DE VERIFICACIÓ HTTP**, no una aprovació de canvis fiscals.
- **Àmbit:** exclusivament el GET autenticat `/ajax/mostrar_pagina_pagament_grup_automatic.php` del PAY-DEV, durant la construcció i representació de `PagamentGrupAutomatic`. La mateixa ruta presenta GRUP i PACK.
- **Origen verificable:** GET del 16/11/2026 11:19:20 Europe/Madrid, HTTP 503, traça `c7effc18a82e2b58`, log `stage=ENROLLMENT_SCOPE reason=MYSQLI_STMT_ALREADY_CLOSED site=ConnexioBBDD_PreparedStatment.php line=274 callsite=OTHER class=Error`; altra petició a les 11:19:13 amb el mateix error.
- **Antecedents:** #1813 va retirar el segon `closeStmt()` de `Curs.php`, però el servidor confirma la recurrència; #1834 permet diagnosticar `MYSQLI_STMT_ALREADY_CLOSED` i #1838 només modifica la pàgina i l'error visual.
- **Relació amb decisions prèvies:** `DEC-PAY-GRUP-CURS-DOUBLE-CLOSE-MAIN-2026-11-16-01` rebutjava explícitament *silenciar globalment* els errors de `closeStmt()`. Es **manté** aquesta prohibició; la present excepció és molt més estreta i desactivada per defecte.

## Decisió tècnica i controls

Quan i només quan el lector PAY de GRUP/PACK ha verificat el token i entra al flux GET de construcció/representació, habilita temporalment `ConnexioBBDDSTMT::setGroupedReadOnlyDuplicateCloseRecovery(true)` amb `try/finally` que restaura `false` també davant d'excepcions.

El wrapper `ConnexioBBDDSTMT::closeStmt()` continua cridant realment `$this->sentencia->close()`. Només si aquest `close()` llança un `Error` que conté exactament `mysqli_stmt object is already closed`, i el guard acotat està actiu, s'evita propagar-lo: l'operació ja no té cap efecte perquè la sentència ja està tancada. **Cap altra excepció no s'amaga**: errors d'objecte no inicialitzat, preparació/execució SQL, inconsistències de matrícula, saldos, autoritzacions i fallades d'infraestructura continuen fallant com abans. El guard no afecta `mysqli_stmt::close()` cridat directament ni cap altre endpoint.

Un únic registre per GET recuperat, sense SQL, arguments ni dades personals, documenta l'incident:
`PAY_GROUP_VIEW_ALREADY_CLOSED_STMT_RECOVERED caller=<basename autoritzat>:<número>`.
La font es determina dins del mateix wrapper amb `debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)`; un origen no reconegut apareix com `OTHER`. Això permet localitzar i retirar posteriorment la causa legacy sense exposar rutes absolutes.

## Alternatives descartades

- Canviar globalment `closeStmt()` a no-op o capturar qualsevol `Throwable`: descartat perquè ocultaria errors rellevants en altres rutes i en operacions econòmiques.
- Continuar fent canvis estètics o afegir només més traça: no recupera el formulari.
- Modificar dades, `params`, matriculacions, estats de pagament, imports, `DS_ORDER`, formularis fiscals o SIF per forçar l'èxit: prohibit.

## Codi i proves

- `web/app/ConnexioBBDD_PreparedStatment.php` i mirall privat PAY `sif/private/checkout-release/ConnexioBBDD_PreparedStatment.php`.
- `web/public/ajax/mostrar_pagina_pagament_grup_automatic.php` i mirall privat PAY corresponent.
- Manifest SHA-256 privat: **només** les dues entrades afectades.
- Prova PHP nativa, sense connexió MySQL: `sif/tests/run-pay-group-readonly-duplicate-close-no-db.php` comprova una primera crida, el segon tancament fora de ruta, la recuperació només en GET, la restauració de la restricció i la propagació d'errors inesperats.
- Regressió de miralls i hashes a `sif/tests/run-pay-group-1501-diagnostics-no-db.cjs`, runner `run-pay-group-1501-native-gate.cjs` i workflow filtrat.

## Promoció i acceptació

**Només DEV:** publicar selectivament el wrapper i el lector AJAX al `SIF_PAY_WEB_ROOT` privat de PAY-DEV amb manifest sincronitzat; mantenir també les còpies WEB del mateix entorn a la seva disposició pròpia. No publicar manifest o wrapper al DocumentRoot HTTP. No modificar `pagina_pagament_automatic.php` ni `pagina_pagament_grup_automatic.php` en aquesta reparació.

**Prova necessària, sense càrrecs:** obrir l'enllaç ORIGINAL de pagament GRUP/PACK i comprovar la resposta GET del lector: HTTP 200, dades i saldo verificats segons matrícula, cap token o PII a logs, i registre opcional `PAY_GROUP_VIEW_ALREADY_CLOSED_STMT_RECOVERED` amb caller. Si persisteix 503, correlacionar la nova `X-Prisma-Pay-Group-Trace` amb el motiu privat; no fer reintents de cobrament ni eliminar pagaments.

**Estats independents:** DOCUMENTAT/IMPLEMENTAT en branca; proves natives PHP/Node disponibles però la seva execució completa, E2E MySQL, GET amb cookie real i FTP/OPcache no acreditats. **No considerar el 1501 resolt fins a obtenir HTTP 200 a PAY-DEV.** PRE/PROD, Redsys, AEAT i qualsevol activació fiscal són fora de l'abast.

## Integració real a main (16/11/2026)

**PR #1840 FUSIONADA:** `418d7a07b04fa8d894fa37b7f3e4b9ec2973683b`. Estat GitHub verificat `merged=true`; els dos `ConnexioBBDD_PreparedStatment.php` WEB/PAY són idèntics, com també els dos lectors AJAX. Manifest privat: `ConnexioBBDD_PreparedStatment.php` SHA-256 `3b567ab117186f2a0dad03146e6aab0b5aaf00ee273fd6c71e3e7177a2c0ec85`; `ajax/mostrar_pagina_pagament_grup_automatic.php` SHA-256 `2b93d1c9c14cd169ecc90f2a6abaca213cb6a50f40d00856eb8e49e4aa168875`.

**PROVES:** 18 comprovacions estàtiques de fonts, guards, proves i hashes superades sobre la branca candidata; suite PHP/Node nativa sobre el checkout real, MySQL i navegador PAY-DEV encara no acreditats. **DEPLOY FTP: NO VERIFICAT. ACCEPTACIÓ 503/1501: NO VERIFICADA.** La recuperació és una mesura específica per al tancament repetit, no el tractament de qualsevol error de base de dades.
