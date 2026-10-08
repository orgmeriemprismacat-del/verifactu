# UC-007 · Inventari de codi PHP/JS ACTUAL → FINAL

**Tall consolidat:** 2026-10-08.  
**Auditoria canònica:** [06-auditoria-final-uc-007-2026-10-04.md](06-auditoria-final-uc-007-2026-10-04.md).

## 1. Regla de lectura

- **ACTUAL**: codi que existeix al repositori o al fallback de convivència.
- **FINAL**: frontera que ha de quedar com a camí canònic.
- **Executable**: fitxer realment inclòs/invocat per una superfície.
- **Verificat**: requereix evidència estàtica o prova; existir no és suficient.

## 2. SIF — consulta UC-007

| Fitxer | Responsabilitat | Estat actual | FINAL |
| --- | --- | --- | --- |
| `sif/src/Repository/InvoiceReadRepository.php` | factura, línies, relacions directes i resoltes (`RECTIFIED_ORIGIN`), rectificacions, pagaments, AEAT i metadata document | implementat | conservar |
| `sif/src/Service/InvoiceQueryService.php` | `view/search` read-only | implementat | conservar |
| `sif/src/Service/InvoiceQueryCriteriaValidator.php` | whitelist, formats i `source_type/source_ids` | implementat | conservar |
| `sif/src/Contract/InvoiceVisibilityPolicyInterface.php` | contracte de visibilitat/projecció | implementat | conservar |
| `sif/src/Service/ResolvedInvoiceVisibilityPolicy.php` | FULL/MINIMAL fail-closed | implementat | conservar |
| `sif/src/Service/InternalInvoiceScopeResolver.php` | rols autenticats → scope | implementat | conservar per intranet |
| `sif/src/Service/InvoiceQueryGateway.php` | obliga resolver abans de query | implementat | conservar |
| `sif/src/Service/InternalApiAuthenticator.php` | HMAC, timestamp, request-id, anti-replay | implementat | conservar |
| `sif/public/api/factures/query.php` | POST intern `view/search` | implementat | conservar |
| `sif/scripts/query-invoice.php` | validació CLI no productiva | implementat | suport/proves |

## 3. SIF — document UC-080

| Fitxer | Responsabilitat | Estat actual | FINAL |
| --- | --- | --- | --- |
| `sif/public/api/documents/download.php` | endpoint intern de bytes | implementat | conservar |
| `sif/src/Service/InvoiceDocumentAccessService.php` | autorització, readVerified i audit | implementat | conservar |
| `sif/src/Service/PrivateDocumentStore.php` | root privat, realpath, mida, SHA-256 | implementat | conservar |
| `sif/src/Repository/DocumentAccessRepository.php` | metadata interna inclòs path/hash | implementat | conservar intern |
| `sif/src/Repository/FiscalDocumentAccessRepository.php` | ledger ALLOWED/DENIED/FAILED | implementat | conservar |
| `sif/src/Service/ResolvedDocumentAuthorizationPolicy.php` | document només amb scope FULL | implementat | conservar |

**No confondre projeccions:** UC-007 només exposa metadata documental mínima; path/hash físics no surten al navegador.

## 4. Intranet — `/alumnes/factura/`

| Fitxer | Abans de revalidació | Estat a la branca / FINAL |
| --- | --- | --- |
| `alumnes-factura.php` | carregava dos JS UC-007 | carrega només `alumnes-factura.js?ver=1.8` |
| `js/alumnes-factura.js` | canònic però coexistia amb override | únic JS UC-007 executable |
| `js/alumnes-factura-sif.js` | duplicat divergent | **retirat del repositori**; no forma part de la frontera executable |
| `ajax/alumnes/sifFactures.php` | bridge SIF | conservar |
| `SifInternalApiClient.php` | HMAC server-to-server | conservar |
| `ajax/alumnes/sifDocument.php` | proxy UC-080 | conservar |
| `SifInternalDocumentClient.php` | HMAC document | conservar |
| `SifAuthenticatedActor.php` | actor/rol des de sessió refrescada | conservar |

### 4.1. Fallback de cerca llegat encara executable

| Fitxer | Enduriment actual | FINAL |
| --- | --- | --- |
| `ajax/alumnes/consultaUsuarisFacturaRelacionada.php` | POST-only + same-origin + límits; GET retirat | retirar quan no hi hagi callers |
| `ajax/alumnes/mostrarTaulaUsuaris2.php` | POST-only + same-origin + max 2.000 candidats | retirar |
| `ajax/alumnes/mostrarTotesFacturesUsuari_Factures.php` | POST-only + same-origin + inputs acotats | retirar |
| `LegacyInvoiceReadContext.php` | sessió/ROLS_VISUALITZAR | retirar amb fallback |
| `LegacyInvoiceReadAuthorization.php` | policy de pàgina | retirar amb fallback |
| `LegacyInvoiceMutationAuthorization.php` | same-origin i rol d'edició quan correspon | mantenir només mentre hi hagi mutacions llegades |
| `SifLegacyInvoiceMutationGuard.php` | bloqueja camí llegat si UC-007 està actiu i la factura ja és SIF | retirar després migració |

