# UC-016 · Reauditoria de main i regressió no competitiva · 17/10/2026

**Abast:** cobrament GRUP ordinari (preparació PAY, intenció SIF, Redsys, liquidació, sincronització, outbox i consulta del retorn). UC-016A/B, PACK, escola, multireceptor i devolucions només com a dependències, mai com a funcionalitat presumptament acabada. **Estat: AUDITAT PARCIALMENT; UC-016 NO TANCADA; NO-GO entorns/activació.**

## Tall immutable i autoritats

- Primera lectura: `main@8f3fcab39b89dcd67d9331b82b5fee90eb886b8e`.
- HEAD revisat abans de crear aquesta branca: `main@40a7c5cfae8b277d2aa4dbe923025b81388d72bb`. La comparació mostra 12 commits intermedis UC-106/UC-107: cap canvi a `RedsysGroupInvoiceService` ni `RedsysGroupPaymentIntentService`; el manifest sí s'ha ampliat per UC-106 i s'ha conservat, sense restaurar-ne una versió anterior.
- Autoritats llegides: `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`; `PROTOCOL-DECISIONS-2026-10-11.md@cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`; `DECISIONS-FRACCIONAMENT-2026-10-11.md@1138901b8c50c0509c0cb8d7f348af2787dd7a06`; `DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md@fa144e984a33cd97891aab008c14c14bb55c5bb7`, registre de decisions canònic, dossiers `UC-016/19-...` i `20-...`, i PRs afectades.
- **Regla vigent:** `DEC-INT-PACK-GRUP-2026-10-12-01` i `DEC-FRAC-2026-10-11-01..06`. **SUPERADA PER aquesta decisió** la regla general de `#240` «una factura única per IDPAG». Un CHARGE es distribueix per cobertura legítima existent; només s'emet la fracció descoberta quan es compleixen els requisits. Receptor fiscal o titular de fons inconsistent = REVIEW. **PENDENT VALIDACIÓ FISCAL** de les excepcions i del multireceptor.
- La fitxa `UC-016/01-fitxa-tracabilitat-2026-10-09.md@a6f8259fb1c4bb7d689a67a8027bc5e5bc8fa3dd` encara exposa «un únic UUID_FACTURA per IDPAG» i «primer callback emet tota la factura» als apartats P06, postcondicions i criteris de tancament. **Històric no revalidat / SUPERAT** en aquests punts, no contracte operatiu; fitxer afectat per `#858` i `#976`, no es modifica en aquesta PR per evitar una implementació/documentació competidora.

## Recorregut verificat sobre codi canònic

1. `web/PagamentGrupAutomatic.php` prepara el formulari i el `GroupCheckoutToken` signat per IDPAG; `web/pagina_confirmar_facturacio_grup.php` reconstrueix `GroupBillingScopeReader` des de la BD WEB i congela amb `GroupBillingConfirmation` el grup, destinatari i pagador declarat abans del TPV. El pagador declarat no prova titularitat real de fons.
2. `web/pagina_efectuar_pagament_grup_automatic.php` exigeix canal només G, `SIF_REDSYS_GROUP_CUTOVER_ENABLED` i confirmació; `SifRedsysGroupIntentClient` fa la crida privada signada PAY → `sif/public/api/redsys/group-intent.php`. El SIF torna a obtenir les inscripcions i el preu servidor, valida els diners i l'estat `SOURCE_ID=IDPAG:n|PAID_BEFORE:cents`; només després es construeix `DS_ORDER` i la petició Redsys.
3. El callback SIF entra a la cua `redsys_notifications` / callback queue. `sif/scripts/process-redsys-callback-queue.php` instancia el handler GRUP. El `RedsysGroupInvoiceService` usa ruta atòmica compartida quan correspon, `GroupLegacyFullInvoiceGuard` a la ruta V1 i la cobertura preemesa. Persistència involucrada: `commercial_operation`, participants/línies i vincles `operation_line_invoice_link`, `redsys_payment_intent`, `redsys_notifications`, `payment_transaction`, `payment_allocation`, `factura`, línies, registres, cues i `fact_rels`. No deduir que totes les combinacions mixtes/multireceptor tenen connector executiu provat.
4. Després del commit SIF, la sincronització WEB/legacy conserva relacions per inscripció. Replays/callbacks duplicats no poden convertir-se en un segon CHARGE; error de projecció o dades històriques no conciliades exigeix retry/REVIEW amb DS_ORDER i evidència, mai reconstrucció arbitrària de factura o cobrament.
5. `GroupPaymentNotificationService` deixa `GROUP_RECEIPT_CONFIRMED` a outbox de la mateixa transacció; `PrivatePaymentNotificationWorker` i `NotificationMailComposer` tracten **RECEIPT_ONLY** sense adjuntar factures personals al responsable. La PR `#1017` encara reforça comprovació de ledger abans del correu: **pendent d'integració i revalidació**, SMTP real OFF.
6. Redsys retorna navegació al PAY `respostaOkPagamentAutomatic.php` o KO amb `groupview` aleatori de sessió. `web/ajax/consultar_estat_pagament_grup.php` consulta via `PayGroupStatusClient` HMAC `/api/redsys/group-status.php`. `RedsysGroupPaymentStatusService/Policy` fa SELECT de cua PROCESSADA, un CHARGE confirmat i assignacions; `pay-group-return.js` mostra PENDING/PROCESSING/REVIEW/CONFIRMED **del rebut**, no saldo final del grup ni PDF READY. Sessió caducada, error i reconsulta no generen cap nou càrrec.
7. `web/realitzaPagamentGrupAutomatic.php` és únicament *drenatge històric V1*: verifica l'avís signat i deixa custòdia de revisió; mai restaurar la seva emissió fiscal antiga.

