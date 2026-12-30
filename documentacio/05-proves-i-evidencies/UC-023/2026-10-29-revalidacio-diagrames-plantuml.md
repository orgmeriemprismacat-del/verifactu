# UC-023 — Revalidació de PlantUML corregits (29/10/2026)

**Base de codi:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Fonts:** set diagrames modificats a la PR #1285. **Mètode:** inspecció de text/blob GitHub. **Resultat:** 36/36 controls estàtics PASS. **No és una execució PlantUML ni comprovació de SVG.**

| Diagrama | Blob SHA | Delimitadors | Sense incloure externs | Explicita 503 | Context UC |
| --- | --- | --- | --- | --- | --- |
| `01-casos-us.puml` | `edb5899c1537a7aac00b22e9cc3fbca53c5798ca` | PASS | PASS | PASS | PASS |
| `02-components.puml` | `a595b8bbf86e2f3cf5cf5af198bc258703358513` | PASS | PASS | PASS | PASS |
| `03-sequencia-primera-f1.puml` | `46b4c184e65ee480069dce163211337d6d481331` | PASS | PASS | PASS | PASS |
| `04-sequencia-fraccio-existent.puml` | `95d5c8b725f956740f0c430ed491104d06ef7a4d` | PASS | PASS | PASS | PASS |
| `05-activitats-per-pagina.puml` | `aede2c6a7bcec4c6ce785d84a3596b256b21a181` | PASS | PASS | PASS | PASS |
| `06-estats-recuperacio.puml` | `51f7c5abdf60f1c418592ab9ac391b00fc8a73f2` | PASS | PASS | PASS | PASS |
| `07-classes.puml` | `ae6c6f92f133e4f446a6a847b345e400973186da` | PASS | PASS | PASS | PASS |

## Comprovacions de coherència amb el codi

| Comprovació | Estat |
| --- | --- |
| Dispatcher coordina el postcommit | PASS |
| API installment coordina la projecció | PASS |
| UC047 necessari abans outbox | PASS |
| Seqüència F1: WEB, després UC047, després UC058 | PASS |
| Sense enqueue directe a installment | PASS |
| Balanç if/endif a activitats | PASS |
| ACK incert és explícit | PASS |
| Estats per etapa | PASS |

**Revisió addicional:** nota de classe ancorada explícitament a `Uc023PostcommitManualNoticeRuntime`; la resta de controls estàtics continuen aplicables. Aquest ajust també s'ha comprovat en el text del blob nou.

**Correccions aplicades:** responsabilitat del dispatcher de primera F1, frontera del controlador `installment.php` per la factura existent, pas UC-047 VERIFIED abans d'UC-058, fluxos de REVIEW, ACK incert i estats conceptuals independents. Els diagrames representen un recorregut preparat amb rutes de primera F1 actualment hard-503, **no un canal operatiu**.

**Pendents:** executar `plantuml -checkonly`, render local `-tsvg` amb Graphviz, inspecció visual i registrar manifest/blobs. Les quatre fonts històriques són intactes. No s'han executat proves PHP/Node/MySQL8/HTTP, ni desplegament, DDL, FTP, SMTP, Redsys o AEAT. La PR #1285 continua pendent de revisió i integració.

**Referències:** [PR #1285](https://github.com/orgmeriemprismacat-del/verifactu/pull/1285), [auditoria documental PR #1417](https://github.com/orgmeriemprismacat-del/verifactu/pull/1417), [validació conjunta #1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).
