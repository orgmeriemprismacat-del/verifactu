# UC-015 — Plantilla d'evidència E2E de preproducció PACK

**Data/hora:**  
**Entorn:** test / preproduction  
**Commit SHA:**  
**Operador:**  
**Resultat global:** PASS / FAIL

## 1. Identitat tècnica

- DS_ORDER:
- IDPAG:
- UUID_INTENT:
- UUID_FACTURA:
- NUM_VISIBLE:
- UUID_PAYMENT:
- UUID_JOB:
- Estat callback:
- Estat outbox:

No copiar correu, DNI/NIF, adreces, secrets Redsys, signatures ni payloads crus.

## 2. Orquestrador canònic de preproducció

El flux canònic és `verify-redsys-pack-preproduction.php`. Rebutja qualsevol entorn que no sigui `test` o `preproduction`.

### Dry-run obligatori abans de mutar

```bash
php sif/scripts/verify-redsys-pack-preproduction.php <DS_ORDER>
```

Aquest mode executa:
- preflight PACK;
- preflight de cua;
- preview read-only;
- validació de DS_ORDER, IDPAG, total i import de cobrament.

Ha d'acabar amb `ok=true`, `mode=dry-run` i `pre_execution_ready=true`, sense efectes fiscals/econòmics.

### Execució E2E canònica

Només després del dry-run verd:

```bash
php sif/scripts/verify-redsys-pack-preproduction.php <DS_ORDER> --execute
```

Aquest mode:
- repeteix preflight + preview i falla abans de mutar si qualsevol check no és verd;
- executa el **worker productiu de `redsys_callback_queue`**;
- el limita al mateix `DS_ORDER` amb `--ds-order=<DS_ORDER>`;
- exigeix exactament un job reclamat i processat;
- executa automàticament `verify-redsys-pack-evidence.php <DS_ORDER>`;
- agrega els checks persistents de factura/payment, relacions, ledger, outbox, fiscalitat i sync legacy.

Checks mínims:
- `pre_execution_ready`;
- `worker_exit_zero`;
- `worker_ok`;
- `worker_targeted`;
- `worker_claimed_one`;
- `worker_processed_one`;
- `evidence_exit_zero`;
- `evidence_ok`.

No cal afegir `--sync-legacy`: el worker real ja passa per `RedsysLegacySyncingProcessor`.

## 3. Preflight manual — només diagnòstic

Si l'orquestrador falla, es poden executar separadament:

```bash
php sif/scripts/preflight-redsys-pack.php
php sif/scripts/preflight-redsys-callback-queue.php
php sif/scripts/preview-redsys-pack.php <DS_ORDER>
```

Configuració esperada per preproducció:
- `SIF_REDSYS_PAYMENT_URL=https://sis-t.redsys.es:25443/sis/realizarPago`;
- `SIF_REDSYS_CALLBACK_URL` HTTPS;
- API d'intenció/rols/secrets configurats.

## 4. Worker dirigit i diagnòstic manual

### Worker productiu dirigit

Si cal operar-lo fora de l'orquestrador:

```bash
php sif/scripts/process-redsys-callback-queue.php \
  --limit=1 \
  --worker-id=uc015-preproduction \
  --ds-order=<DS_ORDER>
```

La sortida ha d'indicar:
- `targeted=true`;
- `ds_order=<DS_ORDER>`;
- `claimed=1`;
- `processed=1`;
- `retried=0`;
- `incidents=0`.

El mode dirigit només reclama/repara locks stale del `DS_ORDER` objectiu i no ha de consumir ni recuperar jobs aliens.

### Processor manual — només diagnòstic

```bash
php sif/scripts/verify-redsys-pack-preproduction.php <DS_ORDER> --diagnostic-process
```

Si explícitament es vol forçar també la projecció legacy dins d'aquest processor manual:

```bash
php sif/scripts/verify-redsys-pack-preproduction.php <DS_ORDER> \
  --diagnostic-process \
  --sync-legacy
```

`--execute` i `--diagnostic-process` són mútuament excloents. `--sync-legacy` només és vàlid amb `--diagnostic-process`.

El processor manual comparteix serveis de domini, però **no acredita callback → queue → worker** i no substitueix l'E2E canònic.

## 5. Verificació persistent read-only

El mode `--execute` ja llança la verificació persistent automàticament. Per repetir-la sense mutar:

```bash
php sif/scripts/verify-redsys-pack-preproduction.php <DS_ORDER> --verify-evidence
```

o directament:

```bash
php sif/scripts/verify-redsys-pack-evidence.php <DS_ORDER>
```

La sortida d'evidència ha de tenir `ok=true` i tots els checks a `true`:

