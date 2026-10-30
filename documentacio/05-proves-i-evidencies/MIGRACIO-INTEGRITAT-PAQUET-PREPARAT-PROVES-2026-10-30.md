# Migració — integritat del paquet preparat: proves C28

**PASS acotat a les execucions locals descrites; dades en revisió.**
L'inventari final cobreix els productes de cada etapa del preparador offline.
No acredita una migració aplicada, l'estat actual del destí o la validació
funcional del hosting.

| Execució real | Resultat i abast |
| --- | --- |
| Preflight profund de la CLI | Exit 0 en 81,344 s; 6 snapshots, 289 taules físiques; SOURCE_PREFLIGHT_REVIEW, sense crear sortides |
| Python | 54 mètodes del preparador i 28 del productor conservat; 82 correctes; quatre compilacions i diff check 0 |
| Proves independents dels casos alterats | 18 casos: dos controls vàlids i 16 alteracions rebutjades sense report final propi; cinc casos específics R |
| CLI INTRA amb originals privats | Exit 0 en 1,837 s; 1.896 files, 25 lots i 10 destinacions; 35 fitxers i 14 directoris vinculats |
| CLI integral amb originals privats | Exit 0 en 644,337 s; 782 fitxers i 56 directoris vinculats i revalidats; 3.075 files, 60 lots i 37 destinacions |
| PHP 8.4.27, PDO simulat | 13/13, 98/98, 47/47, 158/158, 209/209 i 16/16; sis suites, cap BD |
| Lint PHP i procedència | 10 fitxers correctes; 16 fonts amb procedència Git exacta i bytes estables |
| Fonts SIF | 75 proves correctes; 454 pins estables, perfil current90-c28; cap SQL o connexió |

La CLI INTRA ha usat només els dos inputs del seu scope. El wrapper ha
recalculat independentment tots els hashes del seu inventari final.
No s'ha executat el builder de grants ni s'ha convertit l'export inicial
en autoritat de permisos després de la còpia.

El tall integral fixa 56 fonts de runtime, 41 contractes, 83 evidències
(81 del repositori i dues del propietari), 15 referències PHP, 148 SQL SIF
i 32 pins del perfil propietari. El context addicional vincula cinc
components, 108 referències d'evidència i 180 inputs SQL. Els inventaris
se solapen i no se sumen. Els snapshots reals abans/després de codi,
contractes, inputs addicionals i context es conserven i coincideixen amb
la nova resolució posterior.

El verificador posterior ha recalculat els hashes i longituds de tots els
782 fitxers, ha comprovat el conjunt de 56 directoris i l'absència de symlinks,
i ha qualificat el report privat complet sense marcador pendent. El
verificador pur WEB existent accepta el report ampliat i els seus 60 lots;
no s'ha executat el seu pla o aplicació a BD.

Els lots conserven els bytes de C12 i C19–C27. Els nou artefactes d'alumnes
són idèntics a C25: 118.703 inscripcions, 63.977 factures, 77.244 relacions,
12.056 pagaments i 12.056 assignacions als cinc CSV; el lossless conserva
284.182 files, incloses les 146 relacions excloses dels CSV. Són projeccions
de registres existents. La prova pura del lector propietari de C25 es
reutilitza només per aquesta igualtat de bytes; no s'ha reexecutat a C28.
Es conserven també els quatre CSV d'identitat i els contractes materials.

## Reproducció anterior i correcció

Sobre b231b004, dos assajos sintètics amb el preparador de lots real
alteraven el JSONL o el manifest després de publicar el report. La funció
retornava èxit i conservava el marcador, però el verificador pur WEB
rebutjava després els fitxers. Un altre assaig amb l'exportador RBAC real
alterava el snapshot conservant JSON vàlid: la preparació retornava èxit
amb el hash anterior. Les etapes alienes al problema usaven fixtures
mínimes; aquests assajos no són preparacions dels dumps originals.

Els tres resultats RED queden conservats com a reproducció del buit.
El seu exit 0 indica que el probe ha acreditat aquella acceptació errònia,
no que el guard passés. El primer intent RBAC fallava al harness per un
mock compartit, abans de reproduir el problema; també es conserva separat.

Els probes independents C28 han executat 18 casos: dos controls vàlids i
16 alteracions rebutjades, totes sense report final propi. Inclouen canvis
tardans de JSONL, manifest i SQL; alteracions primerenques amb hashes
recalculats; canvi d'una font durant el parser; fitxers afegits, absents,
substituïts per còpia, symlink o hardlink; marcador en un subdirectori;
i snapshot RBAC amb forma vàlida alterat abans o després de la captura.

