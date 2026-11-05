# Migració — preflight compartit i integritat del report final (C27)

**PASS limitat a la preparació offline i a les proves locals descrites.**
La CLI comprova l’estructura i els contractes abans de crear sortides privades,
i reutilitza el mateix context en la preparació. El report final només queda
acceptat després de revalidar fonts, codi, evidències, contracte propietari i
artefactes fills. Les revisions de dades i d’identitat continuen obertes.

| Execució real | Resultat i abast |
| --- | --- |
| Preflight profund de la CLI | Exit 0 en 50.193 s; 6 snapshots, 289 taules físiques; SOURCE_PREFLIGHT_REVIEW |
| Proves Python | 44 del preparador, inclosos 15 mètodes nous, i 28 del productor conservat; totes correctes |
| Compilació i revisió | 4 fitxers compilats, diff check 0; revisions independents del preflight i publicació sense bloquejos |
| PHP sintètic 8.4.27 sobre 0f7e10a9 | Guard SQLSTATE 13/13; primer bloc 98/98; identitat 47/47; recuperació primer bloc 158/158; governança 209/209 |
| Lint PHP i bytes externs | 7 fitxers correctes; 15 fonts exactes del ref Git, sense canvis durant l’execució |
| Fonts SIF | 67 PASS incloses compatibilitats històriques; 451 pins estables, cap SQL ni connexió |
| Preparació integral amb la CLI versionada | Exit 0 en 477.115 s; tots els pins abans/després estables, sense aplicació a BD |

El preflight retorna els codis TABLE_MODEL_REVIEW_REQUIRED i
HANDOFF_SCHEMA_REVIEW_REQUIRED. No crea una carpeta privada ni deltes de files.
Pot llegir files tècniques del baseline per comprovar invariants; no és una
execució d’ETL ni una validació del destí actual. Les 289 taules físiques dels
sis snapshots no substitueixen la classificació de 95 taules i 903 columnes
d’origen. La preparació conserva les mateixes revisions.

El tall integral fixa 56 fonts de runtime, 40 contractes, 83 evidències
(81 del repositori i 2 del propietari), 15 referències PHP, 148 SQL SIF i
32 pins del perfil propietari. La clausura nova comprova també 5 components,
108 referències d’evidència i 180 SQL de context. Aquests inventaris se
solapen; no se sumen com si fossin fitxers nous independents.
El binding final vincula els rebuts capturats abans de la CLI i una nova
resolució del context després d’acabar, igual al context inicial. Aquest
segon snapshot és una verificació posterior explícita de les fonts actuals.

La publicació usa un fitxer propi complet, sense sobreescriure, i comprova
la identitat del directori i del report abans i després dels guards. Si hi
ha una fallada, retira només el marker propi, també quan han reanomenat el
directori. Conserva substitucions alienes. Les sortides parcials o fitxers
substituïts no acrediten una preparació correcta ni habiliten importació.
Una REVIEW vàlida del fill continua visible dins el paquet preparat.

Es conserven vuit commits externs de #1410. Els dos primers endureixen la
comprovació SQLSTATE de visibilitat de triggers i n’afegeixen el test.
Els sis posteriors incorporen els ajustos dels dobles i exigeixen també
SQLSTATE net després de fetchAll en la recuperació d’identitat, abans de
retornar metadades o recomptes. Els dos negatius nous cobreixen metadades
no buides amb HY000 i 02000. Les implementacions externes es conserven
íntegres; els quatre adaptadors locals previs queden històrics.
La comparació amb el codi anterior diferencia
dues fallades ja latents del primer bloc i tretze d’identitat; les suites
de recuperació i governança amb el guard base passaven. Els intents amb
UID o muntatge incomplets van fallar al harness, abans de qualificar la
suite corresponent; es conserven separadament dels resultats finals.
El contenidor del tall actual usa UID 1000, sense xarxa, amb SIF i el
contracte baseline en muntatges de lectura, sense overlays ni sockets de
BD, i ja està retirat. Els contenidors històrics també estan retirats.

