# AJAX públic — passarel·les fixes (NO-GO, 04/11/2026)

Els 83 fitxers de `public/ajax/**` són entrades HTTP amb un destí PHP
**fix per fitxer** fora del DocumentRoot (`intranet/ajax/**`). No reben
ni construeixen rutes de fitxer des de GET/POST. Aquest codi privat
manté els controls propis de sessió, rols, mètode i CSRF.

Fins al cutover complet, aquestes passarel·les fan `chdir()` a
`intranet/` per compatibilitat amb dependències antigues. Aquesta
mesura **no** substitueix la migració progressiva a `app/`, ni autoritza
a copiar directament els controladors privats dins de `public/`.
Les inclusions noves han d'emprar rutes absolutes amb `__DIR__`.

Validació offline: `php intranet/tests/test-public-gateway-boundary.php`.
Les proves HTTP autenticades d'Apache/PHP 8.4, CSRF i permisos segueixen
pendents; la branca no està certificada per desplegar-la.
