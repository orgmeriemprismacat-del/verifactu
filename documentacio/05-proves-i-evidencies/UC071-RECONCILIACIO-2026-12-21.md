# UC071 — Reconciliació amb main (21/12/2026)

Base exacta: 37ff8ad54985e042bbfa4382d40e2923cf73e9e3. Candidata anterior:
#2205, f70b467c999ff4bcf404ddac4f7a7b5e87932578. Aquesta branca substitueix
la candidata antiga per a revisió: no integrar totes dues. #2112 ja està
integrada; no es torna a implementar. #2220 i la resta de main es preserven.

## Canvis específics

- Confirmació, represa i estat passen pel controlador privat UC071; el
  modal continua emprant la previsualització del servidor i només refresca
  Consulta alumne quan el resultat terminal és correcte.
- Es conserven les connexions candidates de #2205 (execució acadèmica,
  PAY, despeses acumulades i cobrament posterior, projecció, correus,
  Moodle, evidència i recuperació). No s'activen cap mecanisme ni flag.
- FAC044: es conserven **els fitxers propietaris de main** i les seves
  proves. UC071 invoca transferReservedCourseCancellation amb la reserva
  pròpia sencera, el contracte FAC044_RESERVED_TRANSFER_EXECUTION_V1
  independent i la lease real. La clau de recuperació remet al mateix
  cas/version/prova; no s'allibera la reserva abans del traspàs, no es
  crea cap saldo i no es reautoritza cap devolució. La finalització del
  cas és propietat de FAC044, no del modal.
- No s'infereix una autorització a partir de la previsualització,
  l'elecció de canvi, el nom de Secretaria ni un booleà del navegador.
  Un supòsit fiscal que necessiti emissió o rectificació que no estigui
  acreditada no pot avançar. Una reserva parcial amb una resta no
  resolta no pot passar per l'API de reserva sencera.

## Matriu de revisió

Cada cel·la indica l'operació econòmica que ha de quedar provada contra
el motor original (P = import del curs de destí + despeses acumulades;
C = diners realment cobrats, no saldo disponible). La prova JS és
només d'estimació; no acredita l'execució econòmica o fiscal.

| Origen | Mateix import | Més car | Més econòmic |
|---|---|---|---|
| Impagat | C=0, pendent P | C=0, pendent P | C=0, pendent P |
| Parcial | traspassar fins P; pendent P−C si positiu | traspassar fins P; pendent P−C si positiu | traspassar fins P; excés C−P si positiu |
| Total | conservar titularitat; pendent o excés segons despeses | traspassar fins P; pendent P−C | traspassar fins P; excés C−P si positiu |

Cobertura addicional: desglossament de despeses i prioritat curs primer
en fraccions; AP i factura preemesa; factures de fraccions; titularitat
de pagador no alumne; històric i ajust; V5 reserva pròpia i excés; no
duplicate PAY ni efectes per represa. Cal regressió PHP/DEV de cada cas,
amb comprovació de moviment, factura, projecció, estat acadèmic, Moodle,
correus, traça i resultat a Consulta. No confondre una estimació o un
contracte privat amb un circuit públic executable.

## Estat de verificació i dependències

- Node: sintaxi dels dos JS i 85 particions, 108 acumulacions, 7 ajustos,
  3 previsualitzacions fiscals i 91 projeccions curs-primer: PASS.
- PHP CLI no disponible en aquesta sessió: proves PHP de regressió
  incorporades però no executades; no s'ha executat cap SQL real.
- La connexió privada de FAC044 no constitueix el productor acadèmic
  CUR010 ni un disparador HTTP. Requereix la lease compartida real,
  l'aprovació independent de l'operació i el corredor propietari;
  mantenir REVIEW mentre no existeixi aquesta composició. No inventar
  consentiments ni evidències.
- La validació funcional completa a DEV correspon a Meriem quan disposi
  del servidor. Aquesta reconciliació no és GO de producció.

## Increment després de la incorporació del propietari compartit (21/12)

Base actualitzada: main 701b6d852db3ebe11b0cf8d8933207684e347827.
La #2221 conserva el seu abast UC071. S'han reconciliat els dos connectors
existents de projecció (la comprovació de moviment fiscal scoped i el lector
específic de cobrament UC071) sobre les últimes versions compartides, sense
retirar el nou fence #1986 ni modificar FAC044.

- NEW: obtenció de la lease real `PendingRefundRuntimeFence` amb la baseline
  de l'aprovació independent. Els mutexos preexistents passen a ser propietat
  del servei compartit, sense reentrància. L'intent durable es marca després
  d'adquirir la lease, abans d'escriure l'event, i no es consumeix si està
  ocupada. Es comprova la mateixa lease abans/després del commit SIF i després
  de tancar WEB. Un resultat incert posterior al marcador no crea un nou intent.
- PREPARE → WEB → ACK: l'adaptador UC071 obté la lease només des del callback
  del projector; la manté en els checks abans i després del commit WEB i ACK SIF.
  Utilitza el WEB writer de projecció del propietari compartit, no reutilitza
  el writer acadèmic. Mateix contracte en la recuperació FAC044; un ACK existent
  no torna a adquirir la lease, ni genera moviments o projeccions nous.
- Composició: la ruta UC071 carrega el mateix fitxer privat protegit
  `sif/private/config/fac044-projection-owner.php`. Si no hi ha el propietari,
  cobertura o gate compartit, NEW no avança. L'evidència de la revocació
  PAY, la protecció d'accés i la cobertura de tots els escriptors continua
  sent obligatòria. No s'ha activat cap flag ni s'ha canviat el motor comú.
- Generació d'evidències: el CLI existent accepta
  `php sif/scripts/course-change-original-evidence.php context ID CLAU ACTOR`
  per extreure una fotografia candidata de l'intent confirmat, matrícula,
  rebuts originals #2179, lots, factures i reserva real sota locks; no és
  una aprovació i no registra diners. La variant `generate ID CLAU ACTOR`
  consumeix aquesta fotografia de destí staged mitjançant el productor
  privat de dues autoritats independents
  `sif/private/config/course-change-evidence-producer.php`, valida
  les dues signatures i el contingut exacte, i publica amb el mecanisme
  immutable existent. No inclou claus privades, no genera consentiments,
  no aprova automàticament casos no verificats ni converteix un candidat
  en una autorització. El CLI no es connecta al navegador ni a SMTP.