El probe sintètic anterior sobre bb411 va reproduir que una mutació tardana
del fill podia deixar un report d’èxit antic. Aquell exit 0 acredita la
reproducció del buit, no un PASS del guard. Una primera versió amb 72 proves
correctes encara tenia un buit de neteja del marker després de reanomenar
el directori. La revisió independent el va detectar; el tall actual conserva
descriptors del directori i fitxer propis i reforça l’assert corresponent.
Els rebuts anteriors es mantenen històrics, amb els seus bytes originals.
El primer tall de preparació, preflight i proves tenia un guard d’identitat
anterior i no acredita les dependències consolidades. El tall actual repeteix
les proves i les CLI amb els pins nous. Les revisions dels algorismes propis
es reutilitzen només perquè aquests dos fitxers continuen idèntics.
La branca de continuació fixa 0f7e10a9 com a base i conserva els canvis
concurrents de #1410 sense sobreescriure’ls.

Els nou artefactes d’història UC011 acabats de preparar són idèntics als de
C25. Aquesta és la condició per reutilitzar la prova pura propietària de
C25; no s’ha reexecutat el lector propietari a C27. Aquella prova acceptava
el manifest i els cinc bindings, i comprovava 118.703 IDs únics i 42.099
grups contigus. Les 81 files d’identitat no qualificades pel format del lector
es preserven i són no fatals; els grups no són persones validades. Els quatre
casos negatius pertanyen a SourcePreflight. No s’hi va executar el CLI
propietari complet, HMAC, reconstructor o BD.

Els cinc CSV tenen 118.703 inscripcions, 63.977 factures, 77.244 relacions,
12.056 pagaments i 12.056 assignacions: 284.036 files. El JSONL lossless
conserva 284.182 files, incloses 146 relacions excloses dels CSV. Són
projeccions de files existents. Es conserven els quatre CSV d’identitat i
el paquet material anteriors, amb contractes separats. Els lots no fiscals
mantenen 3.075 files, 60 lots i 37 destinacions, amb els mateixos bytes de
C12 i C19–C26; no inclouen SIF ni factures administratives.

Continuen pendents les 976 files divergents de còpia i 2.790 camps; les
411 equivalències enter/text ja s’havien classificat separadament. També
continuen tres configuracions, 65 absències i 31 divergències administratives,
i els tres avisos de model: DDL canònic de WEB subscriptors; staging opcional
GESTIO amb DDL existent però taula absent al destí inicial i unicitat d’IDs
no acreditada en un origen buit sense PK declarada; cobertura històrica SIF
amb migració canònica existent, DML i gates propietaris, absent del dump inicial.
No es decideixen valors preferents, identitats, consentiments o grants.

La lectura acotada observa main sense canvis respecte de C26 i #870 a de75f95b.
Els nou fitxers del contracte de transport continuen iguals a a44e77e; el
perfil de writer seleccionat continua separat a 126b54e amb 32 pins. No
s’adopta el HEAD propietari ni es declara desplegable tot el seu runtime.

Cap SQL real, canvi manual del ledger, importació, activació, desplegament
o merge. No es modifiquen o reemeten factures ni es generen cobraments,
hashes fiscals o registres AEAT. No hi ha prova MySQL nativa nova a C27;
les proves PHP són sintètiques. La migració global i la validació al hosting
no es declaren completes.

Traça: [resultat estructurat](migracions-4bd-2026-10-29/continuation-source-preflight-final-report-c27.json),
[guia](../05-bases-de-dades/MIGRACIO-PREFLIGHT-COMPARTIT-I-INTEGRITAT-REPORT-2026-10-30.md),
[EXEC27](../../00-control/01-governanca/EXEC-MIGRACIO-PREFLIGHT-COMPARTIT-I-REBUT-FINAL-2026-10-30-27.md),
[proves C26](MIGRACIO-PREPARACIO-UNIFICADA-UC011-PROVES-2026-10-30.md),
[prova C25 reutilitzada](MIGRACIO-TRANSPORT-IDENTITAT-UC011-PROVES-2026-10-30.md)
i [binding SIF](migracions-4bd-2026-10-29/continuation27-sif-source-binding-verification.json).
Les evidències privades retenen logs, rebuts i comparacions de bytes; no
s’hi publiquen dades personals, IDs, literals ni hashes de dades.
