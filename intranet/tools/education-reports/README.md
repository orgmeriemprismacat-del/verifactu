# CUR-026 — Fer informes Educació (14/12/2026)

DEC-INTRA-CUR026-2026-12-14-01: recuperació a main expressament demanada per Meriem. #1575. No autoritza desplegament, migració física, nova regla de negoci ni mode fiscal definitiu.

- Origen: `codi-drive/intranet-actual/cursos-ultimes-tasques-fer-informes-educacio.php`, JS/CSS homònims i els endpoints `ajax/inici/actualitzaDataValoracio.php` i `heGeneratFitxerValroacionsEnse.php`. Destí: gateway fix, pàgina privada, servei CUR-026, vista escapada, CSS/JS locals i dos comandos POST del mateix controlador. No reobrir mostrarMain ni els mutadors legacy d'Intranet.php.
- Lectura amb ConnexioWeb de només lectura; font històrica cursos, any mínim 2021, més de 20 dies, data de valoració nul·la, agrupació exacta any/mes/curs/GTAF, 30 grups per pàgina. Es mostren aules, tutors, dates, resolució i tràmit. «Anul·lar GTAF» és només avís de tutor absent/0.
- El fitxer privat valoracions-ensenyament-ANY-MES.txt conserva format ID|ID|, comprova els membres del grup, bloqueig compartit/exclusiu, no afegeix duplicats i no exposa paths. «L’he generat» registra la tasca, no produeix ni envia l'informe. Importar els TXT històrics només al servidor privat, mai Git.
- Confirmació per grup exacte, sense LIKE ni suprimir caràcters. Revalida totes les aules i bloqueja divergències, actualitza les aules GTAF seleccionades i projecta la data de curs quan no queda cap GTAF pendent. Aquesta projecció conservadora requereix contrast físic abans d'activar; no s'aprova implícitament una regla nova ni es fa backfill.
- Política exacta apartats.URL=/cursos/ultimes-tasques/fer-informes-educacio/, READ i WRITE, no duplicar ACL ni assignar rols. Sessió revalidada, CSRF, same-origin DEV, POST JSON, missatges acotats, log operatiu. Confirmació múltiple espera tots els resultats.
- Cap ús SIF/AEAT, facturació, Moodle o correu.

## Preflight i activació
1. Verificar una sola fila d'apartats a intra_dev i permisos originals, inclosa navegació i targeta d'inici.
2. Executar preflight-web-readonly.sql a web_dev. El DDL històric declara MyISAM. **No convertir automàticament**: confirmació només amb cursos/curs/aula InnoDB i correspondència real de GTAF. 503/409 en cas contrari.
3. Inventariar i importar TXT a intranet/private/fitxers/ amb backup, permisos i exclusió HTTP. Comprovar fitxers existents, buits, absents i mal formats. Sense fitxers històrics a Git.
4. Afegir claus de config/education-reports.runtime.example.ini al runtime-secrets.ini privat. Compte WEB dedicat de mínim privilegi: SELECT sobre cursos/curs/aula i UPDATE únicament sobre data_valoracio, DATA_VALORACIO, DATA_VALORACIO_AULA respectivament. Verificar grants i entorn. Escriptura opt-in 0 per defecte.
5. Validar llistat, multi-aula/multi-GTAF, cursos sense tutor, anul·lats, dates històriques, paginació, ACL, idempotència, concurrència, errors parcials i comparació amb original. Executar lint i php intranet/tests/test-education-reports.php i proves MySQL/HTTP/navegador.
6. No GO per DEV/PRE/PROD. Codi candidat/integració no equival a proves executades. No modificar FISS ni altres fronts.
