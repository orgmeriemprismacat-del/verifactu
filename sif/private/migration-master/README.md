# Full mestre de migracions WEB / SIF

Decisió: DEC-MIG-MASTER-PANEL-2027-01-01-01.

El punt únic de seguiment és el mateix `migracio.php`. El controlador de lots,
els manifests segellats, els checkpoints, els permits i els crons existents
segueixen sent l'autoritat. La secció nova es mostra després dels controls
existents. En GET només llegeix metadades privades; les accions explícites
POST encarreguen els propietaris al cron CLI segons l'addenda de cua única.
Cap estat visible és autorització de producció.

## Dos itineraris, una sola cua d'operació

**A. Operativa prioritària:** estructura i identitat d'entorns; dades mestres
necessàries; matrícules/IDPAG i conciliació de les altes posteriors; fase 2 WEB;
cobertura fiscal/econòmica dels fluxos vigents (factura existent, titularitat,
fraccions, assignacions, intents i deutes); imports i packs actius; acceptació
de WEB/PAY/SIF. No s'ha de reemetre factura ni repetir una migració passada.
L'arxiu tancat sense dependències actives pot esperar; els casos amb
dependències històriques no acreditades no es poden habilitar. Si la cobertura
activa depèn dels set plans, s'han de completar i conciliar els plans necessaris;
no es modifica ni es divideix un pla segellat per accelerar A.

**B. Completesa i reconstrucció:** cens general; cadena documental 1→7;
auditoria fiscal; cobraments històrics/assignacions amb prova d'origen; cua
privada i propietaris econòmics; reconstrucció de projeccions WEB/SIF;
custòdia de documents; normalització final PACK; conciliació global.
Les projeccions no són originals ni substitueixen els registres del banc.
credit_balance i els casos sense evidència no es presenten com a resolts.
L'ordre PACK final i l'autorització fiscal/AEAT continuen sent els de les
decisions específiques. B no és permís per deixar incompleta A.

## Posada en servei segura del full

* **No desplegar encara `public/migracio.php` si hi ha un run actiu o un
  resultat incert.** El motor inclou aquest fitxer en el fingerprint VERSION.
  Acabar i conciliar el run amb la versió exacta, aturar-ne el cron, confirmar
  que no hi ha cap altre run pendent de recuperar i revocar el permís segons
  el procediment existent abans de substituir l'entrada pública. No editar
  el checkpoint ni el fingerprint. Un pla que no es pugui recuperar requereix
  el procediment de recuperació VERSION, no aquest desplegament.
* Per FTP, copiar `catalog.php` i `panel.php` a
  `htdocs/private/migration-master/`. Després del punt anterior copiar
  `sif/public/migracio.php` a `htdocs/public/migracio.php`. No substituir
  local.php, manifests, vault, estats, motor ni secrets. Els fitxers nous són
  fora del fingerprint del motor.
* Accedir amb l'autenticació habitual. Es pot veure A i B sense cap
  configuració addicional. Si el mòdul no està instal·lat, l'entrada pública
  conserva la vista antiga.

## Registre local opcional d'evidències

Crear `private/migration-master/runs.local.json` a partir de
`runs.local.example.json`, amb permisos 0600. No pujar-lo a GitHub.
Registrar cadascun dels runs ja fets segons l'entorn i l'etapa exacta:
`enrollment`, `plan1`…`plan7`. Cada valor és un objecte amb `run` (exacte)
i `controller_plan` (SHA-256 complet del pla del controlador, **no** el hash
del document_plan). Un mateix run no es pot assignar a dues etapes.
No deduir correspondències pel nom ni per l'ordre temporal.
Sense prova exacta es mostra PENDENT DE CONTRAST; no es torna a executar res.
Els informes locals dels propietaris es llegeixen només si són privats,
dins el directori permès i compatibles amb l'entorn. FINISHED d'un informe
no acredita aplicació; LOTS FINALITZATS exigeix conciliació.

