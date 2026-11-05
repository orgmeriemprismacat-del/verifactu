# Integració i compleció del postflight de migració — C39

La continuació corregeix mancances concretes del paquet: una operació WEB
requerida pel codi actual, preservació SIF/WEB absent del postflight global,
referències a consumidors reubicats a main i anomalies que admeten explicació
amb evidència existent. **Preparar i provar aquest paquet no significa que
les dades s'hagin migrat a DEV.**

Autoritat i límits: [EXEC39](../../00-control/01-governanca/EXEC-MIGRACIO-INTEGRACIO-MAIN-I-POSTFLIGHT-COMPLET-2026-11-04-39.md).
Aplicació posterior: [procediment ordenat únic](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).
Les decisions materials pendents es mantenen separades de les correccions
tècniques autoritzades; no s'eliminen mecanismes existents per tancar la matriu.

## Existent / construït aquí / justificació / acció necessària

| Existent | Construït aquí | Justificació | Acció necessària |
| --- | --- | --- | --- |
| MigrationRunner, ledger i 148 SQL SIF; prefix i guards físics existents | Cap runner ni ledger alternatiu | Estructura SIF i represa ja tenen propietari i contracte | Pla físic actual i autorització d'entorn abans d'aplicar; >14 continua LAB-ONLY |
| Runner additiu WEB/INTRA, 35 operacions WEB | Operació 36: UC118 canònica, ALTER atòmic de DNI i dos camps documentals a `respGrups` | El codi actual consumeix aquests camps; el contracte anterior no els cobria | Pla fresc amb UUID/BD, gates existents i postflight; cap deducció de tipus/país històric |
| Comparador de baseline SIF i auditor de ponts WEB | Preservació de 79 taules SIF i dos ponts WEB dins el mateix comparador i postflight | El recompte genèric de còpies no comprovava aquests registres preexistents | Comparar originals pinats amb els quatre exports actuals del mateix manifest; normalització UC010 qualificada separadament |
| Preparador unificat, GeneratedOutputBinding i verificació de paquet | Requisits de preservació en prepare i dos informes vinculats en postflight | Evitar informes fora del paquet i un fals PASS si falta el baseline | API sense originals: NOT_ASSESSED/REVIEW; autocomparació marcada explícitament |
| Classificador camp a camp i polítiques de destí | Disposicions tècniques individuals i evidències reubicades a les rutes canòniques de main | Enumerar un destí no defineix com tractar-ne les dades | Conservar gates de població/buit/provisió; `discount_evidence_hold` no té productor autoritzat acreditat i roman inactiu |
| Builder RBAC únic i classe PHP original | Normalització condicionada de cinc separadors ACL buits; literal i rol textual `0` conservats | 310 comparacions natives acrediten equivalència amb actors qualificats | Quatre referències a rols absents i READ de funcions requereixen resposta; cap grant emès per aquesta correcció |
| Reconciliador administratiu de 24 camps, importador UC011 independent | Explicació de 17 àlies de número amb relació única i esdeveniments canònics concordants | Són diferències literals amb una decisió històrica ja aprovada | Conservar 31 divergències brutes, 14 altres casos i 65 absències; cap renumeració ni writer nou |
| Runner de lots, UPDATE C37, INSERT, IDPAG i permisos postcòpia | Mecanismes preservats | La prevalença dels originals ja està acotada als camps no fiscals aprovats | Aplicació futura amb abans/després, tercer estat en REVIEW i verify complet abans del highwater |
| #1410 amb #1441 consolidada; main ha continuat evolucionant | Integració revisada de main a la branca de #1410 i unió íntegra del registre | Evitar conflictes i pins de consumidors obsolets sense perdre cap historial | Publicar només a la branca de treball amb control del SHA; revisió abans de qualsevol merge a main |

## Estat de les dades conegudes

El paquet conserva l'abast de **95 taules d'origen i 903 camps**, amb
**301 taules de destí previstes**. El catàleg conté201 polítiques i301/301
destins amb disposició tècnica: les155 disposicions noves distingeixen81
preservacions,68 productors canònics PHP, cinc contractes de provisió
externa i un hold inactiu sense autoritat de productor. Tots els set gates
de dades/buit/aplicació romanen false; zero mancances de classificació no
vol dir zero revisions materials o dades migrades. El pla no fiscal prepara 976 actualitzacions
de files / 2.790 camps / 18 taules i 3.075 candidats INSERT en 60 lots;
els plans són preparació per a aplicació posterior, no rebuts de dades aplicades.

La qualificació de preservació dels dumps comprova 749.050 files de 79
taules SIF i 118.484 files dels dos ponts WEB. És una **autocomparació
de snapshots** amb zero absències/divergències/addicions; prova el mecanisme
i no el contingut d'un destí després de migrar. Les dues normalitzacions
UC010 mantenen REVIEW estructural fins comprovació específica.

