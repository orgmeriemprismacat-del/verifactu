# Consulta curs des de Consulta alumne — #2022

Estat 28/11/2026: lector privat candidat, sense ruta pública, sense activació ni proves executades. Branca independent de #1956 per no col·lidir amb #2023, #2024 i #2005 en desenvolupament paral·lel.

## Inventari original
- `original/intranet/curs-mostrar-curs.php`, JS i CSS homònims. Cerca simple per codi i avançada per any, mes, curs; llista ordenable i detall d'edició.
- `ajax/mostrarMain.php`, `cursos/consultaCurs.php`, `cursos/mostraTaulaEdicionsCursosOrderBy.php`, `cursos/mostrarInfoEdicioCurs.php`: lectura legacy GET. El detall invoca `Intranet::mostrarInformacioCurs_Cursos`.
- El detall té tres seccions: estat/publicació/inscripció web; dades de l'edició (nom, dates, hores, curs escolar, GTAF/FISS, resolució, qualificació, bloqueig, valoracions, observacions); dades de les aules (tutor, revisió, informe, observacions, estat i visibilitat Moodle). També obre consulta d'alumnes per aula, i informació web mitjançant `web/buscarUrlPagina.php`.
- Mutadors independents: `cursos/desarCanvisDadesEdicio.php`, `cursos/desarCanvisDadesAulaEdicio.php` (POST). No reutilitzar sense inventari de permisos, validacions, coherència de les dues representacions i efectes acadèmics.
- El codi original compara `cursos` històric (aula A de referència per a l'edició) amb `curs` i `aula`, però aparella aules per índex de fila i un dels condicionals de manca d'aula és contradictori. No conservar aquests errors.
- La pantalla original de Consulta curs prova Moodle nou i antic; la de Consulta alumne només activa el Moodle actual. No assumir que l'antic és accessible des de DEV. Inventariar i acordar el fallback.

## Implementació candidata
`intranet/app/IntranetCourseEditionReader.php`: connexió `ConnexioWeb` de lectura SELECT, amb frontera de BD per entorn; consultes preparades, sense dependència de mysqlnd. Identificació de l'edició per ANY/MES/CURS, verificació exacta dels identificadors per evitar col·lisions de collation i prefix. `readForEnrollment(ID,DNI)` deriva les claus de la matrícula, no rep un codi d'edició separat. Rebutja relacions ambigües i aules amb propietat no inequívoca. Compara camps explícits, separa null de buit, aparella aules pel codi, identifica projeccions absents i limita a 100 aules per font. No retorna DNI de l'alumne ni DNI del tutor; retorna observacions que poden ser sensibles i no s'han d'exposar sense autorització. El lector no toca pagament/SIF ni modifica les taules.

Les columnes s'han contrastat amb `web/database/bootstrap/web_dev_2026-10-10.sql` i les consultes originals. El format d'edició (any 4 dígits, mes 01–12, codi ASCII, màxim 14 caràcters concatenats, grup alfanumèric majúscul) és un límit conservador candidat basat en amplades i concatenació originals; cal contrastar excepcions històriques. El límit de 100 aules i la política d'ID_AULA únic són conservadors; no són una regla funcional validada. Les lectures MyISAM separades no garanteixen una instantània consistent. No usar aquest resultat com a permís per modificar res.

## Treball pendent
1. Confirmar política READ de `/curs/mostrar-curs/` a apartats i RBAC normalitzat, i definir una ruta de DEV i controlador privat amb sessió, origen, POST i CSRF. El lector no autoritza actors: el controlador ha de fer-ho abans d'invocar-lo. El punt d'entrada des de Consulta alumne ha de verificar també el permís de Consulta alumne, ID/DNI seleccionats, i derivar l'edició en servidor. No exposar dades personals en URL o logs.
2. Construir vista segura (escapament HTML de tots els valors, límit de volum, missatges de discrepàncies sense HTML injectat); completar tutor, estat d'inscripció, visibilitat web i Moodle, consulta d'alumnes amb la seva ACL. Tractar jornades i dades històriques sense projecció com a casos explícits.
3. Recuperar cerca pròpia i ordenació, i connectar el cinquè accés de Consulta alumne únicament quan el destí funcioni. No apuntar a PROD. Edició de cursos/aules independent i pendent d'inventari.
4. Revisar formats de codi i ID_AULA en dades històriques, collations, EXPLAIN, inconsistències concurrentes, proves PHP/MySQL/HTTP/ACL i revisió visual conjunta quan acabi el desenvolupament. No s'han executat ara.

No merge a main, no desplegament, no dades o flags modificats.
