# C51 — via d’aplicació, proves i reproducció

**Data:** 06/11/2026, Europe/Madrid. **PR responsable:** #1410.
**Abast acreditat:** fonts/unitats, preparació/verificació/comparació completes
CODE-R3 i contrast de base comuna C43; assaig estructural MySQL amb els seus
contextos CODE-R1/R2 preservats. No es reetiqueten les execucions natives com
a CODE-R3 ni els reports anteriors com a reproduccions noves. **Aplicació a DEV: NO.**
L’excepció de substitucions DEV continua PENDENT D’APROVACIÓ EXPLÍCITA; no
es dedueix autoritat de les proves o de l’existència del codi.

La [guia d’aplicació C51](../07-operacio-i-desplegaments/GUIA-MIGRACIO-4BD-C51-APLICACIO-2026-11-06.md)
conté el procediment ordenat i els CLI reals per a les quatre BD, amb càrrega
inicial, comprovació del destí, represa i delta posterior. La
[decisió EXEC51](../../00-control/01-governanca/EXEC-MIGRACIO-APLICACIO-DEV-ACOTADA-2026-11-06-51.md)
conserva la frontera entre preparar la via i aprovar la substitució concreta
de cinc noms de trigger i dos noms de CHECK a DEV.

## Què ha canviat respecte de C50

La via nova usa el mateix `MigrationRunner`, lock, ledger i 149 SQL canònics,
sense seeds ni registres manuals. `--dev-transition-review` produeix una
revisió física i una proposta de permís pendent. L’aplicació exigeix permís
extern aprovat, binding íntegre de pla/servidor/esquema/fonts i escriptors
aturats. La via ordinària superior a14 continua LAB-only; no s’ha retirat
el seu bloqueig ni s’han reescrit reports per presentar-la autoritzada.

La política només pot cobrir les substitucions exactes existents. No admet
DROP TABLE/DATABASE, TRUNCATE, dades esborrades, canvis de factures històriques,
seeds, nous diners/drets, AEAT, hashes fiscals, activació fiscal o merge.
Les 149 fonts SQL i les fonts GESTIO originals es conserven. Les dades i
materials C50 es reutilitzen amb els seus bytes i polítiques, sense substituir
l’importador UC011 propietari.

## Contrast acotat amb main actual i consumidors d’inscripció

El contrast de lectura té rebut
`829c90b1fe8b440ae98ac49ac11e2d58e7cabbe72571f31c9d0f48e9cf170460`.
Observa `main` a `6d933351c8745f2979aef08ae95202b06d59f3d2` i conclou
`NO_ADDITIONAL_SCHEMA_CHANGE_IDENTIFIED_IN_REVIEWED_SCOPE`. No és una auditoria
universal de tots els commits o fitxers posteriors.

