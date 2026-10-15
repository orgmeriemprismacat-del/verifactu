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
