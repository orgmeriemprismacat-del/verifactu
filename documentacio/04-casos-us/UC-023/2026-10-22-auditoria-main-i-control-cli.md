# UC-023 — auditoria i consolidació selectiva (22/10/2026)

**Main revisat:** 38b9f05253c668960c848f3a91224ff63683ff0a.
**Abast independent:** correcció de la interpretació d'arguments de la CLI privada d'una fracció sobre F1 existent. **UC global PARCIAL / NO-GO.** Sense merge, DDL, FTP, flags, dades reals o desplegament.

## Regla canònica i procedència

Consultats AGENTS.md (Git blob 8ece6077a291e927a528219a3fc70a4564fadaef), 00-control/01-governanca/registre-decisions.md (334080c60b6196afdd782317c412134e278f18b3), protocol DEC-GOV-2026-10-11-01, DECISIONS-FRACCIONAMENT-2026-10-11.md, dossier UC-023 i PR propietàries.

DEC-FRAC-2026-10-11-01..06: cada cobrament real confirmat només pot generar una F1 nova per la porció sense cobertura fiscal vàlida, quan legalment correspon. Amb F1 prèvia s'imputa sense duplicar-la; l'inici acadèmic no crea diners. El pagador, el receptor fiscal i el titular real del compte no es dedueixen del navegador ni de l'actor. Devolució econòmica i rectificativa fiscal són independents. **PENDENT VALIDACIÓ FISCAL** la qualificació de variants particulars.

La fitxa documentacio-pendent-validacio/06-fitxes-funcionals/uc-023.md i els UML antics conserven valor històric, no són codi integrat ni es promocionen sense revalidació. Les PR històriques #622/#631 són **SUPERADES PER #655** pel contracte de rebuts mixtos.

## Matriu de consolidació i estat real

| Ruta / component | Classificació | Evidència / acció |
| --- | --- | --- |
| SIF facturació fraccionada i rebuts mixtos | JA CONSOLIDAT A MAIN | #655, #664, #665, #670, #675, #695 integrades; E2E pendent |
| sif/public/api/payments/installment.php | MAIN + adaptació pendent #929 | Main blob a9b3dbe551139fe7ca6d7e0d3309c3a4f00e5ef8 |
| sif/src/Service/InternalInstallmentPaymentGateway.php | MAIN + adaptació pendent #929 | Blob 1e641253b188505f7fd0b0a62cf303b122a5232f |
| sif/src/Service/ManualInstallmentPaymentService.php | MAIN + delta en branca #929 | Blob 64edd6ac5adb4739ea95ef66d70370147f694351, factura existent |
| sif/src/Service/ManualInstallmentPaymentPayloadBuilder.php | MAIN + delta en branca #929 | Blob 450bda0c309f06539ea61ea8d6ef951c5353a0f4, replay antic preservat |
| codi-drive/intranet-actual/SifInternalInstallmentClient.php | ADAPTAT EN BRANCA #929 / PENDENT PROMOCIÓ | Font 2becdf0c77a95c0cdaba74c6b66d182398de8bdc; destí intranet/SifInternalInstallmentClient.php blob fd449ad70ba616c81100fa74bdf7092cf7d3218e reutilitza signatura i transport canònics |
| original/web i codi-drive/web-actual inputFraccionat.php | HISTÒRIC / SUBSTITUÏT | Fragment HTML que no constitueix una autorització a reobrir el writer fiscal llegat |
| Primera F1 MANUAL sense cobertura, amb font bancària atestada i emissor atòmic real | ABSENT de main / #929 incompleta | #929 aporta guards/handoff, però no proveeix la font externa independent ni l'emissor MANUAL canònic |
| Consumidor, comunicació tipificada i projecció WEB | PENDENT PROMOCIÓ #903 | Sense afirmar notificació efectiva, postcommit ni integració |
| Diagnòstics de workspace de només lectura | PENDENT PROMOCIÓ #1022 | Es requereix DDL de claims i MySQL real |
| Inspector d'evidència i auditoria read-only | PENDENT PROMOCIÓ #1145 | No registra diners ni repara històrics |
| sif/scripts/process-manual-installment.php | ADAPTAT EN AQUESTA PR | Main blob 8bddf86ca1c40ed31b9d8b84291feaf29d625621; nou blob c0a155a12d688738e7883270228485a4bc4a8788 |

**Fronteres a 22/10:** #929 HEAD 0a0751fe1a68fd19e22f0f60b9903735510fc0ed (126 ahead/226 behind main); #903 c88afcfd20e218b9250c0d88f2f4c614721a8ae0 (156 ahead/20 behind); #1022 6d488169cacc79b1a608e921af099408180db7a3 (8 ahead/0 behind); #1145 c96fb425c4b2dc3a24ef9ef6879acea703c740b0 (1 ahead/0 behind). Totes OPEN/DRAFT, no fusionades. No traslladar fitxers d'altres fronts en aquesta PR.

