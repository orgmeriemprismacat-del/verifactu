# WEB-DEV · Error MySQL 1210 en fitxes de curs (02/11/2026)

## Incidència

En el recorregut de les fitxes de cursos, MySQL pot retornar l'error **1210, ER_WRONG_ARGUMENTS, HY000**, en executar una consulta preparada amb un argument de tipus incorrecte. El productor exacte d'una incidència HTTP no s'ha comprovat encara als logs de WEB-DEV.

S'ha identificat una causa concreta al codi de @main: el mètode \`Curs::__teEdicionsReconegudes()\` prepara \`ORDER BY ANY, MES LIMIT ?\`, però vincula els paràmetres com \`"sdd"\`, de manera que el \`LIMIT\` es passa com a \`double\`. El mètode es crida tant des de \`Info.php\` (edicions i preu) com des de la targeta/resum de \`Curs.php\`.

## Solució, de mínima superfície

- \`web/app/inc/PublicCourseEditionLimit.php\`: parser de \`params.VALOR\` que admet únicament un enter positiu, incloent zeros inicials, sense imposar cap límit inventat. Fallada tancada amb \`WEB_COURSE_EDITION_LIMIT_INVALID\` i codi 714 quan falta o no és vàlid.
- \`web/app/Curs.php\`: utilitza el valor validat i fa \`bind_param("sdi", ...)\` per al \`LIMIT ?\`. No canvia SQL, dates, edicions ni polítiques d'inscripció.
- \`web/tests/public_course_edition_limit_no_db_test.php\`: proves de valors vàlids i invàlids, i contracte estàtic del lloc de consum.

No es toca \`public/ajax/mostrar_curs.php\` perquè el diagnòstic \`WEB_COURSE_RENDER_FAILED\` de la PR #1464 ja registra fitxer, línia i SQLSTATE en desenvolupament.

## Validació

- Sintaxi del parser: \`php -l\` local OK.
- 18 verificacions pures de validació PHP 8.4.24: OK, mateix blob SHA que a GitHub (\`45e3169816e9b018af52f183fe34a665bb920824\`).
- Contracte de la vinculació \`sdi\`: revisat al codi de GitHub.
- **Sense prova MySQL/HTTP/FTP al hosting.** No es declara resolt el curs fins al fum de navegador.

## Fitxers per al FTP WEB-DEV

Després de fusionar el canvi a main, tornar a pujar sota \`htdocs/\`:
1. \`web/app/Curs.php\` → \`htdocs/app/Curs.php\`
2. \`web/app/inc/PublicCourseEditionLimit.php\` → \`htdocs/app/inc/PublicCourseEditionLimit.php\`

El \`DocumentRoot\` continua sent \`htdocs/public/\`; no publicar \`app/\` com a arrel HTTP.

## Consulta SQL de només lectura a web_dev

\`\`\`sql
SELECT TIPUS, VALOR, DATAI, DATAF
FROM params
WHERE TIPUS IN ('limit-editions', 'limit-editions-subv')
ORDER BY TIPUS, DATAI DESC;
\`\`\`

Verificar que els registres que consulta el runtime tenen un \`VALOR\` enter positiu. No substituir automàticament \`NULL\`, zero ni valors divergents: contrastar l'autoritat amb la taula original de \`gestio\` i amb la finestra de vigència.

## Acceptació

1. Recarregar les dues fitxes ja afectades i un curs de control.
2. Si encara surt Error 1210, llegir el log PHP/Apache privat buscant \`WEB_COURSE_RENDER_FAILED\`. La coincidència esperada és \`source=Curs.php:<línia>\`, \`code=1210\` i \`sqlstate=HY000\`; si la font és una altra, investigar-la sense tapar-la.
3. Comprovar que el nombre d'edicions i l'estat dels botons no han variat respecte de les regles de negoci.
4. No interpretar la fusió GitHub com un desplegament al hosting, ni autoritzar proves de Redsys o emissions fiscals.

**Estat:** correcció de codi preparada; error HTTP concret pendent d'atribució final mitjançant logs i smoke.
