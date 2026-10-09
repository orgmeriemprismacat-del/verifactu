# UC-001 — Lot 3: inventari de consumidors AJAX, accions i gate de cutover

**Tall:** 09/10/2026; `main@3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078`. **Abast:** inspecció estàtica dels fitxers exactes de `original/`, `codi-drive/intranet-actual/` i `intranet/`. **Producció: NO VERIFICAT**. Les rutes de `codi-drive/` són còpies de desenvolupament, no una fotografia del servidor ni executables incorporats a `intranet/`.

**Relació amb lots previs:** #280 (fitxa, matriu i UML), #281 (helper d'autorització; 13 proves locals) i #283 (actor, client i guard; 23 proves locals) **ja fusionats**. Aquest lot **no** torna a copiar els helpers ni assumeix que les proves del client real, CI, MySQL o PREPROD hagin passat.

## 1. Mapa traçable de pantalla → acció → JS → PHP

Els SHA indiquen **blob Git** de les fonts contrastades a la fotografia indicada.

| Acció / pàgina | Origen i proves al codi desenvolupat | Destinació PHP / dades | Estat de migració |
|---|---|---|---|
| Pantalla de factures | `codi-drive/intranet-actual/alumnes-factura.php` `46c272b`, línies 3–18, 53–61: sessió, flag i CSRF **específic d'UC-005**; carrega `/js/alumnes-factura.js?ver=1.5` | JS `9673958`; l'original exacte de la pàgina no consta a `original/intranet/` (no inferir producció) | Candidat, **NO migrat** |
| Cercar factures SIF | `js/alumnes-factura.js` `9673958`, `uc007SifSearch` 245–283: AJAX POST; `uc007MostrarFacturaSif` 441–445: POST per vista | `ajax/alumnes/sifFactures.php` `05c0107`: POST, actor, HMAC via client; consulta de `inscripcions` si escau | Desenvolupat a `codi-drive/`; UC-007, **NO migrat** |
| Consulta de factura llegada | Mateix JS, `cercarUSuari` 905–921 fa POST i elimina `.anula-factura`; `mostrarModalConsultaInformacio` 957–972 obre GET i elimina controls d'edició del DOM | `mostrarTotesFacturesUsuari_Factures.php` `c0d6c0d`; `mostraModalConsultaInformacio_Factures.php` `1603e1a`: `LegacyInvoiceReadContext::open` i guard | UI de lectura desenvolupada; **NO** prova que el servidor impedeixi mutacions |
| Modal d'anul·lació llegada | `mostrarModalAnulaFactura` al mateix JS, 1029–1062: GET de modal i POST d'anul·lació; **funció definida**, però el lligam de botó s'ha tret del resultat examinat (`920`) | `mostrarModalAnulaFactura_Factures.php` `b4e5759`: read context + guard; `anularFactura_Factures.php` `3b9828a`: sessió, rol, guard, `Intranet::anularFactura` | Flux residual potencial; **no afirmar accessible ni inaccessible globalment** sense revisar altres consumidors i navegador |
| Edició de dades de factura | JS 988–1019 conté helpers d'edició encara definits, però `mostrarModalConsultaInformacio` treu els controls visibles | `guardarDadesFactura_Factures.php` `9c460c5`: POST, sessió, rol, guard, consulta `factures.factura_relacionada` i `Intranet::guardarDadesFactura_Factures` | Endpoint desenvolupat, **NO migrat**, consumidors fora de pantalla pendent d'inventari |
| Document fiscal | JS `767–811` utilitza POST `fetch` | `sifDocument.php` `a398300`: flag `SIF_UC080_DOCUMENT_ENABLED`, sessió, actor, `SifInternalDocumentClient` | Contracte UC-080/007 compartit; **NO migrat** |
| Rectificació | JS `17–46` envia `X-CSRF-Token` de config UC-005; pàgina 11–18 emet aquest token quan habilitada | `sifRectificarFactura.php` `f285aec` exigeix `SifRectificationAccess::assertCsrf` a línia 39 | UC-005: no traslladar des de UC-001; compatibilitat a contrastar |
| Consulta des de fitxa alumne | `codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js` `e2c11a4`, punts 1374, 2242, 2314 i 2458: crides SIF de consulta i document | `sifFactures.php` / `sifDocument.php`, compartits amb UC-007 | Consumidor addicional identificat; **NO** declarar `alumnes-factura.js` consumidor únic |

**Fonts ORIGINAL comparades:** `original/intranet/ajax/alumnes/guardarDadesFactura_Factures.php` `bf502220098c3f5151bc28c80b36c27ec0dc77b2` (línies 17–30: mutació per `$_GET`); `original/intranet/ajax/alumnes/anularFactura_Factures.php` `3b619093356a8de0f20f68bd71b4d93fb5ae20f9` (línies 17–22: mutació per `$_GET`). El codi **desenvolupat** obliga POST, sessió, rol i guard, però **no** s'ha acreditat equivalent a producció.

