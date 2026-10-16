# UC-014 — auditoria nova i consolidació acotada PAY–SIF

**Data:** 14/10/2026. **Repositori:** `orgmeriemprismacat-del/verifactu`.
**Base revisada i reconsultada abans de publicar:** `main` = `78e6878c15b86092f80fc294c69df74a97a77d6c`; arbre `b67889ed369c932ac3bc1830112b423cca759050`.
**Conclusió:** correcció reproduïda i provada del client, documentació revalidada i històric conservat; UC encara oberta, **NO-GO de desplegament/activació**.

## 1. Abast i criteri de prova

Recorregut ordinari d'una inscripció CURS autoritzada: confirmació fiscal, preparació PAY, intenció, Redsys, liquidació completa/fraccionada/sobre factura prèvia/mixta, reintent, saldo WEB i productor de notificació. Es reconeixen UC-001 (alta prèvia), UC-003 (callback/worker), UC-004 (factura abans de cobrament), UC-019 (notificacions) i UC-023 (fraccions/cobertura) com a dependències. No es declara reauditada tota la implementació d'aquestes UC.

USOC, Alumne PrisMa, JASOM/UC-111, GRUP, PACK, REGAL i TALLER són bifurcacions o altres circuits: s'identifica la frontera però no es generalitza el resultat. UC-014a/#779 està ajornada; la #842 es va tancar sense merge, segons el commit de base. No es reobre.

S'han consultat `AGENTS.md`, els README de repositori/documentació/WEB/SIF, el registre de decisions (consulta amb sortida truncada, no lectura exhaustiva de tot el registre), el protocol de decisions, les decisions de fraccionament, els dossiers específics, la configuració d'entorns, el codi indicat a continuació i les PR relacionades. Les lectures parcials dels fitxers grans només acrediten els trams descrits. No hi ha clon complet ni execució de tot el repositori: el subconjunt local s'ha reconstruït des dels fitxers retornats pel connector i se n'han verificat els **blob SHA de Git** abans de provar-lo.

Regles conservades, sense nova decisió fiscal/comercial: `DEC-GOV-2026-10-11-01`; `DEC-UC014-PAY-INTENT-2026-10-12`; `DEC-PAY-BILLING-CONFIRM-2026-10-12-01`; [decisions de fraccionament del 11/10](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md). Es preserva que cobrament, factura i dret/fons no són el mateix, que el pagador declarat no prova el titular bancari i que la validació sintàctica no és validació fiscal definitiva.

## 2. Integració real i fronts no duplicats

| PR | SHA fixat | Estat observat i tractament |
| --- | --- | --- |
| #812 | head `65ffc539cad2c282aae96622364c3d3b414482e4`; merge `f9abbc8ad15cd0933f5873051d31ee8770f0c18f` | **Fusionada**. El codi de factura prèvia i projecció de saldo es comprova a `main`; el text antic de candidata no preval sobre aquest fet |
| #835 | `c777c30b60cd96d2d0750f12d8b59c47ff38102a` | Oberta/draft: cèntims exactes, descomptes, builders i proves de rebut mixt. No es modifica aquest front |
| #838 | `a34ace7af463409bf9fb43616672c80bd8edb37b` | Oberta/draft: writer durable de `web.fact_rels`. No es crea un writer paral·lel |
| #839 | `4ceea0efa037399eeabf02729420502fedf8e857` | Oberta/draft: custòdia legacy, journal signat i guards de worker. No es canvien callback, pàgina de checkout ni manifestos que ja porta |
| #841 | `44a1080dcbdb0238cd1023fb88e239b68007f40c` | Oberta/draft: consumer SMTP privat i verificació d'adjunt. No es crea un segon consumer |

S'han comparat els noms de fitxers de les PR #835/#838/#839/#841; també s'ha consultat la llista de #852 únicament per identificar propietat de fitxers compartits com `InvoiceService.php`, no per auditar el procés escolar. La cerca de PR obertes que esmenten `SifRedsysCourseIntentClient` no ha retornat coincidències. Aquesta cerca textual no és una garantia sobre feina encara no publicada. El client i el test nous no coincideixen amb els fitxers dels fronts identificats.

## 3. Traça del recorregut inspeccionat

### Entrada, dades confirmades i intenció

`web/PagamentCursAutomatic.php` llegeix la inscripció per IDPAG i les dades del curs. El tram inicial inspeccionat exigeix una única inscripció; l'alta que l'ha creat no es reprova aquí. La seqüència documentada i connectada a PAY és POST `/confirmarFacturacioAuto/` → `/efectPagAuto/`.

