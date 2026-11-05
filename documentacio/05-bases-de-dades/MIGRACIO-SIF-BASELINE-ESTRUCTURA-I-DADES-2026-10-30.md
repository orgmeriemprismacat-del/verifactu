# SIF — reconciliació del baseline i estat de la migració

**Tall21 conservat.** La [continuació22](MIGRACIO-GUARD-ORDINARI-I-POSTFLIGHT-PACK-2026-10-30.md) completa el guard ordinari89 i el diagnòstic comercial. Les proves21 conserven els seus bytes i abast.

Continuació21 de #1410, 30/10/2026, Europe/Madrid. Amplia la
[continuació20](MIGRACIO-SIF-TRANSICIONS-CHECK-I-COMPLECIO-ESTRUCTURA-2026-10-30.md)
amb l'auditoria física dels58 fitxers registrats i una reconciliació additiva.
[EXEC21](../../00-control/01-governanca/EXEC-MIGRACIO-RECONCILIACIO-BASELINE-CHECKS-LAB-2026-10-30-21.md)
conserva totes les prohibicions. No s'ha executat SQL a DEV o producció.

## Resultat i correcció d'enfocament

El ledger acredita fitxers registrats; no acredita que el dump en conservi tots
els efectes físics. El dump SIF té95 taules,1.391 columnes i **zero CHECKs**.
Executar els89 pendents de continuació20 arriba a147 registres i140 CHECKs,
però deixa52 CHECKs finals del baseline encara absents. Per això aquell tall
no era el final de la preparació estructural.

S'ha afegit el fitxer canònic
`2026_10_30_000002_reconcile_registered_baseline_checks.sql`, posterior a la
correcció de capacitat UC090. El pla actual és **148 fonts,58 inicialment
registrades i90 pendents**. Els146 SQL originals, el pla històric de88 i el
pla intermedi de89 conserven els seus bytes. Cap registre antic es modifica
ni es marca manualment com aplicat.

El preparador complet final ha acabat amb sortida0 en548,006s, sense cap
connexió:50 fonts runtime,33 contractes,79 evidències de classificació
(77 repositori i dues del propietari),15 referències,148 SQL i32 pins UC011
estables abans/després. Les3.075 candidates en60 lots per37 destins són
idèntiques als paquets C12/C19/C20. La classificació inicial95/903 conserva
zero bloquejos i tres revisions; les dues de DDL pendent descriuen el dump
inicial, no l'esquema final del laboratori. No es reescriu aquella fotografia
per donar per resoltes les dades o l'aplicació real.

La [matriu actual per als90 fitxers](MIGRACIO-SIF-EFECTES-90-PENDENTS-2026-10-30.md)
conserva la classificació literal de DROP/DML/triggers dels88 originals.
Inventariar un efecte no l'autoritza; la qualificació física del runner i la
revisió funcional de cada propietari són contractes diferents. Els65 routings
funcionals que la matriu no acredita es mantenen UNKNOWN, sense inventar-los.

El nou contracte conté53 CHECKs finals: un ja el produeix el pas1; els altres52
s'afegeixen al pas90, agrupats en19 ALTER TABLE atòmics. No afegeix DROP,
DML, triggers, seeds o circuits fiscals. Una taula pot requerir més d'un CHECK;
per això el nombre de sentències no equival al nombre de restriccions.

## Existent / construït aquí / justificació / acció necessària

| Existent | Construït aquí | Justificació | Acció necessària |
| --- | --- | --- | --- |
| MigrationRunner, lock i sif_schema_migration | Extensió delimitada a90 i guard del nou fitxer també al recorregut ordinari | Un sol propietari del registre; equivalència física abans de registrar | Usar el recorregut delimitat sense seeds; el recorregut ordinari conserva el seu contracte més ampli |
|58 registres i fonts originals | Auditoria de l'estructura física i dades del baseline | No assumir BD buida o esquema correcte pel ledger | Comparar l'estat actual abans d'una aplicació posterior |
| CHECKs declarats per31 fonts, amb68 ocurrències | Manifest dels53 noms finals, clàusules i últims productors | Deu successions fan incorrecte tornar a afegir totes les clàusules antigues | Afegir només l'absent final; divergent/no enforced/dades invàlides queda en revisió |
| Guards i pla privat de recuperació | Progrés90 vinculat al SHA de revisió per conjunt de noms i recompte | Evitar regressions o substituir un CHECK per un altre mantenint el recompte | Mateixa revisió en represa; preflight de totes les dades abans del primer ALTER |
| Parser de dumps i contractes del codi existent | Auditoria offline de dades de les58 fonts | Identificar UPDATE/INSERT històrics que el nou DDL no resol | Diagnòstic privat i handoff; no executar de nou aquests DML |
| Exportador de l'estructura i eines phpMyAdmin |53 consultes SELECT-only de preflight | Veure les files incompatibles sense un segon executor | Conservar resultats amb dades fora de Git; no és una autorització per consultar DEV |
| Preparador de quatre BD i lots existents | Pins actualitzats i integració del diagnòstic del baseline | Reproduir el lliurament amb les148 fonts i perfil UC011 seleccionat | Regenerar des de les sis fonts pinades i conservar el rebut privat |

