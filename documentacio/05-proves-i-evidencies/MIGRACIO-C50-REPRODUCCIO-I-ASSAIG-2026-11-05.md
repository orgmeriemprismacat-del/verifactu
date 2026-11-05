# Migració quatre BD C50 — evidències i abast

**Data:** 05/11/2026. **Estat d'aquest tall:** preparació reproduïble C50
qualificada per a l'abast revisat: font R7, reproducció completa, assaigs
natius, preservació, exports i postflight final vàlid en REVIEW amb
complements acotats. Codi en candidata de #1410, sense merge, desplegament,
SQL sobre BD reals o activació fiscal. Els segells de transport són externs.

La [guia C50](../07-operacio-i-desplegaments/GUIA-MIGRACIO-4BD-C50-2026-11-05.md)
defineix l'ordre i les fronteres. Els reports C43–C49 conserven la seva
data i el seu abast: no es modifiquen per aparentar proves del codi C50.
Els rebuts complets amb dades, perfils físics, manifests i logs són privats.

## Fonts i components

Es conserven els 149 SQL SIF i els procediments estructurals dels altres
canals. La fase 149 s'ha registrat i repetit pel mateix MigrationRunner;
els 148 predecessors es van restaurar amb la fixture sencera. No s'han
registrat manualment ni s'han executat seeds. Les anotacions C50 utilitzen
els repositoris existents d'events i auditoria; no hi ha SQL 150.

El perfil C50 conserva els baselines 350/90/58 i declara les reassignacions
de fonts i els complements revisats. El context històric R3 constava de
942 fitxers: 917 del context C46 verificats i 45 overlays explícits, incloent
24 paths nous. El context del tram natiu R5 consta de 950 fonts: R4 hi afegí vuit
dependències canòniques existents i R5 corregí només la serialització de
snapshots de llinatge, el seu test i els pins corresponents. El manifest PAY
conserva 1.510 entrades i afegeix 21 dependències
ja existents del propietari #1515 i 12 entrades C50; no copia ni substitueix
aquelles 21 implementacions. No acredita un release PAY complet desplegat.

| Comprovació | Resultat real i límit |
| --- | --- |
| Materials dels 39 residuals | 39 casos qualificats; 1.881 comprovacions de preservació de font. Cap connexió. |
| Tests de fonts C50 R2 | 157/157; perfil, inspectors, postflight, preservació i comparador. |
| Mateixos tests en namespace aïllat | 157/157; fonts només de lectura, xarxa desactivada i rutes antigues ocultes. |
| Delta de metadades C50 R3 | 93/93 de perfil/comparador; tots els PHP, SQL i materials de negoci idèntics a R2. |
| Catàleg/autoload R3 | 33 dependències afegides presents; vuit classes noves carregables amb l'autoload existent. |
| Permís finit de vuit documents | 78 comprovacions pures i quatre lints. No equival a importació nativa. |
| Duplicitats i llinatge | 31 i 58 comprovacions pures, respectivament; set lints de cada component. |
| Perfil documental 33 | 67/67 tests pures del catàleg de cohorts; rebutja ampliacions de conjunt i perfils. |
| Portabilitat privada | Lectors canònics reconstrueixen 374 materials i verifiquen 33 fonts JSON/ZIP, 39 inputs i vuit permisos exactes; sense PDO, SQL o configuració. |

La correcció posterior del README privat té un rebut de metadades separat;
no s'ha presentat com una nova execució de la prova de portabilitat.

## Restauració completa i assaig incremental

La còpia descartable executa MySQL 8.0.40 local, amb xarxa desactivada,
socket privat, procés propi i perfil vinculat a servidor/UUID i esquemes
LAB. No s'ha connectat a `web_dev`, `gestio_dev`, `intra_dev`, `sif_dev`
ni producció.

