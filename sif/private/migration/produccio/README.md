# Migrador transitori de producció

Preparació privada i manual. Cap cron, URL, desplegament, configuració productiva o autorització inclosa. Vegeu el [pla de retorn](../../../../documentacio/07-operacio-i-desplegaments/PRODUCCIO-RETORN-2026-12-30.md). El codi requereix PHP CLI 8.3, PDO MySQL i MySQL amb server_uuid. Amb FTP sol cal acordar amb l'allotjament una execució privada controlada. Mantenir el motor a htdocs/private/migration/produccio, fora del DocumentRoot htdocs/public.

## Instal·lació futura sota autorització

1. Instal·lar fora del web la versió fixada de produccio i la biblioteca germana incremental-dev/panell. El mapa de metadades està fixat per SHA-256. No dur-hi local.php, bolcats, plans, informes ni justificants DEV. Només s'utilitzen funcions comunes. El planificador i les connexions DEV queden exclosos.
2. Preparar web buida sobre l'estructura validada, inclosos idpag_sequence amb una fila i els diaris. Revisar els camps nous, valors per defecte i restriccions. No inferir tipus de document, país ni model USOC. Si falta informació necessària, aturar i resoldre-la abans d'obrir. Revisar l'esquema SIF existent. El DDL registre.sql és manual, separat de les dades i fora de les transaccions. No repetir-lo sobre registres existents. No es provisiona cap compte.
3. Partir de config.example.php per a local.php privat. Indicar sif_root amb el PAY productiu, vault d'arxius originals, private amb ruta absoluta 0700, release de 40 hex i snapshot de 64 hex que identifiqui el tall verificat. A connections indicar dsn MySQL utf8mb4, user, password i options TLS per gestio i intranet_prisma (només SELECT) i web (DML restringit). factures usa la connexió SIF. Fixar pins dels quatre esquemes amb server i account exactes validats independentment. Cal visibilitat de metadades, inclosos triggers. Comprovar els permisos efectius i que ningú més escriu. No ajustar flags per passar els controls.
4. Cada fitxer privat s'anomena pel SHA-256 exacte dels seus bytes. backup apunta a un rebut JSON expedit per l'operador amb environment production, phase OFFLINE_BEFORE_OPEN, pins, release, snapshot idèntics, restore_tested, frozen i writers_stopped certs, expires Unix dins les pròximes 24 hores i copies amb els SHA-256 de gestio, web, factures, intranet_prisma, files i config. És una declaració de l'operador. Cal contrastar-la amb les còpies, provar la restauració i verificar el bloqueig real d'escriptors. Un hash sol no acredita autoria. Custodiar rebuts, manifestos i evidències amb control d'accés independent.

## Unitats i controls

Amb authorization nul, el mode CLI preview comprova el lot, desfà la transacció de validació i retorna l'empremta de l'informe privat. Només en un tall aprovat es podria indicar aquesta empremta a authorization i seleccionar explícitament apply dins de 30 minuts. S'atura si varia el pla, l'origen llegit, l'estat verificat o el perímetre fiscal comprovat. Retirar l'autorització després de cada lot. El mode check compara una taula WEB completa en pàgines amb recompte, propietat, contingut i seqüència. No obre el trànsit. Els informes contenen claus de paginació potencialment personals.

