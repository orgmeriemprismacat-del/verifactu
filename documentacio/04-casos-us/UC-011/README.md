> **UC-011 · 02/11/2026 — Dossier 49 C27:** [C27, esquema imbricat, repin de contractes i 146 casos](49-c27-handoff-nested-privacy-pins-2026-11-02.md). La branca owner #870 ja havia endurit el publisher privat; el contracte #1410 i els candidats #1432/#1440 han estat sincronitzats amb els seus blobs verificats: **9/9 pins C27**, **13/13 pins del runner conjunt**. **146 casos definits; 30 proves originals executades i 116 pendents d'execució en el stack actual**. La prova anterior 37/37 correspon a un publisher antic; no substitueix les 44 actuals. **NO-GO MySQL8/AEAT/hosting/fiscal.**

> **UC-011 · 30/10/2026 — Dossier 49, privacitat del read-model:** [Dossier 49](49-privacitat-camps-interns-hash-c26-2026-10-30.md). El hash de projecció no excloïa camps personals afegits als objectes interns; a #870 s'ha implementat validació interna estricta (blob `9ee246b45c9692d484b02efa7879f087195d0b6c`) i **44 casos de test definits, encara NO executats**. **#1440 continua amb el publisher anterior** perquè la sincronització ha estat bloquejada; els nou pins C26 són històrics i no proven coincidència amb el HEAD actual del propietari. **NO-GO per fusionar/publicar** fins a re-pin, execució 44 casos i suites de lots.

> **UC-011 · 30/10/2026 — Dossier 48, suites originals del read-model:** [Dossier 48](48-readmodel-pr1440-30-proves-propietaries-2026-10-30.md). PR #1440 depurada a **set suites originals**, no nou: 22/22 PHP de font d'inscripció i 8/8 del publicador atòmic, amb concurrència real = **30/30 PASS**; cinc suites d'històric/lots encara pendents. El runner de conjunt de set suites verifica **13/13 pins Git**, però no s'ha executat complet. Els dos runners fiscals fora d'abast es mantenen a #870; cap repositori fiscal de #1432 s'ha sobreescrit. **NO-GO MySQL8/fiscal/hosting.** [Evidència GitHub](https://github.com/orgmeriemprismacat-del/verifactu/blob/integration/uc011-student-readmodel-c26-20261030/documentacio/05-proves-i-evidencies/UC-011/2026-10-30-pr1440-owner-30-real-13pins.json).