| Canal | Taules inicials | Files inicials | Files després del lot 335 |
| --- | ---: | ---: | ---: |
| WEB | 90 | 511.728 | 512.063 |
| GESTIO | 14 | 231.271 | 231.271 |
| INTRA | 17 | 2.633 | 2.633 |
| SIF | 169 | 1.168.712 | 1.172.333 |
| Total | 290 | 1.914.344 | 1.918.300 |

La restauració ha verificat totes les files i zero orfes físics. Els dos
intents previs fallits de preparació de la fixture es conserven amb el
seu diagnòstic: no es compten com PASS ni s'han resolt fent DROP o reset.

L'assaig 335 ha acabat amb **sortida 0 real**: 335 imports i 335 replays amb
el servei UC011, 335 vincles documentals pels cinc plans existents i lectura
final de tots els plans després d'aplicar-los. El catàleg final d'aquesta
fase té 291 taules per la protecció de coexistència 149. Preservació completa
de les files inicials, 226 FK amb zero orfes, comptadors/cadena idèntics i
files financeres conservades. El permís 65 s'ha mantingut acotat i s'ha
validat abans de caducar; no s'ha ampliat als 39 documents.

| Rebut privat de la fase | SHA-256 |
| --- | --- |
| Restauració íntegra | `d4241aac023e847ce5933556a1950dd0d2c018660d1775de5d23f773edd0ed35` |
| Resultat natiu 335 | `101df899d2e1ba2a0a71a78daca99cf597fd9e99fb4a9e16928373c5ad5189d5` |
| Qualificació d'execució i sortida | `f540d777e72790fc9da08a58888d735d0242f4004049d9a210ceefeaac1366d8` |

## Els 39 residuals i el tancament de dependències

| Fase real | Imports / replays | Context i rebut privat |
| --- | --- | --- |
| Set documents ordinaris | 7/7 | C46 congelat; `10512e7ef2079ff359c8feb4d34eb6e696886de6fe3eabb7df48ec99d64f9fdc` |
| Vint-i-quatre documents ordinaris | 24/24 | R3; `ad7597891fd876ef9310b827d3dce6512259411cffa23dfa7e936fcb609a5c67` |
| Vuit documents amb permís finit | 8/8 | R3; `1be323e2fa51492ffa2f496143b69dfff4a0b5d0cd6a2286c5bc06bbd8e94420` |

Les tres fases han acabat amb sortida 0, preservació de les quatre BD i
comptadors/cadena intactes. La fase finita acredita també els vuit rebutjos
ordinaris previs i l'absència de nova cobertura operativa UC004. Amb el
lot 335 són 374 documents importats i 374 replays reals. El pont 33 i les
anotacions tenen els seus rebuts posteriors separats, detallats més avall.

El primer intent 7 es va aturar abans dels imports perquè la fixture
protegia dues capçaleres amb una sola línia. El dump original segellat
contenia la segona línia antiga, que s'ha recuperat literalment; el nou
component compara exactament les cinc taules protegides. Només canvien
metadades de prova: helper, imports i codi de negoci són idèntics. El primer
FAIL, l'extracció acreditada i el PASS de repetició es conserven separats.

L'intent 9 es va aturar durant el primer dry-run perquè `DecimalAmount`,
existent al repositori complet, faltava al context selectiu 942. La clausura
acotada de 46 fitxers ha identificat vuit dependències canòniques omeses.
Ja figuraven al manifest PAY i s'han verificat contra els blobs de l'arbre
públic de #1410. El context R4 les incorpora amb els bytes originals:
950 fonts, sense substituir APIs, canviar imports o afegir llibreries.
Una proposta intermèdia de canvi d'utilitat decimal no s'ha adoptat.

Els 31 tests pures anteriors utilitzaven la dependència del checkout complet;
no acreditaven la clausura 942. R4 ha superat 157 tests de font/comparador,
37 comprovacions reals d'API/autoload i els 31 tests públics originals dins
del context tancat, sense PDO o SQL. La preservació posterior al dry-run
fallit ha comparat les 1.918.636 files actuals, sense exclusions: intactes,
stored programs idèntics i zero anotacions creades.

