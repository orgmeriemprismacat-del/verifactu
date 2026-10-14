# Documentació vigent del projecte VERI*FACTU / SIF

**Primera prioritat WEB–PAY–SIF (14/10/2026):** [matriu canònica per variant, codi executable, dependències, persistència, acceptació i deutes separats](../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md). Preserva antecedents amb «SUPERADA PER» i reflecteix la migració informada com a feta de WEB.fact_rels, sense declarar GO ni certificació de dades.

> **Nota 12/10/2026:** l'avís següent recupera una revalidació històrica de #656. #655 ja consta fusionada; consultar els estats actuals abans de reutilitzar els pendents del tall antic. No acredita E2E ni desplegament.

> **Control de vigència de dossiers (11/10/2026):** Els dossiers UC han estat revisats en baselines diferents, que poden haver quedat superades per canvis a `main`. Abans de reutilitzar un estat «NO IMPLEMENTAT» o «només PR», consultar [índex i protocol de revalidació](../00-control/04-auditories/revalidacio-baselines-dossiers-2026-10-11.md). Exemple confirmat: [UC-006, executor econòmic ja incorporat a main](04-casos-us/UC-006/07-revalidacio-baseline-main-2026-10-11.md). Revisió documental ≠ verificació de HEAD, execució de proves ni desplegament.

**Separació WWW/PAY:** [arquitectura, rutes i proves](01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md)
i [procediment de desplegament PAY-DEV](07-operacio-i-desplegaments/DESPLEGAMENT-PAY-DEV-2026-10-11.md).
Implementació local a `web/` i `sif/`; validació al hosting i desplegament pendents.

**INTRA DEV: auditoria de `motiu_canvi`, taules necessàries, permisos d'apartat, claus i 10 índexs**: [resultats i migració additiva](05-bases-de-dades/AUDITORIA-INTRA-DEV-MOTIU-PERMISOS-INDEXOS-2026-10-10.md).


**Promoció WEB acordada:** `web_pre` → `web` **només estructura validada**, seguida d'un trasllat separat de les dades productives necessàries de `gestio`; no copiar registres de preproducció. [Pla detallat](05-bases-de-dades/TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md).


**Nova WEB PROD planificada:** `web` (futura), mantenint `gestio` actual; traspassos de dades i futura còpia de PRE requeriran ordre i destí explícits. [Runbook de transició](05-bases-de-dades/TRANSICIO-WEB-PRODUCCIO-web-2026-10-10.md).

**Web/Intranet de nova generació:** [esquemes moderns per a les quatre BD buides, fonts legacy, integracions SIF i pla de migració a producció](05-bases-de-dades/ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md). La creació real de taules i les proves E2E continuen pendents.


**Bootstrap dels quatre esquemes WEB/INTRANET buits:** [DDL real (80 WEB, 14 INTRANET), imports DEV/PRE i preflight](05-bases-de-dades/BOOTSTRAP-WEB-INTRANET-DEV-PRE-2026-10-10.md). Cap import executat al hosting.


**Decisions sobre esquemes duplicats:** [canvi de curs (UUID_EVENT) i conciliació TPV (baseline setembre)](05-bases-de-dades/CONTRACTES-CANONICS-CANVI-CURS-I-CONCILIACIO-2026-10-10.md).


**Bases de dades (inspecció real pendent):** [procediment phpMyAdmin per als deu esquemes](05-bases-de-dades/PROCEDIMENT-INVENTARI-FISIC-I-MIGRACIONS-2026-10-10.md). Aquestes consultes no substitueixen proves d'integració ni validació de deploy.



> **Bases de dades (confirmació 10/10/2026):** [Catàleg de bases de dades i entorns reals](05-bases-de-dades/CATALEG-DEV-TEST-PRE-2026-10-10.md). PAY = `sif_dev`/`sif_test`/`sif_pre`/`factures`; WEB = `web_dev`/`web_pre`/`gestio`; INTRANET = `intra_dev`/`intra_pre`/`intranet_prisma`. WEB i INTRANET **no tenen un esquema TEST independent confirmat**. Aquesta informació és de nomenclatura, no acredita el desplegament ni la configuració efectiva.

**Estat de l'espai:** estructura en ús i dossiers de diverses UC ja incorporats a `04-casos-us/`. El contingut es valida individualment; l'existència d'un dossier no acredita proves, integració completa ni desplegament. Aquest README no certifica com a vigent cap fitxa o diagrama històric.

La documentació històrica es conserva a [documentacio-pendent-validacio](../documentacio-pendent-validacio/README.md), que és la ruta acordada i ja existent a `main`. No fer un segon reanomenament; cal revisar-ne les referències, els enllaços i els workflows abans de retirar cap compatibilitat. No copiar ni reclassificar en bloc les fitxes antigues.

## Consolidació documental P1 · correcció del 14/10/2026

**Criteri confirmat per la responsable:** UC-017 i UC-018 ja tenien fitxes i UML al directori històric quan no tenien dossier propi a `04-casos-us/`. Classificar-ho com a **documentació existent, dispersa/no consolidada**, no com a documentació absent. La interpretació «sense dossier = sense documentació» queda **SUPERADA PER aquest inventari i els punts d'entrada següents**, sense derogar ni esborrar el contingut històric.

