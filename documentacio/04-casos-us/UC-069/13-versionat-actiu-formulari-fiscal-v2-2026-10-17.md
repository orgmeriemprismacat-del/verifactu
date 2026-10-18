# UC-069 · Revisió del JavaScript de confirmació fiscal V2 abans del cutover

**17/10/2026 · PR #944 OPEN/DRAFT · IMPLEMENTAT EN BRANCA / FLAG OFF.** Main de contrast: `e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`. Cap merge/FTP/DDL/deploy, dades reals ni activació del gate HTTP.

## Defecte funcional en una futura release

La pàgina `intranet/alumnes-genera-factura-abans-pagar.php` referenciava `/js/alumnes-genera-factura-abans-pagar.js?ver=20261009-p06` mentre el JS de #944 ja incorporava `billing_country`, `billing_id_type`, `billing_id_country` i `billing_document` amb confirmació V2 i invalidació de fingerprints. La query antiga podia permetre a un navegador reutilitzar un script de l'estat pre-V2 després d'una publicació. No consta cap emissió amb script antic, perquè la ruta estava bloquejada per HTTP 503.

**Correcció executable:** el referent de la pàgina usa ara `/js/alumnes-genera-factura-abans-pagar.js?ver=20261017-uc069-v2` al commit [`f706609`](https://github.com/orgmeriemprismacat-del/verifactu/commit/f70660998788514b4a2e817df71ed2935407d266), blob pàgina `7180de406f76c9eef7ff62a8a6e77c36fa21c44c`. El JavaScript existent (blob `cb7f1e10a728b1be849c77b87ef68db78327bd59`) no es duplica ni es reescriu. El **gate server-side** `SIF_UC004_INTRANET_HTTP_ENABLED` continua exigint literal `1`; sense autorització el 503 retorna abans de renderitzar la pàgina.

## Cobertura i prova realment executada

`intranet/tests/test-uc069-v2-asset-revision-no-db.php` (blob `bd8970f3682e09675d1ed8e0a7bf17ea8ffc2876`) conté cinc comprovacions: revisió nova, revisió antiga absent, camp documental V2, país/tipus fiscal al JS, i 503 abans de `comprovarSessio.php`. Connectat al workflow `.github/workflows/uc069-confirmation-pure.yml`.

- **PASS 5/5 comprovacions estàtiques directes sobre el codi GitHub** dels fitxers reals, amb SHA de pàgina/JS fixats. **No equival a execució del runner sobre un checkout complet ni a prova de navegador.**
- **PHP runner complet sobre GitHub checkout:** NO EXECUTAT.
- **Navegador/HTTP amb bandera ON**, CDN/cache reals, CSP, HMAC i sessió: AJORNAT.
- **MySQL/locks**, PDF/QR/AEAT, Redsys i SMTP: NO EXECUTAT.
- **CI remot del HEAD:** cap PASS acreditat.

## Relació amb els altres fronts

#852 manté el client HMAC i l'emissor central; #942/#945 l'anàlisi fiscal internacional i les polítiques UC087/128, #871 imports, #856 multireceptor, #1006 sessió PACK. Sense implementar ni absorbir el seu codi aquí. La revisió de cache és **una correcció tècnica de publicació**, no resol sola la integració a `main`, l'acceptació substantiva de tots els canals ni les proves d'entorn.

**UC-069 global PARCIAL / NO-GO**, amb cap flag activat.

## Regressió complementària de consentiment i fingerprint — 17/10/2026

El runner ja existent `intranet/tests/test-uc069-preview-runtime.cjs` s'ha ampliat al commit [`84a7091`](https://github.com/orgmeriemprismacat-del/verifactu/commit/84a70914c69f80212bc0aecd65508c26bea24751). En lloc de fingir que el checkbox sempre és cert, el doble jQuery ara permet posar `fiscalAccepted=false` i comprova que el clic «Genera factura» **no emet cap petició `confirm` sense la casella explícita**. Una altra regressió canvia `billing_document` mentre el preview està pendent i exigeix rebutjar-ne la resposta i no recuperar el fingerprint anterior. La lògica de producció de `intranet/js/alumnes-genera-factura-abans-pagar.js` ja disposava d'aquestes barreres; s'han reforçat les proves existents, sense implementar un segon productor.

**Estat de verificació:** runner JavaScript modificat en branca, pendent d'executar el runner complet en el checkout. Aquestes **dues regressions són preparades, NO es compten com a PASS**, ni acrediten un navegador, HMAC o factura. El workflow de UC069 ja incloïa `node intranet/tests/test-uc069-preview-runtime.cjs`; no s'ha alterat la política fiscal ni s'ha activat l'HTTP gate. `main` manté un registre de decisions diferent del de la PR, pendent de reconciliació autoritzada.