## Diferències d'estructura comprovades

L'auditoria ampla reconstrueix el model de les58 fonts sense executar-les:
89 taules,1.335 columnes,89 PK,386 índexs explícits i132 FK. Contrasta noms,
tipus, nul·labilitat, defaults, EXTRA/generació, ordre relatiu, charset,
col·lació, claus i regles de FK amb el dump i els catàlegs natius.
Les sis taules restants del dump són cinc de dashboard i el ledger.

No s'ha trobat cap altra columna, PK, índex explícit o FK del baseline absent.
Es qualifiquen els canvis posteriors STATUS ACTIVE→APPROVED del pas12 i NIF
20→30 del58. Hi ha22 defaults de taula0900 conservats amb columnes Unicode
explícites, i set col·lacions de columna no especificades a la font d'una
taula interna: es documenten com a perfils compatibles, sense convertir-los.
Les58 fonts no creen triggers; no cal ampliar-ne les excepcions de substitució.

| Catàleg MySQL8.0.40 | Snapshot inicial | Després del89 | Assaig delimitat90 |
| --- | ---: | ---: | ---: |
| Taules |95|169|169|
| Columnes |1.391|2.220|2.220|
| Índexs diferents |440|669|669|
| Parts d'índex |632|966|966|
| FK |134|215|215|
| CHECK |0|140|192|

Els440 índexs inicials inclouen386 explícits,36 de suport a FK, un guard
d'identitat del pas2,16 de dashboard i el ledger. Un recompte agregat no
substitueix l'equivalència de cada definició. La columna90 procedeix de
l'assaig integrat del runner sobre una còpia147 preexistent; no és un resultat
del hosting. Conserva totes les cel·les i timestamps dels147 registres previs,
les dades i els140 CHECKs anteriors; només afegeix un registre canònic nou.

L'assaig provoca una interrupció després del primer ALTER i una altra després
de tot el DDL abans del registre. Reprèn amb la mateixa revisió original;
el darrer intent només registra90, sense repetir DDL. Replay: zero execucions
o preparacions d'INSERT, dos plans globals i postflight físic dels90 fitxers.
[Proves i límits](../05-proves-i-evidencies/MIGRACIO-SIF-BASELINE90-PROVES-I-LIMITS-2026-10-30.md)
i [evidència amb SHA](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation-baseline90-reconciliation-lab.json)
separen aquests resultats dels assajos amb bytes anteriors i dels fallits.

La CLI publicada ha executat plan90(sortida1 per contracte) i replay90
(sortida0, cap registre nou), amb totes les dades/metadades preservades.
L'assaig ordinari sobre el laboratori històric147 també crea els52 CHECK i
registra90 pel runner: preserva294.413 originals,63.977 claims i totes les
cel·les/timestamps anteriors. El test s'atura expressament després del registre
i abans de qualsevol SQL de seed; prova també el postflight del90 registrat.
**No s'afirma migrate() ordinari complet sense seeds**: el contracte general
d'aquell mètode inclou seeds. La via delimitada és la que en garanteix l'exclusió.

La prova ordinària parteix dels147 ja acreditats i qualifica exclusivament el
nou90 i el seu salt posterior. No qualifica l'aplicació ordinària del89 o la
recuperació sencera58→148 per aquella via. La recuperació preparada ha d'usar
el recorregut delimitat abans de qualsevol activació del runner ordinari;
després comparteixen els mateixos noms/SHA al ledger, sense adopció manual.

L'auditoria física independent final fa850 SELECT de metadades, cap escriptura
o lectura de files de negoci:53 CHECK del baseline exactes i enforced,
cap absent/divergent i cap altra diferència inexplicada. Les670 comprovacions
pures finals,48 casos natius dels dos guards,43 regressions Python del
preparador/compositor i els lint documentats tenen resultats separats.
Les repeticions dels controls purs no es sumen com a casos nous.

## Errors corregits i límits de les proves

La primera integració90 es va aturar abans de DDL perquè el guard de capacitat
encara exigia89 elements. Ara admet només el prefix89 o la seva extensió90
exacta, amb fonts pinades, i verifica també l'estat ja registrat90.
La revisió independent va detectar que descodificar repetidament les quotes
podia confondre una clàusula amb un literal acabat en backslash. Guard i CLI
d'auditoria descodifiquen una sola capa i rebutgen qualsevol resta, amb casos
negatius natius i purs executats.

