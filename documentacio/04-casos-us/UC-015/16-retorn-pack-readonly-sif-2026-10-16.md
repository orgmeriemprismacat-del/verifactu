# UC-015 — Retorn Redsys de PACK verificable per intent (continuació #971)

**Tall inicial:** main ac7ca979e6e9019bf425f60054038c9f60a8b6d4 · **main vigent revalidat:** 89859625f94629c56d83649cf7c62358a962f22d (17/10/2026). #1006 rebasada i dos commits per davant de main, cap al darrere; sense merge a main. #1003 incorporada selectivament byte-idèntica a #1006; #1002 GRUP continua separada.
**Regles consultades:** AGENTS.md (blob c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3), registre-decisions, protocol, DEC-FRAC-2026-10-11-01..06, DEC-INT-PACK-GRUP-2026-10-12-01 i DEC-PAY-BILLING-CONFIRM-2026-10-12-01.
**Canvi proposat:** branca feat/uc015-pack-verified-return-status-20261016, sense merge, FTP, migració, canvi de dades, pagament ni flag.
**Estat:** implementació de codi PACK en branca / PR #1006 (DRAFT, unmerged); proves aïllades executades; CI sense executar passos; release, MySQL/HTTP/Redsys/E2E i UC-015 general NO-GO. #971 continua obert pel perímetre GRUP i l'acceptació d'entorn.

## Contracte funcional i fiscal preservat

- El retorn del banc (URLOK/URLKO) **no acredita** un cobrament; només el callback autenticat i la cua SIF poden materialitzar un CHARGE. La pàgina neutral no rep DS_ORDER, IDPAG, NIF, token de pagament ni MerchantData.
- La confirmació fiscal de PACK anterior a Redsys continua essent responsabilitat del checkout PAY i de SIF; aquesta peça no la crea ni l'aprova. L'activació de SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED continua per decisió separada.
- **CONFIRMED significa només el CHARGE d'aquell rebut**, no tot el pack ni PDF/QR disponible, i requereix una notificació validada amb signatura, cua PROCESSED, UUID_PAYMENT, exacte CHARGE/DS_ORDER/IDPAG/EUR i totes les payment_allocation a factura ISSUED i els lots originals enrollment_fund_movement a línia fiscal INSCRIPCIO que quadrin al cèntim. Cap factura fictícia per saldo impagat.
- La regla de factura única com a obligació general queda **SUPERADA PER DEC-INT-PACK-GRUP-2026-10-12-01**; es permet reutilitzar factures i diverses assignacions quan la cobertura real ho justifiqui. El nou status no és emissor N-F1.
- Si qualsevol evidència és parcial/alterada: REVIEW / indisponibilitat, sense afirmar èxit, sense retry automàtic del banc i sense mostrar PDF READY. Dades de titular bancari no són inferibles del retorn.

## Recorregut real i responsabilitats

1. Alta WEB / enllaç de PACK: web/ajax/enviarInscripcioPack.php i web/PagamentGrupAutomatic.php. Productors gp2/IDPAG d'altres fronts (#954, #886). El navegador arriba al PAY privat.
2. Confirmació i preflight PAY: /confirmarFacturacioPack/ → PackPaymentGate, PackBillingScope i PackBillingConfirmation; /efectPagGrupsAuto/ rellegeix WEB, exigeix consentiment quan el flag està ON i obté una intenció SIF immutable signada. S'ha conservat la validació de uuid_intent, DS_ORDER, IDPAG, PACK, source_id, import, EUR, terminal i PENDING.
3. **Nou handoff segur després d'intent validat:** web/inc/PayPackReturnContext.php::remember guarda en sessió PAY (cookie host-only Secure/HttpOnly/SameSite Lax **independent de CURS** (`PRISMA_PAY_PACK_RETURN`)) un selector aleatori de 128 bits, limitat a l'host, canal PACK, IDPAG, DS_ORDER, UUID_INTENT exacte guardat exclusivament en sessió PHP i TTL 12 hores. Diverses operacions/pestanyes no se sobreescriuen. No pot habilitar un segon càrrec.
4. La construcció Redsys conserva DS_MERCHANT_MERCHANTURL al callback SIF signat; **URLOK i URLKO van tots dos** a /respostaPagamentPack.php?view=<selector> només per al PACK amb confirmació habilitada. **Defecte reproduït estàticament al tall:** `PayBrowserPrivacy::exchange()` eliminava el `view` dels retorns nous perquè només permetia `view` a les dues pàgines antigues de CURS. La nova regla específica PACK preserva només un `view=<32 hex>` vàlid i aplica POST→303→GET fins i tot sense selector, eliminant qualsevol paràmetre bancari afegit. PACK legacy amb flag OFF conserva el retorn genèric prudent. GRUP no es modifica, depèn de #971/UC-016.
5. La pàgina PAY pròpia no interpreta paràmetres del banc. web/js1619773569/pay-pack-return.js fa GET de només lectura a /ajax/consultar_estat_pagament_pack.php?view=<selector>, amb la mateixa sessió. Bfcache i reconsulta revaliden, mai envien formulari de cobrament.
6. El PHP PAY resol el selector sota cookie i host PAY, rebutja ús creuat i origen no same-origin, i envia **POST server-to-server HMAC** /api/redsys/pack-status.php amb rol PAYMENT_CHANNEL, timestamp, UUID anti-replay i DS_ORDER/IDPAG/UUID_INTENT. L'endpoint SIF consulta intent, notificació Redsys, cua i ledger. Les comprovacions de la nova versió exigeixen `redsys_notifications.CURRENCY_CODE=978` (el codi numèric que desa el `RedsysSignatureValidator`, diferent de `redsys_payment_intent.CURRENCY=EUR`); `DS_ORDER` exacte, `UUID_INTENT`/`NOTIFICATION_ID`, RESULT_JSON `ok=true`, UUID del CHARGE i factura d'ancoratge, IDPAG i total de lots/assignacions. Rebuig només si ERROR signat i `RESPONSE_CODE>99` sense cua contradictòria; la resta REVIEW. La consulta pot registrar l'antireplay de l'API interna, però **no escriu cap factura, pagament, outbox ni projecció WEB**.
7. SIF filtra les dades abans del navegador: exposa només status (PENDING/PROCESSING/REVIEW/CANCELLED/REJECTED/CONFIRMED) i document_status=NOT_CHECKED. No UUID, factura, pagador o altre secret en el JSON browser. Les notificacions del rebut real continuen a notification_outbox per l'actor/consumer competent.

