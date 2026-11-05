# Migració — equivalència temporal en la conciliació: proves C29

**Resultat: preparació offline C29 verificada, amb dades i dependències en
revisió.** No acredita aplicació, completitud de tota la migració o validació
al hosting. Les execucions actuals i les evidències anteriors es distingeixen
amb els seus inputs i límits.

| Execució o evidència | Resultat i abast |
| --- | --- |
| Reproducció independent sobre C28 | 27 casos; sis falses divergències temporals reproduïdes; controls de divergència real conservats |
| Python pur actual | 256/256 mètodes, sense skips; 49 compilacions Python correctes i diff check 0 |
| Prova independent actual | 27/27 casos sobre els generadors i postflight reals; inclou files preexistents sense lots nous |
| Dossier privat actual | 21 mètodes correctes, inclosos dins els 256; divergències reals i observacions equivalents separades |
| Preflight profund de la CLI R2 | Exit 0 en 44,609 s; sis snapshots, 289 taules; SOURCE_PREFLIGHT_REVIEW, sense crear sortides |
| CLI INTRA R2 amb originals privats | Exit 0 en 1,651 s; 1.896 files, 25 lots i 10 destinacions; 35 fitxers i 14 directoris revalidats |
| CLI integral R2 amb originals privats | Exit 0 en 507,210 s; 3.075 files, 60 lots, 37 destinacions; 782 fitxers i 56 directoris revalidats |
| Fonts SIF C29 | 83/83: 75 de compatibilitat històrica i vuit de current90-c29; 457 pins estables; cap SQL o connexió |
| PHP C28 retingut | Sis suites, 541 comprovacions, 16 fonts intactes; cap reexecució C29 |

## Defecte reproduït i cobertura actual

La reproducció independent sobre facec52d mostra una inconsistència entre
la comparació de literals dels generadors offline i el comparador temporal
del runner existent. Sis dels 27 casos són representacions temporals
equivalents que el codi C28 classificava com a divergents. Els resultats RED
acrediten la reproducció del defecte, no un PASS del codi anterior.

Els tests actuals usen els generadors comercials i INTRA reals amb DDL i
INSERT sintètics. Cobreixen DATETIME/TIMESTAMP, fracció zero, precisions
diferents compatibles, dates zero i les dues polítiques de dates; també
VARCHAR, pèrdua de microsegons, tipus diferents, metadades absents o
invàlides, NULL/buit/zero i imports literals. No hi ha noves conversions
enter→text a INTRA. El postflight comprova files preexistents sense cap
lot de files noves i manté una diferència real d'un microsegon en revisió.

El dossier s'exercita amb una fila que conté alhora una equivalència
temporal i una divergència real. El camp equivalent deixa changed_fields
i es conserva com a observació separada; la fila divergent continua al
dossier privat. La coherència entre classificació i diagnòstic es prova
sense acceptar cap valor ni crear SQL corrector.

La selecció defineix per endavant les classes pures i declara els 256
mètodes executats. Cobreix 54 mètodes del preparador, 38 dels
comparadors/DDL/postflight temporal,
28 del productor UC011, 14 de conflictes, 21 del dossier, 19 de cohorts
comercials, 32 de factures administratives, 28 de referències, 13 de RBAC
i nou de lineage. Els 56 pins de runtime, 42 contractes i 18 helpers de
proves són estables abans/després; 49 compilacions i diff check passen.
Dos assajos de lot buit arriben al retorn inicial del dry-run existent;
els modes amb lots no buits, clients de BD i sockets tenen guards.
No s'ha executat SQL ni s'ha obert cap connexió a BD.

El rebut pur R1 conserva dues fallades de fixtures que esperaven encara
41 contractes C28 en lloc dels 42 actuals. Corregida aquesta expectativa,
la selecció completa s'ha repetit en R2 amb 256/256 correctes. Les fallades
anteriors es conserven amb el seu log i no s'han reetiquetat.

## Execucions sobre originals i procedència

La CLI versionada integral R2 s’ha executat sobre els sis originals privats
i ha acabat amb exit 0 en 507,210 s. Les fonts es conserven fora de Git.
S’han persistit els snapshots abans/després: 56 fonts runtime, 42 contractes,
83 evidències de classificació, 15 referències, 148 SQL i 32 fonts del perfil
propietari seleccionat; també cinc components de context amb 108 evidències
i 180 entrades SQL, inventaris superposats que no són totals addicionals.
El verificador posterior acredita que aquests inputs continuen coincidint.

