# UC-055 · Auditoria i consolidació acotada (15/10/2026)

**Estat: PARCIAL · NO-GO de tancament, PRE/PROD i activació.** Aquesta auditoria s'ha iniciat de nou sobre `main@6f72def5b5b638e0582733a174190da7717bd9c6` (arbre contrastat el 15/10). El resultat d'aquesta branca **no és codi integrat** fins que existeixi una fusió autoritzada. Cap desplegament, FTP, migració, rearmament de jobs o flag executat.

## 1. Autoritat i decisions

- `AGENTS.md` blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`; `00-control/01-governanca/registre-decisions.md`, protocol 11/10 i README de projecte/SIF, consultats.
- `DEC-DOC-PDF-2026-10-12-01` (cua PDF transversal) aprova `document_job` dins la mateixa transacció fiscal. El document pendent **no reemet la factura**.
- `DEC-DOC-RETRY-2026-10-12-01` aprova recuperar bytes originals després de caigudes, sense re-renderitzar quan la clau immutable ja està publicada.
- `DEC-DOC-2026-10-12-01` exigeix comprovar el QR **dins del PDF final** amb lectura independent i mida física; un PNG vàlid no demostra per si sol conformitat.
- Fitxa històrica `documentacio-pendent-validacio/06-fitxes-funcionals/uc-055.md` (blob `e58578f6662f2f2ad000f1c86992a2505f7abb37`) i UML `documentacio-pendent-validacio/07-uml-integrat/uc-055-custodiar-reintentar-documents.md`: fonts conservades, **no promocionades literalment**. Els qualificatius antics «DISSENY» per al worker, renderer o servei de descàrrega estan **SUPERATS PER** el codi verificat a la revisió de main. Això no supera els pendents d'entorn.

## 2. Recorregut de codi contrastat a main

1. **Productor:** `InvoiceService::issueInvoice` i `issueCourseInstallmentInvoice` (i adaptació UC-004) emeten factura i encuen el PDF a `document_job` dins la transacció; la PR #682 ja és fusionada. Idempotència per factura/tipus/versió, no per una correlació improvisada de canal. Si falla l'encolat *abans* del commit nou, rollback fiscal; si falla la generació *després*, conservar factura i registre.
2. **Cua i reclamació:** `sif/src/Repository/DocumentJobRepository.php`, blob `316e291ae705fe41d8e3e7f832182ef836c2d052`. `ensurePending`, `claimNext` amb `FOR UPDATE SKIP LOCKED`, intents i lease, `RETRY` amb termini i recuperació de `PROCESSING` caducat. `ERROR` és terminal; no reiniciar-lo de forma automàtica ni duplicar el job.
3. **Entrada de procés:** `sif/scripts/run-document-worker.php`, blob `e9ca0e4c96c34e260fcd93ae628aae2b47030eb5`, exclusiu CLI; configura renderer, custòdia i processador, amb `documentTypeFilter='PDF'`. **No** afirmar aquí que XML/QR disposen del mateix worker executable.
4. **Font immutable:** `InvoiceDocumentSnapshotRepository::loadFrozen` (blob `13c02c6ef3b00d6a3868dee6c5094f0974702d7d`) exigeix registre ALTA, hash i coherència amb factura; el worker no ha de reconstruir el document fiscal des de l'edició mutable de WEB/INTRANET.
5. **Generació/custòdia:** `FiscalDocumentJobProcessor.php` (blob `1f059a4f54b39eb20972697118bd25a3bc1f0a04`) recupera bytes publicats si existeixen i són vàlids; altrament renderitza el PDF. `PrivateDocumentWriter.php` (blob `a9f70c6dddeac8a7e0541936f9f83c9aabf2b6ff`) publica en arrel privada amb fitxer temporal, hard link immutabilitzant, relectura i SHA-256. La col·lisió de publicació recupera el fitxer guanyador; **no** esborra ni sobreescriu l'original.
6. **Persistència d'èxit:** `DocumentRepository::registerDocument` escriu `factura_documents` (tipus, ruta, hash, estat READY) i `DocumentJobRepository::complete` en una mateixa transacció SQL després de publicar bytes. La BD només guarda metadades, no els bytes. El worker verifica coherència entre hash físic i hash SQL. Si cau entre el hard link i el commit SQL, intenta reconciliar el **mateix** artefacte. Un job esgotat amb bytes vàlids pot completar-se sense nou render ni augment d'intents.
7. **Fallada:** el processador marca `RETRY` amb backoff o `ERROR` després de `MAX_ATTEMPTS`; la incidència `DOCUMENT_JOB_EXHAUSTED` es crea idempotentment i es reconcilien errors terminals sense incidència. Errors de persistència del falliment que no poden quedar auditats **no s'han qualificat com recuperació segura**.
8. **Recuperació de manca d'encolat:** `InvoicePdfJobRecoveryService.php` (blob `a545497c65add093bbdd61763c1868702420666d`) i `scripts/recover-missing-pdf-jobs.php` (blob `b5225c983443173bc43e5e84482d1f39768b0c3f`). `DRY_RUN` per defecte; `--apply --confirm-env=` requereix autorització **separada** i no s'ha executat. No arregla jobs ERROR existents i no toca documents READY/històrics.
9. **Consumidor i autorització:** `sif/public/api/documents/download.php` és POST intern autenticat per HMAC/anti-replay; `InvoiceDocumentAccessService.php` i `PrivateDocumentStore.php` comproven rol, factura, storage i hash, registrant `fiscal_document_access` per resultat. `intranet/ajax/alumnes/sifDocument.php` és el proxy intern, però retorna 503 si `SIF_UC080_DOCUMENT_ENABLED` no està activat. No equival a accés extern disponible ni a prova de transferència de bytes a usuari final.
10. **Comunicació:** una notificació amb PDF/enllaç requereix document READY verificat i destinatari autoritzat (UC-049/058/080); l'existència de jobs i serveis d'outbox no acredita que tots els correus compleixin aquesta condició. La comunicació és una dependència, no un efecte automàtic comprovat d'UC-055.

## 3. Comparació selectiva i classificació per fitxer

| Fitxer / origen | Classificació | Evidència i decisió |
| --- | --- | --- |
| `sif/src/Repository/DocumentJobRepository.php` | **JA CONSOLIDAT** | Cua tipada amb idempotència, leasing, backoff, recuperació i ERROR; no substituir per scripts llegats. |
| `sif/src/Service/FiscalDocumentJobProcessor.php` | **JA CONSOLIDAT** | Processador, snapshot immutable, crash recovery i incidents; #188/#579/#686 integrades. |
| `sif/src/Service/PrivateDocumentWriter.php` | **JA CONSOLIDAT** | Hard link privat i hash post-relectura; no restaurar rutes o buffers antics. |
| `sif/scripts/run-document-worker.php` | **JA CONSOLIDAT (PDF)** | CLI real filtrat `PDF`; la cobertura XML/QR queda separada. |
| `sif/src/Repository/InvoiceDocumentSnapshotRepository.php` | **JA CONSOLIDAT** | Origen fiscal immutable i comprovacions de coherència. |
| `sif/src/Service/InvoicePdfJobRecoveryService.php` i script CLI | **JA CONSOLIDATS** | Falten E2E i autorització per al mode apply, no codi genèric per reemetre. |
| `sif/src/Repository/DocumentRepository.php` | **ADAPTAT EN AQUESTA BRANCA** | `main` blob `c16b28fd85c56951eb2358056ba12d0fe7a6e446`: acceptava `contents=''`; ara falla 422 abans de SQL per PDF/XML/QR i estats CREATED/READY/ARCHIVED, sense alterar hash ni flux de bytes no buits. |
| `sif/tests/run-uc055-document-metadata-no-db.php` | **NOU, PROVA SELECTIVA** | 9 combinacions negatives tipus/estat sense INSERT, més una prova positiva de registre READY no buit amb hash i paràmetres SQL intactes; PDO adversarial, sense connexió. |
| `sif/src/Service/PrivateDocumentStore.php` | **PENDENT FRONT #876** | A `main`, `readVerified` pot acceptar fitxer buit amb hash de buit. PR #876 oberta corregeix el mateix fitxer. **No duplicar implementació**; prova esperada: zero bytes + SHA buit = denegació, amb log/auditoria de fallada. |
| `sif/public/api/documents/download.php`, `intranet/ajax/alumnes/sifDocument.php` | **JA CONSOLIDATS COM A FRONTERA INTERNA** | Existència i flags comprovats; descàrrega efectiva i autorització entre canals NO VERIFICADES en entorn. |
| `original/intranet/ajax/alumnes/descarregaFactura.php` blob `188667c390d1367d834efb913671e498e427d581` | **SUBSTITUÏT PER AL DOCUMENT FISCAL SIF** | Via GET regeneradora històrica `generaFactura`; no promoure-la al nou circuit. |
| `codi-drive/intranet-actual/ajax/alumnes/descarregaFactura.php` blob `0c3c1d923331409c909684e06d8864a3e57d03c5` | **REFERÈNCIA LEGACY DIFERENT, NO INCORRECTA PER SER DIFERENT** | Millora respecte d'original: POST, guard i temporal privat; continua regenerant PDF legacy i no substitueix la custòdia immutable SIF. |
| `codi-drive/intranet-actual/ajax/alumnes/eliminarArxiu.php` blob `09e7036ca925de68d6b5031dbc9604a32c3d94f4` | **SUBSTITUÏT/NO PROMOCIONAR** | Neteja d'un temporal controlat, no esborrat de document fiscal immutable per nom del client. |
| `codi-drive/intranet-actual/ajax/alumnes/sifDocument.php` blob `a3983004bf86e00b4f7014cd743f31e18dd56568` versus `intranet/ajax/alumnes/sifDocument.php` blob `d25ced18f9fc9e6973d2e0d614b222e5c0608f52` | **JA ADAPTAT AL CANÒNIC** | El canònic afegeix gate de canal, lectura de context i restriccions d'entrada. No revertir selectivament a la còpia. |
| Worker tipat XML/QR, polítiques d'accés extern i sincronització de notificació | **PENDENT DE DETERMINAR/PROVES** | No atribuir execució end-to-end al simple suport de `DOCUMENT_TYPE` al repositori ni a la presència d'un renderer. No obrir una segona implementació sense delimitar UC-078/080/058. |

Els fitxers fiscals nous de `sif/` **no tenen contrapart equivalent a `original/` o `codi-drive/`**; la comparació rellevant és de responsabilitats, fluxos i vies retirades, no un diff 1:1 fictici.

## 4. Defecte acotat i prova reproduïda

**UC055-META-EMPTY:** `DocumentRepository::registerDocument` validava tipus, ruta i estat però acceptava bytes buits, calculava `SHA-256('')` i feia `INSERT` de metadades, fins i tot `READY`. No s'ha demostrat que el worker PDF actual pugui arribar-hi, perquè ja rebutja render buit; és una defensa de la frontera de persistència reutilitzable per altres productors.

**Correcció:** rebutjar `contents === ''` amb error de validació 422 **abans de `prepare()`**. No tocar `PrivateDocumentStore` per la #876 ni fer cap canvi d'esquema o migració.

**Prova local executada:** PHP 8.4.24, còpia exacta del blob inicial de `DocumentRepository` més les dependències mínimes, sense cap connexió de BD. Abans del canvi el runner surt **FAIL** (intenta `PDO::prepare` amb bytes buits); aplicat el canvi, `php -l` de repositori i runner **PASS**, `php sif/tests/run-uc055-document-metadata-no-db.php` **10/10 PASS (9 negatives i 1 positiva)**. La prova és unitària sintètica, no és execució de la suite completa sobre un checkout íntegre ni prova al hosting. Cal reexecutar-la a CI sobre el commit publicat.

## 5. PR, dependències i proves pendents

- **Integrat a `main` verificat:** #188, #493, #514, #579, #582, #682, #683 i #686 (codi/evidència segons cada PR; no equival a desplegament).
- **No integrat / no duplicat:** #876 (`PrivateDocumentStore`, UC-007/080), #703 (candidata antiga UC-004, tancada sense merge), #517 (font antiga substituïda pel lot #579). Una PR oberta no canvia `main`.
- **PASS local aïllat:** reproducció del defecte i 10/10 comprovacions (9 negatives i 1 positiva); `php -l` dels dos PHP del lot.
- **NO EXECUTAT:** `sif/tests/run-tests.php` perquè reinicialitza la BD MySQL de tests; no hi ha `sif_test_*` aïllada configurada en aquesta execució. Tampoc proves reals PDF/QR rasteritzat, storage i ACL al hosting, caiguda real, concurrència MySQL, cicle complet factura->PDF READY->descàrrega amb autorització, AEAT/SMTP, ni mode `--apply`.
- **Gates d'entorn posteriors:** `SIF_ENV`, `SIF_DOCUMENT_ROOT` real fora d'HTTP root, permisos 0700/0600, binaris tFPDF/QR/lectors independents, migracions ja aplicades comprovades sense modificar-les, cua cron/CLI efectivament desplegada i prova d'integritat/hashes de `factura_documents`/storage per entorn. Validar #876 abans de qualificar accés a documents.
- **Pendents de decisió o dependència:** política i automatització d'una reobertura explícita d'ERROR sense pèrdua d'auditoria, cobreix XML/QR només després de revalidar els seus productors i workers, gating de notificacions i confirmació d'accés extern UC-080. No elevar cap proposta històrica a decisió aprovada.

**Conclusió:** s'ha consolidat en branca una protecció real de les metadades de documents i una prova; la infraestructura PDF de main és substancial i reutilitzable. UC-055 es manté **PARCIAL**, fins validar dependències i entorn. Aquest document no autoritza merge ni desplegament.

## 6. Revalidació addicional — 16/10/2026 (mateixa PR, sense merge)

**Tall nou:** `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` contra `#921@70aa80c9e9a551c414a4a8ed20be92d7d172ced4`. L'anàlisi GitHub `main...head` mostra branques divergents: 12 commits nous a main i 6 propis a #921 des de la base `6f72def5b5b638e0582733a174190da7717bd9c6`. Els quatre fitxers d'aquesta PR no són modificats per aquests 12 commits (comparació de llistes de fitxers). GitHub va indicar `mergeable=true` a la nova consulta, però això **no substitueix** un gate CI/revisió i no s'ha actualitzat la base ni fusionat res.

