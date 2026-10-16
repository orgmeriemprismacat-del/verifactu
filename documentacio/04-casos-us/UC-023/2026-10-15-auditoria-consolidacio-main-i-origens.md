> **Vigència:** consultar la continuació d'implementació del 16/10 al final. Els talls anteriors es conserven com a històric; els defectes corregits en branca no es consideren integrats a main.

# UC-023 — Auditoria i consolidació selectiva del registre de fraccions (15/10/2026)

**Perímetre:** UC-023 «Registrar fracció», i només les interfícies de facturació, cobraments, atribució i lifecycle que en determinen el comportament. **Tall verificat:** `main@6f72def5b5b638e0582733a174190da7717bd9c6`; branca `audit/uc023-id-insc-exact-20261015`. **Estat:** implementació parcial a main, correcció proposada en branca, **NO-GO de cutover/E2E/PRE/PROD**. No s'han fet merge, desplegament, migracions, FTP ni canvis de flags.

## Governança, regla i fonts

Llegits `AGENTS.md`, `README.md`, `sif/README.md`, `documentacio/README.md`, `00-control/01-governanca/registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md` i `DECISIONS-FRACCIONAMENT-2026-10-11.md`. Revalidada la fitxa històrica `documentacio-pendent-validacio/06-fitxes-funcionals/uc-023.md`, no promocionada literalment. La fitxa defineix l'actor operador, traces d'acció i l'obligació de no declarar complet un procés perquè existeixi un servei.

**Regla vigent:** DEC-FRAC-2026-10-11-01..06. Una fracció confirmada només es pot atribuir a cobertura fiscal existent i vigent amb saldo verificat; la part sense cobertura es factura quan pertoqui, amb classificació legal independent. Factura anterior emesa íntegrament: cobraments posteriors sobre la mateixa factura sense nova F1. Una inscripció pot tenir múltiples factures/fraccions. El curs no causa per si mateix ni cobrament ni factura; descomptes i titularitat s'atribueixen sense duplicar cèntims, i el canvi/baixa/rectificativa/devolució no es presumeix liquidat. La regla històrica binària «qualsevol factura existent prohibeix noves fraccions» i la universalització de «factura única per compra» queden **SUPERADES PER DEC-FRAC-2026-10-11-01** i, per PACK/GRUP, `DEC-INT-PACK-GRUP-2026-10-12-01`. No es reinterpreta la regla com a autorització de cobrar sense cobertura fiscal.

## Recorregut efectivament traçat

1. **Entrada intranet:** `intranet/js/alumnes-pagaments.js` prepara POST JSON, CSRF, identificació de factura i opció `is_installment`. Però `intranet/alumnes-pagaments.php` i `intranet/ajax/alumnes/efectuarPagament.php` retornen **503 i `return` incondicionals** al tall; la resta del codi staged no és executable. Això és un bloqueig de cutover, no prova de manca del SIF. No el retirar en aquesta PR sense validar sessió, permisos, recursos, connexions, endpoints i release complet.
2. **Transport preparat no executable des d'aquesta pantalla:** el codi posterior al `return` empraria `SifPaymentWorkspace::decide/buildPaymentPayload` i `SifInternalApiClient::registerPayment` (HMAC intern). La ruta principal de la pantalla staged és `registerPayment`; la disponibilitat real de l'API específica UC-023 no acredita que la pantalla la consumeixi.
3. **API específica SIF:** `POST /api/payments/installment.php`, `action=register`, HMAC/identitat interna (`InternalApiAuthenticator`), rols (`InternalInstallmentPaymentGateway`). L'actor autenticat substitueix el nom rebut del navegador. Registra `REQUESTED` i resultat/error mitjançant `InstallmentPaymentAuditTrail` i `payment_action_event`, `operational_event`, `sif_audit_event`.
4. **Pagament manual sobre factura existent:** `ManualInstallmentPaymentService` consulta factura per UUID/número, rebutja ruta genèrica per PACK/GRUP compartit amb `SharedManualPaymentAttributionGuard`, prepara `CHARGE / INTRANET / INSTALLMENT_PAYMENT` amb `ManualInstallmentPaymentPayloadBuilder`; `PaymentService` aplica idempotència, valida payload, persisteix `payment_transaction` i `payment_allocation` mitjançant `PaymentRepository`, que comprova saldo, estat fiscal i relació amb inscripció sota `FOR UPDATE`. El terminal positiu de l'auditoria va dins la transacció mitjançant callback; no afirmar que tots els fallits siguin persistits si fallés la pròpia auditoria.
5. **Cobertura i vies compartides:** `ConfirmedReceiptInvoiceRoutingPolicy` i `InstallmentInvoiceCoveragePlanner` són polítiques pures, **no executors**. Redsys requereix intenció i callback validats; PACK/GRUP amb factura ja emesa exigeix executor compartit verificat, titularitat acreditada i lots per matrícula. El circuit compartit opt-in a SIF ha estat incorporat per PR específiques, però segueix amb gates i E2E pendents, sense habilitar-lo en aquest lot.
6. **Documents i notificacions:** emetre una F1 nova depèn de l'orquestració fiscal corresponent, no de la via genèrica `registerPayment`. PDF/QR/cadena/AEAT només per factura efectivament emesa, seguint workers documentals/AEAT independents. Els productors d'outbox PACK/GRUP i la projecció WEB posterior a commit són dependències separades; no hi ha cap prova que el cobrament d'UC-023 des de la pantalla bloquejada produeixi un correu, PDF o sincronització real.

