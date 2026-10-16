> **Darrer increment 17/10/2026 — [dossier 11: paritat Unicode de categories Z/C entre PAY/SIF i operador](11-paritat-presencia-unicode-operador-pay-sif-2026-10-17.md).** Guard de text visible ampliat a categories Unicode Z+C, preservant el criteri ja implementat a la PR #944, sense duplicar-la. Casos Co U+E000 i Cn U+0378 reproduïts i corregits al guard de #945; **15/15 PASS només patró PHP aïllat**, i **12/12 PASS només tipat POST aïllat**. Els nous totals **43 PAY / 45 SIF / 123 delegats / 186 render** són **PREVISTOS I NO EXECUTATS**. [Evidència JSON i SHA](../../05-proves-i-evidencies/UC-128/2026-10-17-unicode-categories-parity.json). Els dossiers 09–10 queden **SUPERATS PARCIALMENT per aquest delta de presència i recomptes**, sense invalidar els resultats històrics. #945 no està fusionada; #1003 PACK tancada sense merge amb error CSRF pendent; normalització postal avançada AJORNADA. **UC-128 PARCIAL / NO-GO**.

> **Continuació executora del 17/10/2026 — [dossier 10: tipat d'identificació POST i 146 casos de render](10-revalidacio-formularis-tipus-i-integracio-2026-10-17.md).** Quatre pàgines CURS/GRUP/PACK/REGAL de #945 rebutgen camps fiscals opcionals amb arrays abans de recuperar formulari 422 (resposta 409, cap nonce); a la bateria de render real s'han preparat 8 regressions de tipus i 28 d'Unicode invisible, **146 comprovacions esperades, NO EXECUTADES en aquest HEAD**. Contractes PHP **13+12 PASS únicament aïllats**, revisió estàtica de cinc fitxers PASS. [Evidència JSON](../../05-proves-i-evidencies/UC-128/2026-10-17-post-shape-and-render.json). #1003 és **TANCADA SENSE FUSIONAR**, i el defecte CSRF PACK encara és pendent; cap codi competidor. Els dossiers 01–09 queden **SUPERATS PARCIALMENT** només pel nou delta i els SHA, no s'esborren. Main i dependències continuen sense conciliació de #945, geonormalització avançada AJORNADA EXPRESSAMENT, i **UC-128 NO ACABADA / NO-GO**.

> **Reauditoria vigent del 17/10/2026:** [09 · presència fiscal visible Unicode, traça real i comparació canònic/original](09-reauditoria-presencia-unicode-i-fonts-2026-10-17.md). **SUPERADA PARCIALMENT** la conclusió dels dossiers 06–08 que ja no hi havia defectes nous de presència mínima: les cadenes només amb U+200B, U+202E o U+FEFF es podien acceptar com a no buides. Dos validadors PAY/SIF de la mateixa PR #945 estan corregits; tres runners amplien 75 negatives, però **NO EXECUTADES** a l'HEAD nou. Contracte regex aïllat PHP 8.4 **13/13 PASS**, revisió estàtica de cinc blobs PASS; [evidència separada](../../05-proves-i-evidencies/UC-128/2026-10-17-presencia-format-unicode-php.md). #1003 conserva PACK amb defecte de l'ordre CSRF pendent del propietari. Main no integra #945, el fallback d'inscripció requereix traça per variant, la geonormalització continua ajornada i **UC-128 continua PARCIAL / NO-GO**. Els PASS dels dossiers anteriors no acrediten aquest nou HEAD; sense merge ni deploy.

> **Nova reauditoria del 16/10/2026: [08 · ordre d'autenticació i recuperació fiscal](08-ordre-autenticacio-abans-recuperacio-2026-10-16.md).** A #945 s'ha corregit la comprovació de CSRF abans de classificar un camp fiscal com a error recuperable en CURS, GRUP i REGAL. La sessió es tanca també si la validació falla. S'han afegit sis negatives de regressió al runner existent: **110 assercions esperades, NO EXECUTADES en aquest tall**; la revisió estàtica de les tres classes sí que és PASS. **PACK és dependència de #1003**, que conserva la propietat de `web/inc/PackBillingConfirmation.php`; la prova i el defecte s'han documentat allí, sense implementació competidora. Els 180 PHP / 104 render PASS dels dossiers 06–07 són evidència del HEAD anterior i **no** acrediten el nou delta. L'afirmació «cap pendent de codi mínim» queda **SUPERADA PARCIALMENT PER dossier 08**. La fase postal avançada segueix ajornada; main no integra #945 i UC-128 continua PARCIAL / NO-GO. [Evidència de reauditoria](../../05-proves-i-evidencies/UC-128/2026-10-16-csrf-order-static.json).

> **Connexió UC087 posterior:** [07 · identificació fiscal capturada i preflight](07-uc087-captura-identificacio-2026-10-16.md). Conserva la fase mínima/Unicode i afegeix metadades documentals amb bloqueig IDOtro OFF. 180 PHP + 104 render PASS locals; no GO internacional ni integració/entorn.

> **Estat vigent de codi: [fase mínima coordinada 06](06-fase-minima-implementada-i-unicode-2026-10-16.md).** La fase mínima acordada UC-128 està IMPLEMENTADA EN BRANQUES: #945 WEB/PAY/SIF, #944 operador i #852 transport/emissor. El pendent anterior de transport està resolt a les candidates; validació d'espais Unicode corregida al mateix front propietari. **148 PHP + 88 render PHP PASS**, 69 SIF/67 INTRA i cadena signada 11 PASS amb signador 21 PASS. Integració i entorn pendents; normalitzador avançat ajornat. **SUPERADA PARCIALMENT** la manca de transport i els recomptes dels talls anteriors.

> **Continuació vigent: [lot de recuperació i estat d'implementació 05](05-recuperacio-formularis-i-estat-implementacio-2026-10-16.md).** Lot mínim WEB/PAY implementat a #945: errors corregibles amb formulari 422, dades conservades i cap nonce fins a confirmació vàlida. **106/106 PHP + 60/60 comprovacions de render PHP PASS**, Node 4/4 i lint 28 PHP. La UC transversal continua parcial per transport INTRA propietat de #852/#944 i verificació d'entorn. Normalitzador avançat ajornat. Els recomptes i la recuperació 409 genèrica descrits a continuació queden **SUPERATS PARCIALMENT PER el dossier 05**; evidències històriques preservades.

> **Vigència: [reauditoria independent 04](04-reauditoria-main-i-delegacio-2026-10-16.md). SUPERADA PARCIALMENT** la informació següent sobre #944, #935 i proves no executades. El tall nou acredita 62/62 PHP amb PHP 8.3.6, Node natiu 4/4 i lint 17 PHP; conserva els resultats històrics i els seus SHA.

# UC-128 · Dades postals del receptor fiscal abans de congelar factura

**Estat a 16/10/2026:** **PARCIAL / NO-GO**. La UC no està acabada ni desplegada. La normalització automàtica país–CP–població queda per a una fase posterior; no és per si mateixa un requisit per continuar desenvolupant WEB → PAY → SIF.

## Regla aprovada i estat tècnic

- [DEC-UC128-MINIM-2026-10-16-01](../../../00-control/01-governanca/DEC-UC128-MINIM-2026-10-16-01.md): prioritzar receptor fiscal real, dades necessàries confirmades, snapshot preemissió i immutabilitat posterior. No deduir CP/província/població d'un altre subjecte ni validar geografia sense font.
- [Auditoria inicial 01](01-auditoria-limit-postal-2026-10-16.md): fotografia històrica que queda **SUPERADA PARCIALMENT per** la revisió posterior, sense eliminar-la.
- [Revalidació 02](02-coordinacio-uc087-csp-2026-10-16.md): fotografia de coordinació, **SUPERADA PARCIALMENT** per canvi de propietat entre #942 i #945.
- **[Reauditoria vigent 03](03-consolidacio-head-i-proves-2026-10-16.md):** recorregut i procedència, responsabilitats, fixes publicats, SHA, execució local focal i límits NO-GO.
- [Evidència històrica i limitacions](../../05-proves-i-evidencies/UC-128/2026-10-16-validacio-minima-pay-sif.md): 41 PASS vinculats únicament a HEAD antic.
- **[Evidència nova exacta del HEAD](../../05-proves-i-evidencies/UC-128/2026-10-16-uc128-head-945-php-real.md):** PHP 8.4 9/9 PAY + 11/11 SIF + 9/9 PAY UC-014 + 9/9 SIF UC-014 = **38/38 PASS**, Node lint PASS, baseline main FAIL esperat.

## Fronteres i propietaris — no duplicar canvis

| Frontera | Estat verificat | Propietari / dependència |
| --- | --- | --- |
| UI de confirmació fiscal CURS, GRUP, PACK, REGAL | 4 pàgines actualitzades a #945: etiqueta de província ES i CSP sense JS inline; 4/4 PASS estàtic als blobs de la branca | PR #945 (sense merge) |
| Normalització mínima de `billing` signat | Guard de província ES afegit a PAY i SIF en #945; encara no integrat a main | PR #945; #942 ha retirat explícitament aquests dos fitxers del seu delta |
| Receptor estranger / tipus d'ID per AEAT | Classificació internacional pendent; #942 només prepara un guard temporal, sense suport funcional complet | PR #942 + decisió fiscal pendent |
| Confirmació operador INTRANET UC-004 | PR #944 pot admetre `province=null` per ES en preview; cal correcció autoritzada i nova acceptació | PR #944 (UC-069), comentari amb regressions |
| Reutilització de `DS_ORDER`, congelació i reintents | No reescriure snapshot acceptat; compatibilitat de dades antigues encara pendent de verificació | UC-112 / PR #935 i serveis REDSYS propietaris |
| Canvi posterior a una factura emesa | Mai UPDATE de `BILLING_*` ni reemissió silenciosa de PDF; classificar i rectificar si pertoca | UC-120, UC-074, UC-005 |
| Normalitzador postal avançat `CP↔població` | **Ajornat explícitament**; `poblacions_validar` només recull candidats | UC-128 fase posterior |

## Proves d'aquest HEAD i pendents

- **PASS (estàtic sobre GitHub):** 4/4 pàgines PAY preserven POST, CSRF, nonce, país/província, política compartida i CSP.
- **PASS (sintaxi exacta):** `node --check` del test `web/tests/uc128_billing_forms_csp_test.cjs`, SHA de blob Git comprovat.
- **PASS executat sobre bytes exactes del HEAD actual:** contractes PHP UC-128 PAY (9/9) i SIF (11/11), regressions UC-014 PAY (9/9) i SIF (9/9), total **38/38 PASS** amb PHP 8.4.24; comprovats SHA dels validadors, runners i auxiliars. Controls negatius sobre blobs de main: FAIL esperat per absència del guard.
- **CI REMOTA:** s'han observat jobs `failure` amb **0 passos**; no proven regressió del codi ni un PASS.
- **NO EXECUTAT:** runner Node complet contra checkout, PHP 8.2, proves d'entorn, BD, navegador/CSP host, SMTP, Redsys, AEAT, PDF/QR, concurrència i E2E ajornats.

**Addenda posterior:** #942 ha retirat els validadors PAY/SIF del seu delta i declara que són propietat de #945. El guard UC-128 de província ES es troba a #945 i s'ha executat amb les proves **9+11 PASS sobre blobs exactes actuals**; la política AEAT de #942 resta independent. La revalidació 02 queda **SUPERADA PARCIALMENT PER** el dossier 03, sense traslladar els 41 PASS històrics.

**Consolidació:** base de #945 revalidada contra `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` amb rebase, cap fusió a main; històric preservat a `backup/uc128-pr945-pre-rebase-20261016`.

No s'ha autoritzat cap merge, desplegament, migració, FTP ni activació.
