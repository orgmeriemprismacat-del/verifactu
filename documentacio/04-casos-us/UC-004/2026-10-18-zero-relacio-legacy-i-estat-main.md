# UC-004 — Revalidació 18/10/2026: absència de relació legacy i portes reals

## Baseline, origen i límits

- Repo `orgmeriemprismacat-del/verifactu`, `main@6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6` (arbre `12d4ac73647e21b230ab4ae82378598b09144f55`).
- Preflight de blobs: assembler `4d99829612c3f51a4b8e613694be99ece15d1fd8`; test `1f59e1c8b9ac812681ea64896c298ccddc87bc53`; README `9e1c6f27f4f640642ae0f691b9f68876e89b357c`.
- Instruccions: `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`; `00-control/01-governanca/registre-decisions.md` i `PROTOCOL-DECISIONS-2026-10-11.md`.
- Regla de precisió monetària `DEC-SIF-2026-10-12` integrada; la decisió `DEC-UC001-INSC-FACTREL-2026-10-18-01` ha estat confirmada expressament i documentada a **#939 OPEN/DRAFT**, no a main. No modificar la decisió ni el registre propietaris de #939; aquesta PR n'és dependent documental.
- Original: `original/intranet/ajax/alumnes/generaFacturaElectronica_Factures.php@350ab3d75e2e81d22ee228fb47c5b44b65783d77` — writer fiscal antic, **substituït, no promoure**.
- Drive: `codi-drive/intranet-actual/ajax/alumnes/generaFacturaElectronica_Factures.php@2367046254fcd9049928264056094cf62b3b6c8a` — tombstone 410, **adaptat i ja consolidat** a `intranet/ajax/alumnes/generaFacturaElectronica_Factures.php@1c8f0754fd43758623cba1c7c53ff522844f22b7`.
- No s'ha escrit ni a `original/` ni a `codi-drive/`. Aquest tall no és inspecció de desplegament real, ni una certificació d'operativa.

## Defecte confirmat sobre el codi, correcció i invariant

`InvoiceBeforePaymentSelectionRepository::loadByIds()` llegeix expressament `inscripcions.FACTURA_RELACIONADA` de WEB. El codi de `InvoiceBeforePaymentServerPayloadAssembler::buildInput()` en main considera qualsevol valor no NULL i no buit una factura relacionada i retorna **409**, també amb `0` i `'0'`. El valor zero és, per la regla aprovada i per la semàntica històrica, un marcador legítim d'absència de relació legacy. Aquest és un **defecte del guard de l'assembler** independentment que l'endpoint HTTP estigui avui deshabilitat.

Canvi delimitat: acceptar `NULL`, cadena buida, zero numèric o `'0'` i conservar el 409 per `123`, `'123'`, `'00'`, `'-7'` i `'abc'`. Només significa «no hi ha factura *relacionada al camp històric*». No permet ometre `PAGAMENT`, `InvoiceBeforePaymentCommandService::assertPreviewCoverageAvailable()`, el reread del confirm, `InvoiceService` ni les barreres de l'UC-069. Un pagament SIF posterior pot existir encara que aquest camp sigui zero: la consulta autoritativa fiscal/claims segueix sent necessària i no s'acredita aquí com a comprovació universal de tots els canals.

La regressió s'afegeix al runner existent `php sif/tests/run-uc004-money-precision-no-db.php`, amb un mètode nou que comprova els quatre marcadors vàlids, cinc no vàlids, imports i absència del bloc `payment`. El comportament previ amb `0` i `'0'` és reproduïble per lectura de la condició anterior; **no es presenta com a prova PHP executada**.

## Recorregut i errors