**Regressió tornada a executar, en PHP 8.4.24 local (còpia mínima dels blobs exactes):**
- `sif/src/Repository/DocumentRepository.php` de #921, blob `4ed91584544790e5910478507d13dce98da249ac`;
- runner `sif/tests/run-uc055-document-metadata-no-db.php`, blob `c523c466b21f764eae5748d9e03d18ead331d1b0`;
- dependències `src/autoload.php` `90a706911186688d3f4e81cdcd3ef137dddadbd8` i `SifException.php` `666b776e462322f5112b52908a178e9a026cc979`.
- `git hash-object` de cada còpia reproduïda coincideix amb el blob GitHub; `php -l` dels quatre fitxers **PASS**; runner **10/10 PASS, exit 0**, sense BD.
- Control negatiu: substituint **només** el repositori pel blob de main `c16b28fd85c56951eb2358056ba12d0fe7a6e446`, el mateix runner **FAIL esperat, exit 255**, amb `RuntimeException: Unexpected persistence in validation-only test` dins `PDO::prepare()`. Restaurat el blob de #921, **10/10 PASS**. És prova local aïllada de la frontera de metadades, no del worker complet.

**Evidència PDF E2E que s'ha identificat posteriorment a `main`**: `documentacio/05-proves-i-evidencies/2026-10-14-pdf-worker-sql-e2e.json`, SHA de blob `5adee7563e091929fb559fae6ae1ffac64e0063f`, declara una execució amb `git_head=c2d4ecb45e1ccb792bfec2708a0505dce76b59ba`, PHP 8.4.26 i MySQL 8.4.0, en BD sintètica aïllada `sif_test_pdf_qr_20261014`: 8 variants (tFPDF/Dompdf × F1/R1-I/R1-S/F1-MULTI) amb PDF `READY`, job `COMPLETED`, hash dels bytes generats, SQL i reoberts coincident; comprovació òptica independent del QR dins del PDF (34,97 mm); regressió indicada 28 PASS/0 FAIL. **Aquesta és evidència històrica versionada d'un SHA diferent, no una nova execució ni un PASS automàtic sobre aquest head o el main present.** El text anterior «NO EXECUTAT» es referia a la sessió de #921: queda complementat amb aquesta evidència local aliena, no convertit en validació actual de hosting.