| Rebut privat del tancament | SHA-256 |
| --- | --- |
| Context R4 de 950 fonts | `118d88873b9788943346df69960e3214532040f71cd0a799f50258e6efa328e0` |
| Qualificació agregada R4 sense BD | `eba31228fa759b0256cbd778c75e9ff2ec1796e3574cfb7dd7663cf5c70ee397` |
| Preservació completa després del dry-run 9 fallit | `38300fc760586e26a8a03faf8d4c50be07f070879ed283f8f93c7928f9ca57ec` |

Les fases superades mantenen el seu context C46/R3. No es reetiqueten com
execucions R4 ni es tornen a presentar com imports nous. La continuació
nativa 9→3→33→GLOBAL té rebuts i directoris nous.

## Resultat natiu final i exports

R5 corregeix l'ordre de claus JSON en les tres anotacions de llinatge:
els dos publishers i el lector reutilitzen el mateix còdec canònic existent.
Els repositoris genèrics, les polítiques i els artefactes de dades es
conserven. La regressió sobre R4 reprodueix el defecte real; R5 supera
157 proves de font/comparador, 96 comprovacions de llinatge i tres lints.

| Font qualificada del tram R5 | SHA-256 |
| --- | --- |
| Manifest de les 950 fonts R5 | `38661f266d22e58271f2724afe4f978c476d5868a9bb5bcd6cbf8f7d943b8fa2` |
| Perfil R5 `current91-c50` | `1dc9d45507712fb01729fc98a399a119ce511575b1e29b63c7dfbcdedb4e457d` |
| Qualificació R5 sense PDO/SQL | `52b12bc6fb54c79959cad641e43c59ee76681a1cc2fe7f2a3da746299e02c08e` |

Després de recuperar la connexió a l'entorn s'ha requalificat el mateix
procés/UUID i s'han comparat totes les files i programes emmagatzemats amb
el rebut posterior al rollback: estat intacte. La represa ha executat
només 3→33→GLOBAL, sense repetir els imports ni les nou anotacions vàlides.

| Fase final | Resultat real i SHA del rebut privat |
| --- | --- |
| Nou membres de duplicitat, R4 | Nou anotacions i nou replays; lectors FULL/MINIMAL i quatre BD preservades. `81c422a9fb18a684fe2f27271e6af2660d7f3c4bb1f491c41a43684b04fd013b` |
| Tres linatges, R5 | Apply i replay, control positiu real revertit i negatius causals; cap aresta o cos antic modificat. `605001942023c396f2a5c0d5a67644db15cd4ace2523158cf827ae92157b7d9b` |
| Pont documental 33, R5 | 33 vincles i materials dels 39 verificats abans/després; els 335 anteriors es conserven. `3ab0b86e0b1104a4eeef7c18d40d1eb785e31cc5170f64bc0376bde574bdb0ed` |
| Global SIF, R5 | 64.351 identitats exactes, zero absents/extres/duplicats; 374 materials i anotacions completes. Abast `COMPONENT_COVERAGE`. `36cc643e8aee9f63ccd3ad6fb073110fc2aee83addb71cc5be7b4e9e132ac8f5` |
| Preservació conjunta final | Les 290 taules i 1.914.344 files inicials intactes després de 374 documents, 368 vincles i 12 anotacions. `ce3b222f756f38e9194c07dffa5cb2a39d96bb196aebcbb626db8e86e99f6261` |
| Export de les quatre BD | Stock mysqldump, comprovacions postexport i sortida 0; 1.918.759 files / 291 taules. `15894a4aac124c79f6d59e9a0a41675b2616fafd92f9434ca1dfa1e1261a138b` |
| Manifest dels quatre exports finals | `900b1ccbc7df9c785cb0a8faff3d449fcc09aaedd67a221daa56e87e1a9bf518` |
| Portabilitat del tram R5 | Context 950 i actius finals exactes en namespace aïllat; 374 materials, 33 fonts JSON/ZIP i 39 inputs verificats sense PDO/SQL. `ea939f5259d68d4ac1688007ee7c75a682b477250958f32d65f119198803e514` |

