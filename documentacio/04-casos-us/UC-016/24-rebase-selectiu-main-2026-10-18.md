# UC-016/24 — Reconciliació selectiva de la PR #1099 amb main (18/10/2026)

> **CANDIDATA EN BRANCA · DRAFT · SENSE MERGE · SENSE DESPLEGAMENT.** Aquest tall substitueix parcialment els SHA/baselines antics dels dossiers UC-016/22 i /23, que es conserven com a antecedents. No declara UC-016 acabada.

## SHA i estratègia

- `main` de rebase: `2d5d100555bb26e1e9e84a96ce5d5136bb31c919` (tree `431b6652aded7f5d8eea57815c1fddebeee7170e`).
- `#1099` abans del rebase: `f9b88f86fdf5cf9f4c64dc39f324997f5c9b2e90`, arbre `881d0a0aa24db0dea14b27a7ba7b030830aad63b`.
- Còpia de seguretat immutable de referència: `backup/uc016-pr1099-before-main-sync-20261018-f9b88f86`.
- Candidata: **una confirmació amb parent únic main**, reconstruïda de 160 blobs versionats de #1099 exactes, sense merjar cap PR font ni copiar `original/` o `codi-drive/`. El SHA final es llegeix a la PR #1099.
- Matriu detallada per fitxer (path, SHA blob, mode, origen i classificació): [evidència JSON](../../05-proves-i-evidencies/UC-016/2026-10-18-pr1099-main-rebase-matrix.json).

## Contrast executat

- `main` havia avançat 111 commits i 298 paths des del merge-base anterior; només **10** d'aquests paths coincidien amb els **160** de la PR #1099.
- **9/10** fitxers coincidents tenien blob **exactament idèntic** entre main i la candidata, incloent `RedsysGroupInvoiceService.php`, `RedsysGroupPaymentIntentService.php` i set peces de suport de facturació prèvia/callback.
- L'únic divergent, `sif/config/pay-domain-deployment.json`, és una ampliació additiva: main **963 SIF /124 WEB /673 WEB-runtime**; candidata **968/124/674**, sense cap ruta perduda o duplicada. Les cinc rutes SIF específiques i el helper WEB-runtime de la candidata estan enumerats a l'evidència.
- Els 160 SHA dels fitxers de PR coincideixen amb els objectes blob del seu arbre Git; no hi ha baixa de fitxers, rutes a `original/` o `codi-drive/`, ni pèrdua de modes de Git. **No s'ha fet un merge**.

## Funcionalitat i propietaris — sense duplicar

- GRUP vista/transferència/HTML: #1078 (a #1099 com a adaptació, preservant el nou SELECT determinista i guard de saldos); no recopiada des de main antic.
- PAY origen, POST/scope/callback: #1051. Retorn PACK compartit: #1006. Candidata #1099 conserva la junta reconciliada, no crea una tercera versió.
- Worker, intenció, settlement/replay SIF: codi de main i front #976, no reimplantat aquí.
- Rebut GRUP abans de SMTP: #1017, comprovació de `payment_allocation`; només consumidor canònic.
- Multireceptor: #856 és **barrera de seguretat**, no executor de N F1. No s'ha aprovat ni implementat la variant fiscal completa.
- `LegacyGroupInvoicePayloadBuilder.php` de #872 és **ja byte-idèntic a main** en aquest tall: cap promoció pendent de l'executable monetari. #858 manté la fitxa documental en PR pròpia.

## Regles i estats

DEC-GOV-2026-10-11-01, DEC-FRAC-2026-10-11-01..06, DEC-INT-PACK-GRUP-2026-10-12-01. El model obligatori d'una factura única per IDPAG de #240 és **SUPERAT PER** la regla de cobertura efectiva; un CHARGE real, N assignacions, emissió només quan hi ha descobert, `REVIEW` si no es poden acreditar receptor/fons/temporalitat. Pagador, destinatari fiscal, alumne i responsable són identitats diferenciades.

**DOCUMENTAT:** sí, matriu i SHA revalidats. **IMPLEMENTAT:** candidat reconciliat a PR #1099, NO main. **PROVAT (aquesta revisió):** PASS d'integritat estàtica de paths/blobs/modes i subconjunt manifest. **NO EXECUTAT:** `php -l`, runners PHP/Node natius, builder complet, MySQL8 i dues sessions, HTTP/callback HMAC Redsys TEST, SMTP sink, PDF/QR, AEAT, navegador, entorns WEB-DEV → PAY-DEV i PRE/PROD. FAIL de GitHub Actions amb jobs de zero passos en antecedents no és FAIL de PHP ni PASS de suites.

## Deutes reals i properes comprovacions

Pendents: executor fiscal multireceptor/consentiment immutable i validació fiscal, criteri de fraccionament visible a GRUP, dades i esquemes WEB/SIF, conciliació de fons per inscripció, prova d'atomicitat/replay, errors de proyección WEB després de COMMIT SIF, correus i custòdia, manifests de release al hosting. Tot amb flags OFF, sense dades reals i sense passar per PRE/PROD sense evidències i autorització. **NO-GO de completitud funcional, merge, activació i desplegament.**
