> **Promoció selectiva al front canònic #1006 (17/10/2026).** Aquest dossier es va publicar primer a la PR d'auditoria #1079, sense merge, i ara es conserva en la candidata de codi UC-015. Les referències a l'estat anterior de la PR #1079 són història amb SHA; els estats vigents s'han de contrastar amb main i els dossiers 26–28. **SUPERADA PER #1006** la separació de PRs per a aquest lot de proves/documentació. Cap GO o desplegament.\n\n# UC-015 — Reauditoria de la junta canònica WEB–PAY–SIF i procedència (17/10/2026)

**Estat:** auditoria nova i regressió estàtica versionada, **UC-015 PARCIAL / NO-GO funcional, fiscal i de release**. No és una declaració de desplegament ni un autoritzador d'activació.

## 1. Tall revisat, fonts i regles

- Repositori: orgmeriemprismacat-del/verifactu. **Main fixat:** [489c2bcff4a1dae1b95c369c171e817f199a1142](https://github.com/orgmeriemprismacat-del/verifactu/commit/489c2bcff4a1dae1b95c369c171e817f199a1142). La branca d'aquesta reauditoria deriva exactament d'aquest SHA.
- Llegits al mateix main: AGENTS.md, README de l'arrel/WEB/SIF, registre-decisions, protocol de governança, DEC-FRAC-2026-10-11-01..06, DEC-INT-PACK-GRUP-2026-10-12-01 i dossier UC-015 (fitxa 01, addendes i traça gp2 14). Els documents històrics es conserven.
- [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006) **OPEN/DRAFT, head 310a7b3020f9c4cc136632de1b5fd84abe002a8d**: checkout PACK/fraccions, sessions i nou retorn opac PAY–SIF; 57 fitxers modificats; 12 commits davant de main, 0 darrere al tall. No és main.
- [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) **OPEN/DRAFT, head b72bf43831937856b9b31019a10e06068500a65c**: integració GRUP i propietat del manifest compartit. La branca és més antiga que main.
- [#856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856) **OPEN/DRAFT, head 81e9809fc7d5b31eedc9fd65249f2376ee1ca8fc**: consentiment/preflight de multireceptor, **no executor transaccional complet N F1 + un CHARGE**.
- [#1051](https://github.com/orgmeriemprismacat-del/verifactu/pull/1051) **OPEN/DRAFT, head fbb3cb753d50af5eaabb5178d861399e1e628e77**: comparteix la pàgina WEB de pagament PACK/GRUP amb #1006; cal integració selectiva.
- [#1008](https://github.com/orgmeriemprismacat-del/verifactu/pull/1008) **MERGED**: va consolidar, entre altres, canvis gp2/IDPAG/UC-107 que eren a la #954. #954 es tanca com a superada, **no** vol dir que calgui reimportar-la. #868 i #1003 es van tancar sense merge directe i el seu treball PACK és a #1006.

Regla vigent: una matrícula PACK no implica per definició una sola F1 ni un cobrament sempre íntegre. **SUPERADA PER DEC-INT-PACK-GRUP-2026-10-12-01 i DEC-FRAC-2026-10-11-01..06** la regla genèrica de factura única/cobrament íntegre de fitxes antigues. Distinció estricta entre preu brut, descompte, cobertura fiscal vàlida, import real del CHARGE, pagador declarat, titular dels fons i destinatari de factura. Les excepcions fiscals i el multireceptor necessiten autoritat fiscal, no un fallback tècnic.

## 2. Recorrregut comprovat (sense atribuir runtime a una classe solta)

| Punt | Entrades, consumidor i dades canòniques | Error i recuperació |
| --- | --- | --- |
| PK-A01/02: consulta i alta | Pàgines PACK i JS de WEB, formulari; dades de catàleg/preu/descompte i edicions publicades; POST a web/ajax/enviarInscripcioPack.php | Falta de component, termini, origin o requestId vàlid: rebutjar abans de mutar. No confiar en imports del POST. |
| PK-A03/04: inscripcions | Alta amb mateixa-origin, Fetch Metadata, requestId v4 i hash; request lock + locks UC-107 per component; IDPAG persistent; INSERT de N inscripcions amb ordinal/descompte/snapshot; commit | Replay mateix RID/hash retorna confirmació; hash diferent o snapshot corrupta: 409. Error abans de commit: rollback; error postcommit no pot provocar alta duplicada. Concurrència MySQL real pendent. |
| PK-A04b/04c: invitació | Token de confirmació; enviament a correus; transport privat PAY /pagaments/ amb fragment i gp2 opt-in. Les proves de correu no equivalen a SMTP lliurat | Caducitat/reemissió V1/gp2 segueix pendent de decisió. Fallada de correu postcommit no anul·la inscripcions; reentrega idempotent, sense nou IDPAG. |
| PK-A05/06: consentiment i checkout | web/pagina_pagament_grup_automatic.php, PackPaymentGate i pàgina compartida de checkout; rellegeix WEB, valora import en cèntims, valida confirmació fiscal si flag habilitat; crida SifPaymentIntentClient de servei | Identitat, ordinals, import, consentiment, nonce/CSRF o entorn divergents: error 409/guard; no Redsys. Reintents d'intent només amb prova SIF idempotent i sense evidència bancària prèvia. |
| PK-A07: Redsys | MerchantURL signat a SIF; notificació amb signatura, DS_ORDER, import, terminal i moneda; redsys_signed_callback_evidence, redsys_notifications i cua | URL OK/KO del navegador no és cobrament; callback invàlid/tardà/repetit o inconsistent: REVIEW/recuperació per ordre canònica, sense segona factura o CHARGE. |
| PK-A08: worker i persistència | RedsysCallbackWorker i RedsysPackInvoiceService; quan el contracte compartit és habilitat/autoritzat, SharedReceiptWorkerBridge, factura i factura_linia, payment_transaction, payment_allocation, enrollment_fund_movement, shared_receipt_fund_ownership, notification_outbox | Rollback de tot el rebut si falla cobertura, propietat, import o outbox atòmic. Reprocessar només sobre el mateix DS_ORDER. Via legacy retirada de WEB no es pot restaurar. |
| PK-A09: retorn PAY | **Només a #1006:** PayPackReturnContext, PayPackStatusClient, endpoint HMAC /api/redsys/pack-status.php, PackReturnReceiptStatusPolicy, vista/JS read-only. PENDING / PROCESSING / CONFIRMED / REJECTED / REVIEW / CANCELLED | Cap UUID/PII a URL; read selector opac, cookies, POST/Redirect/GET, reconsulta i protecció bfcache. CONFIRMED exigeix CHARGE real, F1 emesa i lots/procedència del pagador congelat; incoherència -> REVIEW. |
| PK-A10: efectes postcommit | Projecció WEB/legacy, fact_rels, outbox, notificacions, PDF/QR/AEAT i incidències d'operació | Recuperar consumidor sense alterar cobrament/factura immutables; SMTP, projecció real, PDF/QR i AEAT encara no verificats com a E2E. |

Cap d'aquests punts acredita que les URL, els certificats, els cron/worker, el manifest del host o la DB objectiu siguin els desplegats.

## 3. Classificació de codi-drive i original davant main

SHA de blob abreujats, del **mateix main fixat**. Un delta amb l'origen no és per si mateix un defecte.

| Fitxer canònic WEB / dependència | Blob main | codi-drive/web-actual | original/web | Classificació i raó |
| --- | --- | --- | --- | --- |
| ajax/enviarInscripcioPack.php | 2a9199ef | 2984d114 | 817cf52d | **Adaptat i a main**: RID/hash, IDPAG, locks UC107 i fragment privat per invitació. #954→#1008, no repromocionar. |
| DescompteGrup.php | f92159e0 | 75967f7e | dcda092f | **Adaptat i a main**: productor compartit; no recuperar token en path legacy. |
| ajax/mostrar_pagina_pagament_grup_automatic.php | 971c6642 | a74d0daa | a74d0daa | **Adaptat i a main**: consumidor de PAY/privacitat evolucionat. |
| pagina_pagament_grup_automatic.php | a836c394 | 586cb764 | 586cb764 | **Adaptat i a main**, mantenir transport de sessió. |
| PagamentGrupAutomatic.php | b872b289 | 36f0ad92 | 172d1d17 | **Adaptat i a main** per tall WEB→PAY. |
| InfoPack.php / Pack.php | 91703d53 / 21be5926 | 8f1f933c / ce9de4ef | 6ab571a4 / d73abb88 | **Adaptats**: no sobrescriure el catàleg canònic amb una versió d'origen. |
| InscripcioPack.php / EdicioPack.php | c284326a / ae61424c | b9d0109c / db892041 | 57089a8f / b33f99dc | **Adaptats** per regles actuals de formulari/edicions. |
| FiltresPacks.php | 00b22f46 | 00b22f46 | 00b22f46 | **Ja consolidat byte-idèntic**. |
| pagina_inscripcio_pack.php | 994d1245 | 079460dc | 7b0106b0 | **Adaptat i a main**; preserves procés POST i JS vigent. |
| pagina_efectuar_pagament_grup_automatic.php | ca980c04 | dc9f6b99 | 340b05b7 | **Adaptat a main + pendent combinació de PRs**: #1006 aporta retorn PACK, #1051 endureix GRUP. El PAY codi-drive també és divergent (4cdc1443), no és substitut. |
| realitzaPagamentPackAutomatic.php | **ABSENT** | només variant de prova a web-actual | 2663169e | **SUBSTITUÏT/retirat**: no restaurar directes fiscals antics ni variant Prova. |
| Retorn PACK (5 WEB + 3 SIF) | **ABSENT en main** | no és font autoritzada | no hi ha equivalent segur | **Pendent de promoció per #1006**; no duplicar classes ni endpoint. |
| Executor N F1 / 1 CHARGE multireceptor | **No acreditat** | no promocionar legacy | no promocionar legacy | **Funcionalitat realment incompleta**. Planner/preflight no són emissió fiscal atòmica. |

Això és una matriu de procedència selectiva del recorregut UC-015, no una afirmació de paritat de totes les carpetes.

## 4. Defectes, límits de propietat i release

**RELEASE-UC015-01 (comprovat):** el manifest sif/config/pay-domain-deployment.json de main, blob **2b5ebe6a6fb9496efa2a26e19d610f451a74eb59** (900 rutes sifFiles) i el manifest de #976, blob **14ce6ceb4bb393640cf6b8e913cd9f0ea45db0f1** (904 rutes), **ometen** aquests 3 fitxers que #1006 aporta:
- public/api/redsys/pack-status.php
- src/Service/PackReturnReceiptStatusPolicy.php
- src/Service/RedsysPackPaymentStatusService.php

La #1006 ja incorpora gate de release pur, però **això no modifica el manifest ni lliura els fitxers al hosting**. Propietat: #976; comentaris previs a #976 ja documenten aquestes rutes i les migracions/permisos SELECT del journal signat i ownership. Cal preservar també totes les rutes posteriors ja incorporades a main, **no copiar el JSON històric de #976 per damunt**. El manifest PAY separat a #1006, blob bc4519191670a4f3042fd9eb83e1976e7b57c187, sí conté els 5 nous fitxers WEB; el de main, blob 7ef852d19c981e2e16c3818de5559513c7fc1fb7, no els conté perquè #1006 no s'ha integrat.

**COMPAT-UC015-02:** #1006 i #1051 comparteixen web/pagina_efectuar_pagament_grup_automatic.php, amb comportaments diferents i necessaris. Conservar simultàniament la verificació de l'intent SIF/GRUP de #1051 i el retorn PACK opac de #1006; no reemplaçar la pàgina sencera amb una de les dues versions. Fitxers i prova: confirmar un sol intent per DS_ORDER, MerchantURL del SIF, cap V1 nou, preservació dels selectors PACK i GRUP i navegador/worker reals. Ja comunicat entre propietaris.

**FISCAL-UC015-03:** #856/#778 requereixen executor multireceptor vàlid, decisions d'IVA/IDOtro/internacional i dades de titularitat/destinatari; 409/REVIEW abans del banc fins a resolució. No inventar receptor únic ni aplicar fraccions en PRE/PROD fora dels gates vigents.

**MIGRACIONS / SELECT:** verificar sense executar per aquest lot la presència i permisos dels esquemes redsys_signed_callback_evidence i shared_receipt_fund_ownership. La lectura read-only nova faria error tancat amb taula absent. La custòdia física no queda certificada per la simple presència de scripts SQL al repositori.

## 5. Canvi d'aquest lot i proves

**Fitxer executable nou i sense solapament:** web/tests/uc015_pack_canonical_seam_static_test.cjs. És un guard de regressió estàtic que llegeix les quatre peces canòniques (alta PACK, checkout compartit, factura PACK i notificació PACK) i comprova la no-restauració del writer fiscal WEB retirat. **No** edita cap servei, worker, manifest, workflow, original, codi-drive o front propietari d'una altra PR. No intenta substituir el gate de release de #1006.

Ordre a executar quan hi hagi checkout complet:

    node web/tests/uc015_pack_canonical_seam_static_test.cjs

**PASS — contrast estàtic executat amb fonts del GitHub privat en aquest tall: 22/22 assercions**, incloses les dues absències del writer legacy; blobs exactes:
- web/ajax/enviarInscripcioPack.php = 2a9199efa57bdeca8ddc9ebe7b03cbd95f59d3e5;
- web/pagina_efectuar_pagament_grup_automatic.php = ca980c040e5e756fd8410367c0a7add3a1d08038;
- sif/src/Service/RedsysPackInvoiceService.php = 4211b8e48a7d0b3d585113cfb91c520735a85f40;
- sif/src/Service/PackPaymentNotificationService.php = 54d48c0d029279e9d244cdd4e16baa08c2abb0ad.

**PASS — sintaxi:** node --check del test nou amb font local comprovada byte-idèntica al blob GitHub **489917eee0e834c75a82c5c9f2f636caf7618dab**. L'execució completa del fitxer Node contra un checkout Git local **NO EXECUTADA**; el contenidor no resol el DNS de GitHub privat. El 22/22 s'ha executat de manera estàtica amb continguts llegits directament pel connector; NO són tests PHP ni HTTP. No comptabilitzar-lo com a 22 proves funcionals de PACK.

**Evidències històriques només atribuïdes a #1006:** 264/264 PASS locals en 5 runners sobre subconjunt de blobs versionats, amb fake PDO i sense banc real; **no reexecutats en aquesta reauditoria**. CI de #1006 fallida amb runner_id=0 i steps=[] al tall declarat per la PR: no equivale a tests PHP FAIL.

**NO EXECUTAT / expressament ajornat:** suite sif/tests/run-uc015-tests.php (MySQL), regressions PHP checkout i sessions de #1006 en conjunt amb #1051, dues sessions reals/concurrència, navegador HTTP/cookies, Redsys sandbox/callback signat, worker postcommit, taules i dades SQL d'entorn, SMTP/outbox, PDF/QR/XML/AEAT, manifest builder --require-complete, DEV/PRE/PROD i proves E2E. Cap nou FAIL d'execució fiscal ni cap PASS de release/acreditació.

## 6. Pendents per poder tancar la UC

1. **Codi/integració propietària:** conjugar selectivament #1006 + #1051 + #976 sense perdre canvis més recents de main; completar manifest, dependències i suite vinculada. #945/#899/#856 i notificacions compartides conserven autoritat sobre els seus fitxers.
2. **Decisions:** no habilitar/emetre multireceptor fins a consentiment fiscal i executor N F1/1 CHARGE verificats; resoldre antiguitat/TTL/reemissió de gp2 si es requereix un cutover i altres decisions de fiscalitat internacional.
3. **Configuració i dades:** comprovar entorn/hosts, claus HMAC i certificat fora del repositori, flags **OFF**, esquema/SELECT, camps de cobertura, IDPAG, ingressos històrics i projecció WEB postcommit. Preparar dades repetibles per fraccions íntegres, successives, prèvies i mixtes.
4. **Acceptació posterior:** 1 CHARGE real per DS_ORDER, factura(es) legítimes i lots reconciliats, callback duplicat/tardà, replay, rollback, error postcommit i reentrega sense doble cobrament; mail i documents reals, sandbox Redsys, AEAT i evidències de PRE abans de GO.

**Cap merge, DDL, desplegament, FTP, cobrament, canvi d'entorn ni activació de flags en aquesta reauditoria.** Les anotacions històriques es conserven amb les seves dates i SHA; l'estat vigent d'aquest document no es propaga com si tot el dossier anterior hagués estat revalidat.