**Errors i recuperació:** mètode no POST 405, JSON/invocació invàlids 422, manca d'HMAC/rol 401/403, inscripció/import no vàlids 422, cobertura o font compartida/rectificada/reconciliació inconsistent 409; si la pantalla roman en consolidació, 503 abans de qualsevol crida SIF. Reintent amb mateixa clau i payload materialment idèntic retorna el resultat existent; reutilització conflictiva de clau/referència o doble imputació queda bloquejada. Fallada durant persistència transaccional: rollback; caiguda postcommit requereix consulta/replay del resultat immutable, no repetir emissió. Validació MySQL real de concurrència/rollback/replay pendent.

## Matriu de procedència i promoció

| Fitxer/perímetre | Estat del tall | Tractament |
| --- | --- | --- |
| `sif/src/Service/ManualInstallmentPaymentPayloadBuilder.php` | **ADAPTAT en aquesta branca**; main blob `450bda0c309f06539ea61ea8d6ef951c5353a0f4` | Impedeix truncar `id_insc` decimal, exponencial, float o desbordat abans de derivar idempotència. No canvia identitat de fraccions vàlides. |
| `sif/tests/Unit/ManualInstallmentPaymentPayloadBuilderTest.php` | **ADAPTAT en aquesta branca**; main blob `48bd14235bf01ad069ffc9d6dc3a1e5c3288e516` | Afegeix tests d'entrades ambigües, overflow i compatibilitat string decimal canònic. |
| `sif/public/api/payments/installment.php`, `InternalInstallmentPaymentGateway`, `ManualInstallmentPaymentService`, `PaymentService` | **JA CONSOLIDATS a main** com a codi; execució del circuit sencer no acreditada | Preservar HMAC, rols, idempotència i auditoria, sense segon endpoint. |
| `intranet/SifPaymentWorkspace.php` | **JA CONSOLIDAT**; blob `06d007416e9bbb8e924ebd4006e7bc3d97d63867` idèntic a `codi-drive/intranet-actual/SifPaymentWorkspace.php` | No copiar de nou. |
| `intranet/SifInternalApiClient.php` | **ADAPTAT** respecte `codi-drive/intranet-actual/SifInternalApiClient.php` | Inclou dependències i rutes actuals; diferència textual no implica defecte. |
| `intranet/js/alumnes-pagaments.js` | **ADAPTAT** respecte `codi-drive/intranet-actual/js/alumnes-pagaments.js` | Rutes relatives/CSRF moderns; no restaurar URL fixa PROD. |
| `intranet/alumnes-pagaments.php` i `intranet/ajax/alumnes/efectuarPagament.php` | **PENDENT DE PROMOCIÓ FUNCIONAL/RELEASE**, amb 503 defensiu a main | No eliminar guard per copiar versions codi-drive sense comprovació de dependències/autorització. |
| `codi-drive/intranet-actual/SifInternalInstallmentClient.php` | **PENDENT DE DETERMINAR** si cal adaptador específic | No existeix al canal canònic; el client genèric ja suporta pagaments signats. Revisar consumidor abans de promocionar, no duplicar APIs. |
| `original/intranet/ajax/alumnes/efectuarPagament.php` | **SUBSTITUÏT**, històric | GET i mutació legacy; no recuperar vies fiscals anteriors ni les seves escriptures. |
| Dossier històric UC-023 i els nou dossiers datats de `documentacio/04-casos-us/UC-023/` | **HISTÒRIC PRESERVAT / REVALIDACIÓ SELECTIVA** | Aquesta nota és el tall nou, sense aprovar retroactivament les conclusions de PR antigues. |

## Solapaments, PR i estat real