**Errors i recuperació:** sense flag o confirmació → no s'inicia Redsys; preflight discrepant o destinatari/fons no justificat → 409/REVIEW; notificació errònia → rebuig o revisió, no CHARGE; fallada després de commit → reconciliació idempotent del mateix DS_ORDER, sense reenviar una ordre; outbox o SMTP no justificat → WAIT/REVIEW, cap email fals; sessió de retorn perduda → contacte i consulta read-only, no repetir pagament.

## Matriu de promoció i procedència

| Fitxer(s) | Font històrica / SHA de main | Classificació i acció |
|---|---|---|
| `web/PagamentGrupAutomatic.php` | codi-drive PAY `56634ee4`; codi-drive WEB `36f0ad92`; original `172d1d17` → main `b872b289` | **Adaptat/consolidat**; preserva token i controls recents, no recuperar còpies antigues. |
| `web/pagina_efectuar_pagament_grup_automatic.php` | codi-drive WEB `dc9f6b99`; codi-drive PAY `4cdc1443` → main `ca980c04` | **Adaptat/consolidat**; no restaurar MerchantURL anterior ni derivar saldo de POST. |
| `web/realitzaPagamentGrupAutomatic.php` | original `4e78c6f7`; codi-drive `1bf57764` → main `240bb671` | **Substituït per custòdia REVIEW-only**; no promocionar escriptures originals. |
| `GroupCheckoutToken`, `GroupBillingScopeReader`, `GroupBillingConfirmation`, `SifRedsysGroupIntentClient`, `RedsysGroupIntentSourceIdGuard` | main revisat, `web/` | **Ja consolidats**, sense còpia històrica equivalent autoritzada a promoure. |
| `RedsysGroupInvoiceService.php` | main i #976 `fd222319` | **Consolidat amb defecte pendent**: `amount()` accepta nombres no canònics i fa `(float)` + `number_format`. Arxiu reservat a **#976**; només regressió nova en aquest lot. |
| `RedsysGroupPaymentIntentService.php` | main `23f019d4`; #976 `6cf9ef90` | **Consolidat amb defecte pendent**: `paidTotalForInvoice()` fa `(float)`/arrodoniment; necessita política de cèntims i prova amb ledger. Reservat a **#976**. |
| `GroupPaymentNotificationService`, CLI worker, `PrivatePaymentNotificationWorker`, `NotificationMailComposer` | main `56b71c99`, `8d05b398`, `a8010159`, `c8ad90a5` | **Ja consolidats**; `GroupReceiptMailPolicy` nou i revalidació prèvia a SMTP només **en #1017**. |
| `PayGroupReturnContext`, `PayGroupStatusClient`, AJAX, SIF `group-status.php`, `RedsysGroupPaymentStatusPolicy/Service`, JS | main i PR #1002 fusionada | **Ja consolidats**; preflight/release #1045 fusionada, sense nova via de cobrament. |
| `sif/config/pay-domain-deployment.json` i builder | main amb #1045 i commits UC-106 recents | **Consolidat compartit; no modificar** fins composició amb #1017, conservar UC-003/106/107 i totes les dependències. |
| `UC-016/01-fitxa-tracabilitat-2026-10-09.md` | main `a6f8259f`; #858 / #976 | **Pendent promoció/revalidació pel front existent**, contradiccions de factura única descrites a dalt. |
| `sif/tests/run-uc016-group-callback-exact-money-no-db.php` | **Nou en aquesta branca** | **Regressió no competitiva** contra classe canònica via Reflection, prova estricta dels imports, sense BD ni efectes. |
| Aquest dossier | **Nou en aquesta branca** | Registra decisions i evidència sense alterar històric ni anunciar tancament. |

