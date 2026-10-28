# UC-090 · Evidència de regressions i reconciliació econòmica multiorigen (26/10/2026)

**Àmbit:** exclusivament els guards, lectors i binders de `sif/src/Service/LateDiscount*` de la PR #1295. Codi en branca, sense merge ni deploy.

## Execució exacta PHP local

Runtime: **PHP 8.4.24 CLI**, proves pures i PDO simulat. Fitxers locals contrastats amb els blobs GitHub de #1295 després d'escriure els commits.

| Runner | PASS / FAIL |
|---|---|
| `LateDiscountPayerConsentProofPolicyPureTest.php` | **14 / 0** |
| `LateDiscountPaymentScopeReaderFakePdoTest.php` | **40 / 0** |
| `LateDiscountPostpaymentApprovalEvidenceReaderFakePdoTest.php` | **45 / 0** |
| `LateDiscountPostpaymentApprovalJournalFakePdoTest.php` | **51 / 0** |
| `LateDiscountPostpaymentGroupBindingPureTest.php` | **40 / 0** |
| `LateDiscountPostpaymentLedgerCoveragePureTest.php` | **38 / 0** |
| `LateDiscountSifLedgerEvidenceReaderFakePdoTest.php` | **37 / 0** |

**Total executat en aquest lot: 265 PASS / 0 FAIL; 13/13 `php -l` PASS** (6 serveis, 7 tests). Resultats locals; **no** GitHub Actions ni MySQL real.

Ordre reproduïble des de l'arrel d'un checkout amb aquests fitxers:

```sh
php -l sif/src/Service/LateDiscountPayerConsentProofPolicy.php
php sif/tests/Unit/LateDiscountPayerConsentProofPolicyPureTest.php
php sif/tests/Unit/LateDiscountPaymentScopeReaderFakePdoTest.php
php sif/tests/Unit/LateDiscountSifLedgerEvidenceReaderFakePdoTest.php
php sif/tests/Unit/LateDiscountPostpaymentApprovalJournalFakePdoTest.php
php sif/tests/Unit/LateDiscountPostpaymentApprovalEvidenceReaderFakePdoTest.php
php sif/tests/Unit/LateDiscountPostpaymentGroupBindingPureTest.php
php sif/tests/Unit/LateDiscountPostpaymentLedgerCoveragePureTest.php
```

## Integritat exacta de fonts executades

| Fitxer PHP (sota `sif/`) | Git blob SHA1 |
|---|---|
| `src/Service/LateDiscountPayerConsentProofPolicy.php` | `9a0767b10017ea7906fea09b74831175ab2f66e7` |
| `tests/Unit/LateDiscountPayerConsentProofPolicyPureTest.php` | `e3ba2ef09db165d9684ea110f4092006d0a421ed` |
| `src/Service/LateDiscountPaymentScopeReader.php` | `74ae3c6fa77ef8a1da5ad3fe475fbad03d7570e5` |
| `tests/Unit/LateDiscountPaymentScopeReaderFakePdoTest.php` | `7b1c2c22450162a2250c8f7f88e6ae8e40d6c6f2` |
| `src/Service/LateDiscountSifLedgerEvidenceReader.php` | `a54ade9f11b966a3c4c3d0c2b6059bf3c86510f3` |
| `tests/Unit/LateDiscountSifLedgerEvidenceReaderFakePdoTest.php` | `62eda32494ce19ecb11b726fbf3095564ac80616` |
| `src/Service/LateDiscountPostpaymentApprovalJournal.php` | `79435b24f47328063ab3d63364a3739148e84d77` |
| `tests/Unit/LateDiscountPostpaymentApprovalJournalFakePdoTest.php` | `2092622f81be228221939bc590ad4db4757b5081` |
| `src/Service/LateDiscountPostpaymentApprovalEvidenceReader.php` | `91b35c2545d535892fbe2592affb8bad7abe7fd0` |
| `tests/Unit/LateDiscountPostpaymentApprovalEvidenceReaderFakePdoTest.php` | `8dd44d6a45f775beed7035227a053b7bc8ffff07` |
| `src/Service/LateDiscountPostpaymentGroupEvidenceService.php` | `54c24b8637ba7be582b1ceda6dd9ee6e2f8c055c` |
| `tests/Unit/LateDiscountPostpaymentLedgerCoveragePureTest.php` | `6a2102edfb52deefb6bbf7203863305bec3c3c5f` |

`LateDiscountPostpaymentGroupBindingPureTest.php` és la prova pura precedent, sense canvis en aquest lot.

## Canvis funcionals contrastats

1. **Proves privades**: referències `https://`, esquemes `://`, rutes absolutes i `..` rebutjades; cap HTTP nou.
2. **Tipus d'assignació**: un `TIPUS_ASSIGNACIO` desconegut ja no pot semblar una assignació ordinària sense incidència; un tipus malformat falla tancat. Tipus coneguts contrastats: `INVOICE_PAYMENT`, `INSTALLMENT_PAYMENT`. Altres tipus legítims només poden passar després de revisar la seva política, no s'han suprimit de la BD.
3. **Tots els cobraments de les factures**: `LateDiscountSifLedgerEvidenceReader` diferencia `CHARGE`, `REFUND`, `COMPENSATION`, estats no confirmats i `UUID_PAYMENT` al moviment de fons absent de les assignacions d'aquella factura.
4. **Pont postcobrament**: `LateDiscountPostpaymentGroupEvidenceService::inspectWithLedger` reutilitza lectors reals WEB/SIF dins de les transaccions del caller; `bindLedgerCoverage` assenyala `POSTPAY_MULTI_CHARGE_SCOPE_REVIEW`, `POSTPAY_REFUND_CREDIT_HISTORY_REVIEW`, `POSTPAY_FUND_SOURCE_REVIEW` i absència de cobertura, sempre amb `payer_party_key=null`, `available_surplus_cents=null`, `financial_effect_authorized=false` i `reconciliation_complete=false`.

## Allò que aquestes proves NO acrediten

- Les transaccions de WEB i SIF no són atòmiques entre servidors; un fingerprint combinat no fa snapshot distribuït. Falten versions i relectura posterior al commit.
- El lector SIF classifica els pagaments *referenciats a factures*. **No prova el conjunt de tots els pagaments originals, devolucions bancàries externes, compensacions o fons d'històrics sense relació**; la font 1:N d'aprovació segueix sense implementar-se.
- El nou `inspectWithLedger` **no té productor/caller HTTP/Secretaria**, ni verifica titular bancari, representació, elegibilitat o criteri fiscal, ni pot cridar `LateDiscountChoiceJournal` com a font de superàvit acreditat.
- `shared_receipt_verified_owner` i el resolver existent són específics de cobraments compartits amb DS_ORDER i necessiten evidència prèviament aprovada; no s'han connectat automàticament ni poden certificar qualsevol transferència.
- **NO EXECUTAT:** MySQL8 real, locks entre sessions, DDL, E2E, actors, HMAC/CSRF, Redsys, devolucions, AEAT/PDF, notificacions, ERP ni hosting.

**Conclusió:** el nou codi millora la detecció dels riscos reals N:M però NO tanca la conciliació liquidable ni el workflow UC-090. Conservar P0-A..E de l'auditoria 10 oberts; **DRAFT / NO-GO**.
