# UC-020a / UC-020d — WEB PriceGuard: errors de MySQLi abans d'IDPAG

**Data:** 20/10/2026. **Repo:** `orgmeriemprismacat-del/verifactu`. **Main de referència:** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` (canvis del 20/10 no afecten els dos fitxers). **Front propietari de la implementació:** [PR #1052](https://github.com/orgmeriemprismacat-del/verifactu/pull/1052), HEAD original `db0aeeeb1ec494c196cffed2bacc2a9ea0eb2e2c`. PR DRAFT / no fusionada.

## Traça i defecte

El POST `web/ajax/enviarInscripcio.php` executa `CourseRegistrationPriceGuard::validate` abans de reservar `IDPAG`, enviar SMTP de recuperació o insertar la matrícula. El contracte vigent diferencia **denegació definitiva** (i possible fallback Carnet Jove → AP → ordinària) d'**indisponibilitat** SQL/SOAP que impedeix confirmar el dret i la tarifa.

A la font propietària anterior `CourseRegistrationPriceGuard.php@29480cc29cb9e645ecbe3c135fbff0ceb3b22f2f`, les tres lectures MySQLi `preu`, `descomptes` i historial `inscripcions` comprovaven només parcialment `prepare`. En mode de driver no excepcional, `bind_param`, `execute`, `store_result`, `bind_result` i `fetch` poden retornar `false`: la validació podria confondre una consulta no executada amb una tarifa no disponible/inelegibilitat real o avançar amb dades incompletes. En mode d'excepció, `mysqli_sql_exception` sense classificació consistent tampoc distingia els 503.

A `enviarInscripcio.php@cd69be04f743cdf8caaf65a64995100559a7d99a`, el `catch` del validador classificava aquests errors tècnics com HTTP **409**; aquest codi és per conflictes reals, no una consulta SQL no disponible.

## Correcció selectiva

| Peça | Blob anterior #1052 | Blob nou candidat |
| --- | --- | --- |
| `web/inc/CourseRegistrationPriceGuard.php` | `29480cc29cb9e645ecbe3c135fbff0ceb3b22f2f` | `f0842b18332278d8e7f7df58839ecdfa772f5f06` |
| `web/ajax/enviarInscripcio.php` | `cd69be04f743cdf8caaf65a64995100559a7d99a` | `ad64e51478abe087ea059290b22b1ec0bce85697` |
| `web/tests/uc020_price_guard_history_failclosed_offline.php` | nou | `add04127b6863a89626ae9e9e2c0de2582b4930a` |

Les tres consultes exigeixen resultat correcte de cada crida; qualsevol error de preparació, bind, execució, emmagatzematge o lectura és un `RuntimeException` de `COURSE_BASE_PRICE_QUERY_FAILED`, `COURSE_DISCOUNT_QUERY_FAILED` o `COURSE_DISCOUNT_HISTORY_QUERY_FAILED` (codi 503). L'estat de base/descompte correctament absent conserva la classificació funcional prèvia, així com el dret AP/Jornada realment no acreditat, la política CJ/USOC, `TIPUS=15`, cupons UNIQUE/MEETING i les regles `ACUM0/1`. `finally` tanca només un `mysqli_stmt` vàlid.

El POST inclou ara aquests tres codis al classificador HTTP 503 existent i allibera el mutex UC-107 abans de respondre. **No es modifica cap regla d'import, SQL, snapshot ni promoció ni es reserva un IDPAG al test.**

## Proves i límits

`php -n web/tests/uc020_price_guard_history_failclosed_offline.php` executa subclasses sintètiques de `mysqli` i `mysqli_stmt` (sense cap servidor, claus, usuari, SMTP ni BD), injectant fallades `prepare/bind/execute/store_result` en les dues variants de l'historial. **22/22 PASS** amb PHP CLI 8.4.24 sobre el mètode `assertEntitlement` extret byte-idènticament del blob nou. La classe completa **no s'ha carregat en aquesta execució local**; el runner versionat invoca també `CourseRegistrationPriceGuard::validate` per als casos base i tarifa (quan la classe completa és accessible) i el workflow executa `php -l` de guard, POST i test. **No es pot comptar cap PASS de la classe completa ni d'Actions sense executar-ne els passos**. El POST s'ha contrastat en codi; classificació 503 **revisada estàticament**, no per HTTP E2E.

Comandes:
```sh
php -l web/inc/CourseRegistrationPriceGuard.php
php -l web/ajax/enviarInscripcio.php
php -l web/tests/uc020_price_guard_history_failclosed_offline.php
php -n web/tests/uc020_price_guard_history_failclosed_offline.php
```

## Dependències i propietaris

- [#1156](https://github.com/orgmeriemprismacat-del/verifactu/pull/1156) controla `buscarAlumnePrisMa.php` i `buscarAlumneJornada.php` del preview; no s'han duplicat.
- [#963](https://github.com/orgmeriemprismacat-del/verifactu/pull/963) té el preview de l'UC-020a amb HTTP503 tècnic. El seu HEAD inclou el fix independent, no cal recuperar un `calcularPreu.php` antic.
- [#973](https://github.com/orgmeriemprismacat-del/verifactu/pull/973) també modifica `enviarInscripcio.php` per l'expedient sensible, i l'UC-020b manté aprovacions funcionals/fiscals pendents; **no** importar-ne un writer obsolet ni habilitar tipus 5–8.
- #1097 ja està integrat a `main` per promocions UC020c/d; **no** reobrir l'escriptura fiscal de cupons.
- La #1052 ja conté diferències d'arquitectura respecte a `main`; cal integració selectiva posterior, mai merge massiu sense revisar.

**NO-GO d'entorn:** cap MySQL/InnoDB real, HTTP, HMAC/CSRF, Carnet Jove SOAP, Redsys, SMTP, AEAT/PDF/QR, DEV/PRE/PROD, DDL, flags, FTP ni deploy. **Implementat només en PR DRAFT.**