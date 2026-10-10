# UC-001 · Lot 16 — Procedència de les 33 dependències del gate

**Font verificada:** `main@86696cb30d967258df812632eb2bd8822fa1f126`, `Uc001InvoicePageCutoverGate.php` blob `98a6e8d6e3940b11dd68a00456aac4e217fb49f6`, arbre `86696cb30d967258df812632eb2bd8822fa1f126`. **ACTUAL PRODUCCIÓ = NO VERIFICAT**; cap desplegament.

S'ha contrastat la llista `REQUIRED_FILES` del gate amb l'arbre de Git als tres orígens. El [manifest JSON complet](../../../00-control/03-inventaris/uc001-dependencies-sha-2026-10-10.json) conté els SHA de 40 caràcters. Els valors de la taula estan abreujats; '—' només significa absència a la ruta del repositori.

| Estat a Git | Fitxers | Decisió |
|---|---:|---|
| PRESENT a `intranet/` | **9** | Reutilitzar, sense revertir components d'altres UC |
| UNCHANGED, idèntics a `original/` i `codi-drive/` | **10** | No duplicar. Verificar que el baseline runtime els aporta i amb quina versió |
| MODIFIED, diff respecte d'original | **10** | Comparar funcionalment i validar per ruta/consumidor abans de la promoció |
| NEW, només a `codi-drive/` | **4** | Exigir contracte, autorització i proves específiques |
| **Total** | **33** | 9 presents, 24 absents a la carpeta parcial |

## Matriu completa (SHA Git abreujats)

| Ruta relativa | Estat | intranet | original | codi-drive |
|---|---|---|---|---|
| `LegacyInvoiceReadContext.php` | NEW | — | — | `9aa7ac23ae84` |
| `LegacyInvoiceReadAuthorization.php` | PRESENT | `3ca78423c89e` | — | `3ca78423c89e` |
| `LegacyInvoiceMutationAuthorization.php` | PRESENT | `214e56495463` | — | `ecaa201f0c55` |
| `SifAuthenticatedActor.php` | PRESENT | `74f5970bf8bb` | — | `74f5970bf8bb` |
| `SifInternalApiClient.php` | PRESENT | `6c94667ea16c` | — | `56ce9a61d20d` |
| `SifInternalDocumentClient.php` | NEW | — | — | `5e2d48ae8aca` |
| `Uc001InvoicePageActorMode.php` | PRESENT | `588a5a4df7c3` | — | — |
| `Intranet.php` | MODIFIED | — | `80ad7ade3df3` | `daf685915414` |
| `ConnexioIntranet.php` | UNCHANGED | — | `429490d75c0d` | `429490d75c0d` |
| `ConnexioWeb.php` | MODIFIED | — | `62b53e6c00ce` | `052103d697b6` |
| `Usuari.php` | PRESENT | `1b24e7839b39` | `2cf8fc924a4c` | `1b24e7839b39` |
| `Text.php` | UNCHANGED | — | `5ce3ca65ed0e` | `5ce3ca65ed0e` |
| `inc/comprovarSessio.php` | MODIFIED | — | `4077aeff9d2a` | `43cd0fe69ff8` |
| `inc/missatgesError.php` | UNCHANGED | — | `3e2c31f6a685` | `3e2c31f6a685` |
| `ajax/mostrarMain.php` | MODIFIED | — | `c1a41e186bb0` | `d6cd46557376` |
| `ajax/alumnes/sifFactures.php` | NEW | — | — | `05c0107eedb7` |
| `ajax/alumnes/sifDocument.php` | NEW | — | — | `a3983004bf86` |
| `ajax/alumnes/consultaUsuarisFacturaRelacionada.php` | MODIFIED | — | `a98eed000d89` | `2f67b8b56040` |
| `ajax/alumnes/mostrarTaulaUsuaris2.php` | MODIFIED | — | `15f89e7125a2` | `8af03f2f1e8a` |
| `ajax/alumnes/mostrarTotesFacturesUsuari_Factures.php` | MODIFIED | — | `e72fe487e586` | `c0d6c0d4968b` |
| `ajax/alumnes/mostraModalConsultaInformacio_Factures.php` | MODIFIED | — | `92a8347872fa` | `1603e1a49711` |
| `ajax/alumnes/mostraModalPrevFactura_Factures.php` | MODIFIED | — | `7dbf63b5990a` | `d0900ef35984` |
| `ajax/alumnes/descarregaFactura.php` | MODIFIED | — | `188667c390d1` | `0c3c1d923331` |
| `ajax/alumnes/guardarDadesFactura_Factures.php` | PRESENT | `20548601e3e2` | `bf502220098c` | `9c460c5f50cc` |
| `ajax/alumnes/anularFactura_Factures.php` | PRESENT | `291830a5443d` | `3b619093356a` | `3b9828ad3777` |
| `js/alumnes-factura.js` | PRESENT | `38787edc91fa` | `4bbe64ccd743` | `967395873d06` |
| `js/general.js` | UNCHANGED | — | `b408129d284b` | `b408129d284b` |
| `css/general.min.css` | UNCHANGED | — | `d9ff068bee75` | `d9ff068bee75` |
| `css/forms.min.css` | UNCHANGED | — | `90787228a673` | `90787228a673` |
| `css/table.css` | UNCHANGED | — | `8831447c43e0` | `8831447c43e0` |
| `css/alerts.min.css` | UNCHANGED | — | `30d4dffc799c` | `30d4dffc799c` |
| `css/modals.min.css` | UNCHANGED | — | `fdfeec4883ff` | `fdfeec4883ff` |
| `css/alumnes-factura.css` | UNCHANGED | — | `e8a8ec6d225f` | `e8a8ec6d225f` |

