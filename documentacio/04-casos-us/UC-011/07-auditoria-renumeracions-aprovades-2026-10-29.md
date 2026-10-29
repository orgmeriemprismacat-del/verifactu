# UC-011 — Auditoria contrastada de renumeracions GESTIO → SIF

Data: 29/10/2026. Aquesta anàlisi és **read-only** sobre els exports, no sobre les BD en viu. No s'han creat ni modificat factures o registres fiscals.

## Origen i evidència

- `gestio (2).sql` (export 28/10/2026), SHA-256 `291a0e8c7fb1611296e58cb126c40fc9c9660ca5fd72f1ddc8f6ae9e93a06e9f`.
- `sif_dev (5).zip` (export 28/10/2026), SHA-256 `09ad0d97dfbe7ee9396a08a0eb82b5a1adf2743ec8973942dcbaddfca4ec43e9`.
- Auditoria `Auditoria-migracio-SIF-2026-10-16.html`: reconeix 17 aliases documentats amb `APPROVED_LEGACY_ALIAS` i 430 documents fora del SIF (121 SL, 3 excloses duplicades, 306 pendents).
- El ZIP actual conté **34 aparicions de `APPROVED_LEGACY_ALIAS`**; 17 registres `HISTORICAL_ALIAS_IMPORT` amb IDs d'origen distintius, tots coincidents amb les 17 factures de sèrie **D**. Aquests registres referencien `DEC-DATA-HISTORICAL-D-ARCHIVE-2026-10-14-01`.

## Comptatge per identitat vs numeració

| Comprovació | Resultat |
|---|---:|
| GESTIO `factures` (files) | 64.472 |
| SIF `factura` (files) | 63.977 |
| Orígens `HISTORIC_WEB_FACTURES` vinculats al SIF | 63.977 |
| Factures renumerades A o número irregular → D ja vinculades | **17** |
| Claus `(tipus, any, ordre)` només a GESTIO | **499 claus** |
| Files GESTIO d'aquestes 499 claus | **502 files** |
| De les 502 files, ja vinculades per `SOURCE_ID` | **7** |
| Files sense vincle SIF per `SOURCE_ID` | **495** |

La diferència de 499 claus documentals **no equival** a 499 factures perdudes: la numeració d'origen no és una clau d'identitat persistent en les 17 excepcions aprovades.

## Les 17 renumeracions aprovades

| ID origen GESTIO | Número a GESTIO | Número a SIF | Import igual? |
|---:|---|---|---|
| 1420 | `A2015/1415` | `D2015/1` | Sí |
| 4556 | `A2015/4542` | `D2015/2` | Sí |
| 4557 | `A2015/4542` | `D2015/3` | Sí |
| 6248 | `A2016/820` | `D2016/1` | Sí |
| 6249 | `A2016/820` | `D2016/2` | Sí |
| 10271 | `A2016/4621` | `D2016/3` | Sí |
| 10490 | `A2016/5059` | `D2016/4` | Sí |
| 19295 | `A2017/5618` | `D2017/1` | Sí |
| 21191 | `A2018/846` | `D2018/1` | Sí |
| 21192 | `A2018/847` | `D2018/2` | Sí |
| 27587 | `A2019/240` | `D2019/1` | Sí |
| 45742 | `A2022/419` | `D2022/14` | Sí |
| 55642 | `A2024/114` | `D2024/1` | Sí |
| 58120 | `A2024/2531` | `D2024/4` | Sí |
| 59120 | `09-24` | `D2024/2` | Sí |
| 59121 | `09-24-2` | `D2024/3` | Sí |
| 63028 | `A2026/920` | `D2026/001` | Sí |

Els imports d'aquestes 17 factures són idèntics als dos costats. L'auditoria del 16/10 acredita que les excepcions D disposaven de traça d'aprovació. **No són candidates a importació nova**, ni s'ha de modificar retrospectivament la numeració ja fixada al SIF.