| Canal final | Taules | Files |
| --- | ---: | ---: |
| WEB | 90 | 512.096 |
| GESTIO | 14 | 231.271 |
| INTRA | 17 | 2.633 |
| SIF | 170 | 1.172.759 |
| Total | 291 | 1.918.759 |

La preservació valida cada material i família nous abans d'excloure'ls de
la comparació amb les files antigues. Comprova 748 events d'import/reús i
12 anotacions a cada store, el ledger 149 natural, zero seeds i els
comptadors/cadena fiscals intactes. No afirma que els AUTO_INCREMENT
tècnics dels logs no hagin avançat durant les proves revertides; no s'han
resetat manualment. Nous moviments, drets, registres AEAT o cadena fiscal: zero.

Els dumps finals ometen triggers (`--skip-triggers`). El catàleg natiu
complementari conserva 26 triggers —8 de WEB i 18 de SIF— i zero rutines,
amb `ACTION_STATEMENT` i el context estructurat d'execució. El seu SHA és
`ce75699e2c07c7cda1551ea7061cce0c6afabf8912e5e8cd98b773ece04df26d`.
No és un export `SHOW CREATE` restaurable ni una instrucció per recrear-los
manualment. Els exports s'han fet sense escriptors concurrents; no es
presenta una transacció atòmica entre les quatre BD.

Només després dels quatre exports verificats s'ha aturat de manera
ordenada el servidor propi. Els 478 fitxers del seu datadir s'han arxivat i
verificat per SHA i permisos abans de retirar aquella còpia temporal.
Els originals aportats i les fonts canòniques es conserven.

## Continuació tècnica de font R7

R7 qualifica els mateixos 950 paths. Respecte de R5 només canvien quatre
fitxers tècnics: comparador, el seu test, el pin del builder i el perfil.
Tots els PHP, SQL i transformadors de files es conserven byte a byte.
El comparador reconeix les dues empremtes de metadades baseline ja
aprovades i comprova els valors del diccionari sense exigir-ne l'ordre de
claus. Conserva les comprovacions de dades i el conjunt tancat d'onze
metadades; no introdueix una normalització genèrica de diferències.

| Evidència de font actual R7 | Resultat i SHA-256 |
| --- | --- |
| Manifest de les 950 fonts | `d2e1dcd5600096f399088e77feac1080ffe437c31836ea6d649907c38ad26d04` |
| Perfil `current91-c50` | `8849d3bfc18edf7e7ddd4df5928fa363fc317aacffeba36680f331c7bc5f5d97` |
| Qualificació de font/comparador | 171 proves reals, 56,56 s; `0c02c832b48c721434940295dc991a24ba6997f39bfc253538f80ba31eb6d775`. Sense PDO/SQL. |
| Portabilitat offline R7 | Sortida 0, roots antics ocults, 950 fonts i 800 actius intactes; 374 materials, 33 fonts i 39 inputs verificats. `0f9b9ffff85e891154f5cdf1916fdd6b78b5744a981d276da30bac2cfbbe90f4`. |

Les natives continuen amb els seus contextos C46/R3/R4/R5. No s'han
reexecutat ni reetiquetat R7. L'assaig de fonts anterior tampoc acredita
la destinació o el hosting. La reproducció completa R7 té els rebuts
independents detallats a continuació; el postflight i el transport tenen
els seus controls separats.

## Preparació offline regenerada i verificació

