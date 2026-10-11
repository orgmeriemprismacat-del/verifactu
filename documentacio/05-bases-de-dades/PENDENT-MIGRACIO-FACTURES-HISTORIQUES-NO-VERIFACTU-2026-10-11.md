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

## 5. Criteris d'acceptació pendents

- [ ] Inventari real i adequadament autoritzat de `factures`, `facts_rels` i `inscripcions`; explicar cada estat `ESTAT`.
- [x] Corregir a la branca el mapping de `E_FACT` vs `EMESA_ABANS_COBRAMENT` i preparar tests de regressió. **Encara no validat per execució runtime**.
- [ ] Executar **PHP sense BD**: `php sif/tests/run-uc011-historical-payload-no-db.php` per validar el payload builder i la separació `E_FACT` / `EMESA_ABANS_COBRAMENT`. El runner s'ha preparat a la PR, però no s'ha executat aquí.
- [ ] Executar **suite d'integració amb MySQL dedicat**: `php sif/tests/run-tests.php` només amb `SIF_ENV=test`, servidor local i una BD `sif_test*` aïllada (el runner reinicialitza dades); revisar resultat real abans de desplegar.
- [ ] Auditar la semàntica i justificar explícitament l'indicador de cobrament de cada payload històric abans d'importar-lo.
- [ ] Validar identificador únic per factura original (emissor, sèrie, any, ordre, PK) i política multientitat.
- [ ] Construir la transformació llegat → payload UC-011, amb atribució exacta de matrícules, línies i documents; no inventar camps fiscals/IVA si no hi ha evidència.
- [ ] Separar imports originals del llibre real de cobraments/devolucions; conciliar pagaments acreditats.
- [ ] Garantir que cada factura importada té `ESTAT_AEAT=NO_VERIFACTU`, `ESTAT_FACTURA=HISTORICAL` i no provoca `fiscal_queue` ni `factura_registres`.
- [ ] Verificar idempotència, conflictes d'emissor/número, documents privats, hash de custòdia, permisos de vista/descàrrega i excepcions.
- [ ] Sincronitzar `web.fact_rels` només després d'identificar UUID i grup legítims i autoritzar la vista individual mitjançant `sif.fact_rels`.
- [ ] Reutilitzar scripts i proves UC-011; demostrar resultats en DEV/PRE amb dades sintètiques/protegides, amb prova de recuperació i aprovació fiscal abans de qualsevol càrrega real.

**L'estat d'aquesta tasca és PENDENT, però el codi bàsic d'importació històrica JA EXISTEIX.** No fer un segon importador ni una migració manual SQL directa. La PR #558 no executa ETL ni modifica bases de dades.
