# UC-090 — Verificació estàtica de lector WEB i pont SIF

**Data:** 24/10/2026. **Branca:** PR #1295 (DRAFT). **Main inspeccionat:** `175bb506144a2b13223f310a83e5a79e8eb4536f`.

| Fitxer | Git blob |
| --- | --- |
| `sif/src/Service/LateDiscountWebEnrollmentEvidenceReader.php` | `256473004c4b6524e6ea8b1fa6e6c7242a8be0a1` |
| `sif/tests/Unit/LateDiscountWebEnrollmentEvidenceReaderFakePdoTest.php` | `079cc065f7d240b61f92073275c5e04c0514a7da` |
| `sif/src/Service/LateDiscountWebSifEvidenceBridge.php` | `b0ab5aff357cb11f4e5384d5f81b66e13534544f` |
| `sif/tests/Unit/LateDiscountWebSifEvidenceBridgePureTest.php` | `c5ca4d2d4ff35d38167734675f8f82fa248318bb` |

**PASS estàtic 16/16**: transacció WEB, InnoDB, cap saldo/pagador imaginat, cap consulta a preus de catàleg actuals per reconstruir import original, prova explícita `APPROVED`, IDPAG agrupat, privacitat (sense DNI/correu), cap INSERT/UPDATE/DELETE, parella `ID_INSC` WEB/SIF, verificació de null, prohibició d'accions monetàries, casos negatius MyISAM, IDPAG duplicat, grup compartit i superàvit fictici.

**Execució PHP addicional (mateixos bytes GitHub):** mitjançant còpies locals verificades amb `git hash-object` idèntic als blobs `b0ab5aff357cb11f4e5384d5f81b66e13534544f` i `c5ca4d2d4ff35d38167734675f8f82fa248318bb`:

```text
php -l sif/src/Service/LateDiscountWebSifEvidenceBridge.php
No syntax errors detected
php -l sif/tests/Unit/LateDiscountWebSifEvidenceBridgePureTest.php
No syntax errors detected
php sif/tests/Unit/LateDiscountWebSifEvidenceBridgePureTest.php
UC090 WEB/SIF evidence bridge: 23 PASS / 0 FAIL
```

**NO EXECUTAT encara:** `php -l` del **lector WEB** `LateDiscountWebEnrollmentEvidenceReader.php` i de la seva prova, el test PHP amb fake-PDO del lector WEB, PDO/MySQL real, locks/consistència entre BD, dades reals, host i E2E. No inferir resultats del nou lector WEB a partir dels 23 PASS del pont. Els tests fake-PDO no acrediten els constraints reals.

**Nota de seguretat:** el pont sempre retorna `reconciliation_complete=false`, `payer_party_key=null`, `available_surplus_cents=null` i `financial_effect_authorized=false`; cap resultat legitima crear saldo o REFUND.
