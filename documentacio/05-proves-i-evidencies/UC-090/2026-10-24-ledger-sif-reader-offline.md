# UC-090 — Evidència de lectura SIF per inscripció (24/10/2026)

**Base de referència:** main 175bb506144a2b13223f310a83e5a79e8eb4536f · PR #1295 (sense merge).

**Blobs de les fonts publicades i contrastades amb `git hash-object`:**
- `LateDiscountSifLedgerEvidenceReader.php`: `68ae1530f38b6b86e374a38c48c930b4d78062a2`. SHA-256 de bytes: `d3745f57bc4c08b8c1651c77a7628b8e620d66c85e4f18bda61365f864963e2b`.
- `LateDiscountSifLedgerEvidenceReaderFakePdoTest.php`: `4fa80821cd10651fda5f036b9db59b3bb595f9bc`. SHA-256 de bytes: `19bf0a45f6f6df4c159f66fea97e6a2eed557fce24b878e8c416cf9d3351c859`.

**PHP 8.4.24 CLI local**:

```text
php -l sif/src/Service/LateDiscountSifLedgerEvidenceReader.php
No syntax errors detected
php -l sif/tests/Unit/LateDiscountSifLedgerEvidenceReaderFakePdoTest.php
No syntax errors detected
php sif/tests/Unit/LateDiscountSifLedgerEvidenceReaderFakePdoTest.php
UC090 SIF ledger evidence reader: 24 PASS / 0 FAIL
```

Escenaris: identificació factura i pagament, transacció, fingerprint estable, absència d'autorització de diners, no inferir pagador, factura compartida, `fact_rels` sense línia, orígens/UUID inconsistents, assignació a factura diferent, límit de files, error `prepare/execute`, cas sense evidència que roman no reconciliat. Les respostes SQL són simulades amb PDO fals; no hi ha BD ni pagament real.

**NO EXECUTAT:** MySQL 8, E2E/HTTP, autenticació, Redsys, FiscalCorrectionClassifier, AEAT, SMTP, saldo o devolucions, migració o desplegament. No utilitzar les 24 comprovacions com a PASS d'integració o autorització del resultat econòmic.
