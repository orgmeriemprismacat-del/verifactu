# UC-005 · Contracte de consum de decisió UC-74

**Data:** 2026-10-04  
**Estat:** contracte consumidor implementat; productor RECTIFICATION d’aprovació humana implementat; classificador genèric multi-via pendent.

## 1. Objectiu

UC-005 no decideix si una correcció fiscal és rectificativa, subsanació o anul·lació, ni pot escollir R1–R5 des del navegador. Només executa una rectificativa quan existeix una decisió UC-74 persistent, immutable i vinculada a la correcció concreta.

## 2. Event requerit

La decisió s'ha de persistir a `sif_audit_event` amb:

- `ACTION = FISCAL_CORRECTION_CLASSIFIED`;
- `RESULT = SUCCEEDED`;
- `RESOURCE_TYPE = FACTURA`;
- `RESOURCE_ID = UUID_FACTURA` de l'original;
- `REASON_CODE` coherent amb la classificació;
- `CHANGESET_JSON.classification`;
- `CHANGESET_JSON.correction_fingerprint`;
- `CHANGESET_JSON.source_fingerprint`;
- `CHANGESET_JSON.correction` normalitzat quan la decisió s'ha de consumir des de la UI UC-005.

L'endpoint UC-005 rep només `classification_event_uuid`; no accepta una classificació fiscal inline com a font d'autoritat.

## 3. Payload immutable de classification

`CHANGESET_JSON.classification` ha de contenir com a mínim:

```json
{
  "decision": "RECTIFICATION",
  "source_uc": "UC-74",
  "reason_code": "AMOUNT_DECREASE",
  "policy_version": "2026-10",
  "invoice_type": "R1",
  "rectification_mode": "DIFERENCIES"
}
```

Regles:

- `decision` ha de ser `RECTIFICATION`;
- `source_uc` ha de ser `UC-74`;
- `invoice_type` ha de ser `R1|R2|R3|R4|R5`;
- `rectification_mode` ha de ser `DIFERENCIES|SUBSTITUCIO`;
- el mode de la petició ha de coincidir amb el classificat;
- el `REASON_CODE` de l'event ha de coincidir amb `classification.reason_code`.

## 4. Vinculació a la correcció exacta

`correction_fingerprint` és el SHA-256 canònic calculat per `RectificationDecisionFingerprint` sobre la correcció que UC-74 ha classificat.

`source_fingerprint` és un segon SHA-256 canònic calculat sobre la factura fiscal original estable i el seu registre fiscal immutable (`HASH_FACT` + hash de `PAYLOAD_JSON`). Evita executar una aprovació UC-74 si la font revisada ja no és la mateixa.

S'exclouen només camps que són server-owned o ignorats pel command UC-005:

- `created_by`, `user`, `usuari`;
- `aeat_header`, `aeat_fields`;
- `type`, `tipus_factura`.

La resta de la correcció —import, motiu, mode, fiscalitat, receptor, concepte, detall i referència quan existeixen— queda vinculada a la decisió. Si canvia, `FiscalCorrectionDecisionResolver` retorna conflicte i exigeix una decisió UC-74 nova.

Per al consumidor intranet, `CHANGESET_JSON.correction` conserva el mateix snapshot normalitzat que va originar `correction_fingerprint`. `InvoiceQueryService` només el projecta a usuaris amb vista FULL; la projecció MINIMAL no exposa ni la decisió ni la correcció. La UI no recalcula imports ni permet editar R1–R5: envia exactament aquest snapshot al preview/confirm.

## 5. Frontera de confiança

El flux autoritzat és:

```text
cas real
  ↓
UC-74 classifica
  ↓
sif_audit_event immutable
  ├─ classification
  ├─ correction_fingerprint
  ├─ source_fingerprint
  └─ correction [snapshot executable per UI]
  ↓
classification_event_uuid
  ↓
UC-005 resolver
  ↓
preview
  ↓
fingerprint UC-005
  ↓
confirm
  ↓
revalidació factura + snapshot AEAT sota transacció
  ↓
emissió R
```

