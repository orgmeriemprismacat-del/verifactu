# UC-023 · Consulta fiscal d'entitats guardades d'Intranet (staged)

**Data:** 24/10/2026. **Abast:** *Passar pagaments*, dades fiscals alternatives per entitat existent. S'afegeix un **lector de proposta**, no un segon emissor de factura ni un servei que confirmi receptors fiscals.

## Camí implementat en codi

- `Uc023BillingEntityReadModel.php`: cerca paginada màxim 25 coincidències per raó social/NIF, preparats MySQL `SELECT` via `ConnexioIntranet` (pinned `intra_dev`/fixture local, només SELECT); càrrega per ID únic de `entitats` i responsable actiu `entitats_resp`. Retorna nom, NIF/CIF, adreça, CP, població, província pendent i país per defecte `ES` com a **proposta**. Rebutja ID negatiu, duplicats i dades ambigua; no inventa província, no exposa email o rol del responsable.
- `ajax/alumnes/uc023BillingEntityPreview.php`: **HTTP 503 incondicional abans de qualsevol include/BD**. Codi de futur cutover amb `Uc002PaymentAccess::open(true)`, origen, CSRF, POST JSON estricte i dues accions read-only `SEARCH`/`DETAIL`, cap writer.
- Fragment `uc023-passar-pagaments-form.fragment.html`: cerca de l'entitat, selector i vista de proposta fiscal, amb camps incomplets identificats.
- `js/uc023-billing-entity-preview.js`: POST same-origin amb token CSRF només per consultes, ús de `textContent` per evitar injecció HTML, verificació estricta de `read_only=true`, `sif_snapshot_confirmed=false`, `can_issue_invoice=false`. Respostes antigues o contradictòries es descarten; cap POST de cobrament ni d'emissió.
- `js/uc023-passar-pagaments-page-mount.js`: reutilitza el muntatge staged, incorpora el lector sense autoritat fiscal; la pàgina es manté 503 i la flag de vista és OFF.
- Proves pures `uc023-billing-entity-readonly-test.php` (mysqli fake, nombres/camps/duplicats/privacitat) i `uc023-billing-entity-preview-no-browser.test.cjs` (resposta tipificada, dades incompletes, respostes manipulades/obsoletes). **Versionades, no executades** en aquest tall.

## Contracte de confiança i treball encara pendent

La consulta d'entitats no pot convertir un checkbox visual en un `billing_profile_history` confirmat ni canviar el receptor d'una F1 ja emesa. **Encara falta** el contracte signat de snapshot fiscal i operació SIF congelada, la seva confirmació explícita al servidor i el consumidor de revisió humana, sense assignar `UUID_OPERATION`, `IDPAG` o factura des del navegador. Si manca alguna dada fiscal, l'operador haurà de completar-la per l'editor autoritzat abans de proposar emissió.

La integració és de **codi preparatori** per al paquet conjunt UC-002/UC-023/UC-047/UC-058; no és cutover ni GO: `503`/GET monetaris `410`, flags OFF, cap MySQL real, DDL, SMTP, FTP, AEAT, F1 o CHARGE. Validació conjunta ajornada #1239; el `SAVE_SEND` de notes continua al front d'Intranet #1237.