**CI a `#921@70aa80c9`:** s'han consultat els runs associats; nou workflows mostren `failure`. Dos jobs mostrejats (`sif-tests` i `php-and-sif-tests`) retornen `steps=[]`; el log del primer no era recuperable (`BlobNotFound`). **FAIL d'Actions / proves CI NO ACREDITADES**, sense evidència per imputar el resultat al codi de UC-055. No s'ha rellançat cap workflow.

**Dependències:** #876 continua `draft/open` sense fusió i modifica `PrivateDocumentStore.php`, no `DocumentRepository.php`. El rebuig de bytes buits en lectura no és part del canvi #921; no duplicar-lo. Continua pendent validació real de descàrrega HMAC/ACL, notificacions, XML/QR com a processos executables, host/custòdia/cron, i proves destructives o de caiguda expressament ajornades. Cap canvi fiscal, configuració, DB, fitxer històric, FTP, flag, merge o desplegament.

**Estat després d'aquesta revalidació:** protecció de metadades **PROVADA LOCALMENT / IMPLEMENTADA NOMÉS EN BRANCA**; infraestructura PDF **INTEGRADA A MAIN**, amb evidència E2E sintètica **datada i no reexecutada aquí**. UC-055 **PARCIAL · NO-GO** fins revisió final i gates independents.

## 7. Extensió de la protecció SQL de metadades (16/10/2026)

**Defecte addicional reproduït (UC055-META-SILENT-SQL):** la forma prèvia `$db->prepare(...)->execute(...)` no comprovava el resultat booleà. Amb PDO en mode no-throw, `execute() === false` podia retornar `ok=true` i un `document_id` obsolet. També s'acceptava `lastInsertId() === false` o `'0'` i es retornava `document_id=0`. No és un error d'AEAT ni prova que el worker complet ho fes en producció; és un defecte de la frontera compartida, identificat amb PDO simulat. `TransactionRunner` fa rollback quan es propaga l'excepció en el recorregut real del worker.

