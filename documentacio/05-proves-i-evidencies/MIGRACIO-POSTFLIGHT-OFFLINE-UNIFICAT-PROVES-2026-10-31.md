# Migració — postflight offline unificat: proves C30

**Resultat: postflight offline C30 publicat vàlidament en REVIEW i
preparació integral requalificada, sense aplicació.** El report conjunt
acredita el mateix conjunt d’exports pinats; no acredita frescor, permisos,
cutover o completitud global. Les proves actuals i les retingudes es
distingeixen amb els seus inputs i límits.

| Execució o evidència | Resultat i abast |
| --- | --- |
| Regressió Python pura actual | 279/279 mètodes, zero fallades/errors/skips; 52 compilacions i diff check correctes |
| Postflight amb els productors reals i casos sintètics | 23/23 mètodes inclosos dins la selecció R2 de 279; parsers, reconciliadors i anàlisi RBAC reals |
| Fonts SIF C30 | 91/91 casos, 460 pins estables; 83 històrics i vuit del perfil current90-c30 |
| CLI postflight amb els exports privats aportats | Exit 2 esperat, REVIEW vàlid en 173,841 s; 40 fitxers recalculats i sis directoris verificats independentment |
| CLI integral de preparació amb originals privats | Exit 0 en 423,747 s; 3.075 files candidates/60 lots/37 destinacions; 782 fitxers i 56 directoris revalidats |
| PHP C28 retingut | Sis suites/541 comprovacions sobre els 16 inputs conservats intactes; sense reexecució C30 |

## Contracte i cobertura

El mode `postflight` compon els reconciliadors reals de còpies,
referències/ponts i factures administratives, i l’exportador i analitzador
estricte RBAC. No crea parsers, comparadors, migradors o sistemes de permisos
alternatius. Els dos originals conserven els pins aprovats; els quatre
destins usen un manifest privat explícit i la seva empremta externa.

La selecció pura explícita conserva els 256 mètodes C29 i afegeix els 23
del mode unificat: 279/279, sense fallades, errors o skips. Els 57 pins de
runtime, 43 contractes i 20 helpers són estables abans/després; 52 fonts
Python compilen i diff check és correcte. Els dos assajos de lot buit del
runner existent retornen abans de qualsevol connexió; no s’executen modes
de BD amb lots no buits.

Els 23 mètodes nous executen els comparadors, parsers, reconciliadors
fills i RBAC estricte reals amb DDL i files sintètiques. Només substitueixen
els paths dels pins originals per als originals sintètics; els wrappers
de límit s’usen per introduir les alteracions. Inclouen files preexistents
divergents i només destí, absència d’instant temporal i instant explícit,
RBAC desconegut sense exposar IDs, manifest parcial/manipulat o amb claus
duplicades, paths insegurs, symlinks/hardlinks, inputs compartits,
mutació entre fills, alteració primerenca de deltes i tardana d’artefactes,
retirada només del marcador final propi i preservació de marcadors aliens.
També acrediten els arguments CLI incompatibles, la forma genèrica dels
errors i que el finalitzador WEB real conserva el control vàlid anterior
però rebutja un report postflight com a autoritat d’execució.

Les 91 comprovacions SIF conserven 83 casos històrics i n’afegeixen vuit
de current90-c30, amb 460 pins estables. Es qualifiquen quatre referències
del registre i l’annex EXEC30 de 85 línies; no es rebasen guards ni es
modifiquen SQL, routing o autoritat. Es conserven 86 rutes de domini,
quatre tècniques compartides, zero fitxers pendents sense ruta revisada i
zero aprovacions funcionals noves. Aquest assaig és només de fonts.

Les proves han de distingir publicació vàlida de REVIEW i fallada fatal:
totes dues poden retornar exit 2, però només la primera conserva un report
final qualificat i `ok=true`. Un recompte zero no elimina els gates.
Sense instant INTRA explícit, l’àmbit temporal continua NOT_ASSESSED.
El collector físic de FK i el generador de grants no s’invoquen.

## Execucions privades i comparacions

