# UC-003 — Runbook de preproducció, worker i cutover Redsys

**Data:** 08/10/2026  
**Abast:** curs Redsys asíncron, cua de callbacks, factura UC-004 prèvia, worker, drain/cutover i evidències.

Aquest document descriu el procediment reproduïble. La presència del codi, scripts i plantilles **no acredita** que el worker, timer o cutover estiguin actius al servidor.

## 1. Criteri de partida

Treballar només amb un commit/tag identificat i conservar-ne el SHA.

Abans de qualsevol execució:

```bash
php sif/scripts/run-migrations.php
php sif/scripts/preflight-redsys-callback-queue.php
php sif/scripts/preflight-redsys-course.php
php sif/scripts/go-no-go-preproduction.php
```

No continuar si qualsevol preflight retorna `ok=false`.

Han d'existir, com a mínim:

- `redsys_payment_intent`;
- `redsys_notifications`;
- `redsys_callback_queue`;
- `invoice_before_payment_coverage`;
- `invoice_origin_guard`;
- `factura`, `factura_linia`, `payment_transaction`, `payment_allocation`;
- `enrollment_fund_movement` per CURS/PACK.

## 2. Configuració del worker

El worker executable és:

```bash
php sif/scripts/process-redsys-callback-queue.php \
  --limit=100 \
  --worker-id="manual-pre-01"
```

En producció, el procés falla tancat si no existeix:

```text
SIF_REDSYS_WORKER_ALLOW_PRODUCTION=1
```

No activar aquesta variable fins haver completat preproducció i el GO formal.

### Plantilla systemd

El repositori inclou:

- `sif/deploy/systemd/prisma-redsys-callback-worker.service.example`;
- `sif/deploy/systemd/prisma-redsys-callback-worker.timer.example`.

Cal copiar-les fora del repositori, substituir els placeholders i revisar permisos abans d'instal·lar-les.

Exemple de comprovació:

```bash
systemd-analyze verify \
  /etc/systemd/system/prisma-redsys-callback-worker.service \
  /etc/systemd/system/prisma-redsys-callback-worker.timer

systemctl daemon-reload
systemctl enable --now prisma-redsys-callback-worker.timer
systemctl status prisma-redsys-callback-worker.timer
systemctl list-timers prisma-redsys-callback-worker.timer
```

Conservar la sortida, però **no** secrets ni el contingut de l'EnvironmentFile.

## 3. Health de la cua

Abans i després dels casos de prova:

```bash
php sif/scripts/verify-redsys-callback-queue-health.php \
  --stale-after-minutes=15
```

El verificador és només de lectura.

Per considerar la cua estructuralment sana:

- `stale_processing = 0`;
- `processing_without_owner = 0`;
- `processed_without_invoice_or_payment = 0`.

`due_backlog` i `oldest_due_seconds` són mètriques operatives; un backlog no converteix automàticament la cua en corrupta, però s'ha de justificar abans del GO.

## 4. Casos obligatoris de preproducció

### PP-03-01 — callback autoritzat nominal

1. Crear una intenció CURS de preproducció.
2. Completar el pagament Redsys.
3. Conservar `DS_ORDER`.
4. Verificar que el callback només deixa notificació/job.
5. Executar/esperar el worker.

Esperat:

- una notificació `VALIDATED`;
- un job;
- un `UUID_FACTURA`;
- un `UUID_PAYMENT`;
- job `PROCESSED`;
- cap factura creada dins del callback HTTP.

### PP-03-02 — callback duplicat exacte

Reenviar o provocar el mateix callback vàlid.

Esperat:

- notificació/job reutilitzats;
- una sola factura;
- un sol CHARGE Redsys;
- cap segona assignació econòmica.

### PP-03-03 — error tècnic recuperable

Provocar una fallada controlada després del claim i abans d'acabar el processament.

Esperat:

- `RETRY`;
- backoff 1/5/15/60;
- el reintent conserva la mateixa factura/payment si ja s'havien commitejat;
- cap doble CHARGE.

### PP-03-04 — stale lock / fencing

1. Reclamar un job amb worker A.
2. Simular lock caducat.
3. Recuperar-lo amb worker B.
4. Intentar una transició terminal amb A.

Esperat:

- A rep 409;
- `LOCKED_BY` continua sent B;
- només B pot completar/reclassificar el job.

### PP-03-05 — factura UC-004 existent

Preparar una inscripció amb factura `EMESA_ABANS_COBRAMENT=1`.

Esperat:

- Redsys reutilitza el mateix `UUID_FACTURA`;
- crea/reutilitza només `UUID_PAYMENT`;
- no consumeix una segona numeració fiscal;
- `invoice_origin_guard` serialitza UC-003/UC-004.

### PP-03-06 — parcial → complet

Sobre una factura de prova completa:

- primer cobrament parcial;
- segon cobrament pel saldo restant.

Esperat:

- una sola factura;
- estat `PARTIAL` després del primer;
- estat `PAID` després del segon;
- sobrepagament posterior rebutjat.

