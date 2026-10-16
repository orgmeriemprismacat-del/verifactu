# UC-023 — Evidència local acotada, 17/10/2026

**Scope:** només `InstallmentInvoiceEligibilityPolicy` + `InstallmentInvoiceEligibilityPolicyTest`. PHP CLI 8.4.24; cap configuració de BD, xarxa o secrets. Les còpies executades són byte-identical (Git blob SHA) amb la branca #929.

| Font executada | Git blob SHA verificat |
| --- | --- |
| `sif/src/Service/InstallmentInvoiceEligibilityPolicy.php` | `ede9b6a4543d7233eb656b4bc6510f2ac6c1bb26` |
| `sif/tests/Unit/InstallmentInvoiceEligibilityPolicyTest.php` | `59f6518048eee34018dbf6b8955af15aceb126c2` |
| `sif/tests/Support/Assert.php` | `d0d2e652fd7129cc9009d9fd1091e0ef1230721f` |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` |

## Execució real

```text
$ php -v
PHP 8.4.24 (cli)
$ php -l src/InstallmentInvoiceEligibilityPolicy.php
No syntax errors detected
$ php -l tests/Unit/InstallmentInvoiceEligibilityPolicyTest.php
No syntax errors detected
$ php -l tests/Support/Assert.php
No syntax errors detected
$ php -l src/Exception/SifException.php
No syntax errors detected
$ php tests/run-policy-unit.php
PASS testAcceptsUnrectifiedActiveIssuedInvoices
PASS testRejectsInactiveSeriesRectificationsAndUnknownStatus
PASS testRejectsLinkedRectificationEvenIfOriginalStillIssued
3 PASS / 0 FAIL
$ php tests/pure-policy.php
PASS active F1
PASS active F2
PASS original with linked correction
PASS marked rectified
PASS cancelled original
PASS status missing
PASS R series
PASS R type
PASS missing type
9 PASS / 0 FAIL
```

La carpeta `src/`/ `tests/` d'aquest log és un **checkout de prova local selectiu**, no un desplegament. Els dos runners efímers només instancien les classes canòniques esmentades, no s'han versionat com a substitut de les suites del repositori.

**NO EXECUTAT:** `sif/tests/run-uc023-unit-no-db.php` complet (`mbstring` nativa absent al PHP local), `ManualInstallmentPaymentServiceTest`, `InternalInstallmentPaymentGatewayTest`, MySQL 8 i dues connexions, rollback real, HTTP/HMAC/nonce, CI vàlida, navegadors, notificacions, PDF/QR i PRE/PROD. Les regressions de legacy writer/replay/cadena fiscal que s'han afegit a la PR són **només proves preparades**, no PASS aquí.

No atribuir aquests 3 mètodes o 9 escenaris a l'UC sencera, no retirar 503 ni activar flags/merge/deploy a partir d'aquest resultat.