- **Integrat en main (històric de PR fusionades):** #154, #664, #665, #670, #673, #675, #681, #695, #701, #704, #707, #711, #719, #742, #754, #757, #788 i #840. La fusió no acredita PHP/MySQL/FTP/AEAT/E2E.
- **Arxivades/superades, NO fusionades:** #622, #631, #667, #687, #690 i #861 (darrer **SUPERAT PER #899**). Preservar la procedència; no recuperar branques antigues en bloc.
- **Fronts oberts separats al tall:** #835 (cobrament mixt CURS/JORNADA), #868 (checkout fraccionat PACK), #882 (outbox GRUP), #899 (identitat pagador precharge); #702 segueix els deutes E2E d'atribució econòmica i lifecycle. No modificar els seus fitxers ni implementar executor en competència.
- **No implementat/completament acreditat:** habilitació segura de tota la pantalla INTRANET, cobrament posterior a baixa/canvi/compensació/devolució amb família fiscal activa reconciliada, i alguns casos PACK multi-receptor. Un 409 protector és comportament deliberat, no motiu per treure'l.

## Defecte acotat i proves

**Reproduït en PHP 8.4 local aïllat sobre la funció anterior de `requiredInt`:** l'antic `is_numeric` més cast transforma `'7.8'` en matrícula 7, `'1e2'` en 100 i pot saturar cadenes enteres enormes; això altera la relació factura/inscripció i la clau de fracció. La correcció segueix el contracte existent de `PaymentPayloadValidator::positiveInteger`: int positiu o string decimal canònic dins `PHP_INT_MAX`; cap cast amb pèrdua.

**Static/revisió de codi:** el canvi només afecta el parser `id_insc` i les regressions; no modifica constructor de CHARGE, assignacions, flags ni DDL. **Proves PHP del repositori i CI:** NO EXECUTADES per falta d'un checkout executiu de la branca en el runner actual; no declarar PASS de tests només perquè hi ha mètodes nous. **Proves d'entorn diferides:** MySQL 8 en `sif_test*` (dos processos, 0,01/0,02, descomptes, saldo i locks), intent/replay, doble webhook Redsys i `DS_ORDER`, família fiscal transformada, outbox després del commit, sincronització WEB, PDF/QR, AEAT, PRE i permisos/intranet HTTP.

## Gate d'acceptació i resultat

La PR és **candidata de codi/documentació**, no un GO de l'UC. Abans d'integrar: executar `php -l` dels PHP tocats, mètodes de `ManualInstallmentPaymentPayloadBuilderTest`, suites de `ManualInstallmentPaymentServiceTest` i `InternalInstallmentPaymentGatewayTest`; revisar PR concurrents. Per activar UC-023: recuperar de manera autoritzada el canal intranet complet, validar la configuració de rutes HMAC i rols, MySQL de dues sessions, cobrament manual/replay/rollback amb dades sintètiques, cobertura fiscal i confirmació d'outbox i projecció. **DESPLEGAT: no.**

## Seguiment 16/10/2026 — regressió de compatibilitat

A la mateixa PR #929 s'ha afegit `testCanonicalInscriptionAliasesKeepTheSamePaymentIdentity` a `sif/tests/Unit/ManualInstallmentPaymentPayloadBuilderTest.php`: verifica que `id_insc`, `id_inscripcio` i `inscription_id` amb valor decimal canònic `77` conserven el mateix `inscription_id`, `idempotency_key` i `provider_ref`, i passen pel validador. No es canvia el parser, l'API, l'estructura de pagaments ni cap clau històrica. La regressió **s'ha afegit, però encara no s'ha executat** en un checkout complet del repositori: resultat de test **NO EXECUTAT**, no PASS. Es mantenen els gates PHP/MySQL/E2E i la prohibició de desbloquejar INTRANET o fusionar sense autorització.

## Seguiment 16/10/2026 — protecció del tipus d'assignació de UC-023

**Defecte nou confirmat per lectura directa de l'execució SIF:** `ManualInstallmentPaymentPayloadBuilder::forExistingInvoice` acceptava `allocation_type` arbitrari procedent d'`input`. `PaymentPayloadValidator` només exigeix `inscription_id` quan troba una assignació `INSTALLMENT_PAYMENT`; `PaymentRepository::assertInstallmentAllocationsAllowed` retorna sense validar la relació amb la matrícula si cap assignació porta **exactament** aquest tipus. Una crida a `/api/payments/installment.php` que aportés `allocation_type=INVOICE_PAYMENT` podia saltar la comprovació específica d'atribució de la UC; la verificació de saldo de factura és un control diferent i no substitueix la de titularitat de la inscripció.

