# EXEC-MIGRACIO-PONT-DOCUMENTAL-I-CONCILIACIO-FONTS-2026-11-05-45

**Data:** 05/11/2026, Europe/Madrid. **Estat de l'encàrrec:** ACORDAT
EXPRESSAMENT per la responsable. **Estat d'aplicació:** NO EXECUTADA a BD
reals; implementació i proves s'acrediten separadament.

## Encàrrec i font

Després del lliurament C44 la responsable pregunta si només falta reproduir
les migracions. Codex respon que la reproducció dels snapshots ja està
comprovada i enumera quatre pendents: integrar el pont documental WEB dels
72 casos, revisar 302 materials i 14 divergències protegides, resoldre CI i
validar el codi/destí actual, i aplicar posteriorment de manera controlada.
La resposta literal de la responsable és **«fes doncs»**.

Aquesta instrucció autoritza continuar el desenvolupament i la conciliació
necessaris. Es mantenen les prohibicions expresses d'executar SQL sobre
`web_dev`, `gestio_dev`, `intra_dev`, `sif_dev` o producció, activar circuits
fiscals, desplegar o fusionar a main. El traspàs real continua sent un pas
posterior; «fes doncs» no anul·la aquestes prohibicions ni valida informació
material que no consti a les fonts.

## Integració del codi existent

Conservar C43/B09 i C44 amb els seus artefactes i qualificacions. La
continuació parteix del cap públic C44
`d7dd8150328791c9c6b83bcd44268457ddb96311`, no dels HEAD privats temporals.
Integrar a la branca responsable els dos commits de main posteriors a
`4ee0474`, fins a `bab4d32ce6c2b456a4b81d20dc187c78ccd8f320`, preservant
ambdues ascendències. El contrast mostra deu fitxers de presentació/consulta
WEB i proves; cap SQL, esquema, runner o ledger nou. Requalificar els
consumidors i el context nous, sense editar els fingerprints històrics.

UC011/#870 conserva propietari independent. La continuació #1515 no aporta
un writer històric WEB; les peces d'importació/cobertura s'han de comparar
per contracte, no importar-les en bloc ni eliminar el permís i hold C43.
No escriure a les branques propietàries. No incorporar els SQL ACL d'altres
PR com si ja fossin integrats o activats.

## Pont documental històric acotat

Preparar un recorregut explícit dins del planner, writer, CLI i outbox
canònics existents, per als 72 casos revisats del handoff C43: 64 ordinàries
i vuit R. No crear un writer o importador alternatius. El mode ordinari
continua rebutjant documents històrics; un pla històric no l'habilita.

El pla privat, amb SHA extern, ha de vincular política, font, material,
claim literal d'origen i UUID SIF real, estat HISTORICAL/NO_VERIFACTU/MIGRACIO,
rectificació tipada i perfil físic real de SIF i WEB. Revalidar el material
amb els components de l'importador existent. Els UUID de LAB no són una
identitat de servidor DEV ni una autorització per reutilitzar el seu pla.

Conservar el grup documental literal original i tots els membres previstos
amb ID, ANY, MES, CURS, IDPAG i ENTITAT tipada, distingint NULL de zero.
Revalidar el conjunt complet sota els locks existents. PACK i canvis de curs
amb diverses edicions són admissibles només per coincidència exacta amb
l'evidència històrica revisada; no relaxar el planner ordinari.

Per a un enllaç absent, preparar una inserció amb el tipus documental
canònic, clau canònica i FORMA_PAGAMENT NULL, sense inventar un cobrament.
VERIFIED expressa comprovació de la projecció documental, no emissió fiscal
o dret individual. Una relació existent conserva ID, clau i metadades:
exactament conforme es pot reprendre; contingut divergent o PENDING/
REVIEW_REQUIRED no s'actualitza per fer-lo coincidir i queda en revisió.

No crear ni modificar factures, línies, orígens INSCRIPCIO, visibilitat,
grants, consentiments, diners, numeració, cadena, hashes fiscals o AEAT.
El pont grup/UUID no concedeix accés a factura o PDF. Els controls actuals
de subjecte, document i origen del portal i les polítiques d'UC044 es
conserven.