La classificació cobreix 95/95 taules i 903/903 camps: 82 COPY,
tres COPY_AND_DERIVE, set EXCLUDE, una OWNER_HANDOFF i dues REVIEW.
No hi ha bloquejos de classificació; continuen les revisions del model WEB
subscriptors, staging GESTIO legacy_facts_rels_snapshot i cobertura històrica
SIF historical_invoice_legacy_coverage. El pla SIF conserva 90 pendents i
el mateix suport de recuperació, sense execució SQL o aprovació funcional.

El paquet conté 3.075 files candidates en 60 lots per a 37 destinacions.
El verificador ha recorregut el conjunt exacte de 782 fitxers i 56 directoris,
ha recalculat les empremtes i els bytes, i ha comprovat fitxers regulars,
sense symlinks o hardlinks addicionals, i marcador final privat complet.
El binding pur del finalitzador WEB existent accepta el report i els 60 lots.
Els fitxers de lots, inclòs el manifest, són idèntics als talls C12 i C19–C28;
els JSONL i l’índex inicial de conflictes també són idèntics a C28.

La nova comparació no elimina cap cas dels originals d’aquest assaig:
976 files divergents i 2.790 camps diferents abans i després, zero files
eliminades per equivalència temporal i zero camps temporals separats en
aquell dossier. Aquests recomptes no es generalitzen a futurs exports.
La reproducció sintètica de sis falses divergències és una evidència separada.

Vuit dels nou artefactes del handoff estudiants UC011 són idèntics a C25:
cinc CSV, literals originals, descriptor de lector i manifest de fonts.
El report restant només canvia implementation_sha256 del generador comercial
compartit. No s’afirma igualtat dels nou artefactes ni una nova execució del
parser propietari. La prova C25 es conserva amb l’abast dels vuit inputs
intactes. Els quatre CSV d’identitat anteriors són idèntics a C28 i es
conserven el perfil seleccionat 126b/32 pins i el contracte separat a44.

La revisió acotada de main92f6d756 i del propietari UC011afcda232 no adopta
codi nou. El DDL newsletter és un candidat pendent de qualificació. Vuit de
les nou fonts del contracte a44 són iguals; canvia
HistoricalStudentPrivateBatchPairPublisher. La seva futura adopció requereix
un contracte runtime diferenciat; el publicador atòmic és fora d’aquells nou
pins. No s’han executat les proves documentades per aquell nou HEAD.

El primer intent integral C29 R1 es va aturar deliberadament amb SIGTERM,
exit -15 en 87,944 s, abans de modificar el dossier per corregir-ne la
coherència. La sortida parcial i el rebut es conserven sense PASS. El
preflight i INTRA R1 corresponen a aquell runtime anterior i no s'atribueixen
al tall R2. La nova preparació usa una carpeta privada nova.

La vinculació SIF C29 executa 83 casos purs: 75 de compatibilitat històrica
i vuit del perfil current90-c29; conserva 457 pins estables.
Qualifica quatre referències del registre i l'annex EXEC29 congelat; manté
els 148 SQL i els plans històrics. C28 continua com a perfil històric amb
els seus inputs. No s'aproven efectes funcionals nous.

Les sis suites PHP C28 sumen 541 comprovacions (13/98/47/158/209/16) i
acrediten 16 fonts. Els seus bytes s'han conservat; els rebuts es reutilitzen
amb aquell abast i no s'etiqueten com a noves execucions. No hi ha assaig
MySQL nou en C29 ni prova propietària documental reexecutada.

Les revisions de dades, identitat i material continuen obertes.
Cap SQL o connexió a BD real, importació, grant/seed, HMAC, factura
modificada/reemesa, cobrament, hash fiscal/AEAT, activació, desplegament o
merge. La integritat del paquet s'acredita als límits de l'execució;
els consumidors posteriors han de revalidar-lo i comprovar el destí actual.

Traça: [resultat estructurat](migracions-4bd-2026-10-29/continuation-temporal-equivalence-reconciliation-c29.json),
[guia](../05-bases-de-dades/MIGRACIO-CONCILIACIO-EQUIVALENCIA-TEMPORAL-2026-10-30.md),
[EXEC29](../../00-control/01-governanca/EXEC-MIGRACIO-EQUIVALENCIA-TEMPORAL-CONCILIACIO-2026-10-30-29.md)
i [vinculació SIF](migracions-4bd-2026-10-29/continuation29-sif-source-binding-verification.json).
Els rebuts privats conserven logs i comparacions; el repositori publica
només agregats i evidència de codi, sense dades personals, IDs, literals
o empremtes de dades.
