# UC-001 · Lot 14 — prerequisits de navegador i contracte de recursos carregats

**Data:** 10/10/2026. **Base:** `main@d41b9c4d0f69c718de6d45c09cde78f869fa9090`.
**Àmbit:** pàgina UC-001 preparada, gate fail-closed i proves. **NO-GO de desplegament / cap flag activat.**

## 1. Defecte concret detectat

El lot 13 verificava **25** fitxers per a la consulta o **27** per a consulta amb rectificació UC-005, incloent-hi els AJAX de factures, el JS fiscal i els dos tombstones HTTP 410.

Però la mateixa `intranet/alumnes-factura.php` carrega un altre script local (`/js/general.js`) i **sis CSS locals**, mentre `intranet/js/alumnes-factura.js` fa una petició inicial imprescindible `url: path + "mostrarMain.php"` (amb `path = window.location.origin + "/ajax/"`). Aquests **vuit recursos reals** no figuraven al gate. La pàgina podia donar `ready_for_authenticated_runtime=true` sense poder construir la interfície; no és correcte confondre prerequisits d'API amb prerequisits complets del navegador.

## 2. Correcció executable

Ampliat **només l'inventari** de `intranet/Uc001InvoicePageCutoverGate.php`:

| Origen directe verificat | Fitxer nou obligatori |
|---|---|
| `intranet/js/alumnes-factura.js` — `path + "mostrarMain.php"` | `ajax/mostrarMain.php` |
| `intranet/alumnes-factura.php` — `src="/js/general.js?...` | `js/general.js` |
| `intranet/alumnes-factura.php` — sis `href` locals | `css/general.min.css`, `css/forms.min.css`, `css/table.css`, `css/alerts.min.css`, `css/modals.min.css`, `css/alumnes-factura.css` |

El gate continua exigint fitxers **no buits i llegibles** i conserva els **tres pins de SHA** originals: JS staged i els dos endpoints 410. No es promouen versions no auditades de `original/` ni de `codi-drive/`.

Nou recompte estàtic: **33 fitxers necessaris en mode consulta UC-007, 35 amb UC-005 habilitada** (increment de vuit en cada mode). El contrast de l'arbre GitHub a la base del lot dóna **9/33 presents i 24 absents** en mode consulta; és recompte d'existència, no certificació funcional dels nou existents. Els vuit recursos afegits no són presents a `intranet/`.

## 3. Proves i evidència real

- `intranet/tests/test-uc001-invoice-page-cutover.php`: actualitzats recomptes 33/35 i vuit asserts de nous recursos obligatoris. Ja era al runner; no s'ha duplicat.
- Nou `intranet/tests/test-uc001-page-browser-assets.php`: verifica que **les vuit rutes estan referenciades** literalment a la pàgina o al JS staged, que el gate les declara necessàries, que un fitxer no buit deixa d'aparèixer a `missing_files` i que el mateix fitxer buit torna a quedar bloquejat. Prova `safe_to_deploy=false` i mode consulta UC-005 OFF. Incorporat al runner UC-001.

**Execució local PHP 8.4.24:** fitxer de prova `test-uc001-page-browser-assets.php` SHA Git `11600d85c9be86f8f3f23fd0c00655a25a54c0d0` i gate `aa2ed417e1741d227d4de694713d53efff71b366` han coincidit byte a byte amb els blobs a GitHub; `php -l` PASS i **35/35 PASS** a una fixture local que inclou la **pàgina PHP autèntica** i un fragment JS de prova per a `mostrarMain.php`. El mateix fragment està comprovat en el **JS real a GitHub** (`intranet/js/alumnes-factura.js` blob `38787edc91fa63657fc6f551d97f86b452448188`). Cal repetir el test amb el JS complet en un checkout íntegre abans de la certificació del lot.

**No s'ha executat** el runner canònic complet ni s'ha fet petició HTTP del navegador real, sessió amb BD, SIF, AEAT, PREPROD, JavaScript/DOM d'inicialització, CDN o rollback. L'existència de CSS/JS no prova que les seves dependències transitives o subrecursos siguin complets. Els recursos CDN externs no es comproven amb `is_file`; han de tenir controls d'entorn i de seguretat propis.

## 4. UML — bootstrap de la pàgina

```mermaid
sequenceDiagram
    autonumber
    actor O as Operador autoritzat
    participant P as UC-001 alumnes-factura.php
    participant G as Gate 33/35 fitxers
    participant B as Navegador
    participant M as AJAX mostrarMain.php
    participant S as UC-007 consulta factures
    O->>P: GET pàgina
    P->>G: Flags + SHA + 33/35 arxius
    alt Falten CSS/JS o mostrarMain
        G-->>P: NO_GO_INCOMPLETE_PAGE
        P-->>O: 503 JSON sense HTML, token ni sessió
    else Tots presents i accés verificat (pendent E2E)
        P-->>B: HTML + scripts i CSS
        B->>M: GET /ajax/mostrarMain.php
        M-->>B: Contingut inicial de pantalla
        B->>S: POST cerca/vista UC-007
        S-->>B: Resposta autenticada (pendent E2E)
    end
```

## 5. Decisions i pendents

- **PR #417 UC-007** continua en **draft** i declara explícitament **NO MERGE**; depèn de la PR draft #409 de sessió/HMAC. No s'ha fusionat ni copiat material seu a la UC-001.
- La UC-001 no incorpora endpoints del servei read-only, ni reescriu `Intranet.php`, ni promou codi històric sense la política d'autenticació revisada. No s'han modificat `original/`, `codi-drive/`, `sif/`, `intranet/ajax/`, `intranet/js/` ni la pàgina PHP.
- Prioritats de cutover: habilitació controlada de l'inventari real, sessió/HMAC UC-007, modals històrics només lectura, CSP/subrecursos CDN, regressió DOM/JS, permisos de facturació i documents, rectificació UC-005/074, MySQL 8, concurrència, factures històriques, retorns UC-006, PREPROD i rollback segur.
- **NO-GO de release:** `ready_for_authenticated_runtime` és només una precondició estàtica; `safe_to_deploy` continua sempre `false`. Queden pendents 24 fitxers del canal de consulta, l'E2E, l'entorn i l'autorització.

Seguiment global: [issue #294](https://github.com/orgmeriemprismacat-del/verifactu/issues/294).