Per proposar un nou pla documental, `next_documents` pot contenir
`run` (nou, no reutilitzat) i `document_plan` (SHA del pla coordinat al
vault existent). Quan el panell permet veure la proposta, copia només els
camps mostrats dins del return de local.php, descartant qualsevol permit vell.
És una proposta amb permís nul i inventari/previsualització del motor: no
valida els manifests individualment ni aprova el nou run. No iniciar-lo si
l'anterior no està conciliat, hi ha un altre run actiu o no hi ha aprovació.
Es conserva l'ordre de manifests del pla segellat.

Els propietaris especialitzats (WEB fase 2, cobraments, projeccions, PACK i
auditories) tenen la seva ruta CLI/runbook dins cada fila. No es fusiona
la seva execució amb el controlador de lots en aquesta fase: es preserven
les validacions i autoritzacions de cadascun. Prioritzar un únic següent pas,
llegir el seu informe i registrar-ne la conciliació abans de passar al següent.

## Validació

`php sif/private/migration-master/tests/contract.php`: fixtures privades
temporals, sense MySQL, PHP-FPM, xarxa ni dades de producció. La prova verifica
la separació A/B, coincidència exacta de run/pla, absència de GO implícit,
aïllament d'entorns, privacitat i proposta sense permit. L'acceptació real
del panell autenticat PAY queda pendent del desplegament segur.

## Cua única d'operació (DEC-MIG-MASTER-WORKFLOW-2027-01-01-01)

SUPERADA PARCIALMENT la limitació de l'anterior full només lector: ara el
mateix panell autoritzat pot encarregar **un únic procés propietari**, i un
únic cron privat el continua. No es substitueixen els motors, els manifests,
els checkpoints, les connexions o les autoritzacions dels propietaris.
Cap tasca s'encarrega pel simple desplegament o accés GET.

### Instal·lació FTP i cron

1. Confirmar que no hi ha cap lot actiu ni resultat incert a DEV/PROD.
   Preservar les configuracions, manifests, evidències i state anteriors.
   Aturar els crons independents que es coordinin (inclòs el cron antic
   lots/cron.php). No aturar WEB/SIF ni editar flags de negoci.
2. Des del mateix commit de main, a cada PAY aplicable, penjar
   `sif/private/migration-master/{tasks.php,workflow.php,cron.php,panel.php,catalog.php}`
   a `htdocs/private/migration-master/`. Si ja hi ha catalog.php idèntic
   no cal substituir-lo. Després, quan no hi hagi cap run de lots actiu o
   sense conciliar, penjar `sif/public/migracio.php` a `htdocs/public/`.
   L'entrada pública continua dins de VERSION; no tocar cap checkpoint.
3. Conservar runs.local.json (si existeix), els local.php dels propietaris,
   i les credencials/vault. Pujar els executors natius i dependències només
   si falten; consultar el seu runbook de la fila. No copiar configuració
   d'un altre entorn. El nou coordinador guarda només cua i historial
   agregat a `private/migration-master-data/` (0700, estat 0600).
4. Programar **només** `htdocs/private/migration-master/cron.php` per PHP CLI
   sense arguments, cada minut, un cron per entorn. Necessita PHP 8.2+
   CLI amb proc_open/proc_close i PHP_BINARY executable; en hosting sense
   aquests requisits no llançarà processos. No substitueix ni executa cap
   procediment via HTTP. Si no hi ha cua, delega al controlador original
   només amb les seves pròpies autoritzacions. El formulari DEV readonly
   continua readonly; la cua requereix el panell de lots autenticat.
5. Les files de la cua mostren l'ID del procés, el propietari de
   configuració i l'informe. Seleccionar tasca i indicar el run exacte
   del seu local.php. Quan el lector té diversos camps de run s'exigeix
   l'explícit; no deduir-lo. Confirmar `PREPARAR <tasca> <run>`.
   Per APPLY, `APLICAR <tasca> <run>` i acreditar explícitament còpia i
   controls del propietari. La cua no crea permits o evidències ni canvia
   modes; mantenir mode i autorització del runbook. Aquesta confirmació
   és només l'encàrrec futur del procés, no un permís fiscal global.
