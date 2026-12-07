# UC-090 — Evidència de consentiment i fonts familiars (28/10/2026)

**Proves executades:** PHP 8.4.24 CLI, `error_reporting=E_ALL` i PDO simulat. Fitxers font/test d'aquesta prova reproduïts byte-idèntics als blobs GitHub; verificats amb `git hash-object`. No servidor MySQL 8 ni hosting.

| Comprovació | Resultat i abast |
|---|---|
| `LateDiscountFamilyPayerLiveSourceGuardFakePdoTest.php` | **20 PASS / 0 FAIL**; testa revalidació de moneda, rebut confirmat, pagador, línia fiscal, import, reversió, consum previ, duplicat, float, transacció i certificat intern exacte |
| Sintaxi PHP | `php -l` PASS al servei i runner originals (blobs que consten a continuació) |
| Signer campus `CampusUC090PayerClient.php` | 3 comprovacions HMAC locals PASS sobre blob exacte; prova pròpia, **no tota la suite del repo** |
| Journal `LateDiscountFamilyPayerChoiceJournalFakePdoTest.php` | Versionat, **NO EXECUTAT** en aquest tall |
| MySQL8, SQL real, HTTP interhost, conciliació monetària N:M | **NO EXECUTAT** (codi econòmic global encara incomplet) |

Blobs comprovats:
- `sif/src/Service/LateDiscountFamilyPayerLiveSourceGuard.php`: `732dab7eaa02fb04c78bf555882d8e64910b3751`.
- `sif/tests/Unit/LateDiscountFamilyPayerLiveSourceGuardFakePdoTest.php`: `16afe0a4652fdd6eeb9c2eb8043b902506944cb3`.
- `intranet-alumne/inc/CampusUC090PayerClient.php`: `0a246bb82be06eb74814dec599be2a82f42022b9`.

Els 52 PASS històrics de preu familiar, reserva i separació de pagadors pertanyen al lot anterior; no són una reexecució del journal o dels endpoints actuals. Sense migració executada, cap sortida bancària, saldo, factura, correu o AEAT. Evidència d'host separada a #1403.