## 5. Intranet — fitxa alumne

| Fitxer | Abans de revalidació | Estat a la branca / FINAL |
| --- | --- | --- |
| `alumnes-mostrar-alumne.php` | executava minificat 1.6 + mòdul SIF separat | carrega `alumnes-mostrar-alumne.js?ver=2.3`; pot carregar `alumnes-mostrar-alumne-economica-sif.js?ver=1.2` sota flag UC-042 |
| `js/alumnes-mostrar-alumne.min.js` | obsolet: GET download, `resD`, cleanup GET | no executable des de la pàgina |
| `js/alumnes-mostrar-alumne.js` | font actualitzat | canònic |
| `js/alumnes-mostrar-alumne-sif.js` | override duplicat amb origen de producció hardcoded | **retirat del repositori** |
| `ajax/alumnes/mostraModalConsultaFactura.php` | AL-17 fallback | temporal |
| `ajax/alumnes/descarregaFactura.php` | fallback download | POST + same-origin + guard + `generaFactura(...,true,false)` |

## 6. `Intranet.php` — mètodes llegats auditats directament

La limitació inicial del Contents API s'ha superat llegint el **git blob complet**. Per tant, aquesta auditoria ja no es basa només en wrappers: s'han inspeccionat els cossos reals.

| Mètode | Funció UC-007 | Troballa/correcció |
| --- | --- | --- |
| `buscarUsuaris_Factures` | F02 cerca fallback | inicialitza `$existeixCerca=false`; delimitador DNI/CIF estable |
| `mostrarTaulaUsuaris2_Alumnes` | F03 selector | ordenació acotada i HTML escapat |
| `mostrarTotesFacturesUsuari_Factures` | F04 llistat | títol `$cercaPer` escapat; cel·les ja escapades |
| `modalConsultaInformacio_Factures` | F05 detall | valors visibles escapats |
| `guardarDadesFactura_Factures` | mutació llegada adjacent | wrapper recupera `FACTURA_RELACIONADA` real i impedeix reassignació |
| `modalPrevisualitzaFactura_Factures` | F06 preview | deriva a `generaFactura(...,false)` |
| `modalConsultaFactura_resultatCerca` | AL-17 fallback | consulta factura de la inscripció |
| `generaFactura` | F06/F07 | valors BD escapats; nou `$marcaGenerada=true`; UC-007 passa `false` |
| `anularFactura` | mutació adjacent | no redissenyada en UC-007; protegida al wrapper per POST/rol/guard |

### 6.1. Semàntica `generada`

Abans, `generaFactura($factura,true)` podia executar `updGeneratFactura`.

Ara la signatura és:

`generaFactura($factura, $descarrega, $marcaGenerada = true)`

i **el wrapper UC-007** crida:

`generaFactura((int) $id, true, false)`

Això fa la descàrrega UC-007 read-only sense canviar accidentalment altres callers llegats.

## 7. Proves específiques

| Prova | Cobertura |
| --- | --- |
| `InvoiceQueryServiceTest.php` | read model, zero mutació, criteris, múltiples factures/source_ids |
| `ResolvedInvoiceVisibilityPolicyTest.php` | FULL/MINIMAL/fail-closed |
| `InternalApiAuthenticatorTest.php` | HMAC + replay |
| `InvoiceQueryScriptTest.php` | CLI read-only/no production |
| `Uc007IntranetBoundaryTest.php` | assets executables, deep links, PII POST, guard, escaping, fallback, zero mutació |
| `InvoiceDocumentAccessServiceTest.php` | bytes/hash/root/audit UC-080 |
| `InternalInvoiceScopeResolverTest.php` | rols FULL/MINIMAL/403 |

Estat detallat de CI: [05-evidencia-ci-uc-007-pr135-2026-10-03.md](05-evidencia-ci-uc-007-pr135-2026-10-03.md).

## 8. Peces que no són FINAL

- `alumnes-factura-sif.js` — **retirat**; conservar només la referència històrica documental
- `alumnes-mostrar-alumne-sif.js`
- `alumnes-mostrar-alumne.min.js` com a asset d'aquesta pàgina
- wrappers de cerca/preview/download llegats
- reconstrucció PDF viva per `FACTURA_RELACIONADA`
- UPDATE directe de factura llegada

