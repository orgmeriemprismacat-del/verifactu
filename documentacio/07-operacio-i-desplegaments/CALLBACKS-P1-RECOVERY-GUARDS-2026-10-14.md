# P1 callbacks: correcció de recuperació i quarantena atòmica

Data: 14/10/2026. Continuació de la PR #839, no una implementació alternativa.
Base examinada: `c7c81e8e9584450fad1f5a2ce6d08e72a618cdc0` (inclou `main` a `ca9ad9f5c944f206932d912e8ff2b87767b3b01e`).
Abast: UC-003 / UC-051 / UC-067 / UC-068. Sense desplegament FTP, modificació de dades reals, operacions Redsys, SMTP ni AEAT.

## Defectes reproduïts i correcció

1. **Quarantena tardana de claus retirades.** El journal confirmava `CAPTURED` abans que una altra transacció marqués `REVIEW_REQUIRED`. La caiguda entre aquests dos commits perdia la restricció de confiança. `archiveVerified(..., reviewRequired: true)` ara grava la restricció en el primer commit; un duplicat pot passar a revisió, però mai tornar a `CAPTURED`. L'entrada HTTP passa explícitament la procedència de clau retirada. La incidència es pot reconstruir en un replay sense desfer la quarantena ni liquidar el rebut.
2. **Recuperador de cues que prenia una feina encara activa.** `recoverStaleLocks` i `recoverStaleLockByDsOrder` només consultaven l'antiguitat. Ara la recuperació pren el mateix bloqueig `DS_ORDER` que ingress i worker, amb espera zero, i omet les ordres actives. La cerca global només selecciona candidats: la modificació de cada candidat revalida estat i antiguitat sota el bloqueig. Cal executar la recuperació fora d'una transacció externa perquè l'UPDATE quedi confirmat abans d'alliberar el bloqueig.
3. **Fencing massa tardà.** Un worker reprès amb una reserva superada podia arribar al processador de negoci i ser rebutjat només en marcar `PROCESSED`. Ara `assertClaimOwned` comprova ID, estat, identitat exacta i generació `ATTEMPTS` després de prendre el bloqueig i abans de comprovar l'evidència o invocar el processador. Una reserva superada no genera un nou intent ni una incidència en nom del nou propietari.

No s'han modificat el càlcul d'imports, la signatura criptogràfica, la política comercial, les migracions històriques, les factures ni les assignacions. El canvi de quarantena utilitza els estats existents i no requereix una nova migració.

## Evidència executable local

Entorn: PHP CLI 8.4.24. Les còpies locals dels fitxers originals s'han contrastat amb els seus SHA Git blob del repositori abans de modificar-los.

```sh
php sif/tests/run-redsys-ingress-concurrency-offline-tests.php
```

Mateixa suite contra el codi original de la base: **1 PASS / 7 FAIL**.
Mateixa suite contra la correcció: **8 PASS / 0 FAIL**.

La suite executa set escenaris amb les classes de producció i PDO/processador simulats, més un contracte estàtic de connexió de l'entrada HTTP:

- Restricció de clau retirada visible al primer commit.
- Escalada de duplicat a revisió, sense sobreescriure els bytes ni degradar l'estat.
- Pèrdua de resposta després de commit i replay des d'una altra connexió simulada.
- Recuperació dirigida que no pren una ordre activa.
- Recuperació global que separa worker actiu i abandonat.
- Reserva superada que no arriba al processador de negoci.
- Reserva pròpia pre-migració que continua el processament una sola vegada.
- Entrada HTTP que propaga la restricció i no omet la reconstrucció d'incidència en replay.

`php -l`: sense errors en els set PHP nous/modificats i les tres dependències de producció utilitzades per la suite. No és un lint de tot el repositori.

Aquesta evidència NO acredita MySQL real, emissió fiscal, assignacions, enviament de correu, Redsys real ni E2E WEB-PAY-SIF. El PDO simulat comprova ordre de crides, branques i efectes invocats; no substitueix la semàntica de bloqueig/transacció del servidor MySQL.

## Quatre proves MySQL preparades, no executades

Afegides a `sif/tests/Integration/RedsysIngressRecoveryTest.php` i registrades al runner existent:

```sh
php sif/tests/run-redsys-callback-review-tests.php
```

1. Una segona connexió veu `REVIEW_REQUIRED` immediatament després del primer commit.
2. Un replay amb restricció escala l'evidència existent sense sobreescriure els bytes signats.
3. Recuperadors global i dirigit no prenen el bloqueig d'un worker viu; després d'alliberar-lo recuperen la feina antiga.
4. Un worker reprès amb una generació anterior no invoca el processador ni modifica la reserva vigent, fins i tot reutilitzant el mateix nom de worker.

L'entorn local no disposa de `pdo_mysql`, cap driver PDO ni servidor MySQL; aquestes quatre proves no s'han executat. Només s'han de llançar contra l'esquema aïllat de `TestDatabase`, mai contra BD de producció.

## Estat i límits de tancament

Correccions de codi i regressió offline preparades a la mateixa PR #839. No s'acredita que el conjunt P1 estigui tancat. Resta la revisió/integració de la PR, executar la regressió MySQL i les altres suites de signatures/canals de la PR, i després les proves DEV/PRE i de convivència real amb WEB separat.

Els rebuts històrics amb clau retirada, dubtes d'import o correspondència no inequívoca continuen en revisió. La custòdia i el preview de conciliació NO equivalen a liquidació ni autoritzen una factura o pagament nou. La conciliació econòmica final requereix evidència independent de l'adquirent i vinculació autoritzada a l'origen correcte. No s'ha marcat cap històric `VERIFIED` ni s'ha habilitat una via automàtica que inventi aquesta vinculació.

Aquest document complementa `CALLBACKS-LEGACY-REDSYS-CUSTODIA-CONCILIACIO-2026-10-14.md`. Les seves notes anteriors sobre proves no executades queden **SUPERADES PER aquest resultat només per a la suite offline identificada aquí**; la resta de validacions continuen pendents.