## Errors i recuperació

| Cas | Contracte |
| --- | --- |
| Manca cookie PAY, token de sessió caducat/duplicat/alterat o host aliè | 410/403, sense informació fiscal ni consulta aliena |
| SIF indisponible, credencials internes inconsistents o signatura rebutjada | 503 (missatge neutral de reconsulta/secretaria), no segon CHARGE |
| Intenció PENDING sense notificació | PENDING, reconsulta limitada |
| Callback validat, worker en cua/retry | PROCESSING, sense cap garantia de pagament final |
| Worker INCIDENT o qualsevol parcialitat fiscal, invoices o lots | REVIEW, secretària i reconciliació |
| Intenció cancel·lada sense callback | CANCELLED; amb callback tardà -> REVIEW |
| Notificació Redsys ERROR | REJECTED només sense evidència de worker PROCESSED; si hi ha contradicció amb processament, REVIEW i reconciliació manual |
| Q PROCESSED + factura(s), CHARGE i lots perfectament reconciliats | CONFIRMED per aquest rebut, PDF NOT_CHECKED |
| Web WEB.fact_rels o notificació SMTP encara pendent | No reconstruir ni reescriure amb el navegador: workflow de conciliació propi |

## Fitxers de codi i procedència

**Ja consolidat a main:** lectura del callback i repositoris de Redsys, worker idempotent, InvoiceService, payment_transaction, payment_allocation, enrollment_fund_movement, PayWebRouter i files de la ruta antiga. **Adaptats en aquest canvi:** web/pagina_efectuar_pagament_grup_automatic.php, sif/config/pay-web-routes.php, sif/src/Http/PayBrowserPrivacy.php i sif/config/pay-web-dependencies.json, preservant els guards i rutes GRUP i CURS. **Nous:** sif/public/api/redsys/pack-status.php, sif/src/Service/PackReturnReceiptStatusPolicy.php, sif/src/Service/RedsysPackPaymentStatusService.php, web/inc/PayPackReturnContext.php, web/inc/PayPackStatusClient.php, web/ajax/consultar_estat_pagament_pack.php, web/respostaPagamentPack.php, web/js1619773569/pay-pack-return.js i cinc tests (incloent el contracte de privadesa del router i la regressió de lectura amb PDO simulat).

**Substituït conceptualment:** per al PACK amb confirmació habilitada, el retorn genèric compartit no ofereix consulta específica; el nou resultat és independent de pay-course-return.js i de course_return_v1. No es restauren callbacks PHP legacy, fonts codi-drive, original ni secrets.

**Pendent determinar en runtime:** versions desplegades reals, valoració fiscal de receptor multi-F1, documents PDF i proves de l'host; que els fitxers existeixin a la branca no demostra que es trobin al servidor.

## Evidència executada (PHP 8.4.24, Node 22; proves sintètiques, sense DB)

| Comprovació | Estat |
| --- | --- |
| php -l serveis i endpoint SIF, classes i endpoint PAY, pàgina de retorn | PASS |
| php sif/tests/run-uc015-pack-return-no-db.php | **44/44 PASS només al SHA anterior**. El test i la política s'han ampliat amb correlació immutable, codi 978 i errors; **la versió nova encara NO S'HA EXECUTAT nativament**. Execució necessària abans d'integrar |
| php web/tests/uc015_pack_return_offline_test.php | **25/25 PASS al SHA anterior**. Canviats nom i política SameSite de la cookie PACK i regressions de segregació CURS; **nova versió NO EXECUTADA nativament** |
| node web/tests/uc015_pack_return_browser_test.cjs | **18/18 PASS al blob sense canvis** — view, UI, fetch same-origin, bfcache, errors, no segon POST |
| php sif/tests/run-uc015-pay-return-privacy-no-db.php | **NOU — NO EXECUTAT**. 17 asserts natius preparats per a GET/HEAD/POST, sanitització, CURS i REGAL |
| Node router real / servidor local amb HTTP real / MySQL 8 dues connexions / sandbox Redsys / callback end-to-end / GP2 / DEV-PRE-PROD / AEAT / PDF-QR | **NO EXECUTAT** |
| GitHub Actions de PR #1006 | **FAIL d'infraestructura, sense passos executats**: run 38901785063, job 116975540230, `steps=[]`. UC-015 SIF checks al mateix HEAD (run 38901785167, job 116975541000) igual. **PHP/Node a CI NO EXECUTATS**, no inferir defecte funcional |

