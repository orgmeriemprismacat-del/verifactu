# UC-002 · Reauditoria del saldo del workspace (15/10/2026)

**Tall de `main` previ al canvi:** `d2ce24affc851bea13b449323e6aaa77aab842ba`.
**Estat:** correcció focalitzada en branca, sense cutover i sense GO funcional/entorn. **No s'ha fusionat ni desplegat aquesta PR.**

## Procedència i regla vigent

Consultats `AGENTS.md`, protocol `DEC-GOV-2026-10-11-01`, registre de decisions i `DEC-FRAC-2026-10-11-01..06`. Aquest canvi no crea cap regla fiscal ni decisió comercial: la projecció només pot considerar cobraments/devolucions **CONFIRMED** en el saldo efectiu, però conserva els altres moviments a la cronologia per a conciliació. La consulta `InvoiceReadRepository::findPayments` ja retorna `ESTAT` i inclou moviments no confirmats. No s'ha de filtrar la cronologia al repositori de lectura.

`intranet/SifPaymentWorkspace.php`: blob inicial `06d007416e9bbb8e924ebd4006e7bc3d97d63867`, idèntic a `codi-drive/intranet-actual/SifPaymentWorkspace.php` al tall anterior. El fitxer `original/intranet/ajax/alumnes/efectuarPagament.php` és un mutador GET obsolet i **no es recupera**. `original/` i `codi-drive/` no s'han modificat.

**SUPERADA PER aquest contrast, només respecte a l'estat de les branques:** la descripció del 13/10 que qualifica #821 com a DRAFT no fusionada. GitHub acredita #821 fusionada a `6a68f4aff499b8352dae782f6a2df4bc95f72369`; conserva les fonts i els deltes pendents #738/#751, sense afirmar-ne cobertura íntegra.

## Recorregut comprovat

- `intranet/alumnes-pagaments.php` i `intranet/ajax/alumnes/efectuarPagament.php` retornen **503 incondicional abans de dependències/sessió/config** a aquest tall. Lògica posterior de CSRF, rols, HMAC, lectura i cobrament **no executable per aquesta via**. Cap modificació del 503.
- `SifInternalApiClient::viewInvoice` → `/api/factures/query.php` → `InvoiceQueryService`/`InvoiceReadRepository::findPayments` (inclou `ESTAT`) → `SifPaymentWorkspace::projectInvoiceView`/decisió → handler. Proves HTTP/sessió/permís/CSRF no fetes.
- La frontera SIF `/api/payments/register.php` continua diferenciada i present: POST HMAC/rol, validació, `PaymentActionGateway` i `PaymentService`, `payment_transaction`, `payment_allocation` i, si el payload aporta atribució, `enrollment_fund_movement`. Rebut/alias/idempotència reusats sense crear una altra F1 per cobrar factura preexistent; no s'ha executat el recorregut MySQL.
- Es conserven `410` dels dos mutadors antics del modal. Els consumidors del modal i notificació «desar/enviar» continuen pendents de substitució funcional: un tombstone no equival a un flux acabat.
- No es toquen outbox, transport ni PDF/QR. #841 és una font tancada sense merge, ara amb candidata #902 (DRAFT); main ja té el consumer de CURS. **No atribuïm aquests productors de correus a UC-002 manual sense traçar-los**. #838 writer de `web.fact_rels` continua DRAFT; no implica que el dump històric del 13/10 sigui buit o pendent.

## Defecte i correcció aplicada

La projecció anterior comptava `CHARGE` o `COMPENSATION` amb `ESTAT=PENDING/FAILED` i `REFUND=PENDING`, canviant indegudament el pendent i el routing d'excés a UC-104. Exemples: factura 100 €, `CHARGE PENDING=100` → pendent 0 erroni; factura 100 € cobrada i `REFUND PENDING=60` → pendent 60 erroni. La correcció afegeix una condició fail-closed `ESTAT=CONFIRMED` abans de sumar/restar i preserva **totes** les files `payments`, documents i relacions.

No s'ha eliminat cap 503, 410 ni guard d'atribució. No hi ha escriptura fiscal, migració ni activació.

## Proves reproduïdes localment