1. `intranet/alumnes-genera-factura-abans-pagar.php` i `intranet/ajax/alumnes/sifFacturaAbansPagar.php`: 503 incondicional davant el codi preparat; JS de selecció/preview/confirm i client intern signat no acrediten runtime operatiu.
2. `POST sif/public/api/factures/before-payment.php`: al baseline també retorna 503 de l'UC-069 **abans** d'autoload/autenticació, BD o emissió. El cos posterior té autenticació HMAC, validació estricta, resolució de rol/scope i servei UC-004; no activar-lo amb aquesta correcció.
3. Quan es reautoritzi el flux en un lliurament separat: selecció read-only WEB + receptor INTRANET, assemble amb totals precisos i relacions `INSCRIPCIO/ORIGIN`, preview amb fingerprint, comprovació de claims, confirm amb relectura i acceptació fiscal explícita.
4. `InvoiceBeforePaymentService` exigeix gate/registre d'acceptació fiscal UC-069; `InvoiceService` escriu factura F1, línies, relacions, seqüència/hash/AEAT i coverage sota les seves transaccions, amb auditoria. La factura abans de cobrar no registra `payment` inicial.
5. Job documental PDF idempotent, consulta d'estat i descàrrega signada per UUID amb ACL/FULL i custòdia privada. `before-payment-document.php` i les entrades P06 continuen 503; error després de commit de factura no permet crear una altra ALTA. Cobrament posterior: UC-002/003/014, mateix UUID i `registerPayment`/assignació, encara no acreditat E2E.
6. Errors previstos: 422 dades/precisió invàlides; 401/403 autenticació/rol; 409 pagat, relació positiva, cobertura, replay amb canvis o fingerprint desfasat; 503 release gates. Timeout o error documental implica consulta/reintent de la mateixa clau, mai nova factura sense conciliació.
7. Notificacions: event operacional/worker/outbox són dependències; cap correu UC-004 lliurat acreditat. BD física, AEAT real, storage, ACL, HTTP, concurrència i PRE/PROD continuen no verificats.

## Matriu de procedència / propietat

| Peça | Classificació respecte de main | Acció aquí |
|---|---|---|
| Assembler `sif/src/Service/InvoiceBeforePaymentServerPayloadAssembler.php` | Ja consolidat; defecte delimitat | **Adaptat** sense revertir precisió monetària #871 |
| `sif/tests/Unit/InvoiceBeforePaymentServerPayloadAssemblerMoneyTest.php` | Ja consolidat | **Ampliat** amb cas zero/absent i negatius |
| `InvoiceBeforePaymentSelectionRepository`, preparació, command i guard de coverage | Consolidats | Preservats, cap bypass |
| `InvoiceService`, fiscal confirmation, `before-payment.php` | Integrats parcialment; #944 i #852 porten altres correccions | **No tocar**, propietat aliena |
| Intranet UI/JS/AJAX, client HMAC i API PDF P06 | Codi integrat #822, gates 503; la #944 toca V2 | **Ja consolidats però inactius; cap activació** |
| Tombstone 410 i original | Adaptat a main / original substituït | Cap writer legacy restaurat |
| #166/#221 històrics, #709/#736 | Deltes històrics pendents de classificació completa | **Pendent de determinar** per fitxer fora d'aquest lot; no copiar els snapshots |
| Dossier UC-004 i README | Vigència de baseline antiga | Addenda revalidada, històric preservat |

## Estat de proves i seguiment