Les factures administratives mantenen 65 absències i 31 divergències brutes.
Disset són només de número i queden explicades per àlies històrics aprovats;
les 14 restants no es presenten com a totalment conciliades. La concordança
d'un camp amb SIF no resol observacions no modelades, documents o dates sense
autoritat acreditada. Els originals prevalen només dins l'abast no fiscal C37.

INTRA conserva 54 relacions d'usuari/rol, 596 permisos d'apartat i 87 candidats
READ de funcions en el preview conegut; són candidats subjectes als gates del
builder. Cinc camps amb separadors buits estan explicats tècnicament i quatre
referències a rols absents continuen en revisió. La configuració DEV i la
intranet GESTIO retirada conserven les exclusions aprovades.

## Recompte reproduït dels snapshots aportats

| Àmbit | Origen | Destí del dump | Coincidents | Absents | Divergents | Només destí |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Projeccions copiables WEB/GESTIO/INTRA |497.727|494.652|493.676|3.075|976|0|
| Factures administratives, literals originals |64.472|64.407|64.376|65|31|0|
| Preservació SIF, autocomparació declarada |749.050|749.050|749.050|0|0|0|
| Preservació dels dos ponts WEB, autocomparació declarada |118.484|118.484|118.484|0|0|0|

Les17 explicacions d'àlies no redueixen els31 divergents bruts. Els recomptes
SIF/WEB de preservació proven el mecanisme sobre el mateix snapshot, sense
acreditar cap destí migrat. Les FK físiques tenen recompte **NULL/desconegut**
i les referències PHP presenten anomalies; el postflight integral continua
REVIEW. Sense instant `--intra-as-of` explícit, la conciliació temporal és
NOT_ASSESSED. El dump INTRA actual té les taules ACL buides: els zeros del
seu preview no validen els permisos postcòpia.

La preparació integral ha acabat amb exit0/613,096s,790 artefactes/58directoris;
el postflight amb exit2 REVIEW/487,539s,42 artefactes/6directoris. Pins de
59 implementacions/55 contractes i256 evidències estables, connexions
bloquejades. [Proves, errors reproduïts i límits](../05-proves-i-evidencies/MIGRACIO-INTEGRACIO-MAIN-I-POSTFLIGHT-PROVES-2026-11-04.md).

## Decisions i aplicació pendents

| Pendent | Qui el resol | Efecte sobre el paquet |
| --- | --- | --- |
| Rols 10/11/12/72 absents: recuperar definicions o acceptar quarantena | Responsable de permisos INTRA | El candidat parcial existent no s'aprova per defecte; no crear rols |
| `funcionalitats.ROLS` com READ amb IDs exactes | Responsable de permisos INTRA | No assimilar el LIKE històric a permisos normalitzats sense aprovació |
| Còpia administrativa de 65 factures absents només a GESTIO | Responsable del projecte/dades | Proposta pendent; no existeix un writer nou autoritzat per C39 |
| Material, identitats, documents i importació històrica fiscal | Propietari UC011 / #870 | Handoff preparat; no segon importador ni circuit fiscal activat |
| Revisió postpagament, grants i provisions | UC090 i propietaris indicats al catàleg | No generar aprovacions o activitat històrica per omplir taules |
| Metadades, exports frescos, FK i compatibilitat del servidor | Aplicació controlada posterior | Els dumps aportats no acrediten frescor, permisos, triggers o hosting actuals |
| Execució DEV i validació funcional final | Encàrrec posterior amb autorització específica | Cap SQL real, cobrament, AEAT/hash, SMTP, desplegament o merge a main en C39 |

Els tres primers punts s'han preguntat a la responsable; «CONTINUA» permet
seguir la preparació independent i no selecciona una resposta. La resta són
gates dels procediments i propietaris existents, no aprovacions implícites.

## Proves i traçabilitat

Les proves natives noves acreditades són **43 casos**, dels quals 25 amb
MySQL 8.0.40 descartable, i **45 regressions de preservació**, sense omissions.
Els 310 predicats PHP i 41 tests RBAC disposen de rebuts i pins verificats;
no es presenten com una nova execució quan només se'n revalida l'evidència.
L'harness privat inicial de MySQL contenia un pin a un fitxer inexistent:
es conserva i es corregeix al harness r2 abans de l'execució real de 43 casos.
No era un PASS anterior ni una modificació del runner.

Els logs, dumps, plans, dossiers i paquets amb dades són privats i queden
fora del repositori. L'informe de proves del tall final ha de consignar la
preparació/postflight i els pins efectivament executats, sense extrapolar-los
a dades aplicades o hosting validat.
