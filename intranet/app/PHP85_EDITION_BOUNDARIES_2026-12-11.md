# INTRANET · PHP 8.5 lot 11 — edicions i URL de cursos

PR #2168; DEC-INTRA-PHP85-2026-12-11-01; CUR-005 / CUR-006. Adaptació de tres mètodes a cadascuna de les dues classes, sense promocionar les pàgines originals.

- __mostrarDadesEstatInscrEdicioCurs_resultatCerca i __mostrarDadesEdicioCurs_resultatCerca: comprovar execute, bind_result i fetch de les consultes antigues/nou. False és error i manté 4303/4304; null no acredita una fila (també pot indicar truncament de dades). Mostrar alerta sense controls d'edició ni inferir estats si manca qualsevol costat. És una protecció de vista candidata, no canvi de permisos, regles de negoci ni dades.
- Consultes URL: comprovar bind_param, execute, store_result, bind_result i fetch quan hi ha files. Mantenir codis 4305/4312. No mostrar enllaç si URL nul·la o buida en la consulta de l'edició.
- buscarUrlPaginaWeb: inicialitzar a null (mateix retorn efectiu antic sense fila, però sense warning), tancar connexió després de llegir, preservar valor real. Cerca indexada de consumidors sense resultats; no inferir que no n'hi ha. Validar AJAX i JS quan es recuperi la funcionalitat.
- Estat: no construir DateTime amb null, buit, data zero o entrada que llença Exception. Retornar alerta en comptes de calcular amb la data actual. No canviar criteri de curs complet amb dates vàlides; no és validació exhaustiva de calendari.
- Test CLI test-php85-edition-boundaries.php preparat: extreu els mètodes exactes del checkout, TOKEN_PARSE de les classes, E_ALL i BD simulada; cobreix resultats absents, errors i data invàlida. No executat encara contra el checkout complet. No acredita JS, MySQL, PHP 8.5 natiu o hosting.
- Pendent: emparellament d'aules per identitat (no canviar semàntica amb JOINs de cardinalitat no confirmada), bind_param de consultes d'edició i recompte d'aules, dates dels formularis, tutors i comunicats. Cap SQL, ACL, WEB/PAY/SIF o Moodle modificat. NO-GO merge/desplegament; no Actions.
