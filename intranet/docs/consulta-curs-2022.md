# Consulta curs des de Consulta alumne — #2022

Estat 28/11/2026 (segon increment): lector, controlador privat, vista i ruta pública candidata preparats; activació denegada per defecte, cinquè accés encara deshabilitat i proves no executades. Branca independent de #1956 per no col·lidir amb #2023, #2024 i #2005 en desenvolupament paral·lel.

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

## Segon increment — 28/11/2026

**Implementat en branca, DRAFT / NO GO.** Reutilització del lector privat de #2073, sense copiar l'antic despatxador ni els seus mutadors. Decisions de referència: DEC-INTRA-DEV-CONSULTA-ALUMNE-DETALL-2026-11-20-01 i DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02; cap modificació de la regla fiscal o acadèmica ni aprovació implícita de l'activació.

- `IntranetCourseConsultationAccess.php`: valida DEV, gate explícit, sessió i READ de la ruta exacta amb el mecanisme existent (legacy o RBAC normalitzat). No assigna rols ni altera l'ACL. Per derivar l'edició des d'una matrícula exigeix addicionalment READ de Consulta alumne.
- `app/pages/curs-mostrar-curs.php`: GET només shell, POST JSON limitat i camps exactes; origen same-origin, capçalera AJAX i CSRF de l'àmbit corresponent (`curs_consulta` per al detall, `alumne_consulta` per a la derivació). Les dues formes admeses són `{"code":"..."}` i `{"id":"...","dni":"..."}`. Aquesta segona retorna només el codi derivat de la matrícula; no retorna DNI, ID ni dades de la persona. Sense GET de dades ni mutacions, sense query string; errors públics genèrics amb codis HTTP.
- `public/curs-mostrar-curs.php`, `.htaccess`, `IntranetPublicBoundary.php`: gateway fix, ruta neta exacta /curs/mostrar-curs/ i resolució privada, sense fallback a PROD ni dispatcher legacy.
- `IntranetRuntimeEnvironment.php`: permet llegir la clau privada candidata `INTRA_COURSE_CONSULTATION_DEV_ENABLED`; només valor exacte 1 permet arribar al control d'accés. **No s'ha configurat la clau, no s'ha concedit cap rol i no s'ha activat res.** La decisió d'activació continua pendent d'acceptació i QA. No afegir-la a configuracions operatives ara.
- `public/js/curs-mostrar-curs-dev.js` i CSS específic: consulta pel hash #/<codicurs> o codi exacte introduït; compara actual/històric, mostra absències, nuls i discrepàncies. Text amb textContent, cap HTML de BD, abort de peticions i generació de navegació per no pintar respostes obsoletes. La vista candidata és independent, encara no té paritat visual ni shell complet de l'original.
- Observacions de l'edició i aula només amb ACL READ de Consulta curs, sense identificadors interns de relació a la projecció pública. La política efectiva d'observacions i els rols reals s'han de validar amb Secretaria/Gestió abans d'activar.

### Pendents actualitzats (superen els del primer increment només on hi ha codi)

1. Verificar existència i política exacta d'apartats/RBAC a DEV; no donar d'alta ni ampliar permisos automàticament.
2. Completar cerca avançada (any, mes, curs), llistat i ordenació, tutor, estat d'inscripció/publicació WEB, visibilitat Moodle, jornades i accés als alumnes de l'aula amb READ propi. El valor ESTAT/PUBLIC actual es mostra com a valor registrat, no com a confirmació d'una pàgina WEB operativa. La vista no acredita paritat visual.
3. Cinquè accés: no modificar el JS compartit ni habilitar l'enllaç fins a conciliar #1956 i els fronts #2023/#2024/#2005 i tenir destí acceptat. La resolució POST ja prepara el contracte del consumidor; l'enllaç final serà same-origin i només inclourà el codi d'edició, mai DNI. El destí torna a validar READ.
4. Conciliar abans d'integrar els tres punts compartits (.htaccess, IntranetPublicBoundary i IntranetRuntimeEnvironment), els blobs dels quals difereixen entre la base #1956 i main actual; aplicar únicament les addicions de #2022 i preservar la resta. No s'ha fusionat cap branca.
5. Validació final conjunta: sintaxi PHP/JS, casos històrics de codis/col·lacions/ID_AULA, EXPLAIN i MyISAM, proves de sessió/ACL normalitzat i legacy, flags OFF, origen/CSRF, XSS, mètode i volum, curses, navegació, verificació DEV/PRE segons abast aprovat i paritat visual. No executar ara per instrucció expressa.
6. Edició de cursos i aules és un front separat de la consulta READ; no s'ha eliminat ni aprovat definitivament la retirada de cap operació original.

