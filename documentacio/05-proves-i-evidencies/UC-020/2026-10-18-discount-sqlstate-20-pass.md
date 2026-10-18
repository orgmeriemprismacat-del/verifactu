# UC-020 · Classificació estricta de SQLSTATE a discount_validation (18/10/2026)

**Baseline:** `main@2e896a69ed75921cf65d157b1264f8590341eec5`. **Branca candidata:** PR #1162, DRAFT, no fusionada. Cap accés a BD, FTP, flags, Redsys, AEAT ni desplegament.

## Defecte i correcció

El blob previ de branca `sif/src/Repository/DiscountValidationRepository.php@eff5f15d9e105df873b32e1cb81e3869768b4d56` considerava que `PDOStatement::fetch() === false` amb `errorCode() === null` implicava que no hi havia una validació comercial. Aquesta resposta SQLSTATE **desconeguda** no acredita una consulta correcta i podria fer continuar un intent de validació nou. També classificava el SQLSTATE `02000` («no data») com error tècnic, malgrat que és absència de fila legítima.

**Adaptació sense modificar SQL ni decisions comercials:** només són resultats buits acceptats `00000` i `02000`, mentre que `null`, cadena buida, `HY000`, `23000` o una `PDOException` del driver donen `SifException::unavailable(503)`. S'aplica a `findByIdempotencyKey` i `findByUuid`, amb `FOR UPDATE` intacte. La inserció de 16 paràmetres i l'import congelat no canvien.

**SHA font corregida:** `137fa459d1b941d248175d4ac183ea6815fef3b0`. **SHA prova nova:** `7d51eb5134e01ca1866cac058242d8c3fe7b4d61`. Els bytes s'han contrastat amb els blobs Git publicats, i la prova s'executa sobre la font real.

## Evidència reproduïble

```sh
php -l sif/src/Repository/DiscountValidationRepository.php
php -l sif/tests/run-uc020-discount-sqlstate-offline.php
php sif/tests/run-uc020-discount-sqlstate-offline.php
php sif/tests/run-uc020-discount-repo-failclosed-offline.php
```

PHP CLI **8.4.24**, proves sintètiques sense PDO connectat:

| Executat | PASS | FAIL | Exit |
| --- | ---: | ---: | ---: |
| Prova SQLSTATE sobre font anterior `eff5f15d...` | 16 | 4 | 1 |
| Prova SQLSTATE amb font `137fa459...` | 20 | 0 | 0 |
| Regressió existent d'inserció/lectura, 24 casos, amb font actual | 24 | 0 | 0 |
| `php -l` dels dos fitxers afectats | 2 | 0 | 0 |

La prova nova és `sif/tests/run-uc020-discount-sqlstate-offline.php`: verifica dues rutes d'identificació, absència `00000` i `02000`, estats desconeguts, excepció d'`errorCode`, fila existent i locking `FOR UPDATE`.

## Estat i dependències

- **Implementat i provat localment en PR**, **no integrat a main**. La peça només corregeix la classificació del resultat de lectura de `discount_validation`, mantenint el registre comercial i la política AP V2.
- **SUPERADA PARCIALMENT:** la descripció de l'evidència anterior segons la qual només `00000` acreditava una absència legítima de files. Es conserva l'històric i les proves anteriors.
- **NO EXECUTAT/ajornat:** MySQL real, transaccions, dos processos, proves E2E del checkout, HTTP WEB/PAY, Redsys, PDF/QR, AEAT, DEV/PRE/PROD. GitHub Actions s'ha de verificar amb els passos del nou SHA; el resultat de CI d'un commit anterior no prova aquest codi.
- **Dependències propietàries intactes:** #1060 (checkout/conciliació), #1156 (lectors WEB), #963 (preview 503), #1052 (PriceGuard), #973 (documental sensible). Cap decisió fiscal nova ni autorització de merge, DDL o flags.


## Reexecució conjunta i resultat de GitHub Actions del nou HEAD

**Commit amb el fix:** `b462e7c24ec22161f054025d50c77aa7469bda59`. Sobre els fitxers byte-idèntics de la branca, s'han executat una segona vegada les tres suites offline disponibles amb PHP 8.4.24: repositoris comercials **110/110 PASS**, persistència de `discount_validation` **24/24 PASS**, SQLSTATE **20/20 PASS**. **Total executat en aquest tall: 154/154 PASS**. Sintaxi de 8 fitxers PHP locals **8/8 PASS**. Ni aquesta reexecució ni els resultats històrics són una prova del checkout complet.

[GitHub Actions run #39172122401](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39172122401) del mateix commit: `conclusion=failure`, job `ap-sif-pure` id `117807201849` amb **`steps=[]`**. Classificació estricta: **CI NO VERIFICABLE**, no hi ha cap pas PHP executat que acrediti PASS ni FAIL; no presentar el job com a prova funcional fallida. Els tests locals queden acreditats només pels seus hashes i les ordres reproduïbles. Continua NO-GO d'entorn, sense merge, DDL ni desplegament.