## 2. Troballes específiques i decisió executable

| ID | Evidència de codi / línia | Risc i decisió |
|---|---|---|
| G-001 | `guardarDadesFactura_Factures.php` 10–57 i `anularFactura_Factures.php` 10–57 tenen POST + origen + permís + guard, però **no criden cap validador CSRF vinculat a la sessió** | **Bloqueja promoció dels dos PHP.** `Origin`/`Referer` i `X-Requested-With` són defenses complementàries, no token CSRF. Reutilitzar patró de token de sessió, provar 403 per token absent/fals i permís incorrecte. |
| G-002 | `js/alumnes-factura.js` 1052–1062 envia POST d'anul·lació sense `X-CSRF-Token`; UC-005 sí en porta a 36–45 | **No fer cutover parcial:** servidor i JS han de compartir token i prova HTTP, distingint rectificació UC-005 d'anul·lació llegada. |
| G-003 | `guardarDadesFactura_Factures.php` 59–64, 101–123: `SELECT factura_relacionada FROM factures WHERE ID = ? LIMIT 1`, abans de la crida mutadora a 75–86 | No es veu `FOR UPDATE` ni transacció comuna entre comprovació i mutació en aquest fitxer; la finestra de concurrència queda **NO VERIFICADA**, no afirmar atomicitat. Provar dues peticions en MySQL i revisar implementació profunda d'`Intranet::guardarDadesFactura_Factures` abans del cutover. |
| G-004 | `intranet/SifLegacyInvoiceMutationGuard.php` 12–18 i 230–235: si `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=0` el guard retorna sense consultar SIF; depèn també de `SIF_UC007_QUERY_ENABLED` | Els dos flags actius i la consulta real són **gate de PREPROD**; classe a `main` no equival a bloqueig operatiu. |
| G-005 | `mostraModalConsultaInformacio_Factures.php` 15–24 és lectura GET però invoca `assertLegacyMutationAllowed` (també `mostrarModalAnulaFactura_Factures.php` 15–27) | Acoblament de consulta i guard de mutació: amb flags actius pot impedir una consulta llegada quan existeix cobertura SIF. És un **risc de regressió UI** que cal resoldre amb UC-007/005, no simplement suprimir el guard. |
| G-006 | `sifFactures.php` 11–30 retorna 200 `FEATURE_DISABLED` abans de comprovar mètode/sessió quan `SIF_UC007_QUERY_ENABLED` és fals | És una resposta de feature deshabilitada, **no evidència de lectura autoritzada**. Provar la matriu feature activada/desactivada, errors i fallback sense filtrar dades. |
| G-007 | `LegacyInvoiceReadContext.php` `codi-drive` 13–35 requereix sessió, `Intranet.php` i `LegacyInvoiceReadAuthorization.php`; aquesta última consulta `apartats.ROLS_VISUALITZAR` | Aquestes dependències no s'han incorporat a `intranet/`; traslladar endpoint aïllat deixaria una aplicació incompleta. Verificar permisos efectius i configuració real per ruta. |
| G-008 | `js/alumnes-factura.js` 919–921 elimina un botó i 969–972 elimina controls d'edició | Ocultar controls **no és autorització de servidor**; auditar crides directes, altres JS, modals retornats i permisos per sessió. |
| G-009 | `SifLegacyInvoiceMutationGuard` desenvolupat a `intranet/` `00365fb` 124–149 valida HTTP 2xx, `ok=true`, array de resultats i `has_more` coherent | Enduriment ja integrat per #283: **reutilitzar, NO duplicar**. 23 proves locals amb client simulat; client real / HTTP no validat. |

## 3. UML de seqüència — desenvolupat, però NO integrat ni desplegat

```mermaid
sequenceDiagram
  actor O as Operador
  participant JS as alumnes-factura.js (codi-drive)
  participant M as GET mostrarModalAnulaFactura
  participant P as POST anularFactura_Factures
  participant Auth as LegacyInvoiceMutationAuthorization
  participant Guard as SifLegacyInvoiceMutationGuard
  participant SIF as SIF query (UC-007)
  participant DB as Legacy Intranet/BD
  O->>JS: Cercar factura / consulta
  JS->>M: GET id (funcio residual, activacio UI no acreditada)
  M->>Guard: assertLegacyMutationAllowed
  Guard->>SIF: Consulta SIF (si flag activat)
  SIF-->>Guard: Resposta / indisponible
  alt Factura SIF o resposta no fiable
    Guard-->>M: 409 / 503 (no modal)
  else sense cobertura detectada
    M-->>JS: Formulari legacy
    O->>JS: Confirmar anul·lacio
    JS->>P: POST id/import/data/obs (sense CSRF al candidat)
    P->>Auth: Same-origin i permis d'edicio
    P->>Guard: Comprovar cobertura SIF
    alt cobertura SIF / consulta fallida
      Guard-->>P: 409 / 503
    else sense cobertura detectada
      P->>DB: Intranet::anularFactura
      DB-->>P: Resultat legacy
      P-->>JS: Resposta
    end
  end
```