El preparador canònic s'ha executat sobre els sis originals segellats, amb
owner 126b, `current91-c50` i el perfil R5 exacte
`1dc9d45507712fb01729fc98a399a119ce511575b1e29b63c7dfbcdedb4e457d`.
Ha acabat amb sortida real 0 i estat `PREPARED_NOT_APPLIED`: 861 fitxers
totals, incloent el report i 860 artefactes inventariats; 60 lots de dades
no fiscals, 3.075 files i 37 taules de destí. No s'ha fet cap connexió ni
aplicació de dades. El report conserva `all_target_data_migrated=false` i
`full_package_certified_complete=false`; no s'han convertit en PASS els
candidats genèrics ni les revisions històriques.

| Operació offline real | Resultat i SHA-256 del rebut privat |
| --- | --- |
| Preparació completa R5 | Sortida 0; 1.263,72 s, pic RSS 1.116.884 KiB. Mesura `c151b4494a1ce0a9ad2d832ab15034df7ee792dd00a4b7db9486b33cff5fe10a`; report `0026c97e885a0084ed6b88f96d9cd8120dc65bcd5737edc40304c32440303850`. |
| `verify-package` R5 | Sortida 0; 3,63 s. Mesura `cb9f87497ed7d50666266f7febc3e931c09599a9563114134565eecbd90ecce2`, contra el report i perfil fixats. |
| Comparació C43→R5 amb comparador R7 | Sortida 0, 15,26 s, pic RSS 90.668 KiB. Rebut canònic `5a58abec92f167b492fe98f23a50629bc596f266cd5c212cebca444b059ae453`; mesura `dcecaef314de23a3131064bab90da9c080028d981c743ca44cde865eff4ae826`. 860 artefactes: 849 byte exactes i 11 metadades validades. Preparat, checkout i perfil verificats: R5. |

La preparació genèrica amb owner 126b manté els 495 candidats/staging del
seu contracte. No aplica automàticament les decisions C50 ni autoritza
importar-los tots: els inputs operatius revisats són els 335+39, les seves
capacitats finites i el paquet documental 33. Els 121 SL continuen només a
GESTIO; sis vincles individuals WEB continuen ajornats i els rols absents
10/11/12/72 en quarantena. Les 17 equivalències documentals D i 14 versions
de factures protegides es conserven sense sobreescriptura.

## Reproducció completa nova R7

El preparador s'ha tornat a executar íntegrament amb el checkout R7,
perfil `8849d3bfc18edf7e7ddd4df5928fa363fc317aacffeba36680f331c7bc5f5d97`
i els sis originals segellats. No s'ha reutilitzat el preparat R5 ni s'han
reescrit les seves metadades. La preparació és `PREPARED_NOT_APPLIED`:
no autoritza SQL ni certifica totes les dades per si sola.

| Operació real R7 | Resultat i rebut privat |
| --- | --- |
| Prepare complet | Sortida 0; 927,55 s, pic RSS 1.115.876 KiB. Mesura `ccaf7b834e6420087f9b2e2b97509bee2425dfae7c106fff496b47b16132c85f`; report `fcd95d5ec556f482d2970fbc6822fd586f0df2c00b2bd0852e0af7a76df758b8`. |
| Verify canònic | Sortida 0; mesura `87566b8ac5da75a4a89ccde0c29e5d8d0c1609935284b607da35b32fc4db7932`, contra el report i perfil R7. |
| Comparació C43→R7 | Sortida 0; 41,18 s, pic RSS 90.704 KiB. Rebut `48e0ca656a97ee3734c8d5d81779f8b732a644dcd31472b9eca286fec505f816`; mesura `9fc02f61f4f14181d141d56e8f70062d2c8efbced18e04a17ede85285c5f2e83`. |
| Contrast C46/R7 per base C43 comuna | Sortida 0; 849 artefactes exactes i 11 metadades validades separadament contra C43. Rebut `e8626c09046b2c3b011d6b6ebc6cc178aa10caa88d027918dc868cc23c237249`. |