Els blobs de codi i les proves de la branca s'han contrastat amb els fitxers provats localment per hash; el helper PrismaPayUrls.php prové de main. No s'ha reproduït un host complet ni fet cap certificació real de SIF.

## Dependències propietàries i packaging: NO DUPLICAR

- **#954** ja és **CLOSED / NOT MERGED**. La integració #1008 ha incorporat la versió posterior dels helpers/manifest a main. En aquesta mateixa #1006 s'ha pres com a base el manifest actual de main (67 entrades) i s'hi han afegit **només les 5 dependències PACK**: inc/PayPackReturnContext.php, inc/PayPackStatusClient.php, ajax/consultar_estat_pagament_pack.php, respostaPagamentPack.php i js1619773569/pay-pack-return.js (72 entrades, sense perdre cap dependència de #1008). **No és release validada** fins a build i proves. #1002 GRUP no es duplica.
- **#976** (amb altres fronts de GRUP) és propietari de sif/config/pay-domain-deployment.json. Ha d'incorporar en sifFiles les tres peces SIF noves (src/Service/PackReturnReceiptStatusPolicy.php, src/Service/RedsysPackPaymentStatusService.php, public/api/redsys/pack-status.php). El builder de PAY exigeix un manifest SIF complet; sense aquest pas, la release és **NO-GO**.
- **#1003 SUPERADA PER #1006 (17/10/2026):** la correcció de sessions de confirmació PACK, tests, workflow i dossier s'han incorporat byte-idèntics a aquesta PR. Les sessions de confirmació fiscal (`PRISMA_BILLING`) i les capacitats de retorn (`PRISMA_PAY_PACK_RETURN`) continuen separades.
- **#886** (IDPAG persistent WEB/INTRANET) ja figura **MERGED** a GitHub al tall del 16/10/2026. No se'n dedueix execució de migració, disponibilitat de dades o desplegament. **#954** conserva els deltes gp2/enllaços que només són en branca.
- **#868** corregeix PackPaymentGate de fraccions DEV/TEST; aquesta branca no el modifica.
- **#856 / #778 / #679** tenen els buits de receptor multifactura i validació fiscal; aquesta consulta no fabrica cap nova F1.
- **#899 / #976 / #962** tracten titularitat i worker compartit; no alterar les seves dependències.
- **#1002 (UC-016)** ja desenvolupa retorn GRUP i toca també `sif/config/pay-web-routes.php` i `web/pagina_efectuar_pagament_grup_automatic.php`: són **dos solapaments que s'han de reconciliar** abans de cap integració. A #1002 s'ha notificat el defecte per `groupview`, que `PayBrowserPrivacy` antic eliminava de les respostes compartides. Aquesta PR resol `respostaPagamentPack.php` i el filtratge compartit per un únic selector `groupview` o `view`, sense implementar ni duplicar el lector GRUP de #1002. Els dos fitxers de checkout/router solapats s'han de reconciliar.
- **#971** continua la verificació conjunta i el GO del retorn de PACK i GRUP.
- Per GO: reconciliar PR/manifest, revisió de races d'estat SIF, tests HTTP reals de cookies Lax i selector privat PACK des de Redsys, import per fraccions i cas mixt/preemès, notificacions idempotents, integritat BD, rollback/replay, WEB.fact_rels, AEAT/PDF/QR i autorització separada de DEV/PRE/PROD. No s'ha fet cap merge, FTP, DDL, SMTP, pagament real ni activació de flags.

**Conclusió:** pas real d'implementació en una branca, contracte del retorn PACK desenvolupat però encara no desplegable amb manifests antics i no suficient per declarar UC-015 completada.

## Controls addicionals 16/10 — registre de defectes i dependències

- **UC015-RETURN-ROUTER-01**: el gateway eliminava sempre `view` de `respostaPagamentPack.php`. Correcció executable i nova regressió en #1006. S'han preservat exactament les rutes CURS/REGAL i es continua eliminant tota dada bancària extra.
- **UC015-RETURN-CURRENCY-02**: la política buscava `EUR` en `redsys_notifications.CURRENCY_CODE`, però el productor canònic desa `978`. Corregit al codi candidat, prova afegida; sense MySQL real.
- **UC015-RETURN-CHAIN-03**: es podia inferir CONFIRMED de cues amb UUID_INTENT/NOTIFICATION_ID o RESULT_JSON contradictoris, o d'un CHARGE diferent de DS_ORDER/IDPAG. Política i SELECT endurits; proves ampliades pendents de reexecució nativa.
- **UC015-RETURN-COOKIE-04**: no compartir el nom de sessió de CURS; utilitzar cookie PACK host-only, Secure/HttpOnly/Lax per permetre retorn bancari GET. Sense acreditar comportament Chrome/Firefox real.
- **UC015-RETURN-RELEASE-05**: només el manifest PAY de dependències és lliure d'altres PR obertes; ja actualitzat selectivament. El manifest SIF compartit resta sota #976 i no s'ha modificat. La versió actual de la branca queda per darrere de main; no aplicar patches antics sense revisió.


