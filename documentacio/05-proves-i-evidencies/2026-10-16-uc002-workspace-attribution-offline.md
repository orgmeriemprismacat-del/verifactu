# UC-002 · Evidència offline del workspace — 16/10/2026

**Àmbit:** només el helper canònic d'Intranet i regressions pures; no s'ha executat HTTP, BD, concurrència, email ni cap mutació fiscal. Base `main` de partida: `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`.

## Blobs Git exactes executats (PHP 8.4.24 local)

| Fitxer | Git blob |
| --- | --- |
| `intranet/SifPaymentWorkspace.php` | `549c264b674a4ba78e928ec000bd4a06ffed9203` |
| `intranet/tests/uc002-confirmed-projection-test.php` | `62f92ad38581a5160416d5175a80eba5a745f2a4` |
| `intranet/tests/uc002-enrollment-attribution-test.php` | `9a18f43b932fcdb59281d8ba5d7d1378ecf3a16e` |
| `intranet/tests/run-uc002-tombstones.sh` | `a3c432ed4fc28e4f47f72a70aa56303b7fdb81ff` |

## Ordres i resultats efectivament reproduïts

```text
php -l intranet/SifPaymentWorkspace.php
  No syntax errors detected
php -l intranet/tests/uc002-confirmed-projection-test.php
  No syntax errors detected
php -l intranet/tests/uc002-enrollment-attribution-test.php
  No syntax errors detected
bash -n intranet/tests/run-uc002-tombstones.sh
  exit 0 (sintaxi)
php intranet/tests/uc002-confirmed-projection-test.php
  UC002 canonical projection: 60 passed, 0 failed
php intranet/tests/uc002-enrollment-attribution-test.php
  UC002 source-backed enrollment attribution: 56 passed, 0 failed
```

Les dues suites executen la **classe canònica**, no una recreació dels seus mètodes. La bateria d'atribució prova `enrollment_allocations` d'una línia inequívoca, idempotència de payload, plans injectats rebutjats, línies/factures/relacions ambigües, fraccions, flags i el reintent quan un rebut existent està confirmat. El reintent és **només un candidat**: el SIF continua validant identitat, import i fons dins la transacció real. No equival a `PaymentService`/MySQL PASS.

**SHA-256 dels logs locals complets**, no publicats amb dades reals:
- `projection.log` (62 línies): `5a27d7a34d2142653f2d78148cf64df4231e99068aa61e31f5443bbe7dc842b1`
- `attribution.log` (57 línies): `9db63963096d67f5ea0ed0247964db305b959c11b7ce3e914a554ecc4c05bda5`

## Condicions no cobertes

**NO EXECUTAT:** runner complet `run-uc002-tombstones.sh`, checkout general, MySQL 8 `sif_test` amb dues connexions, HMAC/HTTP, sessió/CSRF/ACL, navegador, SMTP/outbox, WEB–PAY, Redsys, PDF/QR/AEAT, PRE/PROD.

- No s'han retirat els dos bloquejos incondicionals `503` del workspace ni els tombstones `410`.
- No s'han migrat bases de dades, incorporat secrets, activat flags, fusionat PR ni desplegat fitxers.
- Els casos de diverses inscripcions, preu/descompte en línies separades, multi-emissor i conciliació de rebuts amb origen ambigu **continuen bloquejats**. No s'ha inventat una distribució monetària.
- Aquest resultat **no és un GO operatiu ni el tancament d'UC-002**. Cal revalidar-lo amb el SHA de `main` immediat abans de qualsevol fusió.