Proves de regressió noves: course-change-shared-projection-lease-no-db.php
i course-change-evidence-context-no-db.php (PHP no disponible aquí;
no executades). Node, particions i despeses: 294 comprovacions PASS.
La part de capturar evidència queda implementada; l'autoritat que signa
i programa el productor, l'evidència de preparació INTRA i la cobertura
real de tots els escriptors WEB/INTRA continuen pendents de composició.
Els casos amb despeses impagades sense factura de destí acreditada,
origen amb roots ja traspassats (lector completat a la continuació inferior), fiscal multiàmbit no resolt i el corredor
acadèmic de CUR010 encara no es poden considerar finalitzats.
No GO operatiu; Meriem validarà al servidor DEV. Sense merge, DDL, flag o desplegament.

### Continuació · propietari del rebut en canvis successius

Base reconciliada amb main `5db10a512eba` (controls transversals DEV
del callback/cobrament legacy i projecció PACK/GRUP/UC088; sense canviar
aquests fitxers). Es manté DEC-INTRA-CANVI-CURS-SENSE-CONSENTIMENT-20261218
i els contractes propietaris del 19/12.

- **IMPLEMENTAT en candidata:** el lector privat UC071 reutilitza
  `TransitionalEnrollmentFundSnapshot` per traçar cada lot actiu fins al
  rebut físic únic i `CourseTermsFundEvidence::verifiedReceiptReader` per
  validar la cobertura, l'atribució, el certificat i l'amo econòmic REAL
  del rebut original amb l'IDPAG original. El lector revalida el moviment
  de destí existent i el seu propi àmbit fiscal registrat; no substitueix
  la factura del rebut original per la de l'últim curs. En una cadena
  A → B → C, la prova signada de B o C vincula el seu lot i residual
  actuals a l'arrel A. Una signatura antiga sobre un altre lot, residual,
  matrícula, factura actual o IDPAG no serveix. El lector de captura i
  el de l'executor consumeixen el mateix contracte.
- Es reutilitza el verificador tipat d'obligació i titularitat de
  #1986. Es preserva l'empremta dels rebuts directes, no es crea una
  altra atribució de cobrament, no hi ha saldo ni consentiment afegit.
  El canvi no torna a cobrar les despeses mantingudes en la cadena.
  FAC044/V5 i les composicions alienes a UC071 romanen intactes.
- Límits: la prova d'ascendència del motor comú rebutja lots d'arrels
  barrejades, reversals o certificats/atribució no verificats; la prova
  canònica de #2179 només cobreix un rebut CURS individual confirmat.
  Un traspàs sense àmbit fiscal pot acreditar la titularitat, però no
  la cobertura fiscal. Les aprovacions independents, el fence real i
  la resolució fiscal continuen requerits. No equival a executar
  tots els canvis successius de cap a cap en DEV.

**Proves:** `sif/tests/course-change-inherited-receipt-no-db.php` afegida
per a canvi A→B→C, identitat, pagador econòmic opac, residual, invoice
scope i signatura no reutilitzable. PHP CLI no disponible: NV, no
s'atribueix PASS. Node: 85 + 108 + 7 + 3 + 91 = 294 PASS; sintaxi
del JS del modal PASS. Sense BD real, migració, flag, correus, merge o
desplegament. Es manté NO GO operatiu fins a composició i verificació DEV.

**Pendents concrets:** despeses impagades sense factura de destí
acreditada (la ruta unpaid comprova fee=0; els cobraments PAY de
despeses amb línia separada tenen prova de factura ja emesa), resolució
fiscal multifactura, rebuts històrics sense prova canònica i productor
CUR010. No es canvia la regla curs-primer: el que queda per cobrar
inclou les despeses acumulades; no s'inventa la seva imputació fiscal
o emissió. PENDENT VALIDACIÓ FISCAL en els supòsits previs.

### Entrada de treball automàtic de les evidències internes (DEV)

**IMPLEMENTAT en candidata:** el productor privat original afegeix
`php sif/scripts/course-change-original-evidence.php generate-pending LIMIT [AFTER]`.
Descobreix una pàgina de fins a 100 sol·licituds pagades amb destí
preparat i sense intent irreversible a la taula real WEB, i fa servir
l'actor i la clau ORIGINALS del diari (no un actor de sistema inventat).
Es valida i processa cada intent amb connexions noves, i es repeteix la
captura sota locks després de la signatura independent, abans de publicar.
Si la prova varia, l'emissor la rebutja; no altera el diari.
El resultat només conté comptadors, `next_after` i `full_page`. Una pàgina
amb REVIEW retorna codi 2; seguir el cursor fins al final i tornar a
començar des de 0 en una invocació posterior per revisitar casos pendents.
No es reintenta cap operació monetària, no s'aproven rebuts sense prova
ni es generen signatures locals. Un intent publicat conserva el digest
d'autorització original; el publisher existent només permet renovació
de termini o replay idèntic.

Aquesta és l'entrada programable **no activada**; cal que el productor
d'autoritats real estigui provisionat. No s'ha instal·lat cap cron,
no s'ha executat el CLI contra una BD ni se li han donat claus/credencials.
L'evidència INTRA de preparació anterior al staged, l'aprovació independent
d'operacions ja intentades i les autoritats d'entorn continuen pendents
de composició. No es confon descobrir un pendent amb executar-lo.
Prova PHP d'identitat del worker ampliada (NV per absència de PHP CLI).

### Preparació pagada anterior a l'alta del destí

**IMPLEMENTAT candidat:** el productor privat UC071 afegeix
`php sif/scripts/course-change-original-evidence.php prepare ID KEY ACTOR`
i `prepare-pending LIMIT [AFTER]`. El primer produeix el paquet exactament
compatible amb `php intranet/scripts/course-change-preparation-evidence.php publish`;
el segon selecciona pàgines acotades de peticions pagades sense destí i sense
intent monetari, incloses les fases PAID_PREPARED i PAID_PAY_BLOCKED.
Totes les captures es fan amb els locks existents, connexions separades,
identitat original, edicions reals, rebuts canònics, factures i reserves.
S'afegeix l'empremta del FRACCIO original (mai el text brut), i es comprova
si cal una atestació independent de la fracció. Les renovacions conserven
l'abast immutable i l'IDPAG reservat. No es crea cap autorització a partir
de la previsualització ni es publica si el context canvia mentre es signa.

Contracte del desplegament privat, **no activat**:

- `sif/private/config/course-change-preparation-producer.php`: Closure
  que rep el context real i retorna el registre signat `json/signature`
  per l'autoritat comercial/fiscal responsable, amb el domini existent
  UC071_PREPARATION_APPROVAL_V1, no una signatura de l'alumne. SIF verifica
  el registre amb SIF_DEV_COURSE_CHANGE_PREPARATION_PUBLIC_KEY i l'abast
  exacte (origen/IDPAG, actor, clau, hash, edicions, imports, notes, despeses
  anteriors i noves, i fracció). Una planificació MANUAL_REPLACEMENT
  segueix sense ser resolució fiscal.
- `sif/private/config/course-change-preparation-publisher.php`: Closure
  que rep el paquet `request/record` i el comunica mitjançant el transport
  privat autenticat de l'entorn a l'entrada CLI INTRA existent; retorna
  únicament el digest de la publicació confirmada. La clau pública INTRA
  ha de correspondre a la mateixa autoritat. No crear un endpoint públic.
- El worker no genera signatures, no dona consentiments, no crea destins,
  no activa l'executor i no altera l'estat econòmic. Un REVIEW no canvia la
  clau ni el diari; es continua pel cursor i es revisita la pàgina posteriorment.
  El publisher i executor existents tornen a verificar la prova.

Prova nova `sif/tests/course-change-preparation-packet-no-db.php`:
fixtures de canvi pagat i parcial, edicions diferents, IDPAG, import
manual, fracció original amb digest, fee previ i increment, renovació en
fases bloquejades, signatures amb domini/termini/abast incorrectes.
PHP CLI absent: prova PHP NV. Regressió Node de 294 assercions PASS (85 +
108 + 7 + 3 + 91); sintaxi JS PASS. No s'ha provisionat claus, transport,
cron ni executat contra una BD real. Continuen pendents els emissors
independents reals, la cobertura de tots els canals, les despeses unpaid
sense contracte fiscal d'emissió i els supòsits fiscals multifactura.

### Prova interna de comunicació unpaid i dades originals de notificació

