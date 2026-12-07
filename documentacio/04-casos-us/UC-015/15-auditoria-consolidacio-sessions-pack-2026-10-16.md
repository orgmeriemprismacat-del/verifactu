# UC-015 — Auditoria de consolidació del consentiment PACK i de les seves dependències

**Tall:** main SHA ac7ca979e6e9019bf425f60054038c9f60a8b6d4 (16/10/2026); instruccions AGENTS.md, blob c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3. **Lot:** PR #1003 en esborrany, branca fix/uc015-pack-billing-session-isolation-20261016, sense merge ni desplegament. **UC completa: NO. PRE/PROD: NO-GO.** Cap FTP, DDL, flag, pagament bancari ni migració executats.

## Decisions vigents, sense redefinició comercial

- [DEC-FRAC-2026-10-11-01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md): un rebut real confirmat pot cobrir factura prèvia; només la part fiscal descoberta elegible dóna nova factura; fraccions i descomptes en cèntims exactes, fons i receptors traçats.
- [DEC-INT-PACK-GRUP-2026-10-12-01](../../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md): factura comuna només amb receptor real únic; el model de factura única general de #240 queda **SUPERADA PER DEC-INT-PACK-GRUP-2026-10-12-01**. No restaurar-lo.
- [DEC-PAY-BILLING-CONFIRM-2026-10-12-01](../../../00-control/01-governanca/PROCEDIMENT-PACK-GRUP-TITULARITAT-FONS-2026-10-12.md): confirmar i poder rectificar dades fiscals abans de Redsys. Pagador declarat del rebut, receptor de factura i titular dels fons acreditat no són necessàriament la mateixa entitat.
- Aquesta intervenció **només** aïlla consentiments transitoris PAY per IDPAG; no canvia imports, factures, destinatari, evidència bancària ni ordre de cobrament.

## Recorregut real revisat al SHA fixat

1. **Alta WEB i accés:** web/ajax/enviarInscripcioPack.php, web/DescompteGrup.php, web/PagamentGrupAutomatic.php i web/ajax/mostrar_pagina_pagament_grup_automatic.php. Generen o consumeixen dades d'inscripció, descomptes i enllaç de pagament. Les noves proteccions gp2/handoff i IDPAG persistent són en PR #954 i #886, no declarades integrades. Hi ha helpers GroupedPaymentAccessToken i GroupedPaymentTokenPolicy a main, cosa que NO demostra navegació completa.
2. **Confirmació PAY:** /confirmarFacturacioPack/ executa web/pagina_confirmar_facturacio_pack.php; PackPaymentGate::assertCanPrepare rellegeix files WEB; PackBillingScope::fromApproved fixa IDPAG, pack, inscripcions, import i hash SHA-256 de snapshot; PackCheckoutToken verifica signatura HMAC i TTL; PackBillingConfirmation valida sessió PRISMA_BILLING, CSRF, correcció fiscal, pagador declarat separat i nonce.
3. **Intenció:** /efectPagGrupsAuto/ exigeix PackBillingConfirmation::requireConfirmed abans de SifPaymentIntentClient::create quan SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED=1. El servidor contrasta uuid_intent, DS_ORDER, IDPAG, PACK, source_id, cèntims, EUR, terminal i PENDING. Un POST directe sense consentiment falla tancat. Els flags de fraccions i liquidació atòmica continuen OFF sense autorització.
4. **SIF i persistència:** callback Redsys signat → cua redsys_callback_queue / worker → RedsysPackInvoiceService → SharedReceiptWorkerBridge → InvoiceService::settleSharedConfirmedReceipt, sota validació de snapshot/locks. La cobertura real exigeix tractar factura prèvia abans de nova emissió, un sol CHARGE confirmat per rebut real, payment_allocation N, enrollment_fund_movement, factures, fact_rels i outbox segons el cas. Postcommit: RedsysLegacySyncingProcessor/projecció WEB, PackPaymentNotificationService i notification_outbox. No s'ha verificat MySQL8 ni el flux complet; el nom de classe no demostra emissió correcta.
5. **Error i recuperació:** invalidació per HMAC/CSRF/nonce/scope/caducitat, incoherència de receptor/saldo o intent conflictiu → denegació sense obrir Redsys; callback duplicat o tardà, fallada de projecció/outbox o revisió de fons → conciliació i reintents idempotents SIF. Les pàgines respostaOkPagamentAutomatic.php i respostaKoPagamentAutomatic.php NO són prova de cobrament; només mostren retorn prudent. El lector pay-course-return.js i consultar_estat_pagament_curs.php és per CURS; el retorn terminal navegable PACK/GRUP continua **pendent #971**.
6. **Receptors fiscals diferents:** PackMultiRecipientReceiptPartitionPlanner, PackMultiRecipientLockedPreflightService i guards són planificació/preflight; l'emissor N factures per diferents receptors en un CHARGE no queda acreditat. **Pendent #778 / #856 / #679**; NO-GO fins a completar regla fiscal i executor, mai substituir per receptor fictici.

