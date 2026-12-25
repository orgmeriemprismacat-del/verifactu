# Factura manual INTRA DEV · diagnòstic de càrrega 25/12/2026

Decisió [DEC-INTRA-FACTURA-MANUAL-ACCESS-2026-12-25-01](../../00-control/01-governanca/DEC-INTRA-FACTURA-MANUAL-ACCESS-2026-12-25-01.md). Base revisada: `9e4ce6bc0f1d6555e4b9d9c6b68627e3f3f2f93e`. La pantalla es pot obrir en DEV sense flags d'emissió, amb sessió vàlida i VIEW+EDIT exactes. PRE/PROD i terminals monetaris mantenen els gates existents. No autoritza cap cobrament, factura, rectificativa, enviament o AEAT.

## FTP (només fitxers de runtime modificats)
- `intranet/app/ManualInvoiceWorkspaceAccess.php`
- `intranet/app/pages/facturacio-crear-factura-manual.php`
- `intranet/app/IntranetErrorPage.php`
- `intranet/app/ManualInvoicePageDiagnostic.php`
- `intranet/public/facturacio-crear-factura-manual.php`
- `intranet/public/ajax/facturacio/facturaManual.php`
- `intranet/app/ajax/facturacio/facturaManual.php`

DocumentRoot: `intranet/public/`. Desplegar els PHP d'app fora del públic, inclòs el **nou** ManualInvoicePageDiagnostic.php, abans dels controladors. Verificar app/inc/comprovarSessio.php, CSS/JS del formulari, gateway AJAX i les dependències del shell a les rutes canòniques; no copiar directoris de referència ni secrets. Cap migració.

## Comprovar sense mutacions
1. Login DEV normal amb l'operador autoritzat; GET de la ruta exacta sense paràmetres (esperat 200 i assets 200). Cap clic d'emissió, cobrament o enviament. Això requereix desplegament i BD correctes.
2. Si falla, copiar la referència de la pantalla o de la capçalera X-Prisma-Manual-Invoice-Reference i cercar `INTRA_MANUAL_PAGE ref=<referència>` al log Apache/PHP. El log identifica RUNTIME/HOST, SESSION_*, ACL_*, CSRF, dependència concreta, FORM, SHELL_CONNECTION/SHELL_RENDER/PORTAL_RENDER. Les fallades de gateway o de la pròpia classe de diagnòstic tenen un indicador fix sense referència.
3. Per ACL, consulta només de lectura a intra_dev:

```sql
SELECT ID, URL, ROLS_VISUALITZAR, ROLS_EDITAR
FROM apartats
WHERE BINARY URL = BINARY '/facturacio/factures/crear-factura-manual/';
```
Ha d'haver-hi exactament una fila i l'usuari actual ha de tenir ambdós permisos. No crear ni corregir permisos automàticament. Per connexions, comprovar la configuració privada existent i el compte de lectura per entorn; no enganxar secrets als logs.
4. Sense sessió, 401; amb sessió sense permís, 403; error tècnic 503, sense formulari parcial. El gateway conserva les respostes de frontera existents. El bootstrap AJAX retorna JSON de rebuig sense permetre repetir una emissió.

## Proves
- `node intranet/tests/manual-invoice-page-diagnostic.test.cjs` PASS i `node --check intranet/public/js/facturacio-crear-factura-manual.js` PASS sobre còpies dels fitxers candidats.
- `php intranet/tests/manual-invoice-page-diagnostic-no-db.php` preparada, no executada (PHP CLI absent).
- Hosting DEV, ruta HTTP, sessió real, MySQL, inspecció visual, permisos i FTP NV. La causa exacta de l'error original no està acreditada fins a repetir el GET amb el nou diagnòstic. Sense activació de flags ni canvis PAY.