## Set files «absents» per `(tipus, any, ordre)` que ja tenen UUID SIF

| ID origen | Número original | Número existent a SIF | Observació |
|---:|---|---|---|
| 4556 | `A2015/4542` | `D2015/2` | Clau d'origen absent per renumeració |
| 4557 | `A2015/4542` | `D2015/3` | Clau d'origen absent per renumeració |
| 6249 | `A2016/820` | `D2016/2` | Clau d'origen absent per renumeració |
| 10271 | `A2016/4621` | `D2016/3` | Clau d'origen absent per renumeració |
| 55642 | `A2024/114` | `D2024/1` | Camp `ordre` nul |
| 59120 | `09-24` | `D2024/2` | Camp `ordre` nul |
| 59121 | `09-24-2` | `D2024/3` | Camp `ordre` nul |

En canvi, altres aliases A→D són **falsos positius de coincidència numèrica**: el número A original es troba al SIF associat a una altra factura. Comparar únicament per número pot ocultar el canvi i produir atribucions errònies.

## Les 495 files realment sense vincle de procedència SIF

| Conjunt | Files | Criteri |
|---|---:|---|
| Ja conegudes a l'auditoria del 16/10 | **430** | IDs d'origen fins a `65011` |
| — Emissor SL/sl fora de l'abast de l'associació | 121 | No importar com a Asso sense decisió d'emissor |
| — Rectificatives excloses com a duplicades | 3 | `R2024/3`, `R2024/57`, `R2024/58` (exclusió registrada anteriorment) |
| — Documents pendents de revisió històrica | 306 | Criteris de l'auditoria anterior; estat a revalidar per document |
| Nous respecte al SIF analitzat | **65** | IDs d'origen **65012–65083**, dates del 13 al 28/10/2026; 64 A i 1 R |
| **Total sense vincle** | **495** | No equival a importació autoritzada |

No s'ha reconstruït cap nova rectificativa, no s'han creat moviments de cobrament i no s'ha alterat la cadena fiscal.

## Dues anomalies addicionals a GESTIO

Les files d'ID **6376** (`A2016/948`) i **6377** (`A2016/947`) presenten `ordre` d'origen diferent del número visible i del `NUM_SEQ` SIF, tot i que el **número visible coincideix exactament** a GESTIO i SIF. Són discrepàncies de components del llegat, **no 2 factures absents ni renumeracions D**.

## Conseqüència tècnica per a UC-011

**El match correcte és `gestio.factures.id` ↔ `sif.fact_rels.SOURCE_TYPE='HISTORIC_WEB_FACTURES'` + `SOURCE_ID` ↔ `UUID_FACTURA`.** Després, contrastar número original/actual, data, imports, emissor, estat i evidència `APPROVED_LEGACY_ALIAS`. La coincidència `NUM_VISIBLE` sola no acredita identitat; si un alias és divergent sense traça aprovada, `REVIEW_REQUIRED`.

- **PR #870:** el comparador `HistoricalInvoiceTargetReconciliationIndex` fa primer el lookup per número i pot etiquetar erròniament aliases D com a absents quan la taula de claims encara no hi és. Cal fer prevaldre la relació `SOURCE_ID`/UUID al diagnòstic **sense relaxar el bloqueig d'importació**.
- **PR #1410:** mantenir aquest front fora dels SQL comercials/no fiscals; traspassar els IDs originals i no regenerar factures, cobrament ni hash. Els **65** nous s'han de tractar com a delta temporal de la càrrega històrica.
- `historical_invoice_legacy_coverage`: migració canònica ja present. Aplicar-la només després de preflight sobre MySQL i ledger; l'absència de la taula al dump no justifica crear nous documents.

**Estat:** comparació dels dumps completada. **NO-GO** d'importació, canvi de numeració, substitució de PDF o mutació fiscal sense conciliació individual, proves MySQL i autorització.