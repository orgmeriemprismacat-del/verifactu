# WEB-DEV · CURS · credencial SMTP original de WEB.params (13/11/2026)

## Regressió de clau, no del transport

El contracte original de `codi-drive/web-actual/ajax/enviarInscripcio.php`, la PR #1563 integrada selectivament per #1570 i la decisió **DEC-WEB-INSCRIPCIONS-SMTP-FORMACIO-2026-11-04-01** exigeixen conservar `params.TIPUS='autentificacioInscripcioCopiaInscripcions'` amb `VALOR=username|password|nameUser` per al correu curt d'alta i `params.TIPUS='autentificacioInscripcio'` per als altres missatges. És diferent del *From* `inscripcions@formacio.prisma.cat`, ja aprovat.

El commit `76e1c93c6d5a4101f0f0296c621e839cce909f01` (09/11/2026), titulat «canvi de correu inscripcions@prisma.cat per inscripcions@formacio.prisma.cat», va modificar **només la clau de params** del correu curt a `autentificacioInscripcioCopiaInscripcionsFormacio`. El codi ja tenia `From: inscripcions@formacio.prisma.cat`. Això fa fallar la comprovació existent `web/tests/web_enrollment_mail_formacio_no_db.cjs` en CURS, encara que les altres quatre variants WEB conserven el nom de clau acordat.

El fitxer `original/web/ajax/enviarInscripcio.php` conté històricament la variant `...Formacio`, però la decisió posterior i la font original del desplegament `codi-drive/web-actual/` estableixen expressament `...CopiaInscripcions`. La correcció és, per tant, **restaurar aquesta clau acordada en una sola línia**. No canvia SMTP Comvive, credencials, contrasenyes, subjectes, destinatari, plantilla, From/Reply-To, seqüència UC107, pagaments, reserves ni factures.

## Condicions abans de desplegar

A WEB-DEV, comprovar només el nombre de registres actius, sense llegir `VALOR`:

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

Per al contracte aprovat, cal exactament una fila activa de `autentificacioInscripcioCopiaInscripcions` i una d'`autentificacioInscripcio`. No modificar `params.VALOR`, no inventar credencials, no fer fallback a `WEB_SMTP_*` o `SIF_SMTP_*`. Confirmar al servidor SMTP que el compte de correu curt és autoritzat a fer send-as de `inscripcions@formacio.prisma.cat`.

A DEV, `WEB_DEV_SMTP_MODE=redirect` i `WEB_DEV_SMTP_TEST_RECIPIENT` són només la política de **destinació de proves**, no els comptes d'autenticació. No enviar missatges a alumnes. No repetir una matrícula real per forçar SMTP.

## Estat

IMPLEMENTAT EN BRANCA, 1 línia de runtime modificada. Comprovar `node web/tests/web_enrollment_mail_formacio_no_db.cjs` i `php -l web/public/ajax/enviarInscripcio.php`; la prova estàtica en V8 amb fitxers sintètics no prova el servei SMTP o la base WEB-DEV. **Sense desplegament, MySQL8, validació send-as, HTTP o lliurament real**. NO-GO fins a verificar el registre de params i la bústia QA.
