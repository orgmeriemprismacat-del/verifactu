# UC-009 — Revalidació de consolidació i traça Git (20/10/2026)

**Main verificat:** 0e2d556e8c12c67d9f3e128f37069dbf1ea2de54.
**PR candidata:** #1147, branca integration/uc009-consolidacio-selectiva-20261018, HEAD 5602c6ba480de53a1f6b5a2f8f178496a7be5035.
**Estat:** OPEN/DRAFT, NO FUSIONADA a main; 503 intranet intacte, PROD OFF, cap desplegament, cap DDL, cap enviament AEAT.

## Reconciliació amb fonts concurrents

La PR #924 (UC-054) continua OPEN/DRAFT, HEAD c034f93a19641e6efd4a215a75f6943739363d84, amb 20 paths. La candidata UC-009 ja tenia correccions pròpies superposades al front de capçal, HOLD i pressupost d'intents; **no s'han sobreescrit aquests canvis** per copiar-hi cegament #924. El manifest de procedència revisat registra per separat els 73 fitxers font, amb **55 blobs exactes i 18 adaptats**, incloent els deltes compartits amb #924. La resta de PR d'origen (#1026, #995, #979, #975, #877, #922) continuen pendents, no integrades automàticament.

En el tall immediat anterior hi havia deu SHA de fitxers #924 desfasats al manifest i cinc fitxers propis UC-054 no inventariats. S'ha fet correspondre el registre al contingut del HEAD efectiu, amb la procedència actual de la PR propietària, sense tocar lògica fiscal. El verificador PHP read-only s'ha ajustat als recomptes actuals: **73 font = 55 exactes + 18 adaptats**, més 21 fitxers complementaris amb SHA, i un manifest.

## Comprovació estructural real sobre GitHub

- Comparació del diff de la #1147 contra els SHA registrats: **94/94 fitxers pinats coincideixen**; cap ruta inesperada.
- Consulta de l'arbre Git recursiu de la #1147, **sense truncament**: els manifests declaren **968 fitxers SIF, 124 WEB i 676 WEB-runtime**; es constata **0 absències físiques** i **0 interseccions** entre webFiles i webRuntimeFiles.
- No s'han repetit proves PHP/Node de la candidata completa, ni tests MySQL, AEAT TEST, browser, FTP o E2E. Els resultats PASS històrics continuen atribuïts únicament als SHA exactes en què foren executats.

## Estat de desenvolupament i riscos oberts

La clausura de fonts i el registre de procedència estan CODIFICATS EN BRANCA; això no certifica tota la UC-009. Cal verificar l'efecte del pressupost d'intents de #1147 respecte del HEAD propietari #924 abans de qualsevol merge, resoldre el criteri pendent PROP-UC054-QUEUE-HEAD-2026-10-18-01, i revisar els deltes de #723/#732. Les dues entrades HTTP 503 de la intranet i el bloqueig d'enviament de producció continuen intencionadament inactius.

**NO-GO de merge/desplegament** sense conciliació del main actual i autorització. No s'ha modificat original/ ni codi-drive/ ni s'ha enviat cap petició externa.


## Addenda de revalidació 20/10 — nous ports UC-054 sobre la candidata

**Main consultat:** 0e2d556e8c12c67d9f3e128f37069dbf1ea2de54. **HEAD candidat de revalidació:** fa0e6e1084d2fceb163754dd09bfbd75cc960658, parent base de la candidata preservat; OPEN/DRAFT, no merge. Les PR #924/#1026/#995/#979/#975/#877/#922 continuen fonts independents, no promoure en paral·lel.

El 20/10 el HEAD de #1147 havia avançat 37 commits des del tall 020bb83af2dc608cdf0067b6db76b36181487c12. Els ports d'UC-054 incorporaven mètriques fail-closed, parser de llindars únic, guard de configuració abans del worker, recuperació de capçal i pressupost d'intents, nous runners i documentació. **No se n'ha sobrescrit el codi ni s'ha donat per incorporat a main.** S'ha reauditat el diff de la pròpia candidata contra el manifest i corregit únicament el versionat de procedència i el recompte del verificador PHP.

**Procedència vigent:** 73 rutes d'origen, 53 blobs coincidents exactament amb la font propietària i 20 adaptacions/versionats que cal revisar abans de merge; 33 fitxers complementaris versionats. El verificador de manifest ara exigeix aquests nombres. La inspecció GitHub ha comprovat **106/106 SHA pinats coincidents, cap fitxer fora de manifest** (107 fitxers al diff comptant el propi manifest). Les diferències posteriors de #924 romanen explícitament classificades com a adaptacions de la candidata quan no són byte-idèntiques al HEAD propietari, i no com a implementació a main.

**Clausura de publicació revalidada sense executar paquet:** el HEAD candidat declara 968 SIF, 124 WEB, 676 WEB-runtime; arbre Git complet, no truncat, 0 absències en els tres arrays; tots els paths declarats al manifest de main del tall hi són presents. Aquestes són comprovacions estàtiques d'identitat i completitud d'arxius, **no prova PHP/Node/MySQL/AEAT ni qualificació d'entorn**.

**Pendent:** auditar el contracte funcional dels nous guards UC-054 contra el worker sota dades reals de test, resoldre la proposta operativa pendent de ratificació, integració autoritzada i requisits fiscals #723/#732. Les dues entrades intranet mantenen el 503; PROD continua desactivada. No s'ha fet merge, DDL, FTP, canvi de flags, cobrament ni SOAP real.
