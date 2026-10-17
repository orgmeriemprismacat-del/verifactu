# UC-015 — Estat sense callback i caducitat UTC canònica (17/10/2026)

**ID de defecte:** UC015-PENDING-UTC-01. **Base auditada:** PR #1006 `b7db1bd7af400109bc3251d6d95a05be92fce9b0`, sobre `main@e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`. Canvi acotat al retorn de PACK; no modifica les regles de fraccionament ni l'executor fiscal.

## Contracte real i defectes reproduïts

`RedsysPaymentIntentService::futureUtcExpiry()` i el preflight de `RedsysPackPaymentIntentService` exigeixen marques de temps UTC exactes; el retorn CURS/GRUP no presenta com a `PENDING` un intent processat sense notificació. La lectura PACK a `PackReturnReceiptStatusPolicy::classify()` divergia: amb `notification=null`, classificava `PROCESSING` o `PROCESSED` com a `PENDING`. A més, `DateTimeImmutable::createFromFormat()` normalitza dates impossibles: `2100-02-31 12:00:00` era acceptada com a data futura.

**Reproducció nativa amb el blob antic** `9fa0372c2938503e535ce91296b7bbbd417969c5`: `PROCESSING => PENDING`, `PROCESSED => PENDING`, `2100-02-31 => PENDING`. Són casos de política en dades sintètiques, no casos bancaris reals.

## Correcció integrada a la candidata

- Quan no existeix notificació signada, només el `STATUS=PENDING` coherent pot donar `PENDING`; `PROCESSING/PROCESSED` passen a `REVIEW`, sense iniciar cap segon cobrament.
- `EXPIRES_AT` explícit ha de ser text `YYYY-MM-DD HH:MM:SS` UTC, amb data real, format exacte i termini futur. Data impossible, tipus numèric, format incomplet o expiració passada: `REVIEW`.
- `NULL` o cadena buida es mantenen llegibles per compatibilitat amb intents històrics sense TTL; això **no** crea, renova o reactiva una intenció.
- El nou control s'executa al servei de lectura existent, sense canvis de DDL, endpoint, secrets, notificacions, factures, outbox o `payment_transaction`.

## Proves executades i abast

Els fitxers de classe i de tests s'han executat localment amb **PHP 8.4.24** i s'han contrastat amb `git hash-object` de les fonts de la PR.

| Comprovació | Estat |
| --- | --- |
| `php sif/tests/run-uc015-pack-return-no-db.php` | **88/88 PASS** |
| `php sif/tests/run-uc015-pack-status-service-no-db.php` (PDO simulat) | **31/31 PASS** |
| `node web/tests/uc015_pack_return_browser_test.cjs` | **30/30 PASS** |
| `php sif/tests/run-pay-web-dependencies-parser-test.php` | **16/16 PASS** |
| `node sif/tests/run-uc015-pack-release-no-db.cjs` | **15/15 PASS** |
| PHP lint de classe i dos runners; JS syntax | PASS |

Total **180/180 PASS** en cinc runners *sense BD*. Tests d'entorn MySQL8, dues connexions, HTTP real, Redsys, callback, worker, WEB.fact_rels, SMTP, PDF/QR/AEAT, PRE/PROD i E2E **NO EXECUTATS**. Les suites de CI poden continuar fallant abans d'assignar runner; això no prova cap defecte PHP.

**Traçabilitat:** [registre de proves i blobs](../../05-proves-i-evidencies/UC-015/2026-10-17-pack-pending-utc-no-db.json). La lectura d'estat, fins i tot en `CONFIRMED`, només constata un rebut reconciliat: no certifica el PACK totalment pagat ni un PDF llest.

**Bloquejos vigents sense duplicitats:** emissor multi-receptor N F1/1 CHARGE i validació fiscal (#856/#778/#679); tres paths SIF de retorn PACK encara no incorporats al manifest de release, front #976. No s'han fet merge, DDL, FTP, activacions ni operacions reals sobre cobraments.
