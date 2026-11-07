# EXEC-MIGRACIO-COORDINACIO-C51-DADES-2026-11-06-03

> **07/11 11:31, dades aplicades a DEV:** 63977 identitats inserides i COMMIT confirmat pel rebut; aquest lot està tancat. [Resultat i continuació](#exec-migracio-identitats-aplicades-dev-2026-11-07-12).


> **Export SIF actual rebut i contrastat (07/11, 10:05):** 169 taules inventariades;
> 63977 correspondències legacy pendents identificades. No cal tornar a aportar
> l'export. [Estat actual, taules buides i via canònica](#exec10-inventari-sif-actual-2026-11-07).

> **Actualització 07/11/2026:** conciliades les còpies de 85 taules, 497727 files
> originals presents i zero absències. 32 imports equivalents i 49 files
> preservades per acord exprés. [Evidència, aprovació i límits](#copies-nosif-2026-11-07).

> **Estat vigent 07/11/2026:** permisos normalitzats INTRA aplicats i verificats
> segons el postflight final: 54/596/87, zero absències, sis relacions
> preservades. No repetir els SQL de87 o18. [Evidència i límits](#rbac-intra-verificat-2026-11-07).

Data: 06/11/2026. Responsable: Meriem. Front de dades: PR #1605.
Decisions anteriors: EXEC-MIGRACIO-SUPLEMENT-DADES-DEV-2026-11-06-01 i
EXEC-MIGRACIO-SUPLEMENT-CONFLICTES-DEV-2026-11-06-02.

## Acord i límit de coordinació

**ACORDADA la restricció de no solapament.** Font literal de la responsable:
«i aixo que queda fora a on es fara?» i «i okay mentre tinguis present
l'altre xat i no ens trepitjgem».

### Aclariment posterior: continuïtat del front de dades en aquest xat

La responsable respon «pero llavors no continuem aqui?». L'agent corregeix
la seva proposta de traspassar tota la continuació a l'altre xat.
**SUPERADA PER aquest aclariment** aquella proposta organitzativa, que no
havia estat confirmada com un trasllat de responsabilitat. Es reprèn la
separació original entre dades i estructura SIF; el no-solapament segueix vigent.

Aquest xat continua el front de dades: revisió IDPAG, permisos INTRA/RBAC,
preparació de l'històric UC-011 i comprovacions finals de dades. El suplement
ja aplicat continua tancat i no s'ha de repetir. L'altre xat manté les
migracions d'estructura SIF i les seves correccions/preflights, inclosa #1606.
No s'infereix que la seva estructura ja estigui llesta ni que hagi rebut
aquest aclariment.

## Repartiment i condicions de continuació

| Treball | Punt de continuació |
| --- | --- |
| 976 actualitzacions, lot de 3.041 files, 34 INTRA preservades i 65 còpies administratives | Aquest xat: bloc aplicat i verificat, sense repetir-lo |
| Estructura SIF, preflight i correccions USOC/dashboard | Altre xat «Executar migracions database», segons l'abast del seu front |
| Reconciliació IDPAG i permisos INTRA/RBAC | Aquest xat: primer diagnòstic de lectura, després executors canònics i els seus guards |
| Històric SIF i enllaços UC-011 | Aquest xat: preparació i continuació de dades, condicionada a estructura SIF verificada i mateix importador propietari |
| Recompte, relacions entre les quatre BD i postflight | Aquest xat: consolidació dels rebuts de dades i d'estructura, sense declarar un PASS abans d'obtenir-los |

Primer pas de dades: revisar el contracte i l'estat viu d'IDPAG mitjançant
els comprovadors de lectura existents. Localitzar un comprovador no equival
a executar-lo ni a verificar la BD. Qualsevol dependència estructural SIF
es retorna al front que ja la porta; no es crea aquí una implementació
competidora de #1606 ni es modifica el seu paquet.

Els controls de l'importador, els permisos i els escriptors aturats
continuen vigents. No executar suplement i C51 alhora, no importar dumps
en bloc, no repetir aplicacions ja acreditades ni editar els marcadors del
panell per saltar fases. C51 ha de conciliar els rebuts reals; aquest
document no substitueix els seus guards ni converteix un REVIEW global en PASS.

Els xats no disposen d'una sincronització automàtica contínua. Abans d'un
canvi, consultar les decisions, les PR obertes i els darrers rebuts.
La recepció d'aquest repartiment a l'altre xat no s'ha observat. No s'han enviat
missatges ni s'ha modificat el seu codi, la seva branca o el seu paquet.

## Resultat de Comvive aportat per la responsable

PHP CLI 8.4.27, llançador revisió 4. Tots els estats següents són FINISHED,
exit_code 0 i SELECTED_PHASE_VERIFIED_WITH_PRESERVATION.
Hores Europe/Madrid del 06/11/2026.

| Acció | Finalització | Informe referenciat |
| --- | --- | --- |
| check-inserts | 18:50:48 | 20261106-174301-696ecb1bb3.json |
| apply-inserts | 19:29:21 | 20261106-181901-cc2ea79957.json |
| check-admin | 19:47:00 | 20261106-184101-18a08b5613.json |
| apply-admin | 20:00:13 | 20261106-185301-b97e66bd54.json |
| verify | 20:18:59 | 20261106-191301-874c96074a.json |

Informes detallats llegits: check-inserts i check-admin.
El primer confirma 1.859 coincidències, 1.182 absències, 0 divergències,
34 INTRA preservades i 976 actualitzacions verificades.
El segon confirma 3.041 coincidències, 0 absències/divergències,
mailing original recuperat als dos IDs, 34 INTRA preservades,
976 actualitzacions verificades i 65 còpies administratives pendents.

apply-admin i verify estan acreditats pels seus resums d'execució
satisfactòria. El contracte del llançador només retorna èxit quan verifica
les 65 còpies completes i totes les fases; no s'han llegit aquí els seus
informes detallats referenciats. No atribuir-los camps no observats ni
donar per conegut el recompte d'INSERT efectiu d'una execució concreta.

Empremtes SHA-256 dels fitxers aportats, sense publicar-ne dades personals:
- check-inserts detall: 285b427d72010c9e7e92aa54cae8f95316b7aacab02b9c3d37a79503a26afe4d
- check-admin detall: b85e71ad8802f2350911df02d5c62002d675f590ad24508154fa66e62bd58096
- resum apply-admin: fce9aa5de4add1bf09e6101430a5a953d901e8a73a5ab39bbbcb694cf6d07a18
- resum verify: 11742d253527d534b1229e3b15f2bb378a2b9eda7a16d8672537bbbc942bdf57

## Estat i alternatives

SUPERADES PER aquesta evidència només les mencions anteriors del suplement
que deixaven pendent la primera validació del nou adaptador a Comvive.
No se substitueixen decisions fiscals, fonts congelades ni límits de dades.

DOCUMENTAT i IMPLEMENTAT en #1605; PROVAT localment; DESPLEGAT i VERIFICAT
per la responsable al hosting dins l'abast del suplement i els rebuts
descrits. La instrucció final és mantenir allow_writes=false,
factures_writers_quiesced=false i action=verify; no s'ha inspeccionat
la configuració efectiva posterior de la responsable.

Alternativa rebutjada: executar la mateixa fase des dels dos xats o deixar
que una fase de dades escrigui mentre el front estructural modifica el destí.
Continuar aquí amb dades diferenciades no és duplicar el front d'estructura.
La continuació C51 ha de verificar els seus requisits, no inferir-los
de l'èxit del suplement.

global_migration_complete continua false. Cap importació SIF, postflight
global, merge a main, nova emissió o enviament AEAT acreditats aquí.
L'agent no ha executat SQL remot.

Refs consultades: #1605 a 10511a65c332c369dc130be323d73a5c72602415;
#1606 a 12650671ce3136d8cfaf05db744e4af77a704627. La lectura actual de
#1410 ha fallat per transport; no se'n pressuposa un nou estat.
Aquest document és en branca i no és encara una decisió integrada a main.


## Continuació implementada: diagnòstic IDPAG de lectura

La responsable indica «continuem» després de fixar IDPAG de lectura com a
següent pas. S'afegeix un adaptador CLI PHP autosuficient per a Comvive a
scripts/migration/data-panel/idpag-readonly/, sense canviar els migradors
existents ni el paquet congelat. Empaqueta els planificadors canònics
prepare_idpag_sequence_schema i reconcile_idpag_highwater, només crida plan,
i valida els SHA de vuit fonts. Reutilitza els lectors pinats del suplement.
Decisions EXEC07 i EXEC34 conservades: cap ID reservat, comptador inicialitzat,
DDL, dades d'inscripcions/grups modificades ni nova autoritat d'aplicació.

Connexió única web_dev amb UUID esperat, transacció READ ONLY i proxy SELECT;
lock de fitxer compartit i lock canònic d'assignador no bloquejant, amb
rollback/release/close també en error. Els estats de diagnòstic distingeixen
comptador verificat, reconciliació pendent i revisió estructural. Una lectura
correcta no valida les agrupacions funcionals PACK/GRUP ni el postflight global.
El resultat complet és diagnosi-idpag.json; encara pendent d'executar al hosting.

S'ha detectat el front actiu «Panell de permisos rugged» sobre superadmin,
login i rols INTRA. Aquesta iteració IDPAG no hi connecta ni toca usuaris,
contrasenyes, rols, menús o el seu codi. La futura reconciliació RBAC haurà
primer de consumir-ne l'estat real i les decisions; no revertir l'avanç
preservat ni duplicar aquell treball. L'altre front SIF continua separat.

PROVAT: 11 proves sintètiques amb planificadors reals, 4 regressions pures
canòniques i una prova de l'adaptador complet amb paquet pinat i BD simulada.
13 proves d'integració MySQL omeses per absència de socket; PHP del nou
fitxer i MySQL real no executats en aquest executor. Cap SQL remot de l'agent,
merge, activació o desplegament afirmats per a aquest diagnòstic nou.

## Correcció del diagnòstic IDPAG: CHECK equivalent existent (revisió 2)

Rebut llegit íntegrament: diagnosi-idpag.json, revisió 1, finalitzat
06/11/2026 21:06:01 Europe/Madrid, DIAGNOSIS_COMPLETE/exit_code 0.
SHA-256: 4fae736bdb500b36073f89459b2fb5b124c6aaf487e9d7b293a7f467380f82c1.
La lectura real acredita la connexió WEB i el funcionament del wrapper PHP.
diagnosis_state=REVIEW_REQUIRED prové dels codis IDPAG_SEQUENCE_CHECK_DIFF
i IDPAG_SEQUENCE_SINGLETON_CHECK_DIFF.

El catàleg mostra una única restricció chk_idpag_seq_singleton, ENFORCED=YES
i CHECK_CLAUSE=(`ID` = 1), amb columnes, índex i taula conformes. Els
planificadors exigien el nom chk_idpag_sequence_singleton i rebutjaven
aquesta grafia existent abans de llegir el comptador. Per tant,
row_count=0 i sequence_current=null del rebut NO proven que estigui buit.
Màxims observats: inscripcions 184555 (118703 files); respGrups 184553
(151 files). Cap valor de comptador ni necessitat d'inicialització acreditats.

Correcció tècnica del mateix contracte, dins la continuació autoritzada:
idpag_allocator_contract comparteix un únic predicat que admet aquests
dos noms exactes i exigeix exactament un CHECK actiu amb expressió ID=1.
Els dos planificadors canònics l'utilitzen; el highwater contrasta totes
les restriccions, sense ignorar-ne d'addicionals. Es rebutgen noms
desconeguts, CHECKs addicionals, desactivats o expressions diferents.

No es rebateja ni modifica cap taula, CHECK o fitxer SQL; les tres fonts
SQL mantenen els SHA. UUID, locks, plans vinculats al servidor, quiescència,
integritat del paquet original i controls d'aplicació continuen vigents.
No és una excepció d'execució ni una nova decisió fiscal: es corregeix un
fals bloqueig pel nom mantenint la condició singleton aprovada. L'adaptador
només crida plan i continua impedint escriptures. El paquet original,
plans/journals anteriors, INTRA i el front estructural SIF no es modifiquen.

SUPERADES les mencions anteriors d'aquest document que deixaven pendent
la primera execució del diagnòstic de lectura. La revisió 2 encara està
pendent d'execució al hosting i ha de rellegir el comptador real.

PROVAT localment: 15 proves sintètiques amb els dos planificadors reals,
incloent l'alias amb comptador correcte, buit o endarrerit, i el rebuig de
restriccions diferents/desactivades/addicionals. No equivalen a MySQL real.
La revisió 2 conserva el wrapper PHP ja executat al hosting; PHP no
disponible en aquest executor. No s'ha fet SQL remot, apply ni merge.

## Comptador IDPAG verificat al hosting (rebut de la revisió 2)

Rebut aportat i llegit íntegrament: diagnosi-idpag(1).json; revisió 2.
Execució 06/11/2026 21:21:01–21:21:02 Europe/Madrid.
SHA-256 del rebut: 7b46dcc4b1d49531c2944340eb3fadbe65e053008b72ee0d89387d7e6bc8104f.
DIAGNOSIS_COMPLETE, exit_code=0, HIGHWATER_VERIFIED, review_codes buit.
Fonts de 185cc9960b463ba25a3f02cd496289a3554c9276; els vuit SHA
coincideixen amb el lliurament revisat. Bundle:
5e656b7303e4bea94867580a53098945a5c0dacff3fb6dc19b32bf94e085e6ba.

| Comprovació | Resultat observat |
| --- | --- |
| Estructura singleton | ALREADY_PRESENT, action=NONE, una fila |
| CHECK existent | chk_idpag_seq_singleton, ENFORCED=YES, ID=1 |
| inscripcions | 118703 files, màxim IDPAG 184555 |
| respGrups | 151 files, màxim IDPAG 184553 |
| Comptador actual / objectiu | 2000000 / 2000000 |
| Highwater | ALREADY_AHEAD; mínim requerit 184555 |
| Identitat dels dos plans | web_dev, UUID 3d870c36-e324-11e4-9158-002590e1d9aa |

La inicialització o elevació no és necessària amb aquest estat observat.
Es conserva el comptador 2000000; no s'ha d'abaixar al màxim històric.
No se'n dedueix l'origen del salt ni que l'assignador d'aplicació estigui
activat. El diagnòstic no ha escrit dades, modificat el comptador, executat
migracions ni reservat identificadors.

SUPERADES per aquest rebut les mencions anteriors que deixaven pendent
l'execució de la revisió 2 o el valor real del comptador.
VERIFICATS al hosting l'estructura singleton i el highwater dins l'abast
d'aquesta lectura. No cal cap apply d'IDPAG per corregir aquest estat.

Continuen fora d'aquesta validació les agrupacions funcionals PACK/GRUP
(business_idpag_groupings_validated=false), l'ús efectiu de l'assignador,
RBAC, UC-011 i el postflight global (global_migration_complete=false).
L'estructura SIF i el front de permisos continuen amb els seus responsables.
Aquest rebut no canvia marcadors C51, no autoritza escriptures ni acredita
merge a main. PR #1605 consultada a 2c7f8843f9ed76b044d1280b345469fe26d65289.

## Continuació autoritzada: relacions WEB de lectura

La responsable indica «continua» després de validar el comptador IDPAG.
S'amplia el mateix adaptador privat de #1605 amb un perfil de relacions,
lliurat com comprova-relacions.php i resultat diagnosi-relacions.json.
No cal repetir ni modificar el diagnòstic IDPAG v2 ja verificat.

Es reutilitzen sense editar els 21 SELECT de
scripts/migration/4bd-2026-10-29/web_dev/07_nonfiscal_integrity_prepostflight_readonly.sql,
blob 38eaa0b1a66d4c0aaa9b5809a26b18ca58f56541,
SHA-256 b447f333574821e3d10a7866a6ed8e0833f1cd65ff4eb0bd01e05e0749b99625.
Revisats a #1605 f5ecf4c5f012683da52de849476d26cbba5ab5c0; la lectura del
mateix path a main ha retornat 404 i no s'afirma integració.
Contractes DEC-MIGRACIO-4BD-LOT-REPRENIBLE-2026-10-29-01 i EXEC22 conservats:
IDPAG compartit és context, els candidats de relació són revisió i no FK
inferides ni autoritat de correcció. No s'inventen preus, imports o drets.

Perfil només WEB: camps/taules verificats, UUID, READ ONLY, doble lectura
de recomptes i metadades protegides. MyISAM retorna REVIEW perquè no es
pot acreditar snapshot coherent. Camps/taules absents deixen els resultats
a null, no a zero. Consultes limitades a 15 segons i espera de metadades a
5 segons, només sessió. Cap lock de l'assignador o de files; rollback/close
sempre, mateix lock privat del paquet. Cap dades personals al resultat.

Abast: cursos, catàleg/components/capçaleres PACK, contactes GRUP, IDPAG,
preus, recent_titulat i context de baixes/referències històriques.
No valida pertinença PACK per matrícula, totes les agrupacions funcionals,
comparació amb l'origen, ús runtime de l'assignador ni postflight global.
Aquests límits consten al JSON. No es crea migrador, SQL corrector o nou
ledger, ni es toquen comptador, configuració, plans, journals o C51.

No-solapament: #1606 consultada a a67caaf7446be2836e6de284a78fca663661e077,
encara front estructural separat. #1562 conserva el front de marge/activació
IDPAG i UC107; no s'aplica un marge nou. Permisos INTRA i superadmin continuen
al front actiu anterior. No es pressuposa recepció d'aquest aclariment.

DOCUMENTAT i IMPLEMENTAT en branca. PROVAT: 28 proves locals, 15 regressions
IDPAG i 13 de relacions; SQL pinat executat sobre SQLite sintètic amb sessió
i catàleg MySQL simulats. L'adaptador complet amb paquet real pinat només
obre WEB encara que config indiqui apply i altres BD. No és prova MySQL.
PHP no disponible a l'executor; fitxer nou pendent del rebut del hosting.
Cap SQL remot, escriptura, activació, desplegament o merge de l'agent.
Guia: scripts/migration/data-panel/idpag-readonly/LLEGEIX-RELACIONS.md.

## Prioritat corregida per la responsable: acabar la migració de dades

Font expressa: «vale pero aixo no es migració de dades i jo vull acabar
amb la migracio de dades». SUPERADA la proposta operativa anterior de fer
executar comprova-relacions.php com a següent pas obligatori.
L'eina es conserva, però queda ajornada; no és un requisit afegit per aquest
front per començar la càrrega històrica. Es mantenen les comprovacions
necessàries dins dels executors canònics i el postflight de tancament.

Objectiu d'aquest xat: completar les importacions pendents i consumir els
rebuts reals. El suplement no fiscal ja aplicat no es repeteix: 976 UPDATE,
lot derivat de 3041 files amb 34 INTRA preservades i 65 còpies administratives.
El comptador IDPAG ja està verificat a 2000000. Els permisos INTRA actuals
continuen sota el seu front propietari i s'han de conciliar sense revertir-los.

Materials històrics existents recuperats del mateix paquet C51:
374 casos (335 C46 + 39 C50). Verificats localment els 800 fitxers del manifest
d'actius immutable, sense cap absència o hash/mida divergent. És integritat
del material preparat, NO importació ni acceptació del destí.
Inventari SHA-256: 25374b46ac38681c72cb46133b803b9a27592534dc376c29142a0748a7023115.
Control material374 SHA-256: df53e6e21fc38805d47d94c611bcb81d7766702851a420b07ad148d46113bd64.

Via de dades existent: estructura i coexistència verificades → permisos
finits del mateix importador → pas27 (374 imports/replays UC011) →
anotacions additives del pas29 → projeccions documentals30/30A →
tancament31/32. No instruir executar27 directament sense els seus predecessors.
No es crea un altre importador, ledger, paquet de dades rival, BD o clon.

La dependència immediata continua essent el resultat estructural SIF de
l'altre xat. #1606 consultada a d1d6dc443fa2b662879d858b052a0b73f78b9a9a;
aquest front no disposa encara d'un rebut actual que acrediti completitud
148/149 després de les correccions v10. No inferir absència de dades ni
aplicació només per existir codi/ZIP o per una cerca parcial de converses.
Quan s'aporti aquell resultat, continuar aquí la mateixa via de càrrega
històrica i enllaços WEB, amb els controls del destí real. Sense duplicar
el front SIF, fer SQL manual, inventar marcadors o demanar repetir càrregues.

## Rebuts rebuts: relacions WEB i revisió estructural SIF v11

Rebut diagnosi-relacions.json llegit íntegrament. Execució 06/11/2026
20:53:01–20:53:16 UTC, diagnostic_revision=1. SHA-256:
ccb4d1007202f2cd4ed83395d6f61b7dcf30b481b69f9f15d72d47402dc3cea6.
READONLY_DIAGNOSIS_FAILED, OperationalError 3024, consulta Q07, exit_code=2.
És el límit de 15000 ms configurat per consulta: no és una constatació
d'inconsistència de dades. database_writes=false i migration_executed=false.
El diagnòstic no queda validat; no invalida els rebuts previs de càrrega.
Es manté ajornat i no s'exigeix repetir-lo per iniciar la càrrega històrica.

Consultats íntegrament els rebuts del front estructural, sense executar-ne
ni modificar-ne els fitxers:
- sif-dev-prefix14-review-v11.json: format
  PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_REVIEW_V1.
- c51-prefix14-v11-result.php: rebut JSON protegit amb capçalera PHP,
  timestamp 2026-11-06T20:59:01+00:00,
  READONLY_PREFIX14_REVIEW_PREPARED, phase=COMPLETE.

El COMPLETE correspon a preparar la revisió, NO a aplicar les migracions.
Es confirmen destí sif_dev i UUID 3d870c36-e324-11e4-9158-002590e1d9aa,
14 seleccionades, 1 ja registrada, 13 seleccionades pendents i 77 no
seleccionades pendents. migrations_executed=0, mysql_ddl_executed=0,
mysql_dml_executed=0, ledger_modified=false i application_allowed=false.
full_package_certified_complete=false; dashboard88_progress i
baseline90_progress són null. Binding de la revisió:
fd607ef04143954a57a0414b78f4467608fb6c7bb84db2e746d2a0945165b9ef.
SHA del fitxer review declarat pel rebut:
2b3e1d4ce8a52b8f75a4b31ddd0f90aa44caf95990e44728cc86d278b7a59230.
No s'assimila aquest hash declarat a una verificació binària del fitxer.

PR #1606 consultada al head d1d6dc443fa2b662879d858b052a0b73f78b9a9a,
oberta i sense merge. La revisió v11 no acredita el predecessor estructural
de la càrrega UC011. Es manté el responsable actual d'aquell front, sense
crear un aplicador rival ni fer passar manualment els marcadors C51.

Continuació concreta: consumir el rebut d'aplicació i postflight estructural
del mateix front, reconciliar els predecessors reals del panell i continuar
el circuit existent 25–32. La següent càrrega de dades d'aquest front és la
històrica de 374 casos, seguida de les anotacions i els 368 enllaços WEB
preparats, amb els límits i comprovacions canònics. Aquesta lectura no
acredita la seva aplicació. No cal repetir mailing, suplement no fiscal,
còpies administratives o ajust d'IDPAG, ni tornar a demanar els rebuts v11
que ara ja s'han consumit.

## Ampliació expressa del tancament: recorregut de dades econòmiques complet

ID: EXEC-MIGRACIO-ABAST-ECONOMIC-2026-11-06-04. ACORDADA per Meriem
en aquest xat: comprovar si es pot començar la migració i incloure UC-011,
pagaments, saldos, numeració, registres fiscals, línies de factures i canvis.
SUPERADA la presentació dels 374 casos + 368 enllaços com si fossin tot el
pendent de dades. Són un lot documental concret. Acabar-lo no acredita
completitud econòmica ni saldos operatius correctes.

Abast: continuar sobre les BD DEV existents, preservar la càrrega ja
verificada i utilitzar els propietaris canònics. Es conserva la separació
amb el front estructural #1606 i amb els permisos INTRA. No s'inventa una
aprovació de moviments o saldos inferits; l'encàrrec cobreix la migració
completa, no converteix un indicador del llegat en prova bancària.

### Evidència rellegida en aquesta passada

S'ha verificat SHA-256 i processat el dump SIF original amb el lector
existent, sense connexions:
5545d753b09a17e9583bcef80772de80678bcb12e1975dc5681325f93fddf7a8.
Aquests són recomptes del snapshot original, NO una lectura del hosting actual:

| Bloc | Files observades / abast |
| --- | --- |
| factura / factura_linia | 63977 / 63977; línies amb origen HISTORIC_WEB_FACTURES |
| payment_transaction / payment_allocation | 12056 / 12056; tots CHARGE CONFIRMED de canal MIGRACIO |
| credit_balance | 0 files; no acredita saldo funcional zero |
| course_change_event / enrollment_cancellation_event | 0 / 0; no acredita absència d'història comercial |
| factura_rectificacio | 145 relacions existents |
| factura_registres / fiscal_queue | 0 / 0 |
| fiscal_chain_state | 1 fila: LAST_FISCAL_ORDER=0, LAST_HASH=NULL |
| fiscal_sequence | A/2026=2857 i R/2026=85; no són valors actuals certificats |

Les 12056 files existents no s'han d'importar una altra vegada ni presentar
com a pagaments bancaris novament acreditats. Les fonts preparades conserven
118703 inscripcions i aquests mateixos pagaments/assignacions; el lliurament
econòmic continua sent un transport d'entrada de consulta.

Verificats els payloads dels 374 casos a través de material_cases i del
manifest d'actius (mida/SHA per payload): 81 A + 293 R, 374 línies,
374 relacions i 293 objectes de rectificació. És material preparat, no aplicat.
Els paths forenses del material original no són paths operatius; el mapa
d'actius C51 és la font de resolució.

Fonts actuals consultades:
- #1606 head d1d6dc443fa2b662879d858b052a0b73f78b9a9a i rebuts v11 ja consumits:
  cap resultat nou d'aplicació disponible en els fitxers recents consultats.
- #1515 head 3075f5ec8a234e14f2232a6f8c14884f90e1c8dc, encara sense merge.
- #870 head 06d895f0591be9dc1a13e9455b9e2ff03b95c571, encara sense merge.
- HistoricalStudentEconomicReconstructor.php a #1515:
  blob 485925c91f23a1950329cb011671edbc3479b1f8.
- rebuild-uc011-student-economic-history.php a #1515:
  blob 062c3de00f2bd2ba1e5f7a490e490d5e8ed4f0e1.

El reconstructor confirma explícitament que NO és writer de pagaments,
saldo, deute, factures ni registres fiscals. Generar els seus JSONL no és
migrar dades a les taules SIF. La matriu target_table_coverage del paquet
classifica pagaments/saldos/canvis com a preservació o revisió, no com a
càrregues implementades; coverage_known no equival a all_data_migrated.

### Ordre i criteris de continuació

1. La migració guard_uc011_legacy_invoice_identity, inclosa al prefix14
   de l'altre front, ja conté INSERT...SELECT de correspondències d'origen
   des de fact_rels/factura. És una càrrega de dades tècniques UC011, no
   només CREATE TABLE. El snapshot aporta 63977 candidats; el recompte
   real l'ha d'acreditar el seu executor. No crear un backfill paral·lel.
2. Importar el lot documental 374 amb el mateix executor, incloses les
   línies i rectificacions, després dels predecessors del circuit C51.
   Continuar anotacions i els 368 enllaços previstos.
3. Conciliar i completar els moviments i assignacions històrics amb fonts
   que n'acreditin import, identitat, destinatari i procedència. L'existència
   del servei ordinari de cobrament no equival a un importador històric.
   Les rutes revisades no proporcionen una càrrega general de pagaments.
4. Tractar saldos i efectes econòmics de canvis/baixes com a blocs pendents:
   procedència, moviments aplicats i saldo residual conciliat. No marcar-los
   acabats per tenir zero files o haver copiat dades administratives.
5. Conciliar la numeració SIF i el punt de continuació amb l'històric final.
   IDPAG=2000000 és un altre comptador i no tanca fiscal_sequence.
6. Conservar el tractament històric NO_VERIFACTU: absència de nous registres
   AEAT/hash retrospectius esperada; no omplir factura_registres per aparentar
   completitud. Els registres preexistents, si n'hi ha al destí actual,
   s'han de preservar i conciliar.
7. Tancament separat per bloc amb rebuts de destí. No declarar la migració
   completa només amb el postflight documental dels 374 casos.

Resultat d'aquesta passada: comprovació del material i correcció d'abast.
No s'ha iniciat cap nova escriptura remota. La falta de rebut estructural
vigent impedeix executar aquí el lot documental; pagaments/saldos/canvis
també requereixen resoldre la cobertura de càrrega i les fonts, encara que
l'estructura quedi completada. No es crea un migrador, saldo o ledger rival.

## Primer bloc econòmic preparat: pagaments i assignacions

Meriem indica «fem» després de concretar la feina d'aquest front.
Decisió i procediment: [EXEC-MIGRACIO-LOTS-PAGAMENTS-2026-11-06-05](EXEC-MIGRACIO-LOTS-PAGAMENTS-2026-11-06-05.md).

IMPLEMENTAT el consumidor offline del handoff existent; no modifica la càpsula
C51 ni afegeix un writer. PROVAT amb 18/18 regressions Python. Executat sobre
els cinc CSV amb manifest SHA extern
a768f24849c3cdfcfa480ef48e875de4f5e556d31f7870c5c684c560beddf107.

Preparats i verificats 126 lots: 12056 moviments existents, 12056 assignacions
i 99252 inscripcions per contrast/revisió. Les altres19451 inscripcions consten
al resum sense inventar moviments zero. Prioritats amb files privades exactes:
49 assignacions sense origen individual, 722 discrepàncies d'import i
1203 inscripcions amb import anotat/factura però sense moviment atribuïble.
El total d'indicadors sense atribució no és un recompte de transaccions absents.

Publicació de codi/proves verificada byte a byte a
11f4dd28de77b8a7d26596fb98757112c129be73. Blob preparador
9b4de1e4fecab5fcd61c5de194e421c8da62cee3; proves
81ff8480c578eac4b9bb5d86d539a444dca061aa.
Paquet privat lots-pagaments-conciliacio-v1.zip SHA-256:
5dbbfe8e8bb6ee8b9b5a6f98728b02d588b56571aa8abd843c30c8e644cfbe35.
Les vistes de prioritat són duplicats de lectura dels lots, no altes addicionals.

No hi ha encara un nou moviment monetari acreditat per importar:
new_payment_payload_count=0, application_allowed=false. Els imports anotats,
dates i diferències no es converteixen en CHARGE o saldo. Continuació concreta:
completar evidència i atribució d'aquests conjunts i contrastar el destí actual
abans de generar una càrrega monetària. Aquest resultat no depèn de fer repetir
comprova-relacions.php, no acredita un nou rebut estructural i no duplica #1606.


## Continuació només no SIF — 07/11/2026

<a id="continuacio-nomes-no-sif-2026-11-07"></a>

**ID:** EXEC-MIGRACIO-NOMES-NOSIF-2026-11-07-07. **ACORDADA per Meriem el 07/11/2026.**

Font expressa en aquest xat: «vale per ara executem les migracions que no
toquin el sif fins a acabar amb la migracio de l'altre xat».

Regla i motiu: continuar les migracions de dades independents a WEB, GESTIO
i INTRA mentre l'altre xat completa SIF. L'execució no fiscal ja està
autoritzada; el que manca per al següent bloc és l'estat actual del destí,
no una nova aprovació general. SUPERADA PER aquesta decisió, temporalment,
la prioritat d'iniciar aquí el circuit SIF 25–32 quan n'arribi el rebut.
Es conserva l'objectiu econòmic complet d'EXEC04 i la preparació d'EXEC06.

No iniciar en aquest front escriptures SIF, ni projeccions WEB dependents
d'una importació SIF encara no verificada. No repetir càrregues ja
verificades per aparentar progrés. Es descarten tant aquesta repetició
com aplicar permisos derivats del bolcat antic d'INTRA.

### Estat acreditat i límits

- `20261106-184101-18a08b5613.json`: 976 actualitzacions ja presents,
  lot derivat de 3041 files ja presents i sense divergències, amb 34 files
  INTRA preservades separadament. Les 3041 són el volum del lot verificat,
  **no** 3041 insercions noves; el control previ distingia 1859 coincidències
  de 1182 absències.
- `resultat-reconciliacio(4).json`: apply-admin finalitzat amb exit_code=0
  i SELECTED_PHASE_VERIFIED_WITH_PRESERVATION.
- `resultat-reconciliacio(5).json`: verify finalitzat el 06/11/2026 a
  19:18:59 UTC amb exit_code=0 i el mateix estat. El verificador canònic
  comprova actualitzacions, inserts, còpia administrativa de 65 files i
  preservació. S'ha llegit aquest resum, no el detall referenciat
  `20261106-191301-874c96074a.json`, que no està disponible.
- `diagnosi-idpag(1).json`: HIGHWATER_VERIFIED a 2000000, action=NONE,
  sense escriptures. No cal executar un altre ajust.
- Aquests rebuts tanquen el suplement seleccionat; mantenen
  global_migration_complete=false i no certifiquen tota la migració.

### Següent bloc independent: permisos normalitzats INTRA

Reutilitzar C40 i `scripts/migration/prepare_intra_rbac_backfill.py`.
El bolcat INTRA disponible és del 28/10, anterior a les 32 files d'usuaris
i 2 funcionalitats preservades. No reutilitzar el nombre històric de 737
candidats com a lot vigent.

#1539 està tancada i substituïda per #1584. #1584 està integrada, head
995891378e52261be75bde2bd2f7ffa2e6ea08f3; això acredita codi, no l'aplicació
SQL o activació del gestor al hosting. Consumir el catàleg i ACL actuals,
inclòs SUPERADMIN si ja existeix; no tornar a aplicar aquell front ni
restaurar usuaris, rols, permisos o flags des del dump.

Entrada exacta pendent: executar a phpMyAdmin la consulta existent
`intranet/database/diagnostics/2026_10_29_intra_dev_rbac_snapshot_PRIVATE_readonly.sql`
i exportar el valor complet de `private_rbac_snapshot_json` com a fitxer
JSON privat. És un SELECT sobre set taules d'intra_dev; recull IDs/ACL i
assignacions, sense noms, correus, contrasenyes ni accés SIF. No publicar
el resultat al repositori.

Amb aquest estat: preview canònic, quarantena de rols absents segons C40,
emissió només d'assignacions absents amb guards de font/destí i verificació
posterior. Els drets funcionals READ mantenen la semàntica aprovada C40;
no convertir-los en WRITE/ADMIN ni inventar rols absents. La consulta
només llegeix: no és una migració aplicada.

**Estat d'aquesta passada:** DOCUMENTAT en #1605, sense merge ni nova
implementació de migrador. Rebuts anteriors verificats documentalment.
No hi ha connexió directa a Comvive/BD en aquesta sessió ni snapshot actual
de permisos; cap SQL remot nou, desplegament o càrrega acreditada en aquesta
passada. L'execució pendent necessita aquesta entrada del destí real.


### Snapshot INTRA rebut i lot final de 87 READ preparat — 07/11/2026

Entrada privada actual aportada per Meriem en resposta a EXEC07:
`Texto pegado(1).txt`, JSON complet amb exactament les set relacions
del contracte. SHA-256 dels bytes:
9e465275c3c522e0c094d4734c9526adafb463b1ca2c10ee453ed42555f5f072.
SHA canònic del snapshot segons el builder:
df2c70c0afff493e655fbb6b7447c9f351f760a1db65081d60f01430e28a6bb3.

El builder canònic revisat (blob a14d15107e59c1ee1c54c08ac4d7633a2caab636)
accepta l'entrada en mode STRICT, sense camps ambigus. Fonts actuals:
13 rols, 32 usuaris, 109 apartats i 44 funcionalitats.

| Destí | Existents conformes | Absents |
| --- | ---: | ---: |
| intra_user_role | 54 | 0 |
| intra_apartat_permission | 596 | 0 |
| intra_role_permission | 0 | 87 |

Aquest estat actual substitueix la incertesa operativa de l'apartat anterior
sobre les assignacions pendents; no modifica ni reinterpreta el dump antic.
No cal emetre 737 candidats ni repetir els 650 permisos ja conformes.
El rol0 es conserva. No hi ha referències ambigües a posar en quarantena
en aquest snapshot; no s'ha relaxat el parser ni completat el catàleg.

Emissió amb el mateix `prepare_intra_rbac_backfill.py`, scope all,
SHA revisat i `--approve-function-read` segons C40. Les úniques 87 sentències
INSERT resultants són per a intra_role_permission, totes READ de navegació,
amb guards de hash exacte de font, existència de rol i absència de clau.
Cap escriptura a les altres sis taules, SIF, usuaris, flags o runtime.

Lliurament privat `intra-dev-permisos-funcionalitats-87.sql`, 47678 bytes,
SHA-256 40514d8ba010e47ea06bd24fcddb927846a3c007ee8f7552fd4504a0e645bbb2.
Conserva íntegres les 87 sentències del builder; després de la revisió del
snapshot actual i sota l'autorització EXEC07, s'ha seleccionat COMMIT en
la còpia d'aplicació, tal com preveu el procediment. El builder del repositori
continua emetent ROLLBACK per defecte. S'hi afegeix la mateixa consulta privada
de snapshot com a postflight; no és un segon migrador ni una activació runtime.
No es versiona l'SQL privat ni els IDs de les assignacions al repositori.

Validació offline: sis comprovacions sobre les sentències SQL exactes amb
SQLite en memòria i adaptadors SHA2/DUAL. Primera passada insereix87, repetició0,
sis taules preservades; una font canviada omet les seves assignacions, un rol
retirat no rep permisos; el builder rebutja rols desconeguts i grants ADMIN
preexistents no justificats. És simulació local, no prova MySQL/hosting.
Les guardes poden ometre files si canvia la font: un COMMIT sense error no
certifica completitud. El nou JSON ha de confirmar zero absències i preservació.

**PREPARAT i PROVAT offline; APLICACIÓ REAL PENDENT.** La resposta amb el
snapshot no és un rebut d'importació. No s'ha executat SQL remot. Pas següent:
importar aquest únic SQL a phpMyAdmin sobre intra_dev, sense canvis concurrents
de permisos, i retornar el JSON complet generat al final. Es manté SIF ajornat.


### Incidència phpMyAdmin 1064 i represa del mateix lot — 07/11/2026

La responsable retorna un error de MySQL 1064: la consulta mostrada comença
per WHERE, amb anàlisi estàtica «Tipo de declaración desconocida» a posició0.
Contrast amb el fitxer privat exactament lliurat (SHA
40514d8ba010e47ea06bd24fcddb927846a3c007ee8f7552fd4504a0e645bbb2):
el fragment és el sufix d'una sentència INSERT completa; no hi ha punt i coma
ni tall en aquell punt del fitxer. Això acredita la recepció d'un fragment
incomplet, però no prova si l'origen és selecció, còpia, importació o represa.
No atribuir-ho a una errada de la responsable o del parser sense evidència.
L'error no permet establir quantes files han quedat persistides.

Mateix artefacte privat actualitzat a versió2, sense alterar el builder:
91 sentències completes (USE, START TRANSACTION, 87 INSERT, COMMIT i el
SELECT JSON de postflight), una per línia. Les 87 sentències són equivalents
token per token amb el lot revisat; només canvia l'espaiat exterior als
literals. Es mantenen hashes de font, rol existent, claus absents i l'abast
exclusiu intra_role_permission READ. Cap DDL, SIF o altres taules modificades.

Fitxer `intra-dev-permisos-funcionalitats-87.sql`, versió2: 44033 bytes,
SHA-256 4baec441bbb8c864a5e334c6269c35422162b83d9065a3e1fe1abc81e0d4b02d.
La versió1 es conserva en l'historial; per reprendre, descarregar la nova
i importar-la sencera amb la pestanya Importar de phpMyAdmin, des del
principi i sense ometre consultes, no executar un WHERE aïllat.

Validació: 88 escenaris locals de represa (0..87 primeres files ja persistides)
insereixen exactament les absències i acaben amb87 permisos, sense duplicats
ni canvis a les altres sis taules. També es conserva la simulació prèvia de
sis comprovacions. SQLite amb adaptadors no és MySQL; no s'afirma prova al
hosting. Cap escriptura remota de l'agent. El bloc continua pendent de rebre
el snapshot JSON posterior complet abans de declarar-lo VERIFICAT.


### Postflight rebut: 69/87 READ i 18 absències concretes — 07/11/2026

La responsable aporta `Texto pegado(2).txt` després de l'INSERT. JSON íntegre
de les set relacions; SHA dels bytes:
0810be7c1ecf83699d68f866b07c70b02bff73db5eba1bb13e10dedb4adf9a13.
SHA canònic calculat pel mateix builder:
1d0ab412b242fc6284d63819b4d640bbc1382abbb9d2d9d575d99ab2aa6ff2e3.

El postflight acredita54 vincles d'usuari,596 permisos d'apartat i69 READ de
funcionalitat, tots justificats per les fonts actuals. Falten18 READ.
Les sis relacions restants són íntegrament iguals al snapshot anterior,
comparades per contingut de fila, sense atribuir diferències a l'ordre JSON.
No hi ha rols/camps ambigus, permisos extra ni eliminacions. No declarar
el lot acabat només perquè la responsable indica haver fet l'INSERT.

Les18 absències coincideixen exactament amb les primeres18 sentències del
lot original; els69 elements restants sí que consten. Aquest patró és
compatible amb una execució parcial però no acredita la causa operativa
ni quin dels intents va persistir les files. No inferir una fallada del
hash de font: les fonts del snapshot són iguals i el mateix rol1 apareix
en permisos posteriors conformes.

Continuació amb el builder canònic sobre aquest nou snapshot, mode STRICT,
scope all i semàntica READ C40. S'emet només el subconjunt absent; les54 i596
files ja conformes i les69 noves no es reescriuen. Lliurament privat addicional
`intra-dev-permisos-pendents-18.sql`,10756 bytes, SHA-256:
3af9c7c1de616d71a84c343e36e06200d53f8ebbfb3bd8afa4292107f1ce49fc.
22 sentències completes en una línia cadascuna: USE, START TRANSACTION,
18 INSERT canònics, COMMIT autoritzat per EXEC07 i el mateix SELECT JSON.
No modifica el builder, SIF, flags, catàleg, ACL legacy ni altres taules.

Validació offline del subconjunt sobre l'estat real aportat:19 escenaris
de represa (0..18 dels pendents ja presents), sempre resultat87, preservació
de les altres sis relacions i repetició exacta amb0 insercions. Simulació
SQLite amb SHA2/DUAL; no prova MySQL/hosting ni aplicació remota de l'agent.
Les fonts privades i l'SQL amb IDs continuen fora de Git.

**VERIFICAT PARCIALMENT segons el snapshot aportat; falten18.**
Importar aquest fitxer complet des del principi a intra_dev, sense ometre
consultes, i retornar el nou private_rbac_snapshot_json. L'objectiu continua
54/596/87, zero absències i preservació; SIF continua al seu altre front.


### Tancament del bloc de permisos normalitzats INTRA — 07/11/2026

<a id="rbac-intra-verificat-2026-11-07"></a>

Rebut final de la responsable: `Texto pegado(3).txt`. SHA-256 dels bytes:
8b01a2013d2afb1b77a1680869a0d110a637ee0be15c293f3287c92fc1cb19d6.
SHA canònic del snapshot segons el builder existent:
9c5cbca76780a1956bce42693f50dcb75c29b5b3a6d0db585b134e2be12302ef.

| Relació | Existents | Esperades | Absents |
| --- | ---: | ---: | ---: |
| intra_user_role | 54 | 54 | 0 |
| intra_apartat_permission | 596 | 596 | 0 |
| intra_role_permission | 87 | 87 | 0 |

El mateix analitzador canònic accepta el snapshot íntegre en mode STRICT,
sense camps ambigus, duplicats ni permisos existents aliens a la font.
La comparació per contingut de files amb els dos snapshots anteriors
confirma que rols, usuaris, apartats, funcionalitats, intra_user_role i
intra_apartat_permission es conserven íntegrament. Des del rebut parcial
s'han afegit exactament18 READ, sense eliminar cap dels69 ja verificats.

**APLICAT per la responsable i VERIFICAT segons el postflight aportat:
bloc de migració dels tres dominis RBAC complet.** No cal repetir l'SQL
de87 ni el suplement de18, ni tornar a demanar aquest snapshot. La sortida
PREVIEW_ONLY és el mode d'anàlisi local de l'evidència, no significa que
les files siguin candidates encara absents. El flag d'aprovació de l'emissió
no s'activa en aquesta lectura sense emissió; la semàntica READ continua
aprovada per C40 i l'execució per EXEC07.

Aquesta evidència certifica les relacions de dades indicades en el snapshot;
no acredita desplegament del gestor de permisos, substitució de l'autoritzador
legacy, activació de SUPERADMIN/flags o validació HTTP. L'agent no ha executat
SQL remot. La documentació de tancament és a #1605, encara sense merge.

Es manté l'abast EXEC07: el suplement no fiscal i IDPAG ja verificats no es
repeteixen; SIF i les projeccions que en depenen esperen l'altre front.
El tancament RBAC no declara acabada la migració econòmica global.


## Continuació no fiscal després de RBAC: conciliació completa de les còpies

Encàrrec vigent «continuem», dins EXEC07, després del tancament54/596/87.
Revisats a818fc1 els quatre components academic/gestio_admin/intra/web_content,
data_transformations.json i el reconciliador canònic de còpies actuals.
Els95 orígens classificats no són95 imports pendents. Les còpies del suplement,
els permisos i IDPAG ja acreditats no es repeteixen.

Els historials nous de preus/quotes, intents, notificacions i consentiments
tenen polítiques explícites sense síntesi retrospectiva. Les taules buides
de runtime no constitueixen per si soles omissions de dades. Els contractes
USOC i la configuració DEV requereixen la seva evidència pròpia; no es dedueixen
ni s'activen per completar un recompte. UC011/SIF i les projeccions WEB
dependents segueixen ajornats en aquest front.

Pas independent identificat: `reconcile_current_copy_targets.py`
(blob e6bfbf8b71e2c922c2f988083e168b9bae5dcbda) compara totes les files originals
dels dominis copiables, incloses les que no eren als lots incrementals.
La verificació del lot3041 no és una comprovació íntegra d'aquestes files
preexistents. No s'ha identificat encara cap nova cohort absent de destí
que es pugui autoritzar/emetre sense aquesta lectura actual.

Les entrades del reconciliador són els dos originals pinats i tres exports
actuals amb SHA propis: web_dev, gestio_dev i intra_dev, estructura i dades.
Els exports complets trobats per aquests noms continuen essent del28/10;
els JSON nous d'INTRA cobreixen set relacions de permisos, no tota la BD.
No reutilitzar el dump antic com si reflectís el destí posterior a les càrregues.

Preparat localment el mateix reconciliador i les seves dependències canòniques;
arrencada CLI --help correcta, sense connexions ni comparació encara executada.
Mantenir `preserve-legacy` només dins la política temporal ja aprovada.
Les32 files d'usuaris i2 funcionalitats avançades, així com divergències
deliberadament preservades, no es convertiran automàticament en UPDATE per
fer coincidir l'original. Qualificar-les amb les decisions i els rebuts vigents.

Entrada pendent concreta: tres exports actuals, un per BD, format SQL amb
estructura i dades, opcional ZIP amb un sol SQL per fitxer. Amb les entrades,
executar la comparació existent, separar absències reals de preservacions
aprovades i preparar només les correccions concretes que corresponguin.
Cap nou migrador, paquet fiscal, escriptura remota o repetició de Q07.
Aquest registre no acredita conciliació global ni finalització de la migració.


### Rebut estructural més recent consultat en reprendre les dades — 07/11/2026

Consultats íntegrament `c51-triggerless-apply-result.php` i
`c51-triggerless-checkpoint.php`, tots dos amb execució07/11/2026
04:32:01 UTC (05:32:01 Europe/Madrid). Resultat
PRISMA_C51_TRIGGERLESS_DECLARATIVE_RUN_V1, mode APPLY,
BLOCKED_REVIEW_REQUIRED, sif_dev i servidor esperat. Ledger59 abans/després;
canonical149_complete=false, schema_actions_executed=0,
business_dml_executed=0, trigger_ddl_executed=0 i tres accions ja existents
verificades. L'acció004, usoc_validation_decision, s'atura amb PDOException,
MySQL1064/SQLSTATE42000. Cap afirmació de completitud o de nous DDL executats.

#1606 consultada a fd06e1f314d72ca249910bbcbdb0d8d14861ac7c, oberta i sense
merge. Es conserva el seu propietari; aquest front no corregeix l'aplicador
estructural ni torna a executar-lo. La condició d'esperar la migració de
l'altre xat no està acreditada com a complerta amb aquests rebuts.

La llista d'uploads posterior al postflight INTRA no conté els tres exports
complets actuals demanats: només el JSON INTRA final ja consumit i els dos
rebuts estructurals anteriors. El reconciliador complet no s'ha executat
sobre dades antigues presentades com a actuals. No hi ha connexió remota
directa habilitada a les BD en aquesta sessió.

Revisada la via d'exportació disponible del paquet: el postflight existent
consumeix exports SQL/ZIP explícits; el panell complet C51 conserva els seus
predecessors i no es pot avançar artificialment a les fases finals. No es
crea un importador rival ni es modifica el panell per saltar-les.
La continuació no fiscal preparada segueix necessitant exports actuals
web_dev, gestio_dev i intra_dev; els lots verificats i RBAC no es repeteixen.

**Cap nova escriptura de dades en aquesta passada.** Bloqueig material:
estat actual dels destins no fiscals pendent; predecessor estructural SIF
encara bloquejat. L'autorització de continuar la migració segueix vigent.


## Conciliació completa de còpies no SIF — 07/11/2026

<a id="copies-nosif-2026-11-07"></a>

**EXEC-MIGRACIO-PRESERVACIO-DEV-I-CONCILIACIO-COPIES-2026-11-07-08.**
Encàrrec de continuació de dades dins EXEC07. Meriem aporta els tres exports
actuals; queda SUPERADA la manca material d'aquestes entrades descrita a les
seccions anteriors. No es repeteix cap lot ja aplicat.

### Entrades i execució

Originals contrastats contra els pins canònics del 29/10; els tres destins
nous s'identifiquen amb empremtes pròpies, sense substituir aquells pins.
Capçalera phpMyAdmin dels destins:07/11/2026, 05:42:10 WEB, 05:42:38 GESTIO,
05:42:26 INTRA; aquests literals d'exportació no proven per si sols la
identitat física del servidor ni una transacció comuna entre les tres BD.

| Entrada | SHA-256 |
| --- | --- |
| gestio (2).sql original | 291a0e8c7fb1611296e58cb126c40fc9c9660ca5fd72f1ddc8f6ae9e93a06e9f |
| intranet_prisma (3).sql original | 9bfb0551673f81351d24d172195c7590da2cc9065b7058c12ed36183ec37b80d |
| web_dev (5).sql actual | b4aec3f9953c2519f67088470c9bfeb55e4b7de28bff93b1a782d21ceac6fc3d |
| gestio_dev (5).sql actual | a942bd77c871bc7a95936eabe2df0a9df307ed6c1aa497c74376d2af3934aa1e |
| intra_dev (5).sql actual | db51d06c0fb90588a5c794fb9d2cf0e45a5a06fad5cfcab920ca531b03773516 |

Executat sense canvis el reconciliador canònic de còpies actuals, blob
e6bfbf8b71e2c922c2f988083e168b9bae5dcbda, amb preserve-legacy. Cobertura
de taules/camps DDL i INSERT comprovada, 85 taules:62 WEB, 12 GESTIO i11 INTRA.
No absències, columnes pendents, files no classificades, files només al destí
ni bloquejos de cobertura dins aquestes projeccions.

| Esquema | Files originals presents | Coincidències del comparador inicial | Diferències inicials | Absents |
| --- | ---: | ---: | ---: | ---: |
| web_dev | 329076 | 329029 | 47 | 0 |
| gestio_dev | 166755 | 166755 | 0 | 0 |
| intra_dev | 1896 | 1862 | 34 | 0 |
| Total | 497727 | 497646 | 81 | 0 |

### Qualificació de les 81 diferències

- 32 files de web_dev.preu: només IMPORT, origen INT i destí DECIMAL. Tots els
valors són exactament iguals amb Decimal i el comparador existent
nonfiscal_batch_runner.verify_row_match aplicat a totes les columnes de cada
fila; exemple80→80.00. Cap canvi real d'import, arrodoniment o UPDATE necessari.
El comparador offline de literals continua retornant32 diferències: es
conserva el seu resultat cru, sense modificar codi, pins o flags per forçar PASS.
- 34 files INTRA:32 usuaris i 2 funcionalitats, dins la preservació expressa
EXEC02. No restaurar PASSWORD, IMG_PERFIL, ANTIBUG o ROLS antics. Les projeccions
de les set relacions RBAC del nou dump són idèntiques per contingut al
postflight final ja acceptat (SHA8b01a2013d2afb1b77a1680869a0d110a637ee0be15c293f3287c92fc1cb19d6).
Es conserven 54/596/87; no s'ha generat ni aplicat cap permís nou.
- 14 files de web_dev.descomptes_grup: únicament NUM_ALUMN_MIN9→10. Es conserva
la resta de camps, inclosos preus i vigències. DEC-UC118-PRESENTACIO-INTERVAL-OBERT-
2026-11-03-01 ja documentava la correcció concreta de DOL; no s'ha extrapolat
la seva aprovació a les altres files sense preguntar.
- 1 fila de web_dev.promocions: MES05→TOTS, USED1→0 i canvis de DATAF/ANTIBUG.
No deduir intenció ni autoritat per la data més recent. L'estat actual té
caducitat30/11/2026; la identitat i els valors exactes queden als arxius privats.

### Aprovació expressa de preservació de les 15 files WEB

Pregunta concreta a Meriem en aquest xat, 07/11/2026: conservar els 14 trams
amb mínim 10 i la promoció identificada amb USED=0,MES=TOTS i caducitat
30/11/2026, explicant que restaurar l'original desfaria aquests canvis.
Resposta seleccionada literal: **«Conservar tots dos (Recommended)»**.

**ACORDADA per Meriem:** les 14 files de trams i la promoció concreta són
canvis DEV intencionats que es conserven. Alternatives presentades:
conservar només els trams i preparar restauració guardada de la promoció;
o deixar les diferències pendents. Cap d'aquestes alternatives s'ha executat.
Abast exacte: les 15 files divergents dels exports amb els SHA anteriors,
no una excepció genèrica sobre aquestes taules, no prevalença de timestamps,
no concessió de saldo, consum de promoció, síntesi històrica o canvi fiscal.

**SUPERADA PARCIALMENT PER aquesta aprovació** la pendència de qualificació
material d'aquestes15 files WEB; la revisió inicial crua no es reescriu.
EXEC37 continua acotada a les 18 taules originals: no se n'amplia l'allowlist.
Les15 files es preserven tal com són; no necessiten SQL ni un nou writer.

### Resultat i límits

**VERIFICAT OFFLINE sobre els exports aportats:** presència de 497727/497727
files de còpia;497678 amb contingut equivalent després de qualificar els 32
imports;49 divergències preservades per aprovació (34 INTRA+15 WEB).
**Bloc de presència i conciliació de contingut de les 85 taules TANCAT amb
preservacions explícites.** Cap nou INSERT, UPDATE, DELETE o SQL remot de
l'agent, cap lot corrector necessari per aquestes projeccions.

El JSON cru conserva all_copied_rows_reconciled=false i review_required=true
per la seva política de literals; la conclusió qualificada s'adjunta com a
evidència separada, no com a salt dels guards del panell C51. No s'han executat
proves MySQL ni alterat el codi de comparació. La comprovació numèrica i la
preservació RBAC s'han executat amb els lectors/comparadors existents.

Exclusions vigents: web_dev.params, gestio_dev.factures/facts_rels, intranet
retirada, dominis no copiables/derivats i SIF. Les65 còpies administratives
mantenen l'evidència prèvia; no es compten com a nova verificació en aquestes
85 taules. Ni claus foranes globals, ni configuració de runtime, ni cutover,
ni activació d'autorització, ni migració històrica fiscal queden certificats.
No s'inventen notificacions, consentiments, quotes o preus històrics per omplir
taules noves. global_migration_complete i ready_for_cutover continuen false.

### Coordinació estructural SIF actualitzada, sense intervenció

Llegits íntegrament els rebuts c51-triggerless-resume-result.php i
c51-triggerless-checkpoint(1).php del 07/11/2026, 04:45:01UTC: mateix contingut,
BLOCKED_REVIEW_REQUIRED, 29 accions d'estructura executades, 9 existents
verificades i5 ajornades; ledger59→59, canonical149_complete=false,
trigger_ddl_executed=0 i business_dml_executed=0. El bloqueig ara és l'acció044
web_invoice_relation_outbox,MySQL3780. El marcador de represa aportat acredita
inici, no finalització. SUPERADA la localització anterior del bloqueig004;
no la dependència d'esperar la completitud estructural verificada.

SIF, pagaments, saldos, numeració, registres fiscals, línies de factura,
canvis i els enllaços UC011 continuen per la seva via canònica quan l'altre
front acrediti els predecessors. No es modifica el codi/paquet de #1606.
Documentació en #1605, revisada des de8f7ac46889b6b411ee98c574aec01b37ae994752;
no merge a main ni desplegament.

Evidència qualificada privada: conciliacio-copies-no-sif-2026-11-07.json,
SHA-256 b1df7d20c8aeb4bb6be1a707fb34851435fd549b95022be49a6b0c7c9fcdf615.
Informe canònic cru: SHA-256
50525c544b93e75939f48e1413e5b74b7c0fad9d2429604b2aed401fcbee7b73.


## Continuació: factures administratives i bloqueig de represa SIF — 07/11/2026

Encàrrec vigent de Meriem: «continua la migracio». Es manté EXEC07: cap
escriptura SIF mentre l'altre front no n'acrediti els predecessors. Les
85 taules i les 15 preservacions WEB d'EXEC08 continuen tancades; no es
repeteixen els seus lots ni es demana una nova aprovació.

### Comparació completa del domini administratiu exclòs de les 85 taules

Executat sense canvis reconcile_administrative_invoice_history.py, blob
6bff6a7d5127b676f4e96580e3fda28ff9c0c1ea, sobre gestio (2).sql original pinat
291a0e8c7fb1611296e58cb126c40fc9c9660ca5fd72f1ddc8f6ae9e93a06e9f i
gestio_dev (5).sql actual
a942bd77c871bc7a95936eabe2df0a9df307ed6c1aa497c74376d2af3934aa1e.
Es comparen els 24 camps originals de gestio_dev.factures, per ID original,
amb cobertura DDL/INSERT i recomptes verificats.

| Resultat | Files |
| --- | ---: |
| Originals presents al destí | 64472 |
| Coincidències literals dels 24 camps | 64441 |
| Absents / exclusives del destí | 0 / 0 |
| Grups de clau ambigua / claus nul·les | 0 / 0 |
| Diferències literals | 31 |

No cal una altra còpia administrativa: les 65 ja aplicades no es repeteixen.
La presència completa no converteix les 31 divergències en dades acceptades
ni declara reconciliació fiscal o documental.

### Explicació dels 17 àlies i delimitació dels 14 casos restants

Reutilitzada l'opció existent de lectura del snapshot SIF ORIGINAL pinat
09ad0d97dfbe7ee9396a08a0eb82b5a1adf2743ec8973942dcbaddfca4ec43e9.
Cap connexió al servidor ni canvi al front estructural. L'eina comprova
relació HISTORIC_LINK única, factura D/HISTORICAL/NO_VERIFACTU/MIGRACIO,
operational_event i sif_audit_event concordants, identitat i payload que
referencien DEC-DATA-HISTORICAL-D-ARCHIVE-2026-10-14-01.

Els 17 casos que només difereixen en num queden EXPLICATS dins aquell snapshot
amb l'àlies d'arxiu existent. No es reverteix la numeració. El resultat
conserva CHECKED_PINNED_SIF_SNAPSHOT_NOT_LIVE i
live_immutable_audit_verified=false: no s'ha verificat l'auditoria immutable
actual del hosting ni s'ha aprovat cap importació.

Els 14 casos restants queden identificats en un subconjunt privat exacte:
1 amb import+observacions, 2 només observacions, 2 data, 1 data_pagament,
2 factura_relacionada, 4 data_pagament+forma_pagament i 2 ordre.
No es dedueix quina versió preval, no es reclassifica un cobrament i no es
crea cap UPDATE de factures. El seu tractament continua al propietari UC011,
amb els valors abans/després disponibles; no es crea un segon importador.

El JSON canònic conserva 31 divergències i review_required=true, i separa
17 explicacions de 14 pendències. Els fitxers JSONL amb IDs i valors romanen
privats, fora de Git. Empremtes d'evidència:
- Informe agregat: cba11810b85049365a0fe75b4e86fa79c1b3dc2dc0fa0caafe8bf30bafdd5262.
- 31 casos: d88e2693a3a80d05337b5ae83b199468e37e0fbbd213d815c9500a8c462d787f.
- 14 pendents: 5f55c735d294e28d1d3d27c88adb563c2c5fca3df0c9e0a0eac7e2e0d0997621.
- Lliurament conciliacio-factures-administratives-2026-11-07.zip:
  9416c8529a86bd26bf6e18237e088d069ab06b8199d5defd0d7d80e7433b1540.

Validació offline real dels dumps, integritat dels casos i ZIP; no nova prova
MySQL/PHP, SQL remot, DML/DDL, canvi d'allowlist, permís, ledger o estat C51.
El ZIP és evidència de revisió i no conté cap fitxer executable ni SQL a importar.

### Rebut estructural posterior llegit

c51-triggerless-resume-044-result.php, execució 07/11/2026 04:58:01 UTC:
BLOCKED_REVIEW_REQUIRED, codi
C51_TRIGGERLESS_RESUME044_PREVIOUS_REPORT_AND_CHECKPOINT_SHA_MISMATCH.
schema_actions_executed=0, business_dml_executed=0, trigger_ddl_executed=0,
declared_149_canonical_complete=false. Els camps de ledger són null:
no equivalen a un ledger buit. previous_successful_schema_actions=29
referencia l'execució anterior, no 29 accions noves d'aquest intent.

#1606 consultada a 0740b91c1b27d5e08a34ff3ac4c8fb84d338fd53, oberta.
No s'ha alterat el seu aplicador, rebut, checkpoint o guard ni s'ha intentat
saltar l'error. SUPERADA la descripció de l'últim intent com a bloqueig
MySQL3780: la represa més recent es bloqueja abans per la vinculació de rebuts.
Això no acredita que el problema físic044 estigui resolt.

**Continuació material pendent:** l'altre front ha de completar la seva
represa estructural; després aquest xat continua el mateix importador
històric UC011 amb els seus predecessors i les evidències de dades.
Cap manca de còpia detectada que justifiqui ara un nou INSERT no SIF.
global_migration_complete=false; aquesta continuació és en #1605, sense merge.


## EXEC-MIGRACIO-CONTINUACIO-DADES-SIF-2026-11-07-09 — continuació unificada

**ACORDADA expressament per Meriem el 07/11/2026.** Font literal:
«es que crec que te deixare a tu seguir amb la migracio de les dades tambe
del sif perque no aconsegueixo avançar i ja que has trobat el ritme segueix».
La responsable deixa continuar el treball sense la seva presència i demana
avanç material. No cal tornar a demanar autorització general per preparar,
conciliar o continuar els lots de dades dins dels acords existents.

**SUPERADA PARCIALMENT PER EXEC09** la pausa organitzativa de les dades SIF
d'EXEC07 mentre acabava l'altre xat. Aquest front #1605 assumeix la continuació
de les dades WEB/GESTIO/INTRA/SIF. Es reutilitzen els importadors UC011, els
repositoris i els lots qualificats; no es crea un segon escriptor. L'estructura
i les dependències de #1410/#1606 es consulten i es concilien abans de qualsevol
aplicació, sense presumir que l'altre xat ha rebut una notificació.

Els lots no fiscals ja verificats es preserven. Les exclusions SL, els vincles
ajornats, les proteccions d'identitat/material, la numeració, la cadena fiscal
i l'absència de nous cobraments inferits continuen vigents. La instrucció de
continuar no resol per si sola cap divergència monetària ni amplia cohorts
finits. Es manté el límit de no crear/modificar/eliminar triggers a sif_dev.

**Punt estructural de represa corregit:** la conciliació aportada
`c51-sif-dev-ledger59-conciliacio-2026-11-07.md` acredita 59 noms/hashes
concordants amb els 149 SQL de current91-c51, digest ordenat
`4d41d9b97384e1e2df79965960bde0838e3daa1adb217415f431842f3124f281`.
El resum resume064 acredita 39 accions aplicades, 58 verificades, 13 diferides,
zero DDL trigger i zero DML de negoci; completitud canònica i contracte físic
complet continuen falsos. SUPERADES com a últim estat les referències anteriors
al bloqueig resume044; no repetir els 59 registres ni resume064/C52R/C54.
C54 consta no executat segons la responsable. Cap ledger manual o substitució
de guards per fer passar el bloqueig UC010.

**Lliurament i límit actual:** continuació DOCUMENTADA en aquesta branca,
anàlisi offline en curs sobre snapshots pinats; sense accés directe acreditat
a MySQL/FTP del hosting i sense SQL remot de l'agent. Quan calgui execució de
l'operador es lliurarà el pas concret amb els seus predecessors i postflight.
L'alternativa de reiniciar/reimportar els dumps o crear un nou paquet executor
queda descartada: es recupera el material C51 ja qualificat i se separen les
evidències de preparació, prova i execució real.

### Resultat material d'EXEC09 — recuperació C51 i dades SIF

Recuperat de Drive el ZIP C51 original de 55019398 bytes, SHA-256
`76ecf74acb8bfee812ec9eea6135d30aeeac8c91bd34850776f0c465d21b3cde`.
No s'ha reconstruït ni alterat. Comprovades les 971 fonts amb el verificador
canònic i el manifest congelat del build
`1ab5b6493a00a7bcecf24f4ee03998f1e399c534`. Bootstrap Python existent
executat amb els 800 materials verificats: estat exacte
OFFLINE_CONTROLS_PREPARED_NOT_DOMAIN_VALIDATED. No hi ha PHP/MySQL local;
aquesta execució no es presenta com una nova reproducció de les proves
natives històriques C51.

Contrast complet del snapshot SIF inicial: 63977 factures històriques amb
línia i imports totals concordants, 77390 relacions, 12056 pagaments i
12056 assignacions. No orfes en aquests enllaços ni claus d'idempotència de
factura duplicades. La presència d'aquestes files no acredita el destí actual.

| Bloc | Resultat executat offline | Pendent real |
|---|---|---|
| Documents C51 | 374 materials exactes corresponen als absents d'associació: 81 A i 293 R | Importar pel servei canònic després dels predecessors |
| Identitat i imports | Número original i import preservats; cap col·lisió visible o de sèrie/any/seqüència al snapshot inicial | Repetir comprovacions al destí actual |
| Pares R | 293/293 UUID, ID original i número concordants amb els pares ja presents | Mantenir lineage en la transacció canònica |
| Seqüència | 65 documents superen la seqüència inicial; 309 no la superen | Els 65 requereixen el recorregut finit de coexistència; tots 374 requereixen cobertura legacy |
| Pagaments i fons | 722/722 diferències explicades; 12930 moviments i 923 relacions de procedència contrastats | 49 arrels de fons pendents sobre rebuts ja existents |
| Rebuts recuperats | 3 notificacions TPV concordants amb les fonts i cobertura before-pay | Revisió d'admissió i duplicats actuals; 1200 casos sense rebut recuperat |
| Còpia administrativa | 17 àlies D ja explicats; aprofundits els 14 conflictes protegits | Cap UPDATE fiscal autoritzat per aquesta anàlisi |

El detall de pagaments, proves i límits continua a
[EXEC06](EXEC-MIGRACIO-RESOLUCIO-PAGAMENTS-2026-11-07-06.md).
Els saldos nets de fons atribuïts no són crèdit lliure. En el snapshot,
factura_registres i fiscal_queue són buits i totes les factures són
HISTORICAL/NO_VERIFACTU: no es fabriquen registres AEAT per omplir taules.
Les taules modernes de canvi de curs buides no es confonen amb absència de
traspassos històrics, que sí consten al registre de fons.

**Els 14 conflictes conserven els valors crus.** Un desacord d'import de
20 EUR requereix documentació de rectificació/retorn; un altre cas de nota
ja té una correcció d'import registrada i concordant; dos desacords d'any,
dos components de numeració i dos grups documentals queden protegits.
Una zero-date explica absència de data; quatre anotacions de data/banc no
proven rebuts. La nota restant de retorn té la rectificativa corresponent
recuperada entre els 374 materials C51. No s'aplica prevalença genèrica de
l'original sobre una factura històrica ni s'infereixen devolucions bancàries.

### Dependència exacta de l'importador i següent execució

El CSV ledger59 aportat **no registra**:
- `2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql`.
- `2026_11_04_000001_add_historical_invoice_coexistence_hold.sql`.

Això no prova per si sol absència física de les taules. El servei
`HistoricalInvoiceMigrationService` crida dins la transacció
`HistoricalInvoiceLegacyCoveragePreflight` i exigeix taula, hash canònic al
ledger, cobertura completa i tots els grups bloquejants a zero. Per tant,
**no hi ha una via independent per aplicar ara els 309 que no superen la
seqüència**. Crear una taula o escriure manualment el ledger no compleix el
contracte. El material preparat no és un permís d'execució.

Font estructural #1606 consultada a
`a280e4e1d804b7d489f6ba4028015b90dd5797ff`, sense modificacions. Es preserva
la restricció actual de triggers i no s'executa el següent SQL UC010 del
runner que conté DDL de triggers. El nou encàrrec de dades no anul·la aquesta
restricció ni activa l'aprovació antiga continguda en la guia immutable.

Per a la represa: obtenir export **actual** de sif_dev i l'últim rebut
estructural, conciliar-los amb aquests materials i recuperar la continuació
del runner canònic. Després del preflight físic admissible, aplicar els lots
C51 existents amb permisos vinculats al destí i validar el postflight.
No tornar a demanar els originals, no reexecutar C54/resume064, no regenerar
UUID, no alterar el perfil i no ampliar els sis vincles ajornats ni SL121.
Les 49 atribucions i els 3 rebuts recuperats conserven circuit de revisió
separat: no s'injecten en els 374 payloads documentals.

**Estat:** codi/documentació en #1605, 55 proves Python PASS, reconciliador
complet executat sobre els inputs pinats. No SQL remot, nous registres de
negoci, desplegament o merge. Les 374 factures no s'han importat al hosting.
La migració global i ready_for_cutover continuen false.

### Evidència privada conservada

S'han actualitzat els lliuraments existents, sense crear un nou executor:
- [Lots i resolució de pagaments, versió 2](https://chatgpt.com/library?file_id=libfile_f0b7d67583888191b424b1d783625c04&account_id=personal):
  SHA-256 `a064605c622e942c2c0d7b706b8931d8d3176ee36fe03a5cbc5e2d6a56a158f3`.
- [Conciliació administrativa i recuperació C51, versió 1](https://chatgpt.com/library?file_id=libfile_a87571206b548191a7f958eaad902b22&account_id=personal):
  SHA-256 `15805af9ed9bebb62f5093d50c1fe9a62fa0ad061595c88e53cdeb047aa24b3f`.

Manifest de recuperació:
`ebc5222bbcb9c4139310a38ab1c3ac6c2a50ba955653a84dd894f5276319ba93`.
Qualificació dels 14 conflictes:
`5f5e8cf1927c80ffb13e2c4fb82515ebe9ce86ca9ceea35086d0fe9ba8d06f44`.
IDs de persones, imports individuals, correus i dumps es conserven privats.


## EXEC-MIGRACIO-INVENTARI-I-COMPLETITUD-DADES-SIF-2026-11-07-10

<a id="exec10-inventari-sif-actual-2026-11-07"></a>

**ACORDADA la continuació de l'encàrrec per Meriem el 07/11/2026.** Font literal:
«sí i omplir totes les taules que estan buides que no haurien d'estar buides»,
després d'aportar l'enllaç Drive de l'export actual. Objectiu: completar les
dades que corresponguin a cada domini, incloent taules actualment buides.
Es manté EXEC09 i el seu àmbit; no s'aproven operacions econòmiques inventades,
activació de drets o registres fiscals només per eliminar recomptes zero.

**SUPERADA PER aquesta recepció** la petició d'un export actual de sif_dev
que figurava al punt de represa d'EXEC09. No tornar-lo a demanar. La carència
actual és l'execució física qualificada del predecessor, no l'absència del
dump. Es preserven les comprovacions de còpia i les excepcions ja acordades.
Alternatives descartades: reimportar el dump complet, construir un altre
escriptor o aplicar INSERT/ledger manuals per avançar el comptador.

### Entrada, integritat i preservació verificades offline

Export aportat: **sif_dev (7).zip**, 152579899 bytes; un SQL de 1239065250
bytes, capçalera local 07/11/2026 10:05:47 Europe/Madrid. CRC del ZIP verificat.
La capçalera no acredita per si sola la identitat física ni l'estat posterior.

| Material | SHA-256 |
|---|---|
| ZIP nou | d938f729a48644826b8b55477ae923b40f1564acf15f2545bf5183c4755fc533 |
| SQL nou | 844a78eb9aa506846259d1201a62fd3095af3016e740bc9b40caaf87c56744e8 |

Inventari: **169 taules, 26 amb dades i 143 buides**. Totes tenen correspondència
amb el catàleg de migració immutable; s'ha adjuntat la classificació completa
amb recompte, acció i font. Això és cobertura de l'inventari, no una certificació
funcional de cada domini ni de la correcció de totes les taules buides.

Executat sense modificar audit_baseline58_data.py, en directori privat fora
de Git i amb els dos snapshots pinats. Resultat canònic **REVIEW**, preservació
estricta **PASS**: 79 taules, 749050 files originals/destí/coincidents, zero
absències, divergències amb PK o files només al destí. La revisió UC010 de
sif_declaration/sif_version_state es conserva; no es transforma en PASS global.

Comparació addicional de 23 taules del nucli i de les 113006 files de
commercial_operation: mateixos camps originals, sense absències ni canvis.
Les dues columnes noves de enrollment_fund_movement són NULL en totes les
files; no s'atribueixen nous vincles de factura. El conjunt cobreix les
**1104587 files de dades preexistents** de les 25 taules no buides, excloent
sif_schema_migration. Els **59 noms/hashes del ledger** concorden amb els
149 SQL canònics. No s'ha escrit ni reinterpretat cap registre del ledger.

La identitat de factures, línies, relacions, pagaments, assignacions, seqüències
i fons es conserva respecte al snapshot ja conciliat: els 374 documents
pendents, les 49 atribucions absents i els conflictes protegits continuen
vigents en el nou tall. No es presenten com a aplicats.

### Classificació de les 143 taules buides

| Grup | Taules | Tractament |
|---|---:|---|
| Mancança amb projecció canònica confirmada | 1 | historical_invoice_legacy_coverage: 63977 files pendents |
| Documents originals necessaris | 1 | factura_documents: calen els bytes i la custòdia |
| Font i admissió del propietari | 9 | Saldos lliures, drets, justificants, identitats i USOC |
| Projeccions UC047 | 4 | Productor de projecció sobre estat conciliat; no copiar journals |
| Configuració/autorització/versionat | 8 | Provisionament real, sense seeds genèrics |
| Sense càrrega històrica automàtica acreditada | 120 | Productor/esdeveniment si escau; zero no certifica funcionalitat |

Les 22 taules que necessiten font, productor o configuració queden obertes.
Tampoc es declara funcionalment correcte el zero de les altres 120. Totes les
factures del tall són HISTORICAL/NO_VERIFACTU: no crear factura_registres,
fiscal_queue o intents AEAT ficticis. Els traspassos històrics contrastats
continuen al registre de fons, no equivalen a execucions modernes de canvi
de curs que es puguin reconstruir amb dates inventades.

Hi ha **2342 marques legacy de PDF generat dins l'àmbit SIF**, incloent els
documents preparats C51; no s'han recuperat els bytes dels PDF amb aquest
export. La marca no prova la disponibilitat d'un original ni autoritza a
regenerar-lo i registrar-lo com a original custodiat.

REGAL: 610 files originals, 590 utilitzades i 20 no utilitzades; 19 d'aquestes
tenen marcador FACT_REL. El productor existent HistoricalGiftEntitlementBackfillService
exigeix factura ISSUED+PAID, relació REGAL i CHARGE confirmat. Les factures
actuals són HISTORICAL: **cap candidat compleix l'estat ISSUED**. No canviar
l'estat fiscal ni activar drets per fer-les admissibles. REGAL continua amb
la seva política ajornada; aquest recompte no n'aprova l'activació.

Errata de lectura detectada al catàleg congelat:
commercial_course_invoice_coverage es relacionava amb cobertura abans de
pagament, però el seu SQL canònic 2026_10_11_000002 diu explícitament que no
es fa backfill automàtic. És diferent de invoice_before_payment_coverage,
que ja té 1260 files. Es registra l'errata sense editar el material immutable,
els hashes ni el contracte del productor.

### Recuperació de les 63977 correspondències d'identitat

historical_invoice_legacy_coverage existeix però està buida. La migració
2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql no consta al ledger.
Estat inferit del dump: PARTIAL_TABLE_WITHOUT_LEDGER; no és una execució
del preflight PHP al hosting.

Comprovats 63977 orígens HISTORIC_WEB_FACTURES únics, UUID i idempotències
úniques, factures històriques corresponents, origen de línia i filiació R.
Zero conflictes en aquests controls offline; claims actuals zero. La projecció
privada conserva exclusivament les identitats existents, sense UUID nous,
INSERT generat ni permís d'aplicació.

La recuperació **ja existeix** a HistoricalInvoiceIdentityMigrationRecoveryGuard,
reutilitzada pel **pas 8 de MigrationRunner** a planStructurePrefix /
migrateStructurePrefix. Font SQL immutable SHA-256
04459db5d2da8145ea59eb5419155c7c0f81c57db7eb682314188580f93233b7.
El guard qualifica tots els orígens, metadades, claus i preflight; només
aleshores el runner executa la projecció canònica i registra la migració
després del postflight. No és una ordre per executar el pas aïllat saltant
els predecessors del prefix ni per utilitzar la ruta ordinària sobre una
taula parcial.

**Predecessor físic pendent:** el guard exigeix motors, columnes, índexs,
constraints i visibilitat directa de metadades TRIGGER a l'esquema. L'absència
de CREATE TRIGGER al dump no prova absència de triggers ni permisos reals.
La restricció de no crear/modificar/eliminar triggers continua vigent;
no executar el prefix ordinari que conté DDL de triggers ni C54/resume064.
Cal la continuació admissible del runner amb el contracte físic qualificat
del front estructural #1410/#1606. No s'ha creat un executor paral·lel ni
s'ha substituït un guard o registrat una migració manualment.

Després de completar aquesta cobertura, els 374 documents conserven el seu
circuit canònic; 65 requereixen addicionalment el hold de coexistència. Les
49 atribucions i els 3 rebuts TPV recuperats mantenen admissió separada.
El ZIP CLI preview de 374 casos només prova el builder sense connexió MySQL;
no resol aquest predecessor ni és un rebut d'importació.

### Lliurament i límits

Actualitzada l'evidència existent, **sense un altre paquet executor**:
[conciliacio-factures-administratives-2026-11-07.zip, versió 2](https://chatgpt.com/library?file_id=libfile_a87571206b548191a7f958eaad902b22&account_id=personal),
SHA-256 edfe67eca1821dbc1a5cd61c4d3b33505c733364a6829af4e3588ad5962e2420.
Inclou inventari de 169 taules, comprovació de preservació, projecció privada
de identitats, fonts i manifest; conserva les evidències anteriors. ZIP/CRC,
hashes, 169 entrades de l'inventari i unicitat de les 63977 identitats verificats.
Els dumps, identitats individuals i fitxers privats no es publiquen a Git.

**DOCUMENTAT i VERIFICAT OFFLINE** en #1605. Cap SQL remot, fila nova,
activació, canvi de numeració/cadena, enviament AEAT, merge o desplegament.
No s'ha fet una nova prova PHP/MySQL al destí. #1606 consultada a
a280e4e1d804b7d489f6ba4028015b90dd5797ff, oberta i sense canvis d'aquest front.
global_migration_complete=false i ready_for_cutover=false.


## EXEC-MIGRACIO-CARREGA-DADES-IDENTITAT-2026-11-07-11

**Encàrrec de Meriem reiterat i ACORDAT:** «el que vull es que migris dades».
El front #1605 continua les càrregues de dades. El paquet CHECKS61 i la seva
represa estructural corresponen a l'altre front; no es modifiquen ni es tornen
a demanar aquí. L'últim pla estructural aportat, 07/11 10:50 Europe/Madrid,
s'atura amb C51_SOURCE_SHA_OR_FILE_MISMATCH abans de qualsevol DDL/DML.
Aquest front no interpreta el seu error ni modifica els fitxers del seu propietari.

### Fase de dades acotada dins del runner existent

S'afegeix backfillHistoricalIdentityData al mateix MigrationRunner. Reutilitza
sense canvis el SQL immutable i HistoricalInvoiceIdentityMigrationRecoveryGuard.
No s'afegeix un escriptor fiscal ni es modifica la ruta de prefix, els seus
permisos o el ledger. El contracte físic complet d'aquesta taula, inclosos
els dos CHECK, FK, claus úniques, motors i visibilitat de triggers, continua
obligatori abans de la càrrega. No es retira cap guard per fer-la passar.

Aquesta fase omple exclusivament historical_invoice_legacy_coverage a partir
de les factures ja presents. No registra la migració d'estructura: la seva
completitud i successió continuen al mateix procediment canònic. Quan aquell
procediment arribi al pas d'identitat, el guard existent podrà comprovar les
correspondències ja presents sense repetir-les. **No és una execució aïllada
del pas8 ni una certificació de la migració canònica.** La dependència completa
de l'importador de les374 factures es conserva.

El perfil privat vincula sif_dev, el servidor ja identificat, 63977 orígens
i digest de quatre camps literals:
765e6880b3b197ca8d9b244e909814760cb19b0e6a610f156059b0045f20f853.
Font: export SQL844a78eb9aa506846259d1201a62fd3095af3016e740bc9b40caaf87c56744e8.
Es refusen canvis de font, identitat o servidor; la taula ha d'existir.
Es prenen el lock d'esquema del runner i locks transaccionals sobre orígens,
línies, claims i ledger. La projecció omet només claims complets ja qualificats.
Recompte i digest final han de coincidir; una discrepància provoca rollback.
Un resultat de commit ambigu exigeix revisió, no es reporta com a zero escrit.

S'han afegit proves d'orquestració amb dobles PDO/guard i una prova nativa
MySQL8.0.40 en servei CI efímer. No utilitzen dades ni credencials del hosting.
La comprovació local de la projecció SQL sobre SQLite amb les63977 identitats
reals ha inserit exactament63977 files i zero al replay, digest concordant.
SQLite no acredita semàntica MySQL ni executa el PHP. En aquest moment, la
qualificació PHP/MySQL de la nova ruta resta pendent; no hi ha PHP local i
l'instal·lador disponible no pot executar-se amb els permisos de l'entorn.

**Estat d'aquesta publicació:** implementació candidata en #1605 i CI de
validació preparada; cap SQL al servidor, cap càrrega DEV acreditada, cap
merge/desplegament. No es modifica el build C51 immutable ni #1606.
Alternativa descartada: SQL manual sense preflight, DDL, seed, ledger manual
o esperar a la completitud fiscal global per preparar la càrrega tècnica.


### Validació i executable privat lliurat

**Actualització posterior de la mateixa EXEC11:** s'ha aconseguit executar PHP
8.4.27 mitjançant el runtime WASM local. SUPERADA la manca d'execució PHP
descrita al paràgraf anterior: 12/12 proves d'orquestració amb dobles PDO/guard
superades, inclosos rollback, canvis de font/destí i replay. Lint PHP8.4 de
10 fitxers superat. No són proves de metadades o transaccions MySQL.

La CI del commit b867e455054ad97338daaaf28e9ba493b3979634 ha acabat sense
iniciar cap pas del job (run42362732696); no s'atribueix una causa no observada.
MySQL8.0.40 local s'ha inicialitzat, però no ha pogut arrencar: UNIX Socket,
Operation not permitted. No s'ha alterat la política de permisos; la prova
d'integració nativa continua PENDENT. No es declara PASS MySQL ni hosting.

S'ha preparat [SIF-DADES-IDENTITATS-63977-2026-11-07.zip](https://chatgpt.com/library?file_id=libfile_b3b41d2656a081919f47d6201cf8496b&account_id=personal),
SHA-256 8995c001150e1ad3478ec48344a9a16e1c7a4f2263e31fdf81be23857265b242,
197728 bytes,161 fitxers. Inclou el runner de b867e455, les149 migracions
immutables, el guard original sense canvis, dependències, perfil i manifest.
No inclou credencials ni dades personals. ZIP/CRC i tots els hashes verificats;
l'autoprova PHP del llançador ha acabat SELF_TEST_ONLY_NO_SQL.

Entrada privada: /htdocs/scripts/c51-dades-identitat/carrega-identitats.php,
PHP CLI8.4, sense arguments, una execució. El mode per defecte aplica el
backfill dins del runner si qualifica el contracte físic; el mode --self-test
no obre PDO. Reutilitza /htdocs/config/sif.php. Rebut privat:
resultat-identitats.php. No hi ha un segon executor SQL ni payload fiscal.

**Límit conegut abans de l'execució:** els dos CHECK d'identitat no consten
a l'export actual. Si continuen absents al destí, el guard atura la càrrega;
no s'han de retirar controls ni confondre paquet preparat amb dades migrades.
No executar alhora que el front estructural. #1606 continua a
a280e4e1d804b7d489f6ba4028015b90dd5797ff, sense intervenció d'aquest front.

Estat final d'aquesta entrega: IMPLEMENTAT i PROVAT en PHP amb dobles;
PAQUET PREPARAT; MySQL real i APLICACIÓ AL HOSTING PENDENTS. Cap fila nova
al servidor acreditada. La càrrega només cobreix les identitats existents:
374 factures noves,49 atribucions i3 rebuts TPV segueixen pels seus circuits.


## EXEC-MIGRACIO-IDENTITATS-APLICADES-DEV-2026-11-07-12

**APLICAT I VERIFICAT AL DESTÍ segons el rebut aportat per Meriem.**
Llegits íntegrament resultat-identitats.php i
resultat-identitats-20261107-103121-45d3a826.php: són còpies byte a byte
del mateix rebut, SHA-256
43ae1421329bb50c59065182df3219e5c3790a232144167017ce6a21e437f87e.
Timestamp del rebut 2026-11-07T10:31:02+00:00 (11:31:02 Europe/Madrid).

| Camp | Resultat |
| --- | --- |
| status / stage | APPLIED_DATA_ONLY / COMPLETE |
| Destí | sif_dev, UUID concordant amb el perfil privat |
| claims_before / inserted_rows / claims_after | 0 / 63977 / 63977 |
| data_committed | true |
| source_count | 63977 |
| source_sha256 | 765e6880b3b197ca8d9b244e909814760cb19b0e6a610f156059b0045f20f853 |
| DDL / invoice_writes / payment_writes | 0 / 0 / 0 |
| canonical_ledger_written | false |
| uc011_readiness_assessed / global_migration_complete | false / false |

Contrastats amb el perfil congelat el servidor, esquema, recompte i digest.
El resultat d'èxit només es genera després de guard físic/funcional,
inserció, postflight i COMMIT. Per tant, aquesta execució acredita al destí
la càrrega de les63977 identitats i els controls de la seva ruta.
No és una segona importació de63977 factures ni un nou cobrament.

**SUPERADES PER aquest rebut** la pendència d'aplicar aquest lot al hosting,
el recompte zero de historical_invoice_legacy_coverage del snapshot anterior
i la possibilitat que els dos CHECK bloquegessin aquesta execució concreta.
El guard original ha passat. Es preserva l'evidència del dump amb el seu
estat històric; no es reescriu com si hagués contingut els claims.

La prova nativa sintètica de CI continua sense executar-se; es distingeix
de la nova evidència real del hosting. L'agent no ha connectat a MySQL:
l'execució l'ha fet la responsable amb el paquet privat i ha aportat el rebut.
No cal repetir la càrrega ni aportar un altre export per acreditar aquest lot.

### Continuació de dades i coordinació

Llegit també el pla estructural més recent disponible,
c51-triggerless-stage-plan-represa-02.php, timestamp10:15:01UTC:
READONLY_PLAN_PREPARED,61 CHECKs presents exactes,zero absents,zero infraccions,
cap statement pendent, DDL0, business_dml0 i canonical_migrations_complete=false.
SUPERAT el bloqueig SOURCE_SHA_OR_FILE_MISMATCH de la lectura anterior.
El fitxer PENDENT és un marcador d'aprovació sense executar i no s'activa aquí.

La càrrega acabada no escriu al ledger; les374 factures noves conserven el
requisit de registre canònic de la migració d'identitat i preflight d'import
APPLIED, already_applied=true i tots els grups bloquejants a zero.
Revisats HistoricalInvoiceMigrationService i
HistoricalInvoiceLegacyCoveragePreflight de la font C51 immutable:
el servei imposa aquest requisit dins de la transacció abans d'importar.
El rebut no l'avalua. El registre/adopció del prefix resta al front estructural
existent; no s'insereix al ledger manualment ni es crea una ruta alternativa.
Les65 factures amb coexistència mantenen també els seus requisits específics.

Aquest bloc d'identitats queda TANCAT. Les374 factures,49 atribucions i3
justificants continuen pendents pels seus circuits. Cap canvi de codi,
nou executor, merge o operació sobre el paquet de l'altre front.


## EXEC-MIGRACIO-FACTURES-309-ADAPTADOR-2026-11-07-13

**Continuació ACORDADA per Meriem:** «ffes», després del rebut63977 i de
delimitar les374 factures pendents. Es continua la migració de dades amb
els serveis UC011 existents. No s'interpreta com una autorització per canviar
el registre canònic, la restricció de triggers o el front estructural #1606.

### Resultat concret

Implementat un adaptador privat CLI8.4 per carregar el subconjunt de309
documents que no requereixen el permís de coexistència65:17 A i292 R.
El conjunt revisat continua sent374, no es redueix el seu abast de tancament.
Es preserven64 A i1 R pendents del circuit finit de coexistència; el permís
LAB antic només identifica les exclusions, no es reutilitza ni es renova.
El permís immutable dels8 documents before-pay es carrega només per als
seus IDs exactes. No es crea cobertura de cobrament operativa fictícia.

El llançador verifica els347 fitxers de runtime canònic (198 fonts i149 SQL),
els748 fitxers d'entrada/payload originals i els hashes de material de374.
Crida HistoricalInvoiceMigrationService::importHistoricalInvoice per document,
amb TransactionRunner, repositoris i preflights originals. Cap canvi al nucli.
Ordre A abans de R; els UUID de pares es preserven literalment. La idempotència
canònica resol repeticions i rebutja un tercer material, sense sobreescriptura.

Comparteix el lock d'esquema amb MigrationRunner; configura la sessió DEV
estricta i comprova servidor, esquema, versió i FK/unique. La readiness exigeix
APPLIED i ledger canònic correcte ABANS del primer import. Revalida també
el guard físic/funcional d'identitat. No escriu DDL, ledger ni activa el hold.
No s'ha afegit una via per esquivar el predecessor que continua pendent.

Desa rebut privat després de cada transacció confirmada; diferencia nous
documents i replays. Un error atura el lot conservant els anteriors confirmats.
Un COMMIT incert queda identificat per revisar, sense retry automàtic.
Cada document conserva la transacció canònica; no s'afirma atomicitat de309.

### Validació executada

PHP8.4.27 WASM, sobre els materials reals pinats:
374/374 payloads i hashes de material concordants;293 evidències R i8
capacitats finites verificades. Cap PDO, factura o UUID nou en aquesta prova.
165 proves canòniques PASS:54 límits de payload,11 absència de pagaments
inventats,50 readiness amb PDO simulat i50 imports decimals/idempotència.
Lint de l'adaptador i compilació del builder superats.
Cinc proves del paquet:autoprova sense SQL, fitxer alterat rebutjat,
argument desconegut rebutjat, configuració absent i credencials incompletes
aturades abans de PDO.
No s'ha executat l'adaptador nou amb MySQL ni al hosting.

### Paquet i continuació

[SIF-FACTURES-309-VIA-CANONICA-2026-11-07.zip](https://chatgpt.com/library?file_id=libfile_2f4b658f705c81918340cafa7d35044b&account_id=personal),
SHA-256f15dbc2c74bcee9428a07ea56cf248750e03b6c15e3fd05c57221b4666393a5e,
1792118 bytes,1100 fitxers,ZIP/CRC verificat. Conté dades personals: privat,
fora de public i de Git. Font C51 immutable1ab5b649, sense modificar-la.

Pujar c51-factures-309 a /htdocs/scripts/. Entrada:
 /htdocs/scripts/c51-factures-309/importa-factures.php
PHP CLI8.4, sense arguments. Rebut:
 /htdocs/scripts/c51-factures-309/resultat-factures.php
Un sol procés, sense executar simultàniament l'estructura.
Si falta el registre d'identitat retorna
BATCH_CANONICAL_IDENTITY_REGISTRATION_OR_READINESS_PENDING abans d'importar.
BATCH309_COMPLETE només acredita aquest subconjunt;65 i altres dominis pendents.

**DOCUMENTAT, IMPLEMENTAT, PROVAT sense MySQL; PAQUET PREPARAT.**
No VERIFICAT ni APLICAT al hosting per a aquest lot309.
Les63977 identitats d'EXEC12 sí continuen acreditades i no es tornen a carregar.
No nova fiscalitat, concessions monetàries, projecció WEB, PDF/XML, merge
o canvi de #1606. El prerequisit estructural s'ha consultat, no s'ha substituït.


## EXEC-MIGRACIO-FACTURES-309-BLOQUEIG-LEDGER-2026-11-07-14

Llegits íntegrament els dos adjunts de Meriem:
resultat-factures.php i resultat-factures-20261107-105401-b4a0c942.php.
Són còpies byte a byte del mateix rebut; SHA-256
ee540d3c698097e0bacce3900bf2799229c0afcfa12208510c22f3c462912858.
Inici2026-11-07T10:54:01UTC, actualització10:54:05UTC (11:54 Europe/Madrid).

| Camp | Valor observat |
| --- | --- |
| status / stage | BLOCKED_OR_FAILED / CANONICAL_READINESS |
| new_invoices_committed / existing_invoices_verified / completed_this_run | 0 / 0 / 0 |
| documents / uncertain_current_source_id | [] / null |
| pure_materials_verified / rectifications_verified / finite_archive_verified | 374 / 293 / 8 |
| identity_schema_state | PARTIAL_TABLE_WITHOUT_LEDGER |
| identity_blocking_count | 0 |
| required_migration | 2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql |
| error.code | BATCH_CANONICAL_IDENTITY_REGISTRATION_OR_READINESS_PENDING |
| canonical_ledger_written / ddl_executed / global_migration_complete | false / 0 / false |

El llançador ha carregat i qualificat els materials al PHP del hosting i ha
arribat al preflight canònic MySQL. S'ha aturat abans de crear/cridar el servei
d'importació: no hi ha cap factura nova ni resultat de COMMIT ambigu.
Els grups bloquejants d'identitat són zero; el punt pendent concret és el
registre canònic. No és una nova fallada de materials, línies o permisos PHP.

**SUPERADA PARCIALMENT** la pendència de primera execució al hosting d'EXEC13:
s'acredita la ruta fins a readiness, no la seva ruta d'escriptura ni el lot309.
La importació309 continua pendent; els65 de coexistència també.
Les63977 identitats d'EXEC12 ja estan aplicades i no es tornen a executar.

### Punt compartit amb el front estructural

Completar/adoptar pel MigrationRunner i els seus guards el registre canònic
de2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql, respectant els
predecessors del prefix. La taula plena i identity_blocking_count=0 són
evidència de dades; no autoritzen un INSERT manual al ledger ni saltar el
procediment estructural. La readiness requerida és APPLIED amb tots els
grups bloquejants a zero. El paquet309 ja comprova aquesta condició.

No repetir el paquet309 mentre aquest estat sigui PARTIAL_TABLE_WITHOUT_LEDGER.
Quan el front estructural acrediti la readiness, es reutilitza el mateix
paquet309 amb la seva idempotència; no cal regenerar-lo per aquest bloqueig.
Aquest front només registra el rebut: no modifica #1606, triggers, permisos,
SQL o guards, ni crea un altre executor o una aprovació per eludir el control.


## EXEC-MIGRACIO-CONCILIACIO-IDENTITAT-CANDIDATA-2026-11-07-15

Continuació arran de «pero el front d'estructura ha acabat no? revisa» i
«continua doncs». La comprovació descarta que només calgui afegir una fila:
això trencaria el prefix estricte del runner i el de governança. S'ha preparat
la [proposta finita amb implementació i proves](DEC-MIGRACIO-UC011-IDENTITAT-RECONCILIACIO-FINITA-2026-11-07-01.md),
**PENDENT D'APROVACIÓ**, per reconèixer només la identitat íntegra i conservar
la futura represa. No es retira cap control de l'importador ni es registren
altres migracions. Els149 SQL i els guards originals d'identitat no canvien.

La consulta del candidat és sense DML; l'aplicació exigeix aprovació explícita
vinculada al perfil i coordinació amb el front estructural. No s'ha creat
cap permís APPROVED real, no s'ha publicat un nou ZIP perquè s'executi i no
s'ha modificat #1606. No es declara rebuda la coordinació per l'altre xat.
Candidat provat amb dobles PHP:30 proves noves,209 governança i32 readiness;
prefix295 PASS i20 subproves CLI amb la mateixa fallada a la font immutable
original sota WASM, no validades. MySQL natiu pendent.

**Estat real inalterat:**63977 identitats aplicades;309 factures bloquejades;
65 de coexistència i resta de dominis pendents. Aquesta feina prepara una
resolució concreta del bloqueig, no acredita noves dades al servidor.