## Actualització de proves reals i lligam immutable (16/10/2026)

**SUPERADA PARCIALMENT PER aquesta revalidació** la qualificació «proves noves no executades» de la taula anterior: era una fotografia del SHA anterior. El contracte d'estat ara exigeix DS_ORDER, IDPAG i UUID_INTENT. La capacitat de sessió lliura la UUID a PAY, el client l'envia en el POST HMAC, i SIF exigeix que coincideixi amb la intenció abans de llegir cobraments. No apareix ni a URL ni al DOM ni a la resposta del navegador.

**Evidència versionada:** [resultats locals i SHA Git exactes](../../05-proves-i-evidencies/UC-015/2026-10-16-pack-return-offline.json).

| Prova | Resultat | Límits |
| --- | --- | --- |
| `php web/tests/uc015_pack_return_offline_test.php` | **32/32 PASS**, test i classes amb SHA idèntics a Git | Origen DEV simulat; sense xarxa |
| `php sif/tests/run-uc015-pack-status-service-no-db.php` | **15/15 PASS**, runner i classes amb SHA idèntics a Git | PDO i repositoris simulats |
| Harness PHP del classificador fiscal | **58/58 PASS**, classe exacta de Git | Dades Redsys, factures i lots sintètics |
| Harness PHP del client PAY HMAC | **35/35 PASS**, classe exacta de Git | Transport substituït; no servei real |
| Harness PHP de la sessió privada PACK | **24/24 PASS**, classe exacta de Git | Sessió CLI; no navegació bancària real |
| PHP HTTP local amb `PayBrowserPrivacy` exacte | **27/27 PASS**, CURS/GRUP/PACK, `groupview` exclusiu, POST→303 | Router wrapper de prova; no host PAY-DEV |

Els **191 asserts són acumulats i solapats**; no són 191 escenaris E2E independents. S'ha ampliat el runner `sif/tests/run-uc015-pay-return-privacy-no-db.php` amb el filtre de GRUP, però la seva suite completa i els entorns WEB/PAY/SIF reals segueixen sense executar-se. L'antecedent de GitHub Actions encara presenta jobs `steps=[]`: no és prova de CI verda. MySQL 8 real, dues connexions, Redsys sandbox, AEAT, SMTP, PDF/QR i E2E **NO EXECUTATS**.

### Dependències sense implementació competidora

- #1003 ha cedit la propietat de la sessió de confirmació fiscal PACK a #1006 per consolidació selectiva del codi, sense merge a main. La capacitat de retorn segueix separada.
- #856 i #778 segueixen amb l'executor fiscal de múltiples receptors i la validació de les excepcions; aquesta consulta no crea cap factura nova.
- #976 és propietària del manifest SIF de release; no modificar-lo des de #1006, però cal afegir-hi l'endpoint i les dues classes SIF per obtenir un paquet complet.
- #1002 és propietària del lector GRUP i comparteix dos fitxers de checkout/router amb #1006. El filtre del selector `groupview` ja està implementat a PayBrowserPrivacy dins #1006 sense copiar el lector GRUP; cal reconciliar les diferències abans de la integració.
- #1006 continua DRAFT, però ara té parent main `89859625f94629c56d83649cf7c62358a962f22d` (rebase de la pròpia PR, sense fusionar a main). No merge, desplegament, FTP, DDL o activació de flags sense autorització.

## Consolidació de PR i preflight de release · 17/10/2026

**Fita implementada:** PR #1006 sobre `main@89859625f94629c56d83649cf7c62358a962f22d`, rebase amb còpia històrica `backup/uc015-pack-return-pre-rebase-20261017`. Recomparats els arbres Git: 23 paths additius/selectius sense esborrats ni canvis aliens. Incorporats els quatre fitxers de #1003 (blobs exactes: `7f79058c...` classe, `4545a918...` prova) dins del mateix candidat. **SUPERADA PER #1006** la qualificació de #1003 com a implementació pendent de promoció. Cap fusió a main ni desplegament.

**Noves millores al retorn:** un selector PAY s'ha de reutilitzar només per al mateix DS_ORDER + IDPAG + UUID_INTENT + origen i sense allargar TTL; una nova UUID obté un selector independent. El client PAY rebutja `PENDING`, `REJECTED`, `CANCELLED` o `REVIEW` si la mateixa resposta conté `uuid_payment` o un recompte fiscal incompatible; `document_status` sempre és `NOT_CHECKED` explícit. Mai un resultat ambigu no ha d'induir un segon intent.