**Correcció publicada dins #921 (sense PR competidora):** `sif/src/Repository/DocumentRepository.php` fa fail-closed amb `SifException::unavailable(...)` codi 503 quan `PDO::prepare` o `PDOStatement::execute` retornen `false`, o quan el nou identificador no és un enter decimal estrictament positiu. No canvia la sentència INSERT, els paràmetres, el hash, la semàntica `READY`, cap migració ni cap fitxer de lectura UC-080. Els `PDOException` continuen propagant-se i provocant el rollback del worker.

**Proves locals executades, PHP 8.4.24, sense connexió BD:**
- Còpia exacta de la font prèvia de #921: blob `4ed91584544790e5910478507d13dce98da249ac`. Prova adversarial per mode: `prepare_false` acaba en `Error`; `execute_false` retorna **fals èxit** amb `ok=true, document_id=123`; `insert_id_false` i `insert_id_zero` retornen **fals èxit** amb `document_id=0`.
- Font corregida: blob `af4d36d675c751989dd3f5363a561974c9bb7dc3`. Els quatre modes adversarials retornen `SifException` 503; cap `ok=true`.
- Runner original de 10 casos ampliat a **14/14 PASS**, blob `746a79eec88221a25ee9a6ec04cd0887feee6ae3`: 9 combinacions PDF/XML/QR × CREATED/READY/ARCHIVED buides, 1 registre vàlid amb hash i paràmetres intactes, 4 errors SQL/ID. `php -l` dels dos PHP modificats, **PASS**. Els SHA són de blobs Git contrastats amb els fitxers exactes executats; no hi ha accés a dades fiscals.
- **NO EXECUTAT:** integració MySQL real, cursa de dos workers, fallada real de connexió en hosting, CI efectiva, PDF/QR E2E al nou SHA i HTTP/SMTP/AEAT. L'evidència PDF sintètica de 14/10 ja versionada al §6 segueix referida al seu commit històric, no al present.

**Dependència i estat:** #876 modifica `PrivateDocumentStore.php` i no s'ha tocat. La #921 continua **DRAFT/NO-GO**, sense rebase, merge, deploy, FTP, flags, SQL o tests destructius. La correcció de no-throw SQL és **implementada en branca, revisada i provada localment**, no integrada a main fins autorització.

## 8. Revalidació de la cua documental i fronteres amb altres PR (16/10/2026)