| Àmbit observat | Evidència i límit |
| --- | --- |
| Migracions SIF | Els 145 SQL de main coincideixen byte per byte amb els corresponents de C51; la branca revisada afegeix 4 fonts, total 149. No s’han copiat canvis de main per inferència ni substituït fonts canòniques. |
| Base de dades SIF a main | Nou blobs es mantenen iguals que el baseline `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. Les ampliacions dels guards C51 tenen propietat i qualificació separades; no s’afirma que ja siguin a main. |
| CURS, `web/public/ajax/enviarInscripcio.php` | Coincideixen les línies literals SQL revisades: 13 SELECT i 3 INSERT. Els canvis observats són buffers/diagnòstics i binding de TELEFON de numèric a string sobre VARCHAR(20) existent; no evidencien una columna nova pendent. No és prova funcional del flux. |
| PACK, `web/public/ajax/enviarInscripcioPack.php` | Coincideixen les línies literals SQL revisades: 11 SELECT i 3 INSERT. Els canvis observats afecten diagnòstics i ruta de pagament; no evidencien canvi d’esquema en aquest àmbit. No s’ha executat el flux ni un cobrament. |

Les quatre fonts addicionals revisades són:

- `2026_10_29_000001_reconcile_existing_dashboard_checks.sql`;
- `2026_10_30_000001_widen_uc090_reviewer_action_code.sql`;
- `2026_10_30_000002_reconcile_registered_baseline_checks.sql`;
- `2026_11_04_000001_add_historical_invoice_coexistence_hold.sql`.

El rebut compara un àmbit concret, no els 314 commits o els 300 fitxers d’un
contrast truncat més ampli. Igualtat de literals SQL no prova tota la lògica
del consumidor, permisos, configuració, hosting o acceptació dels usuaris.
No autoritza merge, desplegament o sobreescriure main. Els seeds observats
es conserven, sense executar-los ni inferir-ne readiness real.

## Contextos de fonts i rebuts

El perfil actual CODE-R3 és `current91-c51`, SHA
`e6d5d88bfcd755f2b673a4020c4f80a1db27bee4f09a5f7bf5ab5eaeee5d6302`.
El perfil CODE-R2 `693b7ecbfcb5ce8005c1042f0fe5a319d38ed9eee8b17538693f5f66a4700246`
identifica els seus rebuts de preparació, verificació i fallada de comparació;
no es reetiqueten amb el perfil nou. El perfil R1 anterior `af97606c78f466692497eaa5ed1420ec677b2fbe41cce3cc7850d359daef2be1`
i els seus rebuts es conserven com a antecedents, mai es reetiqueten com a R2.
El perfil C50 original continua immutable.

| Prova | Resultat real | SHA-256 del rebut privat |
| --- | --- | --- |
| Sis suites de fonts CODE-R3 | 202 casos reportats, 187 executats correctament i 15 salts condicionals C50-only; 36,07s; cap SQL o connexió | `df63f843d39da07f2d1783f6fdebd309101a8a83ba509e7c902596499df2d163` |
| Comparador amb tercer pin finit C51 | 83 proves, sortida 0 en 13,21s, sis regressions noves; llistes C50 i altres perfils no ampliades; unitari sense SQL | `956a6130539a243140df81f79d0d095c5b9cefb746da0feebb155a49e2db3ada` |
| Sis suites de fonts CODE-R2 | 196 casos reportats, 181 executats correctament i 15 salts condicionals C50-only; cap connexió ni SQL | `e375e537ca1aaa7d832a6dbd16882f5966f969039eeb6ec8eda92bdfc548733e` |
| PHP CODE-R2 | 11 lints correctes; 599 comprovacions amb sortides reals 0: 52 de política pura sense PDO i 547 de quatre suites existents amb dobles PDO sintètics | `6b570149b1d7fb545328596a73b0d7392d9f085e207dec73f3848645f73de114` |
| Assaig MySQL natiu de prefix 90 i149, amb contextos R1/R2 separats | Resultat PASS del conjunt qualificat, 197,58s per al controlador R2 i 10 etapes amb sortides esperades verificades; no és una primera aplicació R2 des de 58 | `21365311d757914cfd454139faab894d6a9fd971f714481e54e04f3451fcc946` |
| Prova del fixture natiu | 95 projeccions de columnes originals i 324.032 files originals carregades; fixture parcial explícit | `0a95a4fc130fa895131010f0a8dec5f342b6e9e10069138aa2ef4915f4ea9c30` |
| Preservació final del fixture | Les columnes/fileres originals carregades,58 registres de baseline i 149 registres complets del ledger romanen íntegres en els replays R2 | `ecd552b8d15c3860eb12ba799f7e9fe9d7ef75276c1943603a0fa95c62835a13` |

El qualificador final de recomptes i efectes del fixture té rebut
`3c31f6c19daeba24173d697b2dba03e8f225de16c99b8ef6ffb0edcee6db66a3`
i resultat real PASS amb sortida 0. Compta 170 taules i 388.100 files finals:
324.032 originals carregades +63.977 files tècniques d’identitat +91 files
naturals noves del ledger. Seeds0 i hold0. Les altres taules operatives o
fiscals tenen zero files en **aquest fixture**; no és un recompte del SIF
original complet ni del hosting. Les 215 FK físiques s’han contrastat i no
hi ha orfes nous respecte del fixture inicial; els pares originals no
carregats es mantenen identificats com a límit de la càrrega parcial.

Les 547 comprovacions unitàries es distribueixen en pla estructural (14),
prefix (315), UC010 (209) i coexistència CLI (9). No es confonen els seus
dobles PDO amb una instància real MySQL. Tampoc es compten com a PASS els
15 casos saltats. El rebut R1 de sis suites `8e5f148bac74dc6b8052123b490d0f9eef3a50be673d215b0c85522d4ba9e511`
i el de 547 comprovacions `34d158aeccf7a7123fe31bcc07951719b020cd270ba4c163ca09ac0ff6711a31`
són antecedents amb fonts anteriors.

## Què s’ha executat realment en MySQL

Tot l’assaig s’ha fet sobre un esquema propi `migration_lab_*`, sense xarxa,
amb identitat del procés/servidor qualificada. No s’ha creat un esquema amb
nom `sif_dev` per simular una autorització real i no s’ha connectat a DEV.
Les autoritzacions utilitzades a la prova són de laboratori, vinculades a
cada revisió real; no són permisos de l’operador per a un destí real.

En R1 es va fer la primera aplicació dels 90 passos pendents sobre el baseline 58,
la seva repetició, la creació canònica 149 i la repetició 149. Els registres nous
només els va escriure el runner després de les postcondicions. També es van
conservar proves de rebuig i d’interrupció efectiva després d’un DDL abans
del registre, amb la seva recuperació pels vectors exactes.

La repetició del prefix 90 després de registrar149 va fallar realment amb
sortida 2. El controlador i la fallada es conserven amb rebut
`f68952cb5f9a4941ef81c09aeeb59a75fba83abc1f34237978620600c7335f99`;
no es converteixen en PASS. El problema era la comptabilització posicional
del successor 149 reconegut, que feia incoherent la revisió posterior del
prefix encara que el ledger fos correcte.

La correcció R2 modifica només `MigrationRunner.php` en aquell còmput; el
fitxer passa del SHA `2e4b0fc79cb248d7b2bd02d1aad9f4dff025625c713dab094e2a191bcbcd1a2f`
a `97028bec5b6c4f4b4e68ec8d6fe3b88af45e027bd53e769b8121b786e72dc3f0`.
No canvia el SQL, cap transformació de dades o la política d’aprovació.
L’assaig R2 utilitza una revisió i un permís LAB nous: un permís R1 no pot
silenciosament autoritzar el codi nou.

Les deu etapes R2 acrediten:

- Ruta ordinària DEV 90 rebutjada abans de PDO, sense connexió.
- Revisió física nova amb sortida 1, ledger 149 inalterat i zero DDL/DML.
- Permís R1 contra revisió R2 rebutjat abans de PDO.
- Revisió i permís R1 coherents entre si però antics rebutjats abans de qualsevol escriptura.
- Dues repeticions reals 90 per la via explícita R2, amb sortida 0.
- Revisió ordinària LAB i repetició ordinària LAB 90 correctes.
- Revisió 149 ja registrada i repetició 149 correctes.

En totes les etapes R2 els comptadors natius observats d’ALTER/CREATE/DROP,
INSERT/UPDATE/DELETE/REPLACE, TRUNCATE i GRANT/REVOKE mantenen delta 0. El
ledger continua amb 149 files, zero files de seeds i hold de coexistència
inactiu. No s’ha activat el circuit fiscal ni fet cap operació de diners.

## Diagnòstic SELECT-only compatible amb phpMyAdmin

El fitxer
[2026_11_06_sif_estructura_dest_readonly.sql](../05-bases-de-dades/diagnostics/2026_11_06_sif_estructura_dest_readonly.sql)
conté set SELECT sobre variables de servidor/sessió i `information_schema`.
La seva font té 4309 bytes i SHA
`31c7e47f78fa19e3fc9865872c42826c660f63b166adf232cb1a11debbd32bc5`.
No conté USE/SET/DML/DDL/CALL ni llegeix files de factures, persones o ledger.

Les set sentències de la font s’han executat al MySQL propi aïllat, amb
sortida 0 i zero warnings. Els resultats tenen respectivament 1, 1, 6, 4, 1, 5 i 2
files de metadades en aquell fixture. Rebut:
`5997429a893dca00ffaa5d2e24a768900a7dcf2a64c66906ca6b63664df13b69`.
Un primer error de l’adaptador privat comparava un tuple buit amb una llista
buida; es conserva i només es va corregir l’helper de validació. No era un
error del SQL ni es va modificar la font per fer-lo passar.

Aquest resultat acredita sintaxi i límits de lectura del fitxer, no la
visibilitat de metadades del compte real, els 149 registres del ledger, dades
de governança buides o readiness de DEV. Cal seleccionar la BD a la interfície
abans d’executar el diagnòstic; la font no canvia l’esquema seleccionat.
La lectura d’un operador autoritzat no autoritza l’agent del xat a connectar
al servidor real.

## Límits de preservació d’aquest assaig

`full_original_SIF_data_restored=false` i
`original_snapshot_triggers_restored=false` són límits reals del fixture.
S’han preservat totes les 324.032 files carregades i les projeccions de les
95 taules originals incloses, però no s’hi ha restaurat tot el contingut de
la BD SIF original ni els triggers originals del dump. Les definicions
canòniques creades/substituïdes durant l’assaig sí han passat els guards de
cada transició. Això no es presenta com una prova de preservació de tots
els programes originals.

Els 58 registres inicials conserven tots els seus camps, inclòs APPLIED_AT;
no s’han reescrit per encaixar la migració. Els 149 registres finals continuen
idèntics durant els replays R2. La primera aplicació DDL va executar R1:
R2 acredita la correcció posterior i els replays, no una nova primera
aplicació de les 90 fonts des del baseline 58.

La preservació històrica C50 sobre 1.914.344 files originals i tots els
programes carregats continua documentada a
[MIGRACIO-C50-REPRODUCCIO-I-ASSAIG-2026-11-05.md](MIGRACIO-C50-REPRODUCCIO-I-ASSAIG-2026-11-05.md).
Conserva els seus contextos C46/R3/R4/R5, separats del nou assaig estructural.
No se’n transfereix el PASS al codi R2 ni es declara una nova migració real.

## Reproducció completa i transport

La regeneració completa CODE-R2 s’ha executat realment amb el perfil
`693b7ecbfcb5ce8005c1042f0fe5a319d38ed9eee8b17538693f5f66a4700246`:

| Fase | Resultat real | SHA-256 del rebut privat |
| --- | --- | --- |
| Preflight offline | Sortida 0, 56,54s; sense SQL ni connexions | `5a6b36fcdd2ffcbadf33f320213a05944419aacd487fe6cd17f5754eec1ec5a6` |
| Preparació completa scope=all | Sortida 0, 615,17s; pic RSS 1.115.588 KiB; stderr buit | `985c6202c6e6c31d09c2d23c3ad5c0c466732dc7366523aeaebf782c31952319` |
| Verificador del preparat | Sortida 0, 3,83s; pic RSS 31.200 KiB; vinculat al report nou R2 | `4521d06b232a1b87de7a11ffd085e9db8a16848da0be81031171392a67eec556` |
| Clausura dels 67 inputs ordinaris | 64 JSON +3 JSONL, total 720.785 bytes; tots els hashes reals coincideixen amb el report nou | `e5ab3887b77cea8959a93c3399e6091f3561f8689197305245f5c6ab8792af2e` |
| Comparació canònica R2 | Fallada real, sortida 2 en 10,97s; `BASELINE_OUTSIDE_ALLOWED_TIMESTAMP` | `f9b2f3e4e9e9076af50b9ab84c51583ea168846007f561af9772ac79a9d71cfc` |

El report nou té SHA
`4f124347155aa4f67f69f5a4c2f839c5f3ee436920724c7573290e26dfce425f`.
El directori generat conté 861 fitxers amb 292.060.709 bytes, incloent el report
final; l’inventari del report cobreix 860 artefactes. Es preparen 60 lots,
3.075 files i 37 destins. No s’ha executat cap connexió ni migració de dades.
Els flags `all_target_data_migrated=false`,
`full_package_certified_complete=false` i `application_allowed=false` són
els del producte de preparació i es preserven; no es canvien per anunciar
una migració al servidor real.

La clausura67 qualifica un report ordinari nou, SHA
`5391fb5acf61328ca0509e08259c4023b44e01eb682e08f4c8e7fbb19a90d987`.
No es pressuposa el hash del report R7 ni es modifica l’índex d’entrades
immutable per adoptar-lo: el binding del report generat és extern i actual.
No es modifica cap valor o material dels 67 inputs i no s’invoca l’importador.

La comparació R2 ha fallat realment i queda `FAILED_STOP_REVIEW`. El
diagnòstic identifica tres pins de codi i el timestamp al baseline17; el
comparador anterior només reconeixia els dos pins de les transicions C50.
El tercer correspon a `Uc010MigrationSafetyGuard.php`, amb la implementació
C51 qualificada. Aquest diagnòstic explica un límit del comparador, però no
és una prova substitutiva de la comparació completa: el resultat R2 segueix
fallit i no s’aproven diferències addicionals de dades o de fitxers.

CODE-R3 incorpora una correcció limitada a aquell tercer pin C51 finit,
amb sis regressions noves que rebutgen canvis fora d’àmbit, fonts equivocades
i alteracions de camps protegits. El comparador passa 83 proves amb sortida 0;
les sis suites actuals de fonts passen 187 casos executats. No s’han ampliat
les llistes de C50 o altres perfils ni s’han canviat les 11 fonts PHP de R2
o els 149 SQL canònics. No s’editen el baseline o el report R2 per fer-los passar.

També es conserva un primer resultat unitari fallit, SHA
`7bb3e721943e07a1bd973cf4f8a7eb507777e90ac1544865cfa54d35c6132400`.
La correcció del fixture del rebind sisè C50 parteix del baseline C50 amb
dos pins i injecta només el rebind prohibit, mantenint la mateixa asserció
de rebuig. No és un fallback operacional ni una acceptació de canvis arbitraris.

El perfil nou i les proves unitàries no substitueixen una reproducció real.
A continuació s’acredita la reproducció nova CODE-R3, sense canviar el resultat
fallit R2. El transport i els rebuts C50 continuen com a antecedents immutables;
no es reetiqueten ni substitueixen els resultats actuals C51.

### Reproducció completa CODE-R3 acreditada

El handoff de les sis fases efectives té SHA
`7e5eeae4163fad6460e3ac0602aa902d194de923e25644c6a5c16aceddc1da1d`.
Totes acaben amb sortida real 0 i context operatiu revalidat, perfil
`e6d5d88bfcd755f2b673a4020c4f80a1db27bee4f09a5f7bf5ab5eaeee5d6302`.
No s’ha executat SQL ni obert cap connexió de BD en aquesta reproducció.

| Fase CODE-R3 | Resultat real | SHA-256 del rebut privat |
| --- | --- | --- |
| Preflight | Sortida 0, 51,86s; RSS 162.400 KiB | `8761ab96be8f984ac6acf2b6bb1c8560e96c91ba2633282b2edaa934f786b537` |
| Preparació completa | Sortida 0, 693,60s; RSS 1.117.080 KiB | `0915dd85d86c5770fd05ea652a6fc8037421366deae962ab4fcd70a82cdf16df` |
| Verificador del preparat | Sortida 0, 3,31s; RSS 31.096 KiB | `4b7f790a0e6e1808e4a61adffe2d1e6ebc1b49be654bb048a6f5369922122d2e` |
| Referència C43 restaurada i revalidada | Sortida 0, 3,07s; el rebut no declara una mesura RSS addicional | `c272e3fc9c5f7dd9dd1001604a5ea4cca082cb0a4b2e5a64ce23f4b71a9d8807` |
| Comparació canònica | Sortida 0, 19,81s; RSS 90.772 KiB | `83f037cf8049bea18f841c9f9bbaa51f29bed3a1aaa29a65e7bf051808f1b000` |
| Contrast de base comuna C43 | Sortida 0, 0,68s; el rebut no declara una mesura RSS addicional | `e6540b98c64d2c8b4ead4ec77e94d49aa8729b95b604bddf5bd5917a7dcb59f2` |

El report nou té SHA
`50a91ea376209b090d499e8af74eab98530159ac71f1a282013a7ef57b3a1e8b`:
861 fitxers /292.060.709 bytes, inclosos el report final i 860 artefactes
inventariats; 60 lots /3.075 files /37 destins. Els flags
`all_target_data_migrated=false`, `application_allowed=false` i
`full_package_certified_complete=false` continuen iguals. L’èxit de preparació
no es confon amb una migració real o readiness funcional.

La comparació canònica acabada té report SHA
`484f641f6e8bd0c145cd6e64751722addd0b0ed3b4edc5ead582c97efbd68e62`,
estat `CURRENT_C51_PROFILE_WITH_EXACT_BOUNDED_METADATA_DIFFERENCES`:
860 artefactes, 849 protegits byte exactes i 11 metadades acotades, amb 393
paths de clausura de codi revalidats. La comparació llegeix els productes
preparats i no torna a parsejar els dumps: això és feina de la preparació
anterior. Cap diferència de dades s’accepta per una normalització genèrica.
Els flags d’aplicació, dades migrades i readiness runtime del report són false.

El contrast separat C50/C51, report
`fa9909566f9829470c9958692a4174154f9fe31bc8cb6457d9818595efa619bf`,
usa la mateixa referència C43
`e9eb72bc6338bf6490e3a4b9d9fa39fe7f0e4030616a383eada0b2aea399187d`.
Comprova els 849 hashes protegits i els bytes C51 actuals, mantenint les 11
metadades de cada tall qualificades separadament contra C43. Es reutilitzen
el rebut C50 `48e0ca656a97ee3734c8d5d81779f8b732a644dcd31472b9eca286fec505f816`
i la seva càpsula ja verificada; no es reobren els artefactes C50 ni s’afirma
una comparació directa C50→C51 que l’eina no implementa.

La clausura dels 67 inputs ordinaris actuals té rebut
`7843eb3f5270d473db2cba7830506d3e98a40dbfd087a305ab06ccf93bf61915`:
64 JSON +3 JSONL, 720.785 bytes. El report ordinari nou té SHA
`5391fb5acf61328ca0509e08259c4023b44e01eb682e08f4c8e7fbb19a90d987`
i queda vinculat al nou report de preparació C51, sense modificar l’índex
immutable ni els valors/materials dels inputs. El productor no invoca
l’importador i no crea factures, diners o efectes fiscals.

### Documents i segell de transport

Aquests documents es congelen després dels rebuts tècnics anteriors. La
qualificació global de fitxers, el ZIP, la seva extracció, l’assaig sobre
el codi extret i la publicació/lliurament es vinculen mitjançant manifests i
rebuts externs proporcionats amb la versió final. Aquest dossier no dóna
per executada una fase futura de transport ni n’inclou el hash abans que
existeixi; tampoc incorpora el SHA futur del ZIP que contindrà el dossier.

Els dumps, deltes, plans de destí, permisos, materials personals i resultats
complets romanen en el lliurament privat. Aquest dossier només publica
recomptes i hashes de rebuts; no dades personals, credencials o paths privats.
El manifest exterior de la versió lliurada vincula els fitxers, la guia i
els rebuts. No s’incorporen hashes futurs del mateix ZIP dins dels documents
que el componen, per evitar un cicle de hash.

## Condicions abans d’aplicar al destí real

- Aprovació explícita de l’excepció general acotada d’EXEC51 i permís per a la revisió concreta; una proposta PENDING no escriu.
- Destins i perfils actuals, còpia de seguretat, escriptors aturats i prou temps de permís per a imports/replays.
- Les tretze fases de la guia, inclosos els plans de còpia, RBAC, readiness UC011 específica, coexistència65 i projeccions documentals.
- Reconciliació final de les quatre BD amb les dades preexistents, exclusions i revisions qualificades, seguida d’acceptació dels propietaris i del hosting.

Aquestes condicions no demanen classificacions fiscals noves sobre els 39
casos resolts. Una excepció estructural aprovada no autoritzaria l’agent a
fer SQL real, executar seeds, desplegar, activar serveis o fusionar `main`.