- Per WEB, request és {"kind":"WEB","table":"cursos","after":[],"limit":500}. Fer primer catàlegs i pares, cursos i packs, components i responsables, després inscripcions. Recórrer les 62 taules autoritzades de prodMap. Reprendre amb after de l'informe fins a end cert. Tornar a començar per la primera clau en cada tall incremental per detectar canvis antics. Fer check per cada taula amb el seu nom a request.table. Sense baixes automàtiques. Un destí sense traça, un canvi local, un grup inconsistent o una supressió exigeixen conciliació. Els camps exclusius del destí requereixen comprovació independent.
- Per documents, request és {"kind":"DOCUMENTS","manifest":"<sha256>"}. El JSON privat té environment production, snapshot, approved cert i entries amb 1 a 500 objectes. Cada entrada inclou kind i decision amb approved cert i proof (SHA-256 del justificant privat original). Seguir els camps de [decisions](../incremental-dev/DECISIONS.md) exclusivament amb evidència productiva nova. No utilitzar rows ni cap pla DEV. Per INVOICE indicar invoice enter a l'entrada, decision amb entity, students, before, type, issuer, country, lines, totals i rectifies o document quan pertoqui. Es rellegeix gestio.factures. Per BRIDGE indicar invoice i decision amb family enter, document i method. L'UUID s'obté de la cobertura productiva. Per PRICE o EVENT la decisió és el grup de preus o el moviment acreditat. Identificadors enters, imports decimals com a text. Conciliar especialment la procedència dels fons amb factures. Cap operació emet una factura nova ni ordena una devolució bancària.
- Separar en lots independents preus, originals, rectificatives, ponts i moviments segons dependències ja confirmades. Una transacció per pàgina WEB o entrada documental. Una fallada pot deixar unitats anteriors confirmades. No repetir a cegues. Contrastar prisma_migration_v3, prisma_web_origin, cobertura, documents i moviments, regenerar preview i reprendre les unitats pendents. No hi ha transacció global entre esquemes. Les excepcions, registres sense prova, taules administratives, params i relacions ambigües queden fora de l'automatisme. Cap informe de lot certifica cobertura global.

Les proves a tests/test.php només fan servir dades fictícies i funcions sense connexió. L'assaig integral amb còpies aïllades, permisos reals equivalents, comprovació d'esquema, rendiment i retorn resta pendent.

## Alternativa FTP

El requisit CLI anterior correspon a cli.php. El [controlador per lots](../lots/README.md) utilitza el mateix motor privat des del navegador o cron sense arguments. No exposar cli.php ni engine.php per HTTP.


## 31/12 · Destí candidat web_prisma (cap aplicació)

El rol lògic continua sent `web`. Meriem comunica que ha creat `web_prisma`. Si es confirma com a destí físic del tall, indicar DSN exactament a web_prisma i `pins['web']['schema']='web_prisma'` en el fitxer privat i en els pins del rebut de còpia del mateix destí. El hash del pla inclou els pins. Sense aquest camp explícit es conserva `web`; ni DEV ni PRE són vàlids. El cens lector de PAY-DEV té configuració independent, no equival a preview ni autoritza aquest motor. No s'ha alterat la connexió runtime de WEB/PAY; cal confirmar nom, adaptar la frontera runtime i comprovar totes les dependències abans d'un tall autoritzat. [Decisió](../../../../00-control/01-governanca/DEC-MIG-CENS-PROD-CUA-MINIMA-2026-12-31-01.md).


**Seguiment 31/12:** confirmat `web` com a destí físic. El pin de catàleg és del JSON interpretat complet, amb ordre i tots els camps, per admetre transferència FTP de salts de línia equivalents; qualsevol diferència real es rebutja. La resta de controls de còpia, pin, autorització, preview i aplicació es conserva. No desplegat ni migrat.

## 31/12 · Càrrega inicial agrupada (codi inactiu)

Vegeu [DEC-MIG-PROD-LOTS-2026-12-31-02](../../../../00-control/01-governanca/DEC-MIG-PROD-LOTS-2026-12-31-02.md). El lector informa motor físic i cobertura observacional, sense convertir una taula no InnoDB en escriptible. `preflight-structures.sql` només SELECT; `repair-structures.example.sql` és una llista de DDL **comentada**, no un fitxer d'aplicació. No executar `registre.sql` sencer si una taula ja existeix. Compareu els índexs, FK, motor i triggers amb DDL canònic; SQL i restauració física pendents.

