# Nombre d'alumnes — recuperació transitòria

Ruta /dades/nombre-alumnes/. Codi original: codi-drive/intranet-actual/dades-nombre-alumnes.php, js, css i ajax/dades/comprovarNombreAlumnes.php; lògica i SQL originals a app/Intranet.php. El lector específic substitueix només el recorregut d'aquesta pantalla, sense reobrir mostrarMain.php ni modificar Intranet.php compartit. Mateix filtre de regal i criteri PERENNE/A_PAGAR/PAGAMENT/ENTITAT, pendents d'acceptació funcional. Els cursos especials mantenen comprovació WEB→Moodle, no s'infereix l'absència de matrícula WEB d'un alumne Moodle compartit. El catàleg és la font d'edicions per a ambdós filtres; els cursos Moodle absents o ambigus es mostren com a comprovacions incompletes. No s'activa cap writer, saldo, compensació, rectificació o AEAT.

## Acceptació abans del desplegament
- Verificar exactament una fila apartats.URL /dades/nombre-alumnes/ i els permisos vigents. No crear ACL o duplicats sense aprovació. Verificar que el grup Dades sigui el pare.
- WEB: connexió preparada web_dev existent. Moodle: fitxer privat parametres-connexio-moodle.php, comprovar destinació autoritzada i compte SELECT-only. Les consultes es fan dins transaccions read-only; no hi ha fallback.
- Executar php -l dels PHP modificats i php intranet/tests/student_count_read_test.php; node --check intranet/public/js/dades-nombre-alumnes.js.
- HTTP: ruta neta, sessió absent, permís revocat, paràmetres no vàlids, accés directe AJAX, un mes/tots, error BD i curs Moodle absent, diferències bidireccionals, usuari duplicat i conflicte de correus, curs sense alumnes WEB, aules obertes, AUDO/AUDOC/EIDOC. Revisar roleid=5, matrícules suspeses, catàleg CURS NOT LIKE '%0%' i coherència de projeccions SIF. Comparar resultats amb la intranet actual.
- Límits explícits: 1.000 edicions, 50.000 files per consulta i 10.000 discrepàncies; error 409, mai truncament silenciós. Si volum supera límits, preparar paginació.
- No s'ha executat MySQL/HTTP ni desplegat al hosting en aquesta migració de codi.

## Consolidació
La lògica única resideix a app/Intranet.php; el mètode original i els controladors DEV comparteixen els mateixos mètodes. StudentCountReader és només un adaptador de compatibilitat. Recuperades columnes CURS/MES/AULA i CURS d'aules obertes; una consulta sense comparacions no es presenta com a resultat correcte. El shell DEV substitueix mostrarMain.php, que roman restringit a UC-001. Validar visualment els selectors natius i el comportament amb teclat; confirmar el catàleg d'aules, roleid=5, suspensions, i permisos de connexió Moodle.

Selectors: recuperar la unió d'anys i mesos de curs i jornades de buscarAnysDisponibles()/buscarMesosDisponibles(), sense afegir comparació de jornades (no existia en aquest apartat). Conservat el marcatge visual de filtres actius amb selects natius. L'ordre és explícit i deduplicat.