Fer servir el mateix outbox/event i els seus leases. El SHA complet del
pla, cas, target, intent i lease s'han de vincular a evidència durable abans
del commit WEB. Es pot reutilitzar un journal privat immutable/fsync i lock,
amb els esdeveniments tècnics existents; no sobrecarregar LAST_CODE,
IDEMPOTENCY_KEY o LEASE_TOKEN per dissimular un camp absent. Si un commit
és ambigu, rellegir sota el mateix pla abans de confirmar o reprendre.
No modificar manualment el ledger de migracions ni donar per complet un
rebut que només s'hagi escrit després d'un commit sense vinculació prèvia.

Aquesta és la traducció tècnica de l'abast documental ja demanat i acceptat;
la responsable no ha seleccionat literalment signatures PHP o format de
journal. Les proves han de demostrar idempotència, divergències, locks,
rollback i recuperació, amb mode dry-run i denegació per defecte.

## Conciliació dels materials segons les fonts

C41 ja valida R1 per diferències per a baixes amb retorn acordat. C45 no
crea una categoria fiscal nova ni amplia el «SI» donat per als set casos
C43. La revisió identifica deu R addicionals amb el supòsit ja aprovat:
retorn acceptat explícitament i cobrament previ documentat a FRACCIO,
anotació de diners pagats o factura TPV generada pel callback correcte.
S'han contrastat les escriptures PHP originals que donen aquest significat
a les columnes; no es dedueix la cronologia només de dates d'exportació.

El manifest privat de la revisió de les deu R és
`d3d9f78e5b3b69eefc222cdc750853e0f5b9e29a2590e4be468a3a2b9f950806`.
Conservar-lo immutable i vincular un perfil actual addicional al seu SHA,
a aquesta política i als hashes dels components purs actuals. Els inputs
antics i les seves etiquetes de revisió no es reescriuen. La qualificació
pura de material no equival a l'admissió pel SIF, import executat, prova de
retorn bancari o autorització per ampliar el lot de coexistència de 65.
Les deu R no s'incorporen implícitament al lot documental dels 72.

La projecció candidata de revisions materials és de 292, amb 275 R i 17 A,
si les deu qualificacions passen amb el codi actual. El recompte brut C43
continua essent 302 i es conserva; l'overlay identifica exactament el que
canvia, amb les proves i els límits. No qualificar peticions de retorn,
ofertes, dubtes o anotacions d'un altre membre com si fossin una acceptació.

Les catorze divergències GESTIO ja corresponen a identitats SIF existents.
No tornar-les a importar o sobreescriure. Nou tenen explicació documental;
cinc mantenen diferències materials, de dates o vincles. Conservar totes
les versions i els recomptes bruts; una explicació no canvia cap cel·la.
Les disset A exigeixen el seu tractament propi: no forçar flags ni inventar
orígens per esquivar la unicitat de cobertura quan diverses factures
parcials comparteixen inscripcions. Les sis vinculacions ajornades, les
121 SL només a GESTIO i la quarantena 10/11/12/72 continuen vigents.

## CI, fonts actuals i límits d'execució

La diagnosi actual de GitHub observa 39 jobs sense runner assignat ni
passos, amb anotacions que el connector no permet llegir. No atribuir la
causa a facturació, permisos o codi sense el missatge. La responsable pot
aportar el text de les anotacions; l'èxit local no certifica CI remota.

No hi ha una capacitat de hosting confirmada que permeti obtenir ara nous
exports coherents. Preparar el procediment amb les eines existents i
consultar només la informació que falti. Una futura aplicació necessita
snapshot coherent, servidor/esquema real, quiescència i validació funcional;
els dumps LAB són evidència, no SQL per importar a DEV.

**SUPERADA PER C45:** només la limitació de l'encàrrec C44 a empaquetat i la
manca de comprovació documental dels deu casos quan les noves proves ho
acreditin. No se substitueixen les decisions fiscals, d'accés o d'aplicació
real. No es dona per acabada tota la migració perquè una preparació passi.