## Decisions per evitar feina repetida i regressions

1. **No copiar els 10 UNCHANGED a `intranet/` només per assolir 33/33.** Són dependències de la distribució completa: `ConnexioIntranet.php`, `Text.php`, `inc/missatgesError.php`, `js/general.js` i els sis CSS. Cal un inventari del *runtime* de cada entorn, no assumir producció equivalent a Git.
2. **No reemplaçar `intranet/SifInternalApiClient.php`:** blob actual `6c94667ea16cafa7347476fb4d978ec16d4c108a`, diferent del blob `56ce9a61d20d6f667bad7fd7fc286db792379cc4` conservat a `codi-drive/`; el client és transversal a diverses UC.
3. **Sessió i permisos:** `inc/comprovarSessio.php` té modificacions reals i les PR #409/#417 continuen com a candidates. `LegacyInvoiceReadContext.php` no té original homònim; el gate #472 exigeix aprovació explícita dels SHA però això no acredita HMAC/IV, sessions ni drets.
4. **UC-007/080:** `sifFactures.php`, `sifDocument.php`, `SifInternalDocumentClient.php` i modals són contractes compartits: validar HMAC, identitat, lectura/descàrrega, resposta HTTP, CSRF quan pertoqui, i permisos reals abans de migrar.
5. **Writers:** els dos endpoints `guardarDadesFactura_Factures.php` i `anularFactura_Factures.php` ja estan a `intranet/` com a **HTTP 410**, no com a mutadors. No reinstal·lar els writers de `original/` ni `codi-drive/`.
6. **Rectificació UC-005:** el gate afegeix dos requisits opcionals si la rectificació està activada (35 en lloc de 33); no s'inclouen a la matriu de només lectura.

```mermaid
flowchart TD
  A[9 components ja desenvolupats a intranet] --> E[Gate UC-001]
  B[10 dependències històriques idèntiques] --> F[Baseline runtime acreditat]
  F --> E
  C[10 fitxers modificats] --> G[Auditoria per ruta i propietari UC]
  D[4 fitxers nous] --> G
  G --> E
  E --> H{Proves autentificació / SQL / SIF / navegador i PREPROD?}
  H -->|Pendents| I[NO-GO / 503]
  H -->|Superades i aprovació| J[Preparar release separat]
```

## Evidència i límit

**Executat:** extracció dels 33 camins del codi del gate, comprovació de 33 rutes úniques, classificació per blobs (`9 + 10 + 10 + 4`), inspecció de SHA i de les dues variants del client compartit. **NO executat:** PHP/MySQL real, navegador/HTTP, AEAT, prova de desplegament ni E2E. Aquest lot només modifica inventari i documentació; `original/`, `codi-drive/`, `sif/`, endpoints, flags i codi d'execució queden intactes.

**Resultat:** decisions de reorganització identificades per als 33 fitxers; UC-001 continua **PARCIALMENT VALIDADA / NO-GO**, sense legitimar el cutover.