La CLI versionada de postflight s’ha executat amb els originals i exports
privats aportats, manifest privat i SHA extern explícits. Acaba amb exit 2
esperat en 173,841 s; la resposta indica `ok=true`, revisió obligatòria i
aplicació false. El report és `PRISMA_CURRENT_FOUR_DB_POSTFLIGHT_V1`, estat
`POSTFLIGHT_PREPARED_REVIEW_REQUIRED`. Les 57 fonts runtime, 43 contractes,
inputs addicionals i context conserven els pins abans/després.

La còpia conjunta compta 497.727 files d’origen i 494.652 de destí:
493.676 coincidències, 3.075 absències, 976 divergències i zero només destí.
No hi ha files de revisió sense classificar. Aquests recomptes són de les
projeccions copiables definides, no de totes les taules o de la integritat
completa entre BDs. Un zero de només destí no és un recompte d’orfes físics.

La conciliació administrativa separada compta 64.472 files origen i
64.407 destí: 64.376 coincidències literals, 65 absències i 31 divergències,
zero només destí, claus NULL o duplicats. No s’han copiat o sobreescrit
factures, ni se n’ha deduït correcció fiscal de les coincidències literals.
Les referències observen anomalies i conserven la revisió. Els set
comptadors seleccionats de ponts WEB/SIF d’aquest assaig són zero; aquest
resultat acotat no elimina les altres anomalies acadèmiques ni certifica
les FK físiques o absència global d’orfes. L’àmbit temporal
INTRA és `NOT_ASSESSED_EXPLICIT_AS_OF_REQUIRED`, sense instant afegit.
RBAC publica `RBAC_STRICT_ANALYSIS_PREPARED_REVIEW_REQUIRED`, però les set
taules RBAC del destí d’aquest assaig tenen zero files i
`base_tables_populated=false`. Els zero esperats/absents de l’analitzador
estricte descriuen també unes taules base buides: no validen permisos
postcòpia ni completen la seva migració. Els candidats històrics d’altres
assajos no són recomptes d’aquest snapshot. Continua pendent l’export del
destí després de la còpia i la revisió canònica del significat de permisos;
`rbac_permissions_reviewed` i `authorization_applied` continuen false, amb
revisió obligatòria true. No s’han generat grants.

El report vincula 40 fitxers i sis directoris, sense comptar el marcador
final i l’arrel. La revisió independent ha recalculat els 40 productes i
comprovat el conjunt exacte de sis directoris i el marcador final privat,
regular, mode600, sense hardlinks addicionals ni marcador pending. La
verificació final posterior també ha recalculat els quatre exports de
destí i contrastat el manifest extern, els fills i el report: el mateix
conjunt d’exports i el mateix codi. Els guards i rebuts abans/després de la
CLI real conserven les comprovacions dels originals i de la resta d’inputs.

L’assaig sobre els fitxers aportats és un diagnòstic del snapshot històric.
Els hashes identifiquen contingut, sense acreditar frescor, servidor,
sincronització entre exports o aplicació de la migració. No s’han recollit
exports nous de cap BD. Els productes privats s’han de revalidar abans
d’un consumidor posterior.

La CLI integral de preparació, amb els sis originals privats, acaba amb
exit 0 en 423,747 s. Les 57 fonts runtime, 43 contractes, 83 evidències de
classificació, 15 referències, 148 SQL i 32 fonts del perfil UC011
seleccionat són estables abans/després; també cinc components de context,
108 evidències i 180 entrades SQL, inventaris superposats que no són
totals addicionals. La verificació final contrasta aquests pins amb el
codi actual i els dos assajos reals.

La classificació conserva 95/95 taules i 903/903 camps: 82 COPY,
tres COPY_AND_DERIVE, set EXCLUDE, una OWNER_HANDOFF i dues REVIEW.
El pla només actualitza les dues evidències de codi/registre afectades;
els recomptes i codis de revisió es conserven. No s’han resolt per inferència
els models WEB subscriptors, staging GESTIO o cobertura històrica SIF.

La preparació conserva 3.075 files candidates en 60 lots per a 37
destinacions. S’ha revalidat el conjunt exacte de 782 fitxers i 56
directoris, amb marcador final privat complet, sense pending. Els
payloads i el manifest dels lots, els nou artefactes UC011 i els quatre
CSV d’identitat són byteidèntics a C29; això no és una afirmació d’igualtat
dels nou artefactes amb C25. El perfil seleccionat126b/32 pins i el
contracte font a44 no canvien, ni s’ha reexecutat el parser o consumidor
propietari. El binding pur del finalitzador WEB existent accepta el report
de preparació i els 60 lots, i rebutja el report postflight com a autoritat
d’execució. No s’ha invocat cap mode amb BD.

