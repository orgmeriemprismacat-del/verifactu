# DEC-CUR010-DIALEGS-I-DIAGNOSTIC-2026-12-28-01

**Estat:** ACORDADA per Meriem el 28/12/2026 per als canvis visuals explícits (captures DEV); implementació candidata, proves locals parcials, desplegament i validació física NV.

## Decisió i abast

- Ressaltar les files amb un canvi seleccionat amb tint suau i l'estat anterior, sense el contorn discontinu.
- Conservar i millorar el resum inferior: taula amb títol del curs, estats amb colors i resultats llegibles.
- Impacte de l'anul·lació en diàleg modal accessible, amb els indicis WEB separats de les decisions acreditades, i confirmació real dels canvis i recuperació en diàleg natiu, no `window.confirm`. Mostrar impacte continua sent consulta opcional, no simulació ni autorització.
- Alternativa descartada: mantenir l'impacte al peu i alertes natives del navegador; no s'ajustaven a l'estil comú aprovat.
- Conservar els criteris econòmics, ACL, CSRF, HMAC, mateix servidor MySQL, fences, mode transitori i els flags que ja existien. No afegir flags, comptes ni credencials. Cap enviament natural a DEV.

## Incidència i reparació

Meriem informa HTTP 503 amb `PDOException` i `Error` i una referència de resultat incert; el log antic no conté fitxer, línia SQLSTATE o codi MySQL. No acredita la causa específica ni el resultat de l'operació original. La consulta 401 és un altre problema de sessió i no justifica treure autenticació.

Separar càrrega de dependències de l'anul·lació del canvi ordinari, ajornar la càrrega SMTP fins postcommit, comprovar la columna ja exigida per l'admissió abans de qualsevol efecte. Diagnòstic correlacionat amb etapes, codi MySQL, SQLSTATE i origen, sense missatge brut, SQL ni secrets. Quan es pot demostrar que el comandament encara no ha iniciat efectes, no presentar-lo com un resultat incert. Si hi ha resultat incert, conservar la referència, aturar el lot i no repetir. Els canvis no intentats es mostren separadament i poden ser simplement seleccionats i confirmats després de consulta autoritativa. Recuperació només de l'arrel original. No es modifica el bloqueig acadèmic ni s'eliminen triggers o guardes. Si falta esquema, verificar migracions WEB existents: no executar DDL automàticament.

## Evidència i límits

- Lint PHP WASM dels fitxers PHP nous/modificats i `node --check` del JS: PASS.
- Contractes locals UI, diagnòstic, bridge HMAC, executor, fill UC006/FAC044 i correu de test: PASS, sense DB ni transport real.
- Render del fragment amb dades de test local: generat. Chromium no disponible al runner (manca executable real); interacció visual en navegador NV.
- MySQL/HTTP DEV, operació CEMI original, PENDENT, SMTP i Moodle: NV. No desplegat; no afirmar correcció de la causa exacta de l'error real fins disposar de nou diagnòstic o prova física. No flags ni simulacions en el producte.
