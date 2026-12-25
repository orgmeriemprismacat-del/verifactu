# CUR-010 — Correcció de paritat visual (25/12/2026)

**Abast:** ruta DEV /cursos/previ-inici-cursos/estat-cursos/. Regressió comunicada per Meriem mitjançant les captures de la vista actual i original. Aplicació de DEC-INTRA-ARQUITECTURA-COMUNA-2026-12-15-01 i DEC-CUR010-INTEGRACIO-2026-12-21-01, sense noves decisions econòmiques o d'activació.

- El fragment AJAX feia servir un p.title en una capçalera amb marge negatiu del CSS comú; el shell només estilitzava h1/h2. La capçalera passa a h2 i té alçada, contrast i marge explícits.
- Filtres Any/Mes en dues columnes i cerca centrada, taula de set columnes amb capçaleres visibles, ordre per CURS/TÍTOL/ESTAT i botó d'informació amb icona, accessible per teclat, en pestanya independent.
- Simulació local i desament a la mateixa targeta de resultats, sense habilitar cap mutació; es conserva el contracte del gestor privat, el preview autoritzat i el resultat d'operació.
- Es reutilitza el shell comú, el carregador mostrarMain i el lector únic CourseStatusReader. No s'alteren SQL, ACL, CSRF, readiness, flags, endpoints ni fonts de dades. Els recursos específics porten hash per invalidar la memòria cau.
- Comparació del codi original: cnsCursos i cnsNumPag tenen el mateix criteri que el lector actual; cnsNumInsc afegeix en main el guard d'elegibilitat REGAL, que cal conservar. Els recomptes de regals i entitats ja es retornen i es mostren quan són positius. La diferència de cursos ESPAIS/PROJ i dels recomptes entre les captures no queda acreditada com a defecte de SQL: comprovar mateixa còpia WEB, edició, registres i projecció, sense connectar DEV a PROD.
- Es conserva el color d'avís si PAGATS < 5; el recompte WEB no implica liquidació completa ni conciliació SIF.

## Verificació

PHP 8.5.13 WASM: lint de CourseStatusView, CourseStatusReader, IntranetDevHome, IntranetDevAccess i dues suites sense BD (test-course-status-ui-no-db.php i test-course-status-no-db.php), PASS. Node: node --check del JS, PASS. Render de fragments HTML sintètics amb PHP WASM. El Chromium local no s'ha pogut iniciar (binari absent), per tant no s'acredita comprovació visual/DOM en navegador.

## Acceptació DEV pendent

1. Amb sessió/ACL exactes, comprovar les dues dimensions d'escriptori/mòbil, visibilitat del títol, selectors, taula i botons.
2. Comparar mateixa edició sobre la mateixa font WEB: cursos inclosos, inscripcions, pagaments projectats, regals elegibles i entitats.
3. Ordenar per les tres capçaleres, obrir informació amb ACL pròpia, activar simulació i canviar d'edició: propostes descartades. Sense readiness no s'envia cap confirmació.
4. No activar flags, no desplegar en PRE/PROD, no modificar dades ni enviar correus. Estat: implementat en candidata, NO GO operatiu; QA real pendent.
