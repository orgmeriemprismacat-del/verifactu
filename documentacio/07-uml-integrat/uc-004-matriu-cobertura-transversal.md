# UC-004 · Matriu de cobertura transversal entre canals

**Data de tall:** 2026-10-08  
**Objectiu:** definir què pot considerar-se cobertura fiscal incompatible sobre una mateixa `INSCRIPCIO/ORIGIN` abans d'implantar un claim/lock transversal compartit entre canals.

> Aquesta matriu és deliberadament conservadora. Quan el model actual no conté prou informació per distingir una doble cobertura legítima d'una duplicació fiscal, el resultat és `NEEDS_REVIEW`, no una emissió automàtica.

## 1. Regla base executable

La cobertura transversal només es calcula sobre relacions directes:

- `SOURCE_TYPE = INSCRIPCIO`;
- `RELATION_TYPE = ORIGIN`;
- `SOURCE_ID = ID_INSC`.

Relacions auxiliars com `PARTICIPANT` no són un claim fiscal d'origen i no han de bloquejar UC-004.

## 2. Matriu

| Situació existent sobre la mateixa inscripció | Detecció actual | Decisió UC-004 | Motiu |
| --- | --- | --- | --- |
| Cap `INSCRIPCIO/ORIGIN` fiscal | cap fila | **CLEAR / PERMETRE** | No hi ha cobertura prèvia |
| Mateixa factura UC-004, mateixa idempotency key i claim UC-004 | factura INTRANET + `EMESA_ABANS_COBRAMENT=1` + claim coincident | **SAME_OPERATION / PERMETRE REÚS** | Reintent idempotent, mateix UUID/número |
| Factura d'un altre canal amb `INSCRIPCIO/ORIGIN` | `fact_rels + factura` | **NEEDS_REVIEW / BLOQUEJAR** | Pot ser doble cobertura fiscal |
| Factura INTRANET diferent amb una altra clau | `INSCRIPCIO/ORIGIN` aliè | **NEEDS_REVIEW / BLOQUEJAR** | Operació fiscal diferent |
| Factura històrica/migrada amb origen directe | `INSCRIPCIO/ORIGIN` | **NEEDS_REVIEW / BLOQUEJAR** | No es pot assumir que sigui substituïble o no fiscal |
| Rectificativa de la factura original | `RECTIFICATIVA/RECTIFIES` | **NO COMPETEIX COM A NOU ORIGIN** | La rectificativa modifica una factura existent; no reclama de nou la inscripció |
| Relació auxiliar `INSCRIPCIO/PARTICIPANT` | no entra a la consulta de cobertura | **IGNORAR PER COVERAGE** | Participació/visibilitat no equival a origen fiscal |
| Quotes/cobraments manuals sobre una factura existent | múltiples `payment_transaction/payment_allocation` sobre el mateix UUID | **NO CREA NOU CLAIM FISCAL** | El fraccionament és només econòmic; la cobertura fiscal continua sent la mateixa factura |
| Curs Redsys fraccionat | diversos `DS_ORDER`; cada fracció genera una factura per l'import actual sobre la mateixa `INSCRIPCIO/ORIGIN` | **COBERTURA PARCIAL LEGÍTIMA ENTRE FACTURES DEL MATEIX FLUX; UC-004 = NEEDS_REVIEW** | El llegat ja generava una fila fiscal per fracció i el SIF actual manté factura+pagament per ordre; un claim global necessita capacitat/import, no UNIQUE exclusiva |
| Split payer amb dos receptors/pagadors i factures fiscals parcials | **no hi ha circuit dedicat suportat**; l'auditoria detecta múltiples `BILLING_NIF_CIF` sobre el mateix `INSCRIPCIO/ORIGIN`; el builder manual genèric pot acceptar `relations` arbitràries | **NEEDS_REVIEW / `MULTI_BILLING_ORIGIN_REVIEW`** | No s'ha de considerar funcionalitat suportada. Fins existir política explícita, qualsevol multi-billing sobre un mateix origin és revisió obligatòria |
| USOC alumne | `INSCRIPCIO/ORIGIN`, canal REDSYS | **COBERTURA DIRECTA / BLOQUEJA UC-004** | La factura de l'alumne és la cobertura fiscal principal de la inscripció |
| USOC entitat | `INSCRIPCIO/USOC_ENTITY`, vinculada a factura alumne | **AUXILIAR / NO CREA SEGON ORIGIN** | És cofinançament explícit; no ha de competir com un segon claim `ORIGIN` |
| Grup / empresa amb participants | cada participant queda com `INSCRIPCIO/ORIGIN` | **COBERTURA DIRECTA / BLOQUEJA UC-004 PER PARTICIPANT** | La factura de grup cobreix fiscalment cadascuna de les inscripcions participants |
| Pack | relació `PACK` + cada component com `INSCRIPCIO/ORIGIN` | **COBERTURA DIRECTA / BLOQUEJA UC-004 PER COMPONENT** | El pack és una factura agregada, però cada curs/inscripció component conserva origin fiscal directe |
| Factura original posteriorment `RECTIFIED` | conserva `INSCRIPCIO/ORIGIN` històric | **NEEDS_REVIEW PER UC-004** | La rectificació no allibera genèricament l'origen; una reemissió ha de passar pel flux fiscal explícit |
| Canvi de curs amb `RECTIFY_AND_REISSUE` | original + rectificativa + factura reemesa | **CLAIM ORIGINAL CONSERVAT; NOU ORIGIN AL DESTÍ** | La fase acadèmica exigeix que la factura reemesa cobreixi `target_enrollment_id` com `INSCRIPCIO/ORIGIN` |
| Cancel·lació/anul·lació sense resolució fiscal explícita | si existeix factura, `EnrollmentCancellationExecutionService` exigeix resolució fiscal abans de completar la baixa | **NEEDS_REVIEW / NO ALLIBERA ORIGIN** | Refund o cancel·lació acadèmica no fan l'origen reutilitzable; rectificació conserva genealogia i pot deixar la cobertura `SUPERSEDED` |

