# DEC-UC011-HISTORICAL-DUPLICATE-ANNULMENTS-2026-11-05-01

- **Estat:** ACORDADA expressament per la responsable el 05/11/2026.
- **Font:** en proposar conservar tots els números, imports i documents històrics, marcar els duplicats i comptar una sola vegada cada anul·lació, sense eliminar, reemetre ni moure diners, la responsable respon literalment: «Sí, conservar i marcar els duplicats».
- **Abast:** quatre grups documentals delimitats que inclouen cinc documents addicionals pendents d’importació. Les identitats i la referència documental existent de cada grup es custodien en la prova privada SHA-256 `c4fe35a5d75b9ee42e83435f7e2373d6420d9f29020e3db27628c3c00b0482de`.
- **Fonts físiques protegides:** vuit documents ja existents, SHA-256 `4dd25b3ac60ce7150fd4adae98d39cd73eafba7ddd0c68c403824327b5a8ad13`, i rebut pur dels cinc documents addicionals, SHA-256 `cdc8a579c8ca8deea362c133b60bfd152840eca26d438099823231bb4e656740`. Aquestes fonts no equivalen a admissió nativa.

## Conservació documental i anotació

Conservar tots els documents, números, imports, dates, línies, relacions d’origen, claims d’identitat i hashes històrics. Cada ID original continua tenint la seva identitat SIF pròpia. La coincidència d’anul·lació no es resol convertint diversos documents en un àlies ni renumerant-los.

Afegir una anotació de mateix fet d’anul·lació mitjançant els repositoris tècnics d’auditoria i d’operacions ja existents. L’anotació exigeix la decisió i l’artefacte privat revisats, tots els membres i originals del grup, la igualtat del material actual amb la prova d’origen i una transacció controlada. Una font, identitat, import, data, línia, relació o anotació divergents queden en revisió. La repetició exacta comprova l’anotació existent i no duplica events.

Els lectors històrics exposen els documents individuals i la seva relació d’equivalència documental. Per agregar anul·lacions, cada grup es compta una vegada a partir de la referència existent delimitada. Aquesta referència és una clau d’agregació documental: no selecciona un guanyador per antiguitat, no afirma quin moviment bancari es va executar i no altera el tractament fiscal original de cap document.

La font que descriu una acció posterior duplicada i no executada es conserva íntegrament. Aquesta dada no es transforma en una nova devolució ni autoritza substituir la realitat de caixa per la suma dels documents R. El cobrament d’importació es manté `UNKNOWN` i els documents continuen `HISTORICAL/MIGRACIO/NO_VERIFACTU`.

## Integració i límits

Utilitzar el mateix importador UC011 per als documents i un complement d’anotació amb lectura posterior controlada; no crear un segon emissor o importador. El ledger, els SQL i els guards existents es conserven. No cal una taula ni un SQL150 nou per registrar aquests fets en els repositoris tècnics ja disponibles.

La qualificació ha de demostrar preservació de tots els documents i dades preexistents, components complets, absència de doble recompte en els lectors autoritzats, idempotència i rebuig de divergències. Un component parcial o una anotació no verificable no es presenta com a conciliat. Els altres històrics, els permisos de lectura i les operacions fiscals actuals mantenen el seu contracte.

Aquesta decisió no modifica cap capçalera, línia, aresta fiscal, hash històric, moviment, dret, comptador o cadena; no autoritza cobraments, devolucions, registres AEAT, activacions, SQL sobre DEV o producció, desplegaments ni merges. Els pins C46 i els primers rebuts de prova es conserven immutables; la continuació té un perfil propi.
