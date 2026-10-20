# UC-020 · Regressió executada dels IDs de tarifa històrica AP

**Execució:** 20/10/2026, PHP 8.4.24 CLI, Linux, sense base de dades, xarxa, credencials, Redsys o AEAT. **Base de codi revisada:** `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`; fonts del lot a la PR #1162 (no integrades).

## Origen de les fonts: contingut exacte GitHub

| Fitxer | SHA del contingut executat |
| --- | --- |
| `sif/src/Service/LegacyPrismaStudentPriceSnapshotResolver.php` anterior | `5a4fe6ad7cbd590bc73a72d1588b8fe683495047` |
| `sif/src/Service/LegacyPrismaStudentPriceSnapshotResolver.php` corregit | `2eda2cef8e9e93d2de567f2accf1e2140abb29f1` |
| `sif/tests/run-uc020a-historical-tariff-id-bounds-offline.php` | `6d198f6880269ec91d3975798ad36cbe1d9c85cd` |
| `sif/src/Exception/SifException.php` sense canvis | `666b776e462322f5112b52908a178e9a026cc979` |

**Comprovació real:** `git hash-object` de la classe PHP completa, del runner i de `SifException` coincideix exactament amb els blobs GitHub. S'ha reconstruït temporalment la classe anterior aplicant inversament els quatre canvis i verificat també el seu SHA original, abans d'executar les mateixes proves contra les dues versions.

```sh
php -l sif/src/Service/LegacyPrismaStudentPriceSnapshotResolver.php
php -l sif/src/Exception/SifException.php
php -l sif/tests/run-uc020a-historical-tariff-id-bounds-offline.php
php sif/tests/run-uc020a-historical-tariff-id-bounds-offline.php
```

| Versió real provada | Resultat | Exit |
| --- | --- | --- |
| Font anterior `5a4fe6ad...` | **16 PASS / 6 FAIL** | 1 |
| Font nova `2eda2cef...` | **22 PASS / 0 FAIL** | 0 |
| Sintaxi de 3 fitxers PHP | **3 PASS / 0 FAIL** | 0 |

**Matriu de 22 casos:** cinc IDs representables (enters, text decimal, zeros inicials i `PHP_INT_MAX`), catorze IDs invàlids (zero, negatiu, signe, fracció, notació científica, buit, valor més gran que `PHP_INT_MAX` i diversos decimals desbordats), dues rutes `resolve` que **no han fet cap `PDO::prepare`** davant `ID_PREU` fora de rang (AP ordinari i USOC denegat), i una reconstrucció real amb PDO sintètic de preu 120.00 → 90.00, que verifica el mateix ID=5 als dos binds SQL i el snapshot final.

**Limitacions:** les fallades originals són de validació de context, no demostren un cas real de col·lisió amb una fila de MySQL. La prova no executa `UsocSecretaryDenialOffer::validate()` en un cas USOC correcte, ni checkout/banc/factura/evidència documental; el cas USOC cobreix exclusivament **el tall previ a SQL per ID incorrecte**. La suite completa SIF/MySQL i l'E2E continuen **NO EXECUTATS**.

**Estat:** implementat i verificat offline en PR DRAFT. Sense merge, DDL, flags ni desplegament. [Dossier funcional](../../04-casos-us/UC-020/2026-10-20-historical-tariff-id-bounds.md).
