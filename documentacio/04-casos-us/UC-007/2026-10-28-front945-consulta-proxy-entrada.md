# UC-007 · correcció al front propietari #945 · 28/10/2026

> **POSTMERGE VIGENT · 28/10/2026:** [DESENVOLUPAMENT COMPLET a main del recorregut intern F01–F07/AL16–AL18 DEV/TEST](2026-10-28-integracio-main.md), integrat per #1395 a `94a80d08f6ea42491c2eeb2452df22e2c1f03a6f` i verificat després de la fusió. **SUPERADA PARCIALMENT PER aquesta addenda** la fotografia anterior de candidata o main pendent. Es conserven els SHA, fragments, procedència i resultats següents; no s'han reexecutat proves en la integració. #444/#1376/#696 i els límits d'entorn/desplegament continuen vigents. La integració és el port selectiu de #1395 amb les composicions actuals de main; no acredita fusió global ni desplegabilitat autònoma de la branca propietària.

## Encàrrec, propietat i base

Ordre expressa: «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET». EXEC-UC007-COMPLECIO-DESENVOLUPAMENT-2026-10-28-02 manté l'abast intern DEV/TEST F01–F07/AL16–AL18 i totes les prohibicions operatives. Aquesta correcció s'aplica al front que ja porta proxy, lector històric, pàgines i gate.

HEAD anterior #945: `28d16608e508342d23bc4d0dc3f2c8a7923bc52f`. Es preserven els deltes UC128 i la resta de la branca. Main contrastat `ebc252d5fbe687741405b14262c1feddb821b272`; conjunt de consolidació: [#1395](https://github.com/orgmeriemprismacat-del/verifactu/pull/1395). JS i prova UI provenen del canvi publicat al propietari [#1363, commit fc04443264992d7aaaec2e2e81d02dee2edc1d90](https://github.com/orgmeriemprismacat-del/verifactu/commit/fc04443264992d7aaaec2e2e81d02dee2edc1d90), amb blobs idèntics.

## Canvis del front

- Proxy: ID de matrícula validat abans de cast i envelope view lligat a l'UUID demanat; errors 4xx/5xx no es marquen com VIEW.
- Històric: documents disponibles només READY/ARCHIVED; CREATED no és byte servible.
- Entrada acotada de Consulta alumne: Tag/JS independents d'UC116 cap a la ruta canònica per matrícula; relectura de l'ID en cada click de modal.
- Gate: pin JS `1e76bf117b086e248a9b384dee3f0ea72a2945d1`, inventari transitiu IntranetProva/LegacyConnexioWeb, 46 dependències o 48 amb UC005.
- Pàgines: mateix delta UC007 de pin/cachebuster, cinc modals sense fade i Tag d'entrada. Les composicions antigues del propietari es conserven; no s'hi importen helpers UC049/UC002 que aquesta branca no té.
- Dos tests antics de recompte adaptats i nova regressió documental preparats, sense executar.
- Port byte-idèntic del JS/controller i runner UI de #1363; no es restaura el JS antic d'aquesta branca.

La [matriu de composició](../../05-proves-i-evidencies/UC-007/2026-10-28-complecio/owner-page-composition.json) acredita que invertir el delta recupera els dos baselines #945 exactes, i aplicar-lo als baselines main recupera les pàgines candidates sense perdre UC049/UC002/UC087. **Les dues pàgines completes no tenen el mateix blob entre contextos**, però sí el mateix delta UC007. La resta de peces compartides es porta amb blobs idèntics.

| Pàgina | Blob preparat a #945 | Blob de consolidació sobre main |
|---|---|---|
| Factura | `8b128aa5f53fe5752e72ce1c666bcbf498b28203` | `a50039169448553325c18afea0ec7200aa9f04e3` |
| Consulta alumne | `3d8b6a0782f4f2ce95be89b1bb3f1220285c6057` | `fd033b579c1a1fb6aa84d186c7787a1341d156fb` |

## Proves i límits

Proxy: **68 PASS/0 FAIL** amb endpoint real i auth/client/input sintètics; baseline 46/22. Entrada: **19 PHP +25 Node PASS**. UI del conjunt: **55 PASS/0 FAIL** amb DOM/jQuery/AJAX i transicions sintètics. La correcció es prova sobre blobs exactes, no s'atribueix al checkout complet d'aquest propietari. Les dues variants de pàgina propietària tenen 2 lints PHP PASS i comparació inversa; no execució de sessió, SQL o render real.

El preflight local i l'exemple INI nous es consoliden només a #1395, on hi ha la composició UC049 actual de main; no es força aquesta dependència a la branca antiga. La candidata és el conjunt revisat, no aquesta branca autònoma.

**NO EXECUTAT / AJORNAT:** lector/regressió documental i lint, dos tests antics de comptatge i lint, suites #444/#1376, crash #696, BD/HTTP/HMAC/navegador/hosting i comunicacions. Commit amb `[skip ci]`. No merge, FTP, deploy, DDL, dades ni flags/pins d'entorn.

SUPERADA PARCIALMENT la qualificació dels defectes UC007 com a codi absent als fronts. **Main encara pendent d'integració autoritzada** segons DEC-GOV-UC-DEV; cap qualificació formal de cas canònic complet per una PR oberta.
