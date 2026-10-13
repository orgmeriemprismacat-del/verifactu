# Auditoria de main — WEB / PAY / SIF / Redsys / idempotència / factura

Data: 12/10/2026. Encàrrec: auditar main començant pel circuit de pagament.
Base de lectura: `07d060cd6e47a56bca0bc4ca341936259296e9cd`.
Revalidació de main: `b70bad733553e75cd5426c71c8853b09d164412d`.
El compare entre aquests commits només afegeix client AEAT d'intranet, runner i dossier d'auditoria; no modifica els fitxers de les troballes.

**Resultat:** hi ha conflictes funcionals i canals encara no unificats. No s'acredita GO del circuit complet. Aquesta PR només documenta l'auditoria; no corregeix codi, no activa flags i no modifica dades ni main.

## Abast i comprovacions

Lectura directa de 102 fitxers (92 PHP) seleccionats per seguir el circuit: router PAY, formularis i confirmacions CURS/GRUP/REGAL/TALLER, API d'intents i callback, signatura, cua/worker, emissor, assignacions, lots, projeccions legacy, registres de decisions i proves relacionades.
La cerca de marcadors de merge en els primers 100 fitxers llegits (90 PHP) no n'ha trobat. Això no és una cerca exhaustiva de tot el repositori ni una prova de sintaxi.

Executat:
- `node web/tests/uc014_billing_checkout_wiring_test.cjs`: PASS.
- `node web/tests/uc014_group_billing_wiring_test.cjs`: PASS.
- Manifest `sif/config/pay-domain-deployment.json`: 88 webFiles + 596 webRuntimeFiles + 722 sifFiles; les 1.406 entrades existeixen al tree del commit auditat. No prova compatibilitat runtime, configuració ni desplegament.
- Contrast de PR obertes: #747, #753, #761/#767 i #697, entre altres. Estat observat durant aquesta sessió; no es considera codi integrat pel simple fet d'existir una PR.

No executat: PHP (runtime absent al contenidor), MySQL, concurrència real, navegador, Redsys, AEAT, SMTP o hosting/FTP. Les troballes de codi són d'inspecció estàtica; el risc de concurrència és una inferència del programa, no una cursa reproduïda.

## Troballes per tractar

### WPS-01 · P1 · TALLER manté un checkout legacy amb dades de navegador i claus literals

Evidència:
- [Router PAY](../../sif/config/pay-web-routes.php): publica `tallers/efectuarPagament`.
- [Checkout](../../web/pagina_efectuar_pagament_taller_automatic.php), línies 26–34, 43–89, 93–99 i 122: imprimeix POST sense escapament, pren import i identitat del POST, genera ordre amb `time()`, construeix callback legacy amb identificadors en query, conté claus literals i envia el formulari al TPV productiu fix.
- [Callback legacy](../../web/realitzaPagamentTallerAutomatic.php): persisteix factures i PAGAMENT per la via antiga; no és el worker SIF auditat.

Impacte: una ruta publicada continua fora del contracte d'intent autoritatiu, idempotència i factura central. La signatura bancària autentica dades que el servidor ha pres del navegador; no acredita per si mateixa el deute correcte. El POST sense escapament és també una superfície d'injecció HTML/script. Les claus no es reprodueixen en aquest informe i no s'ha comprovat si continuen actives.

Acció: reconciliar #753 (encara oberta) i completar o bloquejar expressament la ruta segons l'abast aprovat. Retirar claus del codi i revisar la seva vigència amb la responsable. El hardening de #753 no equival a integrar TALLER al SIF. La CSP de DEV pot bloquejar el destí productiu, però no substitueix el contracte de canal ni la separació d'entorns.

### WPS-02 · P1 funcional · El checkout CURS bloqueja cobrar una factura emesa abans de pagar

