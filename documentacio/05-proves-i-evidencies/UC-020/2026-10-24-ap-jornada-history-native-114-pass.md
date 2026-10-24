# UC-020/020a — Execució real dels lectors AP/Jornada (24/10/2026)

**PR propietària:** [#1156](https://github.com/orgmeriemprismacat-del/verifactu/pull/1156) · **main actual:** `0393b9b277791c08b3c16e25749151492b6e775a` (aquesta correcció continua en branca, no integrada).

## Fonts exactes

En un directori de prova efímer s'han reconstruït byte a byte els fitxers obtinguts de GitHub. `git hash-object` executat localment coincideix amb els blobs del HEAD de #1156:

- `web/inc/buscarAlumnePrisMa.php` — `72f2ddb5686634431c126a3218ee30dbc771d0e8`.
- `web/inc/buscarAlumneJornada.php` — `6720e1ca5ea1ad96d13cc1ee58ec7466ede4e6cc`.
- `web/tests/uc020a_history_lookup_failclosed_offline_test.php` — `1b92a2197e0e7c636253eb8d7f537da17d890bad`.

## Prova PHP nativa executada

**Entorn:** PHP CLI 8.4.24, sense `mysqli` mitjançant `php -n`, fitxers reals de producció i statements sintètics de test (cap connexió BD).

```shell
php -l web/inc/buscarAlumnePrisMa.php
php -l web/inc/buscarAlumneJornada.php
php -l web/tests/uc020a_history_lookup_failclosed_offline_test.php
php -n web/tests/uc020a_history_lookup_failclosed_offline_test.php
```

**Resultat: 114/114 PASS, exit 0. 3/3 lint PASS.** Les proves diferencien fila existent, fila absent legítima i fallades de prepare/bind/execute/store, inclosa excepció `mysqli_sql_exception`, el retorn HTTP-equivalent 503 i la neteja de l'statement en `finally`. Les causes SQL privades no apareixen en el missatge públic. Els documents, imports i DNI de la prova són sintètics.

## Abast estrictament acreditat

**PROVAT:** semàntica d'errors i elegibilitat dels dos lectors sobre les classes reals en la branca #1156. **NO EXECUTAT:** web/ajax/calcularPreu.php conjunt amb #963, consulta MySQL real, concurrència i connexions d'hosting, preu POST de checkout, HMAC/CSRF, SOAP Carnet Jove, Redsys, PAY/SIF, factura, PDF/QR i AEAT.

La política AP SIF que governa una part del checkout ha tingut una execució separada a #1162 de la seva suite de 29/29, però una prova no equival a una integració de les dues branques. Cal promoció selectiva abans de declarar el desenvolupament complet a main.

Sense merge, DDL, FTP, flags, migracions, desplegament o dades personals reals.