6. La previsualització, aplicació i conciliació de cada pla documental es
   fan amb els botons de lots existents i el mateix cron mestre; el
   canvi de pla segueix requerint un local.php basat en el pla coordinat
   exacte i permit nul fins a la seva autorització. No reobrir cap run
   finalitzat. El registre de runs completats identifica el controller_plan,
   no el document_plan.
7. Si la cua mostra IN_PROGRESS (propietari) / QUEUED (coordinador), el
   cron continua amb el mateix run. FINISHED només significa que el
   propietari ha retornat un resultat terminal; revisar l'assessment,
   GO/NO_GO, holds i conciliació originals. No encadena fases.
   PAUSED o REVIEW: revisar l'informe, els errors i la configuració, i
   encarregar només el mateix run amb `REPRENDRE <tasca> <run>` si el
   propietari admet la represa. No esborra estats; els encàrrecs caduquen
   a les 12 h i mai renoven permisos automàticament. Les comprovacions
   WEB/connexions/serveis poden tornar a observar amb RECOMPROVAR.
   RUNNING residual o UNCERTAIN: no hi ha retry automàtic, ni un nou
   procés ni lots. Cal conciliar el propietari; el botó de contrast
   només allibera amb un rebut terminal nou i del run correcte. Per
   escriptura parcial sense rebut terminal, seguir la verificació
   canònica del propietari i no editar state.json de la cua.
8. No editar cap PHP/configuració per FTP mentre hi hagi una tasca
   encarregada. La cua fixa SHA dels fitxers d'entrada i configuracions
   conegudes abans de llançar el propietari. Els propis motors revaliden
   els seus manifests, permisos i dependències. El lock de la cua
   serialitza sessions i crons coordinats, no pot aturar un cron
   propietari llançat directament des de fora; cal desprogramar-lo.

### Cobertura i límits

Rutes concretes del catàleg: originals i evidència DEV, preparació WEB,
comprovació i aplicació dels camps, lectors 1–7, compilació i coordinació,
censos/compliment d'originals, economia QUEUE/PREVIEW/APPLY/VERIFY,
normalització PACK DEV/PREVIEW/PREPARE/APPLY/RECONCILE, auditoria i
connexions/serveis. Els processos QUEUE/PREVIEW no autoritzen APPLY.
Les rutes econòmiques productives continuen exigint set plans i auditoria
segellada i els propietaris natius. La via WEB simplificada continua
requerint còpia restaurable real feta per l'operadora i no acredita la
còpia des del cron. No hi ha cap porta per executar SQL arbitrari,
rectificar numeració D17, crear consentiments o provar pagaments.

Resten decisions i dades reals que no es poden inventar: proves de
liquidació/assignació, propietaris natius de les projeccions no derivables,
excepcions del cinquè/sisè i D17, imports divergents, catàlegs manuals,
DDL aprovada, custòdia de PDFs i conciliació de tots els plans. Els
estats de DEV no certifiquen PROD. La programació comuna no acredita
que les proves, els manifests o tots els local.php siguin al hosting.

Proves de contracte: `php sif/private/migration-master/tests/workflow-contract.php`.
Fixtures, sense BD, xarxa o executors reals; la funció launch s'injecta
amb un rebut de fixture. Cal verificar proc_open, autenticació i
concurrència al hosting en mode de lectura abans de qualsevol APPLY.


## Prioritat immediata (01/01/2027)
El selector ara separa A i B i ofereix primer `priority-check` en PROD.
[Procediment únic](../migration-priority/README.md). Cens per IDPAG i proves
existents, només lectura, sense dependència dels set plans. Revisar famílies
i originals concrets abans d'escollir el següent pla necessari. Les portes
existents d'APPLY econòmic i PACK final **no canvien**. No hi ha cap
execució automàtica de B. El mateix panell conserva els informes de tots
els plans ja executats: registra només els hashes exactes; no els repeteix.

