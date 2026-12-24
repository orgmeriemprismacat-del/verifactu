# Factura manual · atribució fiscal d'un cobrament històric
## Mode transitori · circuit supervisat, no alliberat

El cobrament ja existeix. No es registra un nou CHARGE, no es torna a projectar
el pagament a WEB i no es modifica el titular, import ni UUID del lot original.
La cerca ordinària continua mostrant pendents; una acció explícita permet cercar
cobraments existents, també si ja estan íntegrament pagats.

### Admissió actual

- CURS, PACK o GRUP: primer rebut històric confirmat i identificat inequívocament
  per UUID o referència original, d'import total o parcial acreditat.
- Tots els lots originals del rebut estan sense vinculació fiscal, són positius,
  directes i sense reversió, traspassos o crèdits; imports i membres concorden
  exactament amb WEB, amb el contracte comercial i amb el titular acreditat.
- No hi ha factura anterior relacionada, assignació fiscal, intenció TPV activa
  ni graf comercial preexistent que requereixi reconciliació.
- Rebut TPV migrat verificable o transferència confirmada: no s'inicia cap
  operació bancària. El destinatari fiscal i el del correu són independents.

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

### Casos encara no alliberats

Els rebuts parcialment vinculats, els conjunts de diversos rebuts històrics
sense vinculació, una F1 anterior amb lots no vinculats, una intenció TPV
preexistent i un graf comercial anterior no es resolen automàticament amb aquest
camí: requereixen reconciliació addicional. Tampoc es converteix una factura
existent en una segona factura positiva: correspon al circuit d'assignació
o de rectificació segons el cas.

Terminal de codi i flags DEV bloquejats per defecte. No hi ha activació,
desplegament, migració aplicada, escriptura de dades reals, consulta bancària
ni enviament de correus. Abans d'alliberar: inventari complet de consumidors
SQL de lots, validació de la migració MySQL 8 i permisos, proves de bloquejos,
rollback, idempotència i E2E amb dades de prova (CURS/PACK/GRUP, devolucions,
baixes, fraccions, document i SMTP).