### PP-03-07 — sync llegat falla després del commit SIF

Esperat:

- factura/payment SIF es conserven;
- el job es reintenta o deriva a incidència segons el tipus d'error;
- no es crea una nova factura ni un segon CHARGE.

### PP-03-08 — UC-004 multiorigen PACK/GRUP/USOC

Preparar una factura UC-004 que cobreixi exactament les inscripcions del snapshot de PACK o GRUP, o la inscripció USOC alumne.

Esperat en cas compatible:
- mateix `UUID_FACTURA` abans/després del Redsys;
- un únic CHARGE per `DS_ORDER`;
- cap nova numeració fiscal;
- `covered_origin_count` igual al nombre d'inscripcions cobertes;
- efectes posteriors específics de variant executats sobre el mateix UUID;
- `verify-redsys-callback-evidence.php DS_ORDER` retorna `ok=true`;
- `invoice_origin_set_matches_snapshot=true`;
- `uc004_coverage_complete_if_reused=true`;
- `origin_set_matches_snapshot=true` a l'evidència resumida.

Repetir amb:
1. només una part de les inscripcions coberta;
2. inscripcions repartides entre dues factures UC-004;
3. línia extra no `INSCRIPCIO` encara que sigui d'import 0;
4. mateix total global però imports per línia diferents.

Esperat en tots quatre:
- 409 / INCIDENT;
- zero nou CHARGE;
- zero nova factura.

### PP-03-09 — retry idempotent sobre factura ja PAID

Reexecutar exactament el mateix DS_ORDER després d'un processament complet.

Esperat:
- mateix `UUID_PAYMENT`;
- `idempotency_reused=true`;
- no es tracta el saldo 0 com a sobrepagament;
- una ordre Redsys **nova** sobre saldo 0 continua rebutjada.

## 5. Drain i cutover

### Fase A — NORMAL

```text
SIF_REDSYS_COURSE_CUTOVER_ENABLED=0
SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0
```

Les noves sessions segueixen el callback llegat.

### Fase B — DRAIN

```text
SIF_REDSYS_COURSE_CUTOVER_ENABLED=1
SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0
```

Esperat:

- no es creen noves sessions TPV de curs;
- la pàgina candidata respon 503 abans de crear intenció;
- es deixen acabar només sessions legacy ja obertes.

Abans de passar a C, inventariar sessions/ordres encara pendents i acreditar que el drain ha acabat.

### Fase C — CUTOVER

```text
SIF_REDSYS_COURSE_CUTOVER_ENABLED=1
SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1
```

Esperat:

- les noves intencions utilitzen la MerchantURL del SIF;
- els callbacks legacy de curs fallen tancat amb 410;
- el checkout legacy deixa de crear sessions;
- el worker està actiu i saludable.

### Rollback abans de retirada física

Si el cutover s'ha d'aturar abans de retirar definitivament el llegat, desactivar `SIF_REDSYS_COURSE_CUTOVER_ENABLED` segons el procediment operatiu acordat i tornar a executar els preflights.

No fer rollback si ja s'han eliminat físicament dependències legacy sense disposar del pla de restauració corresponent.

## 6. Evidència a conservar

Per cada prova o canvi de fase:

- SHA/tag desplegat;
- data/hora i entorn;
- `DS_ORDER` i `UUID_JOB`;
- `UUID_FACTURA` i `UUID_PAYMENT` quan existeixin;
- JSON de preflight i health;
- JSON de `verify-redsys-callback-evidence.php DS_ORDER`;
- JSON del worker;
- estat de la cua abans/després;
- resultat dels casos nominal, duplicat, retry, stale lock i factura UC-004;
- estat del timer/servei;
- incidències generades;
- confirmació de drain;
- configuració booleana del cutover, sense secrets.

## 7. GO / NO-GO UC-003

**GO tècnic** només si:

- CI del SHA desplegat s'ha executat realment i és verd, o existeix evidència equivalent controlada i aprovada;
- preflights `ok=true`;
- health estructural `ok=true`;
- PP-03-01 a PP-03-09 complets;
- worker/timer actiu i observat;
- drain acreditat;
- callback legacy retirat/fail-closed en cutover;
- reconstrucció `DS_ORDER → notification → job → invoice → payment` completa;
- per fluxos amb origen `INSCRIPCIO`, `invoice_origin_set_matches_snapshot=true`;
- si `invoice_before_payment_reused=true`, també `uc004_coverage_complete_if_reused=true`.

**NO-GO** si:

- Actions no ha executat els tests;
- hi ha `PROCESSED` sense factura/payment;
- hi ha workers PROCESSING sense propietari o stale no recuperats;
- una factura UC-004 pot duplicar-se;
- el conjunt d'orígens persistit no coincideix amb el snapshot congelat;
- no hi ha evidència de worker real;
- el drain no està acreditat;
- qualsevol callback legacy encara pot facturar després del cutover.
