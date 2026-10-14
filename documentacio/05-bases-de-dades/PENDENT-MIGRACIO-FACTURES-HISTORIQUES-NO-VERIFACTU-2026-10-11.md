> **CONTROL DE VIGÈNCIA — 14/10/2026:** [CORR-DADES-WEB-SIF-2026-10-14-01](ESTAT-MIGRACIO-HISTORICA-I-SYNC-WEB-SIF-2026-10-14.md). **SUPERADA PER l'estat del dump del 13/10/2026** la lectura d'aquest títol i de «projecció buida», «cap migració executada» o «PENDENT» com a estat actual de la càrrega històrica. Meriem confirma que el dump del **13/10 ja està poblat**; no repetir-ne la migració inicial ni aplicar un bootstrap de BD buida. El títol i el cos següents es conserven íntegres com a **fotografia de l'11/10/2026**, no com a ordre actual d'importació.
>
> **Pendents separats:** validar integritat/cobertura de les dades carregades no equival a fer la càrrega; el writer de noves factures i rectificatives correspon al front **#838, obert/draft i no fusionat al tall consultat**. No marcar l'històric `VERIFIED` en bloc ni atribuir-li `RECTIFICATION` sense evidència. Aquesta nota no certifica MySQL/E2E, no tanca la #561 i no autoritza cap canvi de dades, fiscalitat o desplegament. Vegeu la nota enllaçada per a la classificació P1 A/B i els SHA revisats.

# PENDENT — completar la migració de factures històriques (NO VERI*FACTU) i la sincronització WEB–SIF