- `bulk.php`: insercions i journal en bloc fins a 100 files/6.000 paràmetres, límit de bytes i packet, verificació de recompte i hash en la mateixa transacció. Les pàgines amb UPDATE real tornen al CAS original; matrícules conserven controls d'identitat i col·lisió, inclosa comprovació d'intra-pàgina i actualització de seqüència. Cap IGNORE ni upsert.
- Documents: F1 històriques originals, fins a 20 per finestra de transacció. Validació documental i propietat Canònica per entrada; altres documents i moviments continuen transacció independent. Una fallada desfà la finestra, no les anteriors ja confirmades. Nova empremta de preview; no reutilitzeu antics rebuts. Còpia, freezes, pins, proofs, preflight, ledger i barrera fiscal intactes.
- Per WEB, la mida externa pot arribar a 500 (només després de mesurar en clon equivalent); les insercions internes són encara acotades. El cron autoritzat futur pot fer fins a 8 passos per tick amb límit flexible de 12 segons entre passos i guardat durable. El SIF fiscal no es processa per simple INSERT múltiple, sinó amb el servei històric original i finestres transaccionals.

**NO GO**. No hi ha desplegament, credencials, DDL executat, manifest aprovat, temps d'escriptura mesurat ni flag canviat.

Per a DOCUMENTS, començar amb mida externa 20 o inferior en un assaig equivalent; no assumir que 500 factures caben en la finestra del hosting o de l'autorització. Una vegada mesurat, ajustar el lot sense canviar les proves documentals.

## 31/12 · Càrrega inicial directa GESTIO (INITIAL_WEB / INITIAL_DOCUMENTS)

Decisió [DEC-MIG-PROD-INITIAL-2026-12-31-03](../../../../00-control/01-governanca/DEC-MIG-PROD-INITIAL-2026-12-31-03.md). Les dues fases són independents. No es copia mai una BD DEV de negoci, ni s'activen flags, ni es transfereix INTRANET. La còpia de seguretat i la prova de retorn segueixen incloent l'entorn antic.

### Ara — només PAY-DEV, lectura

Pujar, respectant les rutes dins del directori SIF (arrel FTP de PAY-DEV), aquests fitxers:

- `private/migration/lots/initial-source.php`
- `private/migration/lots/initial-source-cron.php`
- `private/migration/lots/analysis-view.php`
- Opcional quan hi hagi decisions documentals revisades: `private/migration/lots/initial-documents-compile.php`.

El cron nou, sense arguments: `private/migration/lots/initial-source-cron.php`. Reutilitza `analysis.local.php` (0600), el DSN privat de **gestio**, i els fitxers previs del cens ja desplegats. No connecta a web_dev, sif_dev, gestio_dev ni a cap destí productiu. No executa SQL de negoci que no sigui SELECT. Els fitxers generats són privats, 0600, sota `private/migration-data/initial-source/<run>/`; el panell de migració mostra l'informe agregat. Si cal una fotografia nova, afegir un `initial_run` únic de mínim 12 caràcters a `analysis.local.php` (no canvia la resta de censos).

- El manifest `web-<SHA>.json` conté únicament rutes, claus de cursor i empremtes de pàgina de GESTIO, 500 files per pàgina. No és una còpia de valors de negoci i no autoritza l'aplicació. Els valors es llegiran directament del GESTIO congelat.
- `invoice-index.json` i `invoice-<hash>.json` són **cues de revisió**, no manifests fiscals. Identifiquen documents originals per ID, tipus llegat, família i digest de tota la fila. No acrediten línies, emissor, país, tractament tributari, rectificació, cobrament o l'existència de ponts.
- L'hora de lectura és una mètrica real del planificador, **no** el temps d'escriptura. Sense una prova en clon equivalent no es pot garantir la finestra del 31/12.

### Més endavant, únicament amb autorització separada