El primer test ordinari90 va fallar pel comptador del mateix observador,
que comptava prepare i execute dues vegades. Es conserva com a FAIL; la prova
posterior sobre un altre laboratori147 acredita el comptador corregit i la
preservació completa. Un diagnòstic intermedi va veure CHECKs parcialment
afegits i va retornar REVIEW: es conserva aquesta observació transitòria.
Els PASS amb helpers antics continuen identificats pels seus SHA; els guards
actuals tenen proves noves. Cap error s'ha resolt alterant manualment el ledger.

## Dades preexistents i exclusions

La font SIF conté1.104.645 files en95 taules,26 amb dades. Les proves no es
presenten com una restauració integral d'aquest milió de files. El corpus
històric de294.413 files, el de131.414 files de fons/participants i el de
132.337 de la reconciliació tenen abasts diferenciats.

La prova nativa del nou guard conserva exactament12.930 moviments de fons,
118.484 participants i923 procedències, amb comparació tipada contra la font
i abans/després,53 predicats independents, replay sense DDL i sense ledger
simulat. Aquesta prova de component no acredita per si sola el registre
canònic ni els pares de FK no restaurats. L'increment integrat té un rebut separat.

El recompte complet de la font acredita que, de les19 taules del catàleg de
CHECK, només fons(12.930) i procedència(923) tenen dades: **13.853 files
pertinents**, íntegrament incloses a la fixture; les altres17 són buides al
dump. Les118.484 de participants són preservació addicional per al canvi58.
La cobertura es deriva del recompte de la font, sense assumir que aquestes
taules continuïn buides en una aplicació futura.

L'auditoria offline del DML registrat troba1.260 claims UC004 desitjats i ja
exactes per578 factures; cap claim absent, divergent o orfe dins aquest contracte.
Això no acredita emissió o cobrabilitat: les578 no són ISSUED/no tenen ordre
fiscal, dues no són sèrieA i vuit consten rectificades. No es creen registres fiscals.

El UPDATE històric de visibilitat selecciona SOURCE_TYPE=RECTIFICATIVA i
RELATION_TYPE=RECTIFIES: no selecciona cap de les77.390 relacions del dump.
Les145 relacions directes RECTIFIES reals tenen SOURCE_TYPE=FACTURA i
VISIBLE_ALUMNE=0. No hi ha145 correccions pendents que aquest paquet hagi d'inventar.
El graf té145 arestes per143 rectificatives, dues amb múltiples pares, sense
parelles duplicades, extrems orfes o cicles dins l'abast comprovat.
Hi ha135 rectificatives sense origen d'inscripció heretat acreditat: gate
UC011/UC044, sense inferir grants, identitats o vinculacions.

Es mantenen976 divergències copiables i tres de configuració. L'històric
administratiu de factures compara64.472 fonts amb64.407 destins:
64.376 iguals,65 absents i31 divergents. No s'han sobreescrit factures.
`gestio.intranet` resta exclosa: és la intranet antiga, aliena a aquest circuit.

## Dependències i procediment posterior

| Àmbit | Preparat aquí | Límit o propietari |
| --- | --- | --- |
| WEB/GESTIO/INTRA | Estructura, comparadors i lots no fiscals de les eines existents; preservació d'ID/IDPAG | Divergències i estat actual s'han de revisar abans d'aplicar; no executar SQL autònom i marcar després el ledger |
| Transformacions d'inscripcions, cursos, PACK i GRUP | Pla per taula/camp i scripts de derivació amb represa existents | Mateixa clau divergent en revisió; absència de dades no implica autorització d'inventar-les |
| SIF |148 fonts, guard físic i dades del baseline, recorregut delimitat1–90 | Proves locals, no certificació fiscal o funcional del hosting |
| UC011 #870 | Perfil126b pinat, handoff i revisions separades fins al HEADb73917d | Importació històrica i resolució d'identitat del propietari; no adopció automàtica del HEAD |
| UC044 | Diagnòstic de procedències i visibilitat |135 rectificatives sense origen acreditat requereixen evidència del propietari |
| INTRA/permisos | Exportador i preparació RBAC existents | Semàntica/grants/tall del propietari; cap autogrant |
| UC090 | Correccions de quatre codis d'acció i capacitat ACTION_CODE64; estructura | Cap devolució, saldo, SMTP, concessió o activació real |
| UC125/subscriptors | Consumidor i fonts relacionades auditats | Model CORREU/DATA sense DDL acreditat en les fonts revisades; no substituir-lo per consentiments SIF |

1. Llegir la revisió de l'encàrrec i el procediment consolidat; separar les
   decisions de dades pendents de l'execució tècnica.