> **UC-011 · 30/10/2026 — Dossier 47, motor econòmic C26:** [Dossier 47](47-stage-readmodel-economic-c26-i-27-php-2026-10-30.md). PR [#1440](https://github.com/orgmeriemprismacat-del/verifactu/pull/1440) DRAFT dependent de #1432: runtime de consulta històrica promocionat selectivament des de #870, amb la dependència transitive `HistoricalStudentPrivateAtomicPublisher` no inclosa als nou pins de C26. **27/27 PHP sintètiques reals sobre dos blobs Git exactes** (16 identitat + 11 publicació privada); les nou suites propietàries, reconstrucció completa, MySQL8, originals i revisió fiscal continuen **PENDENTS / NO-GO**. [Evidència JSON](https://github.com/orgmeriemprismacat-del/verifactu/blob/integration/uc011-student-readmodel-c26-20261030/documentacio/05-proves-i-evidencies/UC-011/2026-10-30-readmodel-c26-selective-27-php.json).

> **UC-011 · 30/10/2026 — Dossier 45 — 207/207 PHP:** [Dossier 45](45-sqlstate-recuperacio-claims-i-207-php-2026-10-30.md). Corregits **dos falsos positius de SQLSTATE** al guard de visibilitat de triggers i al guard de recuperació de claims, amb proves RED→GREEN i nou `fetchAll()` qualificat. #1410 conserva un sol owner estructural; #1432 integrada al HEAD estructural, 0 behind, DRAFT. **207/207 en cinc suites PHP locals sense MySQL**; tres fixtures UC010 i el test antic UC011 adaptats, pendents de reexecució completa. MySQL8, fiscals originals, 293 R/81 A no-SL/49 pagaments i hosting: **NO-GO**. [Evidència sanitària i SHA](../../05-proves-i-evidencies/UC-011/2026-10-30-php-207-recovery-sqlstate-evidence.json).

> **UC-011 · 30/10/2026 — C26 i auditoria de 81 identitats:** [Dossier 43](43-composicio-c26-i-frontera-runtime-2026-10-30.md). C26 integrat a #1432 sense tocar main; 9/9 fonts owner verificades, però vuit fitxers del motor econòmic encara fora de #1432. Auditoria independent del GESTIO original: **118.703 inscripcions, 42.099 grups, 81 formats no qualificats** (54 buits, 18 curts, 4 espais interns, 5 U+00A0); llista privada de 81 IDs, no publicada. PHP claims 16/16, Python SQLite 20/20, 7/7 comprovacions estàtiques PASS; **falten fake PDO 49/50, MySQL8, revisió fiscal i desplegament**. [Evidència agregada](../../05-proves-i-evidencies/UC-011/2026-10-30-identity-81-source-audit.json). **DRAFT / NO-GO**.

> **UC-011 · 30/10/2026 — Dossier 42 — C25 i literals fiscals:** [Dossier 42](42-estats-fiscals-literals-i-handoff-c25-2026-10-30.md). C25 de #1410 ha **superat parcialment** la retenció del manifest de C24: els 6 DNI observats no impedeixen la preparació dels cinc CSV, però les identitats i la fiscalitat continuen en revisió (81 files d'identitat no qualificada al lector propietari). 9/9 pins owner conservats. El preflight de #870/#1432 exigeix ara literals fiscals byte-exactes, amb **11/11 SQLite local**, **16/16 PHP claims local** i **16/16 comprovacions estàtiques GitHub** PASS. Fake-PDO 49/50 casos definits **no executats**, MySQL8/host encara NO-GO. [Evidència](../../05-proves-i-evidencies/UC-011/2026-10-30-enum-literality-and-c25-readiness.json).

> **UC-011 · 30/10/2026 — Dossier 41 (R UUID literals i C24):** [5/5 proves SQLite sintètiques de procedència R](41-rectificatives-uuid-literals-i-handoff-c24-2026-10-30.md) executades amb SHA Git verificat; 3 comparacions UUID byte a byte incorporades en el preflight de #870 i #1432; 2 casos MySQL8 definits però **no executats**. [El nou contracte C24 de #1410](../../05-bases-de-dades/MIGRACIO-CONTRACTES-HISTORICS-I-POSTFLIGHT-INTRA-2026-10-30.md) manté **9/9 fitxers owner idèntics** i el handoff econòmic en REVIEW (5 DNI no ASCII + 1 diferencia d'espais), sense manifest acceptat. #1432 no incorpora encara el commit C24; zero solapaments directes entre fitxers de C24 i el diff de la PR. **NO-GO fiscal/hosting, sense migració real.** [Evidència agregada](../../05-proves-i-evidencies/UC-011/2026-10-30-r-uuid-literal-c24-pins.json).

> **UC-011 · 30/10/2026 — integració C23 i blindatge UUID literal:** [Dossier 40](40-uuid-claims-literal-i-integra-c23-2026-10-30.md). #1432 incorpora per commit merge la continuació #1410-C23; 15 predicats fiscals i readiness byte-idèntics a #870; proves 4/4 SQLite sintètic i 13/13 controls estàtics GitHub PASS. Runners PHP 39/40 casos definits però NO EXECUTATS, MySQL8/FTP/host/autorització fiscal pendents. [Evidència agregada](../../05-proves-i-evidencies/UC-011/2026-10-30-uuid-literal-and-c23-composition.json). **NO-GO.**

> **UC-011 · 30/10/2026 — controls NULL-safe i claims SQLSTATE:** [Dossier 39](39-sql-null-i-claims-pdo-2026-10-30.md). Els 15 predicats estrictes coincideixen byte a byte a #870/#1432; #1432 adopta ara el transport C23 de lectures qualificades, amb blob diferent; runners de 39 (owner) / 40 (integració) definits **encara no reexecutats**; claim repository provat amb **16/16 PHP PASS** sobre blobs Git exactes i PDO simulat, i 11/11 comprovacions locals de dos ZIPs privats. **No hi ha MySQL8, proves bancàries, documents originals ni autorització fiscal; NO-GO.** [Evidència sanititzada](../../05-proves-i-evidencies/UC-011/2026-10-30-hardening-claims-i-worklists-sanititzat.json).

> **UC-011 · 30/10/2026 — darrera revalidació local:** **118/118** casos PHP dels cinc runners complets sobre blobs Git verificats; **19/19** casos Python de revisió privada; **32/32** casos PHP del runner oficial de readiness, executat amb els dos mètodes originals extrets i contrastats de la classe de #870/#1432. [Evidència i límits](../../05-proves-i-evidencies/UC-011/2026-10-30-revalidacio-118-19-32-i-worklists.json). L'assaig de claims és **63.977 només en RAM**, no DDL/INSERT al SIF; les suites MySQL8 de #1432 i l'auditoria fiscal real continuen **PENDENTS / NO-GO**.

> **UC-011 · 30/10/2026 — simulació de claims i treball pendent classificat:** [Dossier 38: 63.977 claims només en RAM i cues de revisió](38-simulacio-claims-i-llistes-revisio-2026-10-30.md). Un INSERT...SELECT sobre el snapshot privat derivat crea 63.977 claims en SQLite en memòria, 0 divergències i el replay duplicat falla per UNIQUE. Paquet **privat, fora de Git** de 293 R, 121 A-SL excloses, 81 A no-SL pendents, 49 cobraments sense INSCRIPCIO, 17 àlies i 5 dates. **NO-GO:** manca MySQL8 combinat, dades fresques, proves fiscals, custòdia i autorització; cap INSERT real.

> **UC-011 · 30/10/2026 — conciliació INTEGRAL dels dos dumps del 28/10:** [Dossier 37, GESTIO 64.472 vs SIF 63.977](37-conciliacio-integral-dumps-sif-gestio-2026-10-30.md). 495 sense origen SIF (293 R, 121 A d'entitat SL, 81 altres A); 17 àlies vinculats ja existents, 1 coincidència només de número; 5 dates, 12.056 moviments SIF conciliats internament (49 sense atribució individual). **Tres gates nous R/línies = 0** i cap claim table al dump. [PR d'integració #1432](https://github.com/orgmeriemprismacat-del/verifactu/pull/1432) DRAFT contra #1410; cap importació, MySQL8 combinat ni merge. [Evidència de fonts/SHA](../../05-proves-i-evidencies/UC-011/2026-10-30-conciliacio-completa-dumps-28oct-readonly.json).

> **UC-011 · 30/10/2026 — paquet privat revisat amb bytes reals:** [Dossier 36: auditoria de 293 R i cinc dates](36-validacio-paquet-privat-293-r-5-dates-2026-10-30.md). 275 R amb una original candidata, 17 amb diverses, 1 amb emissor pendent; 311 referències candidates, **1 sense UUID SIF en una R multi-original**. Cap mode/motiu o autorització fiscal (293/293 FALSE). Validador Python review-only amb **19/19 proves sintètiques PASS** (també duplicats UUID/número i dates de calendari), ZIP privat no publicat; fonts del 28/10, no live ni importació.

> **UC-011 · 30/10/2026 — SQLSTATE fiscal i integració #1410:** [Dossier 35: 23/23 PASS del preflight i 118/118 en regressió conjunta](35-sqlstate-i-compatibilitat-migrationrunner-2026-10-30.md). Reproducció **19 PASS/4 FAIL** abans i **23 PASS/0 FAIL** després amb codi GitHub exacte; `fetchAll()` i `fetchColumn(false)` no poden ocultar errors PDO. Bloqueig detectat: #1410 encara carrega un preflight sense tres grups R/línies del propietari #870. **NO-GO MySQL/importació fins a reconciliar els dos contractes.**

> **UC-011 · 30/10/2026 — execució efectiva dels controls econòmics i lots:** [Dossier 34, 95/95 PHP PASS i 10 execucions de concurrència](34-proves-executades-95-php-concurrencia-2026-10-30.md). S'ha corregit el defecte real del runner de 37 casos (abans exit 1 malgrat 37 PASS). Codi i proves amb SHA GitHub exacte, inclosos 8 processos sobre números de lot diferents; no MySQL, imports fiscals, hosting ni merge. **SUPERAT només l'estat de «proves noves pendents» del dossier 33.**

> **UC-011 · 30/10/2026 — preflight global d'assignacions i represa de lots:** [Dossier 33, IDs numèrics canònics i binding de snapshot/HMAC/mida de lot](33-unicitat-assignacions-i-represa-global-lots-2026-10-30.md). Impedeix duplicats `1/0001` i barreja de fonts entre finestres; 5 regressions noves al runner integral i 4 al publicador. **Proves sobre el nou HEAD pendents**, no incloses en els PASS del dossier 28; PR #870 DRAFT, sense importació ni merge.

> **UC-011 · 30/10/2026 — matriu d'integració de codi amb main:** [Dossier 32, 148 paths per SHA](32-matriu-integracio-main-2026-10-30.md). 126 paths additius, 21 divergents que exigeixen reconciliació de contractes, 1 ja idèntic; cap fusió ni canvi a #1410. Codi provat en branca no equival a integració completada.

> **UC-011 · 30/10/2026 — paquets de revisió R i conciliació amb fonts immobilitzades:** [Dossier 31, controls d'origen/privadesa](31-paquets-revisio-fonts-privades-pinned-2026-10-30.md). Els dos generadors Python rebutgen symlinks als directoris pare i sortides compartides; els SHA provenen dels bytes CSV realment llegits, amb detecció de drift abans de publicar. 37/37 proves locals, sense MySQL ni aprovacions fiscals.

> **UC-011 · 30/10/2026 — lectura SQL estricta en el trial DEV:** [Dossier 30, COUNT(*) sense falsos zeros i lectura fail-closed](30-count-sql-estricte-i-silent-pdo-2026-10-30.md). Cap `execute(false)` ni `fetchColumn(false)` es converteix en absència de conflictes, pagaments o registres AEAT. 21 casos purs × 3 (63 PASS) i 19 casos del CLI DEV amb PDO/writer simulats (dins de 53 PASS de les suites CLI); MySQL8 real, conciliació fiscal i aprovació individual continuen pendents.

> **UC-011 · 30/10/2026 — fonts privades protegides als tres CLI:** [Dossier 29: guard compartit i regressions](29-guard-compartit-fonts-privades-cli-2026-10-30.md). Rebutja symlinks en qualsevol component, rutes de checkout/public i entrades insegures abans de connectar a BD; 66 PASS PHP aïllats i 10 PASS Python/PHP de preview/importador. Les proves del trial complet i la migració material continuen pendents.

> **UC-011 · 30/10/2026 — PROVAT el processador integral econòmic:** [Dossier 28, tres execucions del runner real (29/29 × 3 = 87 PASS)](28-execucio-integral-reconstruccio-economica-2026-10-30.md). El checkout verifica SHA dels fitxers GitHub i executa tot el flux CSV → SIF → JSONL privat, també 21/21 + 22/22 + 33/33 + 8/8 en suites de suport: 171 PASS totals. **SUPERADA la indicació històrica “runner no executat” dels dossiers 19–27**; romanen pendents MySQL8, conciliació material, documents i merge.

> **UC-011 · 30/10/2026 — registres JSONL d'històric econòmic validats:** [Dossier 27, esquema read-only, hash de projecció i revisió explícita](27-validacio-registres-jsonl-2026-10-30.md). El publicador rebutja cossos no-JSON, HMAC duplicats, dades identificatives fora de contracte i afirmacions de saldo autoritatiu abans del lock. 33 casos PHP × 3 execucions (99 PASS); el runner integral de 29 casos continua pendent.

> **UC-011 · 29/10/2026 — identitat canònica entre GESTIO, SIF i lifecycle:** [Dossier 26, enllaços exactes i orfes bloquejats](26-canonicalitzacio-ids-vincle-historic-2026-10-29.md). Normalitza `11/00011`, impedeix perdre assignacions confirmades per una clau CSV amb zeros inicials i rebutja referències sense origen abans d'obrir directoris de sortida. 22 regressions aïllades PHP executades tres vegades; 28 casos del runner integral versionats, pendents d'execució.

> **UC-011 · 29/10/2026 — unicitat global de l'ID d'inscripció:** [Dossier 25, preflight abans dels lots](25-preflight-unicitat-global-inscripcions-2026-10-29.md). Rebutja duplicats entre alumnes, aliases numèrics i exportacions desagrupades abans de crear el directori privat. 17 regressions PHP del preflight executades; les noves regressions del CLI integral continuen pendents.

> **UC-011 · 29/10/2026 — manifest consistent amb el JSONL:** [Dossier 24, comprovacions de hash, lot, origen i estat només lectura](24-manifest-de-lots-consistent-i-regressions-2026-10-29.md). El publicador rebutja manifests incoherents abans de crear cap fitxer lock o publicar dades. 23 regressions del component, repetides tres vegades amb PHP; el processador integral/MySQL8 continuen pendents.

> **UC-011 · 29/10/2026 — represa segura de lots privats:** [Dossier 23: intenció immutable, flock i 70 proves PHP](23-represa-lots-amb-procedencia-i-flock-2026-10-29.md). Un JSONL sense manifest només es completa si una intenció privada prèvia lliga els dos hashes i la procedència; originals antics complets es reutilitzen sense retocar-los. Regressions integrals del CLI encara pendents.

> **UC-011 · 29/10/2026 — lots privats immutables amb concurrència:** [Dossier 22, publicació exclusiva i 40 comprovacions PHP](22-publicacio-atomica-lots-immutables-2026-10-29.md). La sortida JSONL i el manifest ja no es publiquen amb `rename()` sobre fitxers potencialment existents; un sol worker crea el destí, la resta rebutgen el conflicte. Proves del component exacte; CLI integral/MySQL8 pendents.

> **UC-011 · 29/10/2026 — rutes privades del processador econòmic:** [Dossier 21, symlinks i validació abans de mkdir](21-rutes-privades-lots-historic-2026-10-29.md). El runner refusa fonts o destins amb symlinks/pares no segurs i comprova les rutes abans de crear cap directori. Regressions versionades, prova de checkout pendent.

> **UC-011 · 29/10/2026 — conservació global d'assignacions SIF:** [Dossier 20, flux de dades i regressions](20-conservacio-global-assignacions-historic-2026-10-29.md). La coincidència històric↔SIF exigeix que l'assignació global del pagament estigui completa, encara que la part local coincideixi. Sense generar diners ni actualitzar el ledger.

> **UC-011 · 29/10/2026 — evidència real per a la coincidència tècnica econòmica:** [Dossier 19 i runner de regressió no-DB](19-coincidencia-tecnica-amb-evidencia-completa-2026-10-29.md). Un 0=0 no prova cobrament; els vincles compartits i les incidències/lifecycle impedeixen una etiqueta de coincidència. Proves noves versionades, pendents d'execució integral.

> **UC-011 · 29/10/2026 — manifest privat i preview sense dades fiscals personals:** [Dossier 18, controls de privadesa i 26 comprovacions locals](18-privadesa-manifests-preview-2026-10-29.md). Els dos CLI de revisió exigeixen fitxers privats; el preview ja no mostra NIF, clients, DS_ORDER, UUID originals ni rutes. Cap preview és un permís d'importació.

> **UC-011 · 29/10/2026 — integritat de transaccions i proves executades:** [Dossier 17, comparació de TransactionRunner amb main i 73 PASS](17-integritat-transaccional-i-regressions-2026-10-29.md). Reutilitzat el component de main perquè COMMIT=false no sigui un èxit; corregits els runners antics de PDO i decimals. Regressions MySQL8 encara pendents.

> **UC-011 · 29/10/2026 — R amb 2–20 originals revisades:** [Dossier 16, codi canònic, 44 proves locals i prova de rollback](16-rectificatives-multi-original-i-rollback-2026-10-29.md). 145 relacions ja importades (143 R, dues amb dues originals); les 293 R pendents continuen sense acreditació fiscal individual. MySQL8/ledger/deploy pendents.

> **UC-011 · 29/10/2026 — cobraments històrics sense inferir:** [Dossier 15 i conciliació real de 12.056 cobraments SIF](15-no-inferir-cobraments-i-conflictes-aeat-2026-10-29.md). Nous imports amb `UNKNOWN` i comprovació d'estats fiscals a tots els punts d'entrada. 12.056 `PAID` ja importats no es reescriuen. Proves noves del codi pendents d'execució integral MySQL8.

> **UC-011 · 29/10/2026 — custòdia documental verificada:** [Dossier 14 i decisió tècnica](14-custodia-originals-no-falsos-pdf-2026-10-29.md). L'importador no pot marcar un PDF com a `ARCHIVED` només amb ruta i hash; l'adaptador conserva `document_custody_pending=true`, i només el servei de custòdia existent pot verificar bytes. Tests unitaris, FakePDO i MySQL versionats; validació integrada pendent.

> **UC-011 · 29/10/2026 — col·lisions de número i identitat de línies:** [Dossier 13 i preflight 19/19](13-colisions-numeracio-origen-linies-2026-10-29.md). Bloquejar dos números coincidents encara que una clau idempotent concordi; cap línia `HISTORIC_WEB_FACTURES` d'un ID d'origen diferent no es pot importar. Proves MySQL reals pendents.

> **UC-011 · 29/10/2026 — originals múltiples R i lots CSV:** [dossier 12, 145 relacions/143 R, fonts privades, paginació i proves reals](12-r-lineage-multiples-originals-2026-10-29.md). Diferenciar 143 rectificatives ja vinculades de 145 relacions; cap R amb origen només candidat queda aprovada automàticament.

> **UC-011 · 29/10/2026 — error SQL silenciós i integritat de claims:** [Dossier 11: fail-closed de PDO, 17 proves locals reals i matriu de bloquejos](11-errors-silenciosos-pdo-i-proves-2026-10-29.md). Una consulta `COUNT(*)` fallida no pot validar una migració; un `INSERT` que retorni fals no és una factura ni un claim emès.

> **UC-011 · 29/10/2026 — controls d'importació i claims:** [Dossier 10: servei canònic, preflight ledger/backfill, CLI DEV i 77 proves locals verificades](10-preflight-claims-entrades-cli-2026-10-29.md). Les proves MySQL d'integració i el material fiscal individual continuen pendents. `main` no ha absorbit aquest lot i cap importació real està autoritzada.

> **UC-011 · 29/10/2026 — precisió decimal i idempotència:** [auditoria, 43 proves locals, matriu de resolt/pendent i coordinació #1410](09-auditoria-precisio-decimal-handoff-2026-10-29.md). `10.001` i `10.004` es rebutgen a escala 2, també per reintents; cap canvi estructural o fiscal. Proves MySQL i importació real pendents.

> **UC-011 · 29/10/2026 — rectificatives i dates:** [Dossier 08, execució R i original A/D, `data_pagament` i match SOURCE_ID/UUID](08-rectificatives-lineage-pagament-alias-2026-10-29.md). Codi executable a PR #870; les R encara sense evidència fiscal individual són REVIEW_REQUIRED. Cap dada fiscal real escrita, cap importació ni merge.

> **Continuació 29/10/2026 — Conciliació GESTIO ↔ SIF.** [Filtre offline additiu de destí, claims i fact_rels](04-conciliacio-offline-desti-sif-2026-10-29.md). Sempre REVIEW_ONLY, mai importació automàtica. No suplantar les proves MySQL o el gate material pendent de #737.

# UC-011 — Importar factura històrica sense reemetre-la

## Revalidació i consolidació del 14/10/2026

**Tall de codi:** `main@78e6878c15b86092f80fc294c69df74a97a77d6c`, arbre `b67889ed369c932ac3bc1830112b423cca759050`. Reconsultat abans de publicar: mateix SHA. **Aquest lot és candidat en branca; no és integració ni desplegament. UC-011 continua parcial.**

Nova revisió del recorregut, no adopció automàtica de conclusions anteriors. Abast: preview/importació històrica CLI, identitat i cobertura, inventari, custòdia i límits de consum/projecció. No s'auditen íntegrament les UC-004/007/010, el writer de factures noves ni tots els canals.

**SUPERADA PER aquesta revalidació**, només quant a estat d'integració i semàntica `E_FACT`, la fotografia dels dossiers [00](00-auditoria-contrastada-2026-10-09.md), [01](01-fitxa-i-tracabilitat-2026-10-09.md), [02](02-uml-actual-final-2026-10-09.md) i [03](03-unicitat-origen-legat-2026-10-09.md). Es preserven íntegres com a antecedents datats: les expressions «només #338/#474», «només #222» i els diagrames basats en `E_FACT` no es poden reutilitzar com a fotografia de main. Això **no** supera els requisits pendents de #222 ni declara verificades les proves antigues.

Governança consultada: [AGENTS](../../../AGENTS.md), [protocol DEC-GOV-2026-10-11-01](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [registre de decisions](../../../00-control/01-governanca/registre-decisions.md), README del repositori/SIF/documentació/proves, matriu d'entorns i plantilla de PR. La correcció aplica límits i flags ja existents al builder; **no aprova una nova regla fiscal, un gate productiu ni cap activació**.

## 1. Integrat, en branca i pendent

| Peça | SHA fixat | Estat comprovat |
| --- | --- | --- |
| main revisat | `78e6878c15b86092f80fc294c69df74a97a77d6c` | Font del lot; no equival a producció |
| #799, separació E_FACT | head `70a38470ee0b5e6b237d531f0a4ca718bff5e165`; merge `a5d9332123a7b86369359914d7ae937bb6062676` | MERGED; regla contrastada al builder, servei, repositori i inventari actuals |
| #814, continuació #320/#474 | head `ffd2332efa8e74f5f5f0a3882fcbed6568e40c63`; merge `7008736953a67f96e3ed4699f65ad21dc483f954` | MERGED; claim històric i SQL a main. No acredita DDL aplicat |
| #805, preview grup WEB ↔ UUID | head `cee76834e03804e08dc236d8bd3ae332aff8bc5f`; merge `b75e511244867d28aa50946940aede4e6a68ad04` | MERGED; lector/CLI SELECT-only contrastats, no writer |
| #838, writer de factures noves/rectificatives | head `a34ace7af463409bf9fb43616672c80bd8edb37b` | OPEN/DRAFT, no integrada; fitxers de la PR inventariats; no se'n crea alternativa |
| #222, font arxivada referida per issue #737 | `25dc437a2fd91dfa2630fb18ac0480fd6db48154` | Font preservada segons #737; no s'ha reauditat íntegrament el contingut de la branca |

L'[issue #737](https://github.com/orgmeriemprismacat-del/verifactu/issues/737) és una **issue, no una PR**: conserva la reconciliació de gates, custòdia i evidència material. El seu inventari de paths del 12/10 és històric, no un recompte nou d'absències. No es recuperen en bloc la #222 ni els seus DDL.

La [matriu P1](../../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md) recull que la migració inicial de `WEB.fact_rels` **ja s'ha efectuat segons la responsable**. No es reobre com a tasca de crear/migrar la taula. Contrast de dades, sincronització nova i aplicació de la migració específica de claims SIF són comprovacions diferents; cap d'aquestes dades s'ha llegit al hosting en aquest lot.

## 2. Recorregut real comprovat per lectura de codi

```text
JSON local de factura ja emesa
  → scripts/preview-historical-invoice-migration.php
      → HistoricalInvoicePayloadBuilder::build [sense BD; no és preflight d'importació]
  → scripts/process-historical-invoice-migration.php
      → config + ConnectionFactory::make
      → HistoricalInvoiceMigrationService::importHistoricalInvoice
          → builder + assertLegacySourceBinding [abans de transacció]
          → TransactionRunner
              → HistoricalInvoiceMigrationPreflight::assertSafe
              → HistoricalInvoiceMigrationRepository::importHistoricalInvoice
              → reconcileLegacyIdentity
              → reconcileBeforePaymentCoverage [només quan emesa_abans_cobrament = 1]
              → appendAudit
          → COMMIT → UUID + idempotency_reused + correlation_id
```

Els dos CLI de preview/process rebutgen `prod/production`. El veto és a l'entrada CLI: **no** s'ha acreditat un gate productiu fort dins del servei, ni un nou endpoint HTTP d'importació autoritzat. `preview` valida forma/coherència del builder, però no executa l'assert d'origen del servei ni els locks de BD. Un `dry_run.ok` no autoritza importar.

El builder conserva número visible, sèrie/any/seqüència, dates, dades fiscals i relacions; fixa `HISTORICAL`, `NO_VERIFACTU`, `MIGRACIO`. El servei exigeix àlies d'origen consistents i exactament una relació `HISTORIC_WEB_FACTURES/HISTORIC_LINK`. El preflight bloqueja números ocupats per altra clau/emissor i números per davant del checkpoint; sense checkpoint per any actual/futur exigeix decisió de coexistència.

La persistència llegida escriu `factura`, `factura_linia`, `fact_rels`, metadada opcional `factura_documents`, `historical_invoice_legacy_coverage`, eventualment `invoice_before_payment_coverage`, i `operational_event`/`sif_audit_event`. La mateixa transacció comprèn importació, claims i auditoria. `fiscal_sequence` es consulta amb lock, **no s'incrementa** en aquest recorregut. No s'hi criden emissió de registre AEAT, cua fiscal, cadena nova, CHARGE ni assignacions de pagaments.

**E_FACT:** electrònica; amb valor 1 el builder exigeix `emesa_abans_cobrament` explícit. El repositori persisteix ambdós camps separats; l'inventari compara E_FACT amb E_FACT. Només el segon camp activa la cobertura d'orígens INSCRIPCIO/ORIGIN; cobertura incompleta, origen aliè o UUID/clau divergents no es reparen silenciosament.

### Errors, reintents i recuperació

| Punt | Comportament llegit | Recuperació/límit |
| --- | --- | --- |
| JSON o camps invàlids | Error CLI; validació de domini 422 | Corregir l'entrada i tornar a validar; els codis de domini no són una ruta HTTP |
| Número/origen ocupat | 409; excepcions d'unicitat de claims traduïdes a conflicte | Conciliar identitat, no generar una altra clau per esquivar el conflicte |
| Mateixa clau i material igual | Reutilitza UUID; reconcilia claims i torna a auditar | Replay controlat; no és una nova emissió |
| Mateixa clau i hash divergent | El validador d'idempotència rebutja | Investigar diferència; no actualitzar factura importada |
| Error dins la transacció | `TransactionRunner` fa rollback si continua oberta i propaga | No hi ha worker/retry automàtic UC-011 acreditat; confirmar estat abans de reintent |
| DDL/ledger parcial | No es tracta com a rollback d'una importació ordinària | Govern de migracions UC-010/#814; diagnòstic, còpia i autorització separats |

El hash material del repositori inclou capçalera, receptor, línies, descomptes, relacions ordenades, `DS_ORDER`, visibilitat i metadada de document. Conserva normalització monetària via float/`number_format`; aquest lot **no** canvia fingerprints històrics ni certifica exactitud monetària de tots els imports. Reconciliació material i compatibilitat de replays continuen vinculades a #737.

### Inventari, documents, consumidors i notificacions

`inventory-historical-invoices.php` injecta `ConnectionFactory::makeLegacy(config['legacy_db'])` i la connexió SIF a `HistoricalInvoiceInventoryService`. La font física és la taula `factures` del DSN llegat configurat: el nom històric `HISTORIC_WEB_FACTURES` **no prova** que es llegeixi la nova BD WEB. Cal comprovar la font GESTIO/històrica correcta i permisos SELECT-only; no s'han llegit credencials reals.

L'inventari detecta absència, ambigüitat, divergència de camps de capçalera/origen i evidència documental; amb `PrivateDocumentStore`, contrasta bytes/hash. **`fully_reconciled` no és prova material completa**: el càlcul es basa en comptadors, i l'assessment llegit no compara íntegrament línies/descomptes contra la font. No s'utilitza per donar GO ni per declarar conciliat un lot buit. Cas de prova pendent #737: mateix número/data/NIF/total però línia o descompte alterats ha d'impedir la certificació material.

`HistoricalInvoiceDocumentCustodyService::custody` és un camí separat: PDF/XML original, arrel privada, verificació de format/hash/mida, lock de factura `HISTORICAL/NO_VERIFACTU`, ref basada en UUID/hash, relectura verificada, metadada i auditoria. Rebutja bytes diferents o duplicats ambigus; intenta retirar storage creat quan falla la transacció. La recuperació davant caigudes, concurrència i commit ambigu entre BD i fitxer **no s'ha executat**. Importar una metadada de document no equival a custodiar-ne els bytes. No s'ha generat un nou PDF/QR fiscal.

`preview-web-sif-invoice-projection-uc011.php` → `WebSifInvoiceBridgeReadService::preview`: exigeix DEV i parella real `sif_dev/web_dev`, factura històrica, procedència i matrícules explícites; llegeix tots els membres dels grups i crida el planner. És consulta, no backfill; no hi ha snapshot atòmic entre servidors. Una sortida de revisió o exit 0 no és autorització d'escriptura, cobrament o descàrrega. El planner és un path compartit amb #838 i queda intacte.

La consulta/descàrrega intranet pertany a UC-007 i la cobertura futura de cobrament comparteix contracte amb UC-004: no se'n certifica l'E2E aquí. No s'ha identificat un enviament SMTP ni una notificació automàtica al client en el camí d'importació llegit; hi ha auditoria tècnica. No es crea un outbox comercial només per completar una llista.

## 3. Consolidació i procedència per fitxer del lot

Tots els paths següents es refereixen al SHA main fixat; els hashes i els límits de lectura estan recollits a l'[evidència](evidencies-2026-10-14.json). La taula delimita l'inventari revisat, no declara comparats tots els fitxers del repositori.

| Fitxer o grup amb tractament explícit | Classificació | Actuació |
| --- | --- | --- |
| `sif/src/Service/HistoricalInvoicePayloadBuilder.php` | **ADAPTAT** sobre codi canònic actual | Dos defectes corregits sense substituir el builder per una còpia antiga |
| `sif/scripts/preview-historical-invoice-migration.php`; `process-historical-invoice-migration.php` | **JA CONSOLIDATS** | Entrades llegides; consumidor del builder corregit; sense activar-les |
| `HistoricalInvoiceMigrationService.php`; `HistoricalInvoiceMigrationRepository.php`; `HistoricalInvoiceMigrationPreflight.php`; `HistoricalInvoiceLegacyCoverageRepository.php`; `TransactionRunner.php` | **JA CONSOLIDATS** a `sif/src/Service`, `Repository` i `Database` | Identitat, persistència i transacció contrastades; es preserven |
| `2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql` | **JA CONSOLIDAT com a font SQL** | UNIQUE origen/UUID/clau i FK llegits; aplicació d'entorn NO VERIFICADA; no s'executa |
| `inventory-historical-invoices.php`; `HistoricalInvoiceInventoryService.php`; `ConnectionFactory.php` | **JA CONSOLIDATS, amb límits materials pendents** | No es converteix l'inventari en un gate d'aprovació |
| `HistoricalInvoiceDocumentCustodyService.php` | **JA CONSOLIDAT, revisió parcial** | Llegit `custody` i validació de factura; helpers/storage/runtime no qualificats completament |
| CLI i `WebSifInvoiceBridgeReadService.php` de #805 | **JA CONSOLIDATS** | Es manté la consulta sense writer alternatiu |
| `intranet/ajax/alumnes/guardarDadesFactura_Factures.php` | **SUBSTITUÏT respecte del llegat** | Canònic: JSON 410, `LEGACY_INVOICE_MUTATION_RETIRED`, sense DB/session/write |
| `codi-drive/intranet-actual/ajax/alumnes/guardarDadesFactura_Factures.php` | **SUBSTITUÏT; NO PROMOCIONAR** | Variant POST amb sessió/guard però encara muta dades fiscals llegades; no recuperar-la |
| `original/intranet/ajax/alumnes/guardarDadesFactura_Factures.php` | **SUBSTITUÏT; referència immutable** | Variant GET antiga; llegida per procedència, intacta |
| Deltes materials/gates de la font #222 no reconciliats | **PENDENT DE DETERMINAR** path a path, #737 | No afirmar que tots siguin absents ni copiar les 62 rutes de l'inventari antic |

No s'ha confirmat un fitxer executable de `codi-drive` pendent de promoció necessari per a aquests dos defectes. Les dependències transitives d'UI, permisos, document store i resta de canals no es declaren completament qualificades per aquesta mostra. `original/` i `codi-drive/` no es modifiquen.

## 4. Correccions del lot i prova associada

**C-UC011-01 — seqüència inferida fora de rang.** `parseVisibleNumber` feia cast i comprovava només que fos positiva: sense `num_seq` explícit, acceptava `A2024/2147483648` i una seqüència de 24 nous. Ara passa pel mateix límit de persistència 2147483647 que els àlies explícits. `positiveInteger` compara la cadena decimal abans del cast, preserva zeros inicials i rebutja desbordaments; la comprovació local s'ha fet en PHP de 64 bits, no en un runtime de 32 bits.

**C-UC011-02 — visibilitat amb conversió permissiva.** El camí abreujat admetia 2/-1; el cast transformava fraccions/notació científica en un enter. El camí explícit també feia cast abans de comprovar 0/1. Tots dos fan servir `optionalFlag` estricte, amb default privat 0; 0/1 i booleans vàlids es normalitzen segons el helper existent. Es retira `optionalInt`, ja sense consumidors. No s'ha demostrat una filtració real de documents: és correcció del contracte d'entrada.

Es conserven byte a byte **26 mètodes**, incloent `build`, `toCents`, tipus fiscals, E_FACT, dates, document i normalització de l'origen. Només canvien `parseVisibleNumber`, `relations`, `positiveInteger`, i es retira el helper no usat. No es canvia la política d'emissió F3/R2/R5/F2 ni es reinterpreten com a funcionalitats absents els tipus històrics.

## 5. Evidència executada en aquesta auditoria

PHP CLI **8.4.24**, 64 bits. Sense `ext-mbstring` ni `pdo_mysql`; **cap polyfill**. Les còpies locals de builder/autoload/excepció s'han contrastat amb el hash de blob Git abans de reproduir. Logs sense dades reals: [execució](proves-2026-10-14.log) i [manifest](evidencies-2026-10-14.json).

| Comprovació | Resultat |
| --- | --- |
| Baseline main, mateix runner `--helpers-only` | **24 PASS / 8 FAIL**, exit 1: dos números fora de rang i sis visibilitats malformades acceptades |
| Builder corregit, `--helpers-only` | **32 PASS / 0 FAIL**, exit 0; parsers reals per Reflection, no importació completa |
| Runner complet sense `mbstring` | 32 helpers PASS; **22 casos públics `build()` NO EXECUTATS**, exit 2 explícit |
| `php -l` sobre builder, runner, autoload i SifException exactes | **4/4 PASS** |
| Comparació dels cossos dels mètodes | **PASS**: 26 intactes; tres modificats i un helper retirat |
| Suites UC-011/004/007/010, transaccions MySQL, concurrència, DDL/ledger | **NO EXECUTAT** |
| CLI d'importació/preview amb configuració real, HTTP/UI, originals privats, FTP, AEAT, CI | **NO EXECUTAT** en aquesta evidència local |

```sh
# Només parsers; no obre BD ni carrega configuració operativa.
php sif/tests/run-uc011-payload-boundaries.php --helpers-only
# 54 casos en total quan ext-mbstring està disponible; exit 2 si falta.
php sif/tests/run-uc011-payload-boundaries.php
```

El runner és explícit, no s'ha afegit a un workflow compartit que altres PR modifiquen. Els PASS antics de #814 o altres dossiers **no** són resultats reexecutats d'aquest tall. La suite general `sif/tests/run-tests.php` és destructiva sobre la BD de prova segons el README; no s'ha invocat.

## 6. Pendents separats i criteri de lliurament

**Codi/decisions — #737:** reconciliació selectiva de gate productiu, identitat d'emissor, autorització de lot/actor/release, evidència material, originals i replays. Cal contrastar el hash actual i els defaults fiscals històrics, no reescriure'ls sense compatibilitat/decisió. La comprovació estàtica de capçalera no tanca aquest front.

**Dependència sense implementació competidora — #838:** `sif/src/Service/WebSifInvoiceBridgePlanner.php` i `sif/src/Repository/InvoiceRepository.php`, outbox/writer i workflow pertanyen a la PR oberta. Es preserven; no s'hi afegeix un writer UC-011 paral·lel. Prova pendent de coordinació: factura nova/rectificativa, vincle grup↔document i replay mantenen la mateixa UUID després d'error WEB, sense tornar a emetre. L'històric no es considera sincronitzat pel fet d'existir aquesta branca.

**Dades/configuració/entorn posteriors, amb autorització:** confirmar DSN històric i parelles d'entorn; extensions PHP; esquema/índexs/ledger de claims; permisos SELECT-only d'inventari/bridge; arrel privada fora de DocumentRoot, bytes i hashes; coexistència de sèries, lot i duplicats. A MySQL aïllat: import/replay exacte, divergència→rollback, mateix origen amb dues claus, dues connexions, claims incomplets i absència d'escriptures fiscals/pagaments. Després, UI/consulta UC-007 i cobrament cobert UC-004, custòdia/recuperació i acceptació de preproducció.

Es respecta l'ajornament de les proves MySQL/E2E/FTP recollit a #799/#805; no s'ha activat cap flag per executar-les. No s'ha fet merge, desplegament, FTP, DDL/backfill ni importació de factures. **DOCUMENTAT i IMPLEMENTAT en candidata; PROVAT parcialment offline; DESPLEGAT: NO; UC-011 no acabada.**