1. **WEB:** transferir en binari el manifest WEB privat al directori privat del motor de PAY PROD, reanomenat exactament amb el SHA (sense prefix ni extensió). A la configuració privada de fase, `environment=production`, `scope=INITIAL_WEB`, `size=500`, `initial_manifest=<SHA>` i un `run` nou; mantenir `permit=null`. Els pins físics són gestio, web, factures i intranet_prisma; la foto, el release i el rebut de còpia/retorn han de coincidir. Inventari de totes les 62 taules; les buides també es comproven. No accepta UPDATE, upsert, fila ja present sense owner o digest diferent. El cursor és el de la pàgina segellada, no un OFFSET ni un cursor calculat per DEV. Primer taules de referència, últim inscripcions. Cada passada comprova la petjada de font i, a final de taula, recompte font/destí/journal. Amb escriptors aturats, el motor optimitza lectures de membres i claims i conserva comprovació exacta de curs, col·lisió i intents/cobraments. Cal CHECK complet i conciliació de totes les taules abans d'obrir WEB.
2. **SIF:** conservar el servei històric canònic; no fer INSERT directe a factura ni generar numeració fiscal, hash, AEAT, QR, notificació, ni cobrar. L'índex de revisió es pot empaquetar en lots mitjançant el cron privat `initial-documents-compile.php` només després de tenir les decisions revisades de la documentació original. Al directori del run crear `review-info.json` (0600) amb `source=gestio`, `environment=production`, `reviewed=true` (declaració explícita del revisor), `snapshot` del tall i `review_sha256` dels bytes de `reviewed.jsonl`. Aquest segon fitxer privat, també 0600, conté una entrada JSON per línia amb el format de decisió existent del motor PROD, `decision.approved=true` i `decision.proof` SHA-256 del document acreditatiu original. Cada entrada INVOICE/BRIDGE ha de tenir l'ID original; el compilador hi afegeix el digest del cens i rebutja IDs no presents, duplicats i digests discrepants. Ordre global: F1, rectificatives, ponts, preus i moviments; no suposa que una decisió sense evidència es pugui aprovar. Els justificants originals en bytes s'han de transferir prèviament a PAY PROD amb nom exacte SHA; el motor sempre els verifica. `compiled/index.json` indica manifests i cobertura de decisions **aportades**; una decisió no aportada no equival a document absent o pont obligatori. No canviar el fitxer revisat mentre es compila; si hi ha error, no utilitzar índexs d'una execució anterior.
3. Per a documents, nou run separat, `scope=INITIAL_DOCUMENTS`, `size<=20`, llista de manifests compilats en ordre i `permit=null`. El motor rellegeix cada factura i tots els membres de la família original; els IDs i contingut es revaliden contra GESTIO i WEB. Manté el servei canònic, proves, journal, transaccions i límits de finestres previs. Un manifest parcial només processa decisions aportades; no acredita el total ni habilita obrir SIF.
4. En els dos modes, el cron autoritzat futur pot fer fins a **32 passos** per tick amb pressupost flexible de 12 s entre passos. Reutilitza connexions només dins la mateixa petició, confirma els pins i locks i no omet preview, empremta, rebut ni autorització. Mida de pàgina i límit de cron no són mesures reals. Si s'interromp en escriptura, no es reprèn a cegues: conciliar journals i restablir l'estat per procediment de retorn. El cron sense autorització continua inert.

**NO GO**. Falta evidència documental i econòmica de l'històric, pins/còpia/restauració verificats en el tall i una mesura real d'escriptura. No s'ha tocat cap base de dades, permís, flag, cron real ni desplegament.

## Executor final previ al tall (31/12/2026)

[DEC-MIG-EXECUTOR-PROD-2026-12-31-06](../../../../00-control/01-governanca/DEC-MIG-EXECUTOR-PROD-2026-12-31-06.md) supera només els requisits de connexions INTRANET, càlcul de temps agrupat i frontera dels membres de cada document de l'explicació anterior; resta vigent el NO GO.

### Ara mateix: PAY-DEV, no aplicar

Pujar **només** aquests tres fitxers de main dins l'arrel FTP de PAY-DEV (carpeta GitHub `sif/`):

