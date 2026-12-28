# FAC044 · DEV · modal operatiu

## Fitxers INTRANET FTP (mateix path relatiu)

- `intranet/app/pages/gestio-devolucions.php`
- `intranet/app/PendingRefundCourseLabels.php` (nou)
- `intranet/public/js/gestio-devolucions.js`
- `intranet/public/css/gestio-devolucions.css`

Cap canvi de WEB/PAY per aquest pedaç; es reutilitza la connexió WEB DEV existent per llegir només nom d'edició. No cal SQL, cron, flag ni secret nou.

## Verificació a DEV

1. Recarregar completament Gestió de devolucions i comprovar que el títol és el nom del curs si el catàleg té l'edició inequívoca. Codi/edició/DNI/origen en segon pla; alumne i expedient a la capçalera.
2. En un QA de consulta pendent de retornar, es veuen els tres blocs (import, mètode, justificant) i el peu amb dos botons deshabilitats; ni fitxer carregable ni escrit possible. En un expedient operatiu amb permisos, tots els controls i la revisió del retorn funcionen sota les mateixes condicions anteriors.
3. En pendent de decidir, es veuen les decisions aplicables; el canvi només si l'origen real és Anul·lació de curs. En incidència, resoldre només si la incidència real ho permet. No modificar cap estat/evidència QA per aconseguir una captura.
4. Comprovar pestanyes, tancament, scroll interior, peu visible i reflow a mòbil. En obrir el formulari de Cancelar retorn i tornar enrere s'han de conservar les dades introduïdes, sense ha tractar cap moviment.
5. Sense una baixa/anul·lació, excés, duplicat o reducció reals, no s'han d'incorporar els 15 rebuts com a devolucions. Les altes natives no requereixen el cron històric; si falla un recorregut, identificar l'error real del productor. No executar un retorn bancari per validar només el disseny.

Proves de codi: 6 suites Node i 13 assercions PHP pures PASS, lint PHP/JS PASS. Test Chromium preparat però executable absent; verificació visual/HTTP/MySQL/FTP DEV pendent.
