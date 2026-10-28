# UC-090 — Evidència del lot de linatge de fons, 24/10/2026

| Component | Blob Git |
| --- | --- |
| `LateDiscountFundLineageReader.php` | `5cc0014bba238acbea5051774293cb8bb872d41b` |
| `LateDiscountFundLineageReaderFakePdoTest.php` | `bbcc372fbc5eacbe60f1036b16e0316ff97909df` |
| `LateDiscountWebSifEvidenceBridge.php` | `3aabc14ce6d467f63f430873f0f0cfae262d3dee` |
| `LateDiscountFundBridgePureTest.php` | `fc380290cae421a53489b9d08192549fb7ee3e2f` |

**PASS executable en aquesta sessió:** cap test PHP nou acreditat. 
**PASS revisió estàtica:** 17/17 asserts sobre font remota: transacció, `FOR UPDATE`, límits, càrrec confirmat, reversió, comprovació d'import per transacció, absència de pagador/superàvit/refund autoritzat i vinculació de fingerprint WEB/SIF/fons.

**PENDENT d'executar:** `php -l` dels quatre fitxers; `php sif/tests/Unit/LateDiscountFundLineageReaderFakePdoTest.php`; `php sif/tests/Unit/LateDiscountFundBridgePureTest.php`; reexecució dels tests antics del pont després d'afegir el lector; proves MySQL 8 de veritat i E2E. Requereixen disposar de còpia del HEAD de la branca al runner PHP i, per BD, autorització i entorn.

**No deduir:** registrar REFUND_EXIT no equival a constatar que s'ha executat la transferència; import per inscripció tampoc prova titularitat del pagador ni descompte tardà aplicable. NO-GO de correcció econòmica o fiscal.
