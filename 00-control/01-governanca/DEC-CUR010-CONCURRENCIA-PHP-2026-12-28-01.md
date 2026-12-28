# DEC-CUR010-CONCURRENCIA-PHP-2026-12-28-01 · Concurrència centralitzada PHP

**ACORDADA expressament per Meriem el 28/12/2026:** adaptar CUR-010 als serveis PHP per garantir concurrència sense triggers, mantenint mode transitori, cap flag activat i cap simulació. Es conserva la taula auxiliar de DEC-CUR010-ADMISSIO-TAULA-AUXILIAR-2026-12-28-01, la connexió comuna, les titularitats econòmiques i l'API HMAC. Cap canvi fiscal.

**IMPLEMENTACIÓ PARCIAL (no GO sense triggers encara):**
- INTRA: lector compartit del marcador auxiliar, bloqueig del pare curs abans del marcador en la mateixa transacció; CourseOutcomeWriter deixa de requerir la columna antiga i utilitza la barrera.
- PAY: el lease d'edició existent comprova el marcador WEB DEV sota el mateix GET_LOCK abans de l'arrel SIF, inclòs marcador orfe; no s'interpreten permisos/esquema incorrectes com a absència. Mateixa connexió configurada; no nous secrets.
- WEB/PAY checkout: UC107 connecta les altes natives al mateix nom de lock d'edició, relectura de l'estat i marcador, ownership i refcount per edició del lot, alliberament posterior al commit natiu; mirall de checkout i manifest coherents. S'apliquen els gates ja existents, no s'activen.
- Els escriptors que no passen pel protocol (p. ex. escriptures legacy de curs i inscripcions, mutacions de la identitat i accessos SQL/cron externs) no queden serialitzats per un GET_LOCK cooperatiu. Amb un compte MySQL compartit, PHP no és una frontera de privilegis SQL. Per això es manté el readiness físic existent en el coordinador i el port HMAC: no s'elimina ni s'afebleix l'exclusió actual per aprovar una anul·lació incerta. No autoritza DDL ni obliga a instal·lar triggers ara. Cal inventari tancat, adaptar tots els escriptors (incloent mutacions especialistes fora de l'alta inicial) i verificar dues sessions MySQL, recuperació i replays; aleshores es podrà retirar la dependència.
- Alternatives descartades: desactivar el gate, admetre un marcador orfe, simular una anul·lació, duplicar credencials o fer DDL a hosting.

**PROVES:** lint PHP WASM i contractes locals de marcador, compatibilitat, fence i ingress PAY; UC107 mutex offline 57 assertions. Prova mysqli nova present però no executada (extensió nativa disponible en WASM; falta MySQL), acceptació de concurrència física, HTTP i DEV NV. Cap operació de negoci real.
