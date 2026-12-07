# UC081 · Evidència de la continuació «implementa»

27/10/2026. Base `9d8af4e8a`, mateixa branca
`fix/uc081-opening-replay-audit-20261027`. [Contracte i implementació](../../../04-casos-us/UC-081/02-implementacio-control-versio-2026-10-27.md).
Fonts exactes a `source-manifest.json`.

| Execució final | Resultat | Fitxer |
| --- | --- | --- |
| MySQL, lifecycle/seguretat/callers/concurrència | 169 PASS / 0 FAIL | `mysql-lifecycle-final.log` |
| MySQL, rebut atòmic i processos | 24 PASS / 0 FAIL | `mysql-atomic.log` |
| Recuperació amb servei/repositoris reals i model PDO | 48 PASS / 0 FAIL | `php-contracts.log` |
| Contractes de font i claus byte-exactes | 20 + 11 PASS | `php-contracts.log` |
| Panell, DOM/HTTP simulats, Node | 59 PASS / 0 FAIL | `panel-mutations.log` |
| Chromium, sessió/API simulades | 4 escenaris agrupats PASS | `browser-synthetic.log` |
| Chromium, HTTP/sessió/HMAC/CSRF/MySQL reals | 19 PASS / 0 FAIL | `http-session-lifecycle.log` |
| Chromium, resposta perduda i recovery HTTP/MySQL reals | 10 PASS / 0 FAIL | `http-atomic-recovery.log` |
| Sintaxi PHP dels 9 fitxers modificats | 9 PASS | `php-lint.log` |

PHP 8.4.27, MySQL 8.4.13, Node 24.19.0 i Chromium local. Els conjunts
comparteixen escenaris: no sumar-los com si tots fossin proves diferents.
Els 48 casos amb PDO simulat també estan al conjunt MySQL de 169.
S'han usat contenidors efímers propis amb `SIF_ENV=test`,
BD `sif_test_uc081` i dades sintètiques, sense connexions a hosting.
Cada suite que neteja dades s'ha executat seqüencialment.

## Què acrediten les proves noves

- Lectura estable de versió i canvi davant nova evidència, encara que ESTAT
  i ASSIGNED_TO siguin idèntics.
- Rebuig de les quatre mutacions d'incidència activa basades en una versió
  antiga, amb capçalera i journal intactes; èxit després de recarregar.
- REOPEN antic no travessa un segon cicle de tancament del mateix estat.
- Replay legítim conserva l'acció original malgrat l'avanç propi de versió.
- Panell estricte requereix versió; legacy continua compatible; permís de
  lectura no permet gestionar ni amb una versió vàlida.
- Canvi extern dels detalls mostrats sense journal invalida la versió.
- Dos processos amb la mateixa versió: un 200, un 409 i una sola assignació.
- Reserva atòmica vincula versió exacta; una versió superada fa rollback i
  conserva el bloqueig preexistent REVIEW_REQUIRED sense atribuir èxit.
- HTTP real: el formulari d'una pestanya antiga rep conflicte, manté
  el responsable introduït i només té èxit després d'una recàrrega explícita.
- Recovery HTTP anterior preservat: una resposta de RESOLVE confirmada
  però perduda es recupera sense reenviar la mutació.

## Execucions intermèdies conservades

`mysql-lifecycle.log`: 167 PASS / 1 FAIL abans d'afegir l'última prova
de deriva dels detalls i corregir l'assertion antiga de rebuig AEAT. La
fallada és la mateixa SENT/DEAD_LETTER ja reproduïda amb el codi inicial
a l'evidència anterior; el canvi final ajusta el test al contracte UC077
integrat i afegeix assertions de la incidència/journal, sense canviar runtime.

`http-fixture-initial.log`: configuració de fixture pròpia errònia,
`SIF_ENV=test` amb origen Intranet DEV, rebutjada pel guard d'entorn existent
abans de la prova de launch. S'ha retirat aquest override del contenidor i
s'ha repetit la suite completa amb l'origen TEST canònic. No s'ha relaxat
el guard ni es presenta la primera execució com a prova funcional superada.

## Reproducció

Amb MySQL local aïllat `sif_test*`, configuració TEST i PHP amb pdo_mysql:

```sh
php sif/tests/run-uc008-lifecycle.php
php sif/tests/run-uc008-atomic-command.php
php sif/tests/run-uc008-atomic-contracts.php
php sif/tests/run-uc008-action-key-exactness.php
php sif/tests/run-uc081-recovery-no-db.php
node sif/tests/run-uc008-panel-mutations.cjs
node sif/tests/browser/incident-panel.cjs
```

Els dos runners HTTP s'executen amb el muntatge de servidors/variables
sintètics de `.github/workflows/uc008-http.yml`. En aquesta sessió s'ha usat
la imatge PHP local `verifactu-php:8.4` i la xarxa d'un MySQL efímer, amb
ports 18087/18088/18089 publicats només a 127.0.0.1. `session.save_path`
compartit entre els tres servidors permet provar la sessió i la denegació
503 de la BD absent. Flags de recuperació activades únicament al servidor
sintètic del port 18089. Chromium usa `/usr/bin/chromium`.

Sense CI remot acreditat, dades reals, SMTP, AEAT real, FTP, migracions
d'entorn, desplegament o activació operativa.