Evidència:
- [RedsysCoursePaymentIntentService](../../sif/src/Service/RedsysCoursePaymentIntentService.php), línies 289–290 i 406–418: `lockAndAssertUnclaimed()` rebutja qualsevol claim de `invoice_before_payment_coverage` abans de crear l'intent del curs normal.
- [InvoiceService](../../sif/src/Service/InvoiceService.php), línies 687–695: l'emissió abans del cobrament grava precisament aquest claim.
- [RedsysCourseSettlementHandler](../../sif/src/Service/RedsysCourseSettlementHandler.php), línies 180–197: el worker disposa de ruta de cobrament sobre factura existent.
- [Decisió de fraccionament](../01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md), DEC-FRAC-2026-10-11-01: una factura prèvia completa s'ha de cobrar sense tornar-la a emetre.

Cas: factura abans de pagar per 100 EUR, cap cobrament, inscripció activa i petició PAY de 100 EUR. El claim provoca 409 en la preparació de l'intent; el worker no arriba a la ruta de cobrament prevista.

Acció: conservar el lock compartit i separar el conflicte d'una nova emissió de l'autorització per cobrar cobertura prèvia vàlida. Validar destinatari, saldo i cobertura congelada, sense eliminar el guard global ni emetre una segona factura.

### WPS-03 · P2 · Risc d'una projecció CURS antiga que sobreescriu un saldo més recent

Evidència:
- [CourseLegacyPaymentSyncService](../../sif/src/Service/CourseLegacyPaymentSyncService.php), línies 21–38 i 55–77: llegeix el total SIF i fa un UPDATE absolut de PAGAMENT sense transacció/lock de projecció ni comprovació de versió o compare-and-swap.
- [RedsysCourseSettlementHandler](../../sif/src/Service/RedsysCourseSettlementHandler.php), línies 94–108: allibera el lock de liquidació abans de tornar al wrapper.
- [RedsysLegacySyncingProcessor](../../sif/src/Service/RedsysLegacySyncingProcessor.php), línies 62–79: executa la projecció després de liquidar.
- [RedsysCourseSifBalanceGuard](../../sif/src/Service/RedsysCourseSifBalanceGuard.php), línies 164–168: un saldo legacy discrepant bloqueja el següent checkout.

Intercalat possible: worker A llegeix 50; es confirma un altre cobrament i worker B escriu 100; A reprèn i escriu 50. La WEB pot mostrar deute ja cobrat i el checkout següent quedar bloquejat per discrepància. No s'afirma duplicació real de cobrament al SIF.

Acció: serialitzar/revalidar la projecció per inscripció o emprar una versió del ledger abans de publicar el saldo; provar aquest intercalat amb dues connexions. No usar indiscriminadament GREATEST: devolucions i ajustos poden reduir legítimament el saldo.

### WPS-04 · P2 · La frontera fiscal general encara accepta imports que arrodoneix

Evidència:
- [InvoicePayloadValidator](../../sif/src/Service/InvoicePayloadValidator.php), línies 77–81, 110–114 i 224–230: `is_numeric` + conversió float + round en quadratura.
- [FiscalMapper](../../sif/src/Aeat/FiscalMapper.php), línies 461–477: `is_numeric` + float + number_format.
- [FiscalSnapshotFactory](../../sif/src/Aeat/FiscalSnapshotFactory.php), línies 45–47: conserva totals/línies del payload al snapshot.

La validació general no rebutja per format un valor amb tercer decimal o notació exponencial; comprova totals arrodonits. Això conviu amb parsers estrictes en altres serveis. Un camí amb materialització comercial pot rebutjar-ho més tard; no s'ha executat una emissió completa amb aquests valors ni es declara una discrepància fiscal ja produïda.

Acció: unificar els imports monetaris en cèntims exactes abans del snapshot, rebutjant precisió extra. Diferenciar imports de quantitat/preu unitari quan el contracte admeti una altra escala. Provar valors amb tercer decimal, exponent i línies acumulades.

### WPS-05 · Integració incompleta · PACK/GRUP encara exigeix evidència externa del pagador

