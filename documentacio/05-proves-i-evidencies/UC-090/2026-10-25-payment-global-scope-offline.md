# UC-090 — Evidència CLI de l'abast global CHARGE · 25/10/2026

**Entorn:** PHP 8.4.24 CLI local. **Comprovats:** els sis blobs Git de branca coincideixen amb `git hash-object` dels fitxers locals executats.

| Fitxer | Blob GitHub |
| --- | --- |
| `sif/src/Service/LateDiscountPaymentScopeReader.php` | `4b3d9d36045d7d2255fc098bc4aaf66b3583af9f` |
| `sif/tests/Unit/LateDiscountPaymentScopeReaderFakePdoTest.php` | `4f118e023a4cdc9e7e4a1105fe72f04934ed9ca8` |
| `sif/src/Service/LateDiscountPaymentGroupBinding.php` | `ae2eae45642fd777240ad4164473a5a994cf1790` |
| `sif/tests/Unit/LateDiscountPaymentGroupBindingPureTest.php` | `5989a8790e60966b7382196fc5c4fb34f111296d` |
| `sif/src/Service/LateDiscountPaymentGroupEvidenceService.php` | `b6db10c85f548f10a7ffad82d162f4433e640d61` |
| `sif/tests/Unit/LateDiscountPaymentGroupEvidenceServiceFakePdoTest.php` | `d8cbeb62ad05484fdc2e2eab2d82aae64e994daf` |

Executat:

```text
php -l [sis fitxers PHP] — 6 PASS (sense errors de sintaxi)
php sif/tests/Unit/LateDiscountPaymentScopeReaderFakePdoTest.php
UC090 global payment scope: 33 PASS / 0 FAIL
php sif/tests/Unit/LateDiscountPaymentGroupBindingPureTest.php
UC090 payment group binding: 23 PASS / 0 FAIL
php sif/tests/Unit/LateDiscountPaymentGroupEvidenceServiceFakePdoTest.php
UC090 group coordinator: 11 PASS / 0 FAIL
```

Cobertura: suma de dues inscripcions dins un mateix `UUID_PAYMENT`, exactitud decimal, pagament confirmat, límits globals i per factura, comprovació de membres de `IDPAG`, reversions fora de la matrícula seleccionada, dades incoherents i reintents amb entrades malformades, estat comercial sense aprovació i absència d'efecte econòmic.

**Limitacions:** test fake-PDO de lectures, stub WEB en prova de coordinador. No proves MySQL real, `SELECT ... FOR UPDATE` amb dues sessions, ni E2E, ni veritat del pagador. El nou codi és read-only i no pot acreditar un dret a retorn o crèdit. Sense DDL aplicada, FTP, merge, desplegament o diners.


## Rectificació de traçabilitat del runner — auditoria 26/10/2026

La revisió del codi **del repositori** ha revelat que els tres tests PHP citats carregaven les classes del directori **equivocat**: `__DIR__ . '/LateDiscount*.php'` des de `sif/tests/Unit`, on no existeixen aquells serveis. Les classes canòniques són a `sif/src/Service`. Per tant, les ordres indicades a l'evidència inicial amb els blobs de test citats **no eren reproduïbles amb aquests fitxers GitHub sense una modificació externa de la ruta**. L'afirmació històrica de **67 PASS** es conserva com a informació reportada, **NO VALIDADA / SUPERADA COM A PROVA DEL RUNNER EXACTE**.

**Correcció versionada a la PR #1295 (sense canviar la lògica dels tests ni serveis):**
- `LateDiscountPaymentScopeReaderFakePdoTest.php`: blob antic `4f118e023a4cdc9e7e4a1105fe72f04934ed9ca8`, nou `880ac2f22dc514664875184338fdddefc35c678c`.
- `LateDiscountPaymentGroupBindingPureTest.php`: blob antic `5989a8790e60966b7382196fc5c4fb34f111296d`, nou `74b25362928bb21c56a7eda114de46b17314ef57`.
- `LateDiscountPaymentGroupEvidenceServiceFakePdoTest.php`: blob antic `d8cbeb62ad05484fdc2e2eab2d82aae64e994daf`, nou `f1169de043a9bd28636a790bc4092ed4a77e53b5`.

**Comprovat en aquesta auditoria:** que els tres `require` nous resolen camins canònics existents al tree Git; no s'han executat PHP CLI ni asserts sobre les fonts actualitzades. Estats: **FIX DE PATH IMPLEMENTAT EN BRANCA; TESTS D'AQUEST LOT PENDENTS DE REEXECUCIÓ**. Les proves de pagament/fiscalitat/host també continuen pendents. Cap merge a main ni DDL/FTP/flags.
