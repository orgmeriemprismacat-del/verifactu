# UC-011 · Integritat transaccional i tests verificats (29/10/2026)

**Propietari:** PR #870. **Fonts auditades:** main `bb95be488c51ab96be01252af434f083fad696b6`, PR #870 `94b489bb0a272681d71d427aae2f320aa1f33f59`, PR #1410 `14e3ec528dd3d6a4debad86b6c6141d655b5508a`. No DDL/DML ni merge executats.

## Defecte real de l'importador

El `sif/src/Database/TransactionRunner.php` del HEAD inicial de #870 utilitzava el blob `a4d951e371e6f64d8301f13baa9a0d26233f93c8`: iniciava i confirmava transaccions sense comprovar el valor booleà de `beginTransaction()` o `commit()`. Per tant, un `false` de COMMIT podia acabar en resposta d'èxit i deixar un importador històric R aparentment complet.

La branca **ara reutilitza, byte a byte**, el `TransactionRunner` de `main` (blob `2d34fbabf9b24c6cebcfb1a848f6b05644347da9`, commit `44df12053b1531bf0f66bb63bb64cf089fdf7665`). `BEGIN=false` no invoca el callback; `COMMIT=false` produeix `SifException 503` i **no** reexecuta el callback; un error de rollback no pot amagar la causa principal. Això és necessari per a 2–20 originals per rectificativa i per a l'idempotència.

## Proves realment executades en aquest torn

| Prova de codi | Resultat | SHA del runner exacte |
|---|---:|---|
| `run-uc011-exact-decimal-pure.php` | **43 PASS** | `e1fe4be57bfc65b745d8d33a2be4e120a28ccbb2` |
| `run-uc011-rectification-evidence-pure.php` | **24 PASS** | `ab2e4e9fd7284c52e563f0045c21a22f1aebd0b5` |
| `run-uc011-transaction-runner-no-db.php` | **6 PASS** | `92bed85bfb330cbbb9ac5126aadc3e3df842c56b` |

**73 PASS, 0 FAIL**, PHP 8.4.24, mateix SHA dels tres components de producció i dels tres runners. Proves de transaccions amb PDO simulat, sense MySQL. Els errors de BEGIN, COMMIT no confirmat, excepcions de writer, rollback fallit i cas d'èxit estan exercitats explícitament.

## Regressions antigues reparades però encara no executades

- `run-uc011-pdo-false-returns-no-db.php`: eliminat el test de `insertDocument()` perquè el mètode es va suprimir quan es va separar custòdia real de metadades fictícies. Ara prova **16** camins vigents. El payload té `source_type` canònic.
- En aquesta mateixa suite, la simulació de fallada a l'original d'una R utilitza **evidència rectificativa vàlida**, de manera que la prova espera un 503 del PDO realment fallit i no un 422 anterior per manca d'evidència.
- `run-uc011-decimal-idempotency-no-db.php`: afegit `source_type` i una asserció que exigeix el missatge específic de **decimal**. Així el test de `10.001` no pot passar per un 422 de procedència d'origen.

Aquests dos runners estan **versionats però no executats**, perquè el checkout PHP complet inclou classes dependents i l'entorn disponible no té `pdo_mysql` ni `mbstring`. No atribuir-los PASS sense execució.

## Fronteres i bloquejos

El model multi-original R i l'evidència fiscal continuen sota #870; l'esquema `historical_invoice_legacy_coverage`, backfill i ledger continuen sota #1410/MigrationRunner. No imputar CHARGE a partir de `MIGRACIO` ni desar un PDF regenerat com si fos l'original custodiat. Les 293 R pendents continuen amb `REVIEW_REQUIRED`.

**NO-GO MySQL8/DEV/PRE/PROD:** manca executar el paquet d'integració `sif_test*` amb schema, claims, 2 originals, fallada de segon INSERT, commit ambigu i reintent per ID/UUID; manca revisió material fiscal i conciliació de la PR amb el `main` actual. Cap BD, factura, moviment, AEAT, PDF ni registre fiscal modificat.
