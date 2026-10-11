# PR #660 — verificació de callbacks caducats

Data: 12/10/2026 (Europe/Madrid). Decisió DEC-REDSYS-2026-10-12-01.
Encàrrec de Meriem: «passa els checks i fusiona».

## Resultat

**65 passed / 0 failed**, sortida 0. PHP 8.3.6, MySQL 8.0.46.
Classes: RedsysCallbackTest (18), RedsysPaymentIntentTest (28), RedsysCallbackWorkerTest (19).
Runtime local instal·lat per aquesta verificació, BD exclusiva `sif_test_callback660`, TCP localhost.
Migracions de la baseline executades amb binlog desactivat només al MySQL local de test.
Cap configuració del hosting ni cap dada real utilitzades.

Runner versionat: `sif/tests/run-redsys-callback-review-tests.php`.
Transcript íntegre: [log](REDSYS-CALLBACKS-CADUCATS-PR660-2026-10-12.log).

```bash
SIF_ENV=test \
SIF_DB_DSN='mysql:host=127.0.0.1;port=33306;dbname=sif_test_callback660;charset=utf8mb4' \
SIF_DB_USER=sif_test \
php8.3 -n -d extension=pdo -d extension=mysqlnd -d extension=pdo_mysql \
  -d extension=ctype -d extension=mbstring \
  sif/tests/run-redsys-callback-review-tests.php
```

Lint PHP correcte per servei, repositori, test modificat i runner.
Ajust del test: MySQL JSON reordena les claus d’objecte; es comparen totes les claus i valors amb ordre normalitzat.
Codi de servei/repositori sense més canvis respecte 9f855233fa4977e8acde4992d9acb20b78ec43fd.

## Identitat del codi executat

Baseline main: `61168923b4502aa0d4161b5900f497138e479328`.
PR head inicial: `9f855233fa4977e8acde4992d9acb20b78ec43fd`; aquesta revisió afegeix ajust de test, runner i evidència.
Les dependències i migracions descarregades s’han contrastat amb els SHA dels blobs Git del head.

SHA-256 dels fitxers crítics executats:

| Fitxer | SHA-256 |
|---|---|
| sif/src/Service/RedsysCallbackService.php | 01a50a8452719d439682dd994afde647b00e21a29b4ab529e90e8d94ec4ee414 |
| sif/src/Repository/RedsysPaymentIntentRepository.php | 24dcf31cdc03339dcfbc3e3feb1a7e133d520eb99184c6e87b83e49e5d7defa6 |
| sif/tests/Integration/RedsysCallbackTest.php | 8024dafaadf976c3070579aa9abdf60deb8f8b4cf174c4e47933305a67552c00 |

## GitHub i abast

Actions del head inicial: UC-014 run 38179844754, job 114589884175; MySQL run 38179844714, job 114589884063.
Tots dos job amb `steps=[]`: **NO EXECUTAT**, no regressió funcional ni PASS.
La via local substitueix aquesta manca d’execució per a l’encàrrec d’integració concret.
Cap revisió ni thread bloquejant a #660 en el control previ; main sense canvis respecte baseline.
Merge normal amb head SHA esperat; no forçar refs de main, proteccions ni checks ficticis.

No és suite general completa, prova Redsys real, validació PRE/AEAT ni desplegament.
La fixture PROCESSED conserva UUID terminal; no simula una liquidació fiscal E2E.
Pendents separats: conciliació operativa i bloqueig global de nous checkouts en REVIEW.
