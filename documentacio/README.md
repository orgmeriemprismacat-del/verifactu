> **PRE (17/11/2026):** [paritat funcional DEV, BDs pròpies i correus als destinataris originals](07-operacio-i-desplegaments/PRE-PARITAT-DEV-CORREU-DESTINATARIS-2026-11-17.md). `SIF_ENV=preproduction`, `sif_pre`/`web_pre`/`intra_pre`, sense bústia QA; DEV conserva QA. Les exclusions històriques de PRE dels fluxos ampliats queden superades només en aquest abast. Gates particulars i transport bancari/AEAT de proves preservats. Codi candidat; hosting i desplegament pendents.

> **UC-1764 · estat real revisat 16/11/2026:** OTP de CURS **integrat a `main`** (#1768/#1777/#1781/#1782), no certificació de DEV. La [revalidació actual](04-casos-us/UC-1764/03-revalidacio-main-esquema-i-auditoria-2026-11-16.md) documenta **7/7 miralls WEB/PAY concordants**, 46/46 columnes comparades amb el DDL i la prova de lectura sense mutació preparada. Els avisos històrics de 14/11 que diuen «en branca» són anteriors a la fusió. Cap accés MySQL/SMTP/FTP real en aquesta revisió.

> **UC-1764 · ampliació documental transversal (14/11/2026):** [fitxa funcional CURS, contacte alternatiu i flux de codi](04-casos-us/UC-1764/README.md), [contracte WEB/PAY/SIF/Intranet/SMTP](03-contractes-i-integracions/PAY-ACCESS-OTP-CONTRACTE-2026-11-14.md), [matriu d'acceptació](04-casos-us/UC-1764/02-matriu-proves-i-traçabilitat-2026-11-14.md), [runbook SQL/FTP/QA DEV](07-operacio-i-desplegaments/PAY-ACCESS-OTP-DEV-2026-11-14.md). Completen els annexos de taules i UML preexistents; la funció continua **només en branca i no activada**. Drift de `SMTP_DESTINATION_EMAIL` pendent de contrast físic.

> **UC-1764 · nou accés per codi temporal (14/11/2026):** [decisió](../00-control/01-governanca/DEC-PAY-ACCESS-OTP-2026-11-14-01.md), [diccionari de les tres taules SIF](05-bases-de-dades/PAYMENT-ACCESS-OTP-UC1764-2026-11-14.md) i [UML CURS/PAY/Intranet](04-casos-us/UC-014/21-uml-acces-codi-temporal-2026-11-14.md). La funcionalitat és candidata en branca, amb DDL declarat creat a la BD per la responsable però no contrastat; no existeix GO de DEV/PRE/PROD.

> **Validar descomptes · 13/11/2026:** original conservat i [segona vista funcional, visor privat i disponibilitat actualitzable](07-operacio-i-desplegaments/INTRA-DEV-DESCOMPTES-PREFLIGHT-2026-11-13.md). Mateix circuit, permisos i reintents; avisos per destinatari i diagnòstic privat sense enviaments. Proves locals; hosting, FTP i SMTP real no acreditats.

> **INTRA DEV · Validar descomptes (12/11/2026):** [correcció segons el codi original i històric separat a Dades/Històric](07-operacio-i-desplegaments/INTRA-DEV-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12.md). Dues taules, accions per alumne i READ propi d’Històric. Proves locals amb dades sintètiques; migració i desplegament pendents.

> **Intranet DEV/PRE — decisió vigent:** dominis separats a l'arrel `intranet-dev.prisma.cat` i `intranet-pre.prisma.cat`. La topologia compartida és històrica i no s'ha de desplegar. [Acord](../00-control/01-governanca/DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02.md); retorn SIF segellat per entorn, sessions i login HTTP pendents d'acreditació (#1576).

# Documentació vigent del projecte VERI*FACTU / SIF

**UC-007 · DESENVOLUPAMENT COMPLET A MAIN (28/10/2026):** [certificació del recorregut intern F01–F07/AL16–AL18 DEV/TEST, SHA i límits](04-casos-us/UC-007/2026-10-28-integracio-main.md). #1395 fusionada a `94a80d08f6ea42491c2eeb2452df22e2c1f03a6f`; 19/119/8 comprovacions de blobs/dependències i 69 paths d'integració verificats estàticament. **SUPERADES PARCIALMENT PER aquest tancament** les notes UC007 de candidata/main pendent següents, conservades com a antecedent. Proves prèvies vinculades als seus blobs, sense nova execució; entorn i #444/#1376/#696 ajornats, sense desplegament ni activació.

**UC-007 · implementació completada en candidata (28/10/2026):** [recorregut F01–F07/AL16–AL18, defectes resolts, procedència, proves i límits](04-casos-us/UC-007/2026-10-28-desenvolupament-complet.md). 208 casos nous PASS; consolidació amb els fronts #945/#1363 a #1395. Main continua pendent d'integració autoritzada; proves documentals/entorn ajornades. **SUPERADA PARCIALMENT PER aquesta compleció** la fotografia de pendents de codi de la nota següent, conservada com a antecedent; no implica integració, activació o desplegament.

**UC-007 · auditoria nova i consolidació (28/10/2026):** [recorregut actual, correccions independents, preflight, proves i dependències](04-casos-us/UC-007/2026-10-28-auditoria-consolidacio.md). Base ebc252d5; consulta/documentació integrada diferenciada de fonts obertes. UC oberta pels pendents compartits; proves ajornades #444/#1376/#696 preservades, sense merge ni desplegament.

**UC-006 · desenvolupament ordinari completat localment (27/10/2026):** [pantalla i backend canònics, recuperació econòmica/acadèmica i proves](04-casos-us/UC-006/16-complecio-implementacio-2026-10-27.md). 184/184 selectius MySQL/SIF, 23/23 HTTP i 5/5 Chromium; hosting, desplegament i gates de variants separats.
**UC-029 · auditoria i correccions locals (27/10/2026):** [dossier, proves i pendents](04-casos-us/UC-029/README.md). Circuit d’alta amb titularitat comptable aprovada, consentiment, pantalla/API/CLI, recuperació i revisió manual. Desenvolupament provat localment; hosting i activació pendents.

**UC-029a · auditoria i correccions 27/10/2026:** [contracte, UML, backend i pendents](04-casos-us/UC-029a/README.md). Circuit Intranet–SIF, revisió, idempotència i recuperació implementats; proves PHP/MySQL/HTTP, concurrència i Chromium locals. Hosting i desplegament pendents.
**UC-088 · implementació local completada (27/10/2026):** [circuit complet, proves i límits de release](04-casos-us/UC-088/21-completitud-implementacio-2026-10-27.md). Checkout PACK/GRUP amb selecció i receptor, intents independents, callback i liquidació atòmica, recuperació, documents i notificacions. Verificació del hosting, fusió i desplegament separats.
**UC-081 · implementació local completada (27/10/2026):** [lifecycle compartit amb UC008, versió obligatòria al panell, replays i concurrència MySQL](04-casos-us/UC-081/02-implementacio-control-versio-2026-10-27.md). 169 MySQL + 24 atòmiques + 19 HTTP + 10 recovery HTTP correctes; panell 59/59. Assertion AEAT desfasada corregida segons el contracte UC077 integrat. Canvi en branca, sense desplegament.

**UC-082 · implementació local completada (27/10/2026):** [comparació SIF/llegat, panell, resolució verificada, recuperació de comandaments i proves](04-casos-us/UC-082/README.md). Hosting i desplegament pendents.

**UC-086 · desenvolupament completat localment:** [tancament, inventari i evidència](04-casos-us/UC-086/08-tancament-desenvolupament-2026-10-26.md). Cobertura dels canals PAY revisats, consultes/exportacions, parelles exactes i cobrament amb factura atòmic amb el terminal. Hosting i desplegament pendents.

**Tall anterior UC-086, cancel·lacions USOC:** [auditoria del procés i devolucions per pagador, 224 proves dirigides correctes](04-casos-us/UC-086/07-cancellacions-usoc-2026-10-26.md). Commits fiscals preservats, recuperació idempotent i gates econòmics sense activar. Sense desplegament.

**UC-086 · auditoria i reconciliació de pagaments (26/10/2026):** [contracte, cobertura, CLI i proves locals MySQL/HTTP](04-casos-us/UC-086/README.md). Parelles exactes REQUESTED–terminal, incidències idempotents i adopció en callback canònic, TPV, consulta econòmica i CLI manual/reclamació. [Canals USOC](04-casos-us/UC-086/04-canals-usoc-2026-10-26.md), [validacions HTTP](04-casos-us/UC-086/05-validacions-http-2026-10-26.md) i [execució econòmica composta de canvi/baixa: 188 proves dirigides correctes](04-casos-us/UC-086/06-executors-compostos-2026-10-26.md). Tall històric ampliat pel dossier08; hosting pendent, sense desplegament. [Controls UC-002/023 revalidats: 22/22 correctes](04-casos-us/UC-086/03-resolucio-controls-composicio-2026-10-26.md).

**UC-044 · fusió autoritzada 26/10/2026:** [reconciliació amb main 688bbd705, 138 PASS focals repetits i comparació global al tall cf062bcf0](04-casos-us/UC-044/11-autoritzacio-fusio-main-2026-10-26.md). UC077 preservada; comparació global 3.053/383 davant 3.050/383 sense fallades noves. Integració autoritzada a #1329; estat/SHA efectius a la PR. Hosting i desplegament pendents.

> **Classificació documental en quatre àmbits (17/10/2026):** [producte, compliment fiscal, desenvolupament i control](00-governanca-documental/README.md). Índex preparatori; cap promoció d'UML pendents, signatura, desplegament o revisió final abans de la validació funcional inicial WEB → PAY/SIF → compra.



**UC-014 — documentació funcional i UML revisats (17/10/2026):** [fitxa funcional canònica](04-casos-us/UC-014/01-fitxa-funcional-vigent-2026-10-17.md), [UML de casos/classes/seqüències/activitats/estats](04-casos-us/UC-014/18-uml-vigent-2026-10-17.md), [activitats UML per pantalla](04-casos-us/UC-014/20-activitats-per-pagina-2026-10-17.md), [matriu de proves i pendents](04-casos-us/UC-014/19-matriu-documental-i-proves-2026-10-17.md). Estat de desenvolupament ordinari reconsultat a main; sense proves d'entorn, migracions aplicades ni GO acreditats. Les fitxes anteriors de 02/10 i 09/10 són històriques.

**UC-116 · Justificants sensibles de descompte (revisió 17/10/2026):** [fitxa funcional postmerge](06-fitxes-funcionals/uc-116.md) · [UML vigent](07-uml-integrat/uc-116-custodiar-evidencies-descompte.md) · [activitats per pantalla](07-uml-integrat/uc-116-activitats-pagines-justificants-actual-final.md) · [dossier, decisions i evidències](04-casos-us/UC-116/README.md). Històric preservat a `documentacio-pendent-validacio/`; nucli de codi a main, consulta general Intranet parcial, proves i activació pendents.

**UML UC-020c actualitzat després de la integració a main:** [fitxa funcional vigent](04-casos-us/UC-020/uc-020c-fitxa-funcional-vigent-2026-10-17.md) i [UML complet de casos d'ús, activitats, seqüències, classes, estats, dades i components](04-casos-us/UC-020/uc-020c-uml-integrat-main-2026-10-17.md). Els diagrames d'UC-020 centrats en Alumne PrisMa i els d'UC-020c a `documentacio-pendent-validacio` són fonts històriques. **Codi integrat / verificació conjunta d'entorns pendent / no desplegat.**

**Implementació PACK/GRUP del 14/10/2026 (branca, no GO):** [traça d'accés, pagador declarat diferent de destinatari fiscal, confirmació, intenció, callback, fraccions, cobertura, tests i bloqueig multireceptor](04-casos-us/UC-015/11-web-pay-sif-pack-grup-fraccions-2026-10-14.md). No altera la decisió comercial ni substitueix proves de MySQL/Redsys.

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

<a id="organització-objectiu"></a>
<a id="index-documental-rutes-reals"></a>

## Índex documental vigent: rutes reals i funció (07/12/2026)

Aquest índex descriu les rutes existents contrastades el **07/12/2026** a `main` (`596adf51808ac3d6af894368988190d54653233a`), en reconciliar la PR #851, no una proposta de reanomenament. Cal distingir dossiers consolidats, peces encara disperses, fonts històriques, control del projecte i proves executables. La vigència és **per document, per UC i per commit**: ni la carpeta ni un avís datat acrediten el HEAD actual, l'estat de les dades o l'entorn desplegat.

| Zona real | Funció | Lectura i criteri de vigència |
|---|---|---|
| [`00-governanca-documental/`](00-governanca-documental/) | Política documental, classificació i fonts | Consultar la classificació de producte, compliment fiscal, desenvolupament i control; les decisions canòniques es mantenen a `00-control/` |
| [`01-arquitectura-i-context/`](01-arquitectura-i-context/) | Arquitectura, separació WWW/PAY, rutes i fronteres | Contrastar amb codi i entorn abans d'atribuir-ne execució real |
| [`03-contractes-i-integracions/`](03-contractes-i-integracions/) | Contractes HTTP, callbacks i integracions | Distingir especificació, implementació, compatibilitat i verificació |
| [`04-casos-us/`](04-casos-us/) | Dossiers `UC-XXX/` consolidats progressivament: fitxa, recorregut, UML, decisions, traçabilitat i proves quan correspongui | La presència d'un dossier no implica UC acabada, E2E superat ni desplegament; consultar-ne la baseline i l'abast |
| [`05-bases-de-dades/`](05-bases-de-dades/) | **Ubicació real** dels mapes de BD, diccionaris, diagnòstics i plans de migració | Separar model proposat, esquema inspeccionat, dades del tall i migració executada; el DDL executable continua a `sif/database/` des de l'arrel del repositori |
| [`05-governanca-operacio/`](05-governanca-operacio/) | Peces existents de governança i operació, inclosos diccionari i documentació del panell | Conservar procedència i contrastar amb decisions de `00-control/` i procediments d'entorn; no és una segona autoritat de decisions |
| [`05-proves-i-evidencies/`](05-proves-i-evidencies/) | Plans, comprovacions i evidències transversals | **Carpeta real**, no només objectiu futur; distingir prova prevista, executada i resultat vinculat a commit/entorn |
| [`06-compliment-aeat/`](06-compliment-aeat/) | Documentació i decisions de compliment fiscal incorporades al repositori | **Carpeta real**; consultar aprovació, data, abast i pendents de validació fiscal; no acredita autorització d'activació |
| [`06-fitxes-funcionals/`](06-fitxes-funcionals/) | Fitxes i recuperacions parcials que conviuen amb els dossiers | No assumir que aquí hi ha totes les fitxes del catàleg ni que estan revalidades; recuperar també les fonts històriques |
| [`07-operacio-i-desplegaments/`](07-operacio-i-desplegaments/) | Procediments de configuració, desplegament i verificació per entorn | Un runbook no certifica que el desplegament s'hagi executat |
| [`07-uml-integrat/`](07-uml-integrat/) | Fitxes integrades, UML, auditories i recuperacions que encara conviuen fora dels dossiers | Revalidar cada peça contra la seva baseline i decisions; no atribuir vigència global ni traslladar-la en bloc |
| [`09-evidencies/`](09-evidencies/) | Evidències datades conservades en aquesta ruta, entre altres de PDF/QR i UC-009 | Coexisteix amb `05-proves-i-evidencies/`; conservar resultats i procedència, sense moure ni extrapolar-los al HEAD |
| [`../00-control/`](../00-control/) | Decisions, auditories, baselines, estats, matrius i criteris d'acceptació | Consultar el registre vigent i la data/commit de cada tall |
| [`../documentacio-pendent-validacio/06-fitxes-funcionals/`](../documentacio-pendent-validacio/06-fitxes-funcionals/) | Catàleg històric de fitxes funcionals de les UC | Font a recuperar i contrastar; no convertir automàticament en dossier vigent |
| [`../documentacio-pendent-validacio/07-uml-integrat/`](../documentacio-pendent-validacio/07-uml-integrat/) | Fitxes integrades i UML històrics | Fonts de comparació, no validació automàtica d'AS-IS ni de FINAL |
| [`../documentacio-pendent-validacio/09-evidencies/`](../documentacio-pendent-validacio/09-evidencies/) i [`09-proves-qa/` històric](../documentacio-pendent-validacio/09-proves-qa/) | Evidències i informes històrics associats al seu tall | Preservar origen, data, commit i resultat; no substituir la suite executable ni certificar canvis posteriors |
| [`../sif/tests/`](../sif/tests/) i [`../.github/`](../.github/) | Proves executables i workflows | Consultar execucions i resultats concrets; codi de prova no equival a test superat |

**Correcció i compatibilitat:** l'antiga taula d'«Organització objectiu» queda **SUPERADA PER aquest índex de rutes reals**, amb l'àncora `#organització-objectiu` conservada i l'entrada estable `#index-documental-rutes-reals`. `02-model-de-dades/` no és la ruta de consulta de BD: cal usar `05-bases-de-dades/`. En canvi, `03-contractes-i-integracions/`, `05-proves-i-evidencies/` i `06-compliment-aeat/` **sí que existeixen** i no s'han d'ometre ni presentar com a carpetes merament futures. No crear carpetes buides ni fer renames massius per ajustar-se a l'índex antic.

**Ponts de consulta:** si una fitxa o UML no és a la recuperació parcial de `06-fitxes-funcionals/` o `07-uml-integrat/`, consultar el catàleg històric enllaçat a la taula i el dossier de la UC, quan existeixi. Un índex heretat pot enumerar més fitxes que les presents a la seva carpeta: això no prova absència documental ni justifica copiar-les totes. Els antecedents fiscals continuen a [`documentacio-pendent-validacio/01-compliment-aeat/`](../documentacio-pendent-validacio/01-compliment-aeat/); s'han de contrastar amb les peces actuals de compliment i les decisions aprovades.

### Promoció selectiva per UC, sense trencar l'històric

1. Prioritzar les UC necessàries per a **P1 WEB–PAY–SIF**, no promocionar indiscriminadament tot el catàleg d'UC. Les fitxes i els UML dispersos no impliquen absència documental; qualsevol estat històric s'ha de revalidar contra el HEAD actual.
2. Per cada UC revalidada, contrastar peces disperses i fonts històriques amb `main`, decisions aprovades, recorreguts, dades i proves. Fixar data, commit/base, abast i diferències `AS-IS / TO-BE / GAP`; distingir **documentat, implementat, provat, evidenciat i desplegat**. Separar defecte de codi, funcionalitat absent, decisió pendent, dades pendents i prova posterior.
3. Consolidar o actualitzar `04-casos-us/UC-XXX/` només per l'abast realment revalidat. Enllaçar des del dossier les fonts originals i, des de la peça substituïda, **«SUPERADA PER»** amb ruta, data/commit, motiu i secció afectada. Una promoció parcial no supera silenciosament la resta del document; conservar-la amb el seu estat.
4. Mantenir enllaços d'anada i tornada entre dossier, fitxes, UML, proves i evidències. Referenciar les evidències en la ubicació conservada, sense duplicar-les ni reescriure resultats antics. No moure fitxers ni canviar dependències per aquesta tasca d'índex. La promoció documental no és tancament tècnic ni autorització de desplegament.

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
