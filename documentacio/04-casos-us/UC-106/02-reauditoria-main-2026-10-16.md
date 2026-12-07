# UC-106 · Reauditoria independent de main, 16/10/2026

**Tall revisat:** `b33d94f703ebfa86b2d2e3a61f114433cc859b9c`.
**UC PARCIAL; desenvolupament global i verificació operativa pendents.**
Aquesta revisió parteix de les fonts actuals, no pressuposa les auditories anteriors com a prova.

## Regla vigent i abast

DEC-UC106-2026-10-16-01 és **integrada al registre de main**: matrícula impagada persistent, pagament posterior sobre la mateixa `inscripcions.ID/IDPAG`, sense caducitat acadèmica automàtica ni garantia d'aforament. UC-115 PAUSADA i fora dels requisits d'aquest lot. El TTL bancari és independent.
Llegits AGENTS, README arrel/documentació/WEB/SIF, registre de decisions, protocol, DEC-FRAC, fitxa i UML històrics, dossiers UC-106 i proves finals UC-107.
La regla preexistent de duplicat és DNI+CURS+ANY+MES amb estat 0/1; no cal una nova decisió de negoci per connectar-ne el mutex.

## Integració real i branques

| PR | Estat consultat | HEAD revisat |
| --- | --- | --- |
| #933 | MERGED; guards WEB, decisió i dossier | `f284985181c2cd5d00cba7f4e06d1d33cc436f3f` |
| #900 | MERGED; classificació WEB USOC i components | `d8762642ca9a90bca0c7585c498009262a25bc6e` |
| #937 | MERGED; precheck/mutex, encara sense wiring dels POST | `11dec577db1a6aa3b6d9969834cba87d8b57a407` |
| #938 | MERGED; lector compartit amb IDPAG/TALLER/DecimalAmount/USOC | `099305954ab35dc9e659a0cb73fe16c02863f9d7` |
| #935 | CLOSED, **sense merge**; no equival a recuperació CURS resolta | `82036a6b8b5e28739183ebf06cc21945c2462d30` |
| #960 | CLOSED, **sense merge**; no assumir la seva validació integrada | `6cd21028fd1b7fd035997df1a6920db8c3d6a7f2` |
| #874 | OPEN; client PAY→SIF UC-014 | `574c6c11839bfd9e91da0140596a3ab7dbf7833e` |
| #983 | OPEN; rectificació documental UC-107, no wiring | `ff615a679c861adfe6b31faed6fca614b32dede1` |
| #987 | OPEN; secretaria USOC, sense modificar els POST d'alta revisats | `b37654e74e39c82241c2c7223191110744a70ab9` |

**SUPERADA PER aquest tall** la descripció dels annexos UC-106 que encara diu que DEC-UC106 o #933/#900/#937/#938 són només en branca. Els PASS antics es conserven lligats als seus SHA; no es reutilitzen com a prova d'aquest tall.

## Recorregut revisat, efectes i recuperació

