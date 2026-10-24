# UC-090 — Evidència de lectura SIF per inscripció (24/10/2026)

**Base de referència:** main 175bb506144a2b13223f310a83e5a79e8eb4536f · PR #1295 (sense merge).

**Blobs de les fonts publicades i contrastades amb `git hash-object`:**
- `LateDiscountSifLedgerEvidenceReader.php`: `974ee6f0d373ee811cf3733defaf338908b6e2e8`. SHA-256 de bytes: `bfe494d2fb13165e1f6ea76d8b74309286c8d7533307359a47394f087a44d14a`.
- `LateDiscountSifLedgerEvidenceReaderFakePdoTest.php`: `e1535805213b3e79793356baa5678e93e353167c`. SHA-256 de bytes: `1d15788a84341491e03a2bdd14cba65a1e8b51f71023afbc08bae527d52943af`.

**PHP 8.4.24 CLI local**:

```text
php -l sif/src/Service/LateDiscountSifLedgerEvidenceReader.php
No syntax errors detected
php -l sif/tests/Unit/LateDiscountSifLedgerEvidenceReaderFakePdoTest.php
No syntax errors detected
php sif/tests/Unit/LateDiscountSifLedgerEvidenceReaderFakePdoTest.php
UC090 SIF ledger evidence reader: 25 PASS / 0 FAIL
```

Escenaris: identificació factura i pagament, transacció, fingerprint estable, absència d'autorització de diners, no inferir pagador, factura compartida, `fact_rels` sense línia, orígens/UUID inconsistents, assignació a factura diferent, límit de files, error `prepare/execute`, cas sense evidència que roman no reconciliat. Les respostes SQL són simulades amb PDO fals; no hi ha BD ni pagament real.

**NO EXECUTAT:** MySQL 8, E2E/HTTP, autenticació, Redsys, FiscalCorrectionClassifier, AEAT, SMTP, saldo o devolucions, migració o desplegament. No utilitzar les 24 comprovacions com a PASS d'integració o autorització del resultat econòmic.