**Tall de lectura:** `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, PR #921 prèvia `c32e4597276583b9947c1a2481260b0c5a9e851b`. No s'ha fet rebase ni merge. Les instruccions d'`AGENTS.md`, registre i protocol de decisions, la política de PDF transversal, recuperació immutable i QR final continuen aplicables. La fitxa històrica d'UC-055 i l'UML a `documentacio-pendent-validacio/` es conserven: les etiquetes «DISSENY» dels components PDF integrats resten **SUPERADES PER** el codi verificat, no pels gates d'entorn.

### Defecte de frontera (UC055-QUEUE-SILENT-SQL)

`DocumentJobRepository::ensurePending()` llegia la clau idempotent i escrivia `document_job` amb `prepare()->execute()` sense comprovar els `false` que pot retornar PDO configurat en mode no-excepció. En una fallada silenciosa de `execute(INSERT)`, el mètode podia retornar `ok=true`, `status=PENDING` i un ID no relacionat amb un nou job; una consulta idempotent fallida es podia interpretar com «no existeix», i un `lastInsertId()=false/'0'` com ID 0. **No hi ha evidència que això passés al connector SIF productiu**: `ConnectionFactory` estableix explícitament `PDO::ERRMODE_EXCEPTION`. És defensa addicional a la frontera i davant clients/mock PDO no estàndard.

**Correcció no competidora a la mateixa #921:**
- `sif/src/Repository/DocumentJobRepository.php`, main original blob `316e291ae705fe41d8e3e7f832182ef836c2d052`, adaptat al blob `de8cd18c2a8905068e5039a03d4ef43fa055f4dd`.
- La consulta de la clau idempotent exigeix `prepare !== false` i `execute === true`. Si falla, 503 sense continuar cap a INSERT.
- La creació exigeix `prepare !== false` i `execute === true` abans de comunicar `PENDING`. `lastInsertId()` ha de ser decimal estrictament positiu; en cas contrari, 503.
- El `catch PDOException(23000)` manté la resolució del duplicat concurrent consultat de nou, sense generar una segona clau ni rearmar `ERROR`. No canvien les columnes, la política d'idempotència `UUID_FACTURA + DOCUMENT_TYPE + GENERATOR_VERSION`, els jobs existents, `MAX_ATTEMPTS`, les transaccions fiscals o els hash de documents.
- Les excepcions es propaguen al `TransactionRunner` de l'emissió (quan és qui crida el mètode): en aquest contracte, una errada d'encolat durant el commit fiscal provoca rollback, mentre la fallada del PDF ja encolat no torna a emetre factura.

### Evidència i classificació de les proves

**Prova executada localment:** PHP 8.4.24; reproducció **selectiva dels mètodes afectats** de `DocumentJobRepository` amb `UuidGenerator`, `SifException` i falsos `PDO/PDOStatement`; **13/13 PASS** sense BD. Sis injeccions negatives (lookup/INSERT `prepare=false`, `execute=false`, ID `false` o `'0'`), tres positius (alta, reutilització, excepció de duplicat 23000) i quatre validacions d'entrada (tipus, versió, correlació, UUID). `php -l` del mètode reproduït i de la prova local: PASS. Control negatiu en desactivar els guards: FAIL esperat (exit 255, `execute()` sobre `false`); guard restaurat: 13/13 PASS.

**Diferència important:** el runner publicat a `sif/tests/run-uc055-document-queue-no-db.php`, blob `5d20fc090ddbfccb905575ea800c401744580efe`, no s'ha pogut executar aquí contra un **checkout íntegre del blob GitHub**. Cal executar `php -l sif/src/Repository/DocumentJobRepository.php`, `php -l sif/tests/run-uc055-document-queue-no-db.php` i `php sif/tests/run-uc055-document-queue-no-db.php` al checkout de la PR i conservar els resultats reals. La prova local selectiva no s'ha de confondre amb un PASS de la CI ni d'integració MySQL.

**Evidència ja independent, no reexecutada:** el test documental de la §7 es manté en **14/14 PASS** local; l'E2E sintètic PDF/QR del 14/10 a main acredita 8 variants sota el SHA d'aquella execució i no certifica el head actual.

### Rutes, propietat de fitxers i dependències

| Fitxer / responsabilitat | Estat al tall |
| --- | --- |
| `sif/src/Repository/DocumentRepository.php` | **ADAPTAT a #921**: bloqueig de bytes buits, falsos èxits d'INSERT/ID; no a main |
| `sif/src/Repository/DocumentJobRepository.php` | **ADAPTAT a #921**: error idempotent/INSERT en PDO no-throw; nou en aquest lot |
| `sif/tests/run-uc055-document-metadata-no-db.php` | **EN BRANCA**: 14 casos, documentat a §7 |
| `sif/tests/run-uc055-document-queue-no-db.php` | **EN BRANCA**: nou runner de 13 casos; execució íntegra encara pendent |
| `sif/src/Service/FiscalDocumentJobProcessor.php`, `sif/src/Repository/InvoiceDocumentSnapshotRepository.php`, `sif/src/Service/InvoicePdfJobRecoveryService.php` | **JA A MAIN**: processador PDF, snapshot i recuperació; no restaurar codi-drive |
| `sif/src/Service/PrivateDocumentWriter.php` | **NO DUPLICAR #928**, protecció de symlinks abans de mkdir |
| `sif/scripts/run-document-worker.php` i `PrivateDocumentRootGuard.php` | **NO DUPLICAR #977**, arrel de custòdia fora de DocumentRoot |
| `sif/src/Service/PrivateDocumentStore.php` | **NO DUPLICAR #876 / #939**, lectura i fitxers buits |
| `sif/public/api/documents/download.php`, `DocumentDownloadId.php` | **NO DUPLICAR #923**, validació d'ID abans de baixar bytes |
| `intranet/SifInternalDocumentClient.php`, proxy i lectura WEB | **NO DUPLICAR #939**, integració UC-001/007 i portal intern |
| Notificacions UC-049/058 i recuperació operativa | Dependències amb fronts separats; no considerar-les integrades per la presència de codi en una PR |

**Recorregut funcional preservat:** `InvoiceService` → `DocumentJobRepository::ensurePending` dins commit → `run-document-worker.php` (filtre **PDF**) → `FiscalDocumentJobProcessor` → snapshot ALTA → PDF/QR real → `PrivateDocumentWriter` → `factura_documents READY` + `document_job COMPLETED` en una mateixa transacció SQL → lectura per `InvoiceDocumentAccessService` sota UC-080; fallada després de factura: `RETRY` o `ERROR` i incidència, mai segona factura. Efectuar descàrrega o enviament de correu exigeix bytes verificats, permisos/destinatari i gates propis.

**Pendents reals per poder tancar UC-055:** 1) executar els runners **al checkout complet de la PR exacta**, amb CI que registri passos; 2) integrar seqüencialment les PR #928/#977/#876/#923 o les seves successors aprovades, sense arrossegar treball incomplet; 3) provar E2E en MySQL TEST aïllada i host real **només amb autorització explícita**, estat `PENDING -> READY/COMPLETED`, retries, incidents i descàrrega; 4) validar `SIF_DOCUMENT_ROOT`, permisos, cron, PDF final/QR òptic i configuració per entorn; 5) no confondre XML AEAT amb XML de factura al destinatari (frontera UC-036/078) ni habilitar un worker XML/QR sense contracte aprovat. La prova física de caiguda #696 continua expressament ajornada i no s'ha executat.

**Estat:** implementació defensiva **en branca**, però UC **PARCIAL / NO-GO** fins proves d'integració/entorn i autorització separada. Cap merge, migració, FTP, flag, rearmament d'ERROR ni escrits fiscals.

### Gate automatitzat no destructiu

S'ha incorporat també en **#921** `.github/workflows/uc055-document-boundaries.yml`: `pull_request` per a les fonts/repositoris/autoload/proves afectades i `workflow_dispatch`; permisos `contents: read`, `ubuntu-latest`, PHP 8.4, `php -l` dels dos repositoris i dels dos runners i execució dels runners **14 + 13** casos sense cap connexió MySQL, flags o enviament fiscal. Aquesta declaració de workflow **no prova que el runner GitHub l'hagi executat**: cal verificar passos i logs sobre el SHA de capçalera. La CI general d'altres heads retornava `failure` amb jobs sense passos; no es pot explicar com a defecte d'UC-055 sense traça executable.

## 9. Prova de rollback de l'encolat i estat de CI (16/10/2026)

**Ampliació sobre #921:** el runner `sif/tests/run-uc055-document-queue-no-db.php` incorpora ara dues simulacions de `TransactionRunner`: (1) INSERT del job que retorna `false` → excepció 503 → **1 rollback, 0 commits**; (2) INSERT correcte → **1 commit, 0 rollbacks**. La resta dels 13 casos de §8 es conserva intacta. El runner ampliat està publicat amb blob `024cf1cadfca6d02bbc00232a6cab21196f3efc2` i el test segueix sense connexions SQL reals.

**Prova executada localment:** PHP 8.4.24, reconstrucció selectiva dels mètodes afectats i classe `TransactionRunner` equivalent a la inspeccionada; `php -l` i **15/15 PASS** (6 fallades PDO, 3 vies normals/concurrents, 4 validacions negatives, 2 transaccions simulades). No s'ha executat el runner contra els bytes íntegres de `DocumentJobRepository.php` de GitHub ni sobre MySQL. L'absència de test natiu de BD no acredita la visibilitat transaccional ni la concurrència real.

**Workflow de regressió propi en branca:** `.github/workflows/uc055-document-boundaries.yml` (blob `97dd50441bd8c34aace8a78e40b911b76cd2ee55`) activa lint i els dos runners PHP (metadades 14 casos i cua 15 casos) amb PHP 8.4, sense DB. El primer workflow observat al head amb aquesta configuració, run [38895572295](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38895572295), va figurar com a `failure` i el job va retornar **zero passos**. Estat: **CI NO EXECUTADA/NO ACREDITADA**, i no FAIL d'un assert PHP demostrat. No se n'ha modificat cap política de runner, ni s'ha rerun.

**Evidència machine-readable:** [2026-10-16-document-queue-no-db.json](../../05-proves-i-evidencies/UC-055/2026-10-16-document-queue-no-db.json), amb fonts/blobs, abast de cada execució, distinció de CI i gates posteriors. Aquest document actualitza §8 **pel que fa al recompte 15/15**; les 13 comprovacions antigues són antecedent, no una suite diferent ni contradictòria.

**Canals i límits:** la #921 continua limitant-se a repositoris documentals, els seus tests, workflow i dossier. Les PR **#928, #977, #876, #923 i #939** tenen fitxers propis i es mantenen pendents d'integració/verificació coordinada. XML/QR standalone, consulta externa, SMTP, caiguda real i PRE/PROD encara no reben cap GO. Cap merge, desplegament, FTP, migració, SQL, alteració d'original/codi-drive ni activació de flags.

## 10. Comprovació final del contracte de cua (16/10/2026)

**Control negatiu executat addicionalment en reproducció local selectiva (abans dels guards):** `insert_execute_false` retornava `ok=true, document_job_id=8` tot i no confirmar l'INSERT; `lookup_execute_false` feia el mateix tot i no validar l'existència del job; `insert_id_false` i `insert_id_zero` retornaven `ok=true, document_job_id=0`. Després d'aplicar els guards, els quatre casos retornen 503, el test estès de transacció simulada acredita rollback/commit i el runner selectiu local manté **15/15 PASS**. Aquests casos **no** demostren ocurrència en producció ni execució contra MySQL real. Evidència ampliada en [JSON](../../05-proves-i-evidencies/UC-055/2026-10-16-document-queue-no-db.json).

**Dependència #876/#939 reconciliada documentalment:** ambdues PR obertes tenen el mateix blob `e63dc9b99e47132b35905ef5a51bb93eb1bac6f5` per `sif/src/Service/PrivateDocumentStore.php`. La #939 ja conté la correcció de lectura de #876 en aquest fitxer. **No promoure les dues fonts per separat a cegues**, ni duplicar aquesta correcció a #921; escollir i verificar la ruta d'integració de la PR combinada abans d'autoritzar un merge.

**CI del commit que amplia el runner:** workflow [38895788892](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38895788892), `failure` amb `steps=[]` també després de les dues comprovacions de rollback/commit. **Sense execució acreditada de cap pas**; no atribuir-li fallada PHP. El lloc correcte per reexecutar és l'entorn de CI del repositori en recuperar runner disponible, sense alterar dades.

**Resultat:** codi defensiu i proves pures **publicats en PR #921**, sense solapament de runtime amb #928/#977/#876/#923/#939. La UC-055 encara no és verificable funcionalment de cap a cap amb aquesta única PR: les dependències d'integració, validació de versions PDF/QR i entorn continuen obertes. Estats **DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVAT SELECTIVAMENT / CI NO ACREDITADA / NO DESPLEGAT**. NO-GO.

## 11. Proves PHP exactes de la PR (16/10/2026)

**Aquesta revalidació SUPERÀ, exclusivament pel que fa a la fidelitat del codi executat, la limitació de la reproducció selectiva dels apartats 8–10.** Es preserven els seus resultats històrics. El nou contrast utilitza els **fitxers complets**, traslladats byte a byte des de GitHub, amb verificació de `git hash-object` igual al blob de la PR. Referència machine-readable: [2026-10-16-exact-php-runner-evidence.json](../../05-proves-i-evidencies/UC-055/2026-10-16-exact-php-runner-evidence.json).

**Main contrastat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; **PR #921 revisada:** `bbaa761281914289d19f6434ff61c6eef3140190`. Les quatre fonts essencials tenen blobs `DocumentRepository=af4d36d675c751989dd3f5363a561974c9bb7dc3`, `DocumentJobRepository=de8cd18c2a8905068e5039a03d4ef43fa055f4dd`, runner metadata `746a79eec88221a25ee9a6ec04cd0887feee6ae3` i runner cua `024cf1cadfca6d02bbc00232a6cab21196f3efc2`. Les dependències `SifException`, `UuidGenerator`, `TransactionRunner` i `autoload.php` són exactament les versions documentades al JSON.

**Execució local real:** PHP **8.4.24 CLI (Linux)**, **8 fitxers PHP amb `php -l` PASS**, sense connexió MySQL ni secrets. Els runners originals executats des de la seva ruta real dins l'arbre reconstruït d'aquests fitxers:

- `php sif/tests/run-uc055-document-metadata-no-db.php` → **14/14 PASS**, exit 0.
- `php sif/tests/run-uc055-document-queue-no-db.php` → **15/15 PASS**, exit 0, inclòs `TransactionRunner` real amb un PDO simulat.

**Controls negatius executats sobre còpies temporals locals, sense tocar cap font de GitHub:** eliminant només el guard de bytes buits de `DocumentRepository`, el runner falla, exit 255, en intentar `PDO::prepare`; eliminant només el guard de consulta idempotent de `DocumentJobRepository`, el runner falla, exit 255, amb `execute()` sobre `false`. Restaurada la font exacta, ambdós runners passen. Això prova sensibilitat dels tests a dues regressions concretes; no és evidència de fallada MySQL ni d'una execució productiva anterior.

**Classificació actualitzada:** `PASS` de **29/29 comprovacions unitàries sense BD** sobre fonts exactes de PR, `PASS` dels controls negatius (FAIL esperat), `NO EXECUTAT` MySQL/concurrència real, PDF/QR E2E del head actual, HMAC/ACL HTTP, permisos de hosting, SMTP, AEAT i crash #696 expressament ajornat. GitHub Actions continua sense passos recuperables: el `failure` del workflow no equival a un FAIL d'asser­ció PHP observat. La prova PDF E2E sintètica del 14/10 manté validesa només per al SHA propi que declara.

**No altera la regla fiscal ni la capacitat efectiva del hosting.** La #921 continua draft, sense merge ni desplegament; #928/#977/#876/#923/#939 segueixen essent dependències que només es poden qualificar per les seves pròpies PR i tests. UC-055 es manté **PARCIAL / NO-GO de tancament i operació**, encara que els dos reforços del seu repositori ara estiguin comprovats amb font executable íntegra.

## 12. Contracte del productor UC-004 a la cua UC-055, validat amb fonts completes

**Motiu de l'ampliació:** verificar que els guards de `DocumentJobRepository::ensurePending` no trenquen el consumidor real `InvoiceBeforePaymentDocumentQueueService::ensurePdf` d'UC-004. El servei, la interfície, `TransactionRunner`, `DocumentJobRepository`, `SifException`, `UuidGenerator` i `autoload.php` s'han reconstruït en un arbre de prova local a partir dels **blobs complets i exactes** (comprovats amb `git hash-object`, SHA detallats a l'evidència JSON). No s'ha modificat cap font productiva d'UC-004.

**Prova nova publicada a #921:** `sif/tests/run-uc055-invoice-queue-no-db.php`, blob `b31419c23b0b258241b04b82053d743587632dff`, amb PDO sintètic i cinc comprovacions: primer encolat PDF amb versió normalitzada/correlació determinista, replay sense duplicar INSERT ni UUID de job, error de consulta idempotent amb rollback, error d'INSERT amb rollback, i versió de generador buida rebutjada abans d'accedir a BD.

**Execució real local:** PHP 8.4.24 CLI, `php -l` **PASS** i `php sif/tests/run-uc055-invoice-queue-no-db.php` → **5/5 PASS**, exit 0; sense connexió MySQL. Els dos runners anteriors sobre fonts completes es mantenen **14/14** i **15/15 PASS**. Total executat sobre fonts PHP completes reconstituïdes exactes: **34/34 PASS (3 runners)**. Aquesta xifra acredita contractes amb PDO simulat, **no** integració MySQL real, API/worker desplegats o un E2E d'emissió.

El workflow propi `.github/workflows/uc055-document-boundaries.yml` s'ha actualitzat per executar també el runner de productor i fer lint del servei. **No declarar CI PASS** per la mera declaració YAML: el runner GitHub continua pendent d'una execució amb passos reals.

**Evidència estructurada:** [2026-10-16-producer-queue-contract.json](../../05-proves-i-evidencies/UC-055/2026-10-16-producer-queue-contract.json). El control de #696 de caiguda física es manté expressament ajornat. **Integració #921 i dependències #876/#923/#928/#939/#977 pendents d'autorització; cap merge ni desplegament.**

## 13. Revalidació d'identitat i formats 16/10 (tall nou)

**Tall efectiu:** `main@d86dbe48e24dc3156296b071f99cc0354ad4f418`. A main, `sif/src/Repository/DocumentRepository.php` manté el blob `c16b28fd85c56951eb2358056ba12d0fe7a6e446` i `DocumentJobRepository.php` el blob `316e291ae705fe41d8e3e7f832182ef836c2d052`; els guards de la PR #921 **no estan integrats**. La PR #921 manté la base anterior `6f72def5b5b638e0582733a174190da7717bd9c6`. Sense rebase/merge, els anteriors recomptes `ahead/behind` són fotografies, no garantia de mergeabilitat actual.

### Decisió de formats relacionada amb UC-078: aprovada, però en branca

[DEC-UC078-FORMATS-2026-10-16-01](https://github.com/orgmeriemprismacat-del/verifactu/blob/707dba677d75cf4e948f6132f225fab05966f64f/00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md) **ACORDADA per la responsable i versionada a la PR #928**, blob `649e301a66b654441ccfb0fedf39519c268a69d9`. El fitxer de decisió **encara no existeix a main**; el seu estat documental és *acordat en branca*, i no s'ha d'inferir que ja sigui norma integrada per desplegar. Delimita el **document per al destinatari com el PDF fiscal amb el QR integrat**. L'XML continua essent el missatge de transport/registre de l'AEAT. La factura XML independent/Facturae i el PNG QR descarregable per separat **no formen part del lliurament actual acordat**. No es desactiva ni modifica cap fila històrica `document_job` de tipus XML/QR per aquesta decisió, ni es restaura un worker legacy.

**SUPERADA PER DEC-UC078-FORMATS-2026-10-16-01 (en la candidata #928, pendent integració):** l'afirmació dels dossiers inicials «encara cal decidir si XML/QR han de ser documents independents» com a bloqueig de formats per al lliurament aprovat. **No superada:** la necessitat de proves del PDF final, idempotència, integritat, autorització UC-080 i comprovació d'entorn.

### Defecte nou acotat: reutilització de job fiscal incoherent

En la versió anterior `DocumentJobRepository::ensurePending()` retornava el resultat trobat per `IDEMPOTENCY_KEY` sense comparar la identitat fiscal/material de la fila retornada. Un registre danyat o una lectura incoherent podien informar un job aliè com a reutilitzat. La clau criptogràfica correcta fa improbable el problema normalment, però la frontera ha de fallar tancada davant inconsistència: **no hi ha incident real observat en producció**.

**Correcció a la mateixa #921:** `assertMatchingIdempotentJob` comprova `UUID_FACTURA`, `DOCUMENT_TYPE`, `GENERATOR_VERSION`, `IDEMPOTENCY_KEY`, ID positiu i UUID_JOB no buit, abans de `result(..., true)` tant a l'encontre inicial com a la recuperació de `PDOException(23000)`. En cas de discrepància, `SifException::conflict` 409; cap segon job, cap rearmament de `ERROR`, cap bypass del snapshot fiscal. La correlació és traça i **no** part de la identitat idempotent per factura/tipus/versió; conservar-ne el valor original quan es reutilitza. Un job terminal `ERROR` es continua retornant com a tal; no passa a PENDING.

**Blobs nous de #921:** `sif/src/Repository/DocumentJobRepository.php` = `9c986a597b478bb646ffc0f9d7c20c1965a433af`; `sif/tests/run-uc055-document-queue-no-db.php` = `b95874026fafeb1cbb799f530e72dbcfe118111f`. El runner **defineix 23 casos**, els 15 previs, 7 negatives de desajust i 1 positiva de reutilització d'`ERROR`.

**Proves i límits:** revisió estàtica dels dos fitxers GitHub **PASS**; reproducció local *selectiva del cos del guard copiat manualment*, PHP 8.4.24, `php -l` i **8/8 PASS** sobre coincidència/desajustos (no correspon al runner complet del repositori). **NO EXECUTAT en aquest tall:** el runner nou 23/23 amb la classe GitHub exacta, regressió del productor amb el nou blob, CI amb passos, MySQL real, E2E PDF/QR del nou head, storage/HMAC/ACL i SMTP/AEAT. Les **34/34 PASS** anteriors són evidència de l'antic blob, no un nou PASS del head amb el guard d'identitat. Vegeu [l'evidència JSON](../../05-proves-i-evidencies/UC-055/2026-10-16-idempotency-identity.json).

### Frontera entre PR; no duplicar treball

- **#928 (UC-078):** continua oberta i draft. Ja incorpora selecció de la correcció de la **#977 tancada sense merge**, amb `PrivateDocumentWriter`, `run-document-worker.php` i renderer PDF. `#977` deixa de ser dependència **oberta independent**; la integració vigent és la #928. La decisió de formats és a aquesta branca.
- **#876 (UC-007/080):** oberta, correcció de lectura de fitxers buits; **#939 (UC-001)** conté el mateix blob per `PrivateDocumentStore.php`, però abast combinat. Cal coordinar una única via de promoció.
- **#923 (UC-036):** oberta, validació estricta d'ID HTTP de descàrrega. No forma part del repositori de cua i no es duplica.
- **#921 (UC-055):** únic propietari en aquest lot de `DocumentRepository.php`, `DocumentJobRepository.php`, els runners no-DB, workflow propi i dossiers UC-055.

