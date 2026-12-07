> **CONTROL DE VIGÈNCIA — 07/12/2026 · CORR-DADES-WEB-SIF-2026-10-14-01:** [estat de migració, conciliació i writer](ESTAT-MIGRACIO-HISTORICA-I-SYNC-WEB-SIF-2026-10-14.md). La càrrega inicial de `WEB.fact_rels` està feta segons la responsable i el dump DEV del 13/10 ja estava poblat; no repetir la importació ni aplicar bootstrap sobre dades existents. La conciliació històrica (cobertura, integritat, origen, UUID, duplicats i `SYNC_STATE`) és un front separat i no acreditat íntegrament. El writer de noves factures i rectificatives de la [PR #838](https://github.com/orgmeriemprismacat-del/verifactu/pull/838) es va fusionar el 15/10/2026; codi present a main, activació i proves reals per entorn no acreditades en aquesta revisió. **SUPERADA PER aquesta actualització** la lectura de les afirmacions antigues de càrrega inicial pendent o writer absent/no integrat. El cos inferior és una fotografia datada; no s'anul·len els riscos, contractes o controls vigents. No fer `VERIFIED` massiu, no inferir cobertura completa ni autoritzar desplegament.

> **CONTROL DE VIGÈNCIA (14/10/2026) — ESTAT DE MIGRACIÓ SUPERAT PER [Matriu canònica P1 WEB–PAY–SIF](../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md).** Segons la responsable, la migració de `WEB.fact_rels` **ja s'ha efectuat**: les afirmacions de l'11/10 «DDL candidat / no executat» són històriques, no un pendent actual. **El contracte de dades grup de FACTURA_RELACIONADA ↔ UUID SIF continua vigent**. Resten comprovació de files/índexs/duplicats, procedència, projecció i conciliació amb `sif.fact_rels`; l'auditoria del 14/10 no té lectura de la BD.

# Contracte actual: `web.fact_rels` = factura relacionada ↔ UUID de factura SIF

Data: 11/10/2026. **Decisió de la responsable més recent, que substitueix els dissenys previs `SOURCE_ID` o `IMPORT_EFECTE_NET` a WEB.**
Estat: **DDL candidat GitHub** a PR #558; sense execució MySQL ni servei PHP E2E.

## 1. Responsabilitat i cardinalitat

**Una fila a WEB vincula un valor `FACTURA_RELACIONADA` amb UNA factura emesa (`SIF_UUID_FACTURA`).**
No és una fila per inscripció ni una fila per línia de factura.

- `web.inscripcions.FACTURA_RELACIONADA` (existent) assigna les inscripcions a un grup de negoci.
- `web.fact_rels.FACTURA_RELACIONADA` identifica aquest mateix grup, amb tantes files com factures del SIF vinculades.
- `web.fact_rels.SIF_UUID_FACTURA` identifica el document fiscal concret confirmat.
- `sif.fact_rels`, **que conserva `SOURCE_TYPE`, `SOURCE_ID` i `ID_FACTURA_LINIA`**, és el lloc on el SIF conserva la vinculació exacta entre factura, línia i inscripció.
- `sif.factura_rectificacio` determina quina rectificativa rectifica quina factura i el mode fiscal; no inferir-ho només pel nombre de files.
- Una factura agrupada pot cobrir diverses inscripcions; una inscripció pot estar afectada per diverses factures relacionades pel mateix grup; **no crear UNIQUE a `FACTURA_RELACIONADA`**.

### Exemple esquemàtic, UUID ficticis

`inscripcions`:

| ID | FACTURA_RELACIONADA |
| ---: | ---: |
| 120 | 4500 |
| 121 | 4500 |
| 122 | 4501 |

`web.fact_rels`:

| FACTURA_RELACIONADA | SIF_UUID_FACTURA | TIPUS_DOCUMENT |
| ---: | --- | --- |
| 4500 | UUID-A | INVOICE |
| 4500 | UUID-B | RECTIFICATIVA |
| 4501 | UUID-C | INVOICE |

La consulta dels **documents vinculats al grup 4500** retorna UUID-A i UUID-B, tant per la matrícula 120 com per la 121. **No certifica que totes dues matrícules apareguin fiscalment a cada document.** Per mostrar/descartar a nivell d'alumne, cal el resultat autenticat de consulta SIF (incloses línies i `sif.fact_rels.SOURCE_ID`).

## 2. Camps autoritzats en el candidat WEB

| Camp | Funció |
| --- | --- |
| `ID` | Identitat local del vincle |
| `FACTURA_RELACIONADA` (NOT NULL) | Grup legacy per a la cerca `inscripcions ↔ grup` |
| `SIF_UUID_FACTURA` (NOT NULL) | UUID d'una **factura ja emesa** i confirmada pel SIF |
| `TIPUS_DOCUMENT` | `INVOICE` o `RECTIFICATIVA` (família del document, independent del signe econòmic) |
| `FORMA_PAGAMENT` (NULL) | Informació opcional de forma prevista quan es va emetre; **no és la font de veritat del pagament real** |
| `SYNC_STATE` | `PENDING`, `VERIFIED`, `REVIEW_REQUIRED` — **estat del vincle WEB/SIF**, no de la factura |
| `IDEMPOTENCY_KEY` | Deduplicació de la creació/sincronització de la relació |
| `CREATED_AT`, `UPDATED_AT` | Evidència cronològica |

**No guardar** `SOURCE_ID`, `SOURCE_TYPE`, `SIF_RELATION_ID`, `IDPAG`, `DS_ORDER`, imports, signatura d'import, detall de línia, `MODE_RECTIFICACIO`, estats fiscals/AEAT, estats de cobrament, `SUPERSEDES_ID`, `CORRECTION_REASON` ni `ACTOR_ID` dins el pont. Serien dades d'una matrícula individual, del pagament o de la factura fiscal, **no de la relació grup-document**. Consulteu-les via SIF, que manté les taules canòniques.

`TIPUS_DOCUMENT` és una pista de presentació del document retornat pel SIF, no una manera d'aplicar rectificacions o calcular saldo. `FORMA_PAGAMENT` es pot deixar `NULL`; els cobraments fraccionats, mixtos o devolucions no es poden representar fidelment en un sol varchar.

## 3. Flux de factura manual emesa des d'INTRANET

1. INTRANET selecciona les inscripcions i resol el seu grup `FACTURA_RELACIONADA`. Si no existeix o és ambigu, **no crear l'enllaç WEB de grup** fins que es resolgui de forma idempotent i traçable.
2. INTRANET/SIF emet la factura per la seva API protegida i només després rep `UUID_FACTURA` confirmat. No usar WEB com a emissor fiscal.
3. SIF registra el document, les línies i les relacions exactes d'origen al seu `fact_rels`. El pont WEB no reemplaça aquests enllaços.
4. WEB escriu una fila `(FACTURA_RELACIONADA, SIF_UUID_FACTURA, TIPUS_DOCUMENT, ...)` amb `IDEMPOTENCY_KEY`. Si el SIF és correcte però el write WEB falla, la cua/reconciliació ha de poder refer l'enllaç sense emetre una segona factura.
5. La projecció passa a `VERIFIED` **només després** de verificar per API que el document pertany al grup/operació autoritzat. En discrepàncies: `REVIEW_REQUIRED`, sense UPDATE silenciós d'una factura emesa.
6. Correccions de grup: **no** editar UUID o grup silenciosament ni eliminar el vincle antic. Abans d'activar correccions manuals, implementar un historial immutable separat amb valor anterior/nou, actor, motiu, data i resultat de verificació SIF; fins llavors, marcar `REVIEW_REQUIRED` i aturar la reparació. Una rectificativa fiscal es gestiona exclusivament al SIF.

**Atenció UC-004:** `InvoiceBeforePaymentServerPayloadAssembler` actual genera `source_id` per inscripció però **no genera ni propaga un `FACTURA_RELACIONADA`**. El SIF encara pot vincular matrícula→factura correctament. Si WEB necessita aquest nou pont per una factura manual/abans de pagament, falta un generador/projecció de número d'agrupació validat. No assignar-ne un d'inventat retroactivament.

## 4. Límits i comprovacions obligatòries

- **Factura parcial del grup:** si `FACTURA_RELACIONADA=4500` agrupa dues persones però un UUID és només d'una, la consulta WEB per grup retornaria igualment l'UUID per totes dues. **La pantalla individual i els permisos de descàrrega han de consultar el SIF per font/línia i verificar actor.** No identificar personalment una factura a partir només de grup.
- **Grup absent:** sense `FACTURA_RELACIONADA` no hi ha unió automàtica per aquest pont; recórrer a la relació per inscripció del SIF fins que el número de grup existeixi.
- **Reutilització de números:** abans de migrar, verificar si `FACTURA_RELACIONADA` és únic en el seu àmbit de negoci entre anys/entitats. L'antiga `facts_rels` tenia `ANY` i `ENTITAT`: cal determinar si es podria confondre un mateix número de grup reutilitzat. Si és així, cal incorporar l'àmbit al contracte **abans de desplegar**.
- **Imports i devolucions:** no guarden a WEB. Per dades fiscals: `sif.factura`, `factura_linia`, `factura_rectificacio`; per cobraments i devolucions: `payment_transaction`, `payment_allocation` i resta del llibre de fons. Una rectificativa no és necessàriament negativa, i una rectificativa fiscal **no implica una devolució de diners**.
- **Duplicats:** la `IDEMPOTENCY_KEY` és única a la taula. L'aplicació també ha de detectar reintents amb payload diferent i duplicats operatius `(FACTURA_RELACIONADA, SIF_UUID_FACTURA)`. No establir encara UNIQUE d'aquest parell fins a definir el tractament de dades prèvies i el mecanisme auditat de reconciliació; les correccions no disposen de `SUPERSEDES_ID` ni de l'estat `SUPERSEDED`.
- **No desplegar:** els SQL DEV/PRE candidats són estructurals. No tenim aquí evidència d'execució MySQL, backfill de grups, API de sincronització ni proves E2E. La PR es manté DRAFT.

## 5. Migració històrica NO VERI*FACTU — PENDENT de conciliació

La UC-011 del SIF **ja existeix**: importa a `sif.factura`, `factura_linia`, `fact_rels` i documents, amb `ESTAT_FACTURA='HISTORICAL'`, `ESTAT_AEAT='NO_VERIFACTU'` i `SOURCE_CHANNEL='MIGRACIO'`. Els tests contemplen absència de `fiscal_queue` i `factura_registres` per la mera importació. **No cal crear un camp `LEGACY_NO_VERIFACTU` ni un segon importador.**

**PENDENT, issue #561:** correlacionar `gestio.factures`, `gestio.facts_rels` (`no_generada`/`generada`/`verifactu`), inscripcions i la projecció `web.fact_rels`. Bloquejos: semàntica contradictòria d'`E_FACT`, numeració multientitat i atribució personal d'una factura parcial de grup. Cap migració real acreditada. [Pla](PENDENT-MIGRACIO-FACTURES-HISTORIQUES-NO-VERIFACTU-2026-10-11.md) · [SQL només lectura](../../gestio/database/diagnostics/2026_10_11_historic_invoices_relation_readonly.sql).

## 6. Enllaços als SQLs

- `web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql` — esquema WEB DEV 66 taules.
- `web/database/schema-candidates/web_pre_separated_candidate_2026-10-11.sql` — WEB PRE mateix contracte.
- `web/database/diagnostics/2026_10_11_web_domain_split_66_postflight_readonly.sql` — comprovacions només lectura.
- `gestio/database/schema-candidates/gestio_dev_admin_historic_candidate_2026-10-11.sql` — 14 taules administratives/històriques sense `fact_rels` de grup.