**Correcció en aquesta PR, sense alterar altres fronts:** `sif/src/Service/ManualInstallmentPaymentPayloadBuilder.php` fixa sempre `INSTALLMENT_PAYMENT`. Si l'entrada especifica un valor diferent, o un tipus PHP incompatible, falla amb 422; s'admeten absència, `null`, buit i el valor canònic. No es canvien imports, referències, estructura d'assignació, `idempotency_key`, endpoints, DDL ni el bloqueig 503 d'INTRANET. `sif/tests/Unit/ManualInstallmentPaymentPayloadBuilderTest.php` inclou regressions positives i negatives. El comprovador executable `sif/tests/run-uc023-payload-no-db.php` facilita la revisió sense BD.

**Evidència executada real, acotada:** PHP CLI 8.4.24, `php -l` sobre el constructor i el comprovador **PASS**, execució directa `php sif/tests/run-uc023-payload-no-db.php` **39 PASS / 0 FAIL**. Comprovació de bytes: constructor `70f127e35e5dd98f05271465454aaddc14f1ac65`, comprovador `c8eb725b36076ac96f0e86e80e241315bc91c74b`, excepció `666b776e462322f5112b52908a178e9a026cc979`, autoload `90a706911186688d3f4e81cdcd3ef137dddadbd8`; les còpies temporals executades coincideixen amb aquests Git blob SHA. Sense credencials, connexions ni canvis en cap BD.

**Gates encara NO EXECUTATS:** classe de test unitari completa dins el runner oficial (extensions `pdo_mysql`/`mbstring` absents a aquest runtime); tests d'integració `ManualInstallmentPaymentServiceTest` i `InternalInstallmentPaymentGatewayTest`; MySQL/dues sessions, autenticació HMAC/rols, transaccions, recuperació després de COMMIT, E2E/PRE/PROD. El resultat no és GO funcional ni d'entorn.

**Dependència transversal no absorbida en UC-023:** `PaymentPayloadValidator.php` detecta `INSTALLMENT_PAYMENT` comparant `strtoupper(trim(allocation_type))`, però `PaymentRepository.php::assertInstallmentAllocationsAllowed` només compara el text exacte. A la ruta genèrica de registre, `allocation_type='installment_payment'` pot passar les comprovacions de format del validador sense activar la comprovació d'inscripció del repositori. Prova a afegir pel front propietari: payload genèric amb tipus en minúscules i matrícula aliena; exigir denegació abans de persistir. **No s'editen aquestes dues classes compartides** aquí, ni `intranet/SifPaymentWorkspace.php`, que està modificat per la PR #903. Reconciliar canonicitat, efectes sobre payload hash/idempotència i compatibilitat abans de tocar el ledger compartit.

**Estat:** codi i documentació en PR #929, no integrat a `main`; cap merge, activació de canal, FTP, migració o desplegament.


## Reauditoria independent 16/10/2026 — main ac7ca979, sense cutover

**Aquest tall SUPERCEDEIX les afirmacions de vigència del tall anterior només en els punts revalidats a continuació; l'històric es conserva.** La qualificació d'una PR com oberta al 15/10 no descriu necessàriament el seu estat actual. Regles DEC-GOV-2026-10-11-01 i DEC-FRAC-2026-10-11-01..06 sense canvis; cap nova decisió fiscal, activació ni excepció de proves.

### SHA i abast comprovats

- Main fixat: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.
- PR #929 existent, OPEN/DRAFT, no fusionada: HEAD inicial `10b252b0bee3571f1307b511bfa14ec9033a433c`. Comparació amb el main fixat: **10 ahead / 259 behind**, quatre fitxers de delta; cal reconciliar contra main abans d'integrar.
- Constructor main `450bda0c309f06539ea61ea8d6ef951c5353a0f4`; constructor de la PR `70f127e35e5dd98f05271465454aaddc14f1ac65`. Les dues correccions de matrícula/tipus d'assignació **encara no són a aquest main**.
- Endpoint `sif/public/api/payments/installment.php` `a9b3dbe551139fe7ca6d7e0d3309c3a4f00e5ef8` i `ManualInstallmentPaymentService` `64edd6ac5adb4739ea95ef66d70370147f694351`: mateixos blobs en el main actual i la PR. Gateway main `1e641253b188505f7fd0b0a62cf303b122a5232f`.
- Dependències compartides revisades a main: `PaymentPayloadValidator` `b27292b18847b1bcac4a00513e8c445e14a5a573`, `PaymentRepository` `4071b452edd61bfe9c9f59756daf01061ef8c104`, `PaymentService` `7688c46987764e4b2bb23aaf5e269755c61aa20e`, `InstallmentPaymentAuditTrail` `12be36d80ac5a584a84c7f14da5fa7c9eb6b497c`.
- Fonts documentals rellegides: AGENTS, README arrel/documentació/SIF/intranet, registre, protocol, decisions de fraccionament, plantilla PR, fitxa històrica UC-023 i dossiers 12/10 d'atribució compartida, revalidació #664/#665 i ruta signada de participants. Cap promoció literal d'una fitxa antiga.

