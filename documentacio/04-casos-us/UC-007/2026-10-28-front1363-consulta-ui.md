# UC-007 · correcció al front propietari #1363 · 28/10/2026

> **POSTMERGE VIGENT · 28/10/2026:** [DESENVOLUPAMENT COMPLET a main del recorregut intern F01–F07/AL16–AL18 DEV/TEST](2026-10-28-integracio-main.md), integrat per #1395 a `94a80d08f6ea42491c2eeb2452df22e2c1f03a6f` i verificat després de la fusió. **SUPERADA PARCIALMENT PER aquesta addenda** la fotografia anterior de candidata o main pendent. Es conserven els SHA, fragments, procedència i resultats següents; no s'han reexecutat proves en la integració. #444/#1376/#696 i els límits d'entorn/desplegament continuen vigents. La integració és el port selectiu de #1395 amb les composicions actuals de main; no acredita fusió global ni desplegabilitat autònoma de la branca propietària.

## Encàrrec i font

Continuació expressa de la responsable: «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET». EXEC-UC007-COMPLECIO-DESENVOLUPAMENT-2026-10-28-02 concreta el recorregut F01–F07/AL16–AL18 i manté la prohibició de merge/activació. Aquest canvi s'escriu al mateix propietari del JS per evitar una implementació competidora.

Main fixat: `ebc252d5fbe687741405b14262c1feddb821b272`. HEAD propietari anterior: `f6791954ce8ded382a159e2a067692da4cf8bf96`. El JS d'ambdues referències és `bf2bf0c56edf8b5c0dd56fd3dae83f3185a74710`. No es restaura el JS més antic de #945.

## Delta implementat

- Selector legacy envia `asc=1` i conserva 0/1 en ordenar.
- MINIMAL usa els camps ja autoritzats i no fabrica classificació Normal/No quan no la pot determinar.
- Generacions de petició i invalidació de cerca/selecció/detall/resum impedeixen sobrescriptures tardanes; cerca buida invalida la petició anterior.
- Cerca/detall comproven forma i UUID; error, truncament i FEATURE_DISABLED no es converteixen en absència històrica.
- `#/enrollment/<decimal>` connecta el consumidor de Consulta alumne al proxy existent, amb VIEW/MULTIPLE/NO_SIF, sense perdre precisió numèrica.
- Retirat codi mort d'edició/paginació/PDF legacy sense consumidor canònic. Funcions UC005 i descàrrega UC080 preservades.

JS final: `1e76bf117b086e248a9b384dee3f0ea72a2945d1`. Runner canònic nou: `f216b5498c48867495617c4fcf30a62f89285874`.

## Composició i proves

El JS necessita el pin/cachebuster concordants i els cinc modals sense `fade`; aquesta composició es corregeix al propietari #945 i es consolida a [#1395](https://github.com/orgmeriemprismacat-del/verifactu/pull/1395). El nou adaptador de Consulta alumne i el proxy també s'integren en aquell conjunt. No s'han importat aquí les dependències UC049 absents d'aquesta branca antiga, ni es certifica aquesta branca com a release autònom.

**55 PASS / 0 FAIL** del controller complet en Node VM amb jQuery/DOM/AJAX i model de transicions sintètics, sobre el JS final i la pàgina candidata sense fade. Baseline de main: 10 PASS / 45 FAIL; JS corregit amb markup antic: 52 PASS / 3 FAIL. Són variants de defectes/funcionalitat nova, no 45 defectes independents. Node syntax del JS i runner PASS. No és prova del checkout complet d'aquest propietari ni navegador real.

Els blobs de JS i test es porten idèntics a #945/#1395. El rebut de #1395 fixa els commits i l'adaptació de pàgines que preserva la composició més recent de main. SUPERADA PARCIALMENT la qualificació UC007-DEP-02..04 i la frontera UI de DEP-05 com a codi sense implementar; main encara requereix integració autoritzada.

**NO EXECUTAT / AJORNAT:** #444, #1376, #696, bytes de documents, suites globals, HTTP/HMAC, MySQL, navegador i hosting. Commit amb `[skip ci]`; cap workflow modificat ni dispatch. No merge, FTP, deploy, DDL, dades, flags/pins d'entorn ni comunicacions. DEC-GOV-UC-DEV es conserva: la certificació canònica exigeix main, no una PR oberta.