El resultat conté 861 fitxers, 292.048.783 bytes i 860 artefactes inventariats;
60 lots, 3.075 files i 37 taules de destí. La càpsula privada preparada
conserva tots els bytes i directoris; el manifest i els rebuts de custòdia
permeten recuperar-la sense tornar a usar carpetes temporals retirades.
El report genèric manté les seves classificacions i exclusions; la
qualificació dels 335+39 i dels 33 vincles és la dels paquets canònics
revisats, no una ampliació automàtica als 495 candidats.

## Postflight final offline de les quatre BD

S'ha executat el CLI canònic R7 en `--mode postflight --scope all`, amb
`preserve-legacy`, el manifest final de quatre exports
`900b1ccbc7df9c785cb0a8faff3d449fcc09aaedd67a221daa56e87e1a9bf518`
i el tall INTRA fix `2026-11-05 18:47:30`. Ha verificat les 950 fonts abans
d'executar-se: sortida real 2, 969,467 s i pic RSS de 1.751.944 KiB.
L'estat és `POSTFLIGHT_PREPARED_REVIEW_REQUIRED`, vàlid en REVIEW.
No s'ha forçat un PASS ni s'ha reescrit el resultat canònic.

| Resultat real | Abast i recompte |
| --- | --- |
| Còpies no fiscals projectades | 497.727 files d'origen i destí coincidents; zero absents, divergents, extres o files de revisió. Inclou les projeccions INTRA amb PASSWORD/VALOR inerts aprovats. |
| GESTIO administratiu | 64.472 files: 64.441 literals exactes, 31 diferències conegudes —17 àlies D i 14 protegides—, zero absents/extres/ambigües. Comparació dels 24 camps originals, sense UPDATE ni certificació fiscal nova. |
| Referències acadèmiques | Delta 0 en totes les mètriques contrastades. Les anomalies prèvies continuen identificades; no s'infereixen drets o FK físiques. |
| SIF/WEB | 64.351 parells SIF i 64.345 WEB; 64.345 coincidències, sis vincles WEB ajornats aprovats. Zero UUID WEB absent a SIF, zero parells duplicats i zero referències explícites d'inscripció òrfenes en l'abast analitzat. |
| INTRA temporal | Tots els recomptes iguals a l'origen: una entitat sense grup, una sense candidat actiu, un solapament estricte i 79 contactes de límit inclusiu. Cap canvi d'història. |
| Preservació WEB existent | PASS de dues taules: `estat` amb zero files i `web_sif_resource_link` amb 118.484 files originals exactes. No cobreix totes les taules WEB. |
| Preservació SIF existent | 79 taules inventariades, 78 comparades; 74 PASS i cinc REVIEW. Els agregats de coincidències, absents, divergents i extres continuen NULL, `comparison_counts_complete=false` i `current_original_column_values_checked=false`. |
| RBAC estricte | REVIEW amb resum i absents NULL; no s'han convertit els desconeguts en zero ni s'ha substituït el resultat estricte per l'abast parcial. |

Les cinc REVIEW SIF són concretes. `commercial_operation_party` conserva
118.484 files i PK `ID`, però l'eina omet la comparació perquè `NIF_CIF`
ha passat de `varchar(20)` a `varchar(30)`. `operational_event` i
`sif_audit_event` conserven totes les files antigues amb zero absents o
divergències i 760 files noves cadascun: les 748 d'import/reús i 12
anotacions ja verificades nativament. `sif_declaration` —zero files— i
`sif_version_state` —una fila— tenen valors originals coincidents, però
l'eina no accepta automàticament l'estat canònic de normalització UC010.
La revisió genèrica es conserva també quan hi ha evidència complementària.

### Complement existent de les 13 columnes de party

S'han tornat a verificar els 22 testimonis existents de la cadena
font SIF→C20→C41→fixture completa C50→preservació combinada→exports finals.
El complement acredita només les 118.484 files de `commercial_operation_party`,
les 13 columnes originals i 1.540.292 cel·les: cap fila exclosa, mateixa PK
`ID` en ordre complet i mateixa empremta tipada. Inclou els literals NIF,
NULL i JSON; no accepta trim, canvi de caixa, padding o coerció numèrica.
Són proves existents de files completes, sense una nova comparació dels dumps.