## Defecte reproduït i adaptació concreta

**main:** web/inc/PackBillingConfirmation.php blob ef5c78eff7da1be465b5b87719a96388425f905a escrivia un únic valor a la sessió. Obrir la confirmació PACK B invalidava la del PACK A de la mateixa sessió de navegador, fins i tot si tenien IDPAG diferents. **FAIL inicial reproduït:** test nou sobre el blob original PHP8.4, PACK_BILLING_CONFIRMATION_STALE en confirmar A després de començar B.

**Canvi de branca:** web/inc/PackBillingConfirmation.php blob 7f79058c7e54f57be73d541fd76dacb661fffc04 manté un màxim de vuit confirmacions temporals per sessió, indexades per IDPAG. Obrir de nou el mateix IDPAG invalida el seu nonce anterior; obrir un altre IDPAG no revoca el primer. Manté la verificació de HMAC, CSRF, immutable scope, expiració, nonce SHA-256 i pagador declarat diferenciat. Si el token de sessió venç entre validar el CSRF i guardar el nonce, rebutja igualment l'operació sense desar cap consentiment incomplet. Descarta entrades vençudes i expulsa les antigues sota límit; cal confirmar de nou si s'han expulsat. Llegeix la sessió v1 preexistent fins a caducar; iniciar una nova confirmació pot exigir reconfirmar la v1, en lloc d'una acceptació insegura. No altera el SIF ni escriu cap dada fiscal nova.

**Fitxers del lot:** web/inc/PackBillingConfirmation.php (**ADAPTAT**); web/tests/uc015_pack_parallel_checkouts_test.php (**NOU**); .github/workflows/uc015-pack-billing-session-isolation.yml (**NOU**, runner en PR, resultat remot pendent); aquesta fitxa (**NOVA**). No s'edita documentacio/04-casos-us/UC-015/README.md, propietat de #868, ni el document històric v1.18. No s'han copiat fonts senceres de codi-drive ni original.

## Contrast selectiu de fonts (blob SHA, només fitxers rellevants)

| Fitxer canònic | Contrast main / codi-drive / original | Classificació |
| --- | --- | --- |
| web/FiltresPacks.php | Mateix blob 00b22f46fa28b153a44ee01e955531b09adf1d3 a les tres fonts | **Ja consolidat** |
| web/InscripcioPack.php | main i drive b9d0109c7c5c33aabe83dedcaa5eb984253bd9bc; original 57089a8f5691e0bfda19f39b210418f98fa55bb6 | **Ja consolidat/adaptat** |
| web/PagamentGrupAutomatic.php | main b872b28974cddc3c6609f8f414ebb28f756a04b1; drive 36f0ad92ccf587dec0a110ab2d97939cc81dc803; original 172d1d17260c03b54bf2672a00388373ad4d46d0 | **Adaptat**; no restaurar handoff antic |
| web/ajax/enviarInscripcioPack.php | main c01bf78c3c6fbf4e6fe3609220ab888b60bce050; drive 2984d114e02b2686e1756856a281706117e364d8; original 817cf52d1cbc6bd6f85bf95ad1e9bbc551bb0ec1 | **Pendent promoció selectiva** de #954/#886 |
| web/DescompteGrup.php | main bef6e2b9686cc988bfce4feaeaa6b54ab8e60a6c; codi-drive/web-actual 75967f7ee77ad68654619cc74071dfa7bb2a4d8b | **Adaptat**, altre front #954/#886 |
| web/inc/PackPaymentGate.php | main 22abf17d149eab8152bfb67a3e8b55691ae915fd; drive 00487684f073185c4c13136d1155c936092e7b2a | **Adaptat**, defecte de gate d'entorn propietat #868 |
| web/inc/SifPaymentIntentClient.php | main/drive mateix blob 92cfc8cf05d3e21fcef95b82ee4905db71938b2b | **Ja consolidat** |
| web/inc/GroupedPaymentLegacyCompatibility.php, GroupedPaymentTokenPolicy.php | Mateixos blobs de main i drive: 347a0ab408c93f3caf8a82763f65b389e38e564f, a3a562a84cd43968bea8572a6a324c7396779d13 | **Ja consolidats com helpers**, consumidors gp2 en #954 |
| web/PackCheckoutToken.php, web/inc/PackBillingScope.php | Peces canòniques del nou PAY, sense equivalent fiscal segur original | **Ja consolidades**, no copiar legacy |
| web/inc/PackBillingConfirmation.php | Font canònica sense equivalent original; nova revisió de la sessió | **Adaptat en aquesta branca** |
| web/pagina_efectuar_pagament_grup_automatic.php | main 36b1a3de85a2261ed73fae40927c326da1cd447f; PAY-drive 4cdc1443a2dfef4e2b37989cde773ffad5f27561 | **Adaptat/substitut** de la via de pagament antiga |
| SIF multirecipient i resposta de navegador PACK | Preflight existent; emissor i lector terminal no acreditats | **Pendent de completar** #778 i #971 |

