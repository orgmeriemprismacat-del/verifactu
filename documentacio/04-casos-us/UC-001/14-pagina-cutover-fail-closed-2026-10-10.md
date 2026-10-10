# UC-001 · Lot 11 — pàgina candidata amb preflight fail-closed i frontera UC-005/UC-007

**Data:** 10/10/2026. **Base:** `main@c2688107b515170f114ddc22e0e0f49d0840cea3`.
**Estat:** codi staged per a `intranet/alumnes-factura.php`, comprovador de dependències, proves i smoke de bloqueig. **NO-GO de publicació, desplegament i validació funcional**.

## 1. Quatre estats de la UC

| Estat | Evidència |
|---|---|
| ORIGINAL | `original/intranet/alumnes-factura.php` SHA `ce505f9bf1e61ae46cac804a5a69fdbe8d18e5c9`, i `original/intranet/js/alumnes-factura.js` `4bbe64ccd7434c8aa907d04cb26c8a096be58422`; GET mutador en JS, sense la frontera SIF final. Original immutable. |
| ACTUAL PROD | **No verificat**: no hi ha certificat de quins assets serveix `intranet.prisma.cat`, permisos del servidor, sessió i scripts minificats; ni `original/` ni `codi-drive/` són prova de producció actual. |
| DESENVOLUPAT | `codi-drive/intranet-actual/alumnes-factura.php` blob `46c272b09ac4a0cd288e5c31d1dcf4ae208fa4cc`: script JS, shell HTML, inicialització de token UC-005 quan flag habilitada. **No prova autorització de lectura ni permís UC-005 abans de mostrar token.** `SifRectificationAccess.php` `cf6b4c0f5849d7009f7935a0b345680249dd8ce9`; `LegacyInvoiceReadContext.php` `9aa7ac23ae848ec992e417392b457e4f33f58067` encara viuen a `codi-drive/`. |
| FINAL candidat (lot 11) | Nou `intranet/alumnes-factura.php` i `intranet/Uc001InvoicePageCutoverGate.php`. Per defecte **503 JSON** sense carregar sessió/HTML/JS/token. Amb flags i fitxers estrictament complets, valida actor de consulta i rol d'edició UC-005; només llavors emet HTML amb el JS staged del lot 10. **No és una ruta operativa encara.** |

## 2. Inventari complet del JavaScript i dependències obligatòries

`intranet/js/alumnes-factura.js` (blob `38787edc91fa63657fc6f551d97f86b452448188`) fa servir literalment aquests nou endpoints, actualment **tots absents** de la carpeta `intranet/ajax/alumnes/`:

1. `sifRectificarFactura.php` (UC-005, preview/confirm i CSRF)
2. `sifFactures.php` (UC-007, cerca/vista)
3. `consultaUsuarisFacturaRelacionada.php`
4. `sifDocument.php` (documents SIF)
5. `mostrarTaulaUsuaris2.php`
6. `mostrarTotesFacturesUsuari_Factures.php`
7. `mostraModalConsultaInformacio_Factures.php`
8. `mostraModalPrevFactura_Factures.php`
9. `descarregaFactura.php`

**Contrast de l'arbre `main` en aquest lot:** **8/26** fitxers de la porta estan presents i **18/26** falten. Les 18 mancances són els **9 endpoints AJAX** anteriors, més `LegacyInvoiceReadContext.php`, `SifInternalDocumentClient.php`, `SifRectificationAccess.php`, `Intranet.php`, `ConnexioIntranet.php`, `ConnexioWeb.php`, `Text.php`, `inc/comprovarSessio.php` i `inc/missatgesError.php`. Aquesta enumeració és d'existència de fitxers, no de funcionament dels vuit presents.

A banda, calen `LegacyInvoiceReadContext.php`, `SifRectificationAccess.php`, `SifInternalDocumentClient.php`, `Intranet.php`, connexions i `inc/comprovarSessio.php` (entre altres). Els components centrals encara **no s'han promocionat**; no els duplicarem des d'aquesta UC sense auditar-los conjuntament amb UC-005/007. Els dos AJAX de mutació retirada de #371 (HTTP 410) sí que són presents a `intranet/`.

## 3. Comportament implementat i condicions d'accés

`Uc001InvoicePageCutoverGate::inspect($root,$settings)` comprova de manera estricta:

- `SIF_UC001_INVOICE_PAGE_ENABLED=1`
- `SIF_UC007_QUERY_ENABLED=1`
- `SIF_UC005_RECTIFICATION_UI_ENABLED=1`
- `SIF_UC001_APPROVED_JS_BLOB=38787edc91fa63657fc6f551d97f86b452448188`
- **26 fitxers necessaris** no buits i llegibles: PHP de bootstrap/context/rols, nou JS, els nou endpoints read/UC-005, dos endpoints 410 i serveis.
- **Tres pins Git blob obligatoris**: JS de la PR #406, `guardarDadesFactura_Factures.php` 410 de #371 i `anularFactura_Factures.php` 410 de #371. Qualsevol drift és NO-GO.

`ready_for_authenticated_runtime` no equival a `safe_to_deploy` (sempre **false** al report). No es fan peticions SIF des del preflight i no s'autoritza cap transacció fiscal amb aquesta comprovació.