Els SHA de codi-drive/original són només *blobs de comparació*, no aprovacions fiscals ni candidats a substituir main. La diferència respecte de l'origen és prevista quan la via original és insegura.

## Proves i evidència

- **Executades contra blobs GitHub a main@8f3fcab:** 14 assercions estructurals a JavaScript: **12 PASS / 2 FAIL** (no són PHP ni CI). Després es comprova que els 12 commits fins `40a7c5c` no canvien els dos serveis afectats; manifest UC-106 preservat. PASS estàtic de signatura, cutover, SOURCE_ID, callback SIF, procés atòmic/guard, outbox, worker, consulta de retorn, HMAC, dependències; FAIL de normalització monetària amb float als dos serveis.
- **Prova PHP CLI aïllada realment executada (8.4.24), NO runner contra checkout complet:** la còpia local del **cos exacte** de `RedsysGroupInvoiceService::amount()` (contrastada literalment contra blob main `fd222319`) carregada amb el nou runner via Reflection dona **PASS 5 / FAIL 7, exit 1 esperat**: accepta indegudament `1e2→100.00`, `1.005→1.01`, `-1.00`, `0.00`, espais, zeros inicials i entrada `float`. `php -l` del runner **PASS**, i el seu Git blob local `2d56ce07f2e4fdade8214145fe33684b881d4a4a` coincideix exactament amb el nou fitxer versionat. **L'assaig del mètode és una reproducció aïllada** i no s'ha executat l'aplicació SIF real. El runner està preparat per provar la classe canònica completa en un checkout; fins que el propietari #976 el faci passar, NO-GO d'aquesta frontera.
- **NO EXECUTAT en aquest tall:** runner PHP nou sobre checkout complet, suite PHPUnit/MySQL8, doble worker, validador de dret/fons reals, intents/venciments, errors postcommit a WEB, navegador/E2E Redsys, certs AEAT, pdf/QR, SMTP, builder `--require-complete`, checks CI amb passos executats i cap prova de Comvive. No atribuir PASS heretats de PRs com si s'haguessin reexecutat aquí.

## Dependències i sortida de la revisió

1. **#976**, únic propietari de `RedsysGroupInvoiceService.php` i `RedsysGroupPaymentIntentService.php`: exigir `SifException::validation` per import no decimal positiu de dos dígits, cents exactes per total prepagat, proves d'entrada i SUM de ledger, després executar el runner nou. No crear patch rival.
2. **#1017**: revalidació del CHARGE i de la suma d'assignacions just abans de l'email; composició amb manifest/worker actual, test fals SMTP i comprovació de canvi de destinatari.
3. **#714**, **#856** i decisions fiscal/multi-receptor: completar tarifes, titularitat i connector atòmic mixt o REVIEW. No interpretar la mera existència de la política com a completitud.
4. **#971**: el retorn GRUP en aquest tall sí és a main gràcies a #1002; la qüestió PACK que comparteix issue no queda tancada amb aquesta auditoria.
5. **Dades/config/proves d'entorn posteriors, sota autorització expressa:** lectura de `sif_dev` i WEB-DEV, cobertura 200=80+120 i 50+40 / 30+20, diverses factures per IDPAG, 0,01 €, preemesa, desc. separats, retries/carreres, cua, ledger i outbox amb bases reals, preflight PAY-DEV i WEB-DEV, certificats/bank sandbox, política RBAC de documents i SMTP desactivat. Cap migració, desplegament, activació de flag ni comunicació real en aquesta revisió.

**Conclusió:** els components troncals existeixen a main i les regressions noves preparen la correcció, però **ni la fi de la reauditoria ni aquesta PR equivalen a UC-016 implementada completament, fiscalment validada, provada o desplegada**.
