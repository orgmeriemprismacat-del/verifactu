# UC-016 · Validació del saldo de cada membre GRUP a SIF · 19/10/2026

> Correcció executable propietària [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) amb promoció selectiva prevista a #1099. **No integrada a main, no desplegada ni activada.**

## Defecte i norma vigent

El `GroupBillingScopeReader` de PAY comprova `0 <= PAGAMENT <= A_PAGAR` per cadascuna de les inscripcions actives d'un `IDPAG`, però el `LegacyGroupSnapshotRepository` de SIF reconstruïa el snapshot complet sense tornar a aplicar la mateixa frontera. Si una fila WEB canvia entre la consulta PAY i el nou snapshot SIF, un membre sobrepagat pot quedar compensat matemàticament pel deute d'un altre en la suma global.

La correcció es fa a `sif/src/Repository/LegacyGroupSnapshotRepository.php@844513e6dc8c1f415f0b3eae72eddfae275d9053`: per a tots els membres actius validats com a GRUP i dins del límit de 2.000, analitza `A_PAGAR` i `PAGAMENT` amb `DecimalAmount::cents()` i tipus `string|int`, rebutja valors negatius, subcèntims i no canònics (422/409), i impedeix `PAGAMENT > A_PAGAR` (409). Executa el control abans de buscar responsable i curs, preparar el staging i obrir Redsys. **No recalcula cap preu ni descompte de grup** i no transfereix diners d'un alumne a un altre per arreglar un historial corrupte.

Es conserven la comprovació de tipus mixt per `IDPAG`, `ORDER BY ID LIMIT 2001`, responsable únic, el registre dels participants i totes les millores de `main`. `codi-drive/` i `original/` no es modifiquen.

## Proves i recuperació

- Proves de la classe versionades: `sif/tests/Unit/LegacyGroupSnapshotRepositoryTest.php@e65bf03ea210fce4449f87abe720ce61da0610c3`; el runner `sif/tests/run-uc016-group-responsible-cardinality-no-db.php@fba9418e73b25cc9c16ada29eee0379d1d9bafa2` executa vuit mètodes (incloent sobrepagament i diners malformats). **Runner Git del repositori complet encara no executat**.
- Prova local PHP 8.4.24 dels mètodes exactes reproduïts amb la semàntica de `DecimalAmount`: **15/15 PASS** en PHP normal i `php -n`, lint PASS, sense BD ni HTTP. No és una prova de la classe completa ni de la seqüència Redsys.
- Si la SIF troba saldo per participant invàlid, ha de bloquejar el checkout i requerir revisió/conciliació de dades d'origen. No repetir el callback, alterar factures ni compensar automàticament saldos.

**Pendents:** executar runner real PHP, MySQL 8 amb concurrència i dues connexions, callback bancari, assentaments `payment_allocation` per ordre de ID, recuperació postcommit i prova WEB→PAY→SIF. Multi-receptor fiscal continua `PENDENT VALIDACIÓ FISCAL`; UC global **PARCIAL / NO-GO**.