**Estat honrat:** codi addicional implementat **en branca**, proves pures prèvies PASS, nou guard verificat estàticament i localment sobre còpia selectiva. **UC-055 continua PARCIAL/NO-GO** fins a integració autoritzada, proves unitàries exactes sobre el head, concurrència MySQL i validació independent d'entorn. Ni PDF E2E anterior ni decisió en branca impliquen desplegament o conformitat final. Cap merge, FTP, DDL, migració, flags, manipulació de dades ni prova de caiguda #696 ajornada.

## 14. Validació exacta 17/10 i IDs fora de rang

**Nou tall:** `main@1d8538ad50af6da47e3db4f64a36acf041528d50`; PR #921 preexistent `54f59f6efa7dcc4275cb614c9afd4dd1cb41ac1f` (les edicions documentals són posteriors). El codi continua **només a la branca de PR**; la fusió de dependències alienes segueix prohibida en aquest treball.

### Defecte reproduït i correcció implementada

Amb `lastInsertId()='9223372036854775808'` o altres decimals fora de rang, el guard anterior basat en `ctype_digit` i `(int)` acceptava el valor i el saturava a `PHP_INT_MAX`, informant falsament `document_id` o `document_job_id` positiu. La mateixa frontera no havia de donar per vàlides files reutilitzades amb UUID de job malformat, `STATUS` desconegut ni ID no canònic. No s'afirma que això hagués ocorregut en producció.

