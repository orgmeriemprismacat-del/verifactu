# UC GRUP / UC-001 · F-118 · staging comercial i cutover Redsys de GRUP — 2026-10-08

**Branca:** `fix/uc-group-commercial-cutover-2026-10-08`  
**Base:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`

## 1. Problema

El SIF ja disposava de:

- `LegacyGroupSnapshotRepository`;
- `LegacyGroupInvoicePayloadBuilder`;
- `RedsysGroupInvoiceService`;
- handler GRUP dins el worker de callbacks;
- preflight/preview/process CLI.

Però el checkout web de `TIPUS_INSC='G'` continuava enviant Redsys al callback
legacy `realitzaPagamentGrupAutomatic.php`.

Per tant:

1. el checkout no creava `redsys_payment_intent` SIF;
2. no existia `commercial_operation` autoritativa;
3. F-114 no podia bloquejar la mateixa obligació abans de numerar;
4. no existia mapping persistent de participants a
   `commercial_operation_line`;
5. el worker `issueFromIntentSnapshot()` no retornava `legacy_sync`, de
   manera que una factura correcta podia no projectar-se al legacy.

## 2. Límit fiscal del primer cutover

El circuit legacy permet pagaments parcials de grup.

El builder fiscal SIF actual, en canvi, factura l'obligació completa del grup.
El builder manual també exigeix que el cobrament sigui igual al total.

Per això aquest tall només admet:

```text
SUM(PAGAMENT) = 0
cap FACTURA_RELACIONADA prèvia
import Redsys = total complet del grup
```

Qualsevol grup amb pagament previ o relació fiscal legacy queda fora del
cutover automàtic i requereix reconciliació/manual.

Això evita facturar el total d'una obligació quan només s'està cobrant una
fracció.

## 3. Identitat comercial

La unitat comercial és el grup concret de cobrament identificat per `IDPAG`:

```text
OPERATION_TYPE = GROUP_PAYMENT
SOURCE_TYPE    = GROUP_PAYMENT
SOURCE_ID      = IDPAG:<idpag>
IDEMPOTENCY    = GROUP_PAYMENT|IDPAG:<idpag>
PRODUCT_TYPE   = GRUP
```

No s'utilitza el DNI del responsable com a coverage key.

## 4. `GroupPaymentGate`

S'afegeix a les dues superfícies web:

- `web-actual/inc/GroupPaymentGate.php`;
- `pay-prisma-cat-canvis-verifactu/inc/GroupPaymentGate.php`.

Reconstrueix el checkout exclusivament des de:

- `inscripcions`;
- `curs`;
- `respGrups`.

Valida:

- IDPAG únic i positiu;
- només `TIPUS_INSC='G'`;
- responsable fiscal complet;
- participants i curs identificables;
- imports positius;
- cap pagament previ;
- cap `FACTURA_RELACIONADA` positiva;
- import sol·licitat igual al total complet.

Genera un snapshot immutable amb:

- responsable;
- billing;
- participants/items ordenats;
- payment.

## 5. `GroupPaymentCommercialStager`

Abans de crear la intenció:

1. crea/reutilitza una `commercial_operation`;
2. crea el responsable com `PAYER`;
3. crea una party `PARTICIPANT` per inscripció;
4. crea una `commercial_operation_line` per participant;
5. congela base/descompte/net;
6. rebutja qualsevol estat parcial o ja facturat.

La clau del participant inclou la inscripció:

```text
legacy-inscription:<ID>:nif-sha256:<hash>
```

Això permet que una mateixa persona aparegui legítimament en més d'una
inscripció/curs del mateix grup.

## 6. `RedsysGroupPaymentIntentService`

L'endpoint genèric d'intencions desvia `source_type=GRUP` al servei dedicat.

Staging i creació d'intent comparteixen transacció.

El snapshot persistent incorpora:

```text
operation.uuid
items[n].ordinal
items[n].operation_line_uuid
```

### Retry

Un retry sobre el mateix IDPAG:

- reutilitza operació;
- reutilitza intenció;
- retorna el `DS_ORDER` canònic existent.

### Fail closed

Es rebutja amb reconciliació si:

- hi ha callback previ;
- l'intent no és PENDING;
- l'intent ha caducat;
- import/IDPAG/snapshot/terminal divergeixen;
- hi ha estat parcial;
- existeix relació de factura legacy.

## 7. Checkout web i cutover

El cutover és explícit:

```text
SIF_REDSYS_GROUP_CUTOVER_ENABLED=1
SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED=1
```

Amb el flag de cutover apagat, el circuit GRUP legacy continua intacte.

Amb `CUTOVER=1` i `DRAIN=0`:

- no s'inicien nous pagaments GRUP SIF;
- es falla tancat cap a revisió.

Amb tots dos a `1`:

- el checkout crea/reutilitza intenció SIF;
- usa imports server-side;
- adopta el DS_ORDER canònic;
- utilitza merchant/configuració Redsys SIF;
- envia el callback al SIF;
- els callbacks legacy GRUP responen **410**.

Això evita tenir dos emissors actius per al mateix canal durant el canvi.

## 8. Mapping multillínia

`LegacyGroupInvoicePayloadBuilder`:

- ordena per ordinal quan existeix;
- conserva fallback legacy per snapshots antics sense ordinal;
- transporta `operation_line_uuid` a cada línia fiscal;
- transporta `operation.uuid` a `uuid_operation`.

Per tant `InvoiceRepository` pot comprovar i persistir:

```text
commercial_operation_line
   -> operation_line_invoice_link
   -> factura_linia
