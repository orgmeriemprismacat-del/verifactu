# UC-020/020a–d — continuació executable en fronts propietaris (24/10/2026)

**Tall** `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`, sense merge. Aquest document és un índex d'implementacions **publicades a les PR propietàries**, no una promoció duplicada dels seus fitxers ni un certificat E2E.

## Desenvolupament publicat en aquest pas

### #963 — UC020a, preview identificatiu amb POST

- Branca `fix/uc020-ap-fallback-preview-20261016`.
- `web/ajax/calcularPreu.php` blob `783f1ecc973e46a83a5578f93ea26fb9bf6a7066`: POST amb `$_POST`, política no-cache i referrer privat; GET llegat temporalment acceptat. Conserve els controls de fallada 503 establerts.
- `web/js1619773569/mostrarInscripcions.min.js` blob `b97002a9f29517ee120c0de14da9273975af2beb`: petició de preu mantinguda envia `doc` al body POST, no a la URL.
- Test d'endpoint PHP `uc020_preview_error_http_503_offline.php` blob `967f0f6b412baef51d1d1fa56689be9f9f8e6b78`: **60 escenaris preparats, NO EXECUTATS nativament** en aquest pas.
- Prova estructural `uc020_preview_post_privacy_contract_test.cjs` blob `5b15da0c5733d0b43ea32680e556e123c15124ec`: **10/10 PASS V8** amb `fs/path/assert` simulats sobre blobs exactes de GitHub.
- [Dossier propi](https://github.com/orgmeriemprismacat-del/verifactu/blob/fix/uc020-ap-fallback-preview-20261016/documentacio/04-casos-us/UC-020/2026-10-24-preview-post-compat-legacy-get.md).
- **Barrera important:** no promocionar literalment el JS de #963 sobre `main`: branca amb ancestry antiga i #973 comparteix consumidor. Cal recompondre els canvis mínims del client amb la font main del dia, inventariar consumidors GET i validar HTTP abans de retirar compatibilitat.

### #973 — UC020b, reconfirmació PDO sense falses denegacions

- Branca `audit/uc020b-sensitive-invoice-projection-20261016`.
- `sif/src/Service/SensitiveDiscountProjectionReconfirmation.php` blob `af2760b85ea53838cd3a383a074db6dcc7a110e3`: `execute=false` en lectura/UPDATE i `fetchAll=false` -> `SifException::unavailable` (503), sense convertir fallades en CAS 409 o manca de dret.
- FakePDO amb regressió explícita de 503+rollback `run-uc020b-projection-reconfirmation-fakepdo.php` blob `1694ea08322a30c96b0b803c45505d84f2ae18e4`: **NO EXECUTAT nativament** en aquest pas.
- Prova estructural additiva `uc020b_reconfirmation_pdo_failclosed_source.test.cjs` blob `5e7a50f42f5bc6a47ca44f8734d4d20e3e84eb86`: **9/9 PASS V8** amb dependències Node simulades i codi PHP exacte de GitHub.
- [Dossier propi](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc020b-sensitive-invoice-projection-20261016/documentacio/04-casos-us/UC-020b/49-reconfirmacio-pdo-false-failclosed-2026-10-24.md).
- **Barrera funcional:** política/categories d'elegibilitat 5–8, permisos, retenció de justificants, proveïdor privat de consentiment i tanca de cobrament transversal continuen pendents. No activar endpoint ni migracions. La feina executada és codi segur parcial de 020b, no completar el cas d'ús.

## Codi ja a main i codi que encara no hi és

- UC020a #1013 integrada: nucli CJ/AP i guard POST de checkout, amb #963 complementari encara en branca.
- UC020c/d #1097 integrada: ACUM1 sobre net, ACUM0 substitució, tipus 15 condicionat, claim i snapshots WEB/lector fiscal SIF. No recuperar en bloc #978/#1052 ni reobrir contractes ja resolts.
- AP SIF #1162 encara en branca (`ab24e5f562f67dbe6c013a5274e5ac973a4ee37c`), amb paritat SQL `GENERAT=1` i controls de pagament/DB; historial WEB #1156 encara en branca (`40fe71871cedb464420f401a070f0c220a5cabc1`). El desajust AP a main continua existint mentre no s'integrin.
- UC020b #973 encara DRAFT (codi de pantalla i operació pendents de validació funcional/fiscal i reconciliació amb main).
- 020c/#1089 i d/#1137 contenen proves/UML addicionals en branca; revalidar selectivament els deltes per SHA, no donar-los per integrats.

## Proves pendents i tancament de codi

La consolidació de desenvolupament de les cinc variants exigeix revisió selectiva sobre `main` vigent, resoldre els conflictes de consumidor #963/#973, aclarir les decisions pendents 020b i aplicar només les peces propietàries necessàries. **No confondre-ho amb proves d'entorn ajornades**, que són MySQL/InnoDB dues sessions, grants/DDL, HTTP/CSRF, SOAP extern, SMTP sink, Redsys sandbox, PAY/SIF, fiscal/PDF/QR/AEAT i DEV/PRE.

**No s'ha fet merge, DDL, FTP, activació de flags, desplegament ni prova amb dades personals reals.**

## Segona continuació 24/10 — reconciliació de codi i robustesa SIF

Aquest tall substitueix parcialment la primera fotografia del mateix 24/10 en relació amb el JS de #963 i els serveis de journal/finalizer d'#973.

**#963 (UC020a/c/d):** sobre `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`, el JS canònic ara conté dues crides de preview personal (normal i ACUM1); totes dues passades a POST en la mateixa PR propietària, sense pèrdua de la lògica de promocions de #1097, ni reintroducció del formulari legacy. Nou blob JS `6b6a60aefa9e1c0db1365992210ebfc18b36653c`. El `PriceGuard` de branca passa a ser igual a main `a93838b21c45f6adc4bb965477bf85d80811e935`. Test de privadesa ampliat: **17/17 PASS V8**. Contrast de fallback AP amb fonts main i dues crides POST: **20/20 PASS V8**. JS/HTTP real i inventari complet de consumidors GET segueixen pendents.

**#973 (UC020b):** després de l'enduriment de `SensitiveDiscountProjectionReconfirmation` (dossier 49), s'han corregit també:
- `SensitiveDiscountProjectionJournal.php@9278453b1967be9eef8d4f329759eada92224931`: `execute(false)` SELECT/INSERT i `fetchAll(false)` són indisponibilitat 503 + rollback, no absència d'una REVIEW. Test estructural nou 10/10 PASS V8; FakePDO ampliat, **PHP NO EXECUTAT**.
- `SensitiveDiscountProjectionFinalizer.php@0dca46f7ca777ad3195a51425f775ffe69c1cf6a`: `fetchAll(false)` i `PDOException` de `fetch/fetchAll` es qualifiquen tècnicament com 503, sense marcar REVIEW/PRICE_PROJECTION com a DONE. Test estructural 11/11 PASS V8; FakePDO amb fallades de lectura versionat, **PHP NO EXECUTAT**.
- Dossiers propietaris `documentacio/04-casos-us/UC-020b/50-journal-silent-pdo-failclosed-2026-10-24.md` i `51-finalitzacio-fetch-failclosed-2026-10-24.md`.

**No-confusió d'estats:** el desenvolupament del circuit 020b encara no es pot declarar complet perquè la configuració privada del proveïdor de política/consentiment, els rols/grants, la retenció i la prova del payment fence depenen de decisions o verificacions que no es poden substituir per defaults permissius. Els flags i els endpoints continuen OFF.

**Proves reals separades:** V8 sobre fonts GitHub exactes amb imports simulats != Node natiu checkout; els PHP FakePDO nous no han executat encara la suite sobre el checkout, i no hi ha cap evidència MySQL/HTTP/Redsys/PAY/SIF/AEAT. Cap merge, DDL, FTP, flags, deploy ni dada personal real.

## Contrast de composició de consumidors #963 + #973 (24/10, sense escriure runtime nou)

En la revisió GitHub d'aquest tall, el JS de `main@62755589` té blob `3307e2969fadf30e960c036af24ce7ac2dadb71e`, `#973` té `6dd9aad1ec33905c4f501b6e90f9c20d7d5f4ba2` i `#963` ja forwardportada té `6b6a60aefa9e1c0db1365992210ebfc18b36653c`.

**Comprovació estàtica real, 6/6 invariants:** (1) #963 conserva `calcularCodiAcumulableUC020` i dos POST; (2) #973 conserva `PENDING_SIF` i `SIF_OPERATION_STAGED`; (3) es poden aplicar els dos canvis de mètode GET→POST sobre el JS de #973 sense coincidències ambigües; (4) el resultat conserva ACUM1 i el guard de request obsoleta; (5) no reapareix l'upload directe del carnet legacy; (6) totes les línies significatives de main persisteixen textualment al JS de #973. Comprovació de JS feta en V8 sobre tres **blobs reals** recuperats, sense escriure el fitxer compost ni afirmar semàntica E2E.

**Conclusió acotada:** existeix un camí de composició selectiva; encara cal que els fronts propietaris validin i publiquin junts el mateix artefacte de JS en la branca d'integració que correspongui, preservant el backend `CourseRegistrationPriceGuard` actual i la barrera de pagament documental. Fer merge cec de #963/#973 és insegur. No s'atribueix cap PASS d'HTTP, JS al navegador o dels tests PHP a aquesta comprovació.

## Tercer tall tècnic 24/10 — staging fiable de matrícula documental

El front propi #973 ha endurit `SensitiveDiscountPendingCommercialStager.php@5d83edaf8dbdefa4868d9a202b0f0b7cbcf5d45e` perquè una lectura fallida de WEB o SIF durant el procés de staging (operació pendent, no fiscal ni pagada) sigui `503`, mai «rebut inexistent» que permeti un nou INSERT. El runner FakePDO `run-uc020b-web-commercial-stager-fakepdo.php@eead7f71c28a623c52bc4faa8530e96d59dffe72` inclou errors de `fetch` SIF i `fetchAll` WEB; **NO EXECUTAT nativament en aquest tall**. La comprovació estructural `uc020b_stage_fetch_failclosed_source.test.cjs@d00b08843f61b42d0d968b76e80a917ce9759573` ha obtingut **11/11 PASS V8** amb fonts de GitHub i imports simulats. [Dossier específic propietari](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc020b-sensitive-invoice-projection-20261016/documentacio/04-casos-us/UC-020b/52-staging-web-sif-fetch-failclosed-2026-10-24.md). El README de UC020b enllaça ara els dossiers 49–52.

El lot #1292 no modifica el writer, el journal, el finalizer, ni els fitxers WEB de #963/#973, perquè tota la implementació executable correspon a aquestes PR propietàries. Tots aquests SHAs són en **branca**. No es pot declarar desenvolupament UC020b complet fins que les decisions de categoria/document/retenció/permís/consentiment i el payment fence quedin resolts i els consumidors puguin compondre's sobre `main` sense regressió.

**Tests físics i entorns de tot el lot: NO EXECUTATS/ajornats;** aquesta prova V8 no equival a PHP ni MySQL. No merge, DDL, FTP, flags, dades productives ni desplegament.

## Quart tall 24/10 — nou main, correccions de codi en #973 i gates explícits

- **main actualitzat:** `0393b9b277791c08b3c16e25749151492b6e775a` (13 commits sobre el baseline anterior `62755589...`), sense integració automàtica de cap PR d'UC-020. La branca #1292 és documental/verificació additiva, no un rebase ni substitut dels fronts executables.
- **#973 propietària:** [dossier UC020b/53](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc020b-sensitive-invoice-projection-20261016/documentacio/04-casos-us/UC-020b/53-preflight-web-outbox-pdo-failclosed-2026-10-24.md) amb correcció dels errors PDO de preflight, WEB CAS i notificació: test estàtic compost 15/15 PASS V8. [Dossier UC020b/54](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc020b-sensitive-invoice-projection-20261016/documentacio/04-casos-us/UC-020b/54-approved-amount-pending-intake-receipt-failclosed-2026-10-24.md) amb correccions del binder d'import aprovat (16/16 PASS V8) i de la lectura de matrícula/rebut immutables (test compost 15/15 PASS V8).
- **Issue #1304:** [bloquejos aprovacions, integració i proves postpujada](https://github.com/orgmeriemprismacat-del/verifactu/issues/1304). No duplica els serveis en una nova branca: la propietària #973 encara té el codi NO FUSIONAT.
- **NO EXECUTAT:** PHP natiu dels nous FakePDO i lint al HEAD, suite checkout integrada, MySQL/HTTP/HMAC/CSRF, Redsys, factura SIF/PDF/QR/AEAT, FTP/hosting. Els PASS V8 són verificació estàtica de fonts, no són proves d'entorn.
- **Criteri de desenvolupament:** #1162/#1156/#963 encara obertes, #1097 i #1013 ja integrades; recompondre selectivament el contracte comercial de UC020b només després de resoldre polítiques 5–8, permisos/retenció/consentiment privat i el fence de cobraments intercanal. No activar fins a GO explícit, ni crear una política permissiva per fer passar els tests.

Cap merge, DDL, migració, flags o desplegament executat en aquest tall.

## Cinquè tall 24/10 — proves PHP natives de les dependències AP

S'han executat **per primer cop en aquest xat** les suites PHP natives de dos fronts propietaris, amb còpies de fitxers de producció/test construïdes des de la font GitHub i comprovades amb `git hash-object` byte-idèntic:

- **#1162 — AP V2 SIF:** `PrismaStudentDiscountPolicy.php@a72aceebd29f68f9892ae95603147948897c6713` + `run-uc020a-policy-sql-parity-offline.php@08bf90566743a43db30259cd03eb529a7ef5bae6`: **29/29 PASS PHP CLI 8.4.24, exit 0; 2/2 lint PASS**. [Evidència pròpia del front #1162](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc020-sif-pdo-history-failclosed-20261018/documentacio/05-proves-i-evidencies/UC-020/2026-10-24-policy-sql-parity-native-php.md). Harness local independent addicional 20/20 PASS, sense ser el runner versionat.
- **#1156 — historial AP/Jornada WEB:** `buscarAlumnePrisMa.php@72f2ddb5686634431c126a3218ee30dbc771d0e8`, `buscarAlumneJornada.php@6720e1ca5ea1ad96d13cc1ee58ec7466ede4e6cc` + `uc020a_history_lookup_failclosed_offline_test.php@1b92a2197e0e7c636253eb8d7f537da17d890bad`: **114/114 PASS PHP 8.4.24 amb `php -n`, exit 0; 3/3 lint PASS**. [Evidència pròpia del front #1156](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc020-ap-jornada-history-failclosed-20261018/documentacio/05-proves-i-evidencies/UC-020/2026-10-24-ap-jornada-history-native-114-pass.md).

Aquestes dues execucions són proves de **codi real aïllat**, sense PDO/MySQL ni HTTP; tampoc s'ha executat l'endpoint `calcularPreu.php` conjunt amb #963, ni els FakePDO PHP nous de #973. **No convertir 29/29 o 114/114 en evidència que #1162/#1156 hagin estat integrades a main, desplegades o provades amb dades reals.**

Les correccions de #973 i decisions/gates de l'issue #1304 continuen oberts. Cap merge, FTP, DDL, activació de flags o desplegament.

## Tall addicional 24/10 — vinculació monetària a document UC116 íntegre

La PR propietària #973 ha rebut una correcció funcional més precisa al servei `SensitiveDiscountApprovedAmountBinder.php@6add66d77061cd4509bae2c301c86c7b7fd74348`: la REVIEW ha de conservar el SHA-256 canònic, `actor=VALIDATED_BY`, i el document `discount_evidence` original s'ha de mantenir `READY`, `RESTRICTED`, no eliminat i amb hash idèntic al de la REVIEW. L'operació es comprova sota lock SIF abans de fixar `RESULT_DISCOUNT_AMOUNT`, sense crear un dret fiscal ni un cobrament.

**Evidència executada:** tres tests de font de #973 sobre els blobs actuals han superat 17/17 (REVIEW), 20/20 (evidència privada) i 16/16 (PDO) = **53/53 PASS en V8**, amb imports simulats. El FakePDO PHP nou és **NO EXECUTAT** nativament després del canvi. [Dossier 55](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc020b-sensitive-invoice-projection-20261016/documentacio/04-casos-us/UC-020b/55-binder-review-payload-hash-2026-10-24.md) i [56](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc020b-sensitive-invoice-projection-20261016/documentacio/04-casos-us/UC-020b/56-binder-review-evidence-integrity-2026-10-24.md). El contracte PDF/QR, Redsys, dades reals i entorn no s'han executat.

**Estat:** correcció implementada en #973 sense competidor a #1292, **no integrada a main**. Continuen oberts els bloquejos funcionals/comercials d'[issue #1304](https://github.com/orgmeriemprismacat-del/verifactu/issues/1304). Sense merge, DDL, FTP, flags ni desplegament.

## Tall de continuació 24/10 — recuperació UC020b i prova real del fence per canals

- **Propietària #973:** el recuperador WEB `UC020bPendingStageRecovery.php@66aff94ef1c80742e47ee277dbd1593b6d463034` protegeix ara la inspecció de sessió, taules, índexs i llista de candidats contra `PDO::prepare/execute/bindValue/fetch/fetchAll/errorCode` fallits, amb 503 neutre i sense reintentar per un error de lectura. FakePDO ampliat `@e5ef429b271b4da85467fd42e69bf4f1985055b3`. **20/20 PASS de test estàtic V8**, sobre blobs exactes de GitHub amb imports Node simulats; PHP FakePDO NO EXECUTAT.
- **Main canònic rellegit:** `main@175bb506144a2b13223f310a83e5a79e8eb4536f` ja incorpora el guard WEB de `JasomNovicePaymentGate` (`8375e7e...`) i el SIF `RedsysCoursePaymentIntentService` (`35ea0315...`) que neguen descomptes documentals 5–8 no aprovats, amb `DiscountEvidenceCheckoutProvenanceGuard` abans i sota lock de cobrament. La PR #996 és **tancada, no fusionada**: no recuperar-la en bloc ni repetir l'esforç. La factory de projecció privada #973 exigeix un callback `payment_fence` explícit i no en defineix de permissiu.
- **No extrapolar un fence complet:** el test estructural de guards actuals `uc020b_payment_fence_existing_guards_contract.test.cjs@78c2151a3813368ab304ed2bd2180d3a0595f466` ha superat **11/11 PASS V8**. No hi ha encara evidència d'execució de totes les rutes Intranet/portals/workers ni de la projecció amb locks reals. Aquests gates continuen al [seguiment #1304](https://github.com/orgmeriemprismacat-del/verifactu/issues/1304).

**Dossier de propietari:** [UC020b/58](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc020b-sensitive-invoice-projection-20261016/documentacio/04-casos-us/UC-020b/58-recuperacio-stage-pdo-failclosed-2026-10-24.md). No merge, DDL, FTP, flags ni desplegament.
