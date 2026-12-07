# UC-090 · Proves del pagador comercial — 26/10/2026

**PR #1295 DRAFT, sense merge**. Main inspeccionat: `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`.

**Codi i test 1**:
- `sif/src/Service/LateDiscountCommercialPayerEvidenceReader.php`: blob Git `293876f67ad7ce80f69c5b9b5f391f8fd19cbbbf`.
- `sif/tests/Unit/LateDiscountCommercialPayerEvidenceReaderFakePdoTest.php`: blob Git `7aa06a37b66016dcd3e2d210c1803f2c31c603b4`.

**Codi i test 2**:
- `sif/src/Service/LateDiscountPaymentGroupEvidenceService.php`: blob Git `64ed7f280302818a4a9498a398c046de0f6302eb`.
- `sif/tests/Unit/LateDiscountPayerGroupBindingPureTest.php`: blob Git `10b8e0ab0a5f0dab9dab07aa33a70c970673c6fb`.

Els quatre blobs coincideixen amb les còpies locals provades mitjançant `git hash-object`.

```text
php -l sif/src/Service/LateDiscountCommercialPayerEvidenceReader.php
No syntax errors detected
php -l sif/tests/Unit/LateDiscountCommercialPayerEvidenceReaderFakePdoTest.php
No syntax errors detected
php sif/tests/Unit/LateDiscountCommercialPayerEvidenceReaderFakePdoTest.php
UC090 commercial payer evidence: 33 PASS / 0 FAIL
php -l sif/src/Service/LateDiscountPaymentGroupEvidenceService.php
No syntax errors detected
php -l sif/tests/Unit/LateDiscountPayerGroupBindingPureTest.php
No syntax errors detected
php sif/tests/Unit/LateDiscountPayerGroupBindingPureTest.php
UC090 payer-group binding: 18 PASS / 0 FAIL
```

**Tipus de proves:** política pura i PDO simulat. S'han comprovat càrrecs confirmats, PAYER comercial, enllaços vinculats, discrepàncies i duplicats, DS_ORDER/IDPAG, absència de PAYER, intenció no disponible, frau de pagador/estat/saldo, errors PDO i transaccions obligatòries. No prova que qui va posar la targeta sigui qui figura al PAYER comercial.

**NO EXECUTAT:** MySQL8 real, conciliació multisessió, autenticació i consentiment, HTTP, AEAT, Redsys, banca, devolució/saldo efectiu, E2E, SMTP ni deploy. **NO-GO UC-090 funcional completa**.