```

amb import net comercial igual al total fiscal de la línia.

## 9. Worker i process CLI

S'ha corregit `RedsysGroupInvoiceService`.

### Worker asíncron

`issueFromIntentSnapshot()` retorna ara:

- resultat fiscal;
- `legacy_sync.relations`;
- `legacy_sync.estat_cobrament`.

Això permet a `RedsysLegacySyncingProcessor` projectar correctament les
inscripcions legacy.

### Process CLI

`issueFromValidatedNotification()`:

1. valida notificació;
2. si existeix intenció GRUP, comprova IDPAG/import;
3. consumeix el `SNAPSHOT_JSON` immutable de la intenció;
4. no recarrega el snapshot legacy;
5. només usa el flux legacy antic si la notificació és anterior al cutover i
   no té intenció SIF.

Això evita perdre els UUID de línia en preproducció/operació manual.

## 10. Preflight i go/no-go

`preflight-redsys-group.php` exigeix:

- entorn no productiu;
- CUTOVER + DRAIN;
- merchant key/code;
- credencials API interna;
- rols d'intenció;
- URLs segures;
- payment URL Redsys permesa;
- gate de checkout;
- stager i servei d'intencions;
- endpoint d'intencions;
- callback SIF;
- worker;
- callback legacy protegit amb 410;
- verifier executable;
- taules fiscals, Redsys i comercials;
- taules legacy necessàries.

El go/no-go global exigeix també:

- flags GRUP consistents;
- superfícies de checkout;
- guard del callback legacy;
- stager/intent service;
- verifier.

## 11. Verificador executable

Nou script:

`sif/scripts/verify-redsys-group-preproduction.php`

Ús:

```bash
php sif/scripts/verify-redsys-group-preproduction.php DS_ORDER
php sif/scripts/verify-redsys-group-preproduction.php DS_ORDER --execute --sync-legacy
```

Comprova, sense exposar PII:

- intenció GRUP;
- notificació validada;
- identitat/import coincidents;
- operació comercial staged;
- línies comercials staged;
- factura i cobrament;
- operació vinculada a factura;
- totes les línies materialitzades;
- suma de links igual al total de factura;
- únic cobrament Redsys confirmat;
- projecció legacy quan es demana `--sync-legacy`.

## 12. Proves afegides

- gate autoritatiu full payment;
- parcial -> reconciliació;
- import diferent del total -> rebuig;
- IDPAG/tipus mixt -> rebuig;
- responsable sense identitat fiscal -> rebuig;
- `FACTURA_RELACIONADA` prèvia -> rebuig;
- staging operació + payer + participants + línies;
- retry -> mateixa operació/intenció/ordre;
- callback previ -> rebuig;
- partial snapshot -> cap graph comercial;
- mapping ordinal -> línia fiscal;
- process validat usa snapshot persistent, no recarrega legacy;
- 2 línies comercials -> 2 links a factura;
- checkout opt-in + drain;
- callback legacy 410;
- preflight/verifier/go-no-go.

## 13. Relació amb F-114

Quan s'integra amb F-114 (#225 / candidata #229):

```text
GroupPaymentGate
 -> GROUP_PAYMENT operation + participant lines
 -> Redsys intent
 -> validated callback
 -> InvoiceService
 -> coverage lock GROUP_PAYMENT / IDPAG
 -> fiscal sequence
 -> invoice graph
 -> operation_line_invoice_link
 -> legacy sync
```

La mateixa obligació de grup no pot reservar un segon número fiscal amb una
altra clau.

## 14. Abast

**Cobert en aquest tall:**

- GRUP Redsys nou;
- pagament complet;
- múltiples participants;
- retries de checkout;
- worker asíncron;
- process CLI;
- cutover/drain;
- projecció legacy;
- evidència de preproducció.

**Fora d'aquest tall:**

- grups amb pagaments parcials/històrics;
- reconciliació d'aquests grups;
- manual GRUP amb coverage comercial universal.

## 15. Estat

**IMPLEMENTAT EN BRANCA.**

**VERIFICACIÓ CI REAL:** pendent. Els workflows del repositori han mostrat en
les branques anteriors el patró de jobs que fallen abans d'exposar steps; no
marcar PASS fins a tenir execució PHP/MySQL observable.

**PREPRODUCCIÓ:** pendent d'executar el verifier amb un DS_ORDER real.

**PRODUCCIÓ:** NO-GO fins a evidència PREPROD + CUTOVER/DRAIN operatius.
