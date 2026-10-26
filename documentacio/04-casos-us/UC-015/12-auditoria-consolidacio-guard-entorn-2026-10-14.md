# UC-015 — Auditoria nova i consolidació del guard d'entorn

**Data:** 14/10/2026. **Estat:** revisió estàtica parcial del recorregut + correcció executable provada localment; UC no tancada. **PROD:** no inspeccionada, NO-GO de desplegament. Cap merge, FTP, migració, canvi de dades ni activació de flags d'entorn.

## 1. Tall, autoritat i límits

Repositori `orgmeriemprismacat-del/verifactu`, `main@78e6878c15b86092f80fc294c69df74a97a77d6c`, arbre `b67889ed369c932ac3bc1830112b423cca759050`, reconsultat abans de preparar la publicació. No s'ha suposat feta l'auditoria a partir d'una conversa anterior.

Consultats `AGENTS.md`, el registre de decisions, [protocol de decisions](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [DEC-FRAC-2026-10-11-01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md), [DEC-INT-PACK-GRUP-2026-10-12-01](../../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md), README dels canals, fitxa UC-015 i [dossier PACK/GRUP del 14/10](11-web-pay-sif-pack-grup-fraccions-2026-10-14.md). Les notes antigues no són una prova d'absència actual.

**Regla preservada:** separar alta pública, import del rebut i cobertura fiscal. Una operació pot tenir diverses factures i cobraments; s'imputa la cobertura existent i només s'emet la part efectivament descoberta quan correspon. Exemple funcional mixt: factura 50 EUR amb 20 cobrats + rebut nou 50 = 30 a la factura existent + 20 de nova cobertura. És una regla, no una prova MySQL executada aquí. Pagador declarat i destinatari fiscal no són el mateix; la declaració tampoc prova titularitat bancària.

No s'introdueix una decisió funcional nova. La correcció fa complir a WEB la mateixa restricció DEV/TEST que ja aplica `SharedReceiptRuntimePolicy`; no autoritza PRE/PROD. La qualificació fiscal i les excepcions continuen pendents de validació específica.

### PR i SHA de capçalera consultats

| PR | Head revisat per metadades / inventari de fitxers | Estat al tall | Tractament |
|---|---|---|---|
| #840 | `3dd2a02a96ce4c3a4ce0b37f012179a38f190eb0` | Fusionada, merge `71f59823da93e67aecc7dbb545696747d937f0e9` | Fraccions WEB i guard de saldo ja presents a main; no tornar-los a implementar |
| #861 | `4f4e1a667b25cc95df469df938d6d3e3d5a1f507` | Oberta, draft | Pagador abans de cobrar i dossier 11; no tocar-ne els fitxers |
| #856 | `4a4dd6c4ee3f94cad7fee22b37b9b845ad2ec581` | Oberta, draft | Frontera multireceptor, no executor N-F1 |
| #839 | `4ceea0efa037399eeabf02729420502fedf8e857` | Oberta, draft | Custòdia/signatures, checkout compartit i worker |
| #838 | `a34ace7af463409bf9fb43616672c80bd8edb37b` | Oberta, draft | Writer durable WEB.fact_rels per documents nous |
| #841 | `44a1080dcbdb0238cd1023fb88e239b68007f40c` | Oberta, draft | Consumer privat SMTP de notificacions de pagament |

Aquesta taula fixa una lectura de metadades, descripcions i propietat de fitxers; **no és una auditoria íntegra ni execució dels heads d'aquestes PR**. També s'han contrastat inventaris de #835 i #852 per evitar competir amb precisió monetària, `InvoiceService` i intents compartits. Cap d'aquests fronts revisats porta `web/inc/PackPaymentGate.php` ni el seu test fraccionat. La reconsulta final detecta també #862 (outbox GRUP); el seu inventari tampoc toca els cinc fitxers d'aquest lot.

## 2. Recorregut i punts de comprovació

| Tram | Entrada, consumidor i persistència | Comprovació d'aquest lot |
|---|---|---|
| Catàleg i formulari | `pagina_packs.php`, `pagina_pack.php`, `pagina_inscripcio_pack.php`, JS i classes de catàleg | Rutes identificades al dossier i arbre; no s'ha completat aquí la clausura de totes les dependències UI/assets ni el navegador |
| Alta | `web/ajax/enviarInscripcioPack.php` | Lectura directa 1–235: POST, origen, requestId UUIDv4, fingerprint, lock, replay coherent i errors 405/403/422/409. La inserció completa, commit i SMTP d'alta no s'han executat ni reauditat íntegrament |
| Accés al pagament | Confirmació PACK, enllaç `/pagaments/`, pàgina/AJAX de pagament agrupat i confirmació fiscal PAY | Dossier i consumidors del checkout; TTL, reemissió, cookies, CSRF i navegador real no certificats per aquest lot |
| Preparació PACK | `web/pagina_efectuar_pagament_grup_automatic.php` → `PackPaymentGate::assertCanPrepare` → `authorizeRows` | Lectura directa: tipus exclusiu P, SELECT `inscripcions`/`curs` i `info_pack`, N>=2, ordre, imports, identitat, snapshot. Guard pur executat; SELECT mysqli no executat |
| Confirmació i intent | `PackBillingConfirmation::requireConfirmed` → `SifPaymentIntentClient::create` → `RedsysPackPaymentIntentService::create` | Crides, nonce/scope i validació del contracte de resposta visibles al checkout; el servei SIF exigeix confirmació per a la ruta atòmica, allowlist d'entorn/BD i saldo WEB vs ledger bloquejat abans d'intentar crear l'ordre. Transport HMAC i persistència no executats aquí |
| Recepció i worker | API Redsys, cua, `RedsysCallbackWorker`, processador PACK | Worker llegit: recuperació/claim, comprovació `ok=true` + UUID factura/pagament abans de PROCESSED, fencing, RETRY o INCIDENT. Ingress criptogràfic i canvis de #839 no certificats per aquest lot |
| Liquidació | `RedsysPackInvoiceService` → `SharedReceiptWorkerBridge` → `InvoiceService::settleSharedConfirmedReceipt` | Crides i cos transaccional llegits: notificació/intent bloquejats, replay del CHARGE, ruta de cobertura, nova F1 si cal, assignacions, fons i callback d'outbox dins transacció. No s'ha validat empíricament atomicitat ni concurrència |
| Projecció posterior | Descriptor `shared_receipt_sync` → `RedsysLegacySyncingProcessor` → `SharedReceiptLegacyProjectionService::sync` | Consumidor real llegit; s'executa després del resultat SIF. Diferenciar aquesta projecció de saldos del writer durable de WEB.fact_rels de #838 |
| Avisos i documents | `atomicPackNotification` → `enqueueSharedReceipt`; consumer SMTP #841; dependències fiscals/PDF/QR/AEAT | Productor d'outbox i hook llegits; consumer en branca. No s'ha completat la traça productor→job→fitxer PDF/QR ni s'ha provat el lliurament o l'enviament AEAT |

La persistència visible de la liquidació inclou `commercial_operation` i línies/parts, intents/notificacions Redsys, `factura`/grafo fiscal i relacions, `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, `shared_receipt_fund_ownership` i outbox. La lectura del codi no demostra que l'esquema real tingui totes les migracions ni que els processos estiguin configurats.

### Errors i recuperació

Un snapshot incomplet, identitat o import incoherents es rebutja abans de l'intent. Sense opt-in complet, un pack ja parcialment pagat retorna `PACK_PARTIAL_REQUIRES_RECONCILIATION`; una primera fracció inferior al pendent retorna `PACK_PAYMENT_NOT_AVAILABLE`. No alterar les dades WEB per esquivar aquests guards.

SIF compara saldo projectat i cobertura bloquejada; una discrepància necessita conciliació, no una segona factura fictícia. El replay transaccional verifica el CHARGE i les atribucions originals, sense tornar a crear diners. Al worker, conflictes funcionals 409/422 o límit d'intents van a **INCIDENT**; errors transitoris poden anar a **RETRY** amb 1/5/15/60 minuts. Un claim obsolet no pot sobreescriure el del successor. Una fallada postcommit de projecció es propaga al worker; **no tota fallada provoca reintent automàtic**, i cal provar cada classe d'error amb MySQL.

No confondre retorn del navegador, correu enviat, evidència signada o existència de factura amb una conciliació bancària completa. No s'ha executat cap recuperació real sobre ordres d'alumnes.

## 3. Defecte reproduït i correcció consolidada

**UC015-ENV-01.** A main el guard WEB comprovava els tres flags, però ignorava `SIF_ENV`. El test antic passava 15 comprovacions mentre el guard acceptava el rebut parcial de 50 EUR en `production`, `preproduction`, entorn buit o desconegut, amb contracte 80 / ja pagat 20 / pendent 60. Això incompleix la restricció tècnica DEV/TEST descrita per la #840.

**Abast exacte de la prova:** acceptació de `PackPaymentGate::authorizeRows`; no s'ha demostrat creació d'intent, cobrament Redsys o evasió del guard SIF. SIF conserva controls independents d'entorn, BD i cobertura. El defecte és una frontera WEB inconsistent, no una prova de facturació indeguda en producció.

S'afegeix normalització `strtoupper(trim(SIF_ENV))` i allowlist `TEST`, `TESTING`, `DEV`, `DEVELOPMENT` **a més dels tres flags literals `1`**. No s'importen classes SIF dins WEB, no canvia la política de descomptes, la identitat ni la factura. Cobrament complet no fraccionat preservat; primera i següents fraccions DEV/TEST preservades amb opt-in complet. No s'activa cap flag al hosting.

## 4. Procedència i classificació de fitxers

Classificació física/funcional del lot, no certificat de desplegament. Els blobs són del tall main indicat.

| Fitxer | Blob d'origen | Classificació / actuació |
|---|---|---|
| `web/inc/PackPaymentGate.php` | `22abf17d149eab8152bfb67a3e8b55691ae915fd` | **Adaptat**; ja canònic. Preservades les fraccions de #840 i afegit el guard d'entorn |
| `web/tests/uc015_pack_fraction_checkout_test.php` | `7f76d5a5891c43fb136947bebac308582c3fdbeb` | **Adaptat**; 15 comprovacions anteriors conservades + 93 de regressió |
| `codi-drive/web-actual/inc/PackPaymentGate.php` | `00487684f073185c4c13136d1155c936092e7b2a` | **Substituït com a font executable** pel canònic; còpia de contrast intacta |
| `codi-drive/pay-prisma-cat-canvis-verifactu/inc/PackPaymentGate.php` | `00487684f073185c4c13136d1155c936092e7b2a` | **Substituït com a font executable**; mateix contingut històric, intacte |
| `sif/src/Service/SharedReceiptRuntimePolicy.php` | `f14127c70c4198f2c8cdb411016fcd12a72cb8ef` | **Ja consolidat**, referència de l'allowlist; sense canvi |
| `sif/src/Service/PackSharedProjectedBalanceGuard.php` | `982ffaebaf545ec13df23f7b747e3150da4e3b65` | **Ja consolidat**, consumidor SIF contrastat; sense canvi |
| `web/pagina_efectuar_pagament_grup_automatic.php` | `590950eceeb9db215d02d4109b447aa1ea8beb6d` | **Ja consolidat**; correccions compartides dependents de #839 |
| `sif/src/Service/RedsysPackPaymentIntentService.php` | `188bfcb1ee149020ea357bf22d44d1a75ca15f13` | **Ja consolidat**; deltes multireceptor reservats a #856 |
| `sif/src/Service/RedsysPackInvoiceService.php` | `4211b8e48a7d0b3d585113cfb91c520735a85f40` | **Ja consolidat**, entrada de liquidació contrastada; sense canvi |
| `sif/src/Service/SharedReceiptWorkerBridge.php` | `2d6581202830ef60042a9deab9b46256796f6463` | **Ja consolidat**, connexió real llegida; sense canvi |
| `sif/src/Service/InvoiceService.php` | `c3fa418373b14752b1ad90b1e86c2776dfcd6127` | **Ja consolidat**, mètode compartit llegit; no competir amb #852 |
| `sif/src/Service/RedsysLegacySyncingProcessor.php` | `9465957d4b90405398ce73223e9e507bd584b639` | **Ja consolidat**, consumidor de projecció llegit; sense canvi |
| `sif/src/Service/RedsysCallbackWorker.php` | `1f98f973feb9e4025bca17912829970a1106435f` | **Ja consolidat**; deltes d'evidència/revocació reservats a #839 |
| `documentacio/04-casos-us/UC-015/README.md` | `a09837633c90fef4d321ffaf93d4e59d8f7c63b5` | **Adaptat**, entrada de revalidació i històric preservat |
| Aquest dossier i JSON d'evidència | Nous | **Consolidats en aquest canvi**, no copiats d'un document històric sense revisar |

La comparació directa de les dues còpies antigues del guard demostra que prohibeixen qualsevol pack parcial i exigeixen tot el pendent. La divergència canònica és intencionada i emparada per les decisions: **no restaurar el guard antic**. No hi ha un fitxer pendent de promoció identificat dins del delta executable d'aquest lot. Això **no afirma que no en quedi cap a tota UC-015**: la clausura de formularis, assets, confirmacions, recuperació d'accés i documents queda **pendent de determinar/revalidar**, no classificada com a absent.

`original/` no s'ha modificat ni utilitzat com a donant: no era necessari per corregir una condició nova del guard canònic. No s'ha fet una comparació exhaustiva dels seus bytes amb tota la UI. No s'ha desenvolupat dins `codi-drive/`, ni recuperat secrets, escriptures fiscals legacy o vies retirades.

## 5. Proves executades i evidència

[Evidència local amb ordres, codis de sortida i hashes](evidencies/2026-10-14-pack-checkout-environment.json). PHP CLI 8.4.24; reconstrucció de dos fitxers llegits mitjançant GitHub i blobs originals verificats bit a bit, **no checkout complet**. Sense connexió a BD ni xarxa de pagaments.

| Verificació | Resultat |
|---|---|
| Test original contra guard original | **PASS**, 15 comprovacions; insuficient per detectar el defecte |
| Test ampliat contra guard original | **FAIL reproduït**, exit 255, `Expected PACK checkout rejection` |
| `php -l web/inc/PackPaymentGate.php` | **PASS** |
| `php -l web/tests/uc015_pack_fraction_checkout_test.php` | **PASS** |
| `php web/tests/uc015_pack_fraction_checkout_test.php` després del canvi | **PASS**, 108 comprovacions |
| Wrapper de restauració d'entorn | **PASS**, 4 variables restaurades, inclosa una absent abans del test |
| Suite completa `sif/tests/run-uc015-tests.php` | **NO EXECUTAT**: requereix pdo_mysql i crida `TestDatabase::fresh()`; no s'han executat migracions |
| MySQL8, dues connexions, HTTP/navegador, Redsys, SMTP, PDF/QR, AEAT, CI del head publicat | **NO EXECUTAT / NO ACREDITAT** per aquest lot |

Les 108 comprovacions cobreixen els 15 casos previs, 6 variants vàlides d'entorn, 8 variants no autoritzades/absents, les 7 combinacions incompletes dels flags, valors no literals i absència de cada flag; preserven primer rebut, rebuts posteriors i cobrament complet segons la ruta. No són 108 E2E ni 108 operacions fiscals.

Per reproduir la regressió en una còpia temporal autoritzada, combinar el test nou amb el blob original del guard `22abf17...`: ha de fallar. Amb el guard nou `8093c0723aad330b0c00027362d985823290bba2` i el test `3cb57898ae50ffbcecbb6d74d997a1cc576fca81` ha de retornar 108 PASS. No substituir fitxers del hosting per provar-ho.

## 6. Dependències i treball que no es duplica

| Defecte / límit | Fitxer i prova requerida | Propietat / estat |
|---|---|---|
| Pagador no classificable admès abans de cobrar i rebutjat després | `SharedAtomicIntentConfirmationGate` / `SharedReceiptCheckoutPayerResolver`; regressió de document ambigu abans de DS_ORDER | #861; documentat pel front, no reproduït ni reimplementat aquí |
| Receptors fiscals plurals | `PackBillingConfirmationPolicy`, `RedsysPackPaymentIntentService`, `PackMultiRecipientLockedCoverageRepository`; mapes injectats, consentiment congelat, N-F1/1 CHARGE atòmic | #856 cobreix frontera; **no aporta executor multireceptor ni productor complet del consentiment** |
| Callbacks antics, contradictoris, revocació i concorrència | Callback/worker/checkout i proves d'ingress, locks i revocació | #839; no equival a codi integrat ni prova real superada |
| Projecció durable de documents nous WEB.fact_rels | `InvoiceRepository`, writer/outbox i proves MySQL de conflicte/replay | #838; separat de la migració històrica de dades. No reobrir-la com a pendent basant-se en dumps antics |
| Lliurament i recuperació SMTP | `PrivatePaymentNotificationWorker`, transport, PDF READY i acceptació ambigua | #841; no reexecutar factura/cobrament per una fallada d'enviament |
| PDF/QR/AEAT i dependències transitives de la UI | Verificar productor, consumidor, custòdia/hash i paths efectius del paquet | **Pendent de revalidació d'aquest audit**, no afirmar absència només perquè no s'ha tancat la traça |

El multireceptor és diferent de tenir diversos cursos del mateix destinatari. UC-016a/b i el canvi posterior a pagador escola no són criteris per invalidar tota compra inicial de PACK.

## 7. Històric, configuració i criteri de lliurament

**SUPERADA PER** les decisions DEC-FRAC i DEC-INT citades i aquesta revalidació del codi, la lectura de la fitxa de 09/10 segons la qual tota compra PACK exigeix una única factura i qualsevol cobrament parcial és funcionalment inexistent. Es conserva l'històric i la política d'alta pública separada. **SUPERADA PER la fusió comprovada de #840** la seva descripció com a treball encara només en branca; la correcció del dossier 11 pertany a #861 i no es duplica aquí.

Abans de proves d'entorn autoritzades: confirmar WEB-DEV → PAY-DEV, variables privades, pdo_mysql/mysqli, BD `sif_dev`/`sif_test*` adequada, esquemes i dades reconciliats, scheduler/worker, outbox i custòdia documental. `TEST` a les proves pures no inventa un domini WEB-TEST. **Mantenir flags d'entorn OFF** fins a autorització: el test només modifica i restaura l'entorn del procés PHP local.

Escenaris posteriors: primera/segona/tercera fracció, factura prèvia completa, mixt 30+20, cèntim i descomptes, intent duplicat i concurrència real, callback tardà/revocat, crash abans/després de commit, fallada de projecció, avisos i PDF/QR/AEAT. Les verificacions ajornades d'entorn continuen ajornades; no s'han disparat per substituir-les per un PASS fictici.

**Lliurament:** canvi de codi i tests + README/dossier/evidència a la mateixa branca/commit. Revisió parcial i defecte local resolt en branca; integració a main pendent d'autorització. No hi ha GO funcional global, fiscal o operatiu. La publicació de la PR no tanca UC-015.