No deploy, FTP, DDL, canvi de configuració, execució de proves ni llançament manual d'Actions.

## Tercer increment — 11/12/2026

**IMPLEMENTAT EN BRANCA / DRAFT / NO GO.** Reutilització del lector, pàgina i JS de #2073. No s'han modificat els fitxers compartits de #1956, #2023, #2024, #2005 ni #2112 (#2007).

- Cerca simple literal per fragment de codi d'edició i avançada per any, mes, codi de curs; intersecció de filtres actius. El codi complet del deep-link continua anant directament al detall exacte. Contracte POST JSON additiu `{"filters":{"code":"...","year":"...","month":"...","course":"..."}}`: només camps coneguts, mínim un, valors validats, READ/CSRF/origen de Consulta curs, sense wildcard de client.
- Dues consultes SELECT preparades sobre `curs` i `cursos` sense N+1, límits 2.000 files actuals, 20.000 històriques, 2.000 edicions deduplicades, 100 aules per edició. En superar el límit, 413 i demanar acotar; no mostrar resultats truncats com a complets. Validació del codi derivat de les claus i de l'aula; duplicats o incoherència 409.
- Un resultat obre el detall; diversos mostren taula ordenable per codi, any, mes i curs en ambdues direccions. Font actual/històrica, absència d'aula A, títol i estat registrat explícits. La selecció torna a consultar el detall pel codi exacte. Mateix control de generació/abort entre cerca, selecció i hash. Render textContent, cap HTML de BD. CSS específic, controls de teclat i taula desplaçable.
- Tutors: dues lectures de lots per edició, amb correspondència pel codi d'aula verificat. Històric `cursos.DNI_TUTOR → personal`; actual `aula.ID_CUHO → rel_cuho (ACTIU=1) → honoraris (PERFIL=tutor) → personal`, d'acord amb les consultes originals. Només nom/cognoms i estat de resolució a la projecció pública; ni DNI, correu, honoraris ni ID_CUHO. Admet diversos tutors actuals; no substitueix automàticament l'assignació històrica ni descarta les aules sense tutor. Duplicats o relacions incoherents es rebutgen. No s'infereix que el tutor estigui actiu laboralment a partir d'una assignació registrada.

### Diferències candidates i riscos pendents d'acceptació

- Cerca antiga `buscaIdsCursosAntic` era LIKE sobre identificador d'aula, agrupava per edició i només començava a `cursos`. La candidata cerca el fragment literal del codi **d'edició**, amb comparació binària (distingeix majúscules/minúscules), no el sufix d'aula, i incorpora les edicions només actuals. No recupera wildcard ni GROUP BY amb fila arbitrària. Cal contrastar els formats històrics i les expectatives sobre cerques parcials/sufix i collation; no és paritat exacta aprovada.
- Límits de volum i cost SELECT/EXPLAIN en dades reals pendents; MyISAM no dona snapshot multitaula. Els noms es comparen visualment per font; no s'afirma identitat equivalent a partir del nom.
- Es manté pendent la interpretació funcional d'ESTAT/PUBLIC (incloses jornades i UdG), estat d'inscripcions, URL WEB del mateix entorn, visibilitat Moodle, consulta dels alumnes d'aula amb READ propi, shell/paritat visual, cinquè accés i conciliació de fitxers compartits amb main.
- Proves PHP/JS/MySQL/HTTP i DEV/PRE ajornades expressament fins al final. Incloure casos 0/1/N, filtres combinats i mal formats, límits, només actual/legacy/sense A, ordenació, col·lisions de codi, tutors absents/múltiples/duplicats, navegació asíncrona i privacitat. No s'ha executat cap prova ni s'han llançat Actions manualment.
- Gate de la ruta continua OFF per defecte; no s'ha concedit cap rol, canviat cap configuració, executat DDL, fusionat ni desplegat.
