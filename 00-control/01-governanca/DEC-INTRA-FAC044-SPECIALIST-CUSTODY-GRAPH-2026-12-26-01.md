# FAC-044 · Reserva especialista PACK/GRUP i atribució CURS amb graf preexistent

**Data:** 26/12/2026. **Estat:** increment candidat DEV, mode transitori, NO GO global. Cap activació de flag, cron, migració o desplegament.

## Reserva nativa per excés/duplicat
El consumidor privat de custòdia ja existent reconeix `ACCOUNTED_SPECIALIST_RESERVE` únicament per rebuts PACK/GRUP processats, procedents d'incidències acreditades de duplicat/excés. La parella independent signada vincula el rebut, graf d'assignació, cada lot, matrícula, import, pagat, preu protegit, empremta de titular i certificat, i permisos explícits. Es reobre la transacció amb ordre, edicions, CURS/FLOW i leases WEB; es valida la composició exacta de l'IDPAG, correspondència del propietari i disponibilitat real #2182. No es reparteix per IDPAG ni pel nom de l'alumne.

El productor crea reserves natives per matrícula i titular únic, en estat DECISION_REQUIRED, amb les concessions signades dins del roster vigent. Es verifica el graf posterior, es registra el handoff en el mateix commit i es conserva el rebut original; cap moviment REFUND, document fiscal o modificació WEB. Reintents d'una derivació ja compromesa no reobren l'expedient de custòdia. Si hi ha un altre origin, un lot ocupat, un receptor no acreditat o divergència, REVIEW. El nou estat READY és només elegibilitat documental; la verificació física es fa amb els locks en aplicar.

## Saldo preexistent CURS
S'admet una F1 amb una única línia de producte i descomptes negatius explícits que quadren amb el contracte, sense assignar a línies de descompte. El propietari també valida un graf previ de diversos lots físics i/o vincles històrics verificats per la projecció canònica, tots del mateix CHARGE, F1, línia de producte i matrícula, sense consums ni reversions. El hash anterior per l'arrel directa única es manté byte a byte; els casos complexos incorporen el graf físic i lògic. Es mantenen les barreres sobre diferents documents, crèdits, lots sintètics dividits i saldos no acreditats. Es reutilitza PREPARE/ACK, sense escriptura de rutina nova.

## Proves i pendents
14 grups de proves PHP sense BD PASS (incloses variacions de titular/import/protecció, permisos, descomptes i graf històric); lint dels fitxers modificats PASS. MySQL8 real, concurrència entre canals, HTTP, execució efectiva i QA física NV. No es declara completat el terminal de registre de devolució fiscal/monetària especialitzada (PACK/GRUP, USOC i REGAL), el graf complex multi-F1/consumit, ni la fase UC071 que emet noves rectificatives/reemissions; el propietari de canvi de curs exigeix encara resolució fiscal independent. No s'activa cap política nova ni es fa cap moviment real.
