# Consulta alumne: revisió de codi original i V12 (25/12/2026)

Base revisada: `03c7bf74e5c0e73fce344a8dd0ab04582ef6a658`. Contrast amb les rutes i JS originals (immutables), els cinc HTML lliurats per Meriem, la [revisió 19/12](2026-12-19-consulta-alumne-auditoria-transitoria.md), el [contrast dels cinc HTML](2026-12-25-consulta-alumne-cinc-html.md), l'inventari AL i les decisions posteriors de titularitat, multifactura, romanents i identitat vinculada. Els HTML són la referència de presentació, no una font d'imports ni de dades.

| Àrea | Codi revisat / resultat |
|---|---|
| Cerca, filtres bàsics i avançats, agrupacions, accions contextuals | AL-001: lector WEB independent, consulta parcial explícita, grups i comptadors, sis accessos de matrícula, shell comú i ACL. No es declara resolució del 503 real sense prova HTTP. |
| Consulta informació | AL-002–006: quatre pestanyes, curs i aula exactes, quatre accessos Moodle del campus actiu, seguiment i edició delimitada, observacions auditades. Correccions vinculades Moodle/PAY/SIF i propietari remot/MyISAM incorporats en iteracions anteriors. No s'infereix província del CP/població ni tipus/país emissor no acreditat. |
| Pagament i Gestió de diners | AL-008/009/025: imports WEB separats de pendent atribuït, historial SIF, expedients i reserves; traspàs parcial/multifactura i romanent amb propietari FAC044, segell i ACK. **Corregit** recorregut entrant a la V12: revisió d'una reserva d'una altra inscripció cap a la matrícula consultada. |
| Canvi de curs, baixa, pagador i fraccionat | AL-010–012/019–024: es preserven els coordinadors, rutes i gates existents. Les maquetes V9/V4/V2 no substitueixen el càlcul/autorització real. Els casos especialitzats no es donen per validats per aquesta auditoria. |
| Factures, descomptes i certificats | AL-007/013–018/026: accés contextual, permisos, documents i historial; el GET original eliminarArxiu.php era la neteja d'un PDF temporal i no es recupera com a nova acció destructiva. Conservació i consulta de registres immutables. |

## Delta implementat

- L'opció «Utilitzar diners d’una altra inscripció» surt només a Gestió de diners i només si el resum autoritzat projecta una reserva individual pendent de decidir amb versió de traspàs i permís. Mostra origen/expedient; no presenta una bossa de diners.
- Reutilitza `withdrawal_transfer_options`, `withdrawal_transfer_preview` i `withdrawal_transfer_confirm`; la font és el cas origen i la destinació és fixa (matrícula consultada). Sense coincidència exacta a les destinacions del servidor no hi ha proposta. Import per lot, romanent, titularitat, aprovació independent, digest, validació del cas, CSRF/ACL, tiquet i segell/projecció es conserven. No es crea cap escriptor ni autorització nova. La navegació obsoleta no pot aplicar la resposta a un altre alumne o matrícula.
- La selecció WEB del resum FAC044 exigeix DNI binari a més de la igualtat indexable, coherent amb el DNI exacte del cas i de l'escriptor; no pressuposa identitat equivalent per col·lació.
- Es conserven les decisions de no restaurar el traspàs lliure ni edicions directes de l'original que evitarien els propietaris econòmics. No es copien les dades fictícies dels HTML ni s'introdueix una regla de negoci nova.

## Proves i límits

`node --check` del JS PASS, 12 suites `consulta-alumne-*.test.cjs` PASS (contractes i fixtures locals), PHP WASM `TOKEN_PARSE` del lector PASS. El nou test comprova origen individual, exclusió de la pròpia matrícula, de dades invàlides i relació amb DNI exacte. Inclou fixture Chromium optativa del recorregut complet (destí no compatible, destí fix, import parcial, confirmació, resposta obsoleta); no executada perquè el wrapper Chromium no té el binari instal·lat. MySQL, HTTP autenticat, serveis signats, Moodle, PAY, SIF, Dompdf i paritat visual en DEV no verificats amb aquest canvi.

No cal cap flag nou. Es conserva el mode transitori, i en concret el gate existent d'expedients `INTRA_PENDING_REFUNDS_DEV` i els permisos Consulta EDIT + FAC044 READ/WRITE. Gates d'identitat, curs, baixa i resta intactes; no s'han activat, ni executat mutacions, migracions, desplegament o operacions econòmiques. L'inventari continua parcial i NV a DEV/PRE/PROD. Pendent de configuració/acceptació: connexions/credencials i grants reals, fonts de domicili no acreditades, instal·lació i prova de plugin Moodle remot, comprovació de SIF/PAY i propietaris en entorn real, prova visual amb els HTML. No s'afirma que tots els 26 AL siguin operatius ni que tots els 503 estiguin resolts.