**Data:** 11/10/2026. **Seguiment:** [issue #561](https://github.com/orgmeriemprismacat-del/verifactu/issues/561). **Origen:** PR #558.  
**Estat real:** components de migració **JA IMPLEMENTATS** al SIF; inventari físic d'origen, transformació automàtica `gestio.factures` + `gestio.facts_rels` + inscripcions, sincronització `web.fact_rels` i validació end-to-end **PENDENTS**. **NO-GO** per importar dades reals.

## 1. No reinventar la UC-011

Ja existeixen a `main`:

| Implementació | Funció existent |
| --- | --- |
| `sif/src/Service/HistoricalInvoiceInventoryService.php` | Inventaria `factures` llegat i compara amb factures SIF de procedència `HISTORIC_WEB_FACTURES` |
| `sif/src/Service/HistoricalInvoicePayloadBuilder.php` | Valida números, línies, totals, tipus, factures rectificatives i relacions |
| `sif/src/Service/HistoricalInvoiceMigrationPreflight.php` | Protecció de numeració global / emissor / seqüència |
| `sif/src/Service/HistoricalInvoiceMigrationService.php` | Orquestra la importació, idempotència, cobertura abans de pagament i auditoria |
| `sif/src/Repository/HistoricalInvoiceMigrationRepository.php` | Insereix històric a `sif.factura`, `factura_linia`, `fact_rels` i `factura_documents` quan correspon |
| `sif/scripts/inventory-historical-invoices.php`, `preflight-historical-invoices.php`, `preview-historical-invoice-migration.php`, `process-historical-invoice-migration.php` | Inventari, preflight, previsualització, procés de JSON; scripts CLI amb bloqueig explícit de producció en preflight/preview/process |
| `sif/tests/Integration/HistoricalInvoiceMigrationServiceTest.php`, `HistoricalInvoiceMigrationGovernanceTest.php` i altres proves UC-011 | Comproven classificació històrica, reintents, conflictes i absència de cua AEAT |

**Classificació ja existent al SIF:** `ESTAT_FACTURA='HISTORICAL'`, `ESTAT_AEAT='NO_VERIFACTU'`, `SOURCE_CHANNEL='MIGRACIO'`; els esdeveniments registren `HISTORICAL_NO_VERIFACTU`. No inventar un nou camp `LEGACY_NO_VERIFACTU` ni un segon servei importador sense justificació. El repositori existent **no crea** `factura_registres`, `fiscal_queue`, ni incrementa la cadena fiscal per mera importació històrica, segons el flux i les proves del projecte. **No està acreditada l'execució real contra bases de dades del servidor.**

## 2. Font llegat: noms i significats reals

| Taula/camp | Significat observat | Precaució |
| --- | --- | --- |
| `gestio.factures` | Capçaleres històriques, `id`, `factura_relacionada`, `tipus`, `any`, `ordre`, `num`, `entitat`, import, E_FACT | Font real de factures ja emeses, verificar dades |
| **`gestio.facts_rels`** | Identitat de relació `ID`, `FACTURA_RELACIONADA`, `TIPUS`, `ANY`, `ORDRE`, `ENTITAT`, `FORMA_PAGAMENT`, `ESTAT`, `E_FACT` | No confondre-la amb `web.fact_rels` ni `sif.fact_rels` |
| `gestio.inscripcions` (abans de separar) | `ID`, `FACTURA_RELACIONADA`, `ANY`, dades de curs | Reconstruir matrícules exactes, també grups de diversos anys |
| **nova** `web.fact_rels` | Una fila `FACTURA_RELACIONADA` × `SIF_UUID_FACTURA`, amb sincronització | És una **projecció** buida; no contenidor fiscal ni font de dades històriques |
| `sif.fact_rels` | `UUID_FACTURA`, `SOURCE_TYPE`, `SOURCE_ID`, `ID_FACTURA_LINIA`, `FACTURA_RELACIONADA` | Relació exacta per document/matrícula; no atribuir factura a tot el grup sense evidència |

**`gestio.facts_rels.ESTAT`** té tres valors documentats en el DDL antic:

- `no_generada`: factura no generada; **no importar com a factura ja emesa** sense verificar.
- `generada`: generada sense VERI*FACTU segons el comentari del DDL; **candidata** al flux històric, no és validació automàtica.
- `verifactu`: marcada com a generada amb VERI*FACTU; **no classificar com a `NO_VERIFACTU`** sense comprovacions del registre fiscal i conciliació SIF/AEAT.

La classificació ha de tenir en compte igualment data real d'emissió, període de tall, capçaleres originals i documents. Una etiqueta local per si sola no certifica res davant de l'AEAT.

## 3. Bloquejos concrets detectats al codi

1. **E_FACT: correcció aplicada a la PR #558; verificació runtime PENDENT.** El DDL llegat defineix `factures.E_FACT` com a factura electrònica, no com a factura emesa abans de cobrar. `HistoricalInvoicePayloadBuilder` ja desa l'indicador electrònic separadament de `emesa_abans_cobrament`; **exigeix un valor explícit** de `emesa_abans_cobrament` quan `E_FACT=1`. `HistoricalInvoiceMigrationService` només reclama cobertura de matrícula amb `emesa_abans_cobrament=1`, i l'inventari deixa de comparar implícitament tots dos flags. S'han afegit tests unitaris i d'integració, però **encara no s'han executat en aquesta sessió**. La semàntica concreta de cada factura històrica i la transformació ETL continuen pendents de confirmar abans de càrregues reals.
2. **La relació d'inscripcions no es reconstrueix sola (P0).** El payload per defecte crea `SOURCE_TYPE='HISTORIC_WEB_FACTURES'` amb `SOURCE_ID=legacy_id`; les relacions `INSCRIPCIO` s'han de construir a partir de la font amb política de permisos i cardinalitat. Una matrícula d'un grup no és necessàriament present en totes les factures del grup.
3. **Migració multientitat/numeració (P0).** `factura.NUM_VISIBLE` és globalment únic; el preflight bloqueja números reclamats per un altre emissor. L'idempotència per defecte basada només en número visible tampoc distingeix emissors. Resoldre la convivència i identitats originals abans de migrar dues entitats.
4. **`facts_rels.ESTAT` encara no s'incorpora automàticament al filtre de l'inventari SIF.** L'inventari existent consulta `factures`; necessita una capa de correlació amb `facts_rels` per distingir generades/no generades/possibles VERI*FACTU.
5. **No hi ha ETL de correlació completa ni sincronització de projecció WEB verificades.** `process-historical-invoice-migration.php` accepta un JSON normalitzat; no consta un procés E2E que llegeixi totes les taules antigues i ompli `web.fact_rels` amb identitats SIF verificades.
6. **Pagaments i rectificatives.** `forma_pagament` i `data_pagament` de l'històric no són prova de moviment bancari. No crear `payment_transaction`/devolucions sense evidència. La sèrie R no permet inferir de manera fiable R1–R5 ni substitució versus diferències; separar el procediment fiscal de qualsevol reemborsament.

## 4. Esquema de conciliació que hem d'obtenir

```text
gestio.factures (capçalera històrica)
    |  coincidència documental controlada: TIPUS/ANY/ORDRE/ENTITAT
gestio.facts_rels (ESTAT, grup, E_FACT, referències)
    |  FACTURA_RELACIONADA amb àmbit verificat (any, emissor...)
gestio.inscripcions  --->  llista real d'inscripcions que cobreix el document
    |  ETL determinista, amb evidència i excepcions
UC-011 del SIF (HISTORICAL / NO_VERIFACTU)
    |  sif.factura + sif.factura_linia + sif.fact_rels + documents privats
    |  sense registre fiscal/AEAT per mera migració
web.fact_rels (projecció grup × UUID SIF, només després de verificació)
```

**Atenció:** `FACTURA_RELACIONADA` és una referència de negoci, **no** el número de factura fiscal. No usar `IDPAG` per deduir l'UUID ni la propietat personal de la factura. No fer FK entre hosts. Mantenir `gestio.facts_rels` i `gestio.factures` intactes fins a conciliació completa.

### Diagnòstic només lectura preparat

`gestio/database/diagnostics/2026_10_11_historic_invoices_relation_readonly.sql`

Conté preguntes SQL sobre estats, documents orfes, duplicats de numeració, grups reutilitzats, discrepàncies de `E_FACT` i agrupadors, sense alterar dades. **No s'ha executat.** Cal fer-lo anar en una còpia autoritzada de l'esquema llegat, no contra `gestio_dev` buida ni contra producció per defecte.

`sif/database/diagnostics/2026_10_11_historical_no_verifactu_reconciliation_readonly.sql` — consulta complementària a SIF: inconsistències `HISTORICAL/NO_VERIFACTU`, presència indeguda de registres/cua AEAT, procedència `HISTORIC_WEB_FACTURES`, duplicacions, cobertura per inscripció i assignacions de pagament. **NO executat**. Com que les bases poden estar en hosts diferents, comparar els resultats en un procés autoritzat, no mitjançant una FK o JOIN entre servidors.

### Classificació preliminar llegat (sense migració)

`gestio/database/diagnostics/2026_10_11_historic_invoice_eligibility_readonly.sql`: classifica cada capçalera històrica segons les relacions `facts_rels`, l'estat `generada`/`no_generada`/`verifactu`, grup, numeració i emissor. Només retorna `PRELIMINARY_CANDIDATE_MANUAL_REVIEW` quan les dades bàsiques són coherents; **no dóna cap autorització de càrrega**. Requereix encara evidència de document, normativa, dades fiscals exactes, inscripcions efectives i aprovació humana. Les factures `E_FACT=1` queden a `REVIEW_ELECTRONIC_TIMING_EVIDENCE` fins a establir l'indicador explícit `emesa_abans_cobrament`.

## 5. Adaptador llegat → payload UC-011 (implementat a PR #558, només preparació)

El nou `sif/src/Service/HistoricalInvoiceLegacyPayloadAdapter.php` és un component **pur i sense accés a MySQL**. Accepta una fila de `gestio.factures`, les files documentals corresponents de `gestio.facts_rels` i un conjunt d'evidències fiscals verificades; retorna un **payload normalitzat per `HistoricalInvoicePayloadBuilder` i metadades de procedència**, sense executar `HistoricalInvoiceMigrationService` ni tocar dades. Encara **no** hi ha procés que recuperi les dades dels servidors i invoqui aquest adaptador en lots, ni permisos/autorització final per a una càrrega real.

### Contracte d'entrada

| Origen | Camps que s'utilitzen | Condició |
| --- | --- | --- |
| `gestio.factures` | `id`, `num`, `tipus`, `any`, `ordre`, `entitat`, `factura_relacionada`, `data`, `import`, `E_FACT`, `cif` quan existeix | Identitat fiscal/documental consistent i import total comparable |
| `gestio.facts_rels` | `ID`, `TIPUS`, `ANY`, `ORDRE`, `ENTITAT`, `FACTURA_RELACIONADA`, `ESTAT` | Totes les files passades han de correspondre al mateix document i ser `generada`; mai `no_generada`/`verifactu` |
| Evidència humana / documental | `original_invoice_verified`, `non_verifactu_verified`, `fiscal_details_verified`, `issuer_mapping_verified`, `issuer_legacy_entity`, `reviewer_id`, `review_reference` | Cal identificar responsable i referència documental; no es dedueix cap prova de l'estat llegat |
| Evidència fiscal revisada | `issuer`, `billing`, `fiscal_type`, `totals`, `lines` | Mai inferir R1–R5, exempció, quotes, línies o emissor des del total o codi `ENTITAT` |
| Evidència temporal | `emesa_abans_cobrament` explícit `0` o `1` | Independent de `E_FACT`; `E_FACT` només representa factura electrònica |
| Inscripcions del document | `verified_inscription_ids` i `per_document_inscriptions_verified=true` només quan s'han validat | No s'afegeix cap `INSCRIPCIO` a partir de `FACTURA_RELACIONADA` sol |

**Bloqueig P0 de rectificatives antigues:** el nou adaptador **rebutja qualsevol document de sèrie `R`**, encara que el seu subtipus s'hagi informat, perquè el repositori actual `HistoricalInvoiceMigrationRepository` no reconstrueix automàticament la fila de `sif.factura_rectificacio` ni el mode de rectificació respecte de l'original. Cal conciliar emissor/número/UUID original i el mode real abans d'habilitar aquest import. No interpretar la sèrie `R` com una devolució de diners ni deduir R1–R5 sense prova.

**Sortida:** `read_only=true` amb les relacions canòniques del SIF, `payment_status='UNKNOWN'` (no inventa cobraments) i una clau d'idempotència d'origen amb entitat i ID. Els UUID de SIF no es creen fins a un flux posterior autoritzat d'importació. Els documents històrics també han de superar els controls de custòdia i integritat. **Aquesta preparació NO és un certificat fiscal ni un GO per migrar.**

Els casos de regressió de `sif/tests/Unit/HistoricalInvoiceLegacyPayloadAdapterTest.php` cobreixen estats exclosos, grups/numeració incompatibles, totals, emissor, NIF del destinatari, revisió identificable, relacions múltiples, factures rectificatives i absència d'atribució automàtica a inscripcions. El runner `php sif/tests/run-uc011-historical-payload-no-db.php` ara executa tant les proves del `HistoricalInvoicePayloadBuilder` com les de l'adaptador. **Les proves no han estat executades encara en aquesta sessió.**

**Previsualització offline disponible (només CLI, sense connexió SIF ni DB):**

```bash
php sif/scripts/preview-legacy-invoice-uc011.php sif/tests/fixtures/uc011-legacy-preview.synthetic.json
php sif/tests/run-uc011-historical-payload-no-db.php
```

La primera ordre llegeix una mostra **fictícia** i retorna únicament metadades de validació, sense imprimir NIF, noms, línies, imports, adreces ni rutes dels documents. No envia res a AEAT, no fa `INSERT` i retorna `ready_for_import=false`. Per a dades reals, el JSON ha d'estar en espai privat, fora del webroot i fora del repositori; cal gestionar autoritzacions, protecció de dades i eliminació segura dels fitxers temporals. Les ordres estan documentades, però **no s'han executat aquí**.

**Important per a registres ja importats:** el nou adaptador proposa una clau `HISTORIC|LEGACY:<ENTITAT>:<ID>`, diferent de l'antiga clau per número. Abans d'usar-lo sobre dades existents, cal conciliar `HISTORIC_WEB_FACTURES/SOURCE_ID` i `NUM_VISIBLE` per no reimportar factures, ni crear conflictes de numeració en SIF. El preflight del SIF continuarà bloquejant col·lisions.

## 6. Índex de conciliació llegat per lots — implementat i provat localment (sense BD)

La PR #558 incorpora `sif/src/Service/HistoricalInvoiceLegacyBatchIndex.php`. Rep dues col·leccions completes de files **ja exportades** de `gestio.factures` i `gestio.facts_rels` i construeix un índex de correspondències per **TIPUS + ANY + ORDRE + ENTITAT**, sense consultar cap servidor. No retorna noms, NIF, imports ni observacions, només identificadors tècnics i estats.

- **No és una selecció automàtica de factures a importar:** `read_only=true`, `ready_for_import=false` i `eligible_for_import=false` a *tots* els resultats, inclosos els marcats `READY_FOR_DOCUMENT_REVIEW`.
- Detecta `NO_MATCHING_RELATIONS`, relacions òrfenes, `NOT_GENERATED_REVIEW`, `POSSIBLE_VERIFACTU_REVIEW`, grups discrepants, identitats duplicades i `RECTIFICATION_LINKAGE_REVIEW`.
- Identifica col·lisions de numeració fiscal **global** entre emissors i formats amb zeros diferents; una factura `A2024/000123` i una `A2024/123` comparteixen sèrie, any i seqüència i no són dos números nous independents.
- Requereix un **inventari complet de les fonts per al període i els emissors inclosos**. Un extracte parcial pot amagar duplicats, factures que només consten en un costat o noves col·lisions. La concordança amb el SIF actual, `sif.fact_rels`, factures ja importades i inscripcions reals és encara PENDENT.
- Manté bloquejada la sèrie `R` fins a reconciliar la rectificació original i `sif.factura_rectificacio`. Cap resultat modifica una taula ni emet registres.

### Prova local executada i com reproduir-la

**11/10/2026, PHP CLI 8.4.24**, entorn local aïllat, només el component nou i els seus tests de classificació, sense connexió a MySQL ni a GitHub Actions: **9 PASS / 0 FAIL**, comprovació de sintaxi PHP PASS. La versió provada del component i de la classe de test coincideix per longitud i hash FNV-1a amb els fitxers publicats a GitHub (`0d3ca030` i `94d3873d`). La prova del CLI de lot sintètic també ha retornat una factura en `READY_FOR_DOCUMENT_REVIEW`, una altra en `RECTIFICATION_LINKAGE_REVIEW`, amb `ready_for_import=false`.

```bash
php -l sif/src/Service/HistoricalInvoiceLegacyBatchIndex.php
php -l sif/tests/Unit/HistoricalInvoiceLegacyBatchIndexTest.php
php sif/tests/run-uc011-batch-index-no-db.php
php sif/scripts/preview-legacy-invoice-batch-uc011.php \
  sif/tests/fixtures/uc011-legacy-batch.synthetic.json
```

El runner específic del repositori s'ha incorporat, però **no s'ha executat aquesta ordre exacta des d'un clon complet**: la prova local va usar un bootstrap mínim equivalent per carregar les mateixes classes. El runner `run-uc011-historical-payload-no-db.php` també inclou aquestes proves i les de l'adaptador/builders, que **encara no s'han executat en conjunt**. Les proves MySQL de la UC-011 segueixen pendents.

## 7. Criteris d'acceptació pendents

- [x] Preparar i provar localment l'índex de correspondència per lots (9 PASS / 0 FAIL, només PHP sense MySQL); no considerar aquest PASS com a GO d'importació.
- [ ] Inventari real i adequadament autoritzat de `factures`, `facts_rels` i `inscripcions`; explicar cada estat `ESTAT`.
- [x] Corregir a la branca el mapping de `E_FACT` vs `EMESA_ABANS_COBRAMENT` i preparar tests de regressió. **Encara no validat per execució runtime**.
- [ ] Executar **PHP sense BD**: `php sif/tests/run-uc011-historical-payload-no-db.php` per validar el payload builder i la separació `E_FACT` / `EMESA_ABANS_COBRAMENT`. El runner s'ha preparat a la PR, però no s'ha executat aquí.
- [ ] Executar **suite d'integració amb MySQL dedicat**: `php sif/tests/run-tests.php` només amb `SIF_ENV=test`, servidor local i una BD `sif_test*` aïllada (el runner reinicialitza dades); revisar resultat real abans de desplegar.
- [ ] Auditar la semàntica i justificar explícitament l'indicador de cobrament de cada payload històric abans d'importar-lo.
- [ ] Validar identificador únic per factura original (emissor, sèrie, any, ordre, PK) i política multientitat.
- [ ] **P0 rectificatives:** establir i provar correspondència entre factura R històrica, factura original, tipus/mode fiscal i `sif.factura_rectificacio`; fins llavors l'adaptador rebutja tota sèrie R.
- [x] Preparar **adaptador pur i fail-closed** llegat → payload UC-011 amb evidència explícita, sense inferir matrícules, IVA, imports o tipus; proves unitàries escrites, encara NO executades.
- [ ] Integrar dades reals autoritzades amb l'adaptador: lectura només de l'origen, conciliació amb documents SIF existents, atribució exacta de matrícules i línies, proveïment/custòdia documental i gestor de lots idempotent.
- [ ] Separar imports originals del llibre real de cobraments/devolucions; conciliar pagaments acreditats.
- [ ] Garantir que cada factura importada té `ESTAT_AEAT=NO_VERIFACTU`, `ESTAT_FACTURA=HISTORICAL` i no provoca `fiscal_queue` ni `factura_registres`.
- [ ] Verificar idempotència, conflictes d'emissor/número, documents privats, hash de custòdia, permisos de vista/descàrrega i excepcions.
- [ ] Sincronitzar `web.fact_rels` només després d'identificar UUID i grup legítims i autoritzar la vista individual mitjançant `sif.fact_rels`.
- [ ] Reutilitzar scripts i proves UC-011; demostrar resultats en DEV/PRE amb dades sintètiques/protegides, amb prova de recuperació i aprovació fiscal abans de qualsevol càrrega real.

**L'estat d'aquesta tasca és PENDENT, però el codi bàsic d'importació històrica JA EXISTEIX.** No fer un segon importador ni una migració manual SQL directa. La PR #558 no executa ETL ni modifica bases de dades.