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

## Quatre perspectives obligatòries

| Perspectiva | Evidència exigida |
|---|---|
| ORIGINAL | Fitxer/ruta sota original/, commit i SHA de contingut; referència històrica, no necessàriament producció |
| ACTUAL PRODUCCIÓ | Versió i hash realment desplegats i comprovats en l'entorn corresponent |
| DESENVOLUPAT | Codi existent sota sif/ o canals, branca, commit, PR, estat de proves |
| FINAL | Objectiu acordat i justificat, sense atribuir-li desplegament |

Per cada afirmació distingim: **documentat**, **implementat**, **provat**, **evidenciat** i **desplegat**. Cap categoria implica automàticament les altres. Una prova de CI en estat failure o sense evidències no és prova superada. main no és sinònim de PROD.

## Índex documental vigent: rutes reals i funció (14/10/2026)

Aquest índex descriu **on es consulta avui** la documentació a `main`, no una proposta de reanomenament. Cal distingir documents canònics revalidats, fonts històriques, control del projecte i proves executables. La vigència és **per document i per UC**: trobar un fitxer en una carpeta no acredita que el seu contingut descrigui el HEAD actual, l'entorn desplegat o una prova superada.

| Zona real | Funció | Lectura i criteri de vigència |
|---|---|---|
| [`01-arquitectura-i-context/`](01-arquitectura-i-context/) | Arquitectura, separació WWW/PAY, rutes i fronteres | Contrast amb codi i entorn abans d'atribuir-ne execució real |
| [`04-casos-us/UC-XXX/`](04-casos-us/) | Dossier consolidat de cada UC revalidada: fitxa, recorregut, UML, decisions, traçabilitat i proves quan correspongui | La presència d'un dossier no implica UC acabada, E2E superat ni desplegament |
| [`05-bases-de-dades/`](05-bases-de-dades/) | **Ubicació real** dels mapes de BD, diccionaris, diagnòstics, plans de migració i evidències de contrast | Separar model proposat, esquema inspeccionat i migració realment executada; el DDL executable continua a `sif/database/` |
| [`07-operacio-i-desplegaments/`](07-operacio-i-desplegaments/) | Procediments de configuració, desplegament i verificació per entorn | Un runbook no certifica que el desplegament s'hagi executat |
| [`../00-control/`](../00-control/) | Decisions, auditories, baselines, estats, matrius i criteris d'acceptació | Consultar el registre vigent i la data/commit de cada tall |
| [`../documentacio-pendent-validacio/06-fitxes-funcionals/`](../documentacio-pendent-validacio/06-fitxes-funcionals/) | Catàleg de fitxes funcionals històriques de les UC | Font a recuperar i contrastar; no convertir automàticament en dossier vigent |
| [`../documentacio-pendent-validacio/07-uml-integrat/`](../documentacio-pendent-validacio/07-uml-integrat/) | Fitxes integrades i UML històrics | Els diagrames són fonts de comparació, no validació automàtica d'AS-IS ni de FINAL |
| `../documentacio-pendent-validacio/09-evidencies/` i `../documentacio-pendent-validacio/09-proves-qa/` | Evidències i informes històrics, associats al seu tall | Preservar-ne origen, data i commit; no extrapolar resultats al HEAD |
| [`../sif/tests/`](../sif/tests/) i `../.github/` | Proves executables i workflows | Consultar execucions i resultats concrets; no confondre codi de prova amb test superat |

**Correcció de l'índex anterior:** `02-model-de-dades/` es presentava com a destinació objectiu, però la consulta real de la documentació de BD és `05-bases-de-dades/`. Igualment, `05-proves-i-evidencies/` i `06-compliment-aeat/` eren categories de l'organització objectiu, **no substituts** de les rutes operatives i històriques descrites aquí. Els documents AEAT històrics es conserven a [`documentacio-pendent-validacio/01-compliment-aeat/`](../documentacio-pendent-validacio/01-compliment-aeat/); les decisions vigents s'han de contrastar amb `00-control/` i les fonts oficials aplicables. No crear carpetes buides ni fer reanomenaments massius per fer coincidir el repositori amb l'índex antic.

### Promoció selectiva per UC, sense trencar l'històric

1. Prioritzar les UC necessàries per a **P1 WEB–PAY–SIF**, no promocionar indiscriminadament les 142 UC. Les fitxes i els UML de `UC-017` i `UC-018` són un exemple de **documentació dispersa/no consolidada** al tall del 14/10/2026, no d'absència documental.
2. Per cada UC revalidada, contrastar fitxa i UML històrics amb `main`, decisions aprovades, recorreguts reals, dades i proves. Identificar commit/base, estat documental i diferències `AS-IS / TO-BE / GAP`; distingir **documentat, implementat, provat, evidenciat i desplegat**.
3. Només quan hi hagi revalidació, consolidar o actualitzar el dossier `04-casos-us/UC-XXX/`. Enllaçar les fonts històriques i marcar **«SUPERADA PER»** quan un document canònic substitueixi una versió antiga, sense esborrar-la.
4. Conservar els ponts de navegació entre `documentacio/`, `documentacio-pendent-validacio/`, `00-control/` i les proves; no moure fitxers ni canviar dependències per una tasca d'índex. La promoció documental no és tancament tècnic ni autorització de desplegament.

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
