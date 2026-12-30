# UC-023 · UML PlantUML del recorregut conjunt

**Revalidació documental:** 29/10/2026, respecte al **codi de** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. La primera versió de la branca era del 24/10 `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`; queda conservada a l'historial Git. **No** s'ha fusionat aquesta PR a main ni s'ha obert el circuit de cobraments.

## Fonts mantenibles

| Fitxer | Visió | Correcció de 29/10 |
| --- | --- | --- |
| `01-casos-us.puml` | Actors i límits UC-002/023/047/058 | Separa compra WEB, TPV/UC025, primera F1 manual i F1 existent; UC047 abans de UC058 |
| `02-components.puml` | Canals, SIF, BD i responsabilitats | Introdueix Dispatcher, API installment, resum UC047 i outbox; elimina PROJECTED→SMTP directe |
| `03-sequencia-primera-f1.puml` | F1+CHARGE i recuperació | Dibuixa despatx, AtomicHandoff, CanonicalIssuer, COMMIT, WEB, UC047 VERIFIED, UC058 |
| `04-sequencia-fraccio-existent.puml` | Imputació a F1 existent | Endpoint `installment.php` invoca projector postcommit, **no** encola UC058 directament |
| `05-activitats-per-pagina.puml` | Alternatives i errors | 503 real, TPV separat, història ambigua, primera F1, ACK incert i guards UC047 |
| `06-estats-recuperacio.puml` | Estats conceptuals per etapa | Diferencia COMMIT, WEB, resum UC047 i outbox; **no** són un únic ENUM de BD |
| `07-classes.puml` | Responsabilitat de classes | Dispatcher és propietari del postcommit; el servei de pagaments no crida el projector directament |

Els set diagrames són **fonts editables**; cap imatge generada o prova de render està integrada. **Actualment la pàgina Intranet i APIs de primera F1/manual/revisió/aprovació tenen HTTP 503 predispatch i flags OFF:** els fluxos dibuixats són de codi preparat, **no** de comportament operatiu accessible.

**Històric preservat:** quatre diagrames `uml/historics/*.puml` copiats del dossier `documentacio-pendent-validacio/07-uml-integrat/uc-023-registrar-fraccio.md`; tenen hipòtesis superades i no són font canònica. No s'han modificat en aquesta revisió.

## Fonament i proves

- [Decisions de fraccionament](../../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md).
- [Decisió conjunta UC-002/023/047/058](../../../../00-control/01-governanca/DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01.md).
- [Codi d'Intranet](../../../../intranet/alumnes-pagaments.php), [API de fracció existent](../../../../sif/public/api/payments/installment.php), [dispatcher de primera F1](../../../../sif/src/Service/Uc023FirstManualSettlementDispatcher.php), [runtime outbox](../../../../sif/src/Service/Uc023PostcommitManualNoticeRuntime.php).
- [Matriu d'auditoria i incoherències](https://github.com/orgmeriemprismacat-del/verifactu/pull/1417) i [proves ajornades #1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).

## Render local i evidències

**Motor necessari:** PlantUML i Graphviz instal·lats localment; no enviar fonts del repositori privat a un servidor de render públic.

```bash
bash documentacio/04-casos-us/UC-023/uml/render-uc023-local.sh
# o PLANTUML_JAR=/ruta/plantuml.jar bash documentacio/04-casos-us/UC-023/uml/render-uc023-local.sh
```

El script versionat utilitza `-checkonly`, `-tsvg`, SHA256 i `manifest.txt` per als 11 diagrames de la carpeta, incloent quatre històrics. Comprovar visualment cada SVG abans de donar-los per bons. [Evidència històrica 24/10](../../../05-proves-i-evidencies/UC-023/2026-10-24-registre-plantuml.md) i [contrastos de 29/10](../../../05-proves-i-evidencies/UC-023/2026-10-29-revalidacio-diagrames-plantuml.md).

**Estat:** font UML corregida i preparada a **PR #1285**; validació estructural estàtica documentada, però **PlantUML natiu, SVG i inspecció visual encara no executats**. No marcar UML com a COMPLET I ACTUALITZAT a main fins al merge de la PR i les comprovacions.