| UC i variant P1 | Punt d'entrada revisat | Estat d'aquest increment |
|---|---|---|
| UC-017 · R01 Comprar REGAL | [Dossier inicial i fonts històriques](04-casos-us/UC-017/README.md) | Consolidació parcial; recorregut i pendents referenciats a la matriu P1 |
| UC-018 · R02 Bescanviar REGAL | [Dossier inicial, fonts i CI datat](04-casos-us/UC-018/README.md) | Consolidació parcial; preserva el tancament CI del 07/10 sense atribuir-lo al HEAD actual |

**Priorització:** consolidar les UC que intervenen en les variants P1 i les dependències necessàries per operar-les, corregir-les o recuperar-les. El catàleg de 142 UC és un inventari, **no un lot de promoció obligatòria ni 142 bloquejos de P1**. La resta conserva l'històric i la seva traçabilitat; una dependència que es demostri necessària s'incorpora al recorregut afectat. No s'aprova cap exclusió comercial per omissió documental.

**Estats independents:** mantenir la consolidació documental separada de C (defecte), F (funcionalitat absent/desconnectada), D (decisió), M (dades) i P (proves posteriors). No convertir una font només localitzada en UML revalidat, una plantilla en prova passada ni un CI antic en evidència del codi actual. Es pot avançar la consolidació amb proves pendents explícites: **tancament documental i GO operatiu no són el mateix**.

## Quatre perspectives obligatòries

| Perspectiva | Evidència exigida |
|---|---|
| ORIGINAL | Fitxer/ruta sota original/, commit i SHA de contingut; referència històrica, no necessàriament producció |
| ACTUAL PRODUCCIÓ | Versió i hash realment desplegats i comprovats en l'entorn corresponent |
| DESENVOLUPAT | Codi existent sota sif/ o canals, branca, commit, PR, estat de proves |
| FINAL | Objectiu acordat i justificat, sense atribuir-li desplegament |

Per cada afirmació distingim: **documentat**, **implementat**, **provat**, **evidenciat** i **desplegat**. Cap categoria implica automàticament les altres. Una prova de CI en estat failure o sense evidències no és prova superada. main no és sinònim de PROD.

## Organització objectiu

| Àmbit | Ruta de destinació (materialització progressiva) |
|---|---|
| Política documental i fonts | 00-governanca-documental/ |
| Arquitectura, fluxos i sistemes | 01-arquitectura-i-context/ |
| Bases de dades i migracions | 02-model-de-dades/ |
| HTTP, callbacks i integracions | 03-contractes-i-integracions/ |
| Fitxes, UML i traçabilitat | 04-casos-us/UC-XXX/ |
| Proves i evidències | 05-proves-i-evidencies/ |
| Compliment i versions AEAT | 06-compliment-aeat/ |
| Procediments operatius i versions desplegades | 07-operacio-i-desplegaments/ |

Les carpetes objectiu només s'han de materialitzar quan hi hagi contingut revisat i traçable, no amb fitxes inventades ni documents històrics copiats.

## Procediment transversal per a les UC

[Reconciliació del catàleg, decisions i treball integrat del 12/10/2026](../00-control/03-inventaris/reconciliacio-uc-2026-10-12/README.md): 142 identificadors amb fitxa, dos casos CSV sense ID i famílies funcionals pendents. Fotografia històrica; no certifica el tancament de les UC. Veure la [nota de vigència del 13/10](../00-control/04-auditories/2026-10-13-consolidacio-inventari-auditoria-768-773.md) per a les integracions posteriors.

Cada UC s'audita i s'executa al seu xat, amb el [protocol canònic de revisió i reorganització](../00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md). Aquest protocol exigeix recuperar auditoria/PR existents, comparar ORIGINAL/ACTUAL PRODUCCIÓ/DESENVOLUPAT/FINAL, revisar les dependències i completar els UML i les proves per pàgina i apartat; el xat de reorganització només coordina els canvis transversals.

La [instrucció reutilitzable per als xats](../00-control/04-auditories/instruccio-xat-uc-2026-10-09.md) evita crear indicacions divergents entre UC. Cap resultat parcial o codi fusionat es converteix automàticament en UC acabada o producció desplegada.

## Contracte mínim d'una UC

Fitxa funcional; mapa de pàgines/apartats; PHP i JS amb rutes, mètodes, línies i commit; bases de dades, taules, escriptures, migracions i permisos; classes ACTUAL/FINAL, seqüència ACTUAL/FINAL, activitats ACTUAL/FINAL **per pàgina o apartat**; matriu de traçabilitat; proves executades; evidència reproduïble; GAPs, criteris d'acceptació i decisió de tancament.

No confondre els UML del codi ORIGINAL amb el comportament ACTUAL PRODUCCIÓ sense comprovació del desplegament. La vista DESENVOLUPAT es fixa per SHA; la vista FINAL descriu el futur.

## Auditories parcials amb fonts contrastades

- [UC-002 · frontera de cobrament, estat ORIGINAL / main / PR #242 i pendents de PROD](04-casos-us/UC-002/00-auditoria-baseline-cobrament-2026-10-09.md). **Auditoria estàtica parcial:** no equival a fitxa funcional/UML final ni a funcionalitat provada o desplegada.

## Fonts de control i inici de l'auditoria

- [Auditoria inicial verificada de l'estructura i migració](../00-control/03-inventaris/auditoria-baseline-main-bf4ab5e-2026-10-08.md)
- [Governança i decisions](../00-control/README.md)
- [Nucli executable del SIF](../sif/README.md)
- [Còpies de contrast](../codi-drive/README.md)

**Restriccions vigents:** no editar original/, no moure/reconstruir sif/, no eliminar evidències, no moure codi executable sense mapa de dependències, no modificar directament main ni desplegar en aquesta reorganització.