- `private/migration/lots/initial-execution-check.php`
- `private/migration/lots/initial-execution-check-cron.php`
- `private/migration/lots/analysis-view.php`

Executar `private/migration/lots/initial-execution-check-cron.php` per cron **sense arguments** fins que `private/migration-data/initial-source/execution-report.json` indiqui FINISHED. Reutilitza `analysis.local.php` i `production-check.local.php`, els manifests inicials i `evidence-v2` ja generats. No cal tornar a posar secrets, bolcats, recomptar el cens general ni crear un usuari diferent. El lector fa només SELECT, EXPLAIN INSERT SELECT natiu (sense ANALYZE i amb transacció READ ONLY) i fitxers privats; un EXPLAIN no conforme és una revisió, no provar DML. Els altres crons de cens es poden aturar si estan FINISHED. Si hi ha ERROR, conservar l'informe i no usar candidatures anteriors. El control d'estructura i les mostres tenen una data pròpia, no es fan passar per revalidació del tall encara que el cron continuï les projeccions.

El panell autenticat mostra resultats agregats. L'informe conté bloquejos diferenciats, ritme WEB mínim exigit pel termini (no mesurat), mostres, numeració original del període i classificació dels grups actius. La carpeta privada del run `execution-v1/` té `pins-candidate.json` (identitats observades, sense secrets, **approved=false**) i `priority-index.json` amb els fitxers de candidats i petjades. No publicar ni incorporar aquests fitxers a GitHub. L'original GESTIO és la font única. No donar per aprovats els pins, no copiar les dades de DEV, no crear fotografies de promoció per a matrícules ordinàries.

### Després i només amb autorització de tall

Instal·lació futura en PAY PROD: `sif/private/migration/` amb les subcarpetes `lots/`, `produccio/`, `incremental-dev/panell/` i dependències ja documentades, i `sif/public/migracio.php` (rutes FTP relatives a `sif/`). No sobreescriure `local.php`, runtime-secrets, manifests ni fer públic el directori privat. Per les fases INITIAL_WEB, INITIAL_DOCUMENTS i CHECK els pins exactes són gestio, web, factures. Confirmar-los *amb els comptes reals de PAY PROD*; la identitat observada des de PAY-DEV pot no ser el mateix CURRENT_USER(). La connexió INTRANET no es carrega. El rebut de retorn de les fases inicials inclou `old_intranet: {"database":"gestio","files_and_config_included":true}` si l'antiga usa GESTIO realment; si usa una BD separada, `"database":"separate"` i `copies.legacy_intranet` ha de tenir el SHA-256 de la seva còpia restaurada. Els altres hashes (gestio, web, factures, files, config), propietats de tall congelat i prova de retorn segueixen obligatoris. Les claus de còpia del mode antic no canvien.

La seqüència web IDPAG buida no requereix executar SQL anticipadament: la via inicial la prepara de manera monotònica dins el primer lot autoritzat de matrícules; no passa per fiscal_sequence. Un resultat incert d'un cron NO es reintenta automàticament. La nova acció de revisió del panell només rellegeix el lot incert, comprova la traça i el ledger, i deixa desarmat el procés. Es requereix confirmació i permís de nou per executar. Manteniu els escriptors aturats fins conciliació i obertura, i no comproveu mitjançant una escriptura de prova a PROD.

Per al compilador de decisions original: cada INVOICE té `decision.family_members` (tots els ID originals de la família, no són automàticament els alumnes que apareixen al document) i `decision.students` (només els ID documentalment acreditats, subconjunt). El motor exigeix data original de generació vàlida a la via automàtica inicial; altres casos són revisió separada. Cada PRICE/EVENT inicial aporta `member_digests` com objecte ID de matrícula → SHA-256 de fila original segellada, a més de `decision.proof` del justificant i l'aprovació real. PRICE només pot processar una promo identificada (tipus UNIQUE/MEETING) o afiliació USOC documentada, coherent amb el codi original; no és projecció automàtica de tots els preus. Les finestres inicials agrupen fins a 20 F1, 20 ponts o 20 PRICE del mateix tipus, sense barrejar; altres esdeveniments/rectificatives mantenen unitats pròpies. El recompte final de documents i saldos s'ha de conciliar independentment; no equival a les referències sense data de l'històric.

