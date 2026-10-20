# UC-016 — Unicitat de la clau acadèmica del curs al snapshot SIF (20/10/2026)

**Baseline:** `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. **Propietària:** [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), integradora [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099). Cap merge, desplegament, flag o SQL executat.

## Motivació

El `LegacyGroupSnapshotRepository::findCourse()` del SIF consultava `curs` per `ANY, MES, CURS` sense verificar que la clau retornés una única fila; `PDO::fetch()` escollia la primera i podia congelar una fitxa acadèmica arbitrària quan les dades de WEB fossin ambigües. També transformava `ANY` amb `(int)` abans de la consulta, fent que `02026`, `2026.0`, exponents o altres tipus poguessin referir-se a un curs real amb una identitat diferent. **No s'ha constatat cap duplicat real al hosting**.

La regla existent és que un snapshot fiscal GRUP ha de descriure una única inscripció i edició coherent, amb dades d'origen comprovables. La decisió `DEC-INT-PACK-GRUP-2026-10-12-01` i la precisió `DEC-SIF-2026-10-12` continuen vigents; la factura única obligatòria per `IDPAG` es considera **SUPERADA PER** la cobertura fiscal.

## Canvi executable

A `sif/src/Repository/LegacyGroupSnapshotRepository.php@24bd57703f21971dc90acb8e16094463e3b3aef1`:

- es valida `ANY` com a enter positiu literal o cadena ASCII decimal positiva amb round-trip exacte, abans de fer cap SELECT a `curs`;
- es consulta `SELECT ... FROM curs WHERE ANY=? AND MES=? AND CURS=? LIMIT 2` i es rebutja 409 si hi ha una segona fila;
- `GTAF` continua requerit per autoritzar l'abast, però no s'inclou al snapshot congelat, per conservar la identitat de les intencions anteriors;
- les regles de saldo per participant, `IDPAG` mixt, límit 2.000 i responsable únic no canvien.

Aquesta lectura és una validació i consulta del snapshot; no modifica els registres de WEB, cap factura ni CHARGE, i no implica una regla de negoci nova.

## Proves i recuperació

- `sif/tests/Unit/LegacyGroupSnapshotRepositoryTest.php@11b4735dadbdd423775bf5fbcc84b28b79374a66`: dos mètodes nous de regressió; `sif/tests/run-uc016-group-responsible-cardinality-no-db.php@3e5dbf3b2ee20c2f4f50fff144c2ccf8ba2b2123`: runner no-DB que els inclou.
- **Execució real aïllada local:** reproducció literal de `findCourse()` amb PDO sintètic, `php -l` PASS; **19/19 PASS** PHP 8.4.24 i **19/19 PASS** amb `php -n -d extension=pdo.so`. Això **no és** la classe productiva ni el runner Git complet.
- **NO EXECUTAT:** runner complet, dades/índexs MySQL 8, dos workers, Redsys/HMAC, SMTP, AEAT/PDF/QR, navegació, DEV/TEST/PRE i release builder.

Una clau amb múltiples cursos o un any no canònic deixa el pagament en revisió, abans de preparar l'intent bancari. **UC-016 PARCIAL / NO-GO** fins a verificació integrada.