`alumnes-factura-sif.js` ja s'ha eliminat. Els altres artefactes antics només es poden retirar quan l'inventari repo-wide confirmi que no tenen callers fora del UC-007.

## 9. Estat final d'inventari

**Hi ha fitxa, PHP/JS, classes, seqüències, activitats i traçabilitat per UC-007.** El paquet documental 1:1 ja existeix.

Continuen pendents:
- CI del head final;
- E2E/preproducció;
- storage/rols/flags reals;
- regressió de dades històriques;
- retirada definitiva del fallback.


## 10. Reconciliació executable — 2026-10-08

### 10.1. Assets i superfícies vigents

| Superfície | Asset/frontera executable actual | Observació |
| --- | --- | --- |
| `/alumnes/factura/` | `/js/alumnes-factura.js?ver=1.8` | únic mòdul canònic UC-007 |
| Fitxa alumne | `/js/alumnes-mostrar-alumne.js?ver=2.3` | conserva AL-16/17/18 |
| Fitxa alumne — economia SIF | `/js/alumnes-mostrar-alumne-economica-sif.js?ver=1.2` | només si `SIF_UC042_ECONOMIC_UI_ENABLED=1`; no intercepta `.cns-factura` |
| Query browser→intranet | `ajax/alumnes/sifFactures.php` | POST, same-origin, actor/rol server-side |
| Document browser→intranet | `ajax/alumnes/sifDocument.php` | POST, proxy UC-080 |
| Query SIF | `sif/public/api/factures/query.php` | POST HMAC, `view/search` |
| Document SIF | `sif/public/api/documents/download.php` | POST HMAC, scope FULL, no-store |

### 10.2. Evolució del read model no reflectida al tall 2026-10-04

- `InvoiceReadRepository::findResolvedRelations()` resol relacions de la rectificativa via factura original i marca `RELATION_RESOLUTION=DIRECT|RECTIFIED_ORIGIN`.
- `InvoiceQueryService` projecta `resolved_relations` i els flags `is_before_payment`, `is_rectificative`, `is_rectified_original` i `is_historical`.
- `alumnes-factura.js` mostra relacions resoltes i navegació **Original ↔ rectificatives**, revalidant cada UUID via `view`.
- La frontera UC-007 continua read-only. La possible rectificació manual visible des del detall és UC-005/074 i està separada per feature flag/CSRF/autorització.
- `StudentEconomicMostrarAlumneBoundaryTest` protegeix que el mòdul UC-042 no reemplaci el flux canònic de consulta UC-007.

### 10.3. Proves que formen part de l'inventari actual

A les proves ja inventariades s'hi afegeix explícitament:

| Prova | Cobertura addicional actual |
| --- | --- |
| `InvoiceQueryServiceTest.php` | `resolved_relations`, `RECTIFIED_ORIGIN`, històriques i factura abans de cobrament |
| `StudentEconomicMostrarAlumneBoundaryTest.php` | convivència UC-042 sense capturar el clic UC-007 |
| `InvoiceDocumentAccessServiceTest.php` | rol efectiu `invoice_scope_role` a l'auditoria UC-080 |

### 10.4. Pendent que no és solucionable només amb inventari

- CI verd/reproduïble del head d'entrega;
- E2E de navegador i dades reals;
- storage privat i hashes reals;
- configuració efectiva de rols, flags i secrets;
- regressió històrica;
- retirada final dels wrappers legacy.

### 10.5. Neteja de superfície legacy — 2026-10-08

- `js/alumnes-mostrar-alumne-sif.js`: retirat físicament; contenia endpoints hardcoded a producció i interceptava `.cns-factura`.
- `js/alumnes-factura.js`: retirat `mostrarModalAnulaFactura()` i la crida a `anularFactura_Factures.php`.
- `js/alumnes-factura.js`: retirats els helpers morts `editarApartat()`, `cancelEditarApartat()` i `campBuit()`.
- L'asset canònic de factura vigent és `?ver=1.8`.
- Els endpoints legacy d'edició/anul·lació es conserven temporalment fora de la UI UC-007 perquè poden formar part de compatibilitat histórica, però el guard SIF els bloqueja quan UC-007 és actiu i detecta factura governada pel SIF.

### 10.6. Read-only server-side i PII — 2026-10-08

- Els renderers legacy mantenen compatibilitat amb `$readOnly=false`, però els wrappers UC-007 exigeixen `$readOnly=true`.
- El llistat UC-007 no emet anul·lació ni modal d'anul·lació.
- El detall UC-007 no emet llapis d'edició.
- Els tres wrappers de cerca legacy UC-007 són POST-only; GET amb DNI/correu/factura ja no s'accepta.
