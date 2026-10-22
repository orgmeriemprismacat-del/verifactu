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

## Continuació: identitat de rebuts manuals (mateix entorn local)

Classe i prova noves, també byte-identical amb GitHub, i independents de MySQL/mbstring:

| Font executada | Git blob SHA |
| --- | --- |
| `sif/src/Service/ManualInstallmentReceiptIdentityPolicy.php` | `385f093e19846ec05dd9b0c7f7db5d94687551b2` |
| `sif/tests/Unit/ManualInstallmentReceiptIdentityPolicyTest.php` | `9efb22ccba7806f297741c9bebc08eb5bc50855d` |

```text
$ php -l src/ManualInstallmentReceiptIdentityPolicy.php
No syntax errors detected
$ php -l tests/Unit/ManualInstallmentReceiptIdentityPolicyTest.php
No syntax errors detected
$ php tests/run-receipt-unit.php
PASS testNewLegacyAmbiguousReceiptIsRejected
PASS testExistingLegacyReceiptIsReplayOnly
PASS testImmutableEventWorksForNewAndReusedReceipts
3 PASS / 0 FAIL
$ php tests/identity-policy.php
PASS legacy existing
PASS legacy new
PASS modern new
PASS modern existing
4 PASS / 0 FAIL
```

**Resultat agregat d'aquestes dues polítiques pures:** 6 mètodes de test natius i 13 escenaris del probe local, sense fallades. Aquests conjunts es solapen funcionalment: no es presenten com 19 proves independents d'integració. Continuen **NO EXECUTATS** el servei complet, la persistència/replay MySQL i el runner sencer del repositori. Les altes de fons i el preflight bloquejant de factura requereixen MySQL 8 per acreditar-los.

## Runner versionat executat amb bytes exactes

Aquesta continuació també ha executat **el runner versionat** `sif/tests/run-uc023-policies-no-db.php` (i no només runners efímers). Copiat a l'arbre local amb estructura `src/`/`tests/` i comprovats els nou hashes Git, idèntics als blobs publicats:

- Runner: `ba1ce13a5116695303f71eef3d1d93f133682142`
- `sif/tests/bootstrap.php`: `09006c1a13385290e249d24cc0f7306fc6c3b98f`
- `sif/src/autoload.php`: `90a706911186688d3f4e81cdcd3ef137dddadbd8`
- Les dues polítiques, les dues classes de test, `Assert` i `SifException`: mateix SHA llistat abans.

```text
$ php -l tests/run-uc023-policies-no-db.php
No syntax errors detected
$ php tests/run-uc023-policies-no-db.php
[PASS] Prisma\Sif\Tests\Unit\InstallmentInvoiceEligibilityPolicyTest::testAcceptsUnrectifiedActiveIssuedInvoices
[PASS] Prisma\Sif\Tests\Unit\InstallmentInvoiceEligibilityPolicyTest::testRejectsInactiveSeriesRectificationsAndUnknownStatus
[PASS] Prisma\Sif\Tests\Unit\InstallmentInvoiceEligibilityPolicyTest::testRejectsLinkedRectificationEvenIfOriginalStillIssued
[PASS] Prisma\Sif\Tests\Unit\ManualInstallmentReceiptIdentityPolicyTest::testNewLegacyAmbiguousReceiptIsRejected
[PASS] Prisma\Sif\Tests\Unit\ManualInstallmentReceiptIdentityPolicyTest::testExistingLegacyReceiptIsReplayOnly
[PASS] Prisma\Sif\Tests\Unit\ManualInstallmentReceiptIdentityPolicyTest::testImmutableEventWorksForNewAndReusedReceipts
UC-023 isolated policies: 6 PASS / 0 FAIL
```

**Important:** el runner només importa les dues polítiques noves. No cobreix les rutes HTTP, els repositoris PDO, el callback de fons, els locks reals ni les regressions MySQL. Proves globals/entorn: **NO EXECUTAT**. El resultat CI remot continua separat del PASS PHP local.
