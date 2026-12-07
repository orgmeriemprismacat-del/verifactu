# UC-090 · Regressions executades localment, 28/10/2026

Aquest lot és **offline** i no acredita MySQL 8, concurrència real, HTTP, CI ni efectes SIF. S'executen fitxers de treball locals equivalents al codi nou publicat; l'aplicació completa i el nou endpoint no s'han executat amb dependències reals.

| Runner | PHP 8.4.24 | Resultat |
|---|---|---:|
| `LateDiscountFamilyReservedLotFenceFakePdoTest.php` | PDO simulat | 16 PASS / 0 FAIL |
| `LateDiscountFamilySettlementPartsPolicyPureTest.php` | helpers exact-amount aïllats | 25 PASS / 0 FAIL |
| **Total** | | **41 PASS / 0 FAIL** |

`php -l` sense errors en fonts i tests locals, aplicació de previsualització i pàgina de Secretaria. Els resultats de tests originals de PR1295 són del seu SHA propi; no sumar-los per declarar tests globals del HEAD nou.

Bloquejos de desenvolupament: execució canònica UC029/UC028 sobre els lots reservats, acreditació bancària externa N:M i resultat terminal per cada pagador. El codi no té cap ruta que converteixi un preview o un hash en un dret monetari de forma automàtica. Validació externa ajornada a #1403.
