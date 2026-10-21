# UC-047 — Validació real del consumidor REGAL i 152 proves PHP (21/10/2026)

**Estat:** implementació propietària a [PR #946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946), encara DRAFT i no fusionada. **PHP 8.4.24 executat localment sobre blobs Git exactes: 152 PASS / 0 FAIL, exit 0.** La validació continua delimitada a vuit contractes sense BD; no acredita MySQL, HTTP, Redsys bancari ni el release que depèn de #976.

## Canvi de prova i runner publicat

- `web/PagamentRegalAutomatic.php@0e67a07e62a14f30c20ce821659d7745b1750aa7` és el fitxer **real** de la pàgina WEB, executat sense constructor ni peticions HTTP, amb `PrismaPayUrls.php@f430a9e5b4630ab2e2c471cad641d47792e8945e` i `SifLegacySummaryReader.php@c975d17abf2205d75d5fcdb107ee0e1c6042af19`.
- `sif/tests/run-uc047-web-reader-no-db.php`: en la versió precedent `@8933aff464f2284c8a4cbc976f88e475cc5aa65e` els casos PASS no retornaven un comptador agregable. Ara el mateix test manté el comportament i imprimeix el recompte explícit `41 PASS / 0 FAIL`. Blob **`ead136d0cf196607962c81746ccf3fd8d2c0aa19`**, commit [9fbf86fc](https://github.com/orgmeriemprismacat-del/verifactu/commit/9fbf86fc59086eb8df54f47037dfeef82ff02df3).
- `sif/tests/run-uc047-contracts-no-db.php`: afegit el vuitè procés independent del consumidor REGAL. Blob **`e7bf2a168eee39783a44bc35b72fad784ffd06ce`**, commit [499c4235](https://github.com/orgmeriemprismacat-del/verifactu/commit/499c42351e0e71e7d093f8bc9b56406249c0e3fd). Ja figura al workflow `.github/workflows/uc047-offline.yml`, abans de `run-uc047-offline.php`; cap canvi al worker o manifest de #976.

## Execució independent a PHP CLI 8.4.24

S'ha reconstruït localment un **checkout acotat als fitxers efectivament necessaris**, copiant-los byte a byte del contingut de GitHub i comprovant `git hash-object` de les fonts i proves contra els blob SHA de la PR #946. No és un clon del repositori sencer.

| Contracte | PASS | FAIL |
| --- | ---: | ---: |
| Mutacions de wiring de worker amb fixtures sintètiques | 11 | 0 |
| Processador Redsys **real** amb PDO/serveis simulats | 17 | 0 |
| Journal **real** i les quatre transicions durables amb PDO simulat | 18 | 0 |
| Procedència `PROJECTION_KEY` i història immutable | 7 | 0 |
| Lector WEB i historial orfe | 18 | 0 |
| Lector estricte i sis estats de cobrament | 26 | 0 |
| **Consumidor real `PagamentRegalAutomatic`** per reflexió, sense constructor | **41** | **0** |
| Preflight de credencials del writer WEB (sense xarxa) | 14 | 0 |
| **TOTAL** | **152** | **0** |

Comanda: `php sif/tests/run-uc047-contracts-no-db.php` → **exit 0, 152 PASS/0 FAIL**. SHA-256 de la sortida exacta, inclòs el salt final: `e1244bb14184f8c691e77896be518bdc6c3b58679bb4df6ae14bfcf629d449b2`.

El test WEB separat `php sif/tests/run-uc047-web-reader-no-db.php` dóna **41 PASS/0 FAIL, exit 0**; SHA-256 de la seva sortida `602cbb2f2a732becfa5380c3eed10b9cc58beb3d638752d2cc3d4a1743c59efc` per a la versió original sense recompte numèric. En el consumidor real s'han provat les prioritats `SIF` sobre `FACT_REL`, `PENDING`, `PARTIAL`, `PAID`, `OVERPAID`, `REFUNDED` i `PARTIALLY_REFUNDED`, l'absència de saldo parcial inventat, errors de lectura sanititzats i fallback històric quan no hi ha projecció. El constructor WEB, les plantilles, el TPV i la BD **no** s'han invocat.

**Evidència amb els 8 grups, SHA Git i límits:** [2026-10-21-real-core-contracts-152-pass.json](../../05-proves-i-evidencies/UC-047/2026-10-21-real-core-contracts-152-pass.json).

## Límits, propietaris i estat de lliurament

**No executat:** `php sif/tests/run-uc047-offline.php` sobre checkout complet, integració MySQL8 amb InnoDB/GET_LOCK/dues sessions, PHP WEB/mysqli natiu del hosting, HTTP REGAL/checkout/TPV, callbacks Redsys, permisos reals, SMTP/AEAT i DEV/PRE/PROD. Els dobles no acrediten atomicitat física ni sincronització instantània entre SIF i WEB. GitHub Actions anteriorment reportava failure **abans dels passos**; no confondre'l amb un FAIL PHP.

**Dependència propietària #976:** `sif/config/pay-domain-deployment.json` sense 8 dependències SIF + lector WEB UC047, i `sif/scripts/process-redsys-callback-queue.php` sense sisè `summaryWriterDb`. A #946 no es modifica cap d'aquests fitxers compartits. Els escriptors comercials CURS/PACK/GRUP han de tenir autoritzacions específiques, no ampliar els permisos de `SIF_LEGACY_DB_*` ni usar el writer mínim de resum per diners.

**Governança:** DEC-UC047-STATE-2026-10-16-01 aprovada **dins de la PR**, encara no a main; la proposta anterior es conserva **SUPERADA PER**. `original/` i `codi-drive/` intactes. Sense merge, FTP, DDL/migració, grants, secrets, flags, cron, emissió o pagaments reals.

**Classificació:** DOCUMENTAT / IMPLEMENTAT EN #946 / **PROVAT FOCALMENT (152 PASS)** / INTEGRACIÓ I VERIFICACIÓ D'ENTORN NO-GO.