## 3. Comportament fail-closed actual

`CrossChannelCoverageClassifier`:

1. extreu els `INSCRIPCIO/ORIGIN` que UC-004 vol cobrir;
2. consulta cobertura fiscal prèvia;
3. retorna `CLEAR` si no n'hi ha;
4. retorna `SAME_OPERATION` només quan coincideixen:
   - la mateixa idempotency key;
   - el claim `invoice_before_payment_coverage`;
   - `EMESA_ABANS_COBRAMENT=1`;
   - canal `INTRANET`;
5. qualsevol altra cobertura directa retorna `NEEDS_REVIEW` amb `EXISTING_CROSS_CHANNEL_FISCAL_COVERAGE`;
6. la resposta diagnòstica inclou el `total` de cada factura existent i `existing_total`, suma exacta en cèntims de la cobertura trobada. Aquesta suma **no** s'interpreta encara com a capacitat disponible.

Això evita assumir que una cobertura aliena és compatible.

## 4. Condició per implantar el claim/lock transversal compartit

No s'ha de crear una `UNIQUE (SOURCE_TYPE, SOURCE_ID)` global sobre `fact_rels`.

Abans cal un contracte de claim que pugui representar com a mínim:

- origen fiscal (`INSCRIPCIO`);
- operació propietària;
- canal;
- factura/UUID;
- tipus de cobertura;
- import o proporció coberta quan existeixi split payer;
- estat del claim;
- motiu d'excepció;
- referència a factura original en rectificacions;
- idempotency key;
- timestamps i actor/auditoria.

### Política mínima de concurrència

Per a una emissió ordinària o UC-004:

1. obrir transacció;
2. adquirir/crear el claim de l'origen fiscal;
3. si existeix un claim incompatible → `409 / NEEDS_REVIEW`;
4. si és el mateix claim idempotent → reús;
5. si la matriu declara una excepció legítima → exigir metadades específiques i auditar la decisió;
6. només després reservar/confirmar la cobertura fiscal corresponent.

El claim ha de compartir el mateix domini transaccional que la creació de la factura o tenir un protocol d'idempotència/compensació equivalent; una comprovació prèvia sense lock no elimina la cursa entre dos canals concurrents.

## 5. Estat

- **Classificador fail-closed:** IMPLEMENTAT.
- **Filtre estricte `INSCRIPCIO/ORIGIN`:** IMPLEMENTAT a la branca de tancament.
- **Reús exacte UC-004:** IMPLEMENTAT.
- **Relacions `INSCRIPCIO/PARTICIPANT` ignorades per coverage:** IMPLEMENTAT + TEST.
- **Rectificatives `RECTIFICATIVA/RECTIFIES` fora del claim d'origen:** IMPLEMENTAT + TEST.
- **Cobertura històrica/migrada amb `INSCRIPCIO/ORIGIN`:** BLOQUEIG `NEEDS_REVIEW` + TEST.
- **Origin `RECTIFIED`:** continua en `NEEDS_REVIEW` per UC-004 + TEST.
- **Canvi de curs amb reemissió:** factura nova obligada a cobrir la nova inscripció destí com `INSCRIPCIO/ORIGIN` + TEST.
- **Matriu d'excepcions documentada:** AQUEST DOCUMENT.
- **Quotes manuals sobre una sola factura:** RESOLT · múltiples cobraments, un únic origin fiscal.
- **Curs Redsys fraccionat:** RESOLT semànticament · múltiples factures parcials sobre el mateix `INSCRIPCIO/ORIGIN`; prova executable afegida. `CourseFiscalOriginCoverageContextResolver` retorna `COURSE_ORIGIN_COVERAGE_V1` fora del payload fiscal amb `enforcement=OBSERVABILITY_ONLY`, mode `ALLOCATED/EXCLUSIVE/REVIEW_REQUIRED`, import actual i `A_PAGAR` com a upper bound. Per UC-004 qualsevol cobertura parcial existent continua bloquejant/requerint review. El classificador retorna també els imports individuals i `existing_total` per a diagnòstic.
- **USOC:** RESOLT per al model actual · alumne=`ORIGIN`, entitat=`USOC_ENTITY` auxiliar.
- **Grups:** RESOLT per al model actual · cada participant=`INSCRIPCIO/ORIGIN` i bloqueja una nova UC-004.
- **Packs:** RESOLT per al model actual · cada component=`INSCRIPCIO/ORIGIN`; el `PACK` agregador no substitueix els origins dels components.
- **Split payer genèric amb receptors/pagadors diferents:** NO HI HA CIRCUIT DEDICAT SUPORTAT. És detectable com `MULTI_BILLING_ORIGIN_REVIEW`; el builder manual genèric demostra que el claim compartit haurà d'estar al nucli comú d'emissió. Pendent de contracte fiscal explícit abans de permetre `ALLOCATED` multi-billing.
- **Lifecycle de cancel·lació/rectificació:** RESOLT semànticament · cap `RELEASE` automàtic; la genealogia fiscal es conserva i la reemissió reclama l'origin destí.
- **Claim/lock transversal compartit:** PENDENT d'implementació transaccional i validació de capacitat `ALLOCATED` en preproducció.
- **Prova concurrent entre dos canals reals:** PENDENT de preproducció.