Quan es reprengui B, la tasca `custody-preview` permet comprovar un
original PDF/XML acreditat (claim, pont, hash i metadades/bytes) sense
custodiar, reemetre ni alterar una factura. Veure
[procediment](../migration-custody-preview/README.md). El propietari natiu
de custòdia manté la negativa a executar en PROD; no es concedeix permís.


## Accés HTTPS de l'operadora PAY PROD (01/01/2027)

[DEC-MIG-PROD-OPERATOR-FORM-2027-01-01-01](../../../00-control/01-governanca/DEC-MIG-PROD-OPERATOR-FORM-2027-01-01-01.md). El formulari HTML substitueix el repte Basic de l'operadora de PROD, conservant l'usuari i el hash existents i el mateix URL. No es canvien els controls de la cua o dels lots ni el cron Basic independent. DEV continua només diagnòstic en el seu mode de formulari.

FTP de **només aquests dos fitxers** per al canvi d'accés: `sif/private/migration-master/form-operator.php` → `htdocs/private/migration-master/form-operator.php`, i, després de la comprovació de seguretat de més amunt, `sif/public/migracio.php` → `htdocs/public/migracio.php`. En el cas d'un run anterior no finalitzat/conciliat o un encàrrec de la cua pendent, preservar la versió anterior exacta. Si l'operadora no té accés al panell antic, consultar per FTP en lectura `private/migration-data/state/` (tots els runs: phase, auto, armed, busy) i `private/migration-master-data/state.json` si existeix (job.status, write, ticks); verificar conciliació i absència de crons actius. No eliminar ni editar estats. No canviar local.php, permisos de migració, flag, .htaccess o crons. El mòdul crea exclusivament estat privat de seguretat d'autenticació, separat dels checkpoints. Pendent de comprovar sessions PHP-FPM i permisos del directori privat en hosting. Login no executa ni prepara cap tasca.


## Actualització automàtica de la visualització (01/01/2027)

[DEC-MIG-MASTER-REFRESH-2027-01-01-01](../../../00-control/01-governanca/DEC-MIG-MASTER-REFRESH-2027-01-01-01.md). En QUEUED/RUNNING, GET de l'estat a la mateixa URL cada 10 segons (una sola petició simultània); actualitza la regió mestre i els controls de la cua, preserva desplegables i posició, no reenvia formularis ni toca el control dels lots. En pestanya oculta o mentre s'interactua amb formularis s'ajorna; en terminal, pausa/revisió/resultat incert o sessió no disponible s'atura. Un bloqueig HTTP temporal es torna a consultar, no s'encarrega una altra tasca. Caducitat de l'operadora intacta; no hi ha càlcul de totals o ETA nou.

FTP de **només** `sif/private/migration-master/panel.php` → `htdocs/private/migration-master/panel.php` i actualitzar una vegada. És presentació fora de lotVersion, configPins i binding de priority-check; excepcionalment es pot substituir aquest fitxer complet amb el cens ja en curs, sense aturar ni reencarregar el cron. No estendre aquesta excepció a public/migracio.php, workflow.php, cron, executors, secrets o estat. Cap canvi de permisos/flags/dades. Pendent acceptació del hosting.

## Progrés dels propietaris (01/01/2027)

[DEC-MIG-MASTER-PROGRESS-2027-01-01-01](../../../00-control/01-governanca/DEC-MIG-MASTER-PROGRESS-2027-01-01-01.md).
La capçalera del mestre i cada fila mostren percentatge, pendents i temps
restant; «Progrés per procés independent» separa els propietaris i els modes
CHECK/APPLY/VERIFY. La mètrica correspon al run/observació indicats i, quan
escau, a una fase concreta. No és un percentatge de preparació fiscal.
Els informes sense comptador denominador no inventen totals. Els propietaris
finalitzats acrediten la fi de la seva execució, no la conciliació global.
L'ETA usa ritme real entre ticks i s'atura si no hi ha avanç; no confondre
unitats pendents amb casos que requereixen revisió. El motor de lots conserva
la seva estimació original a la part superior.