`web/CourseCheckoutPostGuard.php` exigeix POST, verifica `CourseCheckoutToken` abans de cridar el lector autoritatiu i compara IDPAG, inscripció i import canònic. La criptografia interna del token és dependència, no una prova executada en aquest lot. `pagina_confirmar_facturacio_automatic.php` valida l'host/origen PAY, torna a autoritzar a BD i utilitza `inc/CourseBillingConfirmation.php`: sessió privada, CSRF, caducitat i nonce vinculat a token/identitat/import; separa destinatari fiscal i pagador declarat.

`pagina_efectuar_pagament_automatic.php` comprova la fase de tall, URLs del mateix entorn, autorització, revocació i confirmació abans de preparar la petició al client. Al `main` fixat, `0/0` conserva encara la via legacy històrica; `1/0` i `0/1` bloquegen, i `1/1` utilitza SIF. Això no és una autorització de mantenir o activar el legacy: la #839 proposa bloquejar nous checkouts legacy i preservar els callbacks antics. No se n'anticipa la integració.

`SifRedsysCourseIntentClient` envia el cos exacte, inclosa `billing_confirmation`, amb HMAC de petició i rol `PAYMENT_CHANNEL` a `/api/redsys/course-intent.php`. L'endpoint exigeix POST, autentica el cos original, valida el rol i connecta `RedsysCoursePaymentIntentService::createForPayCheckout`. El retorn utilitza TLS verificat; no s'afirma que la resposta tingui una signatura HMAC pròpia.

El servei normalitza la confirmació, rellegeix el context, serialitza per inscripció amb `GET_LOCK`, rebutja múltiples intencions sense resoldre i només reutilitza una pendent no caducada amb el mateix import, IDPAG, origen, EUR, terminal i snapshot fiscal/pagador. Conserva el primer timestamp congelat. La via ordinària torna a comprovar bloqueig, saldo reconciliat i `CourseBeforePaymentCollectionGuard`; `CourseReceiptCoveragePlanner` evita que una factura prèvia derivi silenciosament en una nova emissió. Es prepara l'operació comercial i es persisteix `redsys_payment_intent` abans de retornar l'ordre. Els builders/imports afectats per #835 no es reimplementen aquí.

### Redsys, liquidació i recuperació

PAY construeix el formulari amb l'ordre i l'import acceptats; la moneda de formulari és 978 i el contracte SIF és EUR. El callback natiu és `/api/redsys/callback.php`. Aquest verifica la signatura amb `RedsysSignatureValidator` i delega a `RedsysCallbackService`, connectat amb repositoris d'intenció, notificació, cua i incidències. No s'ha reauditada línia a línia tota la lògica interna del callback; els escenaris bancaris/revocació/concurrència continuen pendents i el reforç de #839 continua en branca.

El consumidor **realment connectat** és `sif/scripts/process-redsys-callback-queue.php` (CLI, amb guard de producció). Construeix `RedsysCallbackDispatcher` amb `RedsysCourseSettlementHandler`, `RedsysCourseInvoiceService`, `PaymentService` i assignació de fons; l'embolcalla amb `RedsysLegacySyncingProcessor` i després amb `RedsysCallbackWorker`. No s'ha executat el worker ni activat cap cron.

`RedsysCourseSettlementHandler` contrasta intenció immutable, hash de snapshot i notificació validada; serialitza per inscripció. Cerca primer un rebut ja confirmat pel mateix DS_ORDER i el reutilitza. Si tot el cobrament està cobert, registra el pagament sobre factura existent; si hi ha descobert, l'emissor genera només aquella part i liquida les assignacions dins el camí atòmic. El cas mixt no equival a emetre una factura per tot el rebut. El nucli complet d'`InvoiceService`/repositori fiscal és una dependència transitiva, no una nova auditoria exhaustiva en aquesta tasca.

`RedsysCallbackWorker` ja exigeix `ok=true`, `uuid_factura` i `uuid_payment` abans de marcar `PROCESSED` i passa `LOCKED_BY`/`ATTEMPTS` als canvis d'estat. Una claim obsoleta no modifica la del nou propietari. Errors funcionals 409/422 passen a incidència; errors tècnics tenen reintents limitats. Això desmenteix l'absència de fencing presentada pel dossier antic, però no substitueix la prova real de concurrència.

### Postcommit WEB, notificació, document i retorn

