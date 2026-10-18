# UC-020 — persistència de la validació comercial: PDO fail-closed (18/10/2026)

**Baseline:** `main@2e896a69ed75921cf65d157b1264f8590341eec5`. **PR destinatària:** #1162 (branca, DRAFT). **Abast:** dependència directa `PrismaStudentCourseCheckoutService` → `DiscountValidationRepository`, únicament lectures idempotents per clau/UUID i `INSERT` de validació. No s'ha alterat l'SQL, el `RULE_VERSION`, l'import, cap política comercial, fiscal ni de fraccionament.

## Defecte real reproduït

El repositori de `main` (`sif/src/Repository/DiscountValidationRepository.php`, blob `3d542df687dd55359582a85f4c74cc24624bba8f`) no comprovava els booleans de `prepare/execute`. Quan `PDO::ERRMODE_SILENT` retorna `false` per `execute()`, una lectura podia retornar `null` en lloc de fallar; el checkout podia intentar crear una segona validació amb la mateixa clau idempotent. En `insert()`, un `execute=false` podia retornar el rebut lògic com si s'hagués persistit. Les restriccions de BD podrien bloquejar duplicats, però no substitueixen una comprovació explícita.

### Correcció publicada

- Nou blob del mateix fitxer: `eff5f15d9e105df873b32e1cb81e3869768b4d56`; manté `findByIdempotencyKey`, `findByUuid`, `insert` i arguments originals, `FOR UPDATE` i 16 valors de la inserció.
- `fetchOne` exigeix `prepare` i `execute` correctes; si `fetch=false` i SQLSTATE indica error (no `00000`), respon `SifException::unavailable(503)`; una consulta correcta i buida encara retorna `null`.
- `executeRequired` no retorna un rebut d'alta quan l'INSERT no s'ha executat. `PDOException` a qualsevol etapa també es classifica 503 genèric, sense exposar dades internes a l'usuari.
- És una correcció del contracte PDO, **no** una nova aprovació fiscal ni una modificació de l'idempotency key. El checkout propietari `PrismaStudentCourseCheckoutService.php` pertany al front #1060, no s'ha alterat.

## Prova reproduïda en entorn local sense BD

**Codi real executat:** PHP 8.4.24 CLI, classe de producció amb el blob Git exacte, `SifException.php` blob `666b776e462322f5112b52908a178e9a026cc979` i el runner amb blob `9a05d42aee92408eb30653887840835983ce3b95`, tots comprovats amb `git hash-object`.

**Ordre:** `php sif/tests/run-uc020-discount-repo-failclosed-offline.php`. La prova construeix dobles `PDO/PDOStatement` sense obrir cap connexió; controla `prepare`, `execute`, `fetch`, SQLSTATE, la consulta `FOR UPDATE` i les 16 dades d'`INSERT`.

| Font provada | PASS | FAIL | Sortida |
| --- | ---: | ---: | --- |
| Blob original `3d542df...` | 8 | 16 | exit 1 — defecte reproduït |
| Blob corregit `eff5f15d...` | 24 | 0 | exit 0 — correcció acreditada |
| `php -l` (font, test) | 2 | 0 | PASS |

**Límits:** és un test del repositori real amb PDO simulat, **no** un test MySQL/InnoDB ni una invocació E2E del checkout. Les comprovacions SQLSTATE diferents d'`00000` són una protecció addicional; una lectura que retorna `false` amb SQLSTATE desconegut requereix conciliació operativa i no es considera evidència d'execució MySQL en aquest lot.

## Classificació i dependències

- **ADAPTAT** `sif/src/Repository/DiscountValidationRepository.php` sense recuperar codi llegat; classe canònica desenvolupada, sense font homòloga validada a `codi-drive` o `original`. **Prova nova** al mateix PR.
- **JA CONSOLIDAT** `sif/src/Exception/SifException.php`; reutilitzat, no modificat.
- **PENDENT D'UN ALTRE FRONT:** `PrismaStudentCourseCheckoutService.php`, propietari #1060, encara requereix conciliació de possibles errors PDO dins els locks i les consultes d'intents bancaris.
- **NO EXECUTAT:** suite conjunta, MySQL de dues connexions, HTTP, Redsys, SIF, factura/PDF/QR/AEAT, test de permisos del hosting, DEV/PRE/PROD. Mantenir aquests gates expressament ajornats; no activar flags, no DDL, no merge ni desplegament.

**Estat d'aquest tall:** una bretxa de persistència comercial reproduïda i corregida en PR, PASS offline exacte. UC-020 global encara PARCIAL.


## Addenda del 18/10 — SQLSTATE desconegut i 02000

**SUPERADA PARCIALMENT** la interpretació de la secció anterior, limitada a `00000`: en una lectura `fetch() === false`, `02000` és absència correcta, però `errorCode() === null` no és una prova vàlida d'absència i s'ha de bloquejar amb 503. El nou blob del mateix `DiscountValidationRepository.php` és `137fa459d1b941d248175d4ac183ea6815fef3b0`, que substitueix a la PR l'intermedi `eff5f15d...`. Prova `run-uc020-discount-sqlstate-offline.php` SHA `7d51eb5134e01ca1866cac058242d8c3fe7b4d61`: baseline 16 PASS / 4 FAIL, correcció **20/20 PASS**. La regressió anterior també reexecutada amb el canvi: **24/24 PASS**, sense BD real. [Matriu i evidència reproduïble](2026-10-18-discount-sqlstate-20-pass.md).

S'han conservat SQL, claus, `FOR UPDATE`, idempotència, dades fiscals i el front propietari #1060. Cap merge, migració, flags ni desplegament.