El mateix cron mestre, després del tick natiu, pot iniciar un únic auxiliar
de progrés amb pressupost de 5 s (best effort). Aquest llegeix el rebut exacte
i pins i desa només metadades a `private/migration-master-progress-data/`
(0700/0600, JSON atòmic). Per priority-check PROD en curs, fa una pàgina
acotada de claus IDPAG distinctes de cada una de les quatre fonts amb les
mateixes condicions que el lector; talla per la menor frontera saturada i
deduplica. Usa connexions pinades de lectura i límit de sessió SQL de 500 ms
per consulta. No llegeix expedients ni el banc, no aplica res i no altera
el checkpoint, propietari ni cua. Si no arriba a mesurar el volum, si el
lector l'avança o si l'estimació és antiga, mostra desconegut fins tenir una
nova observació. El volum de PROD viu només és orientatiu. Un timeout de
l'auxiliar no canvia el resultat del procés.

FTP, només (en aquest ordre, fitxer complet i rename atòmic entre ticks):
1. `sif/private/migration-master/progress.php` → `htdocs/private/migration-master/progress.php`.
2. `sif/private/migration-master/progress-cron.php` → `htdocs/private/migration-master/progress-cron.php`.
3. `sif/private/migration-master/panel.php` → `htdocs/private/migration-master/panel.php`.
4. `sif/private/migration-master/cron.php` → `htdocs/private/migration-master/cron.php` (darrer).

Excepció explícita a la regla general de no editar PHP durant un encàrrec:
només aquests quatre, fora dels fingerprints del lector de prioritat, en
run QUEUED entre ticks. No pujar `public/migracio.php`, el lector, workflow,
tasks, configuracions o estat. No aturar, reobrir ni reencarregar el cens i
no programar un cron nou. No activar cap flag. Si no és possible el rename
atòmic del cron mestre, esperar el final natural del tick/cens. A hosting,
comprovar que el mateix run segueix amb ticks i famílies creixents; pot
trigar diversos ticks a mesurar el volum auxiliar. Proves de contracte
`tests/progress-contract.php`: no BD ni executors reals. Validació del
pressupost, permisos i estimació real a hosting pendent.


## WEB fase 2 — diagnòstic CHECK amb prova històrica (01/01/2027)

`web-check` ara usa `migration/tools/web-prod-phase2-online-check-cron.php`, exclusivament lectura, amb els dos motors existents en mode llibreria fixada. En l'informe i full mestre mostra etapa/codi i estat de cada prova, sense dades personals. Si `DIRECT_ONLY`, l'antic APPLY byte-exacte està bloquejat; cap activació ni autorització automàtica. Els propietaris d'APPLY i les configuracions no canvien. Conservar l'ERROR previ i el mateix run; REPRENDRE només després de finalitzar el cens prioritari i comprovar cua inactiva. FTP i controls exactes al [runbook WEB](../migration/tools/WEB-PROD-PHASE2-EXECUTION.md).

## Gestió i resolució d'incidències del cens A (01/01/2027)

[DEC-MIG-MASTER-INCIDENTS-2027-01-01-01](../../../00-control/01-governanca/DEC-MIG-MASTER-INCIDENTS-2027-01-01-01.md).
Nova secció al mateix panell, just sota el procés encarregat. Resum de
`priority-check` PROD del run exacte de la cua; si no hi ha encàrrec A,
darrera observació amb el run explícit. Motiu, nombre de famílies,
prioritat suggerida, proposta i propietari; una família pot aparèixer en
múltiples motius. Les files sense IDPAG se separen per font. Altres
bloquejos de propietari no se sumen a les famílies. L'informe parcial
no acredita cobertura de cobraments ni GO. L'absència d'evidència no
acredita un zero ni autoritza DML, DDL, banc o recreació de registres.

