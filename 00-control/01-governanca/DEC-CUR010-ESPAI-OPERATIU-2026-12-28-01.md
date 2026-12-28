# DEC-CUR010-ESPAI-OPERATIU-2026-12-28-01

**Abast:** completar la pantalla Estat dels cursos a partir del main vigent, conservant els acords de disseny i funcionament de Meriem. Mode transitori, cap flag activat, cap simulació operativa.

## Interfície i contracte

- Mantenir l'estructura i la paleta comuna, cercador per edició, recompte de resultats, set columnes originals, ordenació, fitxa del curs, estats amb colors i tint suau de la fila seleccionada. No canviar el còmput WEB de pagats, regals o entitats.
- Conservar el resum inferior amb l'estat anterior i nou, i els diàlegs natius d'impacte i de confirmació. Consulta d'impacte real de només lectura, també disponible quan el desament d'anul·lació no està qualificat, només amb permís d'edició i CSRF. No crea una proposta, reserva, ni arrel d'anul·lació.
- Distingir els requisits generals de desament de la qualificació PHP específica d'anul·lacions; el backend conserva els checks independents de permisos, mateixa instància MySQL, leases i evidència real. Una resposta negativa o una versió PAY anterior no qualifica una anul·lació, ni bloqueja per si sola ACTIU/PENDENT. Una reactivació continua sotmesa a l'admissió i l'estat real de les arrels.
- Si l'operació és incerta o només hi ha ACK de test, conservar referència i identitat del curs/edició al `sessionStorage` de la pestanya, amb namespace derivat de la sessió mascarejada. No persistir credencials, CSRF, imports, missatges ni dades d'alumnes; no autoritza operacions ni repetició automàtica. Si el navegador no permet l'emmagatzematge, la referència es conserva en memòria durant la sessió de la pàgina. Recuperació només de l'arrel original. Una operació ordinària incerta requereix revisió de l'evidència; no es torna a emetre.
- No presentar una resposta de test com ACK natural, ni una consulta d'impacte com una execució. No fer devolucions automàtiques o canvis de política.
- El lector inicial no necessita el monòlit Intranet ni els components UC001; els errors de dependències de mutació mantenen la consulta autoritzada. La previsualització reutilitza el bundle WEB centralitzat dins una transacció READ ONLY, sense habilitar cap requisit d'escriptura. Incidència inicial correlacionada per referència pública sense SQL/credencials.

## Proves i límits

- Lint PHP WASM, Node syntax i contractes locals de lector, UI, resposta/recuperació JavaScript, bridge de previsualització, ACL/transport HMAC i integració pública de DEV; fixtures estrictament de test, no simulacions al producte.
- Comparació del fragment i CSS amb els acords visuals anteriors; Chromium no disponible en aquesta màquina. No s'ha verificat la pantalla viva ni s'ha executat cap HTTP DEV, DB real, SMTP, Moodle o canvi acadèmic.
- La qualificació física de la [retirada SQL](DEC-CUR010-PHP-RETIRADA-SQL-2026-12-28-01.md) continua exigida. Cal acreditar els escriptors reals WEB, PAY, INTRA, portals i crons amb els artefactes i hash de la versió desplegada; no fabricar prova, no retirar objectes SQL encara, no activar flags, no desplegar. L'advisory HMAC nou i el backend requereixen el mateix release qualificat.
- Desplegament coordinat: els fitxers modificats d'INTRANET i PAY han d'arribar al seu entorn DEV amb els fitxers privats i assets de la mateixa versió. No portar els tests ni el registre documental al document root.