L'única diferència de metadades de columna és `NIF_CIF varchar(20)` →
`varchar(30)`, capacitat prevista per la migració canònica UC087; la resta
de metadades és idèntica i no hi ha reescriptura de files. El complement no
qualifica l'execució d'aquella ruta estructural, el límit de prefix o el
ledger C20. No canvia la REVIEW genèrica, els NULL ni el seu
`original_cells_preserved=false`; la preservació de files és una prova
separada acotada a aquesta taula, sense inferència de correcció fiscal global.

### Complement actual de rols coneguts

L'analitzador canònic existent s'ha executat realment sobre el snapshot
RBAC exacte d'aquest postflight, només JSON i amb sortida 0. L'abast aprovat
per EXEC40 conserva 13 rols, 32 usuaris, 109 apartats i 44 funcionalitats.
Les relacions esperades i existents coincideixen: 54 d'usuari/rol, 596
permisos d'apartat i 87 associacions READ de navegació; zero absents,
grants injustificats o grants als rols desconeguts. Les referències als
rols absents 10/11/12/72 continuen en quarantena, sense crear-ne definicions.
No s'infereixen WRITE/APPROVE/ADMIN ni es canvien els camps ACL originals.

El flag `function_read_semantics_approved` del report de l'eina es conserva
`false`: el CLI només l'activa quan emet SQL, cosa que aquest complement
de lectura no ha demanat. L'aprovació externa documentada a EXEC40 no es
fabrica dins del report. El resultat genèric estricte continua REVIEW/NULL;
el complement acredita l'abast de rols coneguts amb quarantena aprovada,
sense concedir permisos o substituir l'autoritzador runtime.

| Rebut privat final | SHA-256 |
| --- | --- |
| Report postflight complet | `2ff070fbb51d8a934dd99ada2473b0a046c2ff5e1c327de209dde2ab45548da7` |
| Execució real del postflight | `4f3035d2c5f108f149222e899be7a395c13e0ff8c98e4d790bbfa926086ad661` |
| Complement existent party 13 | `05b23ac98a748222c7f14439c1f4a549bdffb09422a73df36fae84250b3d2ac7` |
| Complement RBAC actual conegut | `83558c841fe1cf81f40cbc2c2d408b693d8ca74b463bdda7cb6a9f67dc2ede53` |

El postflight no ha fet connexions, SQL, GRANT/REVOKE, canvis de polítiques,
fonts o dades. No recull FK físiques en directe: els recomptes globals
d'orfes físics i les certificacions de schema/destí continuen desconeguts.
Els zero orfes de l'assaig natiu conserven el seu abast separat de LAB.
`application_allowed`, `ready_for_cutover`, `full_package_certified_complete`
i `fiscal_import_authorized` es mantenen `false`.

## Abast qualificat i controls del traspàs posterior

La preparació reproduïble R7 i el postflight final anterior estan acreditats
en els seus àmbits, amb les revisions i exclusions explícites. Els intents
fallits i la comparació intermèdia R5 amb eina R7 es conserven separats,
sense reetiquetar-los com a PASS de la font actual.

El transport, el roundtrip i l'assaig del paquet extret s'acrediten amb
manifest i rebuts externs després de congelar aquests documents. No hi
apareixen SHA del mateix ZIP, rebuts creats després d'empaquetar ni commits
futurs. L'acceptació del lliurament exigeix consultar aquells segells;
els resultats de domini no són una autocertificació del transport.

