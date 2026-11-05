# C41 — cobertura històrica i assaig complet de les quatre BD

La preparació continua amb les eines de #1410 i el propietari UC011/#870.
**El lot C40 de 65 absències administratives no era tota la migració.** El
nou abast inventaria els 495 originals sense vinculació històrica SIF per ID,
manté els casos en revisió i registra les exclusions aprovades. L'assaig
incremental complet amb dades aportades està **EN CURS**: aquest document no
acredita que els 90 passos SIF hagin acabat ni que el ledger hagi arribat a
148. Tampoc acredita una migració a DEV o una validació funcional al hosting.

[Decisió C41, criteri R1 delimitat i exclusió SL](../../00-control/01-governanca/EXEC-MIGRACIO-COBERTURA-HISTORICA-I-ASSAIG-COMPLET-2026-11-04-41.md)
· [Guia operativa existent](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
· [Antecedent C40](MIGRACIO-ROLS-CONEGUTS-I-REVISIO-65-FACTURES-2026-11-04.md).
Els estats i recomptes següents corresponen als snapshots aportats; el sistema
original continua actiu i necessitarà un tall coherent nou abans d'aplicar.

## Abast corregit i recomptes que cal conservar

El reconciliador propietari distingeix 63.977 casos de backfill de claims,
494 absències documentals i una discrepància de numeració: en conjunt, 495
originals sense vinculació SIF per ID. Els claims recuperen identitats
històriques; no són 63.977 factures noves. El lot C40 conté 65 d'aquests 495;
els altres 430 no es poden donar per resolts amb aquell lot.
**SUPERADA com a conclusió global** qualsevol lectura dels estats antics del
material per defecte que doni aquest subconjunt per complet o exigeixi una
segona font per a totes les factures originals. Les proves i restriccions
d'aquells talls conserven el seu abast; no s'atribueixen al nou perfil global.

El perfil global ha reproduït aquesta partició als arxius aportats i a la
preparació conjunta final, amb les fonts congelades:

| Classificació del productor | Registres | Tractament |
| --- | ---: | --- |
| Candidats ordinaris ASSO | 64 | Inputs del builder històric existent; no són imports aprovats |
| Sèrie R en revisió | 293 | Originals, context i evidència preservats; sense mode o motiu per defecte |
| Sèrie A en revisió | 17 | 16 ASSO i un emissor aclarit per C42; pagament documental posterior a l'emissió, amb cobertura/classificació pendents |
| SL de 2015 excloses de SIF | 121 | Custòdia només a GESTIO-DEV, per decisió expressa |
| **Total de buits d'identitat inventariats** | **495** | **64 candidats + 310 en revisió + 121 exclusions** |

Una coincidència alternativa de número o la descripció antiga de duplicat
no aprova ni descarta un original. Els conjunts es conserven per revisar-los
amb UC011; la manca d'un link per ID tampoc prova una absència material.
La discrepància de components de numeració de l'inventari propietari està
dins la cohort SL exclosa. L'exclusió conserva tant el número com els
components originals divergents; no els corregeix. També conserva les dues
grafies originals `sl`, sense estendre l'acord a altres emissors o anys.

La responsable confirma: **«AQUESTES FACTURES LES IGNOREM PER AQUEST SISTEMA. LES DEIXEM NOMES A GESTIO-DEV»**.
L'acord s'aplica només a les 121 SL de 2015. La comprovació offline troba
121 IDs originals únics i **2.904 camps literals exactes** a
`gestio_dev.factures`: 0 absents, divergents o duplicats dins el conjunt.
No necessiten còpia o UPDATE als snapshots revisats. El perfil les ha de
comptar explícitament com a exclusions SIF, mantenint el material original;
no s'infereixen emissor, IVA, exempció o base/total. Aquesta comprovació no
garanteix l'estat futur del destí.

## Mateixa preparació, abast global opt-in

La invocació de preparació de la
[guia existent](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md#preparació-opt-in-c40-de-les-factures-originals)
incorpora conjuntament aquestes dues opcions:

```text
--prepare-invoice-migration --invoice-candidate-scope all-sif-id-gaps
```

Només s'admeten amb `--scope all` i `--mode preflight` o `prepare`, amb el
checkout i la ref propietaris revisats. El default continua sent
`administrative-missing`; declarar l'abast global no habilita cap importació.
`prepare_four_db_migration.py` compon el material, els quatre CSV tècnics
`legacy/sif/claims/relations`, el descriptor i els candidats amb els mateixos
productors. Els SHA externs, la igualtat de les identitats entre CSV i
material i les comprovacions abans/després vinculen els productes; no es
trien casos a partir d'un nom, NIF, IDPAG o fragment de clau idempotent.

`prepare_uc011_material_handoff.py` amplia la selecció des dels quatre CSV
existents i produeix candidats, revisions i exclusions separades. Les
exclusions SL conserven la font i la decisió; no desapareixen del recompte.
Els JSON ordinaris segueixen el builder seleccionat
`126b54e3f1051af3ef550e44be46d2d2eb60da3c`, amb actor PROCESS,
HISTORICAL/NO_VERIFACTU i cobrament UNKNOWN. El preparador no invoca PHP,
el writer, serveis fiscals ni connexions a BD.

La còpia administrativa conserva el perfil C40 separat al mateix
`nonfiscal_batch_runner.py`: només les 65 files absents, els 24 camps i els
IDs originals. Una clau apareguda amb contingut igual és no-op; amb contingut
diferent queda en revisió. Les 31 divergències administratives preexistents
no es sobreescriuen: 17 tenen explicació d'àlies d'arxiu i 14 mantenen revisió
de contingut, amb conservació física del destí. La política no fiscal C37
no habilita UPDATE sobre factures.

## Què es reutilitza i per què

| Existent | Construït a C41 | Justificació | Acció necessària |
| --- | --- | --- | --- |
| MigrationRunner, guards i ledger SIF | Vinculació de fonts `current90-c41` a la consolidació revisada de main | La governança i les fonts han canviat; les proves C40 no qualifiquen aquests bytes | Requalificar la matriu i acabar l'assaig dels 90 passos; registre natural del runner |
| Productor de material i quatre CSV UC011 | Inventari global dels buits per ID i classificació explícita de les 121 exclusions SL | C40 només seleccionava absències administratives | Regenerar i verificar la partició de 495; conservar coincidències alternatives i revisions, sense reconciliador nou |
| Lectors SQL, decoder i lectura ZIP compartits | Suport acotat de l'exportador oficial: INSERT complet per fila, mode SQL declarat, PK dins CREATE i capçalera física | Llegir exports reals postmigració sense fabricar DDL o reescriure dades | Mantenir proves dels formats phpMyAdmin i oficial, rebuig de formats desconeguts i lectura en streaming |
| Postflight unificat i manifest V1 | Manifest V2 amb context de laboratori, mapatge de les quatre BD físiques i UUID | Un export de laboratori no té el nom físic DEV ni és evidència de hosting | Exportar dades noves després del DDL/dades, conservar bytes i SHA externs i executar el mateix postflight |
| Lector històric d'alumnes | Separació de les observacions DNI del bloqueig de transport | Les 81 files ja són al WEB aportat amb els mateixos ID/DNI i els literals es conserven | Mantenir la revisió d'identitat del propietari; no netejar, agrupar ni certificar identitats fiscals |
| Builder i normalitzador R propietaris | Paquet privat del cas R documentat amb R1/DIFERENCIES | Hi ha confirmació expressa del supòsit i l'original d'aquell cas | Requalificar-lo amb la política final; no estendre la qualificació a totes les 293 R |
| Contracte lineage de #870 | Patch i proves privats per a revisió del propietari | La representació revisada no pot perdre originals ni dependre de l'ordre de les relacions | Revisió i integració a #870; cap còpia d'un importador ni adopció automàtica d'un HEAD posterior |
| Motor no fiscal, còpia administrativa i generador RBAC existents | Composició en l'assaig amb dades completes i exports posteriors | Cal provar dades preexistents, pauses, represa i replay | Respectar els perfils i gates de cada motor; no crear una via SQL autònoma |

Els parsers accepten l'export oficial amb `--complete-insert` i
`--skip-extended-insert`. Conserven els literals i validen totes les
capçaleres, incloses les repetides; la deduplicació és de metadades, no de
registres. SIF pot viatjar com un ZIP amb un sol membre SQL, llegit amb el
helper existent, sense extracció ni una còpia sencera addicional en memòria.
La compatibilitat de lectura no executa el SQL del dump.

## Regles materials i dependències que continuen obertes

El criteri confirmat **R1/DIFERENCIES** cobreix baixes/anul·lacions amb retorn
acreditat, original verificat i imports originals conservats. No qualifica
qualsevol import negatiu, tots els motius de baixa o tota la sèrie R. El cas
concret disposa d'un paquet privat amb **18 contrastos de font i 27 controls
natius de preservació** sobre el normalitzador i builder purs 126b, sense
PDO/mysqli, importació ni devolució. Cal tornar a vincular aquest paquet a
la política final. Aquesta qualificació separada no incorpora automàticament
el cas al productor global ni converteix les 293 R en inputs importables.

`E_FACT` indica document electrònic; no indica emissió abans del cobrament.
En les 16 A amb dates documentals posteriors hi ha vuit E_FACT=0 i vuit
E_FACT=1. Deu tenen context de grup amb inscripcions, que tampoc acredita per
si sol cobertura de cada document. Sis tenen grup declarat però cap context
explícit d'inscripció o regal. Cal aclarir-ne la procedència i el significat
econòmic de la data, sense canviar-la ni posar un flag fals o inventar
`INSCRIPCIO/ORIGIN` per passar els guards. El servei d'importació propietari
exigeix cobertura real quan s'indica emissió abans del cobrament.

La ref #870 `06d895f0591be9dc1a13e9455b9e2ff03b95c571` s'ha observat per
auditar aquests contractes; **no s'ha adoptat com a perfil complet**. La
qualificació del builder pur, la revisió d'una classe o el patch privat de
lineage no qualifiquen el writer i els seus CLI/dependències. El perfil
seleccionat continua sent 126b fins a una integració explícita i requalificada.

Hi ha dos aclariments factuals posteriors de la responsable, que s'han de
vincular al nou annex de governança i als seus comprovants privats abans
d'implementar-los. Dues factures amb emissor buit corresponen a
**«Associació»**. Es pot preparar la interpretació revisada de l'emissor
per a aquests dos casos concrets, amb procedència explícita; els camps
originals buits i les factures físiques existents es conserven. Això no
aprova els altres camps, una classificació R o una correcció genèrica
d'emissors absents, ni autoritza UPDATE històrics.

Per a les sis factures sense context d'inscripció o regal, la responsable
indica que deu faltar alguna vinculació, que encara no coneix i que
s'aportarà més endavant. La consulta s'ha enviat per correu segons la seva
instrucció; la vinculació continua ajornada. No es classifiquen com a
factures manuals independents ni es crea una extensió del writer per
eludir la cobertura. Els sis originals, grups i dates es preserven en
revisió fins a disposar del vincle acreditat.

INTRA conserva READ de navegació i la quarantena dels rols absents
10/11/12/72 aprovats a C40. La preparació dels permisos ha de partir del
destí poblat; no acredita un canvi de l'autoritzador runtime. UC090 i els
consumidors continuen necessitant validació dels ponts, resums i cobertura;
no s'han de crear esdeveniments, cobraments o factures per omplir taules noves.
`gestio.intranet`, l'antiga intranet independent, continua exclosa del circuit.

## Seqüència de preparació i assaig

Aquesta seqüència completa la
[guia ordenada](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md#ordre-per-a-una-aplicació-dev-posterior);
no la substitueix ni autoritza aplicar SQL a les BD reals.

1. **Congelar fonts i decisions.** Revisar els sis snapshots, la ref
   propietària i els pins de codi/política. El tall d'aplicació futur exigirà
   exports coherents i aturada d'escriptures: la data d'emissió, l'ID màxim
   i `GENERADA` no són un watermark de modificació.
2. **Preparar offline i verificar el paquet.** Executar el preflight i la
   preparació existents amb les dues opcions globals; revisar classificació,
   recomptes i `verify-package` amb SHA extern. Preservar materials, revisions
   i exclusions sense alterar els reports per obtenir un resultat favorable.
3. **Restaurar un laboratori aïllat complet.** Carregar les quatre còpies amb
   totes les files i el ledger original del snapshot, amb identitat de
   servidor i noms `migration_lab_*` verificats. No marcar manualment passos
   nous ni confondre aquesta restauració amb una migració a DEV.
4. **Aplicar estructura amb els executors existents.** Plans/dry-run WEB,
   GESTIO i INTRA; SIF amb MigrationRunner, guards, lock i postflight de cada
   fitxer. Les excepcions exactes de laboratori EXEC17/20 es mantenen amb
   l'abast documentat. El tram dels 90 pendents continua EN CURS.
5. **Assajar les dades no fiscals i la còpia administrativa.** Respectar la
   separació dels 976 UPDATE autoritzats, els 3.075 INSERT preparats i les
   65 còpies administratives absents. Comprovar abans/després, col·lisions,
   pauses, represa i replay amb els mateixos motors; conservar IDs i IDPAG.
6. **Preparar permisos i handoff UC011.** Exportar INTRA postcòpia, regenerar
   RBAC amb els gates ja aprovats i mantenir quarantena. Lliurar els CSV,
   material, inputs qualificats i revisions al propietari; claims, cobertura
   manual, originals R i custòdia continuen amb els seus guards.
7. **Exportar els destins nous del laboratori.** Utilitzar el client oficial
   sobre els quatre esquemes físics i conservar bytes/procedència. El manifest
   V2 declara `ISOLATED_LABORATORY`, cada nom físic i UUID; el seu SHA és
   extern. No substituir-lo pels dumps anteriors ni inventar capçaleres DEV.
8. **Executar el postflight conjunt existent.** Conciliar còpies, contingut,
   referències, factures administratives, RBAC i preservació WEB/SIF sobre
   aquells exports nous. Recollir metadades i orfes amb els col·lectors
   existents; errors, dades desconegudes i exclusions continuen visibles.
9. **Tancar l'evidència i preparar l'aplicació posterior.** Documentar què
   s'ha executat i què continua en revisió, amb recompte d'origen/destí,
   absents, divergents i orfes, replay i comparació de valors. Regenerar els
   materials que canviïn de font. La revisió UC011, l'aplicació controlada
   futura i la validació funcional al hosting són passos separats.

## Estat del lliurament

La preparació global s'ha executat amb exit0: 860 artefactes vinculats,
63 directoris, 59 pins de codi i 57 contractes estables. El verificador del
paquet ha passat amb SHA extern del report. Les evidències C40 es conserven
amb els seus SHA; la matriu SIF C41 R3 té 179/179 comprovacions amb 471
inputs estables. La suite offline executa 692 casos correctes i n'omet sis
natius MySQL: aquests no es presenten com a executats. El guard de pins
global d'aquella suite detecta el canvi concurrent del catàleg generat;
la requalificació separada comprova els quatre SHA canviats i 50 proves,
sense reetiquetar l'intent inicial com a PASS immutable.

[Preparació global](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation41-source-archive-gap-verification.json)
· [Proves offline i límits del guard](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation41-local-offline-verification.json)
· [Tancament SIF R3](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation41-sif-source-binding-verification-r3.json).

**L'assaig complet encara està en curs**: el resultat final, el ledger real,
els exports postmigració i el postflight s'han d'incorporar amb evidència
quan acabin. No es declara PASS global ni tot migrat.

Codi, contractes, instruccions i agregats poden versionar-se; dumps, deltes,
casos individuals, payloads i patchs de dades es conserven privats fora de
Git. Cap SQL sobre WEB/GESTIO/INTRA/SIF reals, cap UPDATE o reemissió de
factures històriques, cobrament/devolució, registre AEAT o hash fiscal nou,
activació, desplegament o merge a main formen part d'aquest lliurament.

## Dependència UC011: coexistència de numeració i retry R

Els 64 inputs ordinaris i l'input R qualificat separadament superen el
checkpoint fiscal del snapshot inicial. El preflight canònic UC011 els
rebutja abans d'escriure: exigeix una decisió de coexistència explícita.
Ni el perfil seleccionat `126b` ni l'últim HEAD revisat `06d` tenen una API
que consumeixi aquesta decisió. La qualificació del builder i el DDL
complet no resolen aquest bloqueig. Cal observar també els checkpoints del
postflight; no es pressuposa que el DDL els modifiqui.

El diagnòstic SELECT-only
[08_historical_sequence_checkpoint_readonly.sql](../../scripts/migration/4bd-2026-10-29/sif_dev/08_historical_sequence_checkpoint_readonly.sql)
complementa el preflight existent i no avança cap número. El contracte de
coexistència proposat correspon al mateix preflight/servei UC011: abast
acotat a font, lot, emissor, sèrie, any i checkpoint, amb prova efectiva
d'emissió nova aturada i rebuig per defecte. La decisió està pendent;
no existeix encara un permís executable ni s'ha relaxat cap guard. El
cutover i la numeració futura són passos posteriors separats. No utilitzar
`FiscalSequenceRepository::next()` com a reparació ni crear un altre writer.

També s'han reproduït dos defectes del consumidor propietari i preparat
pegats privats mínims contra `06d`, sense aplicar-los a #870 o copiar-los
al runtime de #1410: variable de candidat de lineage sobreescrita i comparació
literal de `DETAILS` JSON incompatible amb la reserialització de MySQL.
Les proves focalitzades són 35 i 46 casos, respectivament; no qualifiquen
el writer complet ni el perfil `126b` per extensió. Cal seleccionar i revisar
la composició del propietari abans d'importar. El reús idempotent del servei
conserva les factures però afegeix auditoria explícita `REUSED`: no exigir
zero escriptures globals al seu replay. Els seus CLI actuals exigeixen
literalment `sif_dev` i no s'han d'executar contra un laboratori reanomenat.