La consulta exacta per IDPAG i el llistat per blocs de 100 usen exclusivament
`migration-priority-data/<run>/families/<IDPAG>.json` privat, amb
`state.json` validat i només fitxers fins al cursor compromès. Identitats
tècniques i recomptes, mai contingut cru, dades personals o imports.
Els motius es filtren dins del bloc; navegar blocs per repassar el cens
complet. La cerca exacta evita enumerar directoris grans. El resum no
obre el directori de famílies, la consulta explícita té límits cooperatius
de volum/temps; si falla, índex no verificat i no resultat fictici.
Si el checkpoint és més nou que el resum, mostrar ambdós volums.
Les mateixes proteccions de permís, entorn i autenticació s'apliquen.
GET cada 10 s conserva motiu/bloc/IDPAG i els desplegables; no envia POST.
La cerca GET usa només l'IDPAG tècnic al mateix endpoint autenticat.

No hi ha botó d'APPLY, marcat de resolució artificial, cua nova ni escriptura
de fitxers d'incidències. La resolució real segueix el propietari de cada
motiu i les portes canòniques, amb prova i verificació individual posterior.
Aquesta pantalla no pot acreditar un ORIGIN, CHARGE o repartiment ni donar
una família per resolta només perquè ha finalitzat un altre cron.

FTP durant el cens ja en curs (excepció només de presentació):
1. `sif/private/migration-master/incidents.php` → `htdocs/private/migration-master/incidents.php`.
2. `sif/private/migration-master/panel.php` → `htdocs/private/migration-master/panel.php`.
Pujar primer el fitxer nou, substituir complet el panell per rename atòmic
i actualitzar una vegada el navegador; requereix `progress.php` de la PR
de progrés anterior. No reiniciar ni reencarregar el cens, no tocar el cron,
el lector, cap local.php, public/migracio.php, tasks, workflow, catalog o
estat. La correcció WEB CHECK de la PR anterior conserva l'ordre de
desplegament després del cens (el panell més nou ja inclou la presentació).
Proves locals PHP 8.3 WASM i Chromium; hosting real pendent.

### Correcció dels enllaços d'incidències PROD (01/01/2027)

El formulari d'operadora accepta ara els tres filtres de GET de consulta i el literal `utm_source=chatgpt.com`; manté POST sense query i la sessió original. Si l'enllaç extern obliga a autenticar de nou, obrir-lo des de dins del panell. Els motius es filtren per blocs (navegar Bloc següent); tornar al resum sense query abans de les accions POST. Per corregir el bloqueig del formulari en el run de prioritat actiu, **només** substituir atòmicament `sif/private/migration-master/form-operator.php` a `htdocs/private/migration-master/form-operator.php`, fora dels pins comprovats. No penjar el controlador públic ni fitxers de cua/propietari ni canviar dades, configuració, cron o flags. Vegeu [addenda de la decisió](../../../00-control/01-governanca/DEC-MIG-MASTER-INCIDENTS-2027-01-01-01.md#correcció-dintegració-del-get-autenticat-01012027). 175 contractes auth i 35 incidències PASS, hosting pendent.


### Preparador econòmic PROD (A)

`economic-prepare` reutilitza el QUEUE existent (`migration-economic-final/prepare.local.php`); una tasca per torn. Original revisat per hash i dependències segellades; sense originals genera peticions de prova, no decisions executables. El panell mostra els lots preparats, prioritat, hash i run de PREVIEW. Ni autoinicia PREVIEW/APPLY ni modifica configuracions. Mantenir el cron mestre únic i les portes existents. Vegeu [runbook](../migration-economic-final/README.md).