**Estat: codi preparat (sense flags, sense aprovacions, sense cap lot executat).** L'informe lector no és certificació de GO; el tall exigeix pins productius contrastats, còpies/retorn provat, font fresca congelada, escriptors aturats i comprovacions reals de la nova WEB i SIF. L'objectiu de finalitzar avui no acredita temps d'aplicació. Les reconstruccions fiscals de DEV no s'utilitzen com a originals.

### Preflight V2 (31/12) i imports manuals

[Correcció tècnica i límits](../../../../00-control/01-governanca/DEC-MIG-EXECUTOR-PROD-2026-12-31-07.md). La còpia inicial conserva només les parelles originals de duplicats, revalida el catàleg WEB `curs` i comprova les propietats/digests abans del COMMIT. No elimina ni adopta files no acreditades, ni autoritza l'obertura amb anomalies originals. La resta de controls es manté. No importeu dades de DEV directament: si ja hi ha hagut una importació manual, fer inventari i reconciliació explícita abans d'aplicar. El preflight PAY-DEV V2 manté les sessions lectores i verifica EXPLAIN en una connexió separada; no aplica res.

### Conciliació d'imports manuals (31/12)

[DEC-MIG-PROD-CONCILIACIO-2026-12-31-08](../../../../00-control/01-governanca/DEC-MIG-PROD-CONCILIACIO-2026-12-31-08.md). El cron lector existent de PAY-DEV publica `reconciliation-report.json` amb les coincidències de destí vs GESTIO; NO GO. L'executor inicial només, amb els gates actuals, podrà **ADOPT** les files manuals no matrícula completament idèntiques, incloent camps extra només amb default constant/null; futur journal PROD sense reescriure la fila de negoci. Bloqueja divergències, sobrants, claims inconsistents o extra camps no acreditats. Les matrícules importades manualment no s'adopten; es requereix conciliació especialitzada. No copiar journaling, UUID, seqüències o projeccions DEV. El plan v5 fa caducar previews v4. Cap canvi de runtime, ni de SIF fiscal o econòmic.


## Històric DEV contrastat, via additiva (31/12/2026)

Vegeu [SIF-DEV-TRANSFER](../lots/SIF-DEV-TRANSFER.md) i DEC-MIG-SIF-DEV-TRANSFER-2026-12-31-01. SUPERADA parcialment la prohibició de reutilitzar material històric DEV: només candidatura segellada, revisada amb prova original i font GESTIO; NO GO, sense bolcat ni noves autoritzacions. INITIAL_DOCUMENTS manté el servei fiscal i la comprovació de GESTIO; els digests de família/document i la resolució de fons per clau/journal PROD són controls addicionals. El UUID DEV no es fa servir com a identificador PROD.

## 31/12 · Pla documental coordinat DEV → PROD (sense PRE)

[DEC-MIG-DEV-PROD-COORDINACIO-2026-12-31-15](../../../../00-control/01-governanca/DEC-MIG-DEV-PROD-COORDINACIO-2026-12-31-15.md) · [runbook i FTP](../lots/DEV-PROD-COORDINATION.md). **SUPERADA** la instrucció d'utilitzar per separat la llista directa de GESTIO o la llista SIF DEV: l'executor INITIAL_DOCUMENTS requereix ara el `document_plan` privat segellat, la seva llista exacta ordenada i cap clau documental repetida. El motor existent manté journaling, preflight, còpia/restauració, tall, preview, permís i mode transitori; les decisions de #3049 es fan servir com a handoff, no com a aprovacions fiscals. No es pot utilitzar DOCUMENTS legacy per esquivar el contracte del manifest inicial. Cap flag, neteja, desplegament ni migració, NO GO.