**Execució local addicional, classes verificades per blob Git:** PayPackReturnContext (PHP 8.4.24, **49/49 PASS** sobre `c2643a1c...`), PayPackStatusClient (PHP 8.4.24, **30/30 PASS** sobre `c613ed77...`) i `sif/tests/run-uc015-pack-release-no-db.cjs` (Node 22, **15/15 PASS**). No són proves E2E ni substitueixen les unitàries de #1003 (10/10 i 19/19 del seu tall). Prova de regressió de idempotència i gate de release afegits al workflow de #1006.

**Preflight no destructiu:** `node sif/scripts/check-uc015-pack-release.cjs` classifica els manifests de SIF i PAY. Sobre els manifests observats el 17/10, PAY declara les cinc dependències PACK; el manifest SIF de `main` **encara no inclou** `public/api/redsys/pack-status.php`, `src/Service/PackReturnReceiptStatusPolicy.php` i `src/Service/RedsysPackPaymentStatusService.php`. **NO-GO de paquet** fins promoció dins del propietari #976, execució del builder i proves d'entorn. No modificar el manifest compartit des d'aquest lot.

La tasca UC-015 general continua pendent de fraccions #868, executor/receptor multi-F1 #856/#778, altres dependències de GRUP #1002/#976, i comprovacions de MySQL8, Redsys, PDF/QR/AEAT/SMTP i HTTP real. No declarar el circuit complet per la sola disponibilitat del codi.

## Promoció de guard de fraccions — 17/10/2026

**SUPERADA PER #1006** la PR #868, tancada sense merge. Incorporats byte-idèntics web/inc/PackPaymentGate.php (blob 8093c0723aad330b0c00027362d985823290bba2), el test uc015_pack_fraction_checkout_test.php (blob 3cb57898ae50ffbcecbb6d74d997a1cc576fca81), README, dossier 12 i evidència. La restricció SIF_ENV s'aplica a DEV/DEVELOPMENT/TEST/TESTING amb els altres flags exigits. No s'ha activat cap flag.
Les 108 proves PHP PASS són evidència de la PR #868 al seu commit, no de GitHub Actions ni de MySQL real. La correcció de sessions #1003 també s'ha incorporat byte-idèntica a #1006 i ha quedat SUPERADA PER aquest candidat. Main de referència: 89859625f94629c56d83649cf7c62358a962f22d. #1006 continua no fusionada, sense desplegar.
UC-015 general: NO-GO fins al connector fiscal multireceptor, release del SIF, MySQL/Redsys/E2E i aprovacions pendents.


## Revalidació 17/10/2026 — tipus d'assignació del retorn PACK (UC015-PACK-STATUS-ALLOC-TYPE-01)

**Tall:** `main@1d8538ad50af6da47e3db4f64a36acf041528d50`, PR #1006 abans del canvi `cd94de6962c539f2fbd233bcd3276ad679e8545d`. Contrast amb GRUP ja integrat, `RedsysGroupPaymentStatusPolicy.php` blob `c9da60731f04b506e80a79597d4a5d96ba1a239a`, que exigeix `TIPUS_ASSIGNACIO=INVOICE_PAYMENT`.

**Defecte:** `RedsysPackPaymentStatusService::status()` seleccionava `payment_allocation` sense `TIPUS_ASSIGNACIO` i `PackReturnReceiptStatusPolicy::classify()` podia declarar `CONFIRMED` per import, F1 ISSUED i lots compatibles encara que el tipus d'assignació no fos un pagament real de factura. És una inferència directa del codi, no una prova de banc ni dades reals.

**Correcció dins la candidata propietària #1006 (sense PR competidora):** afegir `pa.TIPUS_ASSIGNACIO` al SELECT de només lectura i exigir `INVOICE_PAYMENT` en cadascuna de les assignacions del rebut; tipus absent o diferent = REVIEW. Sense crear ni modificar cap CHARGE, F1, cua, outbox, pagador o enllaç WEB. No relaxa la comprovació de lots, import, intenció i factura.

**Proves preparades:** `sif/tests/run-uc015-pack-return-no-db.php` incorpora fixtures positives tipades i dos casos negatius; `sif/tests/run-uc015-pack-status-service-no-db.php` inclou comprovació de SQL i dos casos negatius a PDO sintètic. La revisió de contracte és estàtica. **Les proves natives sobre el nou HEAD i CI no consten executades en aquest increment**; no reutilitzar com a PASS les xifres anteriors. Resta NO-GO d'integració/release i d'entorn; dependències #976 manifest SIF, #856/#778 executor fiscal multireceptor, MySQL/Redsys/SMTP/PDF/QR/AEAT/E2E.

No s'ha fet merge, rebase, FTP, DDL, activació de flags ni cap canvi a original/ o codi-drive/.


## Tall de contrast canònic / codi-drive / original i proves natives — 17/10/2026

**Baseline fixa d'aquest contrast:** `main@40a7c5cfae8b277d2aa4dbe923025b81388d72bb`, candidata de retorn PACK `#1006@a7ef6ebf0df86221953715f6811a4994e03041eb`. Són SHA de Git verificats, no fitxers del hosting ni afirmacions de desplegament.