**Diferent de l'origen no vol dir incorrecte.** Les fonts originals són història; no es restaura cap escriptura fiscal legacy, callback no signat ni secret.

## Proves executades i pendents

Les proves natives s'han executat en una còpia **aïllada** dels fitxers PHP implicats (PHP CLI 8.4); els blobs dels fitxers base i de l'adaptació s'han contrastat amb Git hash-object. Secret i inscripcions sintètics. **No és un checkout complet del repositori ni un host DEV.**

| Comprovació | Resultat |
| --- | --- |
| Baseline de la regressió A/B sobre blob original main | **FAIL reproduït i corregit**, com s'explica més amunt |
| PHP -l classe adaptada i test nou; dependències natives reconstruïdes amb blobs exactes | **PASS** |
| php web/tests/uc015_pack_billing_confirmation_test.php (test base existent) | **PASS 10/10** |
| php web/tests/uc015_pack_parallel_checkouts_test.php (test nou) | **PASS 19/19** (CSRF, nonce i tabs creuades, mateixa operació, v1, limitació, caducitat) |
| GitHub Actions del PR #1003: **FAIL de job amb steps=[]** (workflow UC-015 PACK billing session isolation, run 38896127331, job 116956907611); igual al runner UC-015 SIF pack checks (run 38896127325, job 116956907456). **PHP en CI NO EXECUTAT**: ni checkout ni test arriben a començar. Els runners Node/globals tampoc no s'han executat localment | **FAIL d'infraestructura / proves NO EXECUTADES**, no és un FAIL de codi PHP demostrat |
| MySQL 8, dues connexions, callbacks, concurrència, SMTP/outbox, WEB–PAY–SIF, Redsys sandbox, AEAT/PDF/QR, PRE/PROD | **NO EXECUTAT**, proves d'entorn posteriors; cap GO |

La prova de sessió no valida emissió fiscal, idempotència de CHARGE, reassignació de fraccions, integritat de fact_rels ni correu. Respectar els ajornaments explícits de proves fins al final del desenvolupament.

## Responsabilitats i següents verificacions, sense duplicació

- #868: SIF_ENV fail-closed del fraccionament a PackPaymentGate.php; README i test d'aquell front. **No tocat**.
- #954 / #886: gp2 i email/handoff, alta WEB i IDPAG persistent. **No tocat**.
- #856 / #778 / #679: consentiment i emissió de factures per diversos receptors; decisions fiscals. **NO-GO**.
- #899 / #976: pagador declarat i certificació de titularitat, workers comuns. **No tocat**.
- #962: classificació fiscal fail-closed compartida amb UC-088. **No tocat**.
- #971: consulta terminal read-only PACK/GRUP amb token opac de retorn, 2 pestanyes, bfcache i errors; no copiar silenciosament l'API de CURS.
- Verificar dades reals només sota autorització: saldo i cobrament WEB/SIF, fact_rels de múltiples factures, cues, outbox, replays, devolucions/rectificatives, configuració per entorn i evidència fiscal. Després de qualsevol merge d'un altre front, **tornar a fixar SHA i revalidar** els documents que encara diuen «només branca»; no promocionar automàticament el dossier històric.

**Resultat:** implementació i prova local del fix de sessió en branca; no implica integració a main, activació ni finalització de la UC-015.

## Actualització 17/10/2026 — SUPERADA PER consolidació selectiva #1006

La fotografia inicial d'aquest dossier documentava #1003 separada i no integrada; això continua sent històric vàlid per al 16/10. Ara els **quatre fitxers de #1003** (`web/inc/PackBillingConfirmation.php`, test `uc015_pack_parallel_checkouts_test.php`, workflow de sessions i aquest dossier) es troben **byte-idèntics** a la PR [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006), amb parent recent de main `89859625f94629c56d83649cf7c62358a962f22d`. **SUPERADA PER #1006** la lectura «únicament en #1003». El codi continua EN BRANCA (no en main), les proves antigues 10/10 i 19/19 no són acreditació de CI/entorn, i UC-015 global continua NO-GO. No s'ha executat cap merge, DDL, FTP ni flags.