- `intent_pack`;
- `notification_validated`;
- `identity_matches`;
- `amount_matches_end_to_end`;
- `callback_processed`;
- `invoice_paid`;
- `single_confirmed_charge`;
- `invoice_lines_present`;
- `relations_complete`;
- `single_invoice_allocation`;
- `fund_ledger_complete`;
- `single_notification_outbox`;
- `fiscal_record_present`;
- `fiscal_queue_present`;
- `legacy_sync_reported`;
- `legacy_inscriptions_paid`;
- `legacy_invoice_marker_present`.

## 6. Escenaris obligatoris

### PK-E2E-01 · Pagament complet

Exigir:
- una intenció PACK;
- una notificació `VALIDATED`;
- un job `PROCESSED`;
- una factura;
- un CHARGE;
- N línies de factura;
- N `EXTERNAL_ALLOCATION`;
- suma línies = factura = cobrament = ledger;
- una notificació `PACK_PAYMENT_CONFIRMED`;
- inscripcions legacy pagades i marcades.

### PK-E2E-02 · Callback duplicat

Repetir el mateix callback Redsys.

Exigir:
- cap factura nova;
- cap payment nou;
- cap moviment de fons nou;
- cap outbox nova;
- mateixa identitat fiscal.

### PK-E2E-03 · Reintent de worker

Forçar/reproduir un reintent segur.

Exigir:
- resultat final `PROCESSED`;
- cap duplicació de factura/payment/ledger/outbox;
- `ATTEMPTS` coherent.

### PK-E2E-04 · Import incompatible

Callback/intenció amb import diferent del snapshot.

Exigir:
- no emetre factura;
- no crear payment;
- no crear ledger/outbox;
- conflicte/incidència controlada.

### PK-E2E-05 · Ordinal

Pack amb components amb la mateixa `DATAI`.

Exigir:
- ordre estable `DATAI, ID_CURS`;
- `PACK_ORDINAL` contigu;
- factura i ledger segueixen el mateix ordinal.

### PK-E2E-06 · Worker dirigit

Preparar dos jobs de cua i executar només el `DS_ORDER` objectiu.

Exigir:
- el job objectiu passa a `PROCESSED`;
- el job aliè conserva estat/attempts;
- cap recuperació stale global provocada per l'acceptació dirigida.

## 7. Outbox i delivery

Per UC-015 cal distingir tres nivells:

1. **enqueue PACK** — implementat per `PackPaymentNotificationService`;
2. **gate de delivery** — implementat per `NotificationOutboxDeliveryService::claim/complete`;
3. **transport/worker SMTP real** — pendent d'acreditació/cutover sota UC-58.

Interpretació:
- `PENDING`: enqueue correcte; encara no prova enviament;
- `SENDING`: hi ha un claim actiu; si queda ambigu, exigeix revisió i no reintent a cegues;
- `SENT`: només és prova de lliurament si existeix també intent/provider ref;
- `FAILED`: requereix revisió.

No considerar mai l'existència de la fila outbox com a prova d'enviament.

## 8. Evidències a conservar

- sortida JSON sanititzada de `verify-redsys-pack-preproduction.php <DS_ORDER> --execute`;
- si cal, sortida read-only de `--verify-evidence`;
- identificadors tècnics de la prova;
- run GitHub Actions del commit desplegat;
- captures BD només si no inclouen PII/secrets;
- logs de callback/worker sanejats.

## 9. Criteri final UC-015

- [ ] CI verd al commit provat
- [ ] dry-run/preflight verd
- [ ] `--execute` amb `worker_targeted=true`, `worker_claimed_one=true`, `worker_processed_one=true`
- [ ] `evidence.ok=true`
- [ ] PK-E2E-01 PASS
- [ ] PK-E2E-02 PASS
- [ ] PK-E2E-03 PASS
- [ ] PK-E2E-04 PASS
- [ ] PK-E2E-05 PASS
- [ ] PK-E2E-06 PASS
- [x] callbacks fiscals PACK legacy de producció retirats físicament
- [x] ordre comercial v1 documentat: `DATAI, ID_CURS` → `PACK_ORDINAL`
- [ ] enqueue PACK acreditat
- [ ] gate `claim/complete` disponible
- [ ] transport/cutover SMTP separat i acreditat si forma part del go-live
- [ ] cap dada sensible ni secret a l'evidència

**Acceptació UC-015 en preproducció:** SÍ / NO

> Aquesta plantilla és evidència d'acceptació runtime. La implementació del worker dirigit pot estar tancada abans de disposar d'un `DS_ORDER` real de preproducció.
