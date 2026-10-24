# UC-016 · Reauditoria independent de procedència, codi i fronteres (24/10/2026)

**Abast:** GRUP ordinari WEB → PAY → SIF → Redsys → worker → rebut, projecció i consulta d'estat. No es pressuposa l'auditoria anterior, ni es declara acabat el cobrament. **Main fixat:** `62755589d449ea8ba2ce49a43f37bf2987e4bd74` (arbre `afe6797798249234698bcf44f61077af77222dbc`); `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`. Les PR poden avançar: recalcular el delta abans de promoure.

## Governança i contracte vigent

Revisats `registre-decisions.md@b32c36bf4fa5aa77fd99dc1319b7717d26b953a3`, `PROTOCOL-DECISIONS-2026-10-11.md@cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`, `DECISIONS-FRACCIONAMENT-2026-10-11.md@1138901b8c50c0509c0cb8d7f348af2787dd7a06`, `DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md@fa144e984a33cd97891aab008c14c14bb55c5bb7`, `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md@3c8cfc3012c36cb4bcd09118344cbd49e578e870`, README general/WEB/SIF/documentació, dossier UC-016 i PR propietàries.

- DEC-FRAC-2026-10-11-01..06 + DEC-INT-PACK-GRUP-2026-10-12-01: **un CHARGE real per rebut**, N assignacions a cobertura legítima, F1 només pel descobert quan legalment correspon; poden coexistir múltiples pagaments i factures al mateix IDPAG. La regla general «factura única per grup» de #240 és **SUPERADA PER** aquestes decisions; preservar antecedent.
- DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01: **un únic receptor fiscal per pagament confirmat**, i receptors diferents dins el mateix IDPAG impliquen pagaments/DS_ORDER/UUID_PAYMENT separats. **SUPERADA PARCIALMENT** la lectura anterior 1 CHARGE/N receptors. Aquesta decisió està a main, però el wire-up encara requereix integració i proves. Casos fiscals especials **PENDENT VALIDACIÓ FISCAL**.
- La fitxa històrica `UC-016/01-fitxa-tracabilitat-2026-10-09.md` a main encara diu «una factura per obligació». Cal llegir-la com a precedent superat; els canvis sobre aquesta mateixa fitxa ja els porta #858/#1099, sense nova implementació competidora.

## Traça executable contrastada per lectura de blobs (no E2E)