Abans de publicar, el control sobre els fitxers staged ha detectat dos
espais finals de salt Markdown a les línies 3 i 4 de l’annex EXEC30 nou.
El diff check anterior no incloïa aquell fitxer encara no seguit. S’han
retirat només aquests espais, conservant les 85 línies i el contracte
funcional. El canvi modifica el SHA del contracte: no s’han atribuït al
nou annex els PASS obtinguts amb els bytes anteriors. Els set fitxers del
lliurament candidat R1 i el seu segell es conserven fora de Git, amb els
bytes i permisos originals. La sortida integral R1 també s’ha arxivat
sense pèrdues fora de Git: 783 fitxers i 57 directoris, incloent el report
final i l’arrel; els rebuts d’aquella execució es conserven amb el seu
contracte anterior. La selecció pura R2 repeteix els 279 mètodes i 52 compilacions amb el
contracte actual; la vinculació SIF R2 repeteix 91 casos i 460 pins. El
postflight R2 i la preparació integral R2 s’han reexecutat en carpetes noves,
amb els temps i resultats actuals d’aquest informe; la verificació posterior
R2 els contrasta amb el mateix codi i contractes congelats.

Els primers assajos es conserven amb els seus resultats. El R1 dels tests
nous tenia 18 casos i una fallada de nom de fitxer d’un fixture; el R3
final executa 23/23 correctes. Una primera execució de la suite del
preparador va passar 53/54: un guard va detectar l’edició del contracte
obligatori de manifest durant l’assaig. Amb el codi congelat, el R2 de desenvolupament del
preparador passa 54/54 i la selecció consolidada inicial passa 279/279;
aquella selecció precedeix l’ajust de format de l’annex. La selecció R2
actual s’ha repetit després de l’ajust amb els seus rebuts propis.
Les execucions anteriors no es reetiqueten com a PASS ni s’atribueixen als
inputs finals.

Per recuperar espai s’ha arxivat sense pèrdues únicament la sortida temporal
pròpia C28: 783 fitxers i 57 directoris incloent el report final i l’arrel.
S’han verificat bytes, paths, modes, SHA-256 i CRC abans de retirar només
els fitxers qualificats i directoris buits. Els rebuts, originals i C29
es conserven; l’arxiu no acredita una vinculació nova ni reetiqueta proves.

## Dependències i proves conservades

Els 148 SQL, MigrationRunner, ledger i plans88/89/90 es conserven. La
matriu SIF conserva les revisions funcionals i UC090; no es qualifiquen
efectes nous perquè un report de dades s’hagi generat correctament.
UC011 conserva perfil126b/32 pins i contracte font a44 separats; no s’ha
executat el consumidor propietari o triat el seu nou runtime. INTRA conserva
la revisió semàntica de permisos. El candidat WEB `subscriptors` existent
continua proposat; no es crea ni pobla per inferència des de `mailing`.

Les proves C29 i els seus inputs conserven l’abast històric. Les sis suites
PHP C28 sumen 541 comprovacions; només es retenen per als 16 inputs intactes,
sense nova execució C30. No hi ha assaig MySQL nou, SQL o connexió a BD,
grant/seed, HMAC, factura modificada/reemesa, cobrament, hash fiscal/AEAT,
activació, desplegament o merge. La migració global continua incompleta.

Traça: [resultat estructurat](migracions-4bd-2026-10-29/continuation-unified-current-postflight-c30.json),
[guia](../05-bases-de-dades/MIGRACIO-POSTFLIGHT-OFFLINE-UNIFICAT-2026-10-31.md)
i [EXEC30](../../00-control/01-governanca/EXEC-MIGRACIO-POSTFLIGHT-OFFLINE-UNIFICAT-2026-10-31-30.md).
La [vinculació SIF C30](migracions-4bd-2026-10-29/continuation30-sif-source-binding-verification.json)
conserva el seu resultat limitat a fonts.
El repositori publica només agregats i evidència de codi; els originals,
exports, IDs, literals, empremtes de dades i rebuts complets queden fora de Git.
