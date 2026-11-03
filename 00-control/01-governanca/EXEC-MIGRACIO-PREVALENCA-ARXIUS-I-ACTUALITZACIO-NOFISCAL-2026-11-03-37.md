# EXEC-MIGRACIO-PREVALENCA-ARXIUS-I-ACTUALITZACIO-NOFISCAL-2026-11-03-37

**Estat:** ACORDADA per la responsable, 03/11/2026; preparació a #1410/#1441,
pendent de revisió i integració. No és autorització d'aplicació a DEV.

## Aprovació i abast exacte

Després d'explicar les divergències entre els originals aportats i les còpies
DEV dels mateixos arxius, la responsable indica: «s'hauria de modificar les
dades que existeixen amb les noves recopilades». La pregunta posterior
acota expressament l'autoritat de les **dades no fiscals**; resposta literal:
«t'he passat uns arxius i tu els has comparat amb el que hi ha actualment a la
bd i te dic que preval el que hi ha en els arxius».

Prevalen els originals pinats `gestio` i `intranet_prisma` aportats, per als
camps de còpia no fiscal aprovats. La comparació acreditada és amb els dumps
DEV aportats, no amb una consulta de les BD en directe. Les dates d'exportació
o `ANTIBUG` no decideixen l'autoritat: aquesta instrucció expressa la fixa.

**SUPERADA PARCIALMENT PER aquesta decisió** la regla de no sobreescriure
divergències de l'encàrrec inicial i les seves reiteracions tècniques,
inclosa EXEC36: només per als camps no fiscals de les 18 taules WEB/GESTIO
del dossier inicial, amb abans/després acreditats pels originals pinats.
Es conserva l'històric dels dossiers i dels resultats anteriors. No es
reinterpreten les 976 divergències com si ja estiguessin corregides.

L'aprovació no canvia EXEC13 sobre `gestio_dev.factures`, la propietat UC011
o les prohibicions de modificar/reemetre factures històriques. Les 65 absències
i 31 divergències administratives continuen en revisió sense writer. Tampoc
aprova contrasenyes, secrets, configuració específica DEV, permisos/ACL,
taules runtime, relacions fiscals noves, imports bancaris o operacions SIF.
`gestio.intranet` segueix exclosa per EXEC04.

## Implementació necessària i alternatives

Estendre el mateix `nonfiscal_batch_runner.py`: un pla privat addicional
reconstruït amb els parsers/comparadors existents, els cinc snapshots pinats
i el manifest immutable de lots. Les files inclouen PK, projecció original,
valors esperats abans, valors desitjats després i camps que poden canviar.
L'execució exigeix el SHA extern revisat del pla, els pins de codi/contracte
i la confirmació específica d'actualització. No generar un SQL autònom
`UPDATE`, `REPLACE` o `ON DUPLICATE KEY UPDATE` sense aquestes garanties.

Reutilitzar connexions scoped/global, UUID esperat, socket LAB, locks,
transaccions, metadades, absència acreditada de triggers, comparadors i
journal privat. No tocar MigrationRunner ni el seu ledger: aquest pas és
backfill de dades, separat del DDL canònic. El journal d'actualitzacions té
identitat pròpia vinculada al pla i no suplanta els lots INSERT existents.

Per cada fila bloquejada dins la transacció: si ja coincideix amb el després,
verificar i no reescriure; si coincideix amb l'abans, actualitzar només els
camps aprovats; si falta o té un tercer estat, deixar REVIEW i rollback.
Preservar PK, IDPAG, camps afegits pel codi actual i columnes no aprovades;
neutralitzar efectes automàtics `ON UPDATE` i verificar tota la fila després.
Conservar dates originals, inclòs ANTIBUG quan forma part del canvi aprovat.
Una relació legacy copiada no crea una factura, pagament o relació SIF.

El mode dry-run no actualitza dades de negoci. La represa rellegeix i verifica,
no accepta només un marcador COMMITTED. Després, el verificador SELECT-only
de conflictes existent ha d'acreditar la coincidència amb els originals abans
de desbloquejar els lots INSERT. FK actives i postflights continuen exigibles;
mai desactivar-les per forçar l'aplicació.

Es descarten un segon importador fiscal, UPDATE general de totes les taules,
triar el vencedor per timestamp, copiar secrets o inferir història per omplir
taules. Si el destí viu ha canviat respecte al snapshot, cal un pla revisat
nou sobre exports coherents i aprovats, no una modificació manual del pla.

## Proves i límits

Provar preparació sobre originals i mutants sintètics, actualització local
real en un esquema descartable `migration_lab_*`, represa, tercer estat,
rollback i preservació de camps/identificadors. Un test no executat es declara
NO EXECUTAT. Dumps, plans, valors, identificadors personals, deltes i rebuts
amb dades queden fora de Git; al repositori només codi i resultats agregats.

Cap SQL a WEB/GESTIO/INTRA/SIF DEV o producció; cap DROP/TRUNCATE, edició
manual del ledger, grant/seed, factura modificada/reemesa, cobrament,
registre/hash fiscal, AEAT, activació, desplegament o merge. El prefix SIF
superior a14 continua LAB-ONLY. DOCUMENTAT/IMPLEMENTAT/PROVAT localment no
equivalen a VERIFICAT AL HOSTING, DESPLEGAT o totes les dades migrades.
