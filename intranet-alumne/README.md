# Portal de l'alumne · Increment UC-106

Canal parcial: aquest lot implementa la consulta dels cursos i l'accés al pagament de **CURS individual**. No és la promoció en bloc del campus ni substitueix certificats, aula oberta, dades personals o altres apartats originals.

## Entrades i autenticació

- `pagaments-cursos.php`: pantalla autònoma dels cursos del compte actual, inclosos els acabats encara pendents; no filtra per data de finalització.
- `ajax/cursos/obtenirUrlPagament.php`: GET `idPag`, resposta JSON `{ok,url}`. Revalida sessió actual del campus i titularitat a WEB. Ignora username, DNI, tipusInsc i imports del navegador. No accepta una sessió serialitzada com a prova d'identitat.
- `js/course-payment.js`: client de la pantalla. També intercepta els botons originals `.payInsc` (`pay-IDPAG-TIPUS`) si s'inclou al seu document amb `data-pay-origin` renderitzat al servidor. Atura el consumidor antic; no s'han copiat els altres handlers d'aula oberta/certificat ni el monòlit IntranetAlumne.

La pàgina original `meus-cursos.php` i el menú complet **no s'han promogut**; el punt d'entrada executable d'aquest increment és `pagaments-cursos.php`. La col·locació al menú i l'overlay sobre el portal instal·lat formen part de la integració del canal, encara no feta ni autoritzada com a desplegament.

## Configuració externa necessària

- `SIF_ENV`: el mateix entorn que WEB/PAY. No s'ha inventat un campus DEV o PRE; cal acreditar-ne la instància real.
- `PRISMA_CAMPUS_CONFIG_FILE`: camí absolut del `config.php` del campus corresponent, fora del repositori. Ha de proporcionar la sessió Moodle actual, `$USER`, `$CFG`, `isloggedin()` i `isguestuser()`.
- `PRISMA_CAMPUS_EXPECTED_ORIGIN`: origen HTTPS exacte, sense camí ni barra final; ha de coincidir amb `$CFG->wwwroot` i el host de la petició.
- `PRISMA_COURSE_ACCESS_CODE_ROOT`: directori privat amb les quatre dependències canòniques: `CourseCheckoutToken.php`, `inc/ExistingCoursePaymentAccess.php`, `inc/PrismaPayUrls.php`, `inc/WebDatabaseConfig.php`. No cal copiar la WEB completa al campus. Les dependències poden ser fora del DocumentRoot i en un servidor diferent de PAY.
- `WEB_DB_HOST`, `WEB_DB_NAME`, `WEB_DB_USER`, `WEB_DB_PASSWORD`, `WEB_DB_PORT`: credencial de lectura WEB del mateix entorn. El codi només executa SELECT; verificar els grants reals separadament. PHP amb mysqli, ctype i hash/HMAC.
- `UC014_COURSE_CHECKOUT_HMAC_SECRET`: secret existent del token de CURS, compartit de forma privada amb PAY; mínim 32 caràcters. No es copia cap secret al repositori ni se'n genera un d'operatiu.

Sense configuració/dependències coherents es retorna 503 genèric. No s'han configurat valors ni activat flags.

## Contracte de pagament

USUARI ve exclusivament de l'usuari autenticat del campus. El nom d'usuari es compara amb USUARI sense convertir-lo a float; si les dades no acrediten la correspondència exacta, no hi ha fallback cap a DNI, correu o una altra matrícula.

Només s'emet accés per una matrícula individual activa 0/1/M amb deute positiu, IDPAG únic en tots els estats i afiliació USOC validada si correspon. G/P/T no passen per aquesta entrada: resten als fronts dels seus productes, sense aplicar-los indegudament la unicitat individual.

Es reutilitza `CourseCheckoutToken` amb la seva signatura, ID d'inscripció i TTL preexistent de 30 minuts. L'enllaç és `https://pay-ENTORN.prisma.cat/pagament/#v1.…`; el fragment es consumeix pel mecanisme privat existent de PAY. Per regenerar-lo, cal tornar a validar sessió i matrícula. La matrícula no caduca ni es recrea. No es crea DS_ORDER, intenció, cobrament, factura, notificació o escriptura fiscal.

**Dependència obligatòria #1004:** selector PAY amb suport d'aquest token, publicat al mateix front propietari. Sense aquest consumidor integrat, el nou enllaç no s'ha de posar en servei. #998 conté els productors; #990, els writers/rebuts/journal. [Dossier UC-106](../documentacio/04-casos-us/UC-106/07-acces-portal-secretaria-2026-10-16.md).

## Proves locals

```sh
php -n intranet-alumne/tests/course_payment_portal_test.php
php intranet-alumne/tests/course_payment_runtime_test.php
php intranet-alumne/tests/course_payment_secretary_runtime_test.php
python3 intranet-alumne/tests/course_payment_sql_test.py
node intranet-alumne/tests/course_payment_browser_test.cjs
```

S'executen classes, AJAX, pàgina i JavaScript reals, amb adaptadors d'identitat/DB/DOM on s'indica. El runner de runtime carrega ctype explícitament amb `php -n`. La prova SQL usa SQLite sintètic, no MySQL. Autenticació real, dades, HTTP/navegador, SMTP, Redsys i E2E continuen ajornats fins al final. Sense merge, FTP, desplegament o migracions.