**Límit:** aquest UML descriu les funcions desenvolupades localitzades, no una ruta integrada a `intranet/` ni el servidor de producció. `AnularFactura` no és equivalent a rectificativa UC-005.

## 4. UML d'activitat — FINAL objectiu, encara PENDENT

```mermaid
flowchart TD
  A[Usuari obre pantalla de factures] --> B{Sessio i permis de lectura?}
  B -->|No| C[403 sense dades]
  B -->|Si| D[Consultar SIF mitjancant adaptador compartit UC-007]
  D --> E{Resposta autoritativa i completa?}
  E -->|No| F[Error controlat / no autoritzar mutacio]
  E -->|Si| G[Mostrar factura i documents autoritzats]
  G --> H{Accio sol·licitada?}
  H -->|Consulta| I[Mostrar lectura sense mutar]
  H -->|Rectificacio fiscal| J[Derivar a UC-005 amb CSRF i permisos]
  H -->|Editar o anul·lar llegat| K{POST + CSRF sessio + rol + mateix origen?}
  K -->|No| C
  K -->|Si| L{Cobertura SIF i revisio concurrent segures?}
  L -->|No / dubte| F
  L -->|Factura governada SIF| M[409; gestionar al SIF]
  L -->|Llegat autoritzat| N[Mutacio legacy atomica i auditada]
  N --> O[Resposta i actualitzacio UI]
```

Aquest és un **contracte FINAL**, no un diagrama de classes/funcions implementades. No afegir-lo com a cas provat.

## 5. Matriu de proves d'acceptació encara no executades

| ID | Objectiu | Resultat requerit |
|---|---|---|
| P-01 | Mutador original GET vs candidat | GET **405** al candidat i cap efecte econòmic |
| P-02 | Sense sessió / sense rol d'edició | 401 / 403 i zero mutacions |
| P-03 | CSRF absent o erroni després d'integrar client i PHP | 403 i zero mutacions |
| P-04 | Origen absent/invàlid; `Origin` vs `Referer` divergent | 403 sense side effects |
| P-05 | Factura governada SIF | 409 abans de cridar `Intranet::anularFactura`/`guardarDadesFactura_Factures` |
| P-06 | SIF indisponible, HTTP 200 invàlid o paginació ambigua | 503 fail-closed quan protecció activa |
| P-07 | Factura llegada legítima i guard actiu | Única mutació permesa amb resultat i auditoria controlats |
| P-08 | Dues peticions simultànies, canvis de relació entre guard i UPDATE | Cap TOCTOU, cap mutació sobre factura SIF ni inconsistència MySQL |
| P-09 | Modals, consulta SIF, documents, rectificació i fitxa alumne | Lectura autoritzada continua, correccions derivades al flux fiscal adequat |
| P-10 | Flags del SIF, rols i client HTTP/HMAC reals | Resultat verificat en preproducció amb SHA de la versió i logs sanejats |

**Proves realment executades en aquest lot:** cap PHP, HTTP, MySQL ni E2E. És inspecció de codi i traçabilitat; els 36 casos locals dels lots #281/#283 no s'han repetit aquí i no acrediten aquests deu escenaris.

## 6. Migració i bloqueig

- **CONSERVAR:** `original/` (immutable), `codi-drive/` (procedència), `sif/` (SIF únic); quatre helpers ja a `intranet/`.
- **NO INCORPORAR ENCARA:** `guardarDadesFactura_Factures.php`, `anularFactura_Factures.php`, `mostrarModalAnulaFactura_Factures.php`, `mostraModalConsultaInformacio_Factures.php`, `sifFactures.php`, JS/pàgina, fins resoldre G-001–G-008 i provar contractes d'UC-005/007.
- **NO DUPLICAR:** `SifInternalApiClient` ni `SifLegacyInvoiceMutationGuard`; altres UC ja consumeixen els mateixos conceptes.
- **Resta a auditar:** consums de JS minificats o externs, URL de rutes efectivament servides, implementació i locks interns d'`Intranet`, HTTP del client real, MySQL, CI, PREPROD i manifest de producció.

**Decisió:** admissible integrar **només aquest inventari documental**; **NO-GO per a promoció dels endpoints**.