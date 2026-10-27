UC-006 · evidència local 27/10/2026

mysql-baseline.txt: mateix runner ampliat amb els dos serveis de producció de HEAD 159745089.
mysql-candidate.txt: mateix runner amb els serveis corregits, restaurats abans d'executar.
comparison.json: noms de les 16 fallades resoltes i de les 18 persistents; zero de noves.
manifest.json: baseline, versions i SHA-256 dels fitxers de la candidata.
php-lint.txt: 9 fitxers PHP modificats/nous, tots correctes.
pure-results.json i run-*.txt: deu runners sense BD, tots amb exit 0.

El bloc CompositePaymentAuditTest del log candidat té 12 PASS / 0 FAIL,
amb HTTP local i transaccions/rollback reals MySQL. La suite sencera continua
vermella: 154 PASS / 18 FAIL. No equival a concurrència de dues sessions,
Redsys/Moodle/AEAT reals, hosting, validació fiscal o desplegament.

Reproducció: PHP 8 amb extensions pdo_mysql, openssl, mbstring, ctype i XML;
PHPRC compartit amb els subprocessos. MySQL 8 local descartable, SIF_ENV=test,
SIF_DB_DSN=mysql:host=127.0.0.1;port=<port_local>;dbname=sif_test_uc006;charset=utf8mb4,
usuari de proves amb grants només sobre BD sintètiques. Configurar també les
BD locals sif_legacy_test i sif_legacy_intranet_test segons sif/tests/README.md.
El servidor sintètic es va configurar per permetre la creació de triggers de
les migracions per l'usuari de proves. No aplicar aquests ajustos al hosting.
No inclou credencials operatives. Executar php sif/tests/run-uc006-tests.php;
TestDatabase verifica nom/host i fresh() esborra dades només del test autoritzat.

Dossier: documentacio/04-casos-us/UC-006/15-auditoria-implementacio-2026-10-27.md

Nota d’integració: retirat un espai final de la sortida var_export del log baseline; resultats i missatges preservats.
