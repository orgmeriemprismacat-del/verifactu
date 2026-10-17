# UC-106/12 · Titular acadèmic WEB i identitat autenticada Moodle

**Contrast de codi:** main inicial `d86dbe48e24dc3156296b071f99cc0354ad4f418`; davant la integració concurrent de #1013, main posterior `b3673d625adf2ded061e26f5eda278ae0b26a674`. Implementació d'aquest increment a la PR #1012, DRAFT i no integrada.

## Fonts i regla

- Les dues estructures WEB versionades (`web/database/bootstrap/web_dev_2026-10-10.sql`, blob `3bd79d719f7fea584112a419430c0820b1aed395`, i `web/database/schema-next/web_dev_greenfield_2026-10-10.sql`, blob `1268df21ce052bd17ee21cf10786d45a0f9bceab`) declaren `inscripcions.usuari INT NOT NULL`. No impliquen que aquest sigui el tipus físic instal·lat avui.
- El writer `web/ajax/enviarInscripcio.php`, revisat inicialment al blob `1ed5040aa695d1c281ead8975a10d17ba2aa89f5`, deriva `$usuariBD` a partir dels dígits del document identificatiu. Els canvis nous de #1013 al writer no són una prova de correspondència amb Moodle i s'han de tornar a revisar al seu SHA.
- `original/intranet-alumne/IntranetAlumne.php` i `codi-drive/intranet-alumne-actual/IntranetAlumne.php` contenien el lector `USUARI = ?` i l'emissor V1 antic. Aquestes vies no es recuperen; el bind 'd' històric pot perdre precisió i l'emissor AES-CBC no és la via segura.
- La UC-106 revalidada usa `CampusPaymentSession::open()` per obtenir `$USER->username` de la sessió Moodle. `ExistingCoursePaymentAccess` exigeix coincidència **literal** amb el valor llegit de WEB, sense confiar en identificadors del navegador, sense convertir un text arbitrari a INT ni substituir-lo per `$USER->id`, DNI o correu.
- La comparació SQL amb una columna INT pot convertir implícitament cadenes; el postfiltre literal evita mostrar una matrícula atribuïda a un altre nom, però un compte Moodle alfanumèric podria no trobar el seu expedient. No inventar un nou mapatge: és una dependència **de dades i identitat a determinar**. La via autoritzada de Secretaria no crea cap inscripció.

## Verificació preparada, no executada en cap servidor

[`web/database/diagnostics/UC106_CAMPUS_OWNER_METADATA_READ_ONLY.sql`](../../../web/database/diagnostics/UC106_CAMPUS_OWNER_METADATA_READ_ONLY.sql) té quatre SELECT de metadades del schema WEB seleccionat: nom/versió, `ID`/`IDPAG`/`usuari` amb tipus i col·lació, motor de `inscripcions` i índexs declarats. No llegeix DNI, correus ni registres d'alumnes i no executa USE, DML o DDL. Els resultats de DEV/PRE s'han de captar amb permisos de lectura autoritzats, no en aquest lot.

[`web/tests/uc106_campus_owner_contract_test.cjs`](../../../web/tests/uc106_campus_owner_contract_test.cjs) valida estàticament les fonts versionades, el diagnòstic i la comprovació estricta del lector. Aquest runner no pot provar el mapatge d'un alumne real ni el motor/índex del hosting. El diagnòstic complementa el preflight `UC106_SHARED_IDPAG_READ_ONLY.sql` i els diagnòstics acadèmics existents; no els substitueix.

## Pendents i coordinació

