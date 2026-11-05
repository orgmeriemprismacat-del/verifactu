# WEB-DEV CURS: fallada MySQL despres de reservar IDPAG (05/11/2026)

**Estat:** diagnòstic preparat en branca; cap reparació de dades, merge, FTP, MySQL o prova HTTP executats.

## Evidencies comunicades

- Les quatre taules UC107/UC106 necessaries de web_dev existeixen i son InnoDB.
- TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT i USOC_PAYMENT_MODEL existeixen i admeten NULL. No prova que totes les altres columnes i restriccions siguin compatibles.
- L'intent CURS observat queda en ID_RESERVED, amb IDPAG reservat i cap fila inscripcions amb aquell IDPAG.
- El diari independent UC106 queda REVIEW_REQUIRED amb ERROR_KIND mysqli_sql_exception i cap ID_INSC.
- La resposta posterior UC107_ATTEMPT_REVIEW_REQUIRED es un bloqueig intencionat del rebut sense reconciliar, no un nou error SQL.
- El writer conte 27 placeholders i 27 tipus de bind per a 28 columnes de l'INSERT, ja que DATA_INSC es una expressio SQL; no hi ha desajust en el recompte.
- El codi original ja feia servir CURRENT_TIME; MySQL converteix TIME a DATETIME usant la data de la sessio. No s'ha demostrat que sigui la causa.

## Preflight i instrumentacio sense filtracions

El fitxer web/database/diagnostics/UC107_COURSE_INSERT_PREFLIGHT_READ_ONLY_20261105.sql consulta mode SQL,
columnes absents de l'INSERT, tipus/obligatorietat/AUTO_INCREMENT i existencia de triggers. No llegeix identitats.

El PHP modificat registra nomes UC107_SQL_FAILURE amb stage fix, errno numeric i sqlstate de cinc caracters
si l'excepcio original es mysqli_sql_exception. No registra consulta SQL, cos POST, DNI, email, requestToken,
REQUEST_HASH ni altres secrets. No canvia la resposta HTTP, els errors comercials ni cap regla fiscal.

## Recuperacio

1. No fer mes POST del formulari ni crear un requestToken nou mentre hi hagi un rebut pendent.
2. Preservar el rebut UC107, el journal UC106, el comptador i les evidencies. No fer DELETE/UPDATE manual.
3. Verificar totes les matricules de la mateixa clau academica (incloent altres IDPAG) i les notificacions ja intentades.
4. Identificar la sentència fallida amb errno/sqlstate/fase o logs interns preexistents, i corregir-la.
5. Reconciliar el resultat amb un procediment d'operador auditat. El reconciliador CLI existent denega
   commit-abort si detecta evidencia UC106 STARTED o REVIEW_REQUIRED: no eludir aquest control.
6. Només llavors fer una prova autoritzada DEV amb dades sintetiques i sense afectar PACK.

## Abast i validacio

- Runtime: web/public/ajax/enviarInscripcio.php, cap altra ruta de matricula.
- Prova preparada: node web/tests/uc107_course_sql_failure_diagnostics_no_db.cjs
- PHP lint pendent: php -l web/public/ajax/enviarInscripcio.php
- Pendents: execucio Node/PHP nativa, MySQL 8 real, HTTP, SMTP, E2E i desplegament.
- PR historica #1561 conserva el diagnostic anterior i continua sense merge; no fusionar dues versions del mateix handler.