1. **WEB / formulari CURS**: `mostrarInscripcions.min.js::enviarInscripcio` consulta el precheck i després POST a `ajax/enviarInscripcio.php`. El precheck separat no serialitza els POST; els dos writers normal/afiliat **no invoquen Uc107EnrollmentMutex**. Un timeout després d'alta exigeix reconciliar la matrícula abans de repetir.
2. **IDPAG**: `ConnexioBBDD_PreparedStatment::reserveIdPag` usa connexió pròpia, comptador persistent i lock curt; el número queda consumit abans d'SMTP/INSERT. No reserva plaça; no reutilitzar números fallits.
3. **Alta ordinària**: preu autoritatiu segons configuració; SMTP intern de recuperació abans d'INSERT. `inscripcions` es crea abans del pagament; amb promoció, claim i snapshot s'inclouen en transacció WEB. El token de confirmació s'imprimeix abans d'altres efectes (`recent_titulat`, mailing i correu a l'alumne): una fallada posterior pot deixar l'alta existent amb resposta/notificació incompleta. No s'ha acreditat saga global ni recuperació automàtica.
4. **USOC**: alta diferenciada persisteix `ENTITY_FINANCING`, `ENTITAT=USOC`, tarifa i repartiment congelats, amb commit; l'afiliació ordinària és `AFFILIATE_DISCOUNT`. No inferir de TIPUS_DESC=4 el pagador. És dependència UC-019, no una nova implementació en aquest lot.
5. **Pagament posterior**: selector AJAX decodifica l'enllaç i llegeix IDPAG únic; la vista CURS i el gate del POST rebutgen una altra matrícula amb el mateix IDPAG encara que sigui inactiva. Estats 0/1/M a CURS; TALLER 0/1 només al selector i ruta pròpia, mai als tres lectors CURS. Cap d'aquestes lectures crea matrícula ni cobrament.
6. **PAY**: rutes `/confirmarFacturacioAuto/` i `/efectPagAuto/`, confirmació fiscal, gate de matrícula/import, client intern i `/api/redsys/course-intent.php`. SIF rellegeix WEB amb `LegacyCourseSnapshotRepository`, congela el context i stageja l'operació comercial/intenció; import i identitat del navegador no basten.
7. **Caducitat bancària**: els creadors genèric/CURS controlen vigència d'intenció; el lector `RedsysCoursePaymentStatusService`, sense notificació i amb STATUS=PENDING, **encara retorna PENDING sense comprovar EXPIRES_AT**. Reconciliar amb UC-112/UC-014; caducar la intenció no elimina la matrícula ni autoritza un nou càrrec a cegues.
8. **Cobrament posterior**: callback signat → notificació/journal/cua → worker → handler CURS → cobrament/assignacions/cobertura fiscal i traça/outbox. PDF/QR/AEAT són posteriors quan correspon emetre. Llegits els serveis per delimitar aquesta frontera; **no s'ha executat settlement, generat PDF, enviat SMTP o confirmat AEAT**. Confirmació del navegador no prova cobrament.

## Consolidació i procedència

Els SHA complets de les fonts llegides consten a [l'evidència](../../05-proves-i-evidencies/UC-106/2026-10-16-reauditoria-main.json); tots són de la baseline indicada.

| Peça necessària | Classificació després de contrast | Acció |
| --- | --- | --- |
| POST normal `ajax/enviarInscripcio.php` | ADAPTAT vs codi-drive `8bbb14c7` i original `2c730d91` | Preservar preu, IDPAG, SMTP DEV, snapshot i USOC. **Corregit només el text novell que prometia plaça reservada** |
| POST afiliat `ajax/enviarInscripcioAfiliat.php` | ADAPTAT vs codi-drive `73ea0d64` | Preservar tarifa i model persistents; no trasplantar el llegat |
| Selector `ajax/mostrar_pagina_pagament_automatic.php` | ADAPTAT vs codi-drive `e2fec9ac` | Ja consolidat: unicitat transversal i distinció CURS/TALLER |
| Vista `PagamentCursAutomatic.php` | ADAPTAT vs codi-drive `28a14e4c` i original `8d319194` | Preservar mysqli num_rows propietat, bindings exactes, imports i confirmació |
| `inc/JasomNovicePaymentGate.php` | ADAPTAT vs codi-drive `d7daf9db` | Ja consolidat: mateixa identitat, exclusions i política monetària |
| Precheck `ajax/inscripcioDuplicada.php` | ADAPTAT vs codi-drive `b023109f` / original `1fc459fb` | Precheck privat integrat; no substituir per GET original |
| Connexió, correu i components SIF | JA CONSOLIDATS per a les responsabilitats descrites | Revalidats a main; no són una reserva d'aforament |
| Mutex i adaptador mysqli UC-107 | JA CONSOLIDATS com a components; connexió als writers PENDENT | Dependència UC-107, no es duplica en aquest lot |
| Mètodes antics de numeració i vies fiscals llegades | SUBSTITUÏTS pels serveis canònics en aquest circuit | No restaurats ni promocionats |
| Qualsevol executor de baixes de hosting/cron fora del repo | PENDENT DE DETERMINAR | Inventari operatiu posterior, no deduir-ne absència |
| Nova regressió `uc106_payment_readers_sqlite_test.py` | NOU codi de prova, sense equivalent d'origen | Executa els quatre SELECT literals reals, sense reescriure'n el predicat |

La promoció pendent és de wiring/recuperació, **no** una necessitat de copiar de nou aquestes pantalles. Original/codi-drive no modificats. No es promociona en bloc la fitxa/UML històrica.
S'han inspeccionat els fitxers de PR #874/#983/#987/#957/#963/#967/#974/#972/#958/#950/#885: el writer normal del text corregit no figura en aquests deltes. El JS d'inscripció sí és compartit per #957/#963: es deixa el defecte de reintent a aquests fronts/UC-107, sense tercera modificació competidora.

## Proves executades i límits

| Comprovació d'aquest tall | Resultat |
| --- | --- |
| `python3 web/tests/uc106_payment_readers_sqlite_test.py` | **PASS**: 52 escenaris (13×4), dues lectures cadascun, connexió query_only, identitat preservada i cap canvi de files |
| `node web/tests/uc106_course_idpag_uniqueness_test.cjs` | **PASS**, contracte estructural |
| `node web/tests/uc106_academic_expiry_inventory_readonly_test.cjs` | **PASS**, contracte dels 5 SELECT de metadades |
| `node sif/tests/uc019-uc106-reader-contract.cjs` | **PASS**, contracte compartit del lector |
| `node web/tests/uc014_billing_checkout_wiring_test.cjs` | **PASS**, wiring estructural i manifest |
| Sintaxi/lint PHP, runners PHP i MySQL | **NO EXECUTAT**: PHP no disponible localment; SQLite no prova PHP/MySQL |
| HTTP real, dues sessions, SMTP, Redsys, PDF/QR, AEAT, hosting/crons i E2E | **NO EXECUTAT / FINAL DEL DESENVOLUPAMENT** segons ajornament vigent |
| CI de la candidata | No acreditat per aquests PASS locals; consultar checks del SHA publicat |

La regressió SQLite cobreix matrícula antiga impagada, 0/1/M, baixa, absència, IDPAG diferent, germans actius/inactius/TALLER, altra IDPAG independent i TALLER 0/1/M. No acredita col·lacions MySQL, concurrència, permisos, integració de PHP ni que el conjunt del checkout sigui executable. No cal un test nou que només reprodueixi la literalitat del canvi de text.

## Pendents separats i condicions de sortida

- **Codi UC-107:** connectar mutex a tots els writers afectats, abans de reservar IDPAG/SMTP i fins a persistència confirmada; preservar transaccions promoció i USOC. Components integrats no equivalen a wiring executat.
- **Codi UC-014/112:** estat d'intenció caducada coherent i recuperació/reconciliació sense nova matrícula ni doble cobrament. Prova requerida: intent CURS PENDING sense callback amb EXPIRES_AT passat no pot presentar-se com a pendent vigent; callback tardà es conserva i tracta segons política, mai baixa acadèmica.
- **Codi / recuperació WEB:** resultat incert després d'INSERT/correus, consulta privada de l'alta original i absència de reintents cecs. JS compartit #957/#963, client PAY #874, secretaria #987: dependències obertes, no integrades.
- **Decisions:** no falta decidir la no-caducitat, la clau de duplicat ni implementar UC-115. Les validacions fiscals pròpies d'USOC/descomptes continuen als dossiers respectius.
- **Configuració/dades finals:** inventari real de crons/triggers, índexs i motors físics, IDPAG compartits legítims, entorns WEB/PAY, credencials separades i correus de prova redirigits. Diagnòstics SELECT-only preparats no s'han executat aquí.
- **Proves finals:** seguir [matriu UC-107](../../05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md), en especial FIN-01/03/08/09/10/11/14/17, i l'[inventari UC-106](01-no-caducitat-inventari-operatiu-2026-10-16.md). Matrícula antiga → abandonament/caducitat → pagament sobre mateixa ID/IDPAG → únic efecte real confirmat. Respectar ajornament.

**Lliurament:** correcció executable de text, regressió SQL efectiva i documentació/evidència revalidades en la mateixa PR. **UC-106 no acabada**: aquest lot no implementa els pendents de concurrència/recuperació compartits. Sense merge, desplegament, FTP, migracions, connexió operativa a BD o flags.