- **A main:** matrícula persistent, mutex, journal, reintents i confirms V2 (#1008/#1011); els deltes de #1013 afecten preu/alta i són independents del lector d'aquest annex.
- **PR #1012:** correcció de privadesa i coherència de botó amb IDPAG inequívoc; diagnòstic de contracte físic publicat; no codi alternatiu de cobrament.
- **PR #1004:** propietària del consumidor `CourseCheckoutToken` al selector PAY i del decoder legacy; hi ha comentari de defecte d'IV no autenticat amb prova sintètica. **PR #996:** propietària de guard documental d'oferta AP. No es fan correccions competidores.
- **Layouts:** overlays de `meus-cursos.php` i `alumnes-mostrar-alumne.php` encara no són pàgines canòniques integrades. No promoure en bloc un portal que manté URLs de producció, classes llegades i altres fluxos.
- **Entorn/final:** comprovar esquema WEB-DEV/PRE i la correspondència consentida dels comptes de prova Moodle amb `USUARI` numèric, inclosos zeros inicials i comptes no numèrics; el cost del nou `EXISTS`, permisos SELECT, taules InnoDB del journal/rebut, versions de navegador, crons, SMTP, Redsys i E2E. Proves UC-107-FIN expressament ajornades fins al final del desenvolupament.

**Estat:** DOCUMENTAT i diagnòstic/test **EN BRANCA**, dades i hosting NO EXECUTATS, cap merge/desplegament/FTP/migració/flag. UC-106 **PARCIAL / NO-GO**; s'ha conservat històric amb la font `SUPERADA PER` només per als lots ja integrats.

## Precisió PHP/MySQL: USUARI INT recuperat per mysqli

**Incidència reproduïble amb tipus PHP:** `mysqli_stmt::bind_result` pot retornar `inscripcions.USUARI` com a `int` si la columna WEB és `INT`, mentre Moodle proporciona `$USER->username` com a `string`. La comparació `$owner === $username` podia ocultar les matrícules legítimes dels comptes numèrics; el llistat i el link no compartirien criteri.

**Correcció de codi dins #1012:** `ExistingCoursePaymentAccess::ownerMatches()` accepta exclusivament un `int` o una `string` procedents del resultat MySQL i exigeix `(string) $owner === $username`. El mateix predicat s'usa al llistat i en `assertPayable()`, per evitar criteris divergents. No s'accepten floats, booleans, NULL, prefixos numèrics, zeros inicials diferents, ni es reconstrueix DNI o Moodle ID. El paràmetre original del SQL continua lligat com a cadena i el token continua requerint ID/IDPAG originals.

**Regressions afegides:** propietari enter 12345678, token correcte vinculat a 110/310, variant 012345678 rebutjada i tipus inesperats rebutjats. Test estructural comprova que no hi ha dos predicats diferents. La correspondència entre usuaris Moodle reals i WEB instal·lat i l'efecte de la collation/índex es manté **PENDENT DE VERIFICAR a l'entorn**, sense consulta de dades ni migració en aquest lot.

**SUPERADA PER aquesta correcció:** la interpretació que la igualtat de **tipus PHP** entre USUARI i username era obligatòria. Es manté obligatòria la igualtat exacta del valor textual; no es canvia la decisió de propietat ni la fitxa històrica.

### Regressió executable sense mysql ni dades

S'afegeix `intranet-alumne/tests/course_payment_owner_type_pure_test.php`: carrega la classe real `ExistingCoursePaymentAccess` del repositori i, per `ReflectionMethod`, executa directament `ownerMatches` en 15 casos. Ordre prevista: `php -n intranet-alumne/tests/course_payment_owner_type_pure_test.php`. Cobreix `INT` retornat per mysqli, username numèric exactament equivalent, zeros inicials, diferències de majúscules/accents, notació científica i tipus inesperats.

**Execució local efectuada:** `php -n -l` PASS i **15/15 PASS** en PHP 8.4 amb un arbre temporal que conté **únicament la còpia literal del mètode** verificat al blob `6fbe049fec621fd87de5ddac582b6bf79a75b65c`; **NO** és una execució del runner contra el checkout complet de GitHub. La suite completa, mysqli/MySQL real, Moodle i E2E queden ajornades. Prova versionada i reproduïble quan existeixi el checkout.

## Superació parcial per UC-106/17 · 17/10/2026

La regla més antiga `USUARI` numèric == `Moodle.username` no és suficient per demostrar identitat acadèmica per a tots els documents, ni protegint la comparació SQL/PHP. **SUPERADA PARCIALMENT PER [UC-106/17](17-contracte-vinculacio-moodle-web-2026-10-17.md)**: el nou lector d'autoservei exigeix un registre de vinculació **verificat** entre matrícula original i compte Moodle estable. Aquest annex 12 es conserva com a diagnòstic històric del tipus de la BD i per les regressions del lector antic; no se n'extreu un mapatge universal.

L'esquema, els grants, les vinculacions de comptes reals i la migració no s'han executat. El camí de Secretaria continua autoritzat independentment. No s'atribueix una identitat a partir del DNI ni d'un suposat `Moodle.user_id=USUARI`.