`RedsysLegacySyncingProcessor` crida `CourseLegacyPaymentSyncService` després del resultat SIF. Aquest exigeix lectura SIF fresca, obté el mutex compartit amb liquidació, bloqueja la fila WEB abans de sumar moviments confirmats i actualitza `inscripcions.PAGAMENT`, dates/estat aplicables i nota idempotent. Inclou el signe de devolucions; no utilitza `GREATEST` per impedir una disminució legítima. Una fallada deixa recuperable el job original, no autoritza reemetre ni cobrar de nou. Aquesta projecció **està integrada** i és diferent del writer de `web.fact_rels` de #838.

`CoursePaymentNotificationService` produeix `notification_outbox` amb clau `NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:<DS_ORDER>` i template v1 `COURSE_PAYMENT_CONFIRMED`. El destinatari actual és `ALUMNE`, resolt des del correu de la inscripció i comparat per hash; no es canvia silenciosament pel correu fiscal confirmat. Encolar no acredita lliurament SMTP. El consumer privat revisat a #841, l'adjunt `factura_documents` READY i la custòdia/hash del PDF continuen pendents d'integració/verificació aplicable. No s'ha generat ni contrastat cap PDF/QR ni enviament AEAT en aquest lot.

`RedsysCoursePaymentStatusService` existeix i només retorna CONFIRMED quan la cua consta PROCESSED amb els dos UUID. Tanmateix, `web/respostaOkPagamentAutomatic.php` i `js1619773569/mostrarRespostaOkPagamentAutomatic.min.js`, llegits íntegrament, no connecten aquesta consulta: mostren pendent de confirmació. **Límit real de retorn visual, no absència del servei backend.** La via antiga de `codi-drive` exigeix `order` i `idPag` en query i no es restaura perquè contradiu el contracte de privacitat vigent. Un retorn autenticat sense aquests identificadors públics queda pendent de determinar i d'assignar; aquesta auditoria no n'inventa la política.

## 4. Consolidació i procedència dels fitxers

«Ja consolidat» significa present i connectat al recorregut canònic inspeccionat, **no** que totes les proves d'entorn passin. «Pendent de promoció» no autoritza integrar una PR sense revisar-la.

| Fitxer o conjunt explícit necessari | Classificació i acció |
| --- | --- |
| `web/SifRedsysCourseIntentClient.php` | **Adaptat** en aquest lot sobre `main`, no substituït per la còpia més feble de `codi-drive` |
| `web/CourseCheckoutPostGuard.php` | **Ja consolidat**: contracte POST/identitat/lector autoritatiu inspeccionat |
| `web/CourseCheckoutToken.php`, `web/inc/JasomNovicePaymentGate.php`, `web/inc/PrismaPayUrls.php` | **Pendent de determinar** en profunditat: dependències existents del recorregut; no reauditades íntegrament ni substituïdes |
| `web/PagamentCursAutomatic.php` | **Adaptat existent**, lectura inicial contrastada; no promoció integral del fitxer d'origen |
| `web/pagina_confirmar_facturacio_automatic.php`, `web/inc/CourseBillingConfirmation.php` | **Ja consolidats**, confirmació server-side inspeccionada; sessió/navegador real pendent |
| `web/pagina_efectuar_pagament_automatic.php` | **Adaptat existent**; les correccions compartides de callback/cutover es deixen a #839 |
| `web/respostaOkPagamentAutomatic.php`, `web/js1619773569/mostrarRespostaOkPagamentAutomatic.min.js` | **Substituït** el retorn legacy per vista pendent sense identificadors en URL; no consulta d'estat connectada |
| `codi-drive/pay-prisma-cat-canvis-verifactu/CoursePaymentReturnStatus.php`, `SifRedsysCourseStatusClient.php` de la mateixa carpeta | Retorn **substituït / no promocionar tal qual**; el primer s'ha llegit, el segon només inventariat com a dependència de la via retirada |
| `sif/public/api/redsys/course-intent.php`, `sif/src/Service/CourseBillingConfirmationPolicy.php` | **Ja consolidats**, natius SIF; policy provada amb suites existents |
| `sif/src/Service/RedsysCoursePaymentIntentService.php` | **Ja consolidat** el camí actual; adaptacions monetàries **pendents de promoció** de #835 |
| `sif/public/api/redsys/callback.php`, `sif/scripts/process-redsys-callback-queue.php`, `sif/src/Service/RedsysCallbackWorker.php` | **Ja consolidat** l'encaminament/consum actual; custòdia i reforços d'evidència **pendents de promoció** de #839 |
| `sif/src/Service/RedsysCourseSettlementHandler.php`, `RedsysCourseInvoiceService.php` | **Ja consolidats**, revisats als trams de liquidació i replay; no trasplantar branques antigues |
| `sif/src/Service/RedsysLegacySyncingProcessor.php`, `CourseLegacyPaymentSyncService.php`, `CoursePaymentNotificationService.php` | **Ja consolidats**, projecció i productor contrastats; no confondre productor amb consumer |
| `sif/src/Service/RedsysCoursePaymentStatusService.php` | **Ja consolidat** com a servei backend; la connexió visual segura és **pendent de determinar** |
| `CourseBeforePaymentCollectionGuard`, `CourseReceiptCoveragePlanner`, `InvoiceService`, `PaymentService`, repositoris fiscals i assignació de fons | Existents i cridats; **pendent de determinar** la cobertura exhaustiva de les dependències transitives, no una declaració d'absència |
| Writer de #838 (`WebInvoiceRelationOutbox`, `WebInvoiceRelationWriter`, `sync-web-invoice-relations.php`) | **Pendent de promoció/verificació** del front existent, sense writer nou aquí |
| Consumer de #841 (`PrivatePaymentNotificationWorker`, `NotificationMailComposer`, `NotificationPhpMailerTransport`, `run-payment-notifications.php`) | **Pendent de promoció/verificació** del front existent, sense sender nou aquí |
| `web/tests/uc014_course_intent_client_contract_test.php` | **Consolidat en aquesta branca**: regressió nova sobre el client real, cURL fake, sense xarxa |
| Runner `sif/tests/run-course-billing-confirmation-pure.php` i tests existents de policy | **Ja consolidats** i reutilitzats; no es publica un runner duplicat |
| README UC-014 i aquest dossier | **Adaptats/revalidats**; la versió anterior es conserva íntegra com a històric |