PHP CLI 8.4.24:
- Blob canònic abans: `php intranet/tests/uc002-confirmed-projection-test.php --source-root <baseline>` → **12 PASS, 14 FAIL** (contraprova esperada).
- Helper corregit (regressió de 26 casos directament a la classe real) → **26 PASS, 0 FAIL** amb els bytes de la correcció. Comprèn pendents, fallits, refunds, compensacions, cronologia, documents, `UC-104`, reinvocació pura i línies amb diverses assignacions.
- Harness complementari de gateway i `TransactionRunner` amb PDO simulat: **14 PASS, 0 FAIL** al paquet local del 14/10; **no es publica en aquesta PR** ni acredita MySQL.
- `php -l` del helper i test: PASS. Comparació de blob original amb `main`: idèntic al punt de tall.

**NO EXECUTAT:** suite SIF global, MySQL, dues connexions, HMAC/HTTP, navegador, SMTP, PDF/AEAT, PRE i hosting. La instal·lació CLI no inclou `pdo_mysql` ni `mbstring`.

## Bloquejos funcionals que no resol aquest increment

1. **F-123 workspace:** dependències de sessió i assets; mapa de consumidors; permisos i CSRF amb HTTP; eliminació autoritzada del 503 només quan tot el circuit sigui executable.
2. **Ledger ordinari per inscripció:** el builder del workspace no proporciona sempre `enrollment_allocations` mentre `PaymentEnrollmentFundAllocationService::assertAttributionContract` el requereix per a factura amb cobertura INSCRIPCIO. No retirar guard; construir pla autoritatiu i provar fracccions/replay/concurrència.
3. **UC-024:** `CLAIM_PAYMENT` de workspace pot arribar al registre genèric i és rebutjat; exigeix endpoint i mapping dedicats, sense duplicar UC-012.
4. **Precisió monetària de l'adaptador:** `SifPaymentWorkspace::cents` encara usa `round((float)*100)`. Pendència separada de la correcció del filtre `ESTAT`; revisar amb els propietaris de precisió i la decisió `DEC-SIF-2026-10-12` abans de modificar.
5. **Documents/notificacions:** productors de cobrament manual i substitució del modal «desar i enviar» no acreditats; #902/UC-019 separat. Un error SMTP mai pot repetir `registerPayment`.
6. **Dades i entorns:** valors secrets per BD independents, versions d'esquema, saldo real, doble cobrament, rollback i recuperació post-commit; requeriments de `sif_test` i E2E PRE, sense executar-los. GitHub Actions sense passos útils: **NO EXECUTAT**, no s'ha atribuït FAIL a la lògica PHP.

## Estat de lliurament

**DOCUMENTAT:** aquest dossier amb antecedents conservats.
**IMPLEMENTAT:** helper i prova focalitzats a la branca.
**PROVAT:** només la regressió local de 26 escenaris i els controls descrits.
**VERIFICAT:** hashes dels blobs i revisió estàtica; cap validació d'entorn.
**DESPLEGAT:** NO. **UC-002 continua PARCIAL / NO-GO.**

No se solapa la correcció de saldo amb #898/#901 (Redsys), #838 (writer WEB), #902 (correus) ni #899 (pagador PACK/GRUP). No fer merge, FTP, BD o flags sense autorització expressa.

## Addenda 16/10/2026 — precisió i execució sobre blobs publicats

**Nou tall de main revisat:** ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1. La versió de main del helper continua sent 06d007416e9bbb8e924ebd4006e7bc3d97d63867; la pàgina i l'AJAX del workspace continuen amb 503 incondicional. Aquesta PR no n'elimina el bloqueig.

### Segona correcció, acotada al helper de saldo

El mètode SifPaymentWorkspace::cents feia round(float*100), amount() dividia cèntims per 100 amb float, i money() convertia imports SQL malformats silenciosament a 0.00. S'ha substituït aquest camí per un parser decimal exacte i format amb intdiv/residu, sense round ni number_format amb float. Es valida un màxim de deu dígits sencers i dues decimals. Es rebutgen floats, subcèntims, exponent, totals malformats i imports fora de rang; es manté compatibilitat de coma a l'entrada manual. Els moviments no CONFIRMED continuen a la cronologia, però no canvien els diners efectius. Un CHARGE CONFIRMED de valor invàlid provoca error, no zero.

L'adaptador JS actual envia l'import manual amb el valor string de .val(). Aquest increment no modifica el validador econòmic compartit, l'API de registre ni el tractament fiscal dels altres canals. És una aplicació tècnica de la traçabilitat i precisió de DEC-FRAC-2026-10-11-01..06, coherent amb la regla de no arrodonir de DEC-SIF-2026-10-12; no implica nova aprovació fiscal.