1. **WEB/PAY:** `web/PagamentGrupAutomatic.php` presenta, sense fer fiscalitat; `web/pagina_efectuar_pagament_grup_automatic.php` comprova tipus G, cèntims, `GroupBillingScopeReader`, `GroupBillingConfirmation` i client HMAC `SifRedsysGroupIntentClient`. No confiar en import o receptor del navegador després de la confirmació. Owners: #1078 (HTML), #1163 (JS pagador), #1051/#1006 (checkout) i #1099 (composició).
2. **Intenció SIF:** `sif/public/api/redsys/group-intent.php` requereix rol `PAYMENT_CHANNEL` i flag explícit. `RedsysGroupPaymentIntentService` rellegeix el snapshot de participants, congela identitat, saldo i `SOURCE_ID=IDPAG:n|PAID_BEFORE:cèntims`, genera/reusa `DS_ORDER` segons idempotència i estat. Les comprovacions de ledger i banc han de persistir fins al worker.
3. **Callback:** `sif/public/api/redsys/callback.php` i `RedsysCallbackWorker` exigeixen evidència signada i cua; `web/realitzaPagamentGrupAutomatic.php` és el **substitut** del V1: signatura i custòdia per REVIEW, sense emissions F1 ni CHARGE ni escriptures acadèmiques. No restaurar el callback antic de codi-drive/original.
4. **Settlement:** `RedsysGroupInvoiceService` prepara payload/staging. El camí legacy només accepta primera F1 de cobertura completa o cobrament sobre una F1 coberta; `GroupLegacyFullInvoiceGuard` i `GroupCoveredReceiptRouteGate` bloquegen mixt/multifactura. Amb `SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1` únicament DEV/TEST, `SharedReceiptWorkerBridge` rellegeix intenció congelada i imposa `SharedSingleRecipientWorkerBoundary`; la sola presència del bridge **no acredita** executor de N destinataris ni primeres fraccions.
5. **Persistència, documents i notificacions:** `redsys_payment_intent`, `redsys_notifications`, `redsys_callback_queue`, `commercial_operation`, `operation_line_invoice_link`, `factura`, `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, `notification_outbox`. El productor `GroupPaymentNotificationService` desa `GROUP_RECEIPT_CONFIRMED` atòmic amb cobrament, el consumidor privat existeix, però relectura pre-SMTP i lliurament real no es certifiquen. PDF/QR fiscal s'ha de vincular al receptor legítim, no simplement a pertinença GRUP.
6. **Projecció i retorn:** després del COMMIT SIF es projecta WEB/legacy de forma recuperable. `groupview` opac → `web/ajax/consultar_estat_pagament_grup.php` → `PayGroupStatusClient` → `sif/public/api/redsys/group-status.php` → `RedsysGroupPaymentStatusPolicy` és de només lectura. PENDING/PROCESSING/REVIEW, callback duplicat o fallada postcommit no justifiquen un altre cobrament ni emissió. Revisar ACK, retry, incidents, outbox i replay conjuntament.

## Matriu selectiva de procedència i propietat

| Fitxer | SHA blob main / comparació | Estat verificable |
| --- | --- | --- |
| `web/Template.php` | `0ee8d5c0` idèntic a drive i original | **Ja consolidat** |
| `web/PagamentGrupAutomatic.php` | `b872b289` ≠ drive `36f0ad92` ≠ original `172d1d17` | **Adaptat**, #1078/#1099 |
| `web/pagina_efectuar_pagament_grup_automatic.php` | `f0dcc8e9` ≠ drive `4cdc1443` ≠ original `340b05b7` | **Adaptat**, #1051/#1006/#1099 |
| `web/realitzaPagamentGrupAutomatic.php` | `240bb671` ≠ drive `1bf57764` ≠ original `4e78c6f7` | **Substituït** expressament per custòdia V1 |
| `web/inc/GroupBillingScopeReader.php` | `7934ebd6`; no a drive/PAY/inc | **Canònic nou**; adaptació #1051/#1099 |
| `sif/src/Service/LegacyGroupInvoicePayloadBuilder.php` | `22727831` | **Ja a main**, decimals estrictes; #872 històrica oberta |
| `sif/src/Service/RedsysGroupInvoiceService.php` | `e5c82e95` ≠ #1099 `c07c4cce` | **Pendent de correcció propietària** |
| `sif/src/Service/GroupInvoiceCommercialStager.php` | `e3570267` ≠ #1099 `da5a3051` | **En branca integradora**, no main |
| `sif/src/Service/GroupPaymentNotificationService.php` | `56b71c99` ≠ #1099 `a2cbb54e` | **Parcialment a main**; dep. #1017 |
| `sif/src/Service/SharedReceiptWorkerBridge.php` | `372d83d2` = #1099 | **Frontera integrada**, no cobertura global |
| `web/ajax/consultar_estat_pagament_grup.php` | `8bea605b` ≠ #1099 `c2798654` | **Consulta en main**, adaptar selectivament |
| `sif/config/pay-domain-deployment.json` | `efda9d2e` ≠ #1099 `18b3bb9c` | **Manifest en integradora**, no substituir en paral·lel |

La diferència de blobs **no implica defecte**. L'eina `sif/tools/audit-uc016-canonical-boundaries.cjs` genera hashes locals SHA-256, inventari i 10 guards de font sense tocar runtime. Els hashes locals no són SHA blob Git; un resultat PASS_STATIC no és PASS PHP ni funcional.

## Defecte concret, proves i NO-GO

**FAIL STATIC** en main: `RedsysGroupInvoiceService::amount()` accepta `is_numeric` i transforma amb `number_format((float)...)`. Pot normalitzar `1e2` o arrodonir `10.005` abans del validador. És una regressió de contracte d'entrada, **no** evidència d'una operació bancària real mal cobrada. **#1099** conté correcció candidata `@c07c4cce` amb `DecimalAmount::cents` i string canònic; #1051 ja la documenta. **No crear un patch competidor**: revalidar esquema DECIMAL, callback i prova de worker a #1099.

**9 PASS_STATIC / 1 FAIL_STATIC** comprovats en aquesta auditoria amb lectura real dels fitxers GitHub a `main@62755589...`. Inclouen custòdia V1, cutover, billing, guard únic receptor, DEV/TEST, productor/consumer outbox, retorn read-only, gate de cobertura i regla UC-088. L'execució equivalent del runner en un checkout íntegre és **NO EXECUTADA** perquè aquest checkout no és disponible aquí; la revisió de sintaxi del codi de l'inspector és independent. Cap PHP app, MySQL, SMTP, Redsys, PDF, AEAT ni HTTP/E2E s'ha executat. No inferir cap PASS de workflows Actions sense passos.

**Solapaments oberts:** #1099 integradora; #976 worker/manifest; #1051 front PAY, #1078 vista, #1163 JS, #1017 pre-SMTP, #856/#1006 pagador/receptors PACK. #862, #1002, #1032 i #962 figuren **merged** al tall consultat; no duplicar. La decisió UC-088 és a main però falta recorregut bancari complet per receptor.

**Criteris ajornats i posteriors:** MySQL8 (dos workers i locks), import 200 preemès amb 80+120, primera fracció 50+40 sense factura fictícia, mixt 30+20, receptor A/B en **pagaments diferents**, import 0,01 EUR, venciments, replays/rollback, postcommit WEB, outbox/S MTP sense duplicats, PDF/QR, HMAC i callback Redsys TEST, manifest estricte, sessions PAY i E2E WEB-DEV→PAY-DEV. No tocar flags, DDL, FTP, migracions, producció o enviaments.

**Lliurament:** diagnòstic executable **no invasor** i document actualitzat en branca pròpia; cap canvi fiscal/productiu en competència. **UC-016 GLOBAL PARCIAL / NO-GO; no merge ni desplegament.**
