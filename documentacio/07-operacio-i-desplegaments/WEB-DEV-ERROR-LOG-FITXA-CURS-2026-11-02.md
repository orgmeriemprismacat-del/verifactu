# WEB-DEV · fitxa de curs i log privat (02/11/2026)

## Incidència reproduïda per inspecció de codi

URL de prova: `/cursos/acompanyar-infants-adolescents-perdues-dol`.

La resposta visible «Cannot open file log-web.txt» no identifica la causa de la fitxa:
els cinc gestors de `web/app/inc/missatgesError.php` feien `fopen` al fitxer
`logsWeb/error-log-web.txt` i executaven `exit` quan no podien obrir-lo.
La política vigent de DocumentRoot només publica `web/public/`; `logsWeb/`
és privat i no forma part del paquet de codi ni es crea automàticament.

## Solució en codi

- `web/app/inc/LegacyWebErrorLogger.php`: escriptura en el fitxer privat
  mitjançant `FILE_APPEND | LOCK_EX` quan el directori existeix i és escrivible.
  Si no, fallback a `error_log()` de PHP. Mai `echo` ni `exit`.
- `web/app/inc/missatgesError.php`: les cinc branques d'error reutilitzen el
  nou registrador i conserven el missatge visual amb el codi d'error original.
- `web/public/ajax/mostrar_curs.php`: només en desenvolupament, la incidència
  original registra classe, codi i extracte sanititzat en el log privat del
  servidor; no es publica el detall SQL ni la traça al navegador.
- `web/tests/legacy_web_error_logger_test.php`: test PHP sense BD per a la
  carpeta privada absent, fallback, append i neutralització de salts de línia.

No s'ha modificat el contracte del curs, dades, SMTP, PAY/SIF ni formularis.
El canvi de codi no confirma que les dades de la fitxa siguin completes.

## Desplegament WEB-DEV (FTP)

1. Actualitzar només `app/inc/LegacyWebErrorLogger.php`,
   `app/inc/missatgesError.php` i `public/ajax/mostrar_curs.php`
   dins de `htdocs/`; `DocumentRoot` continua apuntant a `htdocs/public/`.
2. Opcionalment crear `htdocs/logsWeb/` amb permisos d'escriptura per a PHP i
   sense accés HTTP. No crear mai `public/logsWeb/`; si no hi ha permisos
   compatibles, l'error queda registrat amb el logger del servidor.
3. Tornar a carregar la fitxa. Si s'hi veu un error 701/710/711/713, investigar
   la causa de dades; si hi ha error 0, revisar `WEB_COURSE_RENDER_FAILED` als
   logs privats de PHP/Apache.
4. Fer fum funcional a dues fitxes de cursos més i verificar que no hi ha
   dades personals o missatges SQL exposats al navegador.

## Diagnòstic de dades, només lectura (web_dev)

```sql
SELECT a.ID AS ID_AMIGABLE, i.ID AS ID_INFO, i.CODI_CURS,
       i.ESTAT AS INFO_ESTAT,
       (SELECT COUNT(*) FROM curs c WHERE c.CURS = i.CODI_CURS) AS EDICIONS,
       (SELECT COUNT(*) FROM filtres f WHERE f.ID_INFO = i.ID) AS FILTRES
FROM amigable a
LEFT JOIN informacio i ON i.ID_AMIGABLE = a.ID
WHERE a.URL = '/cursos/acompanyar-infants-adolescents-perdues-dol';

SELECT TIPUS, VALOR, DATAI, DATAF
FROM params
WHERE TIPUS IN ('dies-inscriu-cursos', 'limit-filtre-info-packs')
ORDER BY TIPUS, DATAI DESC;
```

`Info::__construct()` requereix `informacio` activa i depèn de `curs`,
`filtres` i `params`. Si falta `dies-inscriu-cursos`, l'expressió SQL
construïda a la primera consulta d'edicions pot quedar buida; no inventar
regles de disponibilitat ni omplir dades sense comparar amb `gestio`.

## Estat de validació

- Error secundari i punt de `exit`: identificat al codi de `main`.
- Logger alternatiu: validació local de sintaxi PHP i test sense BD.
- HTTP de WEB-DEV, integritat de `web_dev` i E2E: **pendents** després de FTP.
- No assumir que la fitxa ha quedat funcional fins comprovar l'error original.