| Fitxer canònic | SHA main / font històrica; candidat si canvia | Classificació |
| --- | --- | --- |
| `web/FiltresPacks.php` | main, drive i original `00b22f46` | **Ja consolidat** |
| `web/InscripcioPack.php` | main `c284326a`, drive `b9d0109c`, original `57089a8f` | **Adaptat a main**; diferència no és una regressió acreditada |
| `web/PagamentGrupAutomatic.php` | main `b872b289`, drive PAY `56634ee4`, original `172d1d17` | **Adaptat**; no restaurar el salt PAY antic |
| `web/ajax/enviarInscripcioPack.php` | main `2a9199ef`, drive `2984d114`, original `817cf52d` | **Adaptat**; manté idempotència i alta; no copiar legacy |
| `web/DescompteGrup.php` | main `f92159e0`, drive `75967f7e`, original `dcda092f` | **Adaptat**; rutes compartides amb altres fronts |
| `web/inc/SifPaymentIntentClient.php` | main i drive PAY `92cfc8cf` | **Ja consolidat** |
| `web/inc/PackPaymentGate.php` | main `22abf17d`, drive PAY `00487684`, candidata `8093c072` | **Pendent de promoció #1006**; guard fraccions DEV/TEST |
| `web/inc/PackBillingConfirmation.php` | main `ef5c78ef`, candidata `7f79058c` | **Pendent de promoció #1006**; sessions separades per IDPAG |
| `web/pagina_efectuar_pagament_grup_automatic.php` | main `ca980c04`, drive PAY `4cdc1443`, candidata `aeb58e8c` | **Adaptat en #1006**, amb solapament històric GRUP ja integrat; revalidar composició abans de merge |
| `sif/src/Service/PackReturnReceiptStatusPolicy.php` i `RedsysPackPaymentStatusService.php` | absents de main; candidata `da567ea8` / `ccf99c0c` | **Pendents de promoció #1006**; tipus d'assignació protegit |
| `sif/config/pay-domain-deployment.json` | main `ed6511e4` (891 SIF); #976 `7834898f` (879 SIF), falten tres rutes PACK a ambdues fotos | **Pendent de promoció al front propietari #976**; NO editar ni substituir el manifest d'un altre front |
| Callbacks legacy WEB i dades originals | `codi-drive/` i `original/` són només fonts de contrast | **Substituïts per les vies SIF/REVIEW** en els fluxos nous, sense promocionar escriptures antigues |
| Fitxers físicament publicats a PAY/WEB-DEV/PRE/PROD | sense inventari contrastat del hosting | **Pendent de determinar**; main o PR no equivalen a fitxer desplegat |

**Traça de recorregut i recuperació comprovada estàticament:** alta POST amb `REQUEST_ID`/fingerprint/named lock i inscripcions WEB → `PagamentGrupAutomatic` → `PackPaymentGate` + `PackBillingScope` + confirmació fiscal opcional i exigible sota flag → `SifPaymentIntentClient` HMAC i contracte immutable `IDPAG/DS_ORDER/UUID_INTENT/import` → Redsys `MerchantURL` SIF → notificació autenticada i cua → `RedsysPackInvoiceService` / `SharedReceiptWorkerBridge` / `InvoiceService::settleSharedConfirmedReceipt` → F1 només descoberta, 1 CHARGE amb N `payment_allocation` de tipus `INVOICE_PAYMENT`, lots `enrollment_fund_movement`, projecció WEB i outbox → retorn neutre i consulta PAY→SIF read-only. Un retorn bancari, un `PROCESSED` aïllat o imports sense tipus correcte **no** confirmen cap pagament. Error de signatura, scope, import, pagador/recipient, timeout, callback duplicat o cobertura → denegació, `PROCESSING` o `REVIEW` i reconciliació sense segon càrrec automàtic. Aquesta lectura no executa els efectes MySQL.

**Proves natives executades sobre blobs de Git exactes** (PHP 8.4.24, Node 22.16.0):
- `php -l` de les dues classes PHP de la correcció: **2/2 PASS**; SHA blob `da567ea8` / `ccf99c0c`.
- Prova pròpia aïllada que carrega **la classe real** `PackReturnReceiptStatusPolicy`, amb 20 variacions sintètiques: **20/20 PASS** (no és el runner complet de GitHub).
- Prova pròpia aïllada que carrega **les dues classes reals** i simula els repositoris i `PDO`, amb 10 comprovacions (inclou SQL `pa.TIPUS_ASSIGNACIO`, faltes i tipus incorrecte): **10/10 PASS**, sense MySQL real.
- `node sif/tests/run-uc015-pack-release-no-db.cjs`, runner i checker exactament coincidents amb Git: **15/15 PASS**; `node --check` **2/2 PASS**. Aquest PASS és de la lògica pura, no del manifest actual.

**No executat en aquest tall:** els dos runners PHP complets versionats, el checkout complet, CI del nou HEAD, `--strict` sobre els manifests complets i el builder, MySQL8, Redsys, HTTP i cookies reals, notificacions, WEB.fact_rels, PDF/QR, AEAT, DEV/PRE/PROD. Per contrast estàtic, el manifest SIF de main manca de les tres rutes requerides; el resultat de release continua **NO-GO**. No atribuir els tests d'altres commits al nou SHA.

