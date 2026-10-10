# UC-001 · Lot 10 — JavaScript de factura candidat sense anul·lació llegada

**Data:** 10/10/2026. **Base:** `main@74eb7b3b3c063623ef2f48cc8b5552e3d1025d6a`.
**Branca:** `fix/uc-001-staged-js-remove-legacy-cancel-2026-10-10`. **Classificació:** canvi funcional preparat a `intranet/js/` i verificació de diff exacta; **NO DESPLEGAR NI ACTIVAR LA PÀGINA** sense proves i acceptació UC-005/UC-007.

## Procedència i quatre estats

| Estat | Evidència |
|---|---|
| ORIGINAL | `original/intranet/js/alumnes-factura.js` `4bbe64ccd7434c8aa907d04cb26c8a096be58422`: edició directa :378, anul·lació :558 i event click modal :300. Font immutable. |
| ACTUAL producció | **No verificat**. Sense manifest dels JS/PHP realment servits, resposta HTTP de producció o proves amb sessió real. |
| DESENVOLUPAT de contrast | `codi-drive/intranet-actual/js/alumnes-factura.js` blob `967395873d063b2b6564c331878c4b9e6a7a02bf`, 1.266 línies: modal antic línia 1029, POST `anularFactura_Factures.php` :1053, missatge «Factura anul·lada!» :1067, via UC-005 `sifRectificarFactura.php` :37, cerca UC-007 i consulta històrica. |
| FINAL candidat lot 10 | **Nou** `intranet/js/alumnes-factura.js` blob `38787edc91fa63657fc6f551d97f86b452448188`, 1.169 línies. Còpia del desenvolupament amb una única alteració funcional: retirat tot el bloc de 100 línies que comença per `function mostrarModalAnulaFactura( id ) {` i acaba just abans de `function mostrarModalPrevisualitzaFactura( id ) {`. Afegides dues línies de comentari més separació. Resta del fitxer byte-idèntica al desenvolupament. |

**IMPORTANT:** crear el JS complet de staging és necessari per preservar el context de la pàgina i els fluxos UC-005/007, però **no s'ha promocionat la pàgina** `alumnes-factura.php`, cap altre controlador ni cap client de sessió, i `intranet/js/` encara no és un frontend desplegable. No s'ha modificat `codi-drive/`.

## Canvi funcional exactament delimitat

- S'elimina la definició global `mostrarModalAnulaFactura` i tota la crida AJAX POST a `anularFactura_Factures.php`, incloent-hi l'antic missatge d'èxit per HTML 2xx. No es canvia cap altre controlador ni la lògica fiscal.
- Les accions de consulta `mostrarModalConsultaInformacio`, `mostrarModalPrevisualitzaFactura`, cerca UC-007 i document/descarrega es conserven literalment.
- La funció d'API UC-005 `uc005RectificationRequest`, la ruta `sifRectificarFactura.php`, la capçalera `X-CSRF-Token`, els wrappers de preview/confirm i l'expectativa `expected_fingerprint` es conserven sense modificacions. **Que siguin presents no demostra que estiguin operatius ni que el rol sigui vàlid.**
- Els helpers genèrics d'edició `editarApartat`/`cancelEditarApartat` continuen textualment al fitxer; les crides directes de mutació fiscal ja no hi apareixen i la consulta de factura amagava botons al candidat, però cal provar que cap template/JS alternatiu reactivi l'edició. No afirmar encara «UI 100% read-only».
- Els endpoints de pagament UC-002, retorn UC-006 i el codi SIF no s'han tocat.
- Els dos endpoints **410** del lot 8 continuen inerts a `intranet/ajax/alumnes/`. No s'ha canviat cap URL de producció.

## Gate executable de procedència i regressió

1. `intranet/tests/Uc001StagedInvoiceJsAudit.php`: auditor pur `inspect(developed,staged)`, lliga el baseline a SHA `9673958...`, exigeix un únic bloc de cancel·lació delimitat per dos mètodes, compara els bytes de tot el fitxer resultant amb la transformació autoritzada, detecta el ressorgiment d'endpoints/modals/fals èxit i verifica els marcadors de UC-005/007.
2. `intranet/tests/test-uc001-staged-invoice-js.php`: **25 regressions** de fixtures (positives i adversàries: drift, canvi fora del bloc, desaparició UC-005/007/CSRF, duplicació de delimitadors, fonts malformades i reaparició de la mutació). Inclòs al runner canònic UC-001; no s'inclou el gate de release en la suite verda.
3. `intranet/tests/check-uc001-staged-invoice-js.php`: executa l'auditor sobre els dos JS **reals del checkout complet** i imprimeix JSON (sha/blocks/estat); exit **2** si troba bloquejos, **3** si està estàticament net o falten fonts. **Mai 0**, perquè la comparació exacta no prova el deploy.