Comparació d'origen fixada al mateix commit:

| Origen | Blob SHA | Contrast |
| --- | --- | --- |
| Client canònic de base | `f994115f1ce14dd0022532f39d6050fe11d8182a` | Ja conté confirmació fiscal, HMAC, restricció d'origen i comparació d'import, millor que la còpia d'origen |
| `codi-drive/pay-prisma-cat-canvis-verifactu/SifRedsysCourseIntentClient.php` | `81b6a19ce97c2f03a161fc4fe894abb2c1cc044b` | Sense confirmació fiscal i amb validació de resposta més feble; no restaurar |
| `codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php` | `a3a5620864a31368edae63c0cd378f57c8ea87aa` | Tram inicial conserva tracking i gates anteriors; no sobreescriure el checkout actual |
| `codi-drive/pay-prisma-cat-canvis-verifactu/CoursePaymentReturnStatus.php` | `efa16a7043b4316d33282789663982d3f38bd2ec` | Depèn de query `order`/`idPag`; política retirada, no promocionar |
| `original/web/pagina_efectuar_pagament_automatic.php` | `8f3487a2ecd45ba5852d6b84c693a486262fbbd0` | Tram inicial exposa valors POST al DOM i tracking; **substituït** pel recorregut canònic, sense restauració |

No es modifica `original/` ni `codi-drive/`. La divergència és en bona part una adaptació correcta, no un defecte. No s'han traslladat secrets, escriptures fiscals legacy ni assets de tracking d'aquestes fonts.

## 5. Defecte reproduït, correcció i proves

**UC014-CLIENT-01:** el client de base convertia la resposta abans de validar-la. Amb petició IDPAG `12`, acceptava una resposta sintètica `idpag=12.9`, perquè `is_numeric` més `(int)` reduïa ambdues identitats a 12. També validava còpies retallades/coercionades de camps i retornava el payload original; no contrastava EUR. És un defecte del contracte consumidor, **no una evidència d'un càrrec incorrecte real ni d'un atac observat**.

La correcció valida els valors rebuts sense retallar ni convertir: ID int/string exactament coincident, import decimal positiu canònic, ordre string Redsys, terminal string exacta i EUR. Rebutja entrades zero/no canòniques i terminal invàlid abans del transport; conserva la normalització preexistent de coma/espais de l'entrada monetària. El sobre d'error malformat es rebutja sense convertir arrays a string. No es modifiquen HMAC, rol, cos de confirmació, verificació TLS, timeouts, DB, emissió ni liquidació.

PHP CLI **8.4.24**, `-n`, dades sintètiques i cURL fake; cap HTTP/BD. Fitxers locals comparats amb el blob SHA de Git. El test nou rebutja executar-se amb l'extensió cURL carregada; aquella branca del guard no s'ha executat aquí perquè l'extensió no hi és. No s'ha provat TLS real: només les opcions i la destinació del client al transport fake.

