# UC-023 · Evidència PHP de correlació terminal binària

Data: 21/10/2026. Abast: política pura de lectura posterior al cobrament, PR #1145.

## Identitat dels fitxers executats

- `sif/src/Service/Uc023TerminalCorrelationPolicy.php`, Git blob **e206520f2fbb161bb00a64eac239c87a1b7faf45**.
- `sif/tests/run-uc023-terminal-correlation-pure.php`, Git blob **1f5a02fc975f6c69a096569300211e9b7eeb4f08**.
- Les còpies PHP locals utilitzades es van contrastar amb `git hash-object` i coincideixen amb els dos blobs de la branca.

## Registre de proves realment executades

```text
PHP 8.4.24
php -l sif/src/Service/Uc023TerminalCorrelationPolicy.php         PASS
php -l sif/tests/run-uc023-terminal-correlation-pure.php          PASS
php sif/tests/run-uc023-terminal-correlation-pure.php             24 PASS / 0 FAIL, exit 0

Mutació només local del contracte font:
  CAST(CORRELATION_ID AS BINARY) -> CORRELATION_ID
php sif/tests/run-uc023-terminal-correlation-pure.php             22 PASS / 2 FAIL, exit 1
```

Els vint primers casos proven directament el mètode `one()`, incloent identificadors canònics, referències diferents per majúscules, zero o múltiples correlacions, `NULL`, valors no textuals, límit de 120 bytes, espais i caràcters de control. Els quatre casos de font consulten un **extracte local representatiu** del SQL del CLI, no el fitxer complet. La comprovació funcional de la política fa servir els fitxers exactes del repositori; la part de SQL només és inspecció estàtica. No s'ha provat la collation sobre MySQL.

La prova mutant ha retornat exit 1 i la còpia local del SQL s'ha restaurat, sense canviar cap fitxer del repositori. El runner versionat està integrat al workflow `confirmed-receipt-routing.yml`; els resultats del workflow no se suposen PASS sense passos verificables.

## NO EXECUTAT

CLI sencer amb PDO i `sif/config/sif.php`, MySQL 8 real, concurrència i replays econòmics, banc, AEAT, correus, PDF/QR, HTTP i entorns. No s'han executat migracions, escrit registres ni canviat flags o secrets. Aquest resultat no acredita un emissor F1 manual ni un GO de UC-023.

L'històric de proves del planificador, l'inspector i els guards DSN es conserva amb els SHA corresponents i **no es suma** a aquests 24 casos com si constituís un E2E únic.
