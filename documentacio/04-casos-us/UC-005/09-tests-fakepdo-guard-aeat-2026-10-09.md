# UC-005 · Proves de guard AEAT sense controlador MySQL

**Data:** 09/10/2026. **Tipus de lot:** únicament proves i CI, sense modificació dels serveis productius.

## Fitxers i casos verificats

`sif/tests/Unit/RectificationSourceAeatSendGuardFakePdoTest.php` executa directament `RectificationSourceAeatSendGuard::assertSendable()` mitjançant un `PDO` i `PDOStatement` simulats, substituint exclusivament les respostes a SELECT.

13 escenaris: original ACCEPTED; ACCEPTED_WITH_ERRORS; factura aliena a UC-005; PENDING; REJECTED; divergència d'estats AEAT; registre no ALTA; original absent; confirmació absent; confirmació amb JSON incorrecte; fingerprint absent; canvi de dades de facturació després de confirmar; UUID de rectificativa buit.

### Evidència reproduïda localment

- `PHP 8.4.24` i `php -l`: PASS.
- `php sif/tests/run-uc005-aeat-guard-fakepdo-unit.php` sobre còpies dels fitxers amb hashes Git contrastats: **13 PASS / 0 FAIL**, `exit 0`.
- `git hash-object` dels fitxers clau coincideix amb els blobs publicats:

```text
3e962fa900f8087e3a7408be05572c0cf33497a3  RectificationSourceAeatSendGuardFakePdoTest.php
d49213c7f11fed6c02f9d1fdd620389c197cf138  run-uc005-aeat-guard-fakepdo-unit.php
bcb2e6c9b91e3cce46f030f8839cbe4e6f23eaf9  RectificationSourceAeatSendGuard.php
c792f7105bd0529c06a4a6869a3e63bc3151c55c  RectificationSourceAeatStatePolicy.php
7abf37ab3b6c38e56efd99a9b579d970388dbd44  FiscalCorrectionSourceFingerprint.php
24df774570dd05f78227ee933fb13df90d284450  FiscalCorrectionSourceGuard.php
d3a408682a7c84d07ba2f562c77666382f6200c1  ManualPaymentInvoiceRepository.php
6d2403e986e3e9e552bab898b6eaa24a7e13d109  PayloadIdempotencyValidator.php
```

La classe de test, runner i font del guard coincideixen també per SHA exacte.

## Límits d'evidència i portes de sortida

Aquest és un test del codi PHP real sobre DB falsa i no una prova del motor MySQL 8, `FOR UPDATE`, transaccions, col·lacions de UUID, processos concurrents ni transport remot. La prova de `FiscalQueueProcessor` (DRAFT #362) i la suite d'integració real `RectificationSourceAeatSendGuardTest` encara s'han d'executar amb MySQL. DRAFT #366 productor UC-074 requereix E2E, política fiscal i flux d'auditoria.

Aquest lot **no modifica `sif/src/`, `sif/public/`, `sif/config/`, ni el worker**, ni declara GO per AEAT o producció. Si es fusiona, #362 ha de ser reconciliada per no duplicar runner/tests/workflow.