### Recorregut i límits revalidats

La pantalla i AJAX canònics continuen retornant 503 abans d'includes, sessió o crides SIF. La seva resta de codi usa `SifPaymentWorkspace` i `SifInternalApiClient::registerPayment`, ruta **genèrica** `/api/payments/register.php`; no és una prova que consumeixin la ruta dedicada UC-023. Aquesta última és POST `/api/payments/installment.php`, `action=register`, HMAC, actor i rol autenticats, gateway, servei manual, constructor, PaymentService i PaymentRepository. L'actor del servidor substitueix l'usuari d'entrada.

La creació comprova saldo i relació `fact_rels: INSCRIPCIO/ORIGIN` amb factura bloquejada, i escriu `payment_transaction`, `payment_allocation` i claims externs en transacció. L'auditoria positiva s'afegeix pel callback abans de commit: CREATE/SUCCEEDED o IDEMPOTENCY_REUSE/REUSED. REQUESTED queda fora de la transacció de cobrament; el registre de fallada és best effort i pot fallar. No prometre un terminal per cada intent si la BD/auditoria falla.

PaymentService diferencia clau repetida, rebut extern existent i creació. Les col·lisions de creació són recuperades després de rollback al savepoint; una excepció del callback no es tracta com una col·lisió econòmica. Els reusos tenen savepoint propi. Un reintent postcommit necessita recuperar el rebut i respectar hash/versionat i semàntica d'assignacions; no regenerar una F1 ni alterar el rebut original. Això és lectura de codi, sense prova MySQL de concurrència/rollback.

El registre sobre factura existent no emet F1, no genera PDF/QR ni envia SMTP per si mateix. Nova cobertura, PDF/cadena/AEAT, outbox i projecció WEB pertanyen als circuits fiscals i productors específics. La seva existència o fusió no acredita el consumidor intranet bloquejat.

### Procedència contrastada, sense còpies indiscriminades

| Fitxer | Classificació al nou tall | Evidència / acció |
| --- | --- | --- |
| `ManualInstallmentPaymentPayloadBuilder.php` | ADAPTAT, pendent d'integració #929 | Preservades les correccions existents, cap segon constructor. |
| `ManualInstallmentPaymentPayloadBuilderTest.php` | ADAPTAT en #929 | Blob `cce24c72b1698684df2cc0d9b5d126cf1fce6119`; lint executat. |
| `run-uc023-payload-no-db.php` | ADAPTAT en aquesta continuació de #929 | 13 comprovacions noves: precedència del rebut extern, àlies, null i PHP_INT_MAX. |
| `intranet/SifPaymentWorkspace.php` | JA CONSOLIDAT respecte de codi-drive; altres correccions en #903 | Main i codi-drive `06d007416e9bbb8e924ebd4006e7bc3d97d63867`. No sobreescriure amb una còpia font. |
| `intranet/SifInternalApiClient.php` | ADAPTAT | Main `fbca76559595e4649167b1caaa06c81fd45c4cb5`, font `3744c655b8c044c704655634f112035ce7dc177e`; conserva rutes compartides modernes. |
| `intranet/js/alumnes-pagaments.js` | ADAPTAT; front #903 | Main `bb2e2f49dc56b0509e295abbed99abd3ab19f414`, font `ae4c48f87d5487d4a6085205ac9a11f6e05acf90`. No editar en competència. |
| Pantalla i AJAX intranet | PENDENTS DE PROMOCIÓ FUNCIONAL/RELEASE | Main `a8d690f915b39c18cd83def7552cb2197a1d25b3` i `d79af654a4caccc6764b646f9cd3649641b5d4b8`; 503 CLI comprovat. |
| Client específic de codi-drive | PENDENT DE DETERMINAR | `2becdf0c77a95c0cdaba74c6b66d182398de8bdc`: signa envelope dedicat `action/input`; no és intercanviable automàticament amb registerPayment genèric. Cal escollir consumidor en release coordinada. |
| `original/intranet/ajax/alumnes/efectuarPagament.php` | SUBSTITUÏT | `ff46d67acc3e3a85ccca76b13b9add6f3d55deb3`, GET/sessió serialitzada/escriptura legacy. Només referència, mai restaurar. |

### PR: estat consultat de nou, sense atribuir desplegament