**Evidència versionada:** [2026-10-17-pack-allocation-type-guard-native.json](../../05-proves-i-evidencies/UC-015/2026-10-17-pack-allocation-type-guard-native.json). El registre diferencia `PASS` local d'`NO EXECUTAT` E2E i conserva SHA i límits. No s'ha fet merge, FTP, DDL, activació de flags ni modificació d'original o codi-drive.

## Lliurament incremental — lectura del ledger abans d'ERROR/CANCELLED/PENDING (17/10/2026)

**Base reconciliada:** `main@04f2d65dadc08b91f0449bb32157fe5e251b5dd2`. Codi de la correcció: commit `f3c9d938033783d57c568f128874b83b0b8b8e26` de la PR #1006; sense merge a main.

**Defecte reproduït:** la política read-only PACK permetia `REJECTED` per un callback bancari signat de codi 0180 encara que ja existís un moviment `payment_transaction` de la mateixa ordre. El servei no consultava el ledger quan el worker no era `PROCESSED`. També es podia mostrar `PENDING` o `CANCELLED` amb moviment ocult. Test sintètic de regressió de la classe anterior: esperat `REVIEW`, obtingut `REJECTED`.

**Solució de codi, sense cap escriptura:** la consulta SIF llegeix com a màxim dos moviments per `DS_ORDER` amb comparació binària per a TOTS els estats, no només `PROCESSED`. Si hi ha moviment i worker absent/no terminal (o notificació absent), la política retorna `REVIEW`; només admet `REJECTED` amb resposta signada i sense prova econòmica contradictòria. El `CONFIRMED` conserva els seus requisits estrictes d'un CHARGE, invoice allocations de tipus `INVOICE_PAYMENT` i lots conciliats. La consulta només fa SELECT; el navegador no crea ni reintenta cap CHARGE.

**Tests inclosos a la mateixa PR:** `sif/tests/run-uc015-pack-return-no-db.php` afegeix casos negatius sobre ERROR signat, cancel·lació amb moviment, absència de callback i worker RETRY amb moviment. `sif/tests/run-uc015-pack-status-service-no-db.php` força consulta del ledger també per PENDING i distingeix ERROR sense moviment de ERROR amb moviment. Arnesos PHP locals amb blobs exactes: política 25/25 PASS, servei amb PDO simulat 17/17 PASS, php -l 2/2 PASS; FALLADA esperada a la versió precedent. **Runners PHP complets del repositori, CI, MySQL 8 i banc no executats encara al tall d'aquest increment**; no confondre arnesos amb E2E.

[Registre versionat de la prova i els SHA](../../05-proves-i-evidencies/UC-015/2026-10-17-pack-terminal-ledger-no-db.json). Requisits pendents: composició del manifest SIF que coordina #976, executor fiscal multireceptor de #856/#778/#679, revisió de fraccions, HTML/cookies reals, BD/worker, SMTP/outbox, AEAT/PDF/QR i proves d'entorn. Sense merge, DDL, FTP, desplegament ni activació de flags.

## Evidència real executada després de la correcció — 17/10/2026

**Tall del codi:** `#1006@005ac51664bff6927855fd3900fa613efdb0971c`, basat en `main@04f2d65dadc08b91f0449bb32157fe5e251b5dd2`; `main` ha continuat avançant en altres UC després d'aquest tall. Sense merge.

S'han executat cinc **runners originals** del repositori, amb els mateixos hashes de contingut `git hash-object` que la PR, en un espai local aïllat de fitxers reconstruïts: `sif/tests/run-uc015-pack-return-no-db.php` **72/72 PASS**, `sif/tests/run-uc015-pack-status-service-no-db.php` **25/25 PASS** (PDO sintètic), `web/tests/uc015_pack_return_browser_test.cjs` **18/18 PASS**, `sif/tests/run-uc015-pack-release-no-db.cjs` **15/15 PASS**, `sif/tests/run-pay-web-dependencies-parser-test.php` **16/16 PASS**. **Total: 146/146 comprovacions PASS**. Les proves inclouen la regressió de CHARGE contradictori i els retorns CURS/GRUP/PACK al parser. `php -l` dels PHP executats i `node --check` dels JS executats PASS.

Les proves executen **codi real i fitxers de test exactes**, però no constitueixen un checkout complet ni una instal·lació funcional: sense MySQL8 real, HTTP bancari, cookies de navegador real, workers concurrents, SMTP, PDF/QR, AEAT, o DEV/PRE/PROD. Els dos jobs CI de #1006 observats al HEAD `005ac51664bff6927855fd3900fa613efdb0971c` (`38981366486` / `38981366489`) van fallar amb `runner_id=0`, `steps=[]`; **no són tests fallits de PHP, sinó CI sense cap pas executat**.

