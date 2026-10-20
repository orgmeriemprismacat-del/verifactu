# UC-016 · Reconciliació additiva del manifest PAY amb main · 18/10/2026

> **Actualització del dossier 24:** el defecte de set dependències SIF absents a #1099 queda **SUPERAT PER aquesta correcció EN BRANCA**, no a main. Els límits de codi/decisió/proves del dossier anterior continuen vigents. **PR DRAFT · NO MERGED · NO DESPLEGAT · NO-GO d'activació**.

## SHA i abast comprovats

- `main@69f3696fcd0de263e0c15e0880e0a80e51eb2ca5`; manifest original de main blob `2baaa37e0c4ff285035df63fb8f01d74091ce966`.
- PR [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099), HEAD anterior `03cc8fd7257666027b12d172a032913e94e01cc8`; manifest anterior blob `7d11e0bcc3fd004e3fe70ccf84e201dc295a975b`.
- Perímetre: UC-016 (GRUP ordinari) i només les dependències PAY de UC-051/UC-069/UC-004 necessàries perquè el manifest conjunt no perdi codi ja integrat. No es desenvolupen funcionalitats noves dels seus altres fronts.
- Instruccions i decisions vigents: [AGENTS.md](../../../AGENTS.md), [registre](../../../00-control/01-governanca/registre-decisions.md), [protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [DEC-FRAC-2026-10-11-01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md), [DEC-INT-PACK-GRUP-2026-10-12-01](../../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md), [DEC-FUNDS-OWNER](../../../00-control/01-governanca/PROCEDIMENT-PACK-GRUP-TITULARITAT-FONS-2026-10-12.md), [DEC-UC088-MULTIRECEPTOR](../../../00-control/01-governanca/DECISIONS-UC088-PERIMETRE-MULTIRECEPTOR-2026-10-16.md).
- No s'introdueix cap decisió fiscal nova. **SUPERADA PER DEC-INT-PACK-GRUP-2026-10-12-01** la regla històrica de #240 («una única factura obligatòria per IDPAG»). El rebut real té un únic CHARGE; cobertura fiscal anterior o descoberta determina les factures legítimes. **PENDENT VALIDACIÓ FISCAL** dels casos excepcionals.

## Defecte reproduït i promoció selectiva

La branca #1099 declarava **961 SIF / 124 WEB / 674 WEB-runtime** i el manifest main en declarava **963 SIF / 124 WEB / 673 WEB-runtime**. La candidata perdia set rutes SIF i també en mancaven els set fitxers físics; reemplaçar el manifest de main podria ometre dependències UC-051/069 i fallar a `--require-complete`.

S'ha fet **unió additiva** dels dos manifests conservant totes les entrades originals: **968 SIF / 124 WEB / 674 WEB-runtime**, cap duplicat, metadades i ordre del candidat preservats, amb els cinc SIF i un WEB-runtime nous de #1099. Aquests són els únics PHP promocionats: blobs idèntics als fitxers existents de main, mai reimplementacions competidores:

| Fitxer | SHA del blob de main | Classificació |
| --- | --- | --- |
| `sif/src/Service/RedsysSignedCallbackReviewService.php` | `14e98d9f262d1111ee537e4f27583c0ee9e58078` | Promogut byte-idèntic de main (absent a #1099 previ) |
| `sif/src/Repository/InvoiceBeforePaymentFiscalConfirmationRepository.php` | `a9ec5a15c73132ce6278ec5548192f48fee67658` | Promogut byte-idèntic de main (absent a #1099 previ) |
| `sif/src/Service/InvoiceBeforePaymentEvidenceSchemaPreflight.php` | `26c051dc0e8676f304b2729f819cbe3313489050` | Promogut byte-idèntic de main (absent a #1099 previ) |
| `sif/src/Service/InvoiceBeforePaymentFiscalConfirmation.php` | `fccfa294df1a73667da7873f5b6bebe1958afe4a` | Promogut byte-idèntic de main (absent a #1099 previ) |
| `sif/src/Service/InvoiceBeforePaymentFiscalConsentGate.php` | `34931684362d06c39f271065af90eb626f49f66d` | Promogut byte-idèntic de main (absent a #1099 previ) |
| `sif/src/Service/InvoiceBeforePaymentProvinceInput.php` | `9980a7dd7e15931ae999e6cad2f5d572d5611483` | Promogut byte-idèntic de main (absent a #1099 previ) |
| `sif/src/Service/InvoiceBeforePaymentRecipientInput.php` | `e0b099062de927610ecf9712731f6d4d2661aa0c` | Promogut byte-idèntic de main (absent a #1099 previ) |

La incorporació no comporta DDL, escriptura fiscal nova, secrets, flags, rebase general, FTP o desplegament. `original/` i `codi-drive/` no s'han editat. No s'ha modificat el codi de UC-051/069; s'ha portat la seva mateixa implementació canònica a la candidata integradora.

## Recorregut GRUP i límits observats

1. **WEB/entrada:** `web/PagamentGrupAutomatic.php` mostra participants i pagat/pendent de les matrícules. `web/pagina_efectuar_pagament_grup_automatic.php` rep POST, verifica origen/configuració i, mitjançant `GroupBillingScopeReader`, confirma abast i saldo abans de l'intent. DNI, imports i camps ocults no són autoritat fiscal.
2. **Confirmació i intenció PAY/SIF:** `GroupBillingConfirmation` preserva nonce/snapshot; `SifRedsysGroupIntentClient` signa consulta a `sif/public/api/redsys/group-intent.php`; `RedsysGroupPaymentIntentService` crea/reutilitza només ordres bancàries compatibles amb estat PENDING, `DS_ORDER`, `SOURCE_ID`, import exacte i evidència bancària. Errors o revisions bloquegen nous intents; no crear ordre nova per un retorn ambigu.
3. **Banc/callback:** Redsys comunica al callback signat `sif/public/api/redsys/callback.php`. El worker/cua SIF discrimina notificacions validades i conserva journal, claims i replays; **retorn OK/KO del navegador no és un CHARGE confirmat**. La ruta antiga `web/realitzaPagamentGrupAutomatic.php` només custodia V1 signada per REVIEW.
4. **Commit SIF:** `RedsysGroupInvoiceService`, `SharedReceiptWorkerBridge`, repositoris i guard de cobertura registren comercial, factura/línies i relacions segons regla vigent, un `payment_transaction` CHARGE real, `payment_allocation` i moviment de fons en operació coherent. Outbox `GROUP_RECEIPT_CONFIRMED` dins transacció; projecció WEB postcommit. Error postcommit: recuperar/proyectar des del SIF, **no** repetir factura/CHARGE.
5. **Consulta i notificació:** `PayGroupReturnContext` genera `groupview` opac en sessió PAY, `PayGroupStatusClient` consulta `group-status.php` read-only. `NotificationMailComposer` i `GroupReceiptMailPolicy` del lot candidat exigeixen coherència del ledger i responsable, rebut sense PDF ni informació fiscal d'altres alumnes. Fallada de correspondència -> REVIEW, no SMTP alternatiu.

**Procedència històrica comparada:** `codi-drive/web-actual/PagamentGrupAutomatic.php@36f0ad92`, `original/web/PagamentGrupAutomatic.php@172d1d17` vs main `web/PagamentGrupAutomatic.php@b872b289` i candidata `@62805015`: vista adaptada, no restaurar l'origen. El checkout històric `codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php@dc9f6b99` i `original/web/@340b05b7` és **substituït** pel checkout signat. La ruta `realitzaPagamentGrupAutomatic.php` de `codi-drive@1bf57764` i `original@4e78c6f7` contenia escriptures fiscals antigues, substituïdes per `web/realitzaPagamentGrupAutomatic.php@240bb671` de REVIEW. Diferència històrica ≠ defecte.

## Verificacions i propietaris

- **PASS estàtic real d'aquest canvi:** 16/16 asserts de cobertura dels dos manifests Git exactes, ordres, unicitat, recomptes i metadades; promoció de set blobs de main per SHA. És anàlisi estructural, no PHP/Node executat.
- **FAIL de contracte abans del canvi:** set fonts requerides perdudes. **Superat a la candidata**, pendent comprovar builder complet i futures actualitzacions de main.
- **NO EXECUTAT:** tests PHP/Node CLI de la candidata, suite completa, CI amb passos, `node sif/scripts/build-pay-dev-overlay.cjs <destí> --require-complete`, MySQL 8 (dues sessions/locks), HTTP/navegador, Redsys TEST/callback, SMTP sink, custòdia PDF/QR, AEAT, E2E DEV/PRE/PROD. Jobs amb `steps=[]` no proven PASS ni FAIL del codi.
- **Front propietari #1078:** defectes de lectures a `web/PagamentGrupAutomatic.php` (`__getPriceOriginal`, `__searchNameCourse`, `mostrar`) davant `execute/fetch` fallits, preus/edicions/cursos absents; cal test mysqli fals amb no-render. **No duplicar implementació** fora #1078.
- **Altres fronts:** #1051 checkout/origen, #1006 retorn PACK compartit, #1017 consumidor correu, #976 legacy GRUP/UC-112, #856 F-01; #858 fitxa històrica SUPERADA PER, #714 deltes #147/#210/#240. No donar aquestes branques per integrades.
- **Absent/pendent de producte i fiscalitat:** executor multireceptor de N F1 amb un CHARGE, consentiment per inscripció i titularitat; selector comercial de fraccions GRUP; UC-016A/B fora del lot. Guard denegatori no equival a executor.
- **Entorns i dades posteriors:** coherència de WEB/PAY/SIF per entorn, API HMAC i host, callback exacte, grants i esquemes, reconciliació de saldo/històric, flags de diners/SMTP OFF. Sense merge, FTP, migració, flags ni pagament real.

**ESTAT DEL LOT:** defecte de manifest i fonts corregit EN BRANCA, desenvolupament global UC-016 NO ACABAT i NO-GO operatiu.

## Continuació — proteccions escolars GRUP preservades de main

**Tall revalidat:** `main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919` i candidata anterior `8ccad9019d7a6bd737805b1266612963522b6e87`. Després del primer commit del manifest, es comprova que dos serveis GRUP de la branca retenien un blob antic anterior a la protecció escolar integrada a main. **No es recupera una política antiga:** es promocionen exactament els fitxers ja integrats a main, sense crear una implementació alternativa del front UC-006.

| Fitxer | SHA candidat antic | SHA main incorporat | Delta |
| --- | --- | --- | --- |
| `sif/src/Service/RedsysGroupInvoiceService.php` | `fd2223195e262d8f11fa9898c3cd211775a0a0df` | `e5c82e953be81f22c0935b49037e2d7d4bf6e5e7` | 4 línies inserides, cap línia eliminada |
| `sif/src/Service/RedsysGroupPaymentIntentService.php` | `74e7e2d9709b99be9e47fca4be9a15d8fdc29de1` | `b763365cd0ca8178dc6988b0a43c029d7bc9c5c7` | 4 línies inserides, cap línia eliminada |

- `RedsysGroupPaymentIntentService::create()` comprova `GroupSchoolPayerTakeoverGuard::assertOriginalGroupCheckoutAllowed()` abans d'oferir nou checkout d'un GRUP original amb deute assumit per l'escola.
- `RedsysGroupInvoiceService` afegeix `GroupSchoolPayerTakeoverGuard::assertOriginalGroupReceiptReplayOnly()` sobre el camí de cobrament posterior, perquè el retorn tardà no reobri un cobrament de l'origen equivocat.
- `GroupSchoolPayerTakeoverGuard.php@c31c034ccd613cfd240a8b05cdd900306689e3a0` és ja **byte-idèntic a main i a la candidata**, està declarat al manifest PAY i no requereix una classe duplicada. Cap canvi de DDL ni de flags en aquest lot.
- **PASS estructural executat:** 8/8 verificacions sobre blocs exactes de GitHub. **NO EXECUTAT:** PHP CLI, migració en BD, checkout després d'assumpció escolar, callback tardà/replay i concurrència MySQL. Si el ledger de takeover no existeix o les dades són incoherents, cal demostrar el resultat real en l'entorn de prova abans de cap GO.

**SUPERADA EN BRANCA** la divergència d'aquests dos serveis respecte del tall de main fixat. Altres fronts segueixen propietaris dels seus fitxers i de les proves. No es fa merge, desplegament, FTP, activació, ni migració.