**Corregit en #921:** `DocumentRepository` i `DocumentJobRepository` validen ara `lastInsertId` amb `FILTER_VALIDATE_INT` i rang mínim positiu, sense pèrdua silenciosa de precisió. `assertMatchingIdempotentJob` comprova també ID representable, UUID amb estructura/variant vàlides i `STATUS` dins del conjunt conegut `PENDING|RETRY|PROCESSING|COMPLETED|ERROR`, a més de la identitat factura/tipus/versió/clau. Una fila inconsistent falla amb 409; la falta de persistència retorna 503. Un `ERROR` terminal verificat es conserva com a terminal; **no es rearma** ni es reemet factura.

**Blobs corregits exactes:** `sif/src/Repository/DocumentRepository.php` = `adfc5aeb00cdbf411e92d5a3b4acccd6dad95928`; `sif/src/Repository/DocumentJobRepository.php` = `315c94c9b6dca04d276b0fba1eebb4ef790d7052`. Runner de metadades `049a211e424cfbe2e384175511a8f13017bae3bd`; runner de cua `766e4bc4d775e2b24a5ef910d2b1ac264f702852`; runner productor `b31419c23b0b258241b04b82053d743587632dff`.

### Proves executades, no extrapolades

**PHP 8.4.24 CLI Linux**, còpia dels fitxers complets de GitHub i dependències exactes, amb `git hash-object` coincident amb els SHA versionats. **11/11 `php -l` PASS**; els tres runners PHP originals executats sobre els blobs nous retornen **15/15 + 29/29 + 5/5 = 49/49 PASS**, exit 0, sense MySQL. Prova complementària d'overflow amb PDO sintètic: **6/6 PASS**, no és un quart runner incorporat a GitHub. Controls negatius amb blobs **anteriors exactes** `af4d36d6...` i `9c986a59...`: amb els runners nous, ambdós surten exit 255 perquè l'overflow es comunica erròniament com a èxit. Restaurats els blobs actuals, 49/49 PASS.