### Evidència nova executada en PHP 8.4.24

- Helper publicat, Git blob e2acb78fbe55c5d7aa2f3992fb8ad92ac4d02b74: php -l PASS.
- Test publicat, Git blob 1689bf6fa47ea4dabf8c09cfd61fb2253a09e562: php -l PASS; runner aïllat **57 PASS / 0 FAIL**. Els 26 casos de saldo anteriors hi estan inclosos.
- Runner canònic de tombstones, Git blob 1ba0b286bf18a1c976b96c642ab621d99f356600: bash -n PASS i nova invocació del test focalitzat; **runner complet NO EXECUTAT**.
- Casos afegits: 0,29 / 0,58 / 1,13 EUR, límit 9999999999,99, saldo residual de cèntim, devolució negativa, import en coma, floats, subcèntims, notació científica i registres corruptes.

**Dependències separades i sense implementació competidora:** #911 UC-024 corregeix imports de reclamacions; #927 UC-086 revisa auditoria; #838 writer WEB i #902 SMTP són fronts independents. No s'han editat llurs fitxers. #738 i #751 preserven pendents d'atribució per inscripció, consumidor intranet i modal de notificació.

**NO EXECUTAT:** checkout complet/suite global, MySQL multi-connexió, HTTP HMAC/CSRF/sessió, navegador, Redsys, SMTP, AEAT o PRE/PROD. Cap merge, desplegament, migració, secret o flag. UC-002 continua parcial i NO-GO.

### Addenda de frontera UC-024 (16/10/2026)

A l'antic builder SifPaymentWorkspace::decide, marcar is_claim=true o derivar una factura amb variant RECLAMACIO permetia mutation_allowed=true, tot i que el handler acabava enviant CLAIM_PAYMENT al registre genèric UC-002, que ho rebutja. Això no habilitava un cobrament de reclamació, però presentava erròniament una mutació com autoritzada. Ara decide retorna ROUTE_CLAIM_PAYMENT / UC-24 / mutation_allowed=false, i buildPaymentPayload no pot construir un payload de reclamació per a registerPayment. És una protecció local de frontera, sense crear endpoint ni duplicar l'executor UC-024 de #911. Quan UC-024 disposi d'adaptador autenticat, caldrà provar-lo i connectar-lo explícitament; aquesta derivació és deliberadament NO-GO.

Evidència addicional executada sobre els blobs publicats: **60 PASS / 0 FAIL** en el runner offline, incloent reclamació explícita, inferida de les relacions de factura i rebuig de construcció de payload genèric. Helper blob 58e698c0294b63de8d276f9607b9bd664d6c8d35; test blob 3e86d6902305682c7120c21b891573a75e343a05. Lint PHP PASS per a tots dos. El recompte anterior de 57 continua com a fotografia històrica del commit previ; no és el recompte final.

L'execució real de reclamar, fer pagaments, enviar correus o fer el cutover continua bloquejada, i les suites d'entorn no s'han executat. No s'ha retirat 503/410, ni s'han modificat secrets, BD, flags, codi-drive o original.


## Addenda 16/10/2026 — atribució ordinària i recuperació de rebut existent

**Tall revisat:** `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`, amb la PR #903 encara oberta i no fusionada al moment de preparar aquest increment. **No s'han reintroduït ni executat mutadors legacy.** La documentació datada anterior queda conservada com a historial i el seu recompte de 60 casos és SUPERAT **únicament com a recompte de la bateria focalitzada del nou HEAD**, no com a decisió funcional derogada.

### Canvi executable preparat

El `SifPaymentWorkspace::buildPaymentPayload` deixava absent `enrollment_allocations` fins i tot en una factura amb una única inscripció clara. `PaymentEnrollmentFundAllocationService::assertAttributionContract` exigeix el pla quan les línies o `fact_rels` indiquen cobertura `INSCRIPCIO`.

Ara `SifPaymentWorkspace::decide` i el builder només produeixen un pla quan l'API SIF de lectura ofereix **una sola línia de factura**, amb identificador i font comprovables, vinculada a **una sola inscripció**, i el total de línia concorda exactament amb el total de factura. Per a `CURS`, el pla especifica `uuid_factura`, `inscription_id`, `amount` en cèntims exactes i `order=1`. El JSON del navegador **no determina ni sobreescriu** el pla: es calcula exclusivament de `viewInvoice()` autenticat.

