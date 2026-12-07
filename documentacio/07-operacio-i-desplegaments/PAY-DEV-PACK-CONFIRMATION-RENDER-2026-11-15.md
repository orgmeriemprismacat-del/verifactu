# PAY-DEV — Diagnòstic del render de confirmació PACK (15/11/2026)

## Incidència observada

El 15/11/2026 a les 13:21:58 (Europe/Madrid), el registre PHP/Apache de PAY-DEV indica:

```text
PAY_PACK_CONFIRMATION_FAILURE reason=PACK_CONFIRMATION_RENDER_UNAVAILABLE
```

**No acredita ni un cobrament ni un rebuig Redsys.** És el text de substitució d'un `catch (Throwable)` a la consulta AJAX de confirmació PACK. Es desconeix la classe, el fitxer i la línia causants de l'excepció real al servidor.

El flux que s'ha inspeccionat és `/packs/confirmacio/` → `ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php` → verificació MAC del token `PackConfirmationToken` → `inscripcions.ID` → `IDPAG` del PACK → `new PagamentGrupAutomatic(IDPAG)` → `mostrarPaginaConfirmacio()`.

La correcció de l'ID d'inscripció a IDPAG consta fusionada a main a la PR #1778, **no acreditada com a desplegada**. La PR #1788 ha corregit a main un SQL buit de `Curs.php` per a GRUP i afegit diagnòstic de `PAY_GROUP_VIEW_1501`; tampoc s'ha acreditat que estigui present en el checkout privat PAY-DEV.

## Canvis acotats de diagnòstic

1. El PHP AJAX registra **una referència aleatòria de 16 hex** a `X-Prisma-Pay-Pack-Trace` i al log `PAY_PACK_CONFIRMATION_FAILURE`, amb `stage`, `reason`, `site` (nom de fitxer de llista tancada), `line`, `class` i només `MYSQL_ERRNO_*` + `sqlstate` quan aplica. No emet token, path privat, DNI, IDPAG, SQL, credencials ni text brut de l'excepció.
2. Etapes: `TOKEN_COOKIE`, `WEB_DB_CONNECT`, `ENCRYPTION_KEY_READ`, `TOKEN_DECODE`, `ENROLLMENT_SCOPE`, `VIEW_CONSTRUCT`, `VIEW_RENDER` i `COMPLETE`.
3. Errors coneguts de PACK/GRUP classifiquen amb codis fixos; els errors PHP freqüents queden tipificats com `LEGACY_PREPARE_FALSE`, `UNDEFINED_FUNCTION`, `UNDEFINED_METHOD`, `MISSING_CLASS` o `MISSING_DEPENDENCY` quan es poden reconèixer sense registrar-ne els arguments.
4. El JS de l'AJAX mostra l'error de manera segura i, si rep el header, la referència. Les incidències de pagament s'adrecen a **suport.informatic@prisma.cat**, no a Secretaria. Manté l'avís de no tornar a pagar sense comprovar l'estat.
5. El controlador conserva l'autenticació i la resolució d'abast originals. No s'han canviat cookies, tokens, SQL de matrícula, Redsys, SIF, imports, hash fiscal, factures, correus de postpagament ni configuració.

### Fitxers canònics i còpies PAY

| Origen WEB | Destí PAY privat |
| --- | --- |
| `web/public/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php` | `htdocs/private/checkout-release/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php` |
| `web/public/js1619773569/mostrarConfirmacioPagamentGrupAutomatic.min.js` | `htdocs/private/checkout-release/js1619773569/mostrarConfirmacioPagamentGrupAutomatic.min.js` |
| `web/public/pagina_confirmacio_grup_automatic.php` | `htdocs/private/checkout-release/pagina_confirmacio_grup_automatic.php` |

El manifest versionat `sif/private/checkout-release/release-manifest.json` conté els SHA-256 de les tres còpies i **no** s'ha de penjar al DocumentRoot ni modificar a mà al hosting. El destí real és el directori resolt per `SIF_PAY_WEB_ROOT`; validar-lo abans de copiar res amb FTP. El `sif/public/` del SIF no és el checkout privat.

### Validacions abans del desplegament DEV

- Comparar byte a byte els 3 parells WEB/PAY i verificar SHA-256 contra el manifest.
- `php -l` sobre el PHP AJAX, pàgina i runner; `node --check` sobre el JS; `php sif/tests/run-pay-grup-pack-audit-no-db.php`.
- Verificar amb el fitxer desplegat que `/packs/confirmacio/` i l'AJAX segueixen amb el mateix abast de cookie i accés. Provar token correcte, caducat o alterat, manca/duplicat de `keyEncriptar`, inscripció inexistenta i errors SQL sintètics. No registrar mai els valors dels tokens.
- Amb el mateix enllaç existent i **sense enviar cap formulari de pagament**, fer una càrrega de la confirmació. Recollir l'HTTP status, el valor de `X-Prisma-Pay-Pack-Trace` i la línia privada del mateix `trace` amb `stage/reason/site/line/class`.
- Si falla abans del `try` de l'AJAX (p. ex. dependència PHP no carregada), el log pot mostrar `PAY checkout failure` sense traça PACK. Diagnosticar aquesta branca a part.

### Investigació de la causa segons la nova traça

| Traça | Revisió read-only prioritària |
| --- | --- |
| `WEB_DB_CONNECT` / `ENCRYPTION_KEY_READ` | Connexió WEB de PAY i exactament una clau `params.keyEncriptar` activa |
| `ENROLLMENT_SCOPE` | Inscripció PACK activa, ID correcte, IDPAG del conjunt, consulta SQL |
| `VIEW_CONSTRUCT` | `PagamentGrupAutomatic`, cursos/edicions `Curs.php` i `EdicioPack.php`, dades `info_pack`, modes MySQL |
| `VIEW_RENDER` | `Template.php`, getters dels pagaments, dependències de formulari i configuració de checkout |
| `OTHER`/sense traça | Error abans del catch o fitxer desplegat desactualitzat: comparar versió i ruta real |

**NO-GO de desplegament fora de DEV / cobrament real:** aquesta PR és diagnòstic de presentació. La causa del 15/11 no queda resolta fins que una traça de PAY-DEV acrediti la fallada real; no netejar cobraments ni modificar el ledger fiscal per deducció.
