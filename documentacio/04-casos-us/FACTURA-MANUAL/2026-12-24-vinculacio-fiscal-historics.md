# Factura manual · atribució fiscal d'un cobrament històric
## Mode transitori · circuit supervisat, no alliberat

El cobrament ja existeix. No es registra un nou CHARGE, no es torna a projectar
el pagament a WEB i no es modifica el titular, import ni UUID del lot original.
La cerca ordinària continua mostrant pendents; una acció explícita permet cercar
cobraments existents, també si ja estan íntegrament pagats.

### Admissió actual
- CURS, PACK o GRUP: cada rebut confirmat identificat inequívocament per UUID o referència original, amb lots directes positius i evidència de propietat. Es concilia tota la família IDPAG, per matrícula i per factura; els rebuts germans no es modifiquen.
- Diversos rebuts sense vinculació: primer el més antic; les fraccions posteriors reutilitzen el contracte aprovat i el descompte acumulat. El total ja cobrat a WEB pot incloure rebuts pendents de vincular fiscalment.
- F1 anterior: s'assignen lots sencers a l'única línia fiscal amb capacitat disponible, sense nova factura ni cobrament. Un rebut parcialment assignat conserva totes les assignacions existents.
- PACK/GRUP: si tota la cobertura fiscal anterior està cobrada i conciliada, només s'emet sobre els lots descoberts del rebut. Es reutilitza el graf comercial inequívoc i es comproven preus, titular, descomptes i cobertura congelats.
- TPV: es valida el job PROCESSED, l'original rebut, la factura, l'assignació i l'evidència signada capturada; no es reactiva ni es retira cap intent.

### Persistència, emissió i recuperació

La migració additiva crea un vincle únic per UUID_MOVEMENT amb factura i línia;
la vista efectiva manté els moviments originals i projecta els camps fiscals.
El registre econòmic no es duplica. La comanda prepara una previsualització
amb dades comercials originals, descomptes i cobertura fiscal, i lliga la
confirmació i el destinatari a l'empremta. L'executor central crea el graf
comercial, emet amb l'emissor únic del SIF, vincula els lots i annexa l'assignació
fiscal al rebut original en una transacció. La comanda durable permet recuperar
el resultat sense tornar a emetre, amb document i continuació de correu.
Per a CURS fraccionat, la primera F1 històrica materialitza la línia comercial
i congela l’empremta del receptor a partir del registre ALTA. El productor de
fraccions posteriors pot reconstruir la prova des del journal històric, el lot
original i el rebut confirmat, sense exigir cap esdeveniment fictici de creació
de pagament. La continuïtat exigeix les mateixes dades fiscals i el contracte
original; no s’arrossega el UUID de cobrament històric a una nova operació.

Les lectures econòmiques i de cobertura adaptades consulten la vista efectiva
si l'esquema està complet; si només existeix una part, fallen tancades.

### Límits explícits i verificació abans d'alliberar
- Si cal dividir un lot immutable entre dues línies, ampliar una assignació preexistent, o triar entre diverses línies compatibles, no es pressuposa una atribució. Requereix conciliació especialitzada.
- Si una part dels lots sense vincle ha de cobrar una factura anterior i una altra part requereix una nova F1, es manté el bloqueig fins disposar d'una política d'atribució inequívoca i provada.
- La reutilització de grafs CURS previs sense aprovació fiscal verificable, els intents TPV presos per altres circuits, revocats o sense evidència signada terminal, i la coexistència amb una reserva fiscal activa continuen bloquejats. No es canvien titularitat, matrícula, dades fiscals emeses ni imports.
- Terminal i flags DEV bloquejats per defecte. No hi ha desplegament, migració aplicada, escriptura de dades reals, consulta bancària ni enviament de correus.
- Abans d'alliberar: inventari complet de consumidors SQL de lots, proves MySQL 8 i permisos, concurrència, rollback i E2E amb dades de prova (CURS/PACK/GRUP, rectificatives, devolucions, baixes, fraccions, document i SMTP).

### Ampliació d'atribució econòmica complexa
- La proposta aplica l'ordre immutable ALTA a les factures i limita cada lot a la seva matrícula. Comprova capacitat original i import assignat, inclosos lots encara no assignats.
- Si els lots sencers cobraran totes les F1 prèvies i encara queda descobert PACK/GRUP, el terminal històric crea una única nova F1, escriu els vincles existents i nous, i annexa totes les assignacions del CHARGE original en una sola transacció. Les dades WEB i la seqüència original dels rebuts no canvien.
- Es reutilitza el graf CURS UC014 exactament compatible quan està lliure d'altres aprovacions/reserves i el graf de participant/producte concorda. Un addendum al journal completa el snapshot comercial i fiscal, manté les dades originals i vincula l'UUID del cobrament ja existent. La continuïtat en fraccions posteriors reconstrueix aquest addendum.
- Intents retirats UC112 de CURS/PACK/GRUP: prova durable, identitat i hash original, comprovació de recepcions bancàries tardanes i graf original. Una negativa signada CURS es revalida mitjançant el mateix verificador canònic; per PACK/GRUP s'exigeix la retirada verificada sense evidència bancària posterior. Els intents actius, en revisió o amb callback sense finalitzar no es retiren ni se substitueixen.
- La proposta visual distingeix import a atribuir a F1 existents i import descobert. Si cal partir un mateix lot o ampliar una assignació preexistent, mostra el resultat calculat en mode només lectura: no activa cap terminal fins que el model de procedència fiscal per trams sigui compatible amb devolucions, baixes i traspassos.