## Recorregut, errors i recuperació

1. Entrades: UI intranet autoritzada (CSRF i rol), HMAC a PAY via POST /api/payments/installment.php, CLI privada (només no-producció) i ruta Redsys amb signatura validada. La pantalla no és prova de cobrament bancari.
2. Amb F1 existent: resoldre UUID o número, comprovar factura/fact_rels/inscripció/saldo amb les garanties transaccionals; PaymentService registra CHARGE i payment_allocation amb INSTALLMENT_PAYMENT, amb audit events SIF/operacionals/acció i identitat immutable del rebut.
3. En rebuts compartits: conservar un únic pagament real i N assignacions/lots EXTERNAL_ALLOCATION per matrícula i propietari, sense imputació duplicada. Baixa, canvi, compensació i devolució conserven traça original.
4. Sense F1: no inventar referència bancària ni DS_ORDER. L'emissió F1+ALTA i l'assignació atòmica necessiten font verificada i integració fiscal real (#929/fronts fiscals), pendent.
5. Reintents idempotents recuperen resultats equivalents; import o receptor contradictori, saldo il·lícit, manca de prova o error de lock: fallada tancada. Si podria haver existit COMMIT, resposta 503/RECONCILE o REVIEW_REQUIRED segons el cas, mai un nou CHARGE cec. Diagnòstic read-only amb REQUEST_ID, CORRELATION_ID i UUID_PAYMENT.
6. Després de COMMIT, projecció WEB i notificacions/outbox sota #903; no atribuir correu, PDF/QR, AEAT o projecció efectiva sense prova.

## Correcció segura implementada aquí

El CLI anterior substituïa silenciosament el selector de factura amb l'últim --uuid/--num-visible, ignorava opcions desconegudes i permetia duplicar identitat d'operació. Una invocació amb ambigüitat de destí podia dirigir el cobrament a una factura no prevista.

Nou servei pur sif/src/Service/ManualInstallmentCliArguments.php: exigeix un únic selector (comptant àlies), un import, una data, actor i matrícula; denega opcions desconegudes, buides, repetides i posicions sobrants. Conserva les àlies documentades i delega els cèntims exactes a ManualCliMoneyAmount. El script mutador ara l'invoca dins el try, **abans de ConnectionFactory::make**, mantenint la ruta del gateway, l'auditoria i la prohibició de producció. No genera cap F1, no toca registres ni introdueix writer nou. Test pur sif/tests/run-uc023-cli-args-pure.php.

No es modifiquen original/, codi-drive/, documents històrics, ni sif/scripts/README.md (modificat en la PR #903). No s'ha creat cap decisió nova de negoci.

## Proves i gates posteriors

Evidència exacta: documentacio/05-proves-i-evidencies/UC-023/2026-10-22-cli-args-php84.md.

**Desenvolupament del lot CLI:** implementat en aquesta branca; proves pures aïllades PASS. **UC-023 global:** PARCIAL / NO-GO. Pendent: emissor fiscal MANUAL i origen atestat (decisió/autorització, secret i rotació), integració controlada amb #929/#903/#1022/#1145, conciliació amb #702, MySQL 8/dues sessions, HMAC/HTTP, migració de claims només quan s'autoritzi, dades sintètiques, rollback/replay/locks, SMTP/PDF/QR/AEAT i validacions DEV/PRE. Cap merge o deploy implícit.


## Addenda final del lot propi — 22/10/2026

Dos errors addicionals reproduïts al parser **de la mateixa PR**: (1) ID_INSC de decimal molt gran causava saturació en `(int)`, amb risc d'atribució a un identificador no sol·licitat; (2) l'opció `--allocation-type` podia forçar un valor diferent d'`INSTALLMENT_PAYMENT` tot i ser una ruta específica de fraccions. El guard nou bloqueja ambdós, abans de qualsevol `ConnectionFactory::make`, preservant `--id-insc=00012` i l'opció explícita `--allocation-type=INSTALLMENT_PAYMENT`. **No** canvia el servei de pagaments, la via d'emissió ni els workers.

Proves de regressió pures i de CLI sintètica versionades amb el canvi: **26/26 PASS** i **9/9 PASS**, més 4 `php -l` PASS en PHP 8.4.24, sobre blobs idèntics al GitHub. Els **19 PASS** de l'evidència original estan **SUPERATS PER** els 26 del runner actual. Evidència i SHA complets al dossier d'evidències del 22/10.

**Conclusió d'aquest perímetre:** implementació de la CLI segura **ACABADA EN BRANCA**, subjecta a integració/regressió global i futures autoritzacions. **UC-023 global:** PARCIAL/NO-GO; #929, #903, #1022, #1145 i #702 continuen com a fronts separats. No fer merge/desplegament sense autorització.