**IMPLEMENTAT candidat:** `intranet/scripts/course-change-preparation-evidence.php`
afegeix `notice-context ID KEY ACTOR` (digest de les dades originals quan
l'origen encara és actiu), `unpaid-context ID KEY ACTOR` (context real
després de l'ACK WEB/Moodle), `generate-unpaid ID KEY ACTOR` i
`generate-unpaid-pending LIMIT [AFTER]`. El worker privat INTRA usa la
connexió WEB DEV original, transacció de lectura coherent i mutex de
comanda; no retorna noms, DNI, correus ni notes, sinó exclusivament la
prova exacta, IDs interns i digest de destinataris i dades de plantilla.
Reutilitza el validador real del checkpoint unpaid i NoticeData, sense
fabricar una aprovació provisional per poder llegir les dades. El
terminal segueix exigint la mateixa prova signada i context de lliurament.

El productor privat de l'entorn
`intranet/private/course-change-unpaid-notice-producer.php` ha de
retornar json/signature de l'autoritat independent, després de verificar
també el circuit SIF (absència de cobraments, devolucions i abast fiscal).
El worker comprova la signatura, l'abast i la prova de destinataris;
recaptura la petició sota el mateix mutex abans de publicar amb el
publisher immutable existent. No s'instal·la cap clau o worker real.
Un destí ja cobrat no es converteix en nou candidat zero-paid: conservar
la prova de l'operació original i el mecanisme de recuperació terminal.
No es relaxen les verificacions SIF del terminal ni es crea PAY o correu
a partir d'una captura. Es mantenen plantilla i selecció enviar/no enviar.

Prova PHP ampliada de canvi d'abast (imports, IDPAG, destinataris,
actor, canvi d'edició, destí, fiscalitat o pagament no autoritzats).
PHP NV; regressió Node PASS 294 i sintaxi JS PASS. Aquesta connexió
resol la generació de context i publicació automàtica de proves per
a unpaid sense despeses; no substitueix els signants o guards reals.
Les despeses unpaid amb nova factura i amb/sense rectificació es mantenen
pendents de la connexió fiscal/col·lecció, tal com consta a la ratificació
de la decisió de despeses del 21/12.

### Preparació protegida del destí amb despeses i zero pagaments

**IMPLEMENTAT candidat:** la confirmació unpaid amb fee positiu passa
pel mateix propietari de reserva d'IDPAG, bloqueig PAY d'origen i staging
fenced del destí que ja existeix. El context independent SIF diferencia
els plans MANUAL_UNPAID_NEW (cap document anterior) i
MANUAL_UNPAID_REPLACEMENT (una factura anterior canònica, emesa abans
del cobrament i sense cobrament). L'abast durable és
UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1, amb paid_cents=0,
source_invoice explícit nul o UUID verificat, despeses anteriors i
increment exactes. No es crea una rectificativa quan no hi ha factura.
No es modifica la política d'IVA ni se signa cap aprovació fictícia.

El productor automàtic de preparació també detecta aquestes peticions.
Sota locks comprova absència d'antecedents de moviments, pagaments i
reserves (no solament el zero WEB), FRACCIO buida i cap data de pagament.
Els casos històrics sense prova, múltiples documents, marca WEB de factura
sense document SIF i qualsevol rebut/traspàs anterior queden REVIEW.
La ruta paid sense diners no pot cridar el driver de traspàs positiu.
El destí conserva l'import curs + fee acumulat, PAGAMENT=0 i queda
protegit sota la lease real; l'origen continua actiu fins a la resolució
fiscal/acadèmica. El modal mostra el pendent de verificació de factura
sense donar per fet un traspàs ni una rectificativa inexistent.

Proves PHP de preparació i productor ampliades (NV, PHP CLI absent);
Node 294 PASS i sintaxi JS PASS. Aquesta etapa és staging, no emissió
ni completitud fiscal/terminal. Encara cal verificar els documents
emesos pels propietaris fiscals i connectar el tancament, el cobrament
i les notificacions d'aquest camí zero-paid.

### Evidència fiscal definitiva de l'operació impagada staged

**IMPLEMENTAT candidat, no executor terminal:** nou context privat
`unpaid-fiscal-context` i productor `generate-unpaid-fiscal` /
`generate-unpaid-fiscal-pending`; reutilitzen locks UC071, la reserva
d'IDPAG i la publicació immutable signada. La prova final queda
vinculada al digest de la preparació i del staging, actor, operació,
origen/destí, imports exactes i absència de qualsevol rebut/traspàs/reserva.
No es creen parts monetàries ni UUID d'operació econòmica.

Lector fiscal propietari valida una nova F1 prèvia al cobrament amb
dues línies separades (curs i despeses acumulades), cobertura i claim UC004
reals. Si hi ha factura anterior, exigeix rectificació íntegra real,
titularitat fiscal coincident, prova UC074 i UC005, empremta canònica,
relacions exclusives i cap assignació de pagament a origen, rectificativa
o destí. Si no hi ha factura, exigeix absència real de document anterior
i no admet cap identificador de rectificativa. No emet factures, no
classifica IVA ni toca el motor de diners o V5.

Les proves no-DB cobreixen els dos plans i les mutacions de l'abast,
imports, IDPAG, factures, rectificació, actor, digests i proves monetàries
incompatibles. PHP CLI absent: proves PHP afegides però NV. Node manté
294 PASS i sintaxi JS PASS. Encara cal connectar el productor independent
real, l'emissió fiscal propietària, l'executor terminal zero-paid sota
fence (alta/baixa, Moodle, PAY i correus), i validar-los a DEV. No es
declara el cas complet.

La prova unpaid final també exigeix la mateixa persona a origen i destí
(DNI real comparat sota lock, mai publicat), empremtes de les identitats
acadèmiques, motiu confirmat, estat/perenne previs, pla Moodle original
validat contra les aules i digest de la preparació. El productor llegeix
el digest de les dades de notificació **reals** amb el lector i el release
privat verificat de plantilles originals ja existent; l'aprovació final
ha de signar exactament aquest valor, no qualsevol SHA. No s'envia cap
correu ni es retira cap accés amb aquesta captura. Requereix que el
release privat existent estigui provisionat a DEV. Regressions PHP
ampliades (NV, PHP CLI absent).


### Executor terminal UC071: matrícula impagada amb despeses

**IMPLEMENTAT candidat:** l'endpoint de confirmació transitori selecciona
el propietari zero-paid quan l'intent immutable té pagat zero i despeses
positives. Exigeix els documents fiscals reals verificats de l'etapa
anterior i la prova independent vigent. Registra el mateix event UC071,
CONFIRMATION/EVENT i ECONOMIC SKIPPED amb una obligació zero-paid, sense
FLOW, moviments, saldos, reserves, rebuts ficticis ni projecció monetària.
Conserva el nou IDPAG i comprova identitats, import, bloquejos i revocació
PAY original sota les mateixes connexions i locks de DEV.

Cada pas durable es reconcilia per clau original: registre SIF,
tancament WEB de l'origen (estat C), ACK Moodle del pla original,
ACK acadèmic SIF, enllaç PAY estable per l'obligació íntegra
(curs més despeses acumulades), avisos amb les dades originals i el
transport privat existent, receipt SIF i finalització WEB. Consulta
alumne només reconeix la prova terminal del subtipus corresponent.
El lector UC071 de cobertura verifica l'event zero-paid, F1/claim UC004
i la línia de despesa; admet cobraments reals posteriors, curs primer,
sense fingir traspàs. Els successors poden reconèixer la despesa
anterior acreditada. No modifica Template.php ni el motor compartit.

Proves de regressió PHP no-DB de binding, event, ACK, imports, PAY,
cobertura/claim i comunicació ampliades; NV (PHP CLI absent). Node 294
PASS, sintaxi JS PASS. Pendent d'execució real a DEV. L'emissió automàtica
de la F1 i de la rectificativa quan hi ha factura anterior **no forma
part d'aquest executor**: exigeix l'emissió prèvia real pels propietaris
fiscals, no inventa documents. També pendents el signant i els fences
independents provisionats, renovació després de caducitat del paquet,
i QA de recuperació entre BD, Moodle, PAY i SMTP. No es declara GO.

### 22/12 · Descobriment fiscal automàtic i guia de continuació del modal

**IMPLEMENTAT candidat, no emissió fiscal nova.** El productor privat
UC071 d'un canvi impagat amb despeses detecta la factura real del destí
a partir del claim UC004 i la relació exclusiva amb la matrícula staged;
rep la línia separada de despeses, no la dedueix de la diferència de
preus. Si la preparació exigia substitució, descobreix la relació de
rectificació de l'original, l'auditoria terminal UC005, la decisió
UC074 i l'event operacional correlacionat. Prefereix la prova original
única davant replays; diverses proves ambigües o inexistents són REVIEW.
La verificació original comprova imports, titularitat fiscal,
empremtes, la cobertura de F1 abans de cobrament, zero assignacions,
la confirmació fiscal UC069 **ja registrada** en emissió i el NIF del
snapshot corresponent. No es demana nou consentiment a l'alumne ni al
pagador, ni es fabrica acceptació fiscal.

El context retorna `AWAITING_FISCAL_DOCUMENTS` quan falta el document
real; no crida el signant fins que es poden comprovar les proves.
Quan existeixen, construeix el candidat final exacte **sense marcador
approved**, i els signants independents han de validar i signar exactament
el mateix payload més l'aprovació. Recaptura real completa després de
signar; no es poden substituir els documents, l'actor o l'abast.
La publicació no és l'execució. El productor no signa per si sol.

El modal mostra, només en staging impagat amb despeses i scope intacte,
la tasca fiscal del circuit controlat: rectificativa únicament si la
factura anterior consta al scope, nova F1 de destí abans del cobrament,
ID de matrícula, curs, despeses acumulades i total pendent. L'acció
Reprèn manté la mateixa clau; no obre una nova inscripció ni ordena
una segona emissió.

**Bloqueig extern verificat:** `sif/public/api/factures/before-payment.php`
de MAIN 5db10a512eba retorna 503 incondicional abans d'autenticar
o invocar UC004 (`UC069_SIF_HTTP_RELEASE_PENDING`); la decisió #2007 /
#2177 del transitori conserva circuit fiscal manual controlat.
No s'elimina el guard, no es crea un emissor alternatiu i no es marca
com a emesa la F1. La generació fiscal automatitzada queda pendent
del release autoritzat dels propietaris UC004/005/074; l'emissió
controlada ha de crear els dos components reals, la cobertura i les
traces exigides. Sense aquesta dependència no hi ha confirmació terminal
del cas.

Regressions JS: 306 assertions PASS, incloses 12 noves de scope de la
tasca fiscal; sintaxi JS PASS. PHP no-DB de descobriment, candidat exacte
i projecció ampliades; NV (PHP CLI absent). DOM candidat ampliat però NV:
Chromium executable absent i Qt WebEngine no exposat al runtime de prova.
QA real DEV pendent. No flags, migracions, merge o desplegament.

### 22/12 · Recuperació de l'evidència caducada (zero pagaments / F1 acreditada)

El mateix productor privat de les dues autoritats independents pot
renovar el sobre original quan un event impagat ja consta a SIF:
`renew-unpaid-fiscal <origen> <operation_key> <actor>` i continuació
acotada `renew-unpaid-fiscal-pending <limit> [after]`. La cerca per clau
només enruta: no autoritza ni executa. Es distingeix la primera emissió
d'evidència, sense event, de la renovació d'un event real. El candidat
de renovació conserva exactament l'aprovació original; conté fase WEB,
estat SIF, empremtes de decisió, tancament, Moodle i avisos persistits,
i el context anterior de caducitat. Sota els mateixos mutexs,
transaccions i sessions descartables DEV, comprova la firma històrica
a la data original d'emissió, l'event i fases originals, zero moviments
propis, no duplicació d'identitats i, abans del terminal, imports,
projecció i documents fiscals reals. En estat terminal verifica els
ACK i rebuts durables, sense exigir que el destí continuï impagat si
ja ha rebut el cobrament legítim posterior. Es recaptura després de
signar; si una fase, rebut o el sobre original ha canviat, es rebutja
el candidat i es reintenta amb l'original. La publicació existent
només permet estendre la vigència del mateix contingut, amb bloqueig
de fitxer immutable i respecte a la retirada. L'executor continua
exigint firma vigent a cada fase: mai usa una firma caducada per
modificar Moodle, WEB, PAY o enviar correus.

Proves de regressió no-DB ampliades: fases staged/Moodle/comunicacions,
immutabilitat de l'actor, IDPAG, imports, referència fiscal, cap part
monetària i vigència històrica vs actual. PHP CLI/BD/DOM NV; Node 306
PASS. La configuració de productor independent i la seva planificació
al DEV segueixen pendents d'operació; no s'activa cap cron ni flag.
Aquest mecanisme és específic de l'event zero-paid amb F1 acreditada;
no substitueix els executors monetaris ni el release fiscal UC004.

### 22/12 · Fraccions i descobriment fiscal del circuit pagat

**Implementat candidat UC071**: el context del productor de preparació i
del productor final desglossa tots els lots actuals acreditats pel
snapshot compartit en grups per `current_invoice_uuid` (o grup sense
scope). Cada lot conserva els cèntims reals, arrel física, rebut,
factura/línia/inscripció originals; no és un saldo ni una nova
atribució. L'ordre és canònic; la suma ha de quadrar amb els diners
cobrats, i una arrel d'una factura original diferent no es confon amb
una factura actual diferent. La preparació no pot declarar un scope
inexistent o descartar-ne un de real.

Per a una factura actual única (incloent diverses fraccions i
rebuts amb ascendències distintes), el productor de l'aprovació
final busca la F1 real del destí staged i la rectificativa de la
factura actual d'origen. Reutilitza el mateix lector UC005/074
del cas impagat, incloent prova terminal, event operacional
correlacionat, fingerprint original, titularitat de factura i
línies reals. Es rebutja una altra factura positiva viva d'origen
sense rectificar, una relació ambigua o múltiples documents de destí.
Determina FULL_OBLIGATION versus RECEIVED_ONLY a partir del
document real, import traspassat i deute; la cobertura de despeses
separades manté V2 / curs primer. Si falten documents, el context
retorna AWAITING_FISCAL_DOCUMENTS i el productor no signa. El paquet
signat ha de referenciar exactament cada rebut, lot, cèntims
transferits/reservats i els IDs fiscals descoberts; es recaptura
després de signar. Les comprovacions d'execució originals continuen
sent necessàries i no es modifica el motor compartit ni FAC044.

**Límit del propietari #1986 comprovat al codi**:
`TransitionalEnrollmentInvoiceScopePlan::prepare/writerContract` i
`TransitionalEnrollmentFundTransferGuard::transferScopedBatchAndPrepareProjectionInTransaction`
admeten una única parella de factures actuals i una projecció/àncora
per clau. Si hi ha diverses factures actuals (p. ex. dues fraccions
facturades separadament) o barreja de scope/null, el context retorna
REVIEW_MULTIPLE_INVOICE_SCOPE amb el desglossament exacte i no genera
un pla d'una sola factura fictícia ni es fan N debits/projeccions
solapats. No es declara implementada l'execució multi-scope. El
desbloqueig requereix un contracte atòmic multi-scope del propietari
compartit amb tota la traça de les rectificatives, no un bypass
a UC071. No s'ha introduït aquest canvi en el motor.

Proves de regressió PHP no-DB ampliades: dues fraccions en un scope,
originals de factures diferents, diversos scopes actuals i mixtos,
cèntims, IDs i rebuts divergents, cobertura total/parcial, excés,
despeses i coincidència del paquet signat. NV (PHP CLI absent).
Node 306 PASS; sintaxi JS PASS. Emissió fiscal operativa UC004/005/074,
productors independents i QA DEV pendents; no flags/deploy/merge.

### 22/12 · Guia de facturació en espera del canvi pagat

El modal UC071 mostra la tasca fiscal del destí staged també quan hi ha
diners cobrats: matrícula d'origen i destí, curs, despeses acumulades
si n'hi ha, total comercial, diners ja cobrats, **traspàs previst**,
pendent de cobrament i excés a tractar a l'origen (només si existeix).
El servidor materialitza els imports exclusivament de la sol·licitud
confirmada, amb comprovació del hash de preparació i ID del destí,
sense determinar en el modal l'import fiscal de la nova factura
(receipt-only/full obligation). No mostra el traspàs com a efectuat
ni l'excés com a retornat. Manté la represa existent i no exposa
identificadors fiscals, titularitat personal o tokens. Si la
partició anterior no encaixa en el contracte del writer, es conserva
l'avís genèric i no se simula la tasca de facturació.

Node: 306 + 264 comprovacions del nou context de guia pagada = 570 PASS,
sintaxi JS PASS; prova PHP/DOM ampliada, NV. Cap canvi a la interfície
general de Consulta alumne, Template.php o serveis compartits.


### 22/12 · Recuperació pagada amb original signat caducat

S’afegeixen les ordres privades DEV `renew-paid ID CLAU ACTOR` i
`renew-paid-pending LIMIT [AFTER]` a `sif/scripts/course-change-original-evidence.php`.
Només llegeixen operacions pagades amb intent marcat i destí staged
encara no finalitzat al journal WEB. El criteri de selecció és l'import
pagat original de la sol·licitud (no PAGAMENT actual, que pot ser zero
després del traspàs). La marca d'intent no prova el commit: es requereixen
event UC071 i batch originals, PREPARE i, segons la fase, ACK causal,
tancament WEB, ACK Moodle i acceptació d'avisos. Comprovació sota
mutexos i transaccions DEV existents: scope fiscal segellat o claus
determinístiques/CONSUMES sense scope, IDPAG i import original.
No es reinicia un intent incert sense registres compromesos.

El productor pagat independent rep el paquet `UC071_PAID_RENEWAL_V1`
amb `paid_renewal_candidate` exactament igual a l'aprovació original
sense el marcador approved, el digest de l'original i els checkpoints.
Ha de tornar a signar les mateixes dades amb les dues claus originals
i una vigència nova. La CLI fa recaptura i rebutja qualsevol canvi;
el publicador immutable no permet substituir l'aprovació ni reobrir
una retirada. L'original històric **mai** és una autorització d'execució:
el circuit normal continua exigint signatures vigents i les seves
comprovacions monetàries, fiscals, FAC044, PAY, acadèmiques i de canal.
La renovació no fa cap nou traspàs ni crea PREPARE, reserves, factures,
enllaços o correus. Si l'evidència no encaixa, REVIEW, no bypass.

Casos de regressió no-DB: combinacions de fases SIF/WEB, alteracions
de l'actor, clau, IDPAG, imports, parts, arrels, reserva, scope, digest
i distinció entre intent marcat i no marcat. PHP CLI no disponible: NV;
Node 570 PASS (regressió UI sense DB), sintaxi JS PASS.
Validació del productor privat, signatura, journals MySQL, recuperació
terminal i QA DEV pendents. No es modifica el motor compartit ni V5.

### 22/12 — Factura prèvia, matrícula impagada i despesa zero

El selector de preparació UC071 inclou ara el cobrament zero també
sense despeses. Només s'omet el worker si la captura bloquejada
acredita absència de factures, rebuts i referència fiscal antiga.
Per a una factura prèvia real acreditada amb pla independent de
substitució, es reutilitza el propietari de l'obligació impagada:
destí staged, revocació PAY, rectificativa i nova F1 verificades,
event ECONOMIC SKIPPED, tancament WEB, Moodle, PAY i correus.
No s'inventa cap línia de despesa zero ni cap lot, moviment o saldo;
la nova F1 conté únicament el curs i, si escau, els descomptes
negatius originals compatibles amb el contracte normal de PAY.
Es verifica la cadena de despeses per no perdre recàrrecs anteriors.
El cobrament posterior segueix els controls normals de rebuts,
sense aplicar l'excepció específica de línia de despesa.

| Escenari amb factura prèvia i import pagat zero | Resultat revisat |
| --- | --- |
| Destí 50 €, origen 60 € | 50 € pendent, zero traspàs/retorn/despesa |
| Destí 60 €, origen 60 € | 60 € pendent, zero traspàs/retorn/despesa, si correspon substitució |
| Destí 80 €, origen 60 € | 80 € pendent, zero traspàs/retorn/despesa |
| Sense factura prèvia ni despeses | Circuit impagat original, sense rectificativa |
| Factura amb descompte Alumne PrisMa | Una línia positiva vinculada + ajustos negatius explícits; net verificat |
| Document aliè, rectificativa absent, imports discrepants | REVIEW; no efecte ni aprovació fictícia |

Proves Node: 579 PASS (+9 per als tres preus), sintaxi JS PASS.
Regressions PHP preparades de scope, paquet, event, PAY, correu i
línies fiscals amb mutacions, NV (PHP CLI absent). No es modifica el
motor compartit, V5 ni Template.php. Es preserva l'emissió controlada
UC004/005/074 (HTTP 503 original no alterat), les autoritats tècniques
independents i la prova real DEV. Aquesta candidata de codi no
resol la conservació de factura quan correspon ni multi-scope;
no és una autorització per rectificar qualsevol factura. Controls OFF.

### 22/12 — Evidència pagada exacta i release privat de correus

El context de generació pagada `paid_original_candidate` materialitza
els fets de la petició confirmada i la preparació staged: ID/IDPAG,
edicions, hashes d'identitat acadèmica de totes dues matrícules,
fracció original, pla Moodle, motiu, reserva/fence de staging i digest
dels destinataris i dades d'avís originals. Reutilitza el validador
propietari del stage; la signatura i la recaptura han de coincidir.
L'executor torna a verificar la identitat del destí abans del dèbit.
Els originals ja compromesos que no tenien el nou digest es recuperen
sense modificar les seves signatures.

Es materialitzen els hashes dels rebuts i parts exactes quan no hi ha
romanent o quan hi ha un sol lot verificat. Si hi ha romanent i diversos
lots, l'autoritat independent ha de seleccionar exactament els lots;
no es decideix FIFO ni es genera un nou owner. Amb factures reals
acreditades i parts unívoques, el mateix constructor del writer #1986
genera la proposta original amb estat REVIEW, les referències de
rectificació i mode de cobertura. Cap efecte econòmic/fiscal, signatura,
consentiment, concessió FAC044 ni UUID d'operació ficticis.
Aquesta informació permet als productors tècnics consumir dades
canòniques en comptes d'introduir-les a mà; no provisiona les claus
privades, autoritats independents o el transport del hosting.

Defecte verificat: el SHA-256 de `CanviCursMail.php` al manifest privat
havia quedat obsolet en l'anterior correcció d'impagades amb despesa zero.
Actualitzat només el hash corresponent; Template.php i la resta de
fonts originals intactes. Builder: PASS dels 17 fitxers i nova regressió
Node de còpia i no-sobreescriptura; 579 comprovacions UI Node PASS.
Proves PHP de context, fraccions, stage, receipts, signatura, manifest
i mutacions preparades, NV (PHP CLI absent). Pendent qualificació del
productor/signants reals, emissió fiscal propietària, multi-scope i la
conservació de factura quan correspongui. QA funcional DEV pendent;
sense desplegament, migracions, merge o activació de flags.

### 22/12 — Recuperació de documentació fiscal parcial i cua privada

La comparació oficial de GitHub confirma base/merge-base main
`5db10a512eba430ceeaaecd2ebfaa75c943cd223`, zero commits pendents
d'incorporar des de main. No s'ha fusionat cap PR a main.

La captura privada de facturació UC071 (pagada i impagada) comprova ara
les dues peces, fins i tot si la factura de destí encara no existeix.
No identifica cap rectificativa per import o data: reutilitza
factura_rectificacio i els events UC005/074 originals amb els
identificadors exactes. Rebutja l'origen corregit sense relació,
documents múltiples o inconsistents; els documents parcials es comproven
amb el lector fiscal original i la verificació completa continua
essent obligatòria abans de signar, publicar i executar.

| Evidència observada en canvi amb substitució | Estat privat |
| --- | --- |
| Cap document nou | AWAITING_RECTIFICATION_AND_DESTINATION |
| Rectificativa vinculada, falta F1 | AWAITING_DESTINATION_INVOICE |
| F1 de destí, falta rectificativa | AWAITING_RECTIFICATION |
| Totes dues presents | Verificació completa, encara no és aprovació |
| Sense F1 prèvia (alta nova amb despesa) | Només s'espera la F1; mai s'inventa rectificativa |
| Relació fiscal inconsistent, factura històrica o duplicada | REVIEW |

`generate` i `generate-unpaid-fiscal` retornen l'estat d'espera
observat sense carregar l'autoritat signant, publicar o generar efectes.
En èxit mantenen `PUBLISHED <digest>`. Les variants `*-pending`
comptabilitzen separadament `waiting_fiscal` per cada estat (no són
errors ni publicacions); conserven la clau original i reintenten
amb connexions noves en una execució posterior. REVIEW continua
com a error. No exposa identificadors ni dades fiscals noves al log.
No canvia l'ordre d'emissió autoritzat, ni crea un endpoint fiscal,
ni modifica el motor compartit/V5; no és una instrucció d'emissió.
Continua pendent habilitació/connexió dels emissors originals i
autoritats independents, conservació pertinent de factura, execució
atòmica multi-scope i proves integrals DEV.

Proves: 579 comprovacions UI Node PASS, sintaxi JS PASS i manifest
privat d'avisos 17 PASS. Afegides 17 comprovacions PHP no-DB de la
matriu d'espera i rebuig d'estats fraudulents (NV, PHP CLI absent).
Cap desplegament, migració o activació de flags.

### 22/12 — Reconciliació de main amb factura manual i descomptes de curs + despeses

Main `f631534a9c568c5900a3d8caa7b0568d03d14f1f` incorpora
166 commits de factura manual respecte de l'anterior base.
Merge de main **dins la branca correctiva** `284da73fa176`, amb
els dos pares de Git. Els 127 paths no solapats UC071 es mantenen
byte a byte; els tres solapats (registre decisions, inventari i
SifInternalApiClient) es resolen amb merge de tres vies sense
conflictes. Conservats els 7 nous mètodes de factura manual i els
2 UC071, sense declaracions duplicades. Autorització expressa
condicionada DEC-INTRA-CANVI-INTEGRACIO-2221-2026-12-22-01.

El nou propietari manual UC004 construeix una línia CURS bruta i
línies negatives explícites via InvoiceDiscountLineSplitter.
UC071 abans rebutjava qualsevol factura amb més de dues línies
quan hi havia despeses de gestió, fins i tot si el total net i
les despeses coincidien exactament. Ara el verificador propi
separa la línia de despesa pel seu ID i exigeix la forma original
de les línies CURS: una línia positiva vinculada, descomptes
negatius sense altra font amb IMPORT_BASE=0 i DESC_IMPORT
exacte, net de curs verificat. La despesa és positiva, íntegra
i no es descompta; cap import de devolució o traspàs es calcula
sobre el brut. Màxim 21 línies totals com a la resta del circuit;
els lectors de descoberta obtenen fins a 22 per no truncar
ajustos i detectar excessos. El cobrament V2 conserva el límit
de l'obligació completa i el V1 l'import net del curs; la línia
bruta només és l'àncora econòmica. PAY conserva els controls
originals de rebut i IDPAG, suma/assignació i escriptor, i només
rep la projecció addicional IMPORT_BASE i les línies ja llegides
pel lector privat UC071. Sense saldo, canvi de titularitat,
mutació fiscal, nova assignació o modificació de V5.

Exemple: preu brut 120 €, descomptes verificats 15 € + 5 €,
curs net 100 €, despesa 15 €, obligació 115 €. Amb 80 € ja
traspassats resten 35 €: 20 de curs + 15 de despesa. Identitat
de la mateixa línia CURS gross 120 €, no es confon amb el
deute ni es crea un lot per descompte. Regressions preparades
d'IDs, descompte al fee, source foreign, signe/import, base,
concepte, línia aliena i capacitat neta V1/V2.
579 comprovacions UI Node, sintaxi JS i manifest privat 17 PASS;
PHP CLI/MySQL no disponibles, regressions PHP NV.

**Límit verificat de main:** el nou ManualWorkspaceUc004Command
té TERMINAL_RELEASED=false; l'entrada HTTP before-payment.php
manté 503 incondicional, i ManualWorkspaceRectificationGate
té TERMINAL_RELEASED=false. El constructor manual CURS encara
no genera despeses de gestió separades; l'emissió no es pot
donar per connectada ni s'ha saltat cap restricció del propietari.
Cal completar aquesta connexió controlada, el cas de conservació
pertinent i multi-scope atòmic abans de fusió a main; QA DEV
global correspon a la responsable. Cap desplegament/flags.

**Segona conciliació de main durant la mateixa revisió:** HEAD de
main `7880f5d975f1d325f532c8d2301488eaeb721fa7` (sis commits
addicionals de FAC028 morositat). Reconciliats només inventari i
client SIF; els cinc nous mètodes de morositat preservats amb
tots els mètodes UC071 i factura manual. La nova opció
`CoursePayerInvitation::issue(..., bool $defaulter = false)`
és additiva i no canvia el default dels callers originals.
No s'incorpora la gestió de morositat a l'owner de canvi de curs.

### Conciliació CUR010 de main (22/12)

Base integrada: `88f586b04f262d1b089a5c28937a864c8fb9f01a`.
Es preserven les noves funcionalitats CUR010 d'Estat de cursos,
la revocació/protecció PAY i les decisions/inventari de main.
En UC071 amb pagament, NEW rep i comprova l'aprovació original,
la lease compartida i el marcador durable sota els locks d'ambdues
edicions; els checkpoints comproven conjuntament els dos àmbits.
La recuperació usa el writer PAGAMENT independent amb la mateixa
lease i el fence de les dues edicions. L'owner fiscal impagat
aplica el mateix ordre d'edició abans de les locks de matrícula;
l'aprovació vinculada i els checkpoints comproven IDPAG i edició.
Sense reobrir una edició anul·lada ni crear un circuit alternatiu
CUR010 dins Consulta alumne. El canvi procedent d'una anul·lació
real segueix requerint el propietari de la seva reserva.

Es manté Template.php i MailSMTPComvive.php exactament com a main;
s'actualitzen únicament les seves empremtes en el manifest UC071.
Les signatures i els mètodes UC071 de plantilla/transport preexistents
es preserven. No s'incorporen ni activen els nous enviaments CUR010.
Proves executades: 579 comprovacions UI Node, sintaxi JS, 17 fitxers
del manifest i protecció de reescriptura, comprovació estàtica de
connexió dels fences en NEW, recuperació i fiscal impagat: PASS.
PHP CLI/MySQL no disponibles: no acrediten concurrència ni execució
real. El circuit d'emissió fiscal manual i les seves portes de
release continuen pendents; no es declara completitud ni es fusiona
la PR a main abans de complir la condició de Meriem.

### 22/12 · Proposta UC004 per al destí fiscal staged

- El productor identifica la reserva UC071 real, titularitat/IDPAG,
  edicions, origen, preu revisat i despeses prèvies/incrementals. No tracta
  la matrícula staged com una compra nova ordinària.
- Reutilitza el productor comercial UC023 i el constructor UC004:
  curs net + descompte verificat, despeses acumulades en línia separada,
  total de l'obligació; cap cobrament simulat ni moviment monetari.
- Previsualitza MANUAL_UNPAID_NEW sense inventar factura anterior;
  MANUAL_UNPAID_REPLACEMENT i MANUAL_REPLACEMENT només admeten la
  rectificació d'origen UC074/UC005 exacta, un únic document F1 i mateix
  receptor fiscal. Si no existeix rectificativa, la proposta no és
  executable. Enllaç PAY origen revocat, ordres bancàries i reserves
  sense incidències; fingerprint de l'estat i de l'evidència.
- L'adaptador envolta la futura confirmació del propietari UC004 amb els
  locks d'ordre UC071/CUR010 i revalida el contracte abans del commit.
  Es preserven el journal, l'ORIGIN únic, idempotència i gates existents.
- Despeses positives: la família fiscal que accepta avui el constructor
  UC004 és E1 explícit. No es decideix aquí que les despeses siguin E1.
  La política privada de classificació ha de portar esquema
  UC071_FEE_FISCAL_CLASSIFICATION_V1, règim, tipus, causa i referència
  real d'aprovació; absència o règim incompatible implica REVIEW.
  No s'ha definit cap valor ni activat cap porta.
- Regressions: `course-change-invoice-draft-wiring-no-db.cjs` PASS
  estàtic; `course-change-invoice-draft-no-db.php` afegida per
  composició, imports, identitat i classificació, PHP CLI NV.
  No acredita escriptures ni recuperació amb BD.
- Pendents: emissió/rectificació efectiva del propietari fiscal (gates
  existents), classificació aprovada de despeses, diversos àmbits
  documentals, supòsits històrics sense prova canònica i conservació
  de factura. No s'ha provat amb MySQL/HTTP DEV. No GO ni merge.

### 22/12 · Tarifa revisada i ajust manual del destí fiscal

- Conciliació de main `a66b53bdfeb0` (4 commits, comunicats/estat
  de cursos): merge a la candidata `9803c4723877`; l'únic
  solapament és l'inventari, conciliat a tres vies. No s'ha alterat
  el circuit CUR010 ni la pública Consulta alumne.
- Vinculació del preu automàtic de curs i de l'ajust manual:
  `expected[0]`, `reviewed_amounts.adjustment`, preu final i hash
  de la justificació de la petició persistent UC071. La suma amb
  les despeses segueix separada. No es copia una dada del navegador
  com si fos una aprovació fiscal.
- Reutilització del lector AP de tarifa històrica a la data d'alta
  per verificar el preu automàtic, no el preu final ajustat; el
  productor propietari desglossa el net final sense perdre el
  descompte acreditat. Baixada: conserva descompte AP i explicita
  ajust addicional. Pujada: ajusta el descompte aplicat, fins al
  brut verificat. Curs ordinari: ajust a la baixa separat. No
  modifica el productor ordinari ni cap motor de diners.
- F1 original ja emesa amb descompte a la mateixa línia: admesa
  només si concepte, ID, vinculació exclusiva i equació
  brut - descompte = net coincideixen amb l'import original
  verificat pel propietari. La F1 nova continua requerint línies
  canòniques separades. No es modifica el document històric ni
  s'admet una factura sense evidència fiscal original.
- Correcció de neteja de locks: si GET_LOCK perd l'ACK després
  d'adquirir-se, es desenrotllen totes les entrades natives en ordre
  invers sota el fence d'edició, abans de la lock de comanda.
- Proves: 579 comprovacions UI Node, 17 manifest privat i prova
  estàtica del cablejat/ampliació PASS. Test PHP sense BD ampliat:
  ajust AP a la baixa/a l'alça, tarifa ordinària, límits,
  justificació, descompte original antic i rebuig de document aliè.
  PHP CLI/MySQL no disponibles: NV.
- Resten explícitament pendents el writer multi-scope (la signatura i
  API canònica de transferScopedChildInTransaction exigeixen un únic
  invoice_scope_proposal i writerContract exigeix UUID origen/destí
  diferents), conservació de la mateixa factura, emissors fiscals
  hard-503/TERMINAL_RELEASED=false, documents històrics sense prova
  UC074/005 i política fiscal aprovada de despeses. No es fan N
  transaccions o una aprovació inventada per esquivar el propietari.
  Sense GO, flags, migracions reals ni merge de #2221 a main.
