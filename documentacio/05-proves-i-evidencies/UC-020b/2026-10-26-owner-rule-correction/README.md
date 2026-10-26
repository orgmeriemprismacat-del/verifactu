# Evidència nativa · correcció de la regla UC020b/UC116

Codi `3b7cef6d9dc2a0f739ac882c1b6697d889148bb2`, main `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`. [Decisió -03](../../../../00-control/01-governanca/DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03.md) · [Dossier 64](../../../04-casos-us/UC-020b/64-validacio-sense-reacceptacio-idpag-retencio-2026-10-26.md).

- `documentary-44.log`: `php sif/tests/run-uc020b-offline-suite.php`, 44/44 PASS. Serveis reals, PDO/autoritats simulats; no és HTTP ni MySQL.
- `integration-16.log`: `php sif/tests/run-uc020-integration-offline-suite.php`, 16/16 PASS, preview66/saldo67/4000.
- `uc116-12.log`: cada fitxer s’executa en un procés PHP independent; l’ordre i exit consten al log. 12/12 i 355 comprovacions PASS. Lifecycle usa només fitxers temporals sintètics. No s’ha executat una purga d’entorn.
- `node-27.json`: `node <file>` per cadascun dels 27 paths indicats, exit0. Cada sortida declara si és DOM/JS sintètic o contracte estàtic. `ui-38.log` revalida el darrer canvi de text del JS al candidat final.
- `lint-65.log`: `php -l <file>` de tots els 65 PHP del delta de codi, exit0.
- `baseline-results.json` i `baseline-*.log`: tests de regla nova sobre fonts extretes exactament de `278fe7b...`; tres execucions FAIL esperades. IDPAG=0 no compleix el nou contracte; denegació antiga esperava reacceptació; retenció antiga bloquejava hold/final de mes. No s’executa cap servei contra dades reals.
- `preservation.json`: 49 comparacions amb main: 40 idèntics i nou serveis UC116 modificats expressament per -03.
- `provenance-and-results.json`: commit, blobs anterior/final de cadascun dels 71 fitxers, proves, estat, restriccions i pendents. La prova de policy/guard no certifica el pagament bancari complet.
- `attempts/`: assajos inicials d’adaptació dels tests a la regla nova, amb failures conservats. No són els resultats acceptats ni s’atribueixen automàticament a defectes de main.

PHP8.4.27 en Docker `--network none`, `SIF_ENV=test`, sense credencials de negoci; Node24.19.0. Cap MySQL, DDL, flag operativa, grant real, merge a main, FTP, desplegament o accés a justificants reals. Provider concret i worker UC020b encara pendents de desenvolupament; validacions físiques separades al dossier. No certifica tancament global de les cinc UC.