Evidència:
- [SharedReceiptWorkerBridge](../../sif/src/Service/SharedReceiptWorkerBridge.php), línies 35–40: entra amb SharedReceiptVerifiedOwnerResolver.
- [SharedReceiptVerifiedOwnerResolver](../../sif/src/Service/SharedReceiptVerifiedOwnerResolver.php), línies 34–69: exigeix files preexistents, VERIFIED_BY/VERIFIED_AT i origen PROVIDER_VERIFIED o ACCOUNTING_APPROVED; sense files falla.
- [SharedReceiptRuntimePolicy](../../sif/src/Service/SharedReceiptRuntimePolicy.php): circuit restringit a DEV/TEST amb opt-in.
- [Registre canònic](../01-governanca/registre-decisions.md), continuació PACK/GRUP del 12/10: ja reconeix pendent connectar pagador PAY sense aprovador documental inventat.

Conclusió: el repartiment ordenat i la transacció atòmica existents no acrediten un circuit PAY operatiu complet. És un pendent conegut confirmat en codi, no una nova decisió ni una petició d'aprovació addicional.

Acció: connectar la font autoritzada del pagador del checkout, preservar identitat i lots originals i reconciliar el rutatge mixt. No activar el flag per superar l'error d'evidència absent.

### WPS-06 · Integració incompleta · REGAL no té la confirmació fiscal editable integrada com CURS/GRUP

Evidència:
- [RedsysGiftPaymentIntentService](../../sif/src/Service/RedsysGiftPaymentIntentService.php): carrega i congela la font legacy del regal; no aplica el contracte billing_confirmation de CURS/GRUP.
- [PagamentRegalAutomatic](../../web/PagamentRegalAutomatic.php), línies 224–237: amb cutover usa SIF_GIFT_CHECKOUT_URL; sense cutover conserva `/regal/efectuarPagament/`.
- [Ruta legacy](../../web/pagina_efectuar_pagament_regal_automatic.php): prepara Redsys sense la confirmació fiscal server-held auditada per CURS/GRUP.
- #761 i #767 obertes sobre aquesta continuació.

Acció: reconciliar les dues candidates i el destí real de SIF_GIFT_CHECKOUT_URL; integrar un únic contracte de confirmació, nonce i snapshot abans d'intent/TPV. No descriure la confirmació online com a completada per a tots els canals.

## Proteccions presents que no s'han de tornar a declarar absents

- CURS i GRUP tenen pàgina de confirmació de facturació i comprovació server-held abans de preparar Redsys; els dos tests de wiring executats passen.
- RedsysSignatureValidator comprova signatura, comerç configurat, tipus de transacció, moneda i terminal; RedsysCallbackService contrasta import/intenció i protegeix el primer callback d'intent REVIEW/no-PENDING/caducat.
- El worker exigeix ok=true, UUID_FACTURA i UUID_PAYMENT per marcar PROCESSED, amb fencing de claim a les escriptures de cua.
- PaymentService valida identitat de rebut i replay i conserva savepoints; InvoiceService centralitza numeració/cadena/emissió i prepara job PDF en la transacció.
- La projecció compartida verifica assignacions i lots; no és el cas antic que només sumava lots.

Aquestes observacions són lectura de codi, no certificació E2E ni absència de tots els altres defectes.

## Dependències i ordre proposat

1. WPS-01: TALLER, clau al codi, entrada POST i via legacy.
2. WPS-02: cobrar factura prèvia sense nova emissió.
3. WPS-03: concurrència de projecció de saldo CURS.
4. WPS-05 i WPS-06: completar PACK/GRUP i REGAL amb els contractes aprovats.
5. WPS-04: precisió de la frontera fiscal general, sense regressions en escales de preu/quantitat.

#747 s'ha observat oberta/no fusionada: no s'assumeix integrada la revocació de PAY. L'auditoria no fusiona aquesta PR ni altera el deute o l'estat acadèmic. Les comprovacions reals DEV/TEST, PDF/QR i AEAT continuen diferenciades del codi implementat.