Per defecte, la nova pàgina retorna HTTP **503** amb `error_code=UC001_INVOICE_PAGE_CUTOVER_NOT_READY`, `ok=false`, `mutation_performed=false`, cap HTML, token, actor o dada de sessió.

Només si tota la porta estàtica passa:
- `LegacyInvoiceReadContext::open('/alumnes/factura/')` valida sessió i permisos de lectura UC-007.
- `SifRectificationAccess::resolve($user,$intranet)` valida separadament l'actor i el permís d'edició UC-005; **no** es dona token a un actor només lector.
- `SifRectificationAccess::csrfToken()` genera token quan els permisos són vàlids, i la sortida HTML configura `window.sifUc005RectificationConfig` amb `JSON_HEX_*`.
- Fallada d'autenticació retorna 401 o 403; fallada de dependències/runtime retorna 503 genèric, mai dades internes.
- El JS que es carrega inclou el SHA de versió exacta a la query per evitar memòria cau incompatible; no activa els mutadors retirats.

La pàgina copia l'estructura bàsica de consulta del candidat, però canvia explícitament la frontera d'autorització i la política de flags. **No promet equivalència d'estils, scripts globals, funcionalitat UI o targetes de consulta fins tests reals.**

## 4. Proves disponibles i interpretació

```bash
php intranet/tests/test-uc001-invoice-page-cutover.php
bash intranet/tests/run-uc001-invoice-page-disabled.sh
php intranet/tests/check-uc001-invoice-page-cutover.php  # Exit 2 si incomplet; 3 encara que complet. Mai 0.
bash intranet/tests/run-uc001-boundary.sh
```

- Test unitari amb directori temporal que recorre flags absent/incorrectes, pin SHA correcte/incorrecte, fitxers buits, assets alterats i estat `ready_for_authenticated_runtime` (només estàtic). Aquest test ha estat **escrit, però encara no executat end-to-end en un checkout complet amb tots els assets originals**.
- Test smoke de pàgina desactivada per GET/POST/PUT: **3/3 PASS locals PHP 8.4.24** amb còpies exactes (hash blob Git igual al de GitHub), 503/no HTML/no CSRF/no mutació. `php -l` de pàgina i gate PASS.
- El gate llegit sobre una carpeta local sense dependències mostra `NO_GO_INCOMPLETE_PAGE`, 26 manques a la carpeta de prova buida; això **no** és el recompte del `main` complet. A `main` hi ha alguns helpers, JS i tombstones, però els nou endpoints i múltiples dependències principals falten.
- No s'han executat encara: test unitari complet amb fixture d'assets reals, HTTP servidor, navegador, proveïdor SIF real, MySQL 8, CSRF amb sessions autoritzades/no autoritzades, concurrència, PREPROD, AEAT o desplegament. CI remota històrica sense runner efectiu no és prova.

## 5. Diagrames ACTUAL i FINAL

```mermaid
sequenceDiagram
    autonumber
    actor Operador
    participant Page as Pàgina candidata
    participant JS as JS candidat
    participant AJAX as Endpoints UC-005/007 (no promocionats)
    Operador->>Page: GET alumnes-factura
    Page-->>Operador: HTML i JS desenvolupats
    JS->>AJAX: Cerca, document o rectificació
    AJAX-->>JS: Error/ruta absent en intranet actual
    Note over Page,AJAX: És només codi de desenvolupament, no producció verificada
```

```mermaid
sequenceDiagram
    autonumber
    actor Operador
    participant Page as Nou alumnes-factura.php
    participant Gate as Uc001InvoicePageCutoverGate
    participant Session as LegacyInvoiceReadContext
    participant Auth as SifRectificationAccess
    participant UI as JS staged UC-001
    Operador->>Page: GET/POST
    Page->>Gate: flags + 26 fitxers + 3 blob SHAs
    alt Incomplet o flag desactivat
        Gate-->>Page: NO_GO
        Page-->>Operador: 503 JSON sense token ni HTML
    else Preflight complet (encara pendent)
        Page->>Session: Sessió + read scope
        Session-->>Page: Actor autoritzat a consultar
        Page->>Auth: UC-005 rol editor + CSRF
        alt Rol no permès
            Auth-->>Page: 403
            Page-->>Operador: Error genèric, sense token
        else Rol vàlid
            Auth-->>Page: CSRF sessió
            Page->>UI: Enllaça JS SHA fixat
            UI-->>Operador: Vista candidata a provar en navegador
        end
    end
```

## 6. Portes pendents per al lliurament

**NO-GO.** Integrar i validar legítimament els nou endpoints sense importar writers insegurs; coordinar UC-005/UC-074 i UC-007. Provar permisos reals de lectura vs edició, CSRF, rol revocat, flags, documents SIF, factura històrica, mutadors 410, errors de xarxa i reemborsament separat UC-006. Verificar que la pàgina real es renderitza correctament, dependències CSS/JS de frontend, modal, AEAT/QR i tests MySQL 8 amb dues sessions i concurrència. PREPROD ha d'incloure manifest signat de SHA, ruta, respostes HTTP, evidències, responsable, rollback que **no reactivi GET mutador** i aprovació.

No s'han tocat `original/`, `codi-drive/`, `sif/`, `web/`, `intranet/js/` ni els endpoints UC-005/007. La UI continua deliberadament deshabilitada fins complir aquestes portes.

Seguiment: [issue #294](https://github.com/orgmeriemprismacat-del/verifactu/issues/294).
