# DEC-UC011-HISTORICAL-BEFOREPAYMENT-ARCHIVE8-2026-11-05-01

- **Estat:** ACORDADA expressament per la responsable el 05/11/2026. Implementació candidata; aplicació real pendent de revisió i del procediment de DEV.
- **Font:** després d’identificar un lot concret de vuit factures amb emissió anterior al cobrament acreditada als originals, es pregunta per la seva incorporació documental a SIF amb imports, dates i indicador conservats, sense inventar vinculació operativa individual ni habilitar nous cobraments o devolucions. Resposta literal: «Sí: importar-les com a documents històrics amb aquestes proteccions.» La pregunta completa i les identitats del lot es custodien en el material privat revisat.
- **Abast exacte:** vuit documents ordinaris històrics, amb identitats, claus i contingut fixats per les empremtes següents. Aquesta decisió no amplia altres lots ni permisos històrics.

| Material revisat | SHA-256 |
|---|---|
| Vuit identitats, números, claus idempotents, material canònic i files originals | `c36dccda12167cbcff799f998e265b8d8b7089190ea4a968dad9933ddfee86ee` |
| Fonts originals, literals, nota temporal i aprovació específica | `e1e478a727273a8815fd3766c14aa3bbf89b8e1ecc432001fa258ca297683704` |

## Contracte acordat

L’importador UC011 existent pot incorporar aquests vuit documents com a `HISTORICAL/MIGRACIO/NO_VERIFACTU`, amb `ESTAT_COBRAMENT=UNKNOWN`. Conserva `EMESA_ABANS_COBRAMENT=1`, l’indicador electrònic independent, els imports, les dates, la identitat original i el grup de negoci documental. La data documental de pagament es conserva com a dada de procedència; la importació no acredita una transacció bancària.

L’autorització finita permet conservar el document sense crear `INSCRIPCIO/ORIGIN` ni una reclamació de cobertura operativa UC004 que les fonts no acrediten. S’aplica únicament a aquesta relació operativa: es mantenen les comprovacions de procedència i identitat històriques, numeració, emissor, esquema i ledger, divergències, idempotència, transacció i auditoria de l’importador. La crida ordinària continua exigint el seu contracte de cobertura quan no s’ha seleccionat aquest lot revisat.

La capacitat exigeix un artefacte privat íntegre, la decisió i versió correctes, les vuit vinculacions exactes i la igualtat del material canònic de cada document. Una identitat addicional, un indicador diferent, un import o data canviats, altres relacions, un actor diferent o una font divergent es rebutgen. Seleccionar la capacitat restringeix la invocació al lot; no hi ha retorn automàtic a una via permissiva per a altres documents.

La relació `HISTORIC_WEB_FACTURES/HISTORIC_LINK` conserva el `SOURCE_ID` real. Els vincles individuals pendents es mantenen pendents. Aquesta importació no crea drets de cobrament, moviments, devolucions, registres AEAT, hashes fiscals o una cadena nova. Tampoc modifica cap factura històrica existent, relació anterior, comptador ni ledger manualment.

## Implementació i verificació

Complementar el servei UC011 propietari amb una capacitat opcional finita i utilitzar el mateix importador. Conservar el comportament anterior de les crides sense aquesta capacitat. Preparar els inputs mitjançant el builder i el material idempotent canònics; l’actor de preparació és `PROCESS`, sense inventar una revisió humana individual.

Qualificar les fonts i el contracte pur amb denegació per defecte i proves de divergència. L’admissió i la repetició idempotent s’han d’assajar després en el laboratori descartable ja restaurat, conservant totes les dades preexistents i comprovant l’absència d’efectes financers i fiscals. Les proves pures no acrediten una admissió nativa ni una aplicació al hosting.

La continuació utilitza un perfil de fonts nou. Els artefactes i pins C46 es conserven immutables com a prova del tall anterior. Cap aplicació a BD reals, activació, desplegament o merge queda autoritzat per aquesta decisió de tractament documental.