**SUPERADA PER aquesta consulta:** #835 (CURS/JORNADA, HEAD `d4e8ea6dac6350ec091f5e60e622f29a93f2593c`) i #838 (writer WEB, HEAD `2294b6a53b8c63a63d15b04d63a4830c9ca9afa6`) estan **CLOSED/MERGED**. Ja no són pendents d'integració; la seva validació efectiva per UC-023 continua separada.

OPEN i no fusionades: #868 `96ae7ec919ca0958d020e93e295057b677d294cf`; #882 `2eadce6db2aa0f5c8c7e531a8e16fb552a156231`; #899 `389b28aabfac7bf73a3e223b7c324ab48db8a330`; #903 `6110e2808ada517a52d37796dda195e108357cc4`; #902 `7bd5c3344b1dd2eb8cb10776cbb77b44ed3b34e1`. No editar els seus workers, outbox, SMTP o workspace. #702 és un **issue OPEN** de seguiment lifecycle/E2E, no una PR: hi ha connector manual compartit integrat, però el nou CHARGE després de transformació i la bateria E01–E13 encara tenen pendents; no retirar els guards.

### Proves executades en aquesta sessió

Runtime real: **PHP CLI 8.3.6**, sense `mbstring` ni `pdo_mysql`. Còpia selectiva de fitxers Git, no checkout integral, sense credencials ni connexions a BD. Constructor, autoload i excepció verificats per Git blob SHA abans d'executar.

| Comprovació | Resultat |
| --- | --- |
| Runner inicial de #929, 39 comprovacions | PASS 39 / FAIL 0 |
| Runner ampliat contra constructor de #929 | **PASS 52 / FAIL 0**, exit 0 |
| Mateix runner contra constructor de main fixat | **PASS 41 / FAIL 11**, exit 1; control negatiu esperat que reprodueix els dos defectes; també warning de cast d'array del codi antic |
| `php -l` constructor, classe unitària i runner | **PASS 3/3** |
| Inclusió CLI de pantalla i AJAX canònics | **PASS 503 + return 2/2**; no HTTP real ni navegador |
| Classe unitària completa amb PaymentPayloadValidator | **NO EXECUTAT**, requereix mbstring |
| Integració ManualInstallmentPaymentServiceTest / InternalInstallmentPaymentGatewayTest | **NO EXECUTAT**, requereix pdo_mysql/MySQL 8 i fixtures controlades |
| CI GitHub, dues sessions MySQL, HMAC/HTTP, navegador, SMTP, PDF/QR/AEAT, PRE/PROD | **NO EXECUTAT** |

Runner publicat al commit `1c4a982cc89c6e40a95aa65fe17dd13ddbff0802`, blob exacte provat `7864a2e8983ce384c4ac18709d7eb0469ebee7b5`. No s'han utilitzat polyfills per simular extensions ni comptat controls estàtics com a integració PASS.

### Defectes/dependències encara per resoldre

1. **Canonicitat genèrica d'assignació:** persisteix la discrepància de majúscules entre PaymentPayloadValidator i PaymentRepository descrita més amunt. #929 tanca la via dedicada; no resol la ruta genèrica. Coordinar amb el consumidor #903 i el front de ledger UC-002. Prova pendent: tipus minúscul + matrícula aliena, denegació sense persistència. Reconciliar hashes antics abans de normalitzar payloads.
2. **Expectatives d'integració desfasades (revisió estàtica, no FAIL MySQL executat):** InternalInstallmentPaymentGatewayTest::testRegistersWithAuthenticatedActorAsAuthoritativeUser aporta `reference=TRF-AUDIT-001` però espera PROVIDER_REF sintètic. El constructor canònic el retira i PaymentRepository insereix null. El nou runner demostra la precedència del rebut extern; cal ajustar la fixture/assertion i executar el test complet abans de declarar-lo PASS. ManualInstallmentPaymentServiceTest també espera reconciliar un rebut ordinari INVOICE_PAYMENT com a INSTALLMENT_PAYMENT, mentre PaymentService::assertSameEconomicReceipt exigeix semàntica d'assignació idèntica. No relaxar aquesta barrera per fer verd el test: revisar el contracte amb el front de reconciliació.
3. **Traça d'àlies:** el constructor admet id_insc/id_inscripcio/inscription_id i amount/import/pagament, però InstallmentPaymentAuditTrail::context només pren id_insc/amount i fa cast previ. Amb àlies vàlids la traça pot tenir inscripció 0/import buit mentre el pagament porta 77/40.00. Regressió pendent sobre context + terminal real; coordinar amb la traça UC-086/#927, sense donar la correcció per integrada. Aquesta sessió no canvia el productor compartit.
4. **Canal i dades:** release intranet amb sessió/ACL/CSRF, contracte de ruta dedicada o genèrica, HMAC/host/path/key-id/rols per entorn i recursos complets. Inspeccionar fact_rels i rebuts històrics amb dades autoritzades; no deduir migració absent de notes antigues. Credencials fora del repositori. No activar flags en aquest lot.
5. **Entorn/fiscalitat:** MySQL 8 a sif_test aïllat i dues sessions, replay després de commit, conflicte, rollback d'auditoria i rebuts externs, fraccions amb descomptes, PACK/GRUP/USOC i lifecycle segons #702. Després projecció WEB, outbox, documents i qualificació fiscal per cas; **PENDENT VALIDACIÓ FISCAL** quan correspongui. Les verificacions d'entorn ajornades continuen ajornades.