```bash
php intranet/tests/test-uc001-staged-invoice-js.php
php intranet/tests/check-uc001-staged-invoice-js.php  # Intencionadament exit 2/3, NO_GO
bash intranet/tests/run-uc001-boundary.sh
node --check intranet/js/alumnes-factura.js       # Pendent en checkout amb JS complet
```

### Evidències contrastades

- Auditor PHP blob `676523451da896931465dfae0ad922ab0549bca0` i test PHP `c2240025c0c8b837a1c974e28a9fbe442902d7b0`: còpies locals **byte-idèntiques** als blobs GitHub i `php -l` correcte. **25/25 PASS local** amb PHP 8.4.24.
- Comparació dels continguts GitHub originals i staged, duta a terme sense modificar fonts: **exactament una regió eliminada**, 100 línies, tot el prefix i sufix idèntics; SHA nou `38787ed...`; cap `anularFactura_Factures.php`, `guardarDadesFactura_Factures.php`, `mostrarModalAnulaFactura` ni «Factura anul·lada!» al JS staged.
- Encara **no** s'han executat sobre un checkout complet `check-uc001-staged-invoice-js.php` (font real), `node --check` de 41 KB JS, suite HTML/JS de navegadors, UC-005/007 E2E, MySQL/SIF/PREPROD o desplegament. PHP fixtures no acrediten la semàntica del navegador.
- L'auditor del **lot 9** encara consulta explícitament el JS de `codi-drive/` i continuarà observant tres bloquejos **històrics del desenvolupament**. Això és correcte: no substituir la font d'auditoria de procedència ni confondre aquest informe amb la comprovació del nou JS staged.

## Diagrames ACTUAL desenvolupat i FINAL candidat

```mermaid
sequenceDiagram
    autonumber
    actor Operador
    participant UI as JS desenvolupat / codi-drive
    participant Modal as Modal anul·lació llegat
    participant AJAX as anularFactura_Factures.php
    participant Writer as Intranet::anularFactura
    Operador->>UI: Activa un control residual (si accessible)
    UI->>Modal: GET mostrarModalAnulaFactura
    Modal-->>UI: Formulari
    UI->>AJAX: POST anul·lació
    AJAX->>Writer: Escriptures legacy
    Writer-->>UI: HTML/OK (sense comprovant fiscal SIF)
```

```mermaid
sequenceDiagram
    autonumber
    actor Operador
    participant UI as JS staged intranet/js
    participant SIF as UC-005 rectification API
    participant Read as UC-007 consulta
    participant Old as Tombstone 410 (lot 8)
    Operador->>UI: Consulta factura
    UI->>Read: Cerca/vista autoritzada (per provar)
    Read-->>UI: Resultat de lectura
    Note over UI,Old: No existeix el mètode JS de cancel·lació directa
    alt Flux UC-005 habilitat i validat en el futur
        Operador->>UI: Rectificació (flux a integrar)
        UI->>SIF: Preview + confirm, CSRF i fingerprint
        SIF-->>UI: Resultat/estat fiscal (pendent E2E)
    else Crida antiga des d'altres scripts
        Operador->>Old: Intent mutador antic
        Old-->>Operador: 410 i sense mutació
    end
```

## Gates pendents abans de promoure el canal

- UC-005/UC-074: validar realment pantalla, permisos, habilitació de flag/CSRF, preview+confirm i traça fiscal sense replays, E2E amb MySQL 8 / SIF.
- UC-007: consulta de factures històriques, paginació, permisos, documents i modals de lectura; verificar que les funcions restants que llegeixen UI no invoquen accions d'escriptura per altres vies.
- Repassar scripts minificats i alternatius, helpers globals i controls HTML `editarApartat`; inventariar els scripts que la intranet real carrega.
- Factures històriques no governades pel SIF: definir tractament fiscal vàlid i reemborsament econòmic reconciliat.
- Provar `node --check` real, peticions HTTP 410, funcions de cerca/consulta, rol/CSRF i errors, navegador, concurrència, documents/AEAT, PREPROD i rollback.
- **No promoure `alumnes-factura.php` ni aquest JS a un servidor només perquè el test de diff passi.** Integració incompleta, deploy NO-GO. `original/` i `codi-drive/` sempre immutables.

Seguiment global: [issue #294](https://github.com/orgmeriemprismacat-del/verifactu/issues/294).
