# UC-016/40 — privadesa del retorn GRUP al release WEB/PAY (27/10/2026)

**Estat:** implementat únicament a [PR #1350](https://github.com/orgmeriemprismacat-del/verifactu/pull/1350) DRAFT; **no integrat a main ni desplegat**. No s'introdueix una regla fiscal: el retorn de pagament és consulta read-only per capacitat del PAY, sense ser font de confirmació del CHARGE (DEC-FRAC / UC-016). Aquest canvi és d'empaquetat i regressió, no d'emissió.

## Problema detectat i abast

El builder canònic [`sif/scripts/build-pay-dev-overlay.cjs`](../../../sif/scripts/build-pay-dev-overlay.cjs) ja declarava el retorn GRUP com a **PAY privat**, però els dos bucles de còpia dels manifests generals només excloïen explícitament alguns retorns PACK/CURS. Si una altra UC afegia una de les quatre rutes GRUP de consulta al `webFiles` o `webRuntimeFiles`, el builder l'hauria copiat a `web-dev/htdocs/`, contradient el límit de visibilitat del retorn.

**No s'ha observat una fuita real en el manifest actual:** aquestes quatre fonts no apareixen en les llistes generals; el problema era la manca de protecció davant una ampliació futura del manifest.

Protegits com a PAY-only:
- `inc/PayGroupReturnContext.php`
- `inc/PayGroupStatusClient.php`
- `ajax/consultar_estat_pagament_grup.php`
- `js1619773569/pay-group-return.js`

**No s'han privatitzat els helpers compartits que necessita el productor WEB:** `GroupedPaymentAccessToken`, `GroupedPaymentLegacyCompatibility`, `GroupedPaymentTokenPolicy` i `RedsysGroupIntentSourceIdGuard`. Per exemple, l'emissor `web/ajax/enviarInscripcioPack.php` requereix `GroupedPaymentAccessToken` i `GroupedPaymentTokenPolicy`; excloure'ls de WEB hauria trencat una ruta legítima.

## Correcció publicada

1. Conjunt explícit `privateGroupReturnDependencies` abans de llegir les dues llistes WEB; els bucles `webFiles` i `webRuntimeFiles` no publiquen aquests quatre destins a WEB.
2. Verificació final sobre `destinations`: si una ruta de retorn GRUP acaba a `web-dev/htdocs/` o `pay-dev/htdocs/public/`, el builder falla abans de lliurar el resultat com a acceptable.
3. Regressió en [`web/tests/pay_domain_release_safety_test.cjs`](../../../web/tests/pay_domain_release_safety_test.cjs): manifests amplis WEB, preservació dels helpers compartits i **dues proves negatives amb el filtre d'entrada deliberadament retirat** per comprovar que el guard final falla tancat.

No hi ha canvi de base de dades, URL de callback, facturació, quantitats ni flags, i es manté el guard de destinacions duplicades i el retorn PACK privat.

## Verificació diferenciada

- **10/10 PASS V8 de fragments exactes** extrets del builder Git actual: cinc rutes de còpia (GRUP, PACK i helpers), dos casos del guard final, un control positiu del guard i dos mutants. El sink de fitxers és simulat; no equival a executar l'original amb el mòdul Node `fs`.
- **Sintaxi JS compilable amb V8:** builder i test actuals, fonts Git SHA fixades.
- **No executat:** `node web/tests/pay_domain_release_safety_test.cjs` sobre checkout complet, `node sif/scripts/uc016-predeploy-gate.cjs`, builder `--require-complete` i els inspectors PHP reals.

[Evidència amb SHA i límits](../../05-proves-i-evidencies/UC-016/2026-10-27-grup-pay-return-privacy-v8.json).

## Condició de sortida

El canvi és apte per revisió de l'owner UC-016/release, però **NO-GO d'integració/desplegament** fins a la suite Node real, verificació del paquet PAY, revisió compartida UC-015/088/130/047 i els escenaris DEV MySQL/Redsys/HTTP. No s'han fet FTP, DDL, e-mails, cobraments, AEAT ni merge a main.