**Resultat:** continuació de la PR #929, cap implementació competidora ni còpia de codi-drive/original. DOCUMENTAT i tests ampliats en branca; correccions runtime de #929 no integrades al main revisat; PROVAT només en els controls locals indicats; VERIFICAT en entorn complet i DESPLEGAT: no. **UC-023 PARCIAL / NO-GO**, sense merge, desplegament, FTP, DDL, migració, correu real ni flags.


## Continuació d'implementació 16/10/2026 — nucli UC-023 i regressions executades

**SUPERADA PER aquest lot** la qualificació de «pendent de codi» dels punts 1, 2 i 3 de la reauditoria anterior, exclusivament pels canvis següents. No se substitueixen els bloquejos de canal, lifecycle o entorn. Baseline inalterada: `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. Procedència de la candidata anterior: `a5d56639d69ffe3ff8e9d2160a83293541d3de2e`, preservada en una branca d'arxiu abans de reconciliar #929 amb main. Cap merge ni nova regla fiscal.

### Codi implementat i responsabilitats

1. **PaymentRepository — atribució sense salt per capitalització.** Els dos punts de detecció de fracció de `assertInstallmentAllocationsAllowed` reconeixen `strtoupper(trim(allocation_type))`, igual que PaymentPayloadValidator. Una entrada genèrica amb `installment_payment` ja no eludeix la comprovació de `fact_rels` ni el saldo. **No es normalitza ni reescriu el payload, el hash, la clau ni el tipus emmagatzemat**: només s'alinea la selecció del guard. Les regles de reús immutable continuen a PaymentService, que no es modifica.
2. **InstallmentPaymentAuditTrail — identitat i àlies coherents.** REQUESTED i errors reconeixen les mateixes prioritats d'àlies d'inscripció, import, operació i rebut que el constructor. Un id decimal, exponencial, bool, array o desbordat queda com a identitat no vàlida/null a la traça, sense atribuir-lo a una matrícula truncada. Un primer àlies present amb null no és substituït silenciosament per un altre, igual que al constructor. Els terminals CREATE/REUSED prenen matrícula i import del payload validat del ledger; un context inicial antic no els pot falsejar. Un terminal sense identitat/import canònics es rebutja abans d'escriure cap esdeveniment d'èxit. Es manté el hash del rebut, no s'hi afegeixen dades bancàries en clar.
3. **ManualInstallmentPaymentPayloadBuilder — imports no monetaris.** Rebutja bool, array i objecte abans de convertir a string. Abans `true` podia transformar-se en 1 EUR; ara retorna 422. Manté els tipus monetaris admesos pel validador existent (string/int/float amb decimal vàlid), sense arrodoniment nou. Preservades les correccions prèvies d'ID i allocation_type i totes les claus idempotents vàlides.
4. **Fixtures d'integració específiques.** InternalInstallmentPaymentGatewayTest comprova PROVIDER_REF null i REFERENCIA_BANCARIA original quan hi ha una referència bancària. Les proves positives de reús de transferència/DS_ORDER parteixen d'una assignació INSTALLMENT_PAYMENT real, amb matrícula explícita. Nova prova negativa d'un rebut ordinari: 409 i conservació d'un únic pagament i del seu tipus INVOICE_PAYMENT. **No es relaxa PaymentService::assertSameEconomicReceipt per fer passar els tests.**

Els canvis de PaymentRepository i AuditTrail parteixen dels seus blobs del main fixat, no de versions antigues de la branca. Comparats els fitxers de #927, #903, #911, #916 i fronts relacionats #939/#879/#871/#865/#880/#852/#843/#976/#899/#884. El productor AuditTrail no està modificat per #927 (que té el repositori d'events), i aquest lot no edita aquell repositori. **#903 ja modifica el formulari, AJAX i workspace; #852 modifica SifInternalApiClient**: cap d'aquests fitxers s'edita aquí. No hi ha desenvolupament a codi-drive ni canvis a original.

### Proves reproduïbles del codi real

S'afegeix `php sif/tests/run-uc023-unit-no-db.php`, amb **mbstring nativa obligatòria** i exit 2 si falta. No utilitza polyfills. El runner carrega les classes i assertions reals; el PDO enregistrador no obre connexions ni executa SQL.

- **20 tests PASS / 0 FAIL**, PHP CLI 8.3.6 amb mbstring nativa carregada: 8 del constructor, 1 de capitalització/guard de pertinença, 4 de traça, 4 de denegació/validació del gateway i 3 de semàntica de rebut.
- **52 comprovacions PASS / 0 FAIL** del runner de payload anterior, preservat.
- **Control negatiu contra els tres fitxers runtime originals de main:** 11 tests PASS / **9 FAIL**, exit 1. Reprodueix el salt per minúscules, casts d'ID/import, àlies perduts i terminal deslligat del ledger. Mateixos tests, sense alterar les expectatives.
- **php -l: 13/13 PASS**, incloses les dues classes d'integració modificades. El lint no equival a executar-les amb MySQL.
- Prova de pertinença: el guard real demana factura amb FOR UPDATE i relació factura/matrícula per totes les formes reconegudes, i rebutja matrícula aliena amb 409. El payload continua idèntic i el recorder només rep SELECT. És una prova unitària del guard per reflexió, **no una transacció MySQL**.
- Proves de terminals: el productor real escriu matrícula/import del ledger a payment_action_event, operational_event i sif_audit_event (writer d'events injectat i SQL dels altres dos repositoris enregistrat). CREATE i REUSED tenen impacte econòmic PAYMENT i NONE respectivament.
- Gateway: manca de rol, identificació ambigua de factura, input incorrecte i request autenticat absent; comprovades les traces esperades i absència d'accés al ledger de diners. No és una prova d'HMAC o HTTP.
- Semàntica: la funció real de PaymentService rebutja un rebut pendent, import diferent o INVOICE_PAYMENT reutilitzat com a fracció, abans de crear aliases o diners.

**NO EXECUTAT:** les classes d'integració MySQL modificades, transaccions/rollback/dues sessions en MySQL 8, suite completa del repositori, HTTP/HMAC/CSRF, navegador, SMTP, AEAT, PDF/QR i PRE/PROD. No s'ha aplicat DDL ni cap migració a una BD local o remota. Les verificacions d'entorn ajornades continuen ajornades.

### Estat final del desenvolupament d'aquest lot

| Perímetre | Estat |
| --- | --- |
| Endpoint dedicat, gateway, servei manual i registre sobre factura existent | Implementats al main de base; guards/traça complementats en #929 |
| ID exacte, tipus fix, import no monetari, capitalització genèrica i identitat de traça | IMPLEMENTAT a la candidata #929, amb regressions locals PASS |
| Fixtures específiques d'integració | CORREGIDES en codi; execució MySQL NO EXECUTADA |
| Connexió de la pantalla/AJAX al circuit final i recuperació de resposta | Dependència de #903; 503 preservat, cap implementació competidora |
| Client compartit i operacions relacionades | Dependència de #852; no substituït per un client font antic |
| Nou cobrament després de transformació fiscal/econòmica i variants compartides | Dependències lifecycle de #702 i fronts UC-006/021/015/016; guards conservats, no declarats executables |
| Integració a main / desplegament / dades / configuració efectiva | NO FETS en aquest lot |

Per tant, els defectes propis de constructor/ledger/traça assenyalats en aquest xat tenen correcció implementada i verificació unitària. **La UC completa encara no es pot declarar implementada de punta a punta**, perquè el consumidor que porta #903 continua bloquejat i els casos lifecycle/dependents no queden resolts per aquestes correccions. És una dependència concreta de codi/canal, no només una manca d'informe o una petició d'autorització nova. Continuar la integració coordinada d'aquests fronts i després les proves d'entorn; no retirar el 503 o els 409 per ocultar els pendents.


## Continuació de connexió dedicada — 16/10/2026

**SUPERADA PER [el contracte i recorregut coordinat amb #903](2026-10-16-connexio-workspace-dedicada.md)** la manca de derivació dedicada del workspace i el client «pendent de determinar» dels talls anteriors. El nou receptor preserva payload/hash i reutilitza el writer de fons. El consumidor s'adapta a la seva PR propietària, sense copiar el workspace ni editar el client compartit de #852. No se substitueixen les proves MySQL/E2E pendents ni els casos lifecycle; els 503 es mantenen.
