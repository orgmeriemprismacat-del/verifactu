# UC-016 · Reauditoria independent del recorregut GRUP i consolidació del formulari HTML · 17/10/2026

**Tall:** main@489c2bcff4a1dae1b95c369c171e817f199a1142; AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef. Branca pròpia: audit/uc016-group-view-hidden-fields-20261017. **NO MERGE, NO DESPLEGAMENT, NO FTP, NO MIGRACIONS, NO FLAGS.** L'auditoria no equival a UC acabada.

**Abast:** UC-016 GRUP ordinari, entrades/representació compartides amb PACK, confirmació, checkout PAY→SIF, Redsys, assentament/recuperació, notificació privada i retorn d'estat. UC-016A/B (altes/baixes), UC-112 (renovació), UC-088 (multireceptor) i UC-019 (transport de correu) són dependències o fronts propietaris; no se'n dupliquen executors.

## Decisions i vigència

Revisats [protocol DEC-GOV-2026-10-11-01](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [registre canònic](../../../00-control/01-governanca/registre-decisions.md), [DEC-FRAC-2026-10-11-01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md) i [DEC-INT-PACK-GRUP-2026-10-12-01](../../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md).

La regla genèrica **una factura obligatòria per IDPAG** de la PR #240 està **SUPERADA PER DEC-INT-PACK-GRUP-2026-10-12-01**. Un rebut real implica un CHARGE, imputable a N factures legítimes; només es pot emetre la part nova sense cobertura prèvia, quan fiscalment correspon. Una factura comuna és una variant, no una obligació. Receptors fiscals múltiples sense connector complet: REVIEW/fail-closed i **PENDENT VALIDACIÓ FISCAL**. Aquest canvi no crea cap regla nova de cobrament o fiscalitat.

## SHA i estats comprovats el 17/10/2026

| Concepte | Main contrastat / propietari |
| --- | --- |
| Cèntims, pagador i rebut privat GRUP | #1041 **MERGED**, head cf4c1ecc1b0c61a9edfc38a484c513ae8d1fe676 |
| SOURCE_ID i retorn d'estat PAY només lectura | #1002 **MERGED**, head 6793906e77dab3324afc2051c1bbec663fd3e6db |
| Paquet de retorn | #1045 **MERGED**, head b29a6d653150be0d522ad167f8260ff1b857818b |
| Tests del checkout canònic | #1032 **MERGED**, head 9aac7afc52d67cda8bcedff0aa929a846b799a09 |
| Settlement/worker, reús d'intent i manifest | #976 **DRAFT**, head b72bf43831937856b9b31019a10e06068500a65c; no duplicar |
| Relectura de ledger abans del correu | #1017 **DRAFT**, head 3ae9ff4e3689fe8f97bdbf068f701740d552077b; no duplicar |
| Scope, origen, callback exacte i billing PAY | #1051 **DRAFT**, head fbb3cb753d50af5eaabb5178d861399e1e628e77; no duplicar |
| PACK en checkout compartit | #1006 **DRAFT**; solapament amb #1051; conciliar abans d'integrar |
| Multireceptor | #962 **MERGED** (guard), #856 **DRAFT** (executor incomplet) |
| HTML de PagamentGrupAutomatic.php | main blob b872b28974cddc3c6609f8f414ebb28f756a04b1 → **aquest lot**, nou blob 10e1b14fdadf2d3caae2e889aae22a19abbcb0d8 |

El codi principal de la UC no queda integrat per l'existència de #976, #1017 o #1051. Les mencions de #1002 com a DRAFT als dossiers antics 16/17 han quedat **SUPERADES PER la consulta actual de HEAD**, però es conserva l'històric.

## Traça del recorregut i recuperació

1. **Entrada i vista WEB/PAY:** web/pagina_pagament_grup_automatic.php i JS → web/ajax/mostrar_pagina_pagament_grup_automatic.php. PayBrowserAccess, GroupedPaymentAccessToken/TokenPolicy i compatibilitat V1 validen l'accés abans de construir PagamentGrupAutomatic a partir de inscripcions, respGrups i curs. Quan hi ha cutover permès, GroupCheckoutToken genera un token HMAC; els valors ocults del navegador no són autoritat econòmica.
2. **Confirmació:** GroupBillingConfirmation lliga el scope del grup i el pagador declarat a sessió i CSRF. web/pagina_efectuar_pagament_grup_automatic.php separa G/P, consulta el scope, exigeix imports canònics i valida la intenció, DS_ORDER, SOURCE_ID, HMAC i configuració Redsys. SifRedsysGroupIntentClient → sif/public/api/redsys/group-intent.php; SIF congela grup/import/pagador/cobertura en la intenció. Les garanties addicionals d'origen/URL/billing són encara candidates a #1051.
3. **Notificació bancària i assentament:** Redsys notifica sif/public/api/redsys/callback.php, no el mutador V1. Es valida l'evidència signada i s'encua per process-redsys-callback-queue.php; RedsysGroupInvoiceService dirigeix l'assentament. Persistència: redsys_payment_intent, evidència signada, redsys_notifications, redsys_callback_queue, commercial_operation i línies, factura/factura_linia/fact_rels, payment_transaction, payment_allocation, propietat dels fons i notification_outbox. La sincronització WEB posterior passa per RedsysLegacySyncingProcessor i LegacySyncService i no ha de generar una altra factura.
4. **Notificacions/documents:** GroupPaymentNotificationService crea el rebut en outbox sota la transacció SIF. NotificationMailComposer i worker privat, ja presents a main, preparen un rebut **RECEIPT_ONLY** per al responsable verificat i congelat, sense PDF de factures de tercers. La verificació del ledger immediatament abans d'SMTP pertany a #1017. SMTP real i adjunts no acreditats per aquesta revisió.
5. **Retorn del navegador:** PayGroupReturnContext vincula selector i sessió → respostaOk/KoPagamentAutomatic.php → pay-group-return.js → web/ajax/consultar_estat_pagament_grup.php → PayGroupStatusClient signat → sif/public/api/redsys/group-status.php i RedsysGroupPaymentStatusPolicy. Lectura **sense mutació**; URLOK no confirma CHARGE. CONFIRMED exigeix evidència conjunta del callback, job, cobrament confirmat i assignacions fiscals compatibles.
6. **Fallades/replay:** token, sessió, origen, confirmació, import, deute o recipient no verificats ⇒ denegació/fail-closed abans de Redsys quan escau. Callback contradictori, legacy no conciliat, assignacions incompletes, destinataris múltiples no admesos ⇒ REVIEW sense nova emissió automàtica. Si la projecció WEB falla després del commit SIF, reintentar-la sobre el mateix rebut/DS_ORDER sense segon CHARGE. web/realitzaPagamentGrupAutomatic.php és custòdia V1 signada per revisió, no emissor ni SMTP (HTTP 200 només després de custòdia durable).

**Límit crític:** GroupLegacyFullInvoiceGuard a main encara rebutja el primer cobrament parcial descobert en la ruta antiga. La ruta compartida és condicionada per política de runtime i cobertura; això no demostra que fraccions, cobraments mixtos o multireceptor siguin E2E. No s'han executat transaccions ni MySQL en aquesta auditoria.

## Matriu de procedència (canònic vs codi-drive vs original)

| Fitxer funcional | Classificació i contrast |
| --- | --- |
| web/PagamentGrupAutomatic.php | **ADAPTAT AQUÍ:** main b872b289..., codi-drive/web-actual/ mateix nom 36f0ad92ccf587dec0a110ab2d97939cc81dc803, original/web/ mateix nom 172d1d17260c03b54bf2672a00388373ad4d46d0. Els dos històrics també interpolaven HTML sense escapar, però main conté tokens i rutes PAY modernes que **no es descarten** |
| web/templates/dades/pagaments/textManeresPagarVersioWebTargeta.php | **JA CONSOLIDAT**, blob f36515e57c88165c67acc7c8ef66d624c0ea8f13: substitueix directament INPUTS_HIDDEN |
| GroupCheckoutToken, GroupBillingConfirmation, PrismaPayUrls | **JA CONSOLIDATS** a main; millora de PrismaPayUrls en #1051 **PENDENT DE PROMOCIÓ**, no modificada aquí |
| web/pagina_efectuar_pagament_grup_automatic.php, web/inc/GroupBillingScopeReader.php i PayGroupReturnContext.php | **PENDENT DE PROMOCIÓ #1051**; codi-drive/web-actual/pagina_efectuar... dc9f6b9976409fbc38d501fe1b4141f811b9eb31 i original/web/pagina_efectuar... 340b05b79de4a94e8868890ccb2605d38ee3c26d són referències, no substituts de main; compartir checkout amb #1006 |
| web/realitzaPagamentGrupAutomatic.php | **SUBSTITUÏT:** main 240bb671b7dc96ccc24c3a86f27506f48fc31796 només custòdia; codi-drive 1bf577644a8c1600946671b602f067e1933d581c i original 4e78c6f7f1b495d5b6e27c968e5057363fbe8a74 contenen INSERT fiscal, UPDATE legacy i Mail. **No restaurar** |
| LegacyGroupSnapshotRepository, LegacyGroupInvoicePayloadBuilder i SifRedsysGroupIntentClient | **JA CONSOLIDATS #1041**. Diferències en #976 només després de conciliació del front propietari |
| RedsysGroupInvoiceService, process-redsys-callback-queue.php i manifest SIF | **JA CONSOLIDATS parcialment / PENDENT DE PROMOCIÓ #976**. Manifest d'aquest main: **900 SIF, 124 WEB, 650 WEB-runtime**, no els 904 de la branca |
| GroupPaymentNotificationService, NotificationMailComposer | **JA CONSOLIDATS #1041 / PENDENT #1017** per revalidació de payment_allocation abans d'SMTP |
| Atribució detallada per inscripció, variants UC-016A/B i autorització individual de PDFs | **PENDENT DE DETERMINAR** amb #234, #856 i UC-007; no declarar complet a partir de classes candidates |

## Defecte HTML propi i canvi de codi

En la ruta activa, PagamentGrupAutomatic::__mostrarPagamentTargeta llegia IDPAG, DNI i CORREU dels objectes de vista i els interpolava sense escapar als atributs value de tres inputs ocults. La plantilla de pagament inseria el fragment directament a HTML. Una dada amb cometes podia trencar l'atribut. **És un defecte reproduït per inspecció de codi**, no una intrusió ni un exploit observat.

**Correcció versionada** en web/PagamentGrupAutomatic.php@10e1b14fdadf2d3caae2e889aae22a19abbcb0d8: escapament amb htmlspecialchars, ENT_QUOTES | ENT_SUBSTITUTE, UTF-8 als tres inputs; inicialització de les variables locals de nom/document abans de renderitzar. Es preserven el formulari, les rutes PAY, els tokens signats i els noms dels paràmetres; no s'ajusta l'import ni cap acció SIF. No s'ha escrit a codi-drive/ ni original/.

**Regressió nova:** web/tests/uc016_group_view_hidden_fields_no_db.php@129c349c960ba668ccc082aac3b8088d4e8d9f2d utilitza reflexió sobre la classe canònica, G i P, dades amb delimitadors HTML hostils, asserts de codificació/unicitat/no injecció i ruta PAY DEV (14 assertions quan s'executi complet). Workflow nou .github/workflows/uc016-group-view-hidden-fields-no-db.yml prova lint dels dos PHP i runner sense BD/HTTP.

## Proves reals, límits i següents passos

**PASS EXECUTAT:** PHP 8.4.24, php -l de la còpia local del runner amb hash Git **129c349c960ba668ccc082aac3b8088d4e8d9f2d**, igual al fitxer publicat. **PASS REVISIÓ ESTÀTICA:** 3 camps escapats, 2 inicialitzacions locals, la resta de la classe preservada, inputs signats preservats, manifest WEB ja contenia la classe, SHAs de les dues procedències contrastats.

**NO EXECUTAT aquí:** php -l de tot el fitxer productiu de 849+ línies, runner contra la classe i plantilles completes, GitHub Actions amb passos verificats, HTTP/navegador, MySQL 8, concurrència, Redsys TEST, SMTP sink, PDF/QR, AEAT, diagnòstic read-only de dades, build de paquet amb require-complete, flags i entorns Comvive. No s'atribueixen 14 PASS del runner fins a executar-lo.

**Pendents propietaris sense implementació competidora:** #1051 (POST, same-origin, callback exacte, billing), #976 (evidència bancària prèvia a reús, settlement/manifest), #1017 (ledger del rebut abans d'SMTP), #856 (multireceptor), conciliació checkout compartit #1006. Les proves pendents d'aquests fronts no queden superades amb un patch HTML.

**Qualificació posteriors sota autorització:** revalidar main i conciliar hunks de PRs; executar tests sobre SHA exacte i comprovar CI; preparar BDs SIF/WEB aïllades i revalidar dades/locks/ledger; executar Redsys sandbox, SMTP capturat, custòdia/retorn navegador, PDF/QR, AEAT, manifest PAY-only; validar política fiscal multireceptor; comprovar desplegament i flags amb autorització expressa.

**ESTAT FINAL DEL TALL: UC-016 PARCIAL. NO-GO de completitud funcional i d'entorn.**

## Resultat de CI observat després d'obrir la PR #1078

Al HEAD **e8a7bef20d9d0831eca89999552d5f4d28c536c6**, GitHub Actions ha informat **FAIL** en els cinc workflows de pull_request que s'han iniciat: [propi UC-016, run 39010356130](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39010356130), Developed channels checks (39010356014), PAY domain boundary (39010356080), Staged web and intranet route checks (39010356097) i UC-111 integration verification (39010356143). El job propi php-view-escape (ID 117331409246) té **0 passos** en la resposta de l'API; els altres consultats també tenen 0 passos i els logs de job consultats retornen 404 BlobNotFound.

**Classificació honesta:** **FAIL de check de GitHub Actions**, però **NO EXECUTAT** lint PHP/producte i runner de 14 assertions dins d'aquest job (no hi ha cap pas ni registre d'execució). No s'ha pogut establir la causa de fallada del runner/infraestructura a partir d'aquestes dades. Aquesta incidència NO prova un defecte en el PHP ni permet marcar el test PASS. La prova local amb lint del runner i la revisió estàtica es mantenen com a evidències separades. Cal resoldre la disponibilitat de CI i repetir els passos abans d'avançar cap a merge o GO.

## Continuació executable 17/10/2026 — SUPERADA PARCIALMENT la fotografia anterior

**Nou tall contrastat de main:** 66495067d3dc8b65868de3b5e1a017ceb46eca06 (avança des del tall inicial per merges paral·lels, sobretot UC-019). Els dos fitxers productius d'aquest lot mantenien blobs intactes a main: web/PagamentGrupAutomatic.php@b872b28974cddc3c6609f8f414ebb28f756a04b1 i web/templates/vistes/inputText.php@c8130624b4922b7495bce1d7fd1b4341dba032cc. La PR #1078 segueix **DRAFT sense merge** i parteix de main més antic. No s'ha executat rebase/merge; la integració haurà de preservar tots els commits posteriors.

**SUPERADA PARCIALMENT** la fotografia anterior que només recollia tres atributs HTML, quatre fitxers i un runner de 14 assertions. La candidata conté els canvis següents:

- **web/PagamentGrupAutomatic.php@7fdcf1acc596fb45527714249446ec21b9695b81:** conserva l'escapament dels tres atributs i la inicialització del nom/document, i ara també inicialitza l'import pendent de visualització en la branca de fraccionament. A més, canvia exactament cinc paràmetres SQL IDPAG de tipus mysqli decimal/double a tipus enter. La font DDL contrastada web/database/bootstrap/web_dev_2026-10-10.sql@3bd79d719f7fea584112a419430c0820b1aed395 defineix inscripcions.IDPAG i respGrups.IDPAG com INT. No modifica imports fiscals ni escriptures econòmiques.
- **web/templates/vistes/inputText.php@3c0df6fb78c7927c9f8e5df8d6d9ed4e3d472467:** resol el selector opcional de plantilla no definit. Conserva maxlength='6' si id='fraccionat' i el valor per defecte quan no s'ha proporcionat. Dependència HTML directa de la vista G/P.
- **web/tests/uc016_group_view_hidden_fields_no_db.php@4f181215debe056ae790f14da71fe4c0b7649d7c:** suite de **33 assertions escrites, encara NO EXECUTADES** contra checkout complet. Tres variants G/P (inclosa fracció), escapament, origen PAY, absència d'avisos de render, consulta IDPAG entera i contracte del partial.
- **.github/workflows/uc016-group-view-hidden-fields-no-db.yml:** inclou també el partial en paths i php-lint. Workflow declarat, però no s'ha executat cap pas en CI.
- **[Evidència JSON d'execució PHP real](../../05-proves-i-evidencies/uc016-group-view-2026-10-17-local.json):** PHP 8.4.24, sintaxi del runner i de la plantilla **PASS**, amb SHA Git locals idèntics als blobs publicats; tres casos PHP reals de la plantilla, **3 PASS** sense warnings (selector absent, fraccionat i altre valor). El PHP complet de la classe de pagament no s'ha pogut executar ni passar per lint.
- Aquest dossier 22 queda actualitzat. Els històrics i la fotografia anterior es conserven, sense esborrar-los.

**Manifest i procedència:** tant la branca com main ja inclouen PagamentGrupAutomatic.php en webFiles i templates/vistes/inputText.php en webRuntimeFiles. No cal crear un segon manifest ni tocar el front #976. La branca conté encara el manifest del seu punt de partida (900 SIF / 124 WEB / 650 WEB-runtime); el main revalidat després dels merges és 908/124/653. Això no és un error dels dos fitxers ni acredita un paquet final: cal reconciliar baseline i release abans d'integrar/desplegar.

**GitHub Actions:** [run 39012106544](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39012106544) torna a informar **FAIL**; el job php-view-escape té **zero passos** en la resposta de GitHub. Classificació: FAIL de check, però proves PHP del workflow **NO EXECUTADES**. No és evidència de fallada de codi ni de PASS.

**Límit funcional preservat:** la vista GRUP inicialitza fraccInsc=false i no el modifica a la branca de lectura GRUP, mentre que existeixen pagaments parcials a la política backend i el camp FRACCIONAT a inscripcions. No s'ha aprovat aquí la condició comercial que permetria mostrar el selector fraccionat per GRUP o per participant; aquest canvi de negoci queda **PENDENT DE DETERMINAR**, sense activar una modalitat implícitament. Els tests cobreixen el render quan el valor és true, no afirmen que el flux el configuri realment.

**Bloquejos no duplicats:** #1051 (origen, callback, PAY i billing); #976 (settlement, reús, worker i manifest); #1017 (relectura ledger SMTP); #1006 (checkout compartit PACK); #856 (multireceptor i validació fiscal). Pendent PHP del checkout complet i 33 assertions, MySQL amb carreres/reintents, Redsys TEST, SMTP sink, comprovació retorn, AEAT, PDF/QR i proves reals d'entorn.

**Estat: UC-016 PARCIAL. IMPLEMENTAT EN BRANCA amb proves offline focalitzades, NO INTEGRAT NI DESPLEGAT.** Cap merge, DDL, FTP, bandera o canvi en dades.


## Continuació del lot de presentació GRUP/PACK — 17/10/2026

**SUPERADA PARCIALMENT la fotografia de les seccions anteriors:** la PR #1078 ara conté més que els camps ocults i el runner inicial. Continua DRAFT, sense merge ni operacions d'entorn. Main consultat: eedccad53b4b5a67bbdd7dc786590c71ec746fcd. Els fitxers d'aquest lot no són propietat dels altres fronts UC-016/015 revisats (#976, #1051, #1017, #1006, #856, #1079).

### Codi publicat addicional, sense regles econòmiques noves

- **web/PagamentGrupAutomatic.php@1534cff292b845b736bf14be8583927c510ef706:** manté el hardening dels tres inputs ocults, dues inicialitzacions de fragments i la variable pendent; fixa cinc bindings SQL IDPAG com enters segons el DDL; inicialitza variables de visualització en els dos canals; transmet al render PACK l'import real ja pagat. El camí GRUP rebutja sense construir un checkout un prepare fallit, absència d'inscripcions en la consulta inicial o la secundària, o segon prepare fallit. Tanca instruccions i connexió del camí normal.
- **web/Template.php@d01fd373fc3f9054007d59c3a6037a7d8ccbfa32:** passa el pagament previ a la vista PACK amb tercer argument opcional per mantenir compatibilitat amb consumidors de dos arguments.
- **web/templates/vistes/paginaPagaments/pack.php@8fe01c8a0ad9fcb4f301d0bc4bffdbcfc04b20b8:** mostra finalment el resum de preu/pagat/pendent que calculava però mai intercalava en el missatge HTML; es normalitzen els tancaments de contenidors.
- **web/templates/vistes/paginaPagaments/grup.php@dca96ad13239162cba113f0dba3e9af7612476b5:** correcció dels tancaments de contenidors, incloses les variants fraccionades.
- **Les dues plantilles:** text de fraccions actualitzat a la decisió vigent [DEC-FRAC-2026-10-11-02](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md). Se suprimeix la condició històrica que obligava un primer pagament abans de començar i tota la liquidació una setmana després de la finalització. El text nou admet fraccions abans i després de l'inici, manté els venciments acordats i explicita que les dates acadèmiques no creen càrrecs automàtics. **Només canvia el text informatiu, no els venciments reals, la facturació o els flags.**
- Es manté web/templates/vistes/inputText.php@3c0df6fb78c7927c9f8e5df8d6d9ed4e3d472467.
- **Dos runners nous versionats:** web/tests/uc016_group_view_methods_no_db.php@fdca3729143b0561a1c04966630f346be473a01b, web/tests/uc016_group_pack_summary_no_db.php@e09de2451566ea39f15d57f5dcdfb4c35e45aada, amb workflow de sintaxi i execució offline. Evidència: [v2 47+58 assertions](../../05-proves-i-evidencies/uc016-group-view-methods-templates-2026-10-17-v2.json). **SUPERADA PARCIALMENT** l'evidència v1 de 47+46 per aquesta nova versió, però es conserva l'històric.

### Evidències i límits exactes

**PASS PHP 8.4.24 real sense base de dades ni xarxa:**
- **47 assertions** amb els dos mètodes reals de la vista, copiats literalment i amb igual longitud i hash FNV32 als fragments del blob Git publicat, en una classe substituta que simula les dependències. Cobreix HTML hostil, imports i fraccionament de visualització, G/P pagat i refusos del grup buit/consulta fallida. Execució en mode method-only, no la classe original completa.
- **58 assertions** amb els dos fitxers de plantilla G/P byte-idèntics als blobs Git i dos mètodes de Template substituts, comprovant sis variants, import ja pagat, pendent, dates aprovades, contenidors equilibrats i absència d'avisos. No és execució del Template.php complet.
- Lint PHP dels dos runners i de les dues plantilles canòniques comparades per blob: PASS.

**NO EXECUTAT:** l'execució dels runners amb totes les classes originals del checkout privat, PHP lint de PagamentGrupAutomatic.php i Template.php complets, builder final, MySQL8 amb carreres, Redsys TEST, SMTP, HTTP/navegador, PDF/QR, AEAT i entorns. El runner de mètodes en mode complet té **51 assertions previstes**; no s'han reportat com a PASS.

**CI:** el darrer run revisat [39014468761](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39014468761) figura FAIL però el seu job 117343587544 té **zero passos executats**. No atribuir cap error concret al codi PHP ni cap test CI com a superat.

**Resten en altres fronts:** #976 settlement, reús i manifest, #1051 PAY/front de callback, #1017 relectura ledger SMTP, #1006 resta del PACK, #856 multireceptor i decisions fiscals. La política d'activació del selector de fraccionament de GRUP continua pendent de determinar sense inventar una regla per cada grup. Sense merge, FTP, DDL, flags ni desplegament.

**Estat al final del lot:** implementació de visualització **PUBLICADA EN BRANCA**, proves locals **PARCIALS**, UC-016 global **PARCIAL / NO-GO**.


## Correcció final del selector de transferència compartit — 17/10/2026

**SUPERADA PARCIALMENT la fotografia anterior del lot WEB:** s'ha detectat a la classe canònica que el constructor PACK omple la propietat de codi PACK, però no els camps de curs/mes que els getters de GRUP exigeixen. Amb pagament pendent, la vista crida el render de transferència i, abans de poder mostrar la targeta, podia llançar una excepció 2404 o 2412. La plantilla de transferència de PACK només té el marcador de codi i no necessita mes, mentre que la de GRUP sí que necessita codi de curs més mes.

**Codi publicat en aquesta PR, sense alterar comptes ni pagaments:** web/PagamentGrupAutomatic.php@b46a416221b90e4e26e7181be420df4b3afb4c2d. El selector de transferència usa per a PACK el seu codi immutable obtingut de la inscripció, amb error explícit si manca; per a GRUP manté els getters i el format preexistents, sense fallbacks. La plantilla original de transferència i les seves instruccions bancàries **no** s'han modificat. No s'ha obert cap intenció SIF/REDSYS.

**Runner nou:** web/tests/uc016_group_pack_transfer_reference_no_db.php@73319c56f0ab0cafc3beb0125722f95d4d149a92, afegit també al workflow d'aquest lot. Prova els dos formats, absència de warnings i negatius per codi PACK absent i mes GRUP absent. **6 PASS locals PHP 8.4.24** amb mètode source-idèntic segons FNV32=986452775 i 944 bytes, però Template i altres mètodes simulats, sense HTTP/BD. Lint PHP del runner exactament publicat: PASS.

**Evidència vigent:** [v3 amb 47 + 58 + 6 = 111 asserts locals PASS, tots acotats a fragments exactes amb dependències simulades](../../05-proves-i-evidencies/uc016-group-view-methods-templates-2026-10-17-v3.json). Les evidències anteriors v1/v2 es conserven com a precedents i queden **SUPERADES PARCIALMENT PER v3**. Les proves completes dins del checkout, el banc i el worker continuen NO EXECUTADES; els checks GitHub Actions reporten FAIL amb 0 passos comprovats.

**Límit i estat:** la millora del render/transferència G/P és independent del settlement de #976, el checkout de #1051, la relectura de notificacions de #1017 i els fronts PACK/multireceptor #1006/#856. No es defineixen terminis nous ni fraccionament comercial de GRUP, i no hi ha merge, desplegament, DDL, FTP ni flags. **UC-016 global segueix PARCIAL, implementació de vista desenvolupada en DRAFT.**


## Continuació 18/10/2026 — id del span de validació del nom

`web/PagamentGrupAutomatic.php@44c0a0507d8cdce431df7d18c63d34345e9dd915` (commit `f4e6cd02efb32f4857bb6c5c5b48bbba95c3de18`) afegeix el tercer reemplaçament `nom_cognom_titular_erroni` a l'input de nom, per completar `[ID_SPAN_ERRONI]` i correspondre al destí real de `validarNomTitular()`. S'ha ampliat `web/tests/uc016_group_view_methods_no_db.php@d5f437e3ffbd3c10cba140e1236053935ce2971f` amb un template substitut que renderitza l'`id` i comprova absència de span anònim. No cal duplicar la correcció a una nova PR.

**Reconciliació amb la integradora:** la vista WEB #1099 conserva importants SELECT deterministes, control de `ONLY_FULL_GROUP_BY`, límits i parser PACK que aquesta branca antiga no reimplementa. El fix s'ha adaptat **sobre la versió actual #1099** a `web/PagamentGrupAutomatic.php@12e285f379adf29254cd797ab3f111cf8c49db7b` (commit `707e897f6202e2dfcfab933bd4584085383c5cf3`): el camp era `nom_erroni`, no `nom_cognom_titular_erroni`. No copiar el PHP sencer de #1078 sobre #1099 o main. La UI GRUP amb token SIF ja està etiquetada com a **pagador declarat** en #1099 sense suposar titularitat real dels fons.

**Proves:** reemplaçament real de la plantilla en execució PHP 8.4 aïllada `4/4 PASS` (amb PHP habitual i `php -n`); els mètodes complets amb dependències reals WEB/BD, HTTP/Redsys/SMTP i CI amb passos **NO EXECUTATS**. **DRAFT / UC global PARCIAL / NO-GO**.