**Revisió estàtica:** identificació de la condició main que rebutja zero, comparació amb la decisió aprovada (en #939), verificació del contracte i de les rutes/estats de PR #70/#111/#584/#822/#871 (MERGED), #944 i #939 (OPEN/DRAFT). Canvi petit i regressió publicada a la candidata; comparació de SHA i diff de PR necessaris després de publicar.

**Proves PHP noves:** NO EXECUTADES en aquesta auditoria si no consta una invocació PHP nativa sobre exactament els nous blobs. Els resultats 13/13, 2/2 i 2/2 publicats a #871 són **històrics de la seva versió**, no PASS del nou HEAD. `php -l`, unit runner, full SIF suite, HTTP, HMAC, MySQL, concurrència, PDF/QR, AEAT, Redsys, SMTP i navegadors: no atribuir cap resultat sense execució. **PDF crash expressament AJORNAT**, no executar al DEV compartit.

**Pendents de codi/dependències:** habilitació de manera autoritzada del flux UC-069 (#944), completar dependències de sessió/UI, claim intercanal i conciliació del cobrament posterior, adaptacions UC-014/002/003 i validació de tipologia fiscal E1 abans de qualsevol GO. #939 és el front propietari del registre de la decisió zero/absència; no duplicar-lo.

**Posteriors d'entorn:** revisar esquemes i migració coverage en còpia controlada MySQL 8, dades legacy/referències i imports, HMAC/scope/rols, confirmació fiscal, documents privats i recuperació, dues peticions concurrents, cobrament sobre mateix UUID, permisos, configuració DEV/TEST/PRE i evidència de SHA desplegat. Cap merge, DDL, FTP, flag o emissió real en aquest lot.

**Estats independents:** DOCUMENTAT en PR; IMPLEMENTAT en PR si Git confirma commit; PROVAT nativament NO; VERIFICAT entorn NO; DESPLEGAT NO. **UC-004 continua PARCIAL / NO-GO**.

## Segona passada 18/10 — identificadors d'origen i reconciliació amb main

Main avançat a `f6bb6fc926494f4ce4bb77bff9c37a749f186116` (tree `cf32ddb95aff3e079f23139315ecb53f4286c588`, +23 commits respecte del tall inicial). No hi ha diferència sobre els quatre paths del lot en aquests commits. Les primeres dues revisions de la branca queden preservades per SHA Git, però la candidata actual s'ha reconstruït selectivament sobre el nou main per no arrossegar altres fronts.

A la lectura exacta de `InvoiceBeforePaymentServerPayloadAssembler` s'han detectat conversions no estrictes d'identificadors font:

- `positiveInt()` admetia `'11.9'`, `'1e2'`, valors booleans i cadenes massa grans per conversió `(int)`, amb risc de construir `INSCRIPCIO/ORIGIN` errònia.
- `IDPAG` feia `is_numeric` i `(int)`, de forma que `'71.8'` podia acabar com `71`, i un identificador malformat es podia ometre en silenci. El canvi distingeix absent `NULL/' '/0` (sense considerar espai en blanc com a absent en les dades originals: només `''`) de present invàlid (422).
- `ANY`, `MES` numèric i `fiscal_year` empraven casts permissius. Ara es verifiquen enters decimals en rang abans de produir el snapshot. Els codis de mes no numèrics legacy continuen literalment.
- No es toca el comportament `FACTURA_RELACIONADA` d'altres serveis ni la política fiscal; és una validació de procedència, no una nova decisió de negoci.

Quatre proves de regressió noves al mateix `InvoiceBeforePaymentServerPayloadAssemblerMoneyTest` comproven variacions invàlides, valors absent-vàlids i compatibilitat amb enters decimals i codis de mes especials. Aquestes proves són **codi publicat**; no declarar PASS de runner sense execució real. El grup documental P06, UC-069 i el cobrament posterior continuen propietat dels fronts respectius.


**Reconciliació de publicació:** a `main@59e0ef56ade92a3cc46469a287441e8de6736ce9` els commits nous no alteren els quatre paths de la PR; el commit de la candidata reusa els blobs revisats i no arrossega canvis alienes. La base del primer contrast històric roman documentada més amunt.

## Tercera passada — normalització de la consulta WEB sense aliasing

La font `InvoiceBeforePaymentSelectionRepository.php@94ac88033ede44567d1deed0c78e55812f087fc0` havia mantingut un cast permissiu en el SELECT, anterior al guard de l'assembler. Es canvia selectivament la funció pura `normaliseIds` i la verificació de cada fila `ID`, sense tocar `InvoiceBeforePaymentLegacyPreparationService` (propietat compartida #944), migracions ni facturació. El mateix valor `'00011'` segueix resolent ID 11, però `'999999999999999999999999'`, científics, decimals, negatives i booleans no poden saturar una clau `(int)`. Test unitari de 4 mètodes registrat al descobriment habitual, runner no-DB nou. Sense MySQL real no es pot certificar la integritat històrica del JOIN `inscripcions`/ `curs`.

## Execució PHP real acotada — selector WEB (18/10/2026)

**PASS 4/4**, PHP CLI **8.4.24**, prova real `sif/tests/run-uc004-selection-id-no-db.php` executada amb els blobs de GitHub exactes del repositori, confirmats amb `git hash-object` (**5/5 coincideixen**), i **lint 5/5 PASS**. Es va emprar exclusivament un `autoload.php` local mínim al directori temporal; **no** és un checkout complet de l'aplicació ni una execució del runner monetari de l'assembler. [Evidència estructurada](../../05-proves-i-evidencies/UC-004/2026-10-18-selection-id-exact-4pass.json).

Els 4 mètodes cobreixen text decimal legacy amb zeros inicials, overflow i tipus invàlids previs al SELECT, alias/repetició de matrícules, i ID de la fila retornada. La prova no toca base de dades, HTTP, acceptació fiscal, claus ni fitxers reals. MySQL/E2E/entorns i crash PDF expressament ajornats continuen com a **NO EXECUTATS**. Aquesta evidència acredita només aquest sublot.

## Quarta passada — exactitud de marcadors i límit de selecció (18/10)

La lectura de l'assembler al blob anterior `52980a2f14af21be4bb555d20227ae1a760803ea` ha revelat que aplicar `trim()` sobre `FACTURA_RELACIONADA` assimilava `' '` a `''`, una representació que **no és** part dels quatre marcadors aprovats a #939. L'assembler ara només accepta per absència de relació legacy els valors tipats `NULL`, `''`, `0` enter i `'0'` cadena; les cadenes d'espais, els booleans, `[]` i els formats numèrics diferents són 409. La prova original `testZeroAndEmptyLegacyInvoiceMarkersMeanNoRelatedInvoice` incorpora aquests negatius. No s'infereix absència de factura o pagament SIF ni es relaxa el guard fiscal.

La ruta interna del selector `InvoiceBeforePaymentSelectionRepository::normaliseIds` no imposava encara el màxim de 200 inscripcions que exigeix `InvoiceBeforePaymentHttpInputValidator`. S'afegeix el mateix límit a la frontera del repositori abans del SELECT, amb prova negativa per 201 i positiva per 200; sense modificar l'SQL ni ampliar permisos. És una consistència de contracte existent, no una nova quota comercial.

**Pendent d'execució:** PHP natiu dels runners sobre aquest nou HEAD, suite amb MySQL, HTTP HMAC, concurrència, PDF i cobrament; cap GO operacional ni modificació d'entorn. Les evidències PASS datades del selector corresponen als blobs anteriors, no a aquesta modificació.

## Cinquena passada — mes d'edició sense coacció de tipus

El control `month()` de l'assembler encara convertia `MES=true` en l'etiqueta `'1'` i `MES=[]` en una cadena a través de `(string)`, perquè la branca de codis textuals no restringia el tipus. L'assembler només accepta ara `int` o `string` com a valors d'origen WEB, mantenint els codis alfanumèrics i mesos numèrics ja admesos, i 422 per `null`, booleans, floats, arrays i objectes. La mateixa unitària existent inclou els casos negatius. No hi ha DDL, PDF, AEAT, modificació de pagament ni activació de rutes.

## Sisena passada — integritat d'identificadors al claim fiscal UC-004

El repositori de cobertura `InvoiceBeforePaymentCoverageRepository.php@fd530d7a0d6fbf72572cdd23ee87e4f3d96f83cd` era ja a main, però `inscriptionOrigins()` convertia strings numèrics a `(int)` sense comprovar desbordament. Això podia fer que un identificador malformat es convertís en un `SOURCE_ID` diferent abans del `INSERT` de `invoice_before_payment_coverage` o del `SELECT` de consulta de claims. La correcció valida el decimal original contra el rang de `PHP_INT_MAX` i rebutja ID zero, float, booleà, científica i altres formats no canònics amb 422. Manté les representacions històriques positives amb zeros inicials normalitzades i l'ordre original de relacions.

També rebutja un segon origen `INSCRIPCIO` amb el mateix ID normalitzat dins de la mateixa petició, en lloc de dependre que l'índex UNIQUE de la BD produeixi una excepció més tard. No canvia `claim()`, `findClaims()`, SQL, locks, taules, titularitat ni criteri fiscal; és una prevalidació del conjunt d'orígens abans de qualsevol DML. Cap fitxer del front #944/UC069 no és modificat.

Nou test unitari `sif/tests/Unit/InvoiceBeforePaymentCoverageRepositoryIdTest.php` amb quatre mètodes i runner sense BD `sif/tests/run-uc004-coverage-id-no-db.php`. Proves natives completes i integració MySQL **NO EXECUTADES** en publicar aquest increment, llevat d'evidència posterior explícita. La protecció no equival a claim transversal per altres UC ni a validació de concurrència o d'entorn.

## Evidència real PHP del guard de coverage (18/10/2026)

**PASS 4/4** mètodes de `sif/tests/run-uc004-coverage-id-no-db.php` amb PHP CLI 8.4.24, runner executat en directori descartable, i **5/5 hashes de blobs Git exactes** (repositori de coverage, test, runner, `SifException`, `Assert`). Els cinc fitxers passen també `php -l`. Única dependència substituïda per fixture: un autoloader PSR-4 mínim local perquè no es disposava del checkout íntegre del repo. **Evidència estructurada:** [2026-10-18-coverage-id-exact-4pass.json](../../05-proves-i-evidencies/UC-004/2026-10-18-coverage-id-exact-4pass.json).

Aquesta prova cobreix únicament normalització/validació de les relacions d'origen abans de consultar/inserir claims. **MySQL real, concurrència, escriptura transaccional, HTTP, AEAT, PHP global, PDF, Redsys, correus, entorns i PDF crash continuen NO EXECUTATS**. No s'ha emès cap factura.

## Reconciliació amb main@f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc — octubre 2026

Reconstrucció selectiva de la candidata sobre `main@f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc` després de verificar que els cinc paths modificats no havien canviat des de la base original `59e0ef56ade92a3cc46469a287441e8de6736ce9` i que els set paths nous continuaven absents. Es preserven els SHA de tots els commits anteriors de la PR com a històric; no s'arrosseguen canvis d'altres fronts. Les proves PHP de coverage 4/4 documenten blobs de codi que són exactament els mateixos en aquest rebase. No hi ha evidència nova d'entorn ni autorització de merge.

## Selector 200 inscripcions — execució PHP exacta (18/10/2026)

Després d'introduir el límit intern de 200, s'ha repetit **realment** el runner de selector `php sif/tests/run-uc004-selection-id-no-db.php` amb PHP 8.4.24: **4/4 PASS, 0 FAIL**, **5/5 blobs Git exactes**, **5/5 `php -l` PASS**. Dins `testRejectsMalformedAndOverflowedSelectionBeforeSql` s'ha comprovat expressament que 201 IDs fallen 422 i 200 IDs vàlids són acceptats. S'ha executat en carpeta descartable amb només un autoloader local mínim per suplir el checkout complet. [Evidència](../../05-proves-i-evidencies/UC-004/2026-10-18-selection-id-200-exact-4pass.json). No hi ha cap DB ni HTTP d'entorn; la suite fiscal completa i el runner de l'assembler continuen NO EXECUTATS.

## Prova executada del runner complet de l'assembler (18/10/2026)

**PASS 18/18**, PHP 8.4.24 CLI amb `php sif/tests/run-uc004-money-precision-no-db.php`, reconstruit sobre **6/6 blobs Git exactes** (assembler, parser de diners, unitària, runner, excepció i Assert), amb **6/6 `php -l` PASS**. L'única peça substituïda és l'autoloader per una fixture PSR-4 local al directori temporal. [Evidència detallada](../../05-proves-i-evidencies/UC-004/2026-10-18-assembler-exact-18pass.json).

Els 18 mètodes cobreixen imports i cèntims, no arrodonir, absència/positivitat del pagament, classificació F1/E1 inalterada, idempotency key estable, relacions originals, quatre marcadors legítims, rebutjos de whitespace/inputs malformats, identificadors d'inscripció/IDPAG/any/entitat i mesos tipats. Juntament amb els **4/4 PASS** dels runners exactes de selector i coverage, hi ha **26/26 PASS** d'unitats focalitzades sobre els blobs actuals. **NO** implica que s'hagi executat el `sif/tests/run-tests.php` integral ni MySQL/HTTP/E2E o cap entorn. Cap migració/merge/desplegament.

## Revalidació 18/10 — integritat PDO silenciós del claim UC-004

A `main@72f26c10384dd79ba25aebb4b1a819aaa8b26ae0`, `InvoiceBeforePaymentCoverageRepository` continuava sense comprovar el retorn de `PDOStatement::execute()` en escriure `invoice_before_payment_coverage`: amb `PDO::ERRMODE_SILENT` es podia continuar sense acreditar l'INSERT. `findClaims()` transformava també `fetchAll()=false` en `[]`, simulant absència de coverage. No és cap incidència productiva acreditada.

La candidata comprova `prepare`, `execute` i `fetchAll` i retorna 503 genèric fail-closed quan manca evidència d'èxit. La consulta legítimament buida conserva `[]`; `FOR UPDATE` no canvia. Si falla el segon origen al `claim()`, propaga excepció perquè el **caller** pugui revertir la seva transacció. No es canvia la numeració, el model, els locks ni el contracte fiscal.

Nou test `sif/tests/Unit/InvoiceBeforePaymentCoveragePdoFailureTest.php`, amb doubles `PDO` i `PDOStatement` sense drivers, i runner `sif/tests/run-uc004-coverage-pdo-no-db.php`: set proves de prepare/execute/fetchAll, SELECT buit, `FOR UPDATE`, segon INSERT fallit i dos claims correctes. Validació MySQL real i concurrència pendents.

**Governança actualitzada:** #939 ja fusionada a `main` (merge `185da4b8fea1d680ebc603ff665e6b5c47ddecc5`). `DEC-UC001-INSC-FACTREL-2026-10-18-01` i `DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02` canòniques. La #944 segueix sense merge, propietària d'UC-069 i dels 503. **SUPERADA PARCIALMENT** la indicació històrica de #939 només en branca; conservem les fotografies antigues.

## Evidència de regressió PDO real (18/10/2026)

**PASS 7/7** amb PHP CLI 8.4.24, sobre els **cinc fitxers exactes de GitHub** reconstruïts en directori local temporal: `git hash-object` coincideix amb els cinc SHA enregistrats; **5/5 `php -l` PASS**. Només s'ha substituït `sif/src/autoload.php` per una fixture mínima local; no hi ha drivers de PDO instal·lats ni BD. El runner exacte és `php sif/tests/run-uc004-coverage-pdo-no-db.php`. Vegeu [evidència JSON](../../05-proves-i-evidencies/UC-004/2026-10-18-coverage-pdo-exact-7pass.json).

Els set mètodes proven prepare false, execute false, fetchAll false, SELECT buit legítim amb `FOR UPDATE`, fallada d'escriptura, segon origin fallit i dues escriptures sintèticament exitoses. L'execució **no** acredita transacció/rollback real, locks MySQL o pas d'InvoiceService; tot això continua pendent d'integració i entorn. No s'ha desactivat cap gate ni executat cap emissió fiscal.

## Rebase selectiu de 18/10 — main@ad46034fa540eb50013149d2db46b833623e7eac

Es reconstrueix el lot sobre un commit pare únic `main@ad46034fa540eb50013149d2db46b833623e7eac` després de comparar `main@f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc` amb el nou main: 75 commits avançats, **cap ruta solapada** amb els 17 paths d'aquesta candidata. Codi i runners del lot es preserven byte a byte (només nova addenda del dossier); les evidències nadiues es refereixen als mateixos blobs exactes. Decisions UC001 de #939 ja integrades a main; #944 continua no fusionada. Cap prova MySQL/HTTP ni autorització de desplegament o merge.

## Reexecució 18/10 després de rebase — coverage conjunt sobre el mateix blob

Al HEAD de rebase `802ca52da073b30f54cae63cbc331ee95306017c`, el repositori de coverage té el blob exacte `626465619a99e0cb5bd96f509ee42013b176262a`. S'han executat **els dos runners exactes** sobre aquest blob: origen/ID **4/4 PASS** i PDO silenciós **7/7 PASS**; **11/11 PASS**, **7/7 hashes Git** i lint de set fitxers sense errors amb PHP 8.4.24 CLI. [Resultat estructurat](../../05-proves-i-evidencies/UC-004/2026-10-18-coverage-combined-exact-11pass.json). L'autoloader és l'única fixture local; no hi ha MySQL instal·lat, no s'ha provat rollback real ni la resta d'entorn.
