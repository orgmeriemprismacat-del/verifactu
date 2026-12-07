# Reconciliació PR #881 contra main — 15/10/2026

Base autoritativa final d'aquesta reconciliació: `d2ce24affc851bea13b449323e6aaa77aab842ba`.
Candidat històric #881: `65d889037806185f50660801ff5e99c7077347e5`.

La reconciliació parteix del main actual i aplica només el delta funcional/documental de #881. El primer tall contra `d3a7f647770f2b9995502af99eb3f537f4d0399d` tenia dos solapaments; es van resoldre preservant main. Main va avançar després a `d2ce24affc851bea13b449323e6aaa77aab842ba` amb UC-003 i **cap dels seus vuit paths nous/modificats solapa els 38 paths d'aquest candidat**.

## Resolució conservada
- `.github/scripts/run-channel-route-checks.sh`: conserva els checks vigents de main i afegeix les regressions WEB/PAY i retorn CURS.
- `web/pagina_efectuar_pagament_automatic.php`: conserva `CourseRedsysGatewayGuard`, guards, configuració i canvis vigents; afegeix només `PayCourseReturnContext` i el selector opac URLOK/URLKO.
- Es corregeix l'ordre de càrrega detectat: `CourseRedsysGatewayGuard.php` es requereix abans de `CourseRedsysGatewayGuard::fromEnvironment()`.
- Els altres paths de #881 sense conflicte es reutilitzen pels blobs exactes revisats.

Els documents de proves del 14/10 són evidència dels SHA que indiquen i no es presenten com una reexecució sobre aquest head.

IMPLEMENTAT en branca de reconciliació. La CI automàtica no s'ha disparat en la comprovació inicial. No activa flags, no importa dades i no autoritza desplegament.

## Revisió incremental del 15/10 — configuració Redsys abans del checkout

Sobre el head reconciliat s'ha trobat un error de recuperació: el `require_once`
ja precedia `CourseRedsysGatewayGuard::fromEnvironment()`, però aquesta crida
continuava fora del `try/catch`. Una configuració `SIF_ENV` o URL Redsys
incompatible podia llançar una excepció no capturada abans d'obrir la BD.

- Commit `d92236917b003fc88d05cba285d2a4307bcfc4ef`: trasllada la lectura de
  configuració dins el `try`, elimina el `require_once` duplicat i conserva
  la validació exacta de destinació. Un error retorna el missatge neutre i 503,
  sense obrir BD ni crear cap intent.
- Commit `dc3b819bc3240ba2e1984f56442f5b5725c79b2e`: amplia
  `web/tests/web_pay_route_recovery_runtime_test.cjs` amb dos escenaris de
  l'entrada PHP real: entorn desconegut i URL de PRODUCCIÓ configurada a DEV.
  Les proves s'han *afegit*, no s'han executat encara sobre aquest head.

No es canvien callbacks, worker, flags, imports, factures ni la PR #874 del client.
El retorn CURS continua només en aquesta PR draft; els altres canals no obtenen
un retorn autoritatiu automàtic gràcies a aquesta correcció.

**Evidència nova:** modificació i publicació GitHub confirmades per commit;
cap PASS local, PHP/Node, CI, hosting, Redsys, MySQL o navegador atribuïble
a aquests dos commits fins a executar-los.