| Prova executada | Resultat |
| --- | --- |
| Test nou, client original `f994115f...` | **FAIL reproduït:** 47 PASS / 29 FAIL / 76; 29 casos fallits, no 29 defectes independents |
| Mateix test, client corregit `a73b5e5c2c778aee88b9a0b6a3530b37da96c0af` | **PASS: 76/76**, inclosos límits monetaris, identitats no canòniques, tipus JSON, moneda, origen, errors, HMAC i confirmació |
| `php -n sif/tests/run-course-billing-confirmation-pure.php` existent | **PASS: 9/9** |
| Cinc mètodes existents de `CourseBillingConfirmationPolicyTest`, harness local sense BD | **PASS: 5/5**, cobertura parcialment coincident amb el runner anterior |
| `php -n -l` client i test nous | **PASS: 2/2** |
| Suite completa UC-014, MySQL real, races, Redsys sandbox, navegador, PDF/QR/AEAT, SMTP i CI remot | **NO EXECUTAT / no acreditat en aquest lot** |

Ordres, sortides exactes i hashes a [l'evidència JSON](2026-10-14-evidencia-contracte-client.json). No confondre lint ni una comprovació estàtica amb execució funcional. Les proves existents de policy no es modifiquen; el seu harness addicional és només local i no es publica com a segon runner canònic.

## 6. Pendents de codi, decisions i entorn

**Codi / altres fronts.** #835: seguir els imports que encara travessen `LegacyCourseSnapshotRepository`, `CoursePaymentCommercialStager`, `RedsysCoursePaymentIntentService`, `LegacyCourseInvoicePayloadBuilder`, `FiscalMapper` i l'allocator de components; la prova del client no valida el càlcul fiscal ni el cas de descompte 0,00. #838: l'outbox/worker de vincles de documents WEB encara no es pot considerar integrada pel fet d'existir la projecció de saldo. #839: provar signatura/custòdia, contradiccions, revocació i reintents/locks amb el callback i worker que porta aquella PR. #841: demostrar consumer i entrega SMTP/adjunt; no reobrir cap cobrament davant una fallada de correu. Cada front conserva els seus fitxers, proves i condicions de GO; aquí no se n'afirma l'execució ni es duplica la correcció.

**Decisions / límits.** Determinar el retorn visual autenticat compatible amb privacitat si forma part del tancament funcional; no reprendre la query legacy. Confirmar les validacions fiscals finals i classificacions aplicables pel circuit autoritzat, no inferir-les de regex de NIF. El correu del productor actual s'adreça a l'alumne: qualsevol canvi de destinatari és una decisió diferenciada, no un ajust implícit d'aquesta PR.

**Configuració i dades posteriors, sempre amb autorització.** Confirmar parelles WEB-DEV `web_dev` → PAY-DEV `sif_dev` i WEB-PRE `web_pre` → PAY-PRE `sif_pre`, host i DocumentRoot real, secrets privats HMAC/Redsys per entorn, callback/return/gateway esperats, terminal/moneda, extensió cURL/PDO i sessions segures. Verificar físicament taules i dades sintètiques consistents, IDPAG/inscripció únics, saldo/cobertura/factures prèvies, intents pendents i drenatge. Les notes antigues que descrivien BDs buides no acrediten l'estat actual. Aquest lot no conclou res sobre imports/migracions històriques a partir d'aquelles notes.

**Proves d'entorn ajornades.** Es manté el procediment del [dossier E2E](09-verificacio-e2e-checkout-pay-2026-10-12.md): FTPS + navegador + phpMyAdmin al hosting, no shell inventada ni endpoint que executi workers. No es reutilitzen com a fets actuals els bloquejos d'overlay descrits en un tall antic sense tornar-los a verificar. `run-uc014-tests.php` executa `TestDatabase::fresh()`; queda NO EXECUTADA fins a disposar d'executor autoritzat i BD `sif_test*` aïllada. No executar-la sobre `sif_dev`, `sif_pre` o `factures` ni com a URL pública.

La validació posterior ha d'incloure doble POST amb dos clients MySQL, replay abans/després del commit, canvi d'import/destinatari, caducitat/REVIEW/cancel·lació, callback repetit o contradictori, factura prèvia i rebut mixt amb assignacions quadrades, fallada WEB postcommit, cron real, recuperació sense duplicats, PDF privat READY/hash/QR, outbox/SMTP i AEAT separadament. No s'ha fet cap merge, FTP, desplegament, migració ni activació de flags. La publicació d'aquesta branca/PR no tanca UC-014.
