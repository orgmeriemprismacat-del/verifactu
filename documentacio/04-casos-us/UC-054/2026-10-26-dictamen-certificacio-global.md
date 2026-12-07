# UC-054 · Dictamen de certificació global de la implementació

**Data:** 26/10/2026. **Resultat: DESENVOLUPAMENT GLOBAL PENDENT / CERTIFICACIÓ TOTAL NO ACREDITADA.** No es compleix la condició de la responsable «si ho està, integra el codi de la PR #1297 en el main». No s'ha fet merge.

## Referències exactes

- Main revisat: `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`.
- Candidata #1297 revisada: `dcc453d014fa94b1a5db7eb28e93a0bf53dbfc62`, OPEN/DRAFT, no integrada. El dictamen es refereix a aquest codi, anterior al commit que versiona el dictamen.
- Ancestre comú: `62755589d449ea8ba2ce49a43f37bf2987e4bd74`.
- Font #924: `c034f93a19641e6efd4a215a75f6943739363d84`; font de correcció UC077 #922: `f346895b588499f97cc74f8ed74d84512c102a6e`, ja portada en candidata.

Consultats AGENTS, registre/protocol de decisions, DEC-GOV-UC-DEV-2026-10-16-01, fitxa històrica UC054, dossier/proposta UC054, metadades i discussió de #1297 i fonts #723/#732. **Revisió estàtica exclusivament:** no s'executen suites ni proves ajornades. Les proves d'entorn NO són requisit imposat aquí per declarar desenvolupament; el bloqueig és una decisió funcional essencial pendent i la manca de reconciliació global indicada més avall.

## Què s'acredita del codi candidat

| Subrecorregut | Evidència de codi | Dictamen delimitat |
|---|---|---|
| Diagnòstic CLI/API | preflight-aeat-worker, FiscalQueueMetricsRepository, AeatQueueOperationalAlerts, operations.php | Codificat en candidata: mètriques estrictes, capçal/HOLD/intents, esquema/F3/config, errors redactats |
| Execució | SerialWorker, FiscalQueueProcessor, FiscalQueueRepository | Codificat: serialització, claim/token, controls d'integritat, intent previ a transport, recuperació REVIEW/UNCERTAIN i journal; clock MySQL per recovery/retry, validació també al constructor directe |
| Retorn i recuperació | SoapTransport, EvidenceStore, ledger, AeatReviewReconciliationService, AeatEvidenceReconciliationService i guards | Codificat: resultat/evidència persistents, últim intent, registre/hash i conciliació sense segon SOAP; SENT no és ACCEPTED |
| Consumidor | SifInternalAeatClient, SifAeatAccess, pàgina/bridge i JS preparats | Codi de consum preparat; 503 incondicional preservat. El 503 és un gate d'activació, no es tracta per si sol com a manca de desenvolupament |
| Delta posterior a 681df5b38 | AeatQueueIdInput i tres crides d'operations.php | Validació decimal estricta abans de detail/reconcile/reconcile_evidence, llegida en el HEAD nou; no es duplica el front UC009 |

La inspecció de procedència del HEAD revisat verifica **179/179 pins coincidents** (73 fonts + 106 auxiliars). Aquesta comprovació de blobs no és una suite funcional ni certifica tota l'aplicació. El diff respecte de l'ancestre de main inclou 160 paths: #1297 és una candidata conjunta UC009/dependències, no només la correcció UC054.

## Per què no s'acredita tota la UC

1. **Contracte operatiu essencial no tancat.** `2026-10-18-criteri-operatiu-capcal-i-flow-hold.md` manté `PROP-UC054-QUEUE-HEAD-2026-10-18-01` PENDENT DE RATIFICACIÓ: si DEAD_LETTER apareix després d'un capçal enviable i queda per sota del llindar, ha d'invalidar globalment el preflight o es manté la regla agregada? `AeatQueueOperationalAlerts::evaluate` implementa el llindar i el bloqueig del capçal, però això no aprova l'elecció oberta. No s'ha trobat ratificació al registre ni a la discussió consultada. La petició de certificar i fusionar condicionadament no tria aquest criteri.
2. **Abast global i dependències no reconciliats completament.** La fitxa històrica exigeix tractament de resposta i subsanació quan pertoqui; #723 manté la reconciliació dels requisits de correcció fiscal i #732 els deltes de font/consumidor. El fet que aquests issues siguin oberts no demostra absència de tot el codi: hi ha classificador, serveis de decisió i conciliació. Però no hi ha en aquesta revisió evidència suficient per certificar tota aquesta cobertura com a resolta. La classificació fiscal es deriva als fronts corresponents, no s'implementa una subsanació/anul·lació nova dins del worker ni es descarta el requisit històric tàcitament.

Aquests punts impedeixen estendre la certificació tècnica delimitada a «tota la UC-054». No es fan passar per simples proves pendents. Tampoc es considera la manca de merge com a raó circular per rebutjar una candidata: el merge està autoritzat **si** es pot certificar tota la implementació; aquesta condició no queda acreditada abans d'integrar.

## Aptitud de la composició amb main

La simulació estàtica `git merge-tree --write-tree --name-only mainSHA candidateSHA` retorna **exit 1**, conflicte de contingut a `sif/config/pay-domain-deployment.json`. És una composició d'objectes Git; no s'ha fet merge de branques ni s'ha modificat main. GitHub també informa mergeable=false. Cal reconciliació additiva amb el propietari de la candidata; no utilitzar ours/theirs ni forçar una fusió que perdi fonts de main. Aquesta incidència és separada de la decisió funcional i no s'ha disfressat d'un error de tests.

## Estats separats i següent pas

- **DOCUMENTAT:** dictamen versionat; la conclusió tècnica anterior de subrecorregut en branca continua vàlida dins dels seus límits.
- **IMPLEMENTACIÓ TOTAL:** no acreditada; contracte i reconciliació global pendents.
- **PROVES EN AQUESTA REVISIÓ:** NO EXECUTADES. PASS històrics conservats als seus SHA, sense traslladar-los al HEAD nou.
- **ENTORN / DESPLEGAMENT:** no verificats, ajornats; no constitueixen la causa utilitzada per negar desenvolupament aquí.
- **MERGE:** no fet perquè no es compleix la condició de l'autorització actual. No s'ha canviat draft, 503, flags ni cap protecció.

Per obtenir dictamen total positiu cal registrar la decisió operativa expressa, tancar la traçabilitat funcional dels subrecorreguts aplicables amb els seus propietaris i reconciliar la composició de #1297 amb main. Repetir llavors la certificació als nous SHA i executar el merge autoritzat si el resultat és positiu. Les proves d'entorn, SQL/migracions, FTP, certificats, enviament AEAT, activació i desplegament continuen separats.