2. Obtenir exports actuals amb custòdia privada. Executar el preparador offline
   i comprovar SHA, classificació, diagnòstics, plan90 i perfil UC011 seleccionat.
3. Revisar cada divergència i exclusió. Comprovar imports parcials, IDPAG i
   orfes sobre la còpia de treball, sense assumir que el destí és buit.
4. Reconstruir un laboratori descartable i provar també l'increment sobre una
   còpia preexistent, interrupció després de DDL, represa i replay. Únic runner
   i ledger; registre només després del postflight de tot el fitxer.
5. Qualificar lots no fiscals i handoffs propietaris amb les seves eines.
   No executar l'importador fiscal, seeds o permisos per completar un recompte.
6. Preparar el tall DEV com una aplicació posterior expressament autoritzada.
   El recorregut per sobre14 continua rebutjant DEV abans de connectar; aquesta
   preparació no n'elimina el bloqueig. No desplegar ni fusionar aquesta PR.

Les evidències publicables contenen recomptes, contractes i resultats de proves;
els dumps, deltes, CSV, files originals, empremtes de files i rebuts privats
queden fora del repositori. IMPLEMENTAT/PROVAT localment no vol dir DESPLEGAT.

## Fitxers executables i diagnòstics

- [Migració canònica90](../../sif/database/migrations/2026_10_30_000002_reconcile_registered_baseline_checks.sql): efectes additius; aplicar pel runner després del preflight, no marcar-la manualment.
- [Guard SELECT-only](../../sif/src/Database/SifBaselineCheckReconciliationGuard.php) i [manifest dels53 CHECKs](../../sif/src/Database/sif-baseline-check-contracts.json).
- [Preflight phpMyAdmin SELECT-only](../../scripts/migration/4bd-2026-10-29/sif_dev/07_baseline_checks_preflight_readonly.sql).
- [Auditoria física reproduïble](../../scripts/migration/4bd-2026-10-29/sif_dev/audit_baseline58_schema.py): exigeix dump/SHA, socket, UUID i esquema migration_lab; rebut privat nou. Els perfils initial/post89 contrasten el baseline amb els successors registrats. Cap DDL històric o files de negoci llegides de la BD.
- [Auditoria offline de dades](../../scripts/migration/4bd-2026-10-29/sif_dev/audit_baseline58_data.py), integrada al [preparador quatre BD](../../scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py).
- [Assaig canònic147→148](../../scripts/migration/4bd-2026-10-29/test_sif_baseline_checks_increment_mysql.py): opt-in, reutilitza fixtures147 acreditades, amb prepare/launch/collect durables; no és un migrador alternatiu.

La revisió de #870 fins ab73917d cobreix15 commits i13 paths després de112b,
amb14 blobs verificats. No hi ha canvi de SQL, claims o nucli importador en
aquell interval. Canvien generadors de bundles i el binding de projeccions
privades(HMAC i mida de lot): qualsevol adopció futura requereix un directori
privat nou i preservar l'antic. Aquest binding no és el ledger del runner.
Les suites PHP34/37 del propietari estan definides, però no executades en
aquell HEAD; aquest paquet no els atribueix PASS. CandidateIndex conserva
el defecte de representació ja documentat. Cap writer del propietari s'ha executat.

## Contrast final amb main i governança d'entorn

`main` ha avançat de bb95be4 a f5a6c36 durant els treballs. S'han revisat75
commits/49 paths i29 blobs exactes. No canvia cap dels148 SQL, el runner,
els guards de migració o les50 fonts/33 contractes pinats. Els23 literals que
inicien SQL dels quatre repositoris UC010 i SifVersionService afectats són
iguals als anteriors; les cinc taules i67 camps referenciats existeixen a
l'esquema169/192. BackupRestoreEvidenceRepository afegeix un sufix opcional
FOR UPDATE, utilitzat pel nou servei: canvia el bloqueig, sense DDL nou.
El nou Uc010EvidenceSnapshotGuard no executa SQL. És contrast de fonts i
metadades: el nou comportament UC010 de main no s'ha executat o activat aquí.

La decisió main
[DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01](https://github.com/orgmeriemprismacat-del/verifactu/blob/f5a6c36573026dafb2991957c5b0c7aef90c75f9/00-control/01-governanca/DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01.md)
és ACORDADA i fixa DEV a `https://intranet-pre.prisma.cat/intranet-dev/` i
PRE a `https://intranet-pre.prisma.cat/intranet-pre/`. No canvia intra_dev/sif_dev
o intra_pre/sif_pre. No cal SQL nou; sessions, cookies i hosting són validacions
posteriors. No s'ha adoptat main ni substituït el registre de decisions d'aquesta
branca: la integració futura ha de conservar les entrades de totes dues
històries, tornar a fixar pins i executar els controls pertinents.
