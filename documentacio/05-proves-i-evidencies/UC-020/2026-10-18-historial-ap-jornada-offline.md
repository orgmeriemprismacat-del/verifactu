# Evidència UC-020 — consulta AP/Jornada fail-closed (18/10/2026)

**Estat local més recent:** 114/114 PASS + 3/3 PHP lint, fonts exactes SHA, 18/10/2026. L'evidència de 74 PASS inferior és un tall anterior, **SUPERAT PARCIALMENT** en cobertura però conservat per traçabilitat.

**Base main:** `f6bb6fc926494f4ce4bb77bff9c37a749f186116`. **Branca de treball:** `audit/uc020-ap-jornada-history-failclosed-20261018`, creada sobre `main@b1b9acfac895a47557c546e4523c90d322a1cde6`.

**Entorn executat:** PHP CLI 8.4.24, opció `-n`. Sense MySQL, SOAP, SMTP, HTTP, dades personals, facturació, Redsys, DDL ni flags.

- AP baseline `e4daa463f1afaba259fe459237a0429c7205d1c6`; Jornada baseline `56b0519073b469a1e5aab221fd8178f13d861a8e`. Hashes comprovats amb `git hash-object` i amb els blobs de GitHub.
- **FAIL esperat sobre codi de main abans del canvi:** `UC020_HISTORY_FAIL: ap/prepare: error is explicit and retryable`, exit 255; el lector no retorna l'error tècnic estable en fallar prepare.
- **PASS després del canvi:** `UC-020 AP/Jornada history readers: 74 PASS (actual PHP sources, synthetic statements; no MySQL/HTTP/E2E)`, exit 0. Cobertura AP/Jornada: 0/1/2 files, escenaris prepare/bind/execute/store false, tancament en error, SQL i paràmetres enllaçats.
- **Lints 3/3 PASS**: AP, Jornada i test amb `php -l`.
- **Hashes postcanvi (GitHub i originals executats localment):** AP `8d77988355c938f1f7cbf168fd277ff3e30522b4`, Jornada `e8a4ee511b3a0b684c3ea9648452b02bf2480ffb`, test `ee8c007364433c7e13d39f7e52a17058c61fa768`.

Comandes des de l'arrel d'un checkout de la branca:

```sh
php -l web/inc/buscarAlumnePrisMa.php
php -l web/inc/buscarAlumneJornada.php
php -l web/tests/uc020a_history_lookup_failclosed_offline_test.php
php -n web/tests/uc020a_history_lookup_failclosed_offline_test.php
```

**Diferenciació obligatòria:** aquest PASS és de dues fonts de producció amb dobles PHP, no de l'entorn WEB. **NO EXECUTAT:** PHP/JS complet, MySQL dues connexions, HTTP 503 real i UI (pendent #963), guard servidor `execute/store_result` (pendent #1052), SIF/PAY, SMTP, Redsys i fiscal/AEAT, DEV/PRE. Les verificacions ajornades no es declaren fetes. No s'ha fet merge ni desplegament.

## GitHub Actions sobre el HEAD publicat

HEAD inicial de l'auditoria documental `4d1c77110f3b2f64f0048605fd040176987b679d` (18/10/2026). GitHub reporta `conclusion=failure` per als workflows automàtics [39082573078](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39082573078) (job `isolated-php-checks` 117542409760), [39082573083](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39082573083) (`pay-domain` 117542409663), [39082573075](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39082573075) (`uc111-tests` 117542409560) i [39082573063](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39082573063) (`channel-scope` 117542409485). Tots quatre tornen **`steps=[]`** a l'API de jobs; les dues descàrregues de logs comprovades (isolated-php-checks i channel-scope) retornen `BlobNotFound`.

**Classificació:** FAIL a nivell de conclusió del workflow / **NO EXECUTAT O NO VERIFICABLE** per als tests dins del job; cap stacktrace, pas PHP executat ni error del codi acreditat. Existeix també el workflow `uc106-verified-campus-binding-no-db.yml` run [39082570180](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39082570180) amb conclusió failure, sense atribució a UC-020. **NO** presentar aquests resultats com a PASS de CI ni com a FAIL de la implementació. Les 74 comprovacions locals s'han executat independentment sobre els mateixos blobs PHP del commit publicat; l'acreditació CI requereix un job que realment executi els passos.

## Tall posterior: excepcions mysqli estrictes (18/10/2026)

**SUPERADA PARCIALMENT** l'evidència anterior de 74 PASS únicament pel recompte i per l'abast de fallades simulades. El primer tall continua documentat com a procedència; els 74 casos continuen dins de la suite ampliada.

- **PASS executat novament**: `php -n web/tests/uc020a_history_lookup_failclosed_offline_test.php` amb PHP **8.4.24** -> **114/114 PASS**, `exit 0`. Executa **40 asserts addicionals**: cada lector AP/Jornada rep una `mysqli_sql_exception` sintètica en preparar, enllaçar, executar i emmagatzemar; comprova codi públic 503, excepció prèvia internament disponible, absència de detalls SQL al missatge i tancament del statement preparat.
- **3/3 PHP `-l` PASS** exactament sobre els fitxers publicats, sense connexions ni serveis.
- **SHA de blobs GitHub = `git hash-object` de les fonts exactes executades**: `web/inc/buscarAlumnePrisMa.php` `72f2ddb5686634431c126a3218ee30dbc771d0e8`; `web/inc/buscarAlumneJornada.php` `6720e1ca5ea1ad96d13cc1ee58ec7466ede4e6cc`; test `1b92a2197e0e7c636253eb8d7f537da17d890bad`.
- **Cobertura local, no entorn:** els dobles imiten `false` i `mysqli_sql_exception`; el codi real dels dos lectors és executat, però MySQL real, la resposta HTTP de `calcularPreu.php`, el guard servidor de #1052 i Redsys/SIF continuen **NO EXECUTATS**. Les comprovacions posteriors de GitHub Actions han de ser auditades per job i passos; cap workflow `failure` sense passos acredita regressió PHP.

**Regla:** errors SQL en mode antic (`false`) i mode estricte (excepció) no són denegacions definitives de descompte; cap lectura pot convertir-los en tarifa ordinària. Aquesta normalització tècnica no modifica la decisió funcional DEC-UC020-FALLBACK ni els criteris de preu.
