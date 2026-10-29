# UC-107/22 · El mutex canònic no pot reescriure el predicat SQL

**Baseline:** `main@eedccad53b4b5a67bbdd7dc786590c71ec746fcd` (17/10/2026).
**Regla vigent:** `DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01`. Mateix `DNI + CURS + ANY + MES` i `INSC CURS IN ('0','1')` és un duplicat segons la comparació de la WEB real. No canviar estats, identificar per correu/IDPAG ni interpretar que una alta porta cobraments nous autoritzats.

## Incidència descoberta a `main`

`web/inc/Uc107EnrollmentMutex.php::run()` aplica `normalize()` i utilitza **el mateix array en majúscules** per crear `GET_LOCK` i per consultar `hasMatchingEnrollment()`. La normalització en majúscules és adequada per una exclusió conservadora i opaca, però pot canviar el significat de la consulta quan la collation WEB sigui sensible a majúscules/minúscules: un usuari `ab123` no és necessàriament el mateix valor SQL que `AB123`.

Els escriptors WEB actius ja tenen la distinció correcta a `Uc107EnrollmentWriteScope::begin()`: clau del lock normalitzada, comparació amb els valors que la ruta insereix. Aquest lot només porta la mateixa regla **al helper públic `run()`**, sense alterar `normalize()`, `lockName()`, la interfície del store, els cinc escriptors ni el predicat acadèmic.

**Canvi:** un cop validat l'input amb `normalize()`, construir el lookup de `dni/curs/mes` a partir de l'input rebut, amb `any` enter normalitzat; només el hash del lock utilitza els valors en majúscules. Això no afirma que la collation real sigui sensible a majúscules: és una defensa contra la divergència i una preservació del contracte de la BD actual. Els textos de formulari continuen sent responsabilitat de les rutes; el helper no ha d'endevinar cap política de neteja addicional.

## Proves focalitzades, sense dades d'alumnes

- `web/tests/uc107_mutex_raw_lookup_offline_test.php`: store sintètic que simula comparació SQL exacta per distingir escritures amb valors `AB123/TEA` i `ab123/tea`, un únic mutex compartit per les variants, no efectes si la matrícula ja existeix, edicions i esquemes diferents.
- `.github/workflows/uc107-mutex-lookup-offline.yml`: PHP 8.4 lint + únicament el test aïllat. No executa la bateria final `UC107-FIN-01..17`.
- Regressions històriques `web/tests/uc107_enrollment_mutex_offline_test.php` i `web/tests/uc107_mutex_interleaving_offline_test.php` es conserven, sense canviar cap situació de DB real.

**Procedència de fitxers:** helper ja a main blob `146fc9740fda721c278623a183ce2c4e87d4ff33`; model i workflow nous. `original/` i `codi-drive/` intactes. Aquest lot NO modifica `intranet/Intranet.php`, UC-006, REGAL/BESCANVIA #837 aparcada, el broker HMAC #1088, el shell Moodle #1082 ni cap consumer PAY/SIF.

## Estat d'acceptació

Aquesta correcció de coherència del helper és **EN BRANCA fins a revisió/integració autoritzada**, no és una prova de collation MySQL real ni de concurrència. Al main inicial el helper normalitzava el SQL i la regressió sintètica distingirà el comportament anterior del nou. **NO EXECUTAT EN ENTORN:** MySQL 8 / races, HTTP, SMTP, Redsys/AEAT, E2E, UC107-FIN-01..17 (diferides expressament), secrets, flags o DDL. La cobertura principal dels cinc escriptors ja era a `main` abans d'aquest lot; UC-107 continua NO-GO operatiu.
