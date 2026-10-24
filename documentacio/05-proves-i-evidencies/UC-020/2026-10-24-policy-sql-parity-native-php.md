# UC-020/020a — Policy Alumne PrisMa, paritat SQL nativa PHP (24/10/2026)

**Repositori:** `orgmeriemprismacat-del/verifactu` · **PR propietària:** #1162 (DRAFT, NO MERGED). `main` consultada `0393b9b277791c08b3c16e25749151492b6e775a`; la correcció AP d'aquesta branca encara **no està integrada**.

## Fonts comprovades byte a byte

S'han copiat al directori efímer de proves, sense accés a GitHub des del contenidor ni dades externes, les dues fonts textuals obtingudes per l'accés autenticat al repositori. `git hash-object` executat sobre cadascuna, coincident amb els blobs reals de la PR:

- `sif/src/Domain/PrismaStudentDiscountPolicy.php`: `a72aceebd29f68f9892ae95603147948897c6713`.
- `sif/tests/run-uc020a-policy-sql-parity-offline.php`: `08bf90566743a43db30259cd03eb529a7ef5bae6`.

La còpia efímera no es considera una versió desplegada i no s'ha modificat cap fitxer del repositori ni de `codi-drive/original` per crear-la.

## Execució real en PHP CLI, sense MySQL

```shell
php -l sif/src/Domain/PrismaStudentDiscountPolicy.php
php -l sif/tests/run-uc020a-policy-sql-parity-offline.php
php sif/tests/run-uc020a-policy-sql-parity-offline.php
```

**PHP 8.4.24 CLI. Resultat executat: `29 PASS / 0 FAIL`, exit 0** per la suite versionada exacta; **2/2 lints PASS**. Les regressions inclouen inscripcions amb pagament positiu/parcial, regal, `GENERAT=1` versus `2/-1/'false'/'no'`, estat `D/M/NULL`, claus d'alias WEB i historial amb fila exclosa seguida de fila vàlida. No hi ha cap PDO/MySQL, HTTP, SOAP, Redsys, SMTP ni efecte fiscal en aquesta prova.

Una reproducció de contrast pròpia amb 20 vectors addicionals ha obtingut `20 PASS / 0 FAIL` sobre **el mateix blob real de política**, però és un harness local complementari, no una suite versionada al GitHub.

## Límits i tancament

**Provat:** la semàntica aïllada d'`ALUMNE_PRISMA_WEB_LEGACY_V2` en el HEAD propietari #1162. **No provat:** el consumidor `PrismaStudentCourseCheckoutService`, històric i tarifes PDO, preus reals WEB, locks i saldo SIF, Redsys, factura/PDF/QR/AEAT, DEV/PRE i desplegament. La comparació amb el SQL físic MySQL i dades històriques s'ajorna per a la validació conjunta autoritzada.

**No es pot donar UC-020/020a per completada a main:** #1162, #1156 i #963 encara requereixen reconciliació/integració selectiva. Sense merge, flags, DDL, FTP, migracions ni desplegament.
