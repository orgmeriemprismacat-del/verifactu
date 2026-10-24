# UC-023 · UML PlantUML del recorregut conjunt

**Tall de font:** `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74` (24/10/2026). **Documents actualitzats:** 01–07, diagramació documental de UC-002/023/047/058 i estat 503/410, flags OFF, sense considerar-la com a prova E2E. **Històric conservat:** quatre blocs `@startuml` copiats literalment de `documentacio-pendent-validacio/07-uml-integrat/uc-023-registrar-fraccio.md` (blob `fafcacc48f1fa64ea718821c03d7874fb45a7b4e`); poden contenir hipòtesis **superades**. Els diagrames Mermaid originals es mantenen al document d'origen, sense promoció automàtica.

Normes: [DEC-FRAC-2026-10-11-01/05](../../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md), [decisió conjunta](../../../../00-control/01-governanca/DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01.md), [proves ajornades #1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239). Els diagrames d'activitat i seqüència **representen el recorregut objectiu**; avui els endpoints són 503.

## Render local segur

Cal instal·lar PlantUML i Graphviz **localment** o especificar `PLANTUML_JAR` a un JAR local. No emprar cap servidor extern: el repositori és privat.

```bash
bash documentacio/04-casos-us/UC-023/uml/render-uc023-local.sh
# o PLANTUML_JAR=/ruta/plantuml.jar bash documentacio/04-casos-us/UC-023/uml/render-uc023-local.sh
```

El script executa `-checkonly` i `-tsvg` per a tots els `.puml` i deixa `manifest.txt` amb renderer, HEAD, SHA256 i resultat. Rebutja SVG absents. Revisar visualment abans d'integrar els SVG a GitHub. **No activa res: ni Redsys, ni BD, ni enviaments, ni producció.**

**Estat del tall:** 11/11 delimitadors/absència d'include remot comprovats estructuralment; **no** s'ha executat PlantUML natiu ni s'ha validat sintaxi/render SVG; tests funcionals ajornats a #1239.
