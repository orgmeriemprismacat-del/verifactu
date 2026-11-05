# EXEC-MIGRACIO-COMPATIBILITAT-TRANSPORT-UC011-2026-10-30-25

**Estat:** continuació tècnica de l'encàrrec ACORDAT #1410.
**Font:** «continua» després de `fdf9a418`, 30/10/2026. Es conserva l'autorització
de preparar codi, exports i comprovacions; no hi ha una aprovació nova de dades,
identitats, fiscalitat, permisos, importació o desplegament.

## Problema acreditat

C24 retenia el manifest dels cinc CSV per cinc DNI no ASCII i un cas de trim,
per manca de qualificació de l'ordre SQL. El productor, però, ja ordena amb
el token de treball PHP i ID, sense modificar el DNI original.

El contracte propietari auditat a `a44e77e602fb504f48c7b53840cecdf40a099a18`
comprova subjectes contigus, IDs creixents, PK globals úniques i límits de
grup. No exigeix equivalència d'UPPER/TRIM/collation MySQL. El lector tracta
les identitats no qualificades com a subjectes de revisió, no com un error
general del transport.

La classe SourcePreflight exacta i les funcions pures de CSV extretes amb
pins accepten els cinc CSV C24: 118.703 inscripcions, 42.099 grups i 81 files
d'identitat no qualificada. No s'ha executat el CLI propietari, HMAC,
reconstructor, classificador financer, writer o connexió BD. Les sis files
observades es conserven byte a byte també al WEB inicial; no hi ha evidència
per corregir-ne o fusionar-ne la identitat.

## Correcció tècnica autoritzada

Separar els bloquejos de transport de les observacions d'identitat al
preparador existent. Les dues observacions de DNI de C24 continuen al report,
però no impedeixen per si soles preparar el manifest de transport que el
lector existent accepta. El manifest no és una aprovació material o fiscal.

Conservar les cinc projeccions, ordenació, literals, IDs, dates, imports i
multiplicitats. No netejar espais, substituir Unicode, crear destinataris,
deduplicar identitats o inferir vincles amb factures. Errors de schema,
protocol, fonts/pins, claus, representació monetària o publicació atòmica
continuen bloquejant com abans; no hi ha un bypass general de REVIEW.

El report distingeix preparació per al preflight propietari de validació
d'identitat. `ready_for_import`, `eligible_for_import`, `application_allowed`,
`command_enabled` i `invocation_allowed` continuen false. El productor no
invoca el lector i no afirma haver-lo executat per cada export futur.
Els checks del propietari segueixen sent necessaris abans de reconstruir.

**SUPERADA PARCIALMENT** la conclusió de C24 segons la qual aquelles dues
observacions, per si soles, exigeixen absència del manifest. Es conserven
el codi, els CSV i els rebuts C24 amb el seu resultat històric REVIEW/exit2;
no es reetiqueten com a resultats del codi corregit.

## Reutilització, traça i límits

No s'implementa un altre lector o classificador UC011. S'ajusta l'exportador
existent al contracte de transport acreditat, amb comprovacions sobre el
parser propietari pur i fixtures negatives. Els 32 pins del perfil 126b
seleccionat no canvien; no s'adopta la branca #870 o la candidata #1432.

Main s'ha contrastat al snapshot `3bca3eb9e82ad745ab1bc4af3a62ca0b53114161`;
la comparació amb f5a afecta només preflights, sense migracions, ledger o
contracte CSV. La comparació de l'owner a44 amb el snapshot 93bc confirma
els nou fitxers del contracte sense canvis, sense afirmar que tota la branca
propietària sigui igual o que aquests snapshots siguin HEAD perpetus.

Els 148 SQL, plans88/89/90, MigrationRunner, ledger i valors històrics es
conserven. Les 976 divergències de còpia segueixen sent diferències de
valors, amb workflow de revisió existent; no es resolen per normalització
o sobreescriptura. Les decisions de dades i propietaris continuen pendents.

Alternatives rebutjades: forçar equivalència de collations SQL, arreglar
identitats per heurística, ometre les sis files, impedir una lectura de
reconciliació per un requisit que el seu contracte no té, o confondre un
manifest de transport amb autorització econòmica/fiscal.

Cap SQL a web_dev/gestio_dev/intra_dev/sif_dev o producció. Cap DROP/TRUNCATE,
ledger manual, grant, seed, factura modificada/reemesa, cobrament, hash
fiscal/AEAT, HMAC secret generat, SMTP, activació, desplegament o merge.
Dumps, CSV, IDs, literals i empremtes de dades continuen fora de Git.
DOCUMENTAT; implementació i proves segons els rebuts finals. Cap validació
funcional al hosting o declaració de migració integral completa.