Les 64.351 identitats esperades provenen de 64.472 factures originals menys
121 SL excloses de SIF. La presència d'aquest conjunt no acredita per si
sola el material dels 63.977 documents preexistents. El reconciliador antic
retorna `CLAIM_BACKFILL` o `LINKED_REQUIRES_MATERIAL_REVIEW`; el postflight
C46 indica `not_an_invoice_material_reconciliation=true`. Les 31 diferències
administratives GESTIO —17 àlies D i 14 protegides— no certifiquen la resta
de cossos SIF. Per això s'ha executat un contrast addicional offline amb
els originals segellats: 66,499 segons, 154.652 KiB de RSS, límit real de 200 MiB,
sense PDO, SQL o extracció completa dels dumps.

| Camp inicial verificable | Resultat sobre 63.977 identitats |
| --- | --- |
| NIF, nom, adreça, CP, població, indicador electrònic i procedència | 63.977 exactes per camp. |
| Línia documental | Una línia per document; 63.977 SOURCE_ID exactes. |
| Total i suma de línies | 63.976 imports iguals numèricament i una diferència coneguda. |
| Dia d'emissió i grup documental | 63.975 iguals i dues diferències en cadascun dels dos camps. |
| Número i sèrie | 63.960 iguals i 17 àlies D ja documentats. |
| Ordre | 63.958 iguals i 19 diferències dins dels conjunts documentats. |
| Dia de pagament documental | 63.936 iguals, 36 NULL iguals, un origen invàlid/absent no verificable i quatre destinacions absents/invàlides. No és prova de cobrament bancari. |

Els 30 registres de diferència/no verificabilitat corresponen a 29 identitats:
totes dins dels 17 àlies D i 12 dels 14 casos protegits, **zero casos nous fora
d'aquests conjunts**. Els dos protegits restants es conserven al dossier;
els camps GESTIO que en motiven la protecció no tenen un mapatge directe
en aquest contrast. No s'han eliminat ni dispensat casos del còmput.

S'ha comprovat amb rebuts específics la continuïtat del dump SIF inicial
fins a la fixture C41 per les quatre taules fiscals comparades: 63.977
capçaleres, 63.977 línies, 77.390 relacions i 145 arestes rectificatives.
La preservació completa nativa 335 acredita separadament el pas posterior.
El rebut general C46 que només cobria 79 altres taules no s'ha reutilitzat
com si acredités aquestes quatre.

Els 298 UUID antics referenciats pels pares de les 293 R i els nou nodes dels tres llinatges s'han contrastat amb les 63.977 identitats inicials: cadascun té una única coincidència i l'ID d'origen correcte, sense dependre dels UUID nous generats al LAB. Rebut `b7ecffdec9a15c1866efaa661d5191187efe4ca40737cf5d401befb0e36c104b`.

| Rebut privat addicional | SHA-256 |
| --- | --- |
| Contrast de camps inicials 63.977 | `21b9b4ee30cd8e273c8bb635d2b9c9ea49dd568f8256e44f198e2dc70470d56e` |
| Continuïtat de les quatre taules fins C41 | `07f7336fffe9784c4077f8a56156d5bb68110933bb12ddff548d2f6974f3aca9` |

El contrast no infereix motiu o mode rectificatiu, desglossament d'IVA,
NIF de l'emissor ni equivalència semàntica de descripcions si l'original
no ho acredita. Aquests camps són no verificables amb les 24 columnes
antigues; no es presenta un PASS universal de material fiscal.

La **preparació reproduïble C50 està qualificada per a aquest abast**.
El tall de dades correspon als fitxers aportats i segellats.
Es mantenen els 121 SL només a GESTIO, els sis vincles WEB ajornats i les
31 diferències administratives conegudes protegides. No s'ha recertificat
tot el material fiscal antic ni s'han omplert artificialment les taules
operatives sense font acreditada.

El traspàs posterior requereix fonts i perfils DEV actuals, el procediment
revisat del guard superior a 14 —finestra fixa, sense lliscar en reexecutar—,
comprovacions de CI i validació dels propietaris i del hosting. Preparació,
integració a main, aplicació real i hosting són estats independents.
Cap resultat d'aquest document autoritza moviments, devolucions, reemissió,
hashes fiscals, AEAT, desplegament o merge.