Per tant:

- el panell UC-005 no decideix R1–R5;
- l'aprovació UC-074 és una frontera separada amb `fiscal_correction_scope` i rol propi;
- el navegador no construeix `aeat_fields`;
- una decisió UC-74 no es pot reutilitzar amb un import o receptor diferent;
- la UI només és executable si la decisió projectada porta `correction` i `ready_for_uc005_ui=true`;
- un canvi posterior al preview obliga a repetir preview/decisió quan correspongui;
- un retry idempotent de la mateixa correcció pot reutilitzar la mateixa evidència.

## 6. Estat del productor UC-74

Des del 2026-10-08 existeix `FiscalCorrectionClassifier::approveRectification()`, que implementa el productor necessari per a UC-005 quan una responsable fiscal autoritzada aprova explícitament una RECTIFICATION. El component:

1. rep una correcció i una aprovació fiscal explícita d’un actor autoritzat;
2. aplica la `policy_version` configurada al servidor;
3. valida R1–R5 i `DIFERENCIES|SUBSTITUCIO`;
4. comprova que el builder UC-005 pot executar el snapshot aprovat;
5. calcula `RectificationDecisionFingerprint`;
6. persisteix l’event `FISCAL_CORRECTION_CLASSIFIED`;
7. reutilitza l’event equivalent en reintents;
8. retorna el UUID al canal intern/intranet protegit.

Continua pendent el **classificador genèric multi-via** que dedueixi automàticament RECTIFICATION/SUBSANATION/CANCELLATION/NONE/complementària. El panell UC-005 continua sense selector manual R1–R5; l’aprovació fiscal és una frontera UC-074 separada.


## 8. Validacions de vigència del consumidor UC-005

Abans d’acceptar una decisió, el runtime comprova també:

1. `SOURCE_ENVIRONMENT` de l’event = entorn SIF actiu;
2. `classification.policy_version` = versió de política activa;
3. `source_fingerprint` present i SHA-256 vàlid;
4. recomputació del fingerprint sobre factura + registre fiscal actual;
5. coincidència exacta amb la font aprovada.

Una decisió antiga sense `source_fingerprint`, d’un altre entorn o d’una política anterior és **STALE** i no pot arribar a preview/confirm.


## 9. Frontera d'autorització UC-074

La classificació fiscal i l'execució UC-005 tenen permisos separats:

- `SIF_UC074_CLASSIFICATION_WRITE_ROLES` és obligatori i **no hereta** `SIF_RECTIFICATION_WRITE_ROLES`;
- la UI pot usar `SIF_UC074_CLASSIFICATION_UI_ROLES` o, si no s'informa, els rols UC-074 de backend;
- un actor amb només `rectification_scope.preview/issue` no pot aprovar `FISCAL_CORRECTION_CLASSIFIED`;
- un actor UC-074 no obté implícitament permís d'emissió UC-005.

Aquesta separació és deliberada perquè decidir la figura fiscal i executar una factura R són responsabilitats diferents.

## 10. Ajuda humana R1–R5

La UI d'aprovació mostra el significat fiscal dels codis per reduir errors de selecció, però **no dedueix automàticament el tipus**:

- R1: error fundat en dret / causes de l'art. 80.U, Dos i Sis LIVA;
- R2: concurs de creditors (art. 80.Tres);
- R3: crèdit incobrable (art. 80.Quatre);
- R4: resta de causes;
- R5: rectificació de factura simplificada.

**Compatibilitat executable addicional:** el productor i el consumidor validen el tipus contra `TIPUS_FACTURA` de l'original: F1 no pot usar R5; F2/R5 queden bloquejats fins acreditar el flux funcional; una factura que ja és R1-R5 queda bloquejada fins que existeixi una política fiscal explícita per rectificar una rectificativa. La UI aplica la mateixa restricció abans de permetre l'aprovació.

La selecció S/I continua separada: `SUBSTITUCIO` o `DIFERENCIES`.

Referència oficial AEAT: FAQ «Procediments de facturació» de VERI*FACTU i catàleg de tipus de factura.
