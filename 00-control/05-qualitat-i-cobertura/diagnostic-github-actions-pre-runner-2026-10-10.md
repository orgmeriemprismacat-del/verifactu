# Diagnòstic de GitHub Actions sense iniciar jobs — 2026-10-10

## Estat verificat

La PR [#483](https://github.com/orgmeriemprismacat-del/verifactu/pull/483) introdueix el workflow mínim `.github/workflows/ci-runner-diagnostic.yml`.

| Workflow | Run | Job | Conclusió | Passos |
| --- | --- | --- | --- | --- |
| CI runner diagnostic | 38066253349 | 114254383862 | failure | 0 (`steps=[]`) |
| UC-111 integration verification | 38066253355 | 114254383803 | failure | 0 (`steps=[]`) |

El primer workflow només sol·licita `ubuntu-latest`, escriu un missatge, fa `actions/checkout@v4` i comprova fitxers. No depèn de secrets, BD o servei AEAT. La UI/API de GitHub reconeix el workflow i crea el job, però no hi ha cap pas executat.

Aquesta evidència **no identifica de forma concloent l'origen del bloqueig**. També s'ha observat indisponibilitat dels logs (`BlobNotFound`) en una execució anterior.

## Comprovacions administratives que no es resolen editant YAML

1. Settings → Actions → General: confirmar que les accions estan habilitades i que la política permet `actions/checkout@v4`.
2. Settings → Actions → Runners: comprovar disponibilitat i política de runners GitHub-hosted, inclòs `ubuntu-latest`.
3. Billing / Usage / Budgets de l'organització: comprovar restriccions de despesa o pagament que impedeixin provisionar runners.
4. Obrir el run mínim a la UI: buscar missatges de workflow/job anteriors al primer step, especialment avisos d'assignació de runner o facturació.
5. Comprovar els avisos d'estat de GitHub Actions aplicables al moment de les execucions.

## Criteris per tancar #235

- El workflow mínim executa i registra el pas `Runner started` i `checkout`.
- Es tornen a executar sobre el SHA vigent `SIF checks`, `SIF PHP MySQL tests` i els checks de la UC afectada.
- Les proves s'avaluen pels resultats reals; `steps=[]` mai significa PASS.
- No desactivar required checks, ni marcar GO de desplegament, ni modificar dades fiscals per esquivar la incidència.

## Límits

Aquest document no certifica la configuració administrativa del compte ni l'estat d'un servidor MySQL, i no substitueix cap check funcional.