**Evidència machine-readable:** [2026-10-17-exact-php-49-pass.json](../../05-proves-i-evidencies/UC-055/2026-10-17-exact-php-49-pass.json). Aquesta revalidació **SUPERÀ PER EXECUCIÓ** les notes anteriors que marcaven el runner de 23 casos com a NO EXECUTAT. No elimina els límits de MySQL/CI/entorn; els PASS de versions anteriors es conserven com a històric i no es recompten doble.

**NO EXECUTAT:** MySQL8 real (sense controlador PDO MySQL en aquest runtime), locks simultanis, worker PDF íntegre amb la composició de PRs pendents, HTTP/HMAC/ACL de descàrrega, permisos i cron al hosting, SMTP, AEAT i escaneig òptic nou al head final. **Crash físic #696 expressament ajornat**. Les execucions d'Actions amb `failure` i cap pas registrat són CI **NO ACREDITADA**, no un FAIL de test PHP observat.

### Fronteres de consolidació, sense duplicació

- **#921:** validació/encolat documental, metadades, 3 runners i CI pròpia; codi completat i provat localment en aquest abast, però **no integrat a main**.
- **#928:** PDF+QR, validació del renderer, storage privat i worker; absorbeix la font #977 tancada sense merge. És front propi, encara no integrat al tall.
- **#876/#939:** lectura privada i proxy/intranet; la comprovació de bytes buits a `PrivateDocumentStore` té la mateixa font en ambdues candidates. No portar-la dos cops.
- **#923:** ID de descàrrega i frontera HTTP.
- **DEC-UC078-FORMATS-2026-10-16-01:** PDF amb QR per al destinatari, XML de registres AEAT; decisió aprovada i documentada **a la #928**, no publicada a main. Factura XML separada i QR PNG standalone **fora de l'abast actual aprovat**.

**Criteri de tancament del desenvolupament propi de #921:** dos repositoris publicats a la PR, regressions pures PASS sobre blobs exactes i traça completada. **Criteri de tancament global UC-055 encara NO SUPERAT:** integració de fronts amb autorització separada, CI real amb passos, E2E d'entorn i permisos. Cap merge, desplegament, FTP, SQL, migració ni activació de flags en aquest treball.
