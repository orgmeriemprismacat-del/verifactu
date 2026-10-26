# UC-023 — Validació pura del destí MySQL del CLI d'evidència

**Data:** 2026-10-20  
**Abast:** només target de lectura, abans de PDO. Dades sintètiques.  
**Repositori:** orgmeriemprismacat-del/verifactu · **Branca propietària:** #1145.

## Provenança executable

- `sif/src/Service/Uc023EvidenceDatabaseTargetGate.php`: Git blob `db4780a7cfd42a8bcba8df9779953a909142aaf7`.
- `sif/tests/run-uc023-evidence-target-gate-pure.php`: Git blob `5ded73174a61c784d0fa314c76b066dd8a9a9e5f`.
- Aquests blobs són byte-idèntics als fitxers PHP utilitzats en el muntatge local selectiu (comprovació `git hash-object`).

## Resultat observat

```text
PHP CLI 8.4.24
php -l sif/src/Service/Uc023EvidenceDatabaseTargetGate.php       PASS
php -l sif/tests/run-uc023-evidence-target-gate-pure.php          PASS
php sif/tests/run-uc023-evidence-target-gate-pure.php             30 PASS / 0 FAIL; exit 0
```

Escenaris: mappings DEV/TEST/PRE/PROD, alias de nom i majúscules, TEST amb sufix, migració sobre esquema no productiu, prod confós amb DEV/PRE/TEST/MIGRATION, `dbname` duplicat, absent, malformat o canviat, DSN d'un altre driver i entorn desconegut. El runner no consulta configuració secreta, no crea PDO ni es connecta a MySQL. L'ordre de crida del CLI i el test estructural queden versionats al mateix commit.

## Què NO prova

No acredita permisos MySQL read-only, host efectiu, esquemes físics, integració de les PR #929/#903/#1022, banc, emissió F1, any webhook, efectes postcommit, AEAT ni PRE/PROD. No s'ha executat el CLI complet amb `sif/config/sif.php`, ni es marquen verdes proves no efectuades. El blocatge fiscal/funcional de UC-023 continua **NO-GO**.

No secrets ni dades reals, migracions, flags, FTP, deploy o merge.


## Revalidació de grafia física del schema — 20/10/2026

Versió corregida dels mateixos fitxers:
- Classe Git blob `a208e334300f357889fed0a8ef321859fda6ff4e`.
- Runner Git blob `d628a35ae9e277cad63ea3d0ea1881b48901fb5a`.

PHP CLI 8.4.24, byte-idèntics als fitxers executats:
```text
php -l Uc023EvidenceDatabaseTargetGate.php         PASS
php -l run-uc023-evidence-target-gate-pure.php     PASS
php run-uc023-evidence-target-gate-pure.php        32 PASS / 0 FAIL; exit 0
```

Els casos afegits rebutgen `dbname=FACTURES` i prefix `MySQL:` no canònics; `SIF_ENV=PRODUCTION ` amb `mysql:dbname=factures` continua permès per la política pura, **subjecte al gate de producció del CLI**, no activat. **SUPERADA PER aquest resultat** la prova de 30 casos anterior del mateix runner: no sumar resultats de versions diferents.

Lints del CLI complet, el test estructural en repositori complet, MySQL, HTTP, banc, AEAT i entorns continuen NO EXECUTATS. No s'han utilitzat secrets ni dades reals.

## Evidència executada — guard pre-PDO + schema postconnect (20/10/2026)

Es van executar localment amb PHP CLI 8.4.24 **els fitxers exactes de la branca #1145**. `git hash-object` de cada còpia executada va coincidir amb el Git blob respectiu:

- `sif/src/Service/Uc023EvidenceDatabaseTargetGate.php`: `068bec4643cf570d6310b5d44cf9835c4b9f064e`.
- `sif/tests/run-uc023-evidence-target-gate-pure.php`: `8b96c2cbd4f945e8145c54997fc1a0f9ba32d48b`.

```text
PHP CLI 8.4.24
php -l Uc023EvidenceDatabaseTargetGate.php      PASS
php -l run-uc023-evidence-target-gate-pure.php  PASS
php run-uc023-evidence-target-gate-pure.php     37 PASS / 0 FAIL, exit 0
```

Dels 37 casos, 32 proven l'assignació `SIF_ENV`/DSN sense cap PDO; cinc proven `assertConnectedSchema` amb un PDO i PDOStatement **simulats** que només responen a `SELECT DATABASE()`. Rebutja esquema físic diferent, `FACTURES` en lloc de `factures`, `NULL` o fallada de consulta; accepta únicament coincidència exacta. No es fa cap connexió real ni cap query al servidor.

**SUPERADA PER aquest resultat:** la xifra històrica de 32 PASS del mateix runner. Continua **NO EXECUTAT** el CLI complet amb configuració/connexió MySQL real, grants, dues sessions i efectes de la composició amb #929/#903; cap GO fiscal/operatiu ni desplegament.
