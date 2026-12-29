# DEC-UC004-RESUM-DIAGNOSTIC-JSON-2026-12-29-01

**Aprovació:** instrucció expressa de Meriem del 29/12/2026, FAC-009/FAC-037 (UC004), simplificar el resum i corregir l'emissió. Mode transitori, cap flag activat. Complementa DEC-UC004-REVIEW-TABS-CONFLICT-2026-12-28-01 i DEC-UC004-RESULTAT-CORREU-COBRAMENT-2026-12-29-01.

## Decisió i evidència

- Resum del pas de previsualització: sense títols visibles de les dues columnes; a l'esquerra dades fiscals, a la dreta només factura electrònica, inscripcions i correu de contacte. L'etiqueta del correu es simplifica; es conserva la indicació quan el contacte és declarat només per aquesta factura. Els títols accessibles no es mostren. Sense recompte tècnic de línies ni duplicació del règim IVA; es preserven imports, totals, exempció i el PDF fiscal original. No es modifica el contracte ni la font fiscal.
- DEV: refs 8147b0643a97af2e i 4488338db50da859, HTTP 500 UC004_CONFIRM_UNAVAILABLE, JsonException SQLSTATE NONE, després de preview V7 QUALIFIED_V7 amb tres inscripcions i una línia. Meriem informa d'una altra selecció també afectada, sense IDs. No hi ha origen exacte ni codi d'error JSON al log anterior, ni prova del resultat fiscal d'aquests intents.
- Diagnòstic d'excepcions: registrar només fitxer/linia, codi JSON simbòlic i operació encode/decode/unknown, cercant també excepcions encadenades. Si falla la recuperació exacta després de confirmar, conservar el diagnòstic original amb la mateixa referència. No registrar arguments, continguts JSON, dades fiscals, missatges crus o secrets; el contracte HTTP extern i els checks d'emissió/recuperació es mantenen.
- Alternatives descartades: substituir UTF-8 o JSON invàlid silenciosament, ignorar controls, tornar a emetre sense conciliació, ni inferir la causa del 500. No és una correcció acreditada del 500: el lloc concret de fallada i el resultat fiscal resten pendents de DEV.

## Estat i traçabilitat

IMPLEMENTAT: JS/CSS de previsualització i diagnòstic PAY. PROVAT localment: 41/41 Node UC004 (inclou dues proves del resum), 8/8 proves PHP de diagnòstic, regressions PHP invoice-presentation, initial-issue i group-recipient-scoped-reuse SQLite, lints PHP. Execució PHP WASM i SQLite aïllat; no HTTP/MySQL DEV amb aquesta revisió, ni emissió/cobrament/correu. No s'ha activat cap flag, ni canviat SQL, grants, secrets o dades. Causa i resolució del 500 NO VERIFICADES. Vegeu [runbook](../../documentacio/07-operacio-i-desplegaments/UC004-DEMO-DEV-2026-12-29.md). No tornar a confirmar fins a localitzar/descartar factura existent de l'intent afectat; A2026/2964 era una emissió anterior i no acredita els intents nous.