Són explícitament `REVIEW_ENROLLMENT_ATTRIBUTION`, sense mutació:
- diverses inscripcions, diverses línies, descompte en línia diferenciada o import net divergent;
- conflictes de `SOURCE_ID`/`ID_FACTURA_LINIA`, font sense vincle inequívoc i identificadors no enters exactes;
- variants amb finançador/flux especial `PACK`, `GRUP`, `USOC` o empresa/responsable.

Per a `INSTALLMENT_PAYMENT` es conserva l'executor específic i es comprova la selecció d'una inscripció real de la factura, rebutjant casts d'IDs malformats. `is_claim` i `is_installment` han de ser booleans JSON reals (no strings que PHP converteix en `true`). Les compensacions i reclamacions continuen pels seus circuits dedicats.

### Reintents i conflictes

Un cobrament ja confirmat pot fer que el saldo pendent sigui zero quan la resposta HTTP inicial s'ha perdut. El nou preflight reconeix un **candidat a replay** només si la vista SIF mostra un únic `CHARGE CONFIRMED` amb mateix rebut extern, import assignat, mètode, UUID i banc quan toca, sense superar el total facturat. Això només permet passar a `registerPayment`: el SIF ha de verificar idempotència, identitat i economia sota transacció per retornar `REUSED`, mai donar l'èxit des de la intranet. Rebut absent amb excés continua a UC-104. Rebut coincident però PENDING, REFUND, imports/banc incompatibles, UUID absent o múltiples coincidències retorna `REVIEW_RECEIPT_CONFLICT` sense mutació.

**Límit important:** el preview de la intranet no és una comprovació de conciliació bancària independent ni prova recuperació real en cas de COMMIT incert. El contracte de reús per clau i rebuts de `PaymentService/PaymentRepository` no s'ha alterat. Manca prova MySQL multi-connexió amb pagament preexistent, callback parcial i fallada de projecció.

### Recorregut i classificació de fonts

| Fitxer/àmbit | Classificació al nou tall |
| --- | --- |
| `intranet/SifPaymentWorkspace.php` | ADAPTAT a la mateixa PR #903; pla determinista, precisió, replay i REVIEW fail-closed |
| `intranet/tests/uc002-confirmed-projection-test.php` | ADAPTAT per incloure línia SIF en la fixture |
| `intranet/tests/uc002-enrollment-attribution-test.php` | NOU, regressions de pla, conflictes i recuperació; inclòs al runner |
| `intranet/tests/run-uc002-tombstones.sh` | ADAPTAT, incorpora les dues bateries noves |
| `sif/public/api/payments/register.php`, `PaymentService`, `PaymentRepository`, `PaymentEnrollmentFundAllocationService` | JA CONSOLIDATS a `main`; no s'han substituït ni modificat en aquesta PR |
| `InvoiceReadRepository::findPayments` | JA CONSOLIDAT; retorna `ESTAT`, `REFERENCIA_BANCARIA` i identitat de pagament |
| `intranet/alumnes-pagaments.php`, `intranet/ajax/alumnes/efectuarPagament.php` | INTEGRATS però encara BLOQUEJATS amb `503`, no s'han habilitat |
| `sif/tests/Unit/SifPaymentWorkspaceTest.php` | HISTÒRIC que importa `codi-drive`; no és una prova de la versió canònica |
| `original/`, `codi-drive/` | FONTS IMMUTABLES; cap modificació ni promoció massiva |

No es modifica l'autoria d'altres fronts: UC-024/#911 (reclamacions), UC-086/#927 (auditoria), #838 (WEB.fact_rels) i #902 (SMTP) s'han de reconciliar cadascun al seu propi recorregut.

### Evidència d'aquest increment

PHP 8.4.24 en entorn local; bytes exactes verificats amb `git hash-object` i blobs GitHub:
- Projecció de saldo: **60 PASS / 0 FAIL**.
- Atribució, casos ambigus, booleans/IDs i replay: **56 PASS / 0 FAIL**.
- `php -l` dels 3 PHP i `bash -n` del runner: **PASS**.
- **116 comprovacions locals**, cap MySQL ni E2E. Detall i hashes a [evidència offline](../../05-proves-i-evidencies/2026-10-16-uc002-workspace-attribution-offline.md).

