# UC-015 — Retorn Redsys de PACK verificable per intent (continuació #971)

**Tall de main revisat:** ac7ca979e6e9019bf425f60054038c9f60a8b6d4 · 16/10/2026.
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
3. **Nou handoff segur després d'intent validat:** web/inc/PayPackReturnContext.php::remember guarda en sessió PAY (cookie Secure/HttpOnly/SameSite Strict) un selector aleatori de 128 bits, limitat a l'host, canal PACK, IDPAG, DS_ORDER, UUID intent en forma de hash i TTL 12 hores. Diverses operacions/pestanyes no se sobreescriuen. No pot habilitar un segon càrrec.
4. La construcció Redsys conserva DS_MERCHANT_MERCHANTURL al callback SIF signat; **URLOK i URLKO van tots dos** a /respostaPagamentPack.php?view=<selector> només per al PACK amb confirmació habilitada. PACK legacy amb flag OFF conserva el retorn genèric prudent. GRUP no es modifica, depèn de #971/UC-016.
5. La pàgina PAY pròpia no interpreta paràmetres del banc. web/js1619773569/pay-pack-return.js fa GET de només lectura a /ajax/consultar_estat_pagament_pack.php?view=<selector>, amb la mateixa sessió. Bfcache i reconsulta revaliden, mai envien formulari de cobrament.
6. El PHP PAY resol el selector sota cookie i host PAY, rebutja ús creuat i origen no same-origin, i envia **POST server-to-server HMAC** /api/redsys/pack-status.php amb rol PAYMENT_CHANNEL, timestamp, UUID anti-replay i DS_ORDER/IDPAG. L'endpoint SIF consulta intent, notifica Redsys, cua i ledger. La consulta pot registrar l'antireplay de l'API interna, però **no escriu cap factura, pagament, outbox ni projecció WEB**.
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

**Ja consolidat a main:** lectura del callback i repositoris de Redsys, worker idempotent, InvoiceService, payment_transaction, payment_allocation, enrollment_fund_movement, PayWebRouter i files de la ruta antiga. **Adaptats en aquest canvi:** web/pagina_efectuar_pagament_grup_automatic.php i sif/config/pay-web-routes.php, preservant els guards i rutes GRUP i CURS. **Nous:** sif/public/api/redsys/pack-status.php, sif/src/Service/PackReturnReceiptStatusPolicy.php, sif/src/Service/RedsysPackPaymentStatusService.php, web/inc/PayPackReturnContext.php, web/inc/PayPackStatusClient.php, web/ajax/consultar_estat_pagament_pack.php, web/respostaPagamentPack.php, web/js1619773569/pay-pack-return.js i tres tests.

**Substituït conceptualment:** per al PACK amb confirmació habilitada, el retorn genèric compartit no ofereix consulta específica; el nou resultat és independent de pay-course-return.js i de course_return_v1. No es restauren callbacks PHP legacy, fonts codi-drive, original ni secrets.

**Pendent determinar en runtime:** versions desplegades reals, valoració fiscal de receptor multi-F1, documents PDF i proves de l'host; que els fitxers existeixin a la branca no demostra que es trobin al servidor.

## Evidència executada (PHP 8.4.24, Node 22; proves sintètiques, sense DB)

| Comprovació | Estat |
| --- | --- |
| php -l serveis i endpoint SIF, classes i endpoint PAY, pàgina de retorn | PASS |
| php sif/tests/run-uc015-pack-return-no-db.php | **44/44 PASS** — estats, CHARGE, import, factures i lots fiscals |
| php web/tests/uc015_pack_return_offline_test.php | **25/25 PASS** — capacitats en dues pestanyes, mateixa sessió, expiració, origen, resposta HMAC i fail closed |
| node web/tests/uc015_pack_return_browser_test.cjs | **18/18 PASS** — view, UI, fetch same-origin, bfcache, errors, no segon POST |
| Node router real / servidor local amb HTTP real / MySQL 8 dues connexions / sandbox Redsys / callback end-to-end / GP2 / DEV-PRE-PROD / AEAT / PDF-QR | **NO EXECUTAT** |
| GitHub Actions de PR #1006 | **FAIL d'infraestructura, sense passos executats**: run 38901785063, job 116975540230, `steps=[]`. UC-015 SIF checks al mateix HEAD (run 38901785167, job 116975541000) igual. **PHP/Node a CI NO EXECUTATS**, no inferir defecte funcional |

Els blobs de codi i les proves de la branca s'han contrastat amb els fitxers provats localment per hash; el helper PrismaPayUrls.php prové de main. No s'ha reproduït un host complet ni fet cap certificació real de SIF.

## Dependències propietàries i packaging: NO DUPLICAR

- **#954** és propietari de sif/config/pay-web-dependencies.json. La branca encara **NO** declara les noves dependències privades PAY. El propietari ha d'afegir: inc/PayPackReturnContext.php, inc/PayPackStatusClient.php, ajax/consultar_estat_pagament_pack.php, respostaPagamentPack.php, js1619773569/pay-pack-return.js, i executar el builder/route checks. No sobreescriure el manifest en una PR competidora.
- **#976** (amb altres fronts de GRUP) és propietari de sif/config/pay-domain-deployment.json. Ha d'incorporar en sifFiles les tres peces SIF noves (src/Service/PackReturnReceiptStatusPolicy.php, src/Service/RedsysPackPaymentStatusService.php, public/api/redsys/pack-status.php). El builder de PAY exigeix un manifest SIF complet; sense aquest pas, la release és **NO-GO**.
- **#1003** incorpora una correcció separada de sessions de confirmació fiscal PACK (encara draft/no merged), no és prerequisit tècnic per al nou selector però sí una regressió de navegador pendent d'integrar.
- **#886** (IDPAG persistent WEB/INTRANET) ja figura **MERGED** a GitHub al tall del 16/10/2026. No se'n dedueix execució de migració, disponibilitat de dades o desplegament. **#954** conserva els deltes gp2/enllaços que només són en branca.
- **#868** corregeix PackPaymentGate de fraccions DEV/TEST; aquesta branca no el modifica.
- **#856 / #778 / #679** tenen els buits de receptor multifactura i validació fiscal; aquesta consulta no fabrica cap nova F1.
- **#899 / #976 / #962** tracten titularitat i worker compartit; no alterar les seves dependències.
- **#971** continua la consulta terminal GRUP i la verificació conjunta del retorn de PACK i GRUP.
- Per GO: reconciliar PR/manifest, revisió de races d'estat SIF, tests HTTP reals de cookies Strict des de Redsys, import per fraccions i cas mixt/preemès, notificacions idempotents, integritat BD, rollback/replay, WEB.fact_rels, AEAT/PDF/QR i autorització separada de DEV/PRE/PROD. No s'ha fet cap merge, FTP, DDL, SMTP, pagament real ni activació de flags.

**Conclusió:** pas real d'implementació en una branca, contracte del retorn PACK desenvolupat però encara no desplegable amb manifests antics i no suficient per declarar UC-015 completada.
