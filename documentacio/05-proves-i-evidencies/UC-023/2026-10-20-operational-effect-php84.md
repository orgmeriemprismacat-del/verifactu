# UC-023 — Regressions pures sobre efectes operatius

**Tall:** 20/10/2026 · PHP CLI 8.4.24 · PR #1145.  
**Font independent de referència:** `sif/src/Service/InstallmentPaymentAuditTrail.php@12be36d80ac5a584a84c7f14da5fa7c9eb6b497c` de main, esdeveniments `REGISTER_INSTALLMENT_PAYMENT`.

## Fitxers i SHA

| Fitxer/fragment | Git blob |
| --- | --- |
| Mètode `hasMatchingOperationalEvent` candidat, byte a byte executat | `018c3a51adf64b684602c49734cd1afb9e12239b` |
| `Uc023InstallmentEvidenceInspector.php` complet candidat de branca | `f01cb4e404f93e64eab366371df090108383e096` |
| Runner ampliat `run-uc023-evidence-inspector-pure.php` | `57dde1e3e197af36e784db18c1419af23fa1045b` |

Els hashes no proven que el checkout complet s'hagi executat. El mètode es va copiar selectivament mantenint **exactament els bytes del fragment Git**, i el `git hash-object` del fragment local coincideix amb el hash anterior.

## Prova executada de manera local

```text
php -l Uc023OperationalHarness.php      PASS
php -l test.php                         PASS
php test.php                            16 PASS / 0 FAIL, exit 0
```

Sense PDO ni connexions, dades sintètiques. Les 16 assercions cobreixen: un CHARGE amb impacte PAYMENT, un replay amb impacte NONE, dos esdeveniments compatibles, cap evidència, camps d'impacte absents, estats creuats, nou impacte fiscal il·lícit, crèdit en lloc de pagament, una fila contradictòria posterior, esdeveniments d'una altra operació/pagament i identitats diferents de factura/inscripció.

**Proves versionades però NO EXECUTADES en aquest tall:** runner complet d'inspector amb 59 casos definits; test estructural amb autoload complet; CLI real read-only MySQL; GitHub Actions amb passos/logs. No donar 59 PASS ni sumar-los als 16 PASS locals.

**NO EXECUTAT:** banc, primera F1 manual, generació de CHARGE, saldo/assignacions reals, dues transaccions MySQL, HMAC, AEAT, PDF/QR, SMTP i hosting. Cap secrets, flags, DDL, FTP, merge ni desplegament.