Han usat el preparador, source_records, el productor d'alumnes, el binder i
el publicador reals; en els dos casos RBAC, també l'exportador, lector DDL
i lector de forma reals. Les etapes costoses alienes al problema tenen
fixtures explícites. Captura i guard d'integritat no s'han mockat. El helper
de fixture s'ha executat des d'una còpia privada congelada, amb bytes iguals
als del fitxer final de tests; aquesta còpia és l'input acreditat del probe. La revisió estàtica independent
final no ha detectat bloquejos i ha contrastat els 82 resultats amb el rebut
i el log; no ha repetit aquella suite.

La primera preparació integral C28 va acabar amb exit 2 en 463,773 s,
amb tots els pins estables i sense report final. Va detectar una diferència
legítima: el compositor afegeix status al resum de rectificacions, mentre
que el report persistit del productor no conté aquell camp. La captura
exigia erròniament el resum complet. La correcció qualifica l'estat
de composició previst i vincula els bytes del report del productor sense
aquell camp, conservant el contracte del resum. No es relaxa la comprovació
dels altres productes. S'afegeix una regressió amb el productor real i es
repeteixen els assajos afectats sobre els nous bytes i una carpeta nova.
Els 81 casos i 18 probes anteriors, preflight i preparació INTRA del primer
tall es conserven com a antecedents; no són resultats del runtime corregit.

Un probe independent de captura R ha copiat quatre artefactes privats ja
generats, sense tornar a processar dumps o executar el productor. Accepta
el control intacte i rebutja quatre alteracions: payload abans o després
de la captura, bytes del report i estat de composició desconegut. Els
quatre originals conserven els mateixos bytes. Aquesta prova és de captura;
la regressió unitària separada usa el productor real amb entrades sintètiques.

## Consolidació i límits de les proves

El codi base és b231b004. Dos guards i una suite provenen exactament de
43d38e35; el document d'evidències extern també en conserva els bytes exactes.
La citació immutable corregida del dossier propietari figura a la guia C28,
sense alterar aquella font o els inputs acreditats pels assajos.
Els sis assajos PHP han usat les classes completes, sense overlays
antics, amb UID 1000, xarxa desactivada, arrel i muntatges de lectura.
El contenidor propi s'ha aturat i retirat; no s'ha modificat cap volum.

La suite nova de 16 casos invoca per reflexió els dos lectors privats de
metadades, amb una fila no buida per cas. No cobreix per si sola resultats
buits, fluxos públics, imports UC011 o MySQL. Els 13/98/47/158/209 són
execucions noves sobre el conjunt consolidat; les proves anteriors no
s'han reetiquetat. No se sumen casos o inventaris solapats com a cobertura
independent.

Les proves de vinculació SIF han executat 75 casos: 67 de compatibilitat
històrica i vuit del perfil actual current90-c28. Els 454 pins han quedat
estables abans/després. Es rebasen explícitament 16 referències: 12 dels
dos guards i quatre del registre de decisions, amb rangs i anchors
explícitament qualificats. Les 86 rutes de domini i quatre tècniques compartides no canvien,
i no s'aproven efectes funcionals nous. La primera execució tenia un error
de context a la fixture històrica C27; el rebut es conserva separat. La
correcció reutilitza aquell codi Git com a dades de fixture, sense executar
Python d'un checkout històric o relaxar el validador actual. Les proves
de compatibilitat requereixen l'objecte Git b231b004 disponible al clon local;
un clon superficial pot necessitar recuperar-lo. La CLI offline no usa
aquestes fixtures Git històriques.

La revisió acotada observa #870 en c143d075 i main en c42655dd. Els nou
fitxers del contracte font a44 continuen idèntics. El perfil de writer
seleccionat continua en 126b54e3, amb 32 pins; no s'ha adoptat el runtime
propietari nou. HistoricalStudentPrivateAtomicPublisher és una dependència
de la futura integració del readmodel del seu propietari, no d'aquesta
exportació offline. Cap prova propietària documental es presenta com a
reexecutada aquí.

Es conserven els 148 SQL, els plans estructurals i el ledger. No hi ha
assaig MySQL nou en C28, SQL o connexió a BD real, importació, grant/seed,
HMAC, factura modificada/reemesa, cobrament, hash fiscal/AEAT, activació,
desplegament o merge. La comprovació del paquet és temporal als límits
capturats; els futurs consumidors conserven els seus verificadors i gates.

Traça: [resultat estructurat](migracions-4bd-2026-10-29/continuation-prepared-output-integrity-c28.json),
[guia](../05-bases-de-dades/MIGRACIO-INTEGRITAT-PAQUET-PREPARAT-2026-10-30.md),
[EXEC28](../../00-control/01-governanca/EXEC-MIGRACIO-INTEGRITAT-PAQUET-PREPARAT-2026-10-30-28.md)
i [vinculació SIF](migracions-4bd-2026-10-29/continuation28-sif-source-binding-verification.json).
Els rebuts privats conserven els logs i les comparacions; el repositori
publica només recomptes i evidència de codi, sense IDs, dades personals,
literals o empremtes de dades.
