# UC-001 · Evidència de parser i render Mermaid dels diagrames 52/56/58

**Data d'execució:** 02/11/2026. **Tipus de prova:** execució local d'un **parser i renderitzador Mermaid real** dins de Chromium headless. **Branca de fonts:** `docs/uc-001-auditoria-2026-10-29`; **main vigent contrastat:** `70b0a5a558ba578db980a7b6a59277e11cfc337d`. **Estat:** VALIDAT quant a sintaxi/parser/render local; **no** valida semàntica del SQL final instal·lat, ni render de la UI GitHub, ni E2E funcional.

## 1. Com es va fer la comprovació

1. Es van recuperar directament de GitHub els blocs `~~~mermaid` dels [52 — UML delta](52-uml-delta-main-2026-10-29.md), [56 — ER i estats](56-uml-estats-i-dades-2026-10-29.md) i [58 — arquitectura](58-arquitectura-tecnica-i-operacio-2026-10-29.md), a la branca de la PR #1414.
2. Es van traslladar els nou blocs a un harness Python + Playwright de la sessió. Per comprovar que la transcripció no havia alterat els fragments, es va contrastar **individualment** amb GitHub la llargada en punts de codi Unicode, el nombre de línies i la suma dels punts de codi.
3. El browser de prova va utilitzar **Chromium 144.0.7559.96** i el runtime Mermaid ja empaquetat a l'entorn local (mòdul `mermaid.core-nQedeAL4.js` amb el seu mòdul `default`). Els recursos JavaScript es van servir des del disc del harness per **intercepció explícita de peticions de Playwright**, sense trucades a xarxes externes ni modificar el repo. La versió semàntica concreta del bundle Mermaid no s'ha determinat; registrar-la abans de comparar amb un renderer diferent a CI/GitHub.
4. Per cada bloc es va invocar **`mermaid.parse(code)`**, després **`mermaid.render(id,code)`**, i es va verificar que tornava un string SVG amb etiqueta `<svg`. Cap crida va llançar excepció i `pageerror` va quedar buit.
5. Es van obtenir nou SVG locals com a evidència efímera de la sessió, **no** fitxers del repositori i no lliurables de release. No s'ha inspeccionat manualment la fidelitat visual o llegibilitat a tots els breakpoints; la prova acredita *render que acaba*, no UX final.

## 2. Matriu d'execució

Les columnes `caràcters` i `línies` i la suma de punts de codi s'han comprovat per separat amb els fragments obtinguts de la branca a GitHub; cada tripleta va coincidir. SHA-256 SVG s'exposa com a prefix de 16 hexadecimals, d'utilitat **només per identificar aquesta execució local**; els SVG poden variar amb motor/tema/ID, i no formen part del hash fiscal ni de l'artefacte jurídic.

| ID | Diagrama | Caràcters | Línies | Suma Unicode | Parser | Render SVG | SHA-256 prefix SVG |
|---|---|---:|---:|---:|---|---|---|
| D52.0 | Flux actors i UC | 629 | 14 | 46444 | PASS | PASS | `97c3513c0a6cedd5` |
| D52.1 | Seqüència HMAC/UC086/commit/workers | 2419 | 56 | 189164 | PASS | PASS | `f6730009186f9c91` |
| D52.2 | Guard i consulta INTRANET | 796 | 16 | 67060 | PASS | PASS | `536935a154065376` |
| D52.3 | ER delta focal | 962 | 35 | 69624 | PASS | PASS | `ba1aebe7ef3a95e0` |
| D56.0 | ER físic ampliat | 2723 | 94 | 199512 | PASS | PASS | `8dca104b4743a450` |
| D56.1 | Contenció / retry | 825 | 23 | 64159 | PASS | PASS | `0cc426ac49382c05` |
| D56.2 | Estat del comandament | 916 | 18 | 77023 | PASS | PASS | `494b1422eedd9645` |
| D56.3 | Estat del treball PDF | 533 | 13 | 41137 | PASS | PASS | `916ed3140a2cc598` |
| D58.0 | Frontera de transaccions | 629 | 14 | 49631 | PASS | PASS | `88d6dfe90c4b8f87` |

**Resultat global:** **9 de 9 parser PASS; 9 de 9 render SVG PASS; 0 excepcions de parse/render; 0 `pageerror`.** No s'ha mesurat qualitat d'imatge ni accessibilitat.

## 3. Fonts exactes i abast reproduïble

| Document GitHub | Blob SHA de l'arxiu utilitzat | Blocs comprovats |
|---|---|---|
| [52](52-uml-delta-main-2026-10-29.md) | `4d39155956fd79bc6196defd1817ed8f8b956359` | 4 |
| [56](56-uml-estats-i-dades-2026-10-29.md) | `c5a4233cb5c238f93f7e83bd5bc460bb3d537359` | 4 |
| [58](58-arquitectura-tecnica-i-operacio-2026-10-29.md) | `2eb7189b7e9eb8b34202978f57b3bd6384628986` | 1 |

Els checks de caràcters/línies/suma són un **fingerprint simple de concordança** entre la còpia al harness i els fragments llegits a GitHub; no constitueixen un hash criptogràfic dels blocs. La identificació criptogràfica de les fonts versionades és el **Git blob SHA** indicat a la taula anterior. Aquesta prova és reproduïble recuperant aquells tres blobs, passant-ne els blocs per un runtime Mermaid amb suport `parse` i `render`, i comprovant que no es generen errors.

## 4. Gates i limitacions residuals

- **GATE MERMAID SINTAXI/RENDER LOCAL: PASS** per als nou blocs en les revisions de fitxer indicades. Això **supera** la nota històrica de [60](60-validacio-estatica-i-gates-documentals-2026-10-29.md) que deia «NO RENDERITZAT» el 29/10; aquell informe es preserva com a fotografia temporal.
- **Revisió visual/semàntica: PARCIAL.** Les cardinalitats i FK ja contrastades a [59](59-bd-migracions-i-traçabilitat-2026-10-29.md) continuen pendents de contrast amb totes les migracions instal·lades, no sols amb el DDL versionat conegut.
- **Render a GitHub/versió pinada a CI: PENDENT.** Un motor diferent pot mostrar diferències de layout o de compatibilitat; el render actual no fa una prova del pipeline CI.
- **QA funcional, HTTP/MySQL/AEAT/PDF real: NO EXECUTAT** en aquesta acció. Cap afirmació de factura emesa ni de PRE/PROD.
- **Merge PR #1414: NO REALITZAT.** El tancament documental ha d'incorporar els altres pendents descrits a [62](62-revalidacio-main-2026-11-02.md), però no mantindrà falsament obert el gate de parser/render local superat.
