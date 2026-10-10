# UC-063 — Crear intenció Redsys des de l'ecommerce

**Estat: VALIDACIÓ PARCIAL (2026-10-09)** · Referència històrica de l'auditoria principal: `main@3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078`. Complement de codi en desenvolupament: PR #293, mai desplegament acreditat.

Aquest directori conté la documentació vigent d'auditoria contrastada estàticament, no una certificació de producció. Les fonts històriques es conserven sota documentacio-pendent-validacio/.

1. [01 · Fitxa funcional, inventari, 4 estats, traçabilitat i decisions](01-fitxa-inventari-tracabilitat.md)
2. [02 · UML ACTUAL_DESENVOLUPAT i FINAL per pantalla, acció i flux](02-uml-actual-final.md)
3. [03 · Matriu de proves, riscos, CI, PR i acceptació](03-proves-i-riscos.md)
4. [04 · Cursa DS_ORDER, proves regressió, conciliació PRs i gates](04-carrera-ds-order-2026-10-09.md)
5. [05 · Evidència real: 9/9 proves PHP simulades executades](05-evidencia-execucio-php-simulat-2026-10-09.md)
6. [06 · Col·lisió DS_ORDER per col·lació CI i proves de regressió](06-collisio-ds-order-collation-2026-10-09.md)
7. [07 · Evidència validada de 11/11 proves PHP simulades sobre el SHA actual](07-evidencia-runner-11-tests-2026-10-09.md)
8. [08 · Runner MySQL focalitzat, doble guard i evidència de refusos](08-runner-mysql-guardat-2026-10-09.md)
9. [09 · CI específica PHP 8.2/8.4, MySQL efímer i asserts 409 sense falsos positius](09-ci-dedicada-i-falsos-positius-2026-10-10.md)
10. [10 · Regles DS_ORDER per canal: CURS vs PACK i prova transversal](10-semantica-idempotencia-ds-order-per-canal-2026-10-10.md)
11. [11 · Verificació explícita d'InnoDB i col·lació de DS_ORDER](11-precondicions-esquema-collacio-2026-10-10.md)

**Revisions pendents abans d'entrega:** fer probes de concurrència MySQL i E2E per canal; confirmar identitats/autorització de les pantalles; reconciliar #227, #240, #211, #267 i verificar paritat preproducció/producció. **Aquesta afirmació s'aplica únicament a PR #286**: no va modificar codi. **PR #293 sí modifica** `sif/src/Service/RedsysPaymentIntentService.php` i fitxers de proves a `sif/tests/`; no toca `original/`, `codi-drive/` ni els adaptadors `web/`. Les modificacions continuen en branca, sense merge ni desplegament acreditat.

**Límit funcional:** UC-063 registra o reutilitza una intenció prèvia al TPV; NO registra cobrament/factura. El procés asíncron és responsabilitat d'UC-003 i UC relacionades.

## Complement posterior a PR #286

La [PR #293](https://github.com/orgmeriemprismacat-del/verifactu/pull/293) conté la correcció de concurrència, dues proves d'integració MySQL encara no executades, **nou proves unitàries simulades EXECUTADES: 9 PASS, 0 FAIL** amb el runner sense MySQL. La còpia local conté nou fitxers PHP amb Git blob SHA verificats, tots amb `php -l` PASS. [Evidència completa](05-evidencia-execucio-php-simulat-2026-10-09.md). La validació MySQL i E2E continua pendent.

L'auditoria principal reflecteix l'estat de `main` abans d'aquesta extensió; el complement distingeix el codi de la nova branca i les nou proves unitàries **executades amb PDO simulat**, sense confondre-les amb la suite d'integració MySQL pendent.

## Lliurament de la nova correcció d'identitat DS_ORDER (2026-10-09)

La PR #293 també corregeix la reutilització indeguda d'una intenció quan `DS_ORDER` només coincideix segons la col·lació SQL `utf8mb4_unicode_ci`, però **no com a cadena exacta**. S'han afegit **2 proves unitàries simulades i 2 proves d'integració MySQL noves**, fins a **11 tests unitaris simulats** a la branca. **Els 2 tests simulats nous SÍ s'han executat i superat; els 2 tests d'integració MySQL continuen NO executats.** L'evidència [05](05-evidencia-execucio-php-simulat-2026-10-09.md) acredita només **9/9 PASS sobre el SHA anterior**, no l'HEAD actual. Vegeu [06](06-collisio-ds-order-collation-2026-10-09.md). El merge i el desplegament continuen bloquejats.

## Estat posterior a l'execució actual del runner — 2026-10-09

**Última evidència confirmada:** [07-evidencia-runner-11-tests-2026-10-09.md](07-evidencia-runner-11-tests-2026-10-09.md) — **11 PASS, 0 FAIL** amb el servei corregit i les dues proves de col·lació, i **9/9 PHP lint PASS**. Els nou fitxers PHP de la còpia local tenen el Git blob SHA exacte de la PR #293. Aquest resultat **substitueix** qualsevol afirmació anterior de «11 proves escrites i no executades»; l'evidència [05](05-evidencia-execucio-php-simulat-2026-10-09.md) continua sent l'històric del SHA previ.

**Pendent de manera bloquejant:** MySQL/InnoDB amb transacció real i col·lació, proves de concurrència T04/T05, regressió comercial per cinc canals, CI i E2E Redsys. **PR #293 DRAFT: no merge, no deploy.**

## Preparació segura per a la validació MySQL

A la mateixa PR s'ha afegit `sif/tests/run-uc063-mysql-races.php`, que apunta als sis tests bàsics de reús, concurrència i col·lació. El runner té comprovació explícita de `SIF_ENV=test`, opt-in `SIF_UC063_ALLOW_RESET=1`, validació `sif_test*` a localhost i bloqueig de la BD. **Sintaxi PHP i dos rebutjos de seguretat comprovats**; no s'ha executat cap consulta MySQL real per manca del driver. Detall i comanda de QA a la [fitxa 08](08-runner-mysql-guardat-2026-10-09.md). **El bloqueig NO-GO de merge continua.**

## CI focalitzada i correcció de qualitat de les proves — 10/10/2026

El workflow [UC-063 offline idempotency regression](../../../.github/workflows/uc063-offline-idempotency.yml) incorpora dos jobs **sense MySQL** (PHP 8.2 i 8.4, lint i 11 proves PDO simulades) i un job **MySQL 8.4 en contenidor efímer**, aïllat i restringit a `sif_test`, per executar els 6 tests de reús/cursa/col·lació. Els asserts dels tests d'integració ja exigeixen el **missatge específic DS_ORDER** en conflictes 409. Els jobs apareixen fallits a GitHub sense passos/logs accessibles: això **no constitueix execució acreditada** de les proves MySQL. Vegeu [09 · evidència i gates](09-ci-dedicada-i-falsos-positius-2026-10-10.md).

**Decisió sense canvis:** PR #293 DRAFT / NO-GO per merge i deploy fins a CI diagnosticada i integració real verificable.

## Revisió de compatibilitat CURS/PACK — 10/10/2026

La política de `DS_ORDER` de la UC-063 **no és la mateixa als wrappers CURS i PACK**. CURS rebutja una comanda explícita diferent si l'operació ja està vinculada, mentre que PACK reutilitza el **DS_ORDER canònic** quan el checkout genera un altre número. La prova existent `testRetryReusesCanonicalPackIntentEvenWhenCheckoutGeneratedAnotherOrder` confirma aquest comportament. S'ha afegit com a **setena prova** al runner MySQL dirigit, sense modificar els serveis PACK/CURS. [Fitxa 10](10-semantica-idempotencia-ds-order-per-canal-2026-10-10.md). **Set proves MySQL pendents d'executar. PR DRAFT / NO-GO.**

## Precondicions d'InnoDB i col·lació a les proves — 10/10/2026

Els dos tests MySQL de col·lació `DS_ORDER` ja comproven a `INFORMATION_SCHEMA` que la columna està realment en `utf8mb4_unicode_ci` i la taula en `InnoDB`, després de migrar l'esquema `sif_test*`. Sense aquesta verificació una configuració diferent podria invalidar la prova. **Codi de prova implementat, execució MySQL pendent**, servei productiu i DDL sense canvis. [Fitxa 11](11-precondicions-esquema-collacio-2026-10-10.md).
