# CUR-010 · Recuperació de la interfície d'Estat dels cursos (15/12/2026)

Encàrrec: recuperar la pàgina, JS, CSS, ruta pública, plantilla compartida, permisos i integració. Fonts original/intranet i codi-drive/intranet-actual. Rectificació d'abast expressa de Meriem: mantenir Intranet.php i mostrarMain.php com a arquitectura original adaptada; no reactivar operacions insegures.

## Repartiment i integració
- #2189: gateway, shell autenticat, ruta i ACL READ exacta, mostrarMain.php amb branca CUR-010 explícita (no dispatcher arbitrari), Intranet::mostrarEstatCursosDev que delega en el mètode original __mostrarPage_Cursos_PreviInici_MostrarEstatCursos, vista de selectors i JS.
- #2191: lector únic CourseStatusReader (inclosa guarda REGAL de main), consulta, opcions, mètode mostrarCursos_PreviIniciCursos adaptat, buscarCursos.php i tests de lectura. Retirat el lector provisional duplicat de #2189. Integrar #2191 i conciliar els dos canvis adjacents a Intranet.php i la fila CUR-010 abans de QA o merge de #2189. No cal modificar la branca de #2191 aquí.
- JS carrega la vista amb GET mostrarMain.php?url=... i els resultats amb GET cursos/buscarCursos.php, conserva selectors i ordre, aborta peticions obsoletes, no mostra èxit fictici. Sense URL PROD, sense GET de mutació, sense correus. La pàgina requereix JS, com l'original.
- #2195 gestor de transicions i #2188 anul·lació massiva: dependències separades, botó de desar deshabilitat i detall de curs pendent. No alterar PAGAMENT, factures, Moodle, PAY, rectificatives, saldos ni AEAT.
- Si #2191 no està integrada, mostrarMain retorna 503 per CUR-010. UC-001 conserva tots els gates i la resta de rutes no s'amplien. Sense canvis de rols ni DDL.

DOCUMENTAT / IMPLEMENTAT candidat. Proves UI no-db preparades (test-course-status-ui-no-db.php), no executades. PHP 8.5 lint/runtime, MySQL, ACL, navegador, Apache i FTP pendents. NO-GO per desplegament i mutacions. Governança: DEC-INTRA-INVENTARI-2026-11-27-01, DEC-INTRANET-CODI-COMPLET-2026-10-14-01, #2177.