**Pendents de codi:** atribució completa de factures multiinscripció amb descompte separat i diversos receptors, resolver/worker per al modal antic «desar/enviar», reactivació del workspace només després de composició de dependències, i proves de seguretat/recoveries del recorregut real. #738/#751 es mantenen oberts. No deduir GO a partir de l'existència del pla pur.

**Entorn ajornat:** MySQL 8 `sif_test`, càrrega de migracions real verificable, connexió HMAC/CSRF/rol/identitat amb Intranet, rebut duplicat sota concurrència, PDF/SMTP i preproducció. **DESPLEGAT: NO.** Sense merge, FTP, flags, secrets o dades.


## Addenda 16/10/2026 — cobrament complet multiinscripció i alineament ORIGIN del fraccionament

**Tall de main auditat:** `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. La PR #903 conté el desenvolupament en branca; `main` no s'ha modificat des d'aquest front. L'afirmació de l'addenda anterior que només es pot preparar una inscripció és **SUPERADA PER aquest increment estrictament delimitat**; no es modifica cap regla fiscal o comercial aprovada. La restricció dels descomptes i les dades no verificades es manté.

### Contracte nou, preparat (no activat)

`completeMultiEnrollmentAttribution()` genera `N enrollment_allocations` a partir de la lectura SIF només si:
- és una factura ordinària CURS, no la ruta especial PACK, GRUP, USOC, empresa o reclamacions;
- cada línia fiscal és positiva, identifica una **inscripció diferent** i conté `ID`, `ORDRE`, `SOURCE_ID`, `TOTAL` íntegres;
- `fact_rels` no presenta cap relació contradictòria entre línia i inscripció i les línies pertanyen a la factura consultada;
- l'operació és pel **total exacte** d'una factura sense moviments previs, i la suma de totes les línies és exactament el total facturat;
- no hi ha descomptes en línies separades, línies negatives, impostos separats o atribucions que requereixin netejar la cobertura comercial.

Exemple: factura preemesa de 100 EUR, línia d'inscripció 11 de 60 EUR i línia d'inscripció 12 de 40 EUR, sense pagaments ⇒ **un sol CHARGE nou i dues destinacions de fons** (60 i 40). El servidor SIF continua exigint transacció/locks i torna a comprovar `findInvoiceLineForInscription`, `assertPlanMatchesInvoiceAllocations` i les capacitats de la línia. No s'ha executat aquest recorregut contra MySQL en aquest tall. Un import parcial (40/100), tres pagaments previs, un descompte -10 en una línia diferenciada o un GRUP ⇒ `REVIEW_ENROLLMENT_ATTRIBUTION` sense registrar res.

En un reintent del mateix pagament complet després d'un COMMIT amb resposta HTTP perduda, es reconstruirà el mateix pla **només si** la cronologia mostra un únic CHARGE CONFIRMED verificable amb import, referència, banc i mètode coherents. El resultat és una *candidatura* que cal validar amb el guard d'idempotència i els saldos sota locks; no és una autorització per crear un segon CHARGE.

### Troballa de compatibilitat UC-023 amb el repositori real

El backend `PaymentRepository::assertInstallmentAllocationsAllowed()` **no** accepta la sola presència d'una línia `factura_linia.SOURCE_TYPE=INSCRIPCIO` per a `INSTALLMENT_PAYMENT`: exigeix `fact_rels` directe amb `RELATION_TYPE='ORIGIN'`, `SOURCE_TYPE='INSCRIPCIO'` i `SOURCE_ID` de la mateixa factura. Per això:
- `enrollment_ids` continua informant dels orígens directes de línia i de les relacions per consultar l'històric;
- `installment_enrollment_ids` és una projecció **separada**, només de relacions ORIGIN directes, coherent amb el SIF;
- el builder del workspace exigeix que la inscripció escollida consti en **totes dues vistes** i rebutja identificadors truncats, orfes i d'una altra factura;
- el JS `intranet/js/alumnes-pagaments.js` utilitza exclusivament `installment_enrollment_ids` per habilitar i mostrar opcions del selector. Si la relació ORIGIN manca, el fraccionament roman desactivat, encara que la línia conegui l'ID de la inscripció.

Aquest reforç no altera el contracte SIF ni prova un cobrament fraccionat real; impedeix que l'adaptador ofereixi una opció que el repositori rebutjaria.

### Estat d'aquest increment

- **DOCUMENTAT:** dossier UC-002, evidència [2026-10-16-uc002-multi-full-only-branch.md](../../05-proves-i-evidencies/2026-10-16-uc002-multi-full-only-branch.md) i decisió preexistent contrastada.
- **IMPLEMENTAT:** exclusivament a PR #903, helper, test dedicat, runner i selector JS. Cap merge a `main`.
- **PROVAT:** PHP CLI 8.4.24 **60 + 56 + 42 = 158 PASS, 0 FAIL**, quatre PHP `php -l` PASS i `bash -n` PASS. SHA exactes de blobs i logs publicats al document d'evidència. L'últim test ha detectat i permès corregir una incompatibilitat real del selector d'instalments amb `fact_rels`.
- **NO PROVAT:** fitxer JS final amb Node/browser, runner global, MySQL `sif_test`, duplicitat concurrent, HMAC/sessions/CSRF, reintent postcommit en entorn, PDF/QR, SMTP, AEAT o PRE/PROD.
- **NO DESPLEGAT:** cap fitxer transferit, cap secret, SQL, flag, `503` o `410` alterat. El circuit HTTP de cobrament continua deshabilitat.

**Límit pendent de desenvolupament:** planificador autoritatiu amb preus i descomptes separats, repartiment explícit de fraccions multiinscripció, titularitat de fons i variants especials; test/reconciliació del worker i recuperació efectiva. No substituir el codi `original/` ni promocionar `codi-drive/` en bloc. Les issues #738/#751 es mantenen obertes, i UC-024/#911, UC-086/#927, WEB/#838 i notificacions/#902 continuen per la seva pròpia autoria.

**Dictamen:** UC-002 encara **PARCIAL / NO-GO** per executar el workspace; la novetat és un subconjunt executable preparat i regressions fiables, no el tancament del cas.

## Addenda 16/10/2026 — consulta SIF parcial i orígens de reclamació

**Nou increment a PR #903, sense activar el workspace.** El blob anterior del helper tractava `view.payments` absent com llista buida i podia oferir un `REGISTER_PAYMENT` amb saldo aparent total, encara que la consulta fos incompleta. La variant `RECLAMACIO` també podia quedar subordinada a PACK/GRUP/EMPRESA si coexistien relacions. Contraproves reproduïdes en PHP CLI sobre el helper canònic.

**Ara** `read_integrity` marca les respostes SIF incompletes o incoherents; `decide()` retorna `REVIEW_SIF_SNAPSHOT` sense mutació i el builder no crea payload. Les reclamacions es prioritzen abans de les altres variants; l'origen fiscal es detecta tant en relacions directes com en resoltes. El JS mostra una advertència i desactiva la presentació de cobrament quan no existeix aquesta garantia. Sense substituir els guards de `PaymentService` ni `PaymentRepository`.

**Blobs**: helper `d0c3bba438d30ba74ce44fd7eb41210688fd3692`, prova SIF `3a6b7b4663a1dd227a1b0e3269d93069df4a958c`, runner `09f67fe824fc554f60a99d4cb0c5dddd848e367e`, JS `981079fced0db1b724772fca487211c56c48e36e`, prova CJS `9a11869bf48c7c38f62327ef59b1b937e21938cd`.

**PROVAT localment:** 60+56+42+28 = **186 comprovacions PHP PASS**, zero FAIL; lint de cinc PHP i sintaxi de Bash PASS. El JS real de GitHub compila i s'han executat en V8 quatre comprovacions inerts de render, desactivació i absència de crida AJAX; no són proves de navegador ni un test Node complet sobre un checkout Git. Evidència: [consulta SIF i UI](../../05-proves-i-evidencies/2026-10-16-uc002-sif-read-integrity.md).

**Cutover nou inventariat:** el JS consumeix `buscarInfomacioPagament.php` i `mostrarModalInfoPag.php`, que no són presents al directori canònic `intranet/ajax/alumnes/`. Les implementacions POST de referència figuren a `codi-drive/intranet-actual/ajax/alumnes/` (no és documentació absent), mentre les de `original/` són GET legacy. No promoure els mutadors GET ni declarar complet el workspace. El `503` de la pàgina i el del handler de pagament es mantenen expressament. Les issues #751/#738 i les verificacions de permisos, CSRF, MySQL, recuperació de rebut i notificació no estan tancades.

**Estat:** DOCUMENTAT, IMPLEMENTAT en branca, PROVAT offline acotat; VERIFICAT en hosting NO, DESPLEGAT NO, UC-002 PARCIAL/NO-GO.

## Addenda final 16/10/2026 — lector de detall canònic desactivat

S'ha incorporat **a la mateixa PR #903** `intranet/ajax/alumnes/mostrarModalInfoPag.php`, una promoció selectiva del lector POST de referència `codi-drive/intranet-actual` (blob font `61a94d9c282d4b74fa2105770b3165e4028f70a9`). El lector futur utilitza `LegacyInvoiceReadContext::open('/alumnes/pagaments/')`, comprovació d'origen, token CSRF de la pàgina, rol de l'actor, JSON limitat, UUID fiscal validat i `SifInternalApiClient::viewInvoice`; la sortida prevista és `SifPaymentWorkspace::projectInvoiceView` amb `read_integrity`. A diferència de la font antiga, un resultat sense HTTP de PAY o sense `ok=true` falla tancat. **No es recuperen endpoints GET ni escriptures legacy.**

**Estat executable: 503 incondicional abans de cap dependència**. És una peça de desenvolupament preparat, no un nou endpoint operatiu ni cap flag habilitable per error. `intranet/ajax/alumnes/buscarInfomacioPagament.php` continua realment ABSENT a la ubicació canònica i el seu precedent de `codi-drive` (`45761c1d984aa55f0036b48cdbe95b42cd302026`) requereix reconciliació amb WEB/gestió; no s'ha copiat en bloc. `intranet/alumnes-pagaments.php` i `intranet/ajax/alumnes/efectuarPagament.php` encara retornen 503.

Regressió nova del lector: GET, POST, PUT i ordre del guard **4/4 PHP PASS**, sense obrir sessió ni consultar SIF. Combinada amb les altres proves del helper, **190 PHP PASS / 0 FAIL locals**. Els quatre checks V8 del render UI també passen sense DOM/xarxa; prova CJS de Node només sintaxi comprovada. Les evidències i hashes exactes són a [2026-10-16-uc002-sif-read-integrity.md](../../05-proves-i-evidencies/2026-10-16-uc002-sif-read-integrity.md).

**DOCUMENTAT:** sí. **IMPLEMENTAT:** només en PR #903, amb 503. **PROVAT:** PHP/V8 offline acotat. **VERIFICAT EN SERVIDOR:** NO. **DESPLEGAT:** NO. **UC-002 segueix PARCIAL/NO-GO** fins a consolidar la cerca, sessió/CSRF/rols, HMAC amb PAY, planificador de descomptes i repartiments parcials multiinscripció, notificacions, base de dades amb concurrència i recuperació real.


## Reauditoria main i resultat ambigu — 16/10/2026

**Tall posterior de projecció WEB:** [implementació i recuperació postcommit](2026-10-16-projeccio-web-postcommit.md). SUPERADA PER aquest lot la manca de projector ordinari basat en lots i de descobriment/recuperació per factura. No supera els pendents de notificació manual/modal, origen sense factura ni entorn. Mateixa candidata #903, 503/410 preservats. Estat de proves vigent al nou dossier, amb KNOWN GAP de notificació separat dels PASS.

**Continuació posterior:** [canal ordinari i repartiment transaccional](2026-10-16-canal-ordinari-i-repartiment.md). SUPERADA PER aquest lot la manca del cercador canònic, la dependència del dispatcher mostrarMain i el bloqueig general de parcials multiinscripció/descomptes explícits. Només en #903, sense retirar 503/410. El log nou acredita mbstring local i els runners de rebuts/auditoria ara PASS; no acredita entorn real. La UC global continua parcial pels bloquejos enumerats al dossier nou.

[Revisió nova contra main ac7ca979, matriu de fonts i recuperació](2026-10-16-main-resultat-i-recuperacio.md). Continuació a la mateixa #903: acusament estricte del cobrament i preservació del UUID després de fallada de relectura. El resultat desconegut no es declara rollback. Runner intranet 237 PASS, Node 7 PASS; proves SIF principals amb nou casos d'auditoria fallits per manca de mbstring, no ocultats. Els 503/410 continuen. SUPERADA PER aquesta addenda només la limitació anterior que Node no s'havia executat; l'execució és VM sense navegador. La resta de límits i l'històric es conserven. UC-002 PARCIAL / DRAFT / NO-GO.