[Registre amb els blobs SHA i els límits](../../05-proves-i-evidencies/UC-015/2026-10-17-pack-terminal-ledger-no-db.json). Es manté **NO-GO** de release (3 rutes SIF del retorn PACK encara absents al manifest compartit #976), executor multi-receptor #856/#778, i proves d'entorn. Sense FTP, DDL, flags, merge ni desplegament.

## UC015-PACK-RETURN-RACE-01 · Respostes asíncrones obsoletes (17/10/2026)

**Baseline exacte:** PR #1006 @ `9514593c48e90d8bde31f3cc58175ee258686bf6` i JS `95669fefc6ff9522727c2055661ee3af0c53d0f9`, test base `2bdc9b7e0287cb46e56c70aa3d615e8f7820c285`. El canvi queda en aquesta mateixa candidata, sense solapar serveis de GRUP, manifest SIF de #976 o l'executor multireceptor de #856.

**Defecte reproduït:** la resposta d'una consulta de l'estat PACK podia resoldre's després d'una reconsulta més nova, inclòs un transport que ignora l'AbortSignal i la recuperació bfcache. La primera consulta podia desbloquejar prematurament el botó mentre l'actual continuava pendent i, si arribava tard, substituir la indicació fiscal més recent, fins i tot un REVIEW per un CONFIRMED antic. La regressió executada contra el blob original retorna FAIL ('old request may not unlock the newer read'); no representa un pagament bancari real.

**Correcció executable:** `web/js1619773569/pay-pack-return.js` introdueix una generació per lectura, l'invalida en `pagehide` i comprova la generació després del fetch i del parseig JSON, en errors i al finally. La reconsulta més recent és l'única que pot modificar l'estat visible, reprogramar polling i habilitar el botó. Cap POST, recobrament, canvi de cookie, HMAC o alteració fiscal.

**Regressions a `web/tests/uc015_pack_return_browser_test.cjs`:** fetch obsolet que acaba durant la lectura nova, fallada tardana, èxit tardà i JSON tardà després de bfcache. `node` 22.16.0 amb els blobs exactes del test i JS: **30/30 PASS**; `node --check` dels dos fitxers PASS. Baseline antiga + suite nova: **FAIL esperat**. És una prova sintètica de l'UI, sense browser real, banc, hosting ni MySQL8.

**Evidència versionada:** [2026-10-17-pack-browser-stale-result-no-db.json](../../05-proves-i-evidencies/UC-015/2026-10-17-pack-browser-stale-result-no-db.json). Els resultats de proves fiscals/comptables anteriors es conserven per SHA; no confondre aquesta regressió amb E2E ni amb la completitud de la UC. **NO-GO** fiscal/multireceptor/manifest/entorn; no merge, DDL, FTP ni flags.

## UC015-PACK-FROZEN-MEMBERS-01 · Cobertura d'inscripcions del rebut (17/10/2026)

**Font i SHA:** main revisat `7c26dde0f0887350b9d6a53cdb06354c2c826316`; aquesta candidata #1006 abans del canvi `32faf540b3d959e07ccab03a0c7cc87bf5f1a68f`. El productor `LegacyPackSnapshotRepository::loadByIdpag()` crea `SNAPSHOT_JSON.pack.ID_PACK` i `items[].inscription.ID/IDPAG`; `PackPaymentCommercialStager` els valida i `RedsysPackPaymentIntentService` els congela al SIF. Es contrasta el contracte vigent DEC-INT-PACK-GRUP-2026-10-12-01 i DEC-FRAC-2026-10-11-01..06, sense introduir una regla fiscal nova.

**Defecte reproduït amb el blob previ:** `PackReturnReceiptStatusPolicy` exigia CHARGE, assignacions `INVOICE_PAYMENT`, F1 emeses i lots amb `SOURCE_ID` intern coherent, però podia classificar `CONFIRMED` amb un lot de matrícula **703** externa al PACK congelat de matrícules 701/702, sempre que els imports quadressin. La regressió afegida retorna al codi anterior **FAIL esperat: Expected REVIEW got CONFIRMED**. No és una prova de dades reals.

**Solució només lectura, sota la mateixa PR propietària #1006:** abans de permetre `CONFIRMED`, analitza `SNAPSHOT_JSON` de l'intent SIF, comprova `pack.ID_PACK = SOURCE_ID`, llista ordenada i no buida d'inscripcions úniques amb `IDPAG` consistent, i obliga que **cada** `enrollment_fund_movement.ID_INSC_DESTI` pertanyi al conjunt congelat. Snapshot absent, JSON il·legible, PACK aliè, IDPAG diferent, membres duplicats o lot extern => `REVIEW`; ni credencials, ni factures, ni pagaments, ni taules es modifiquen. Les fraccions poden cobrir només un subconjunt legítim de matrícules.

**Proves PHP8.4 natives executades sobre blobs Git exactes en un espai sintètic:** `php sif/tests/run-uc015-pack-return-no-db.php`: **78/78 PASS**; `php sif/tests/run-uc015-pack-status-service-no-db.php`: **27/27 PASS**, PDO fake; `php -l` dels tres fitxers PASS. El navegador PACK manté **30/30 PASS**, parser PAY **16/16**, gate de manifest pur **15/15**: **166/166 PASS locals**, no és un E2E ni una prova de MySQL real. Es conserva el FAIL del baseline i l'històric anterior per SHA.

**Evidència:** [2026-10-17-pack-frozen-members-no-db.json](../../05-proves-i-evidencies/UC-015/2026-10-17-pack-frozen-members-no-db.json). El front multi-receptor #856/#778 encara requereix l'executor N F1/1 CHARGE; aquest guard no l'implementa. Manifest SIF a càrrec de #976, tres paths PACK pendents. Sense merge, DDL, FTP, flags, Redsys ni validació fiscal/entorn.
