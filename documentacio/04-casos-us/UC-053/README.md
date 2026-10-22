# UC-053 — Detectar, investigar i resoldre divergències SIF–llegat

**Tall revalidat:** 20/10/2026 · `main@2e896a69ed75921cf65d157b1264f8590341eec5` · propietària [#918](https://github.com/orgmeriemprismacat-del/verifactu/pull/918). Aquest document és de **branca candidata** fins que la PR s'integri expressament. **UC-053 PARCIAL / NO-GO**: no equiparar aquest índex, el codi disponible, les proves sintètiques o una resolució observacional amb una reconciliació global certificada, PRE/PROD o desplegament.

## Fonts i índex de versions

| Font | Estat i utilitat |
| --- | --- |
| [00 · Auditoria i diagnòstic de 15/10](00-auditoria-i-diagnostic-2026-10-15.md) | Baseline històric de la CLI offline; les afirmacions d'absència de servei per item queden **SUPERADES PER 02**, no la seva procedència ni els límits |
| [02 · Resolució per item i reintents](02-implementacio-items-2026-10-16.md) | Implementació UC-053 de #918, consum de lots UC-082 i proves sintètiques |
| [03 · Comprovació econòmica ID ASC](03-comprovacio-economica-id-asc-2026-10-18.md) | Preview PACK/GRUP *read-only*; no conciliació global ni escriptures |
| [04 · Resum WEB versionat UC-047](04-resum-web-versionat-uc047-2026-10-18.md) | Estat vigent versionat i journal; addenda 20/10 que exigeix les sis taules del contracte |
| [05 · UML ACTUAL, candidat i objectiu](05-uml-recorrent-actual-vs-objectiu-2026-10-20.md) | Classes, seqüència, activitat de la CLI, estats i persistència, sense declarar desplegament |
| [#997 · Revalidació del worker i cobertura](https://github.com/orgmeriemprismacat-del/verifactu/pull/997) | Correcció de lease perdut, fora de #918; NO integrada |
| [#980 · Diagnòstic CSV de quatre BD](https://github.com/orgmeriemprismacat-del/verifactu/pull/980) | Tipus `RECTIFICATIVA`, fora de #918; NO integrat |
| [#1021 · Regressions i CI complementaris](https://github.com/orgmeriemprismacat-del/verifactu/pull/1021) | PR apilada sobre #918, sense codi de runtime competidor |

**Governança:** [AGENTS.md](../../../AGENTS.md), [registre de decisions](../../../00-control/01-governanca/registre-decisions.md) i [DEC-GOV-2026-10-11-01](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md). SIF conserva autoritat fiscal i dels cobraments confirmats. **DEC-UC047-STATE-2026-10-16-01** és en [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946); **DEC-UC082-REPARTIMENT-PER-ID-2026-10-18-01**, ratificada, és en [#1027](https://github.com/orgmeriemprismacat-del/verifactu/pull/1027). Una decisió documentada en una PR no es dona per fusionada al registre de `main`. Les decisions fiscals de reparació general segueixen pendents.

## Implementat a main, en branca i absent

- **A `main`:** serveis SIF de cobrament/facturació, `LegacySyncService` i `LegacySyncRepository` per al resum legacy, conciliació TPV específica UC-025, contracte SQL del ledger `reconciliation_run/item`, algoritmes de repartiment compartit i diagnòstic 4 BD. Cap d'aquests components, aïlladament, acredita UC-053 operativa completa.
- **A la #918, no integrada:** `sif/scripts/diagnose-uc053-offline.php` per diagnòstic sense BD; `sif/scripts/reconcile-legacy-divergences.php` per `preview`, `inspect`, `resolve --apply` i `preview_shared_economic`, només CLI privada DEV/PRE, rols des de configuració i denegació per defecte. `SifLegacyReconciliationService`, `PdoLegacyDivergenceSource/Store`, inspector, lector de resum versionat, verificador econòmic i adaptador de recuperació formen el recorregut. Els `reconciliation_item` són creats per UC-082, no per UC-053.
- **Altres branques:** #992 crea i consulta lots, revisions i evidència UC-082; #926 la identitat offline de run; #1027 la porta econòmica; #946 el journal/reparador de resum WEB UC-047; #980 i #997 les correccions de diagnòstic/worker; #1021 regressions apilades. Comparar els HEAD abans de combinar-los: els SHA fixats en aquests dossiers són fotografies i poden quedar antics.
- **Absent o pendent de decisió/codi transversal:** reconciliació fiscal/econòmica global per rectificatives, múltiples factures i moviments lifecycle, atribució autenticada per totes les famílies, reparació supervisada per tipus de discrepància, resolució del sentinella global `ECONOMIC_SCOPE_NOT_VERIFIED`, tancament coordinat UC-081 i canal HTTP/Intranet definitiu amb autorització completa. No crear un segon reconciliador ni un mutador de factures per accelerar el tancament.

## Entrades, consumidors, persistència i recuperació

**UC-082 produeix les identitats i els lots** (run SIF_WEB / `SIF_LEGACY_IDENTITY` / `COMPLETED`). La CLI UC-053 rep un `UUID_ITEM` existent, `expected_version`, `decision` (`RECHECK` o `RECOVER_SUMMARY`), `reason`, `request_id` i `correlation_id`. Actor/rols no provenen d'aquest JSON, sinó de la configuració privada. Per llegir, requereix SIF+WEB físics del mateix entorn i les taules InnoDB; per `inspect`, pot consultar només SIF quan WEB és inaccessible. No hi ha consumidor HTTP de resolució UC-053 en aquesta PR.

```mermaid
sequenceDiagram
    actor Operador
    participant CLI as CLI privada UC-053
    participant Store as Ledger + auditoria SIF
    participant Source as Lector SIF + WEB
    participant Recovery as UC-047 (#946)
    Operador->>CLI: resolve UUID_ITEM, versió, rol, motiu, request/correlation
    CLI->>Store: Lock item + comprovar versió i rebut
    alt Mateixa petició amb rebut terminal
        Store-->>CLI: Reutilitzar rebut idempotent
    else Nova petició o intent interromput
        CLI->>Store: Commit REQUESTED
        CLI->>Source: Relectura READ ONLY de dues fonts
        alt Només resum absent i recuperable
            CLI->>Recovery: Delegar recuperació de resum
            Recovery-->>CLI: VERIFIED o PENDING
        else Altres diferències
            Note over CLI,Recovery: No escriptura fiscal ni mutació alternativa
        end
        CLI->>Source: Dues lectures de contrast, hashes i dimensions
        CLI->>Store: Commit atòmic status item + event terminal
        Store-->>CLI: RESOLVED o PENDING i nova versió
    end
    CLI-->>Operador: Resultat acotat; UC global continua NO-GO
```

**Persistència SIF UC-053:** `reconciliation_item` (només camps de resolució, mai reescriptura de l'evidència congelada UC-082); `sif_audit_event` (REQUESTED i terminal immutable). **Fonts llegides:** `factura`, `fact_rels`, `payment_transaction`, `payment_allocation`, `factura_rectificacio`, `enrollment_fund_movement` i inscripcions/enllaços WEB; PACK/GRUP també consulta el ledger comercial i de fons compartits. Amb UC-047 versionada, l'esquema comprovat requereix quatre taules SIF (revision, projection, projection_item, projection_event) i dues WEB (summary_state/history). Una instal·lació parcial és conflicte, no fallback silenciós.

**Errors i reintents:** rebuig de permisos, identitat/versió, esquema incomplet, límit d'abast, hash congelat fals, lock ocupat, read truncat o evidència canviant; sense reparació fiscal alternativa. Si cau la lectura o la verificació, l'intent durable preserva la traça; si cau la resposta després del commit WEB, el reintent consulta l'estat abans de repetir la recuperació. Dues lectures concordants donen `RESOLVED` només per les dimensions comparades, no per recepció AEAT, custòdia PDF, saldo bancari o accés acadèmic. **No hi ha notificacions ni emails nous** en aquest recorregut; les incidències de lot UC-081 són responsabilitat del front UC-082.

## Procedència del llegat i criteri de promoció

| Fitxer o família | Classificació |
| --- | --- |
| `sif/src/Service/LegacySyncService.php`, `sif/src/Repository/LegacySyncRepository.php`, conciliació TPV i planners econòmics | **Ja consolidat parcialment a main**; reutilitzar la lògica aplicable, no restaurar escriptures fiscals |
| `sif/src/Service/PdoLegacyDivergenceSource.php`, inspector, repositori, servei i CLI UC-053 | **Adaptat a #918 / pendent de promoció coordinada**; no és codi de `main` |
| Fitxers #946, #992, #1027, #980, #997 i #1021 | **Pendents de promoció als seus fronts**; no duplicar ni atribuir-los a #918 |
| `original/intranet/facturacio-comprovar-idpags.php` i `codi-drive/intranet-actual/facturacio-comprovar-idpags.php` | Mateix blob `9a0a9f18b64cb6b74755f69ece102f19aa5a06a9`; **substituït com a solució UC-053**: pantalla antiga de comprovació TPV, URL fixa de PROD, no promocionar |
| Callbacks històrics PACK/GRUP i escriptures fiscals directes d'`original/` | **Substituïts en aquest flux** per dominis SIF; llegat només per comparació; no copiar en bloc |
| `documentacio-pendent-validacio/06-fitxes-funcionals/uc-053.md` i `07-uml-integrat/uc-053-detectar-resoldre-divergencies.md` | **Pendent de determinar/revalidar** per a les funcions encara no implementades; es preserven com a històric. **SUPERADA PER el dossier 02** només l'afirmació antiga que no existeix un servei per item en desenvolupament; no són evidència de producció |

## Matriu de proves i condició de sortida

- **Comprovació estàtica en aquest tall:** paths, SQL de migracions i blobs del candidat; contracte UC-047 ampliat a sis taules a #918 el 20/10. No hi ha cap PASS de PHP atribuïble al canvi nou.
- **Proves locals històriques indicades a les PR** (no reexecutades aquí): `sif/tests/run-uc053-snapshot-no-db.php`, `run-uc053-inspector-compatibility-no-db.php`, `run-uc053-workflow-no-db.php`, `run-uc053-pdo-boundaries-no-db.php`, `run-uc053-versioned-source-no-db.php`, `run-uc053-shared-economic-no-db.php` i contracte CLI. La #1021 conté el runner `uc053_detail_summary_contract.php`; el seu CI anterior fallà abans dels passos i no constitueix PASS.
- **NO EXECUTAT en aquest tall:** `php -l` i runners del nou HEAD; MySQL/InnoDB, dos hosts i clocks reals, intents intercalats/locks, CLI nominal amb configuració, connexió de #992→#918→#946 i gate #1027, credencials, cas rectificatiu/lifecycle, servidor web, PRE/PROD i E2E. Les verificacions expressament ajornades continuen ajornades.

**Criteri de tancament:** primer reconciliar els HEAD propietaris sense trepitjar canvis i reexecutar proves locals, després validar decisions i cobertura de dades; només amb autorització expressa fer migracions, flags, desplegaments i proves d'entorn. La completitud del desenvolupament acotat es diferencia de la verificació i del GO fiscal o operatiu. **No fer merge ni activar res per l'existència d'aquest README.**

## Continuació de consolidació del 20/10/2026 — canvi de comportament (branca #918)

Les regles següents són **implementades només a #918**, no a main ni a cap servidor:
- `UC053-UC047-JOURNAL-SCHEMA-01` (commits `794780ae`, `3127f175`): preflight conjunt InnoDB de 4 taules SIF i 2 WEB abans d'activar la lectura estructurada UC-047; les migracions continuen a #946.
- `UC053-IDENTITY-DRIFT-01` (`08a7ffb1`): identificació per `source_type` + UUID + ID, target amb `relation_type` congelat i **un únic** candidat compatible; drift o dos tipus per parell deixen PENDING, inclòs abans de recuperar resum.
- `UC053-CLI-APPLY-01` (`9b5ef5d4`): `--apply` només amb `resolve`; `preview`, `inspect` i `preview_shared_economic` són estrictament lectures.
- `UC053-AUDIT-ANCHOR-01` (`1c988cec`): replay d'un terminal verificat contra `UUID_ITEM`, `UUID_RUN`, `scope`, `target`, `diagnostic`, `base_evidence_hash` i `after_hash`, sense confiar només en un hash regenerat de l'event.

Els detalls de les regressions i les clàusules `SUPERADA PER` són al [dossier 02](02-implementacio-items-2026-10-16.md) i el preflight a [04](04-resum-web-versionat-uc047-2026-10-18.md). **Proves noves no executades:** 2 esquemes incomplets, 3 drifts/ambigüitats de workflow, 2 intents `--apply` amb lectura, 1 target PDO i 3 replays forjats = 11 comprovacions/asserts nous. No considerar-les PASS fins a executar els runners al HEAD real. Els workflows GitHub consultats reporten `failure` sense passos accessibles i no acrediten proves de PHP.

**Dependència que ha avançat durant aquest treball:** UC-082 #992 ara és a `8c516f92d4c0fbf96781a73789cd182d38999845` (dos commits de captures transaccionals des de `10faabfb`); s'ha revisat el pla d'items i continua sense fusionar. #1021 continua apilada sobre una versió anterior de #918; no s'ha rebasat ni editat. No atribuir aquestes dependències al HEAD d'aquesta branca.

**Addenda UC053-UC047-ITEM-PROOF-01 (20/10, #918):** el mode versionat també verifica el resultat exacte de `sif_legacy_summary_projection_item` per `PROJECTION_KEY + INSCRIPCIO + SOURCE_ID`; un journal de capçalera VERIFIED sense checkpoint de la matrícula no tanca UC-053. [Regla, regresses i límits](04-resum-web-versionat-uc047-2026-10-18.md). Implementat només en branca, execució de proves pendent.

**Evidència nova del 20/10:** classificador pur UC-047/UC-053 executat amb exactitud de blobs Git i PHP 8.4.24: **21 PASS / 0 FAIL** ([evidència](../../05-proves-i-evidencies/UC-053/2026-10-20-versioned-item-proof-offline.txt)). No inclou lector PDO, workflow, ni MySQL; la resta NO EXECUTAT.

**Regressió addicional (20/10):** test pur UC047-ITEM-PROOF amb `RESULT` booleà malformat; **22 PASS / 0 FAIL**, blobs exactes a [evidència](../../05-proves-i-evidencies/UC-053/2026-10-20-versioned-item-proof-offline.txt). Sense ampliació de l'estat GO.

**Evidència de comparació congelada (20/10):** servei real blob `00487b57...`, verificació PHP focalitzada **7 PASS / 0 FAIL** de `matching/consistent` amb dobles; [límits](../../05-proves-i-evidencies/UC-053/2026-10-20-frozen-identity-isolated-php.txt). No és workflow integral.


## Seguiment de codi 21/10/2026 (PR #918, encara sense integració)

- Coherència d'item UC-082: SOURCE_REFERENCE, DIFFERENCE_CODE i diagnostic_code han de coincidir amb el JSON congelat. La lectura és fail-closed, sense escritures correctives.
- Reintent: CORRELATION_ID també queda vinculat al fingerprint del REQUEST_ID. Una correlació distinta no reutilitza el rebut antic.
- Rebut terminal: comprovació del seu UUID, acció, versió, actor, estat i item_state amb hash intern verificat; la resposta històrica continua històrica.
- Són canvis propis de #918 i els seus tests negatius han estat afegits als runners PHP existents; no s'han duplicat les suites de #1021.

**Verificació estàtica executable sobre els blobs GitHub:** 12/12 comprovacions de presència de contractes PHP/SQL, amb SHA exactes i manifest [2026-10-21-branch-contract-static.json](../../05-proves-i-evidencies/UC-053/2026-10-21-branch-contract-static.json). És **revisió estàtica**, no execució PHP. S'hi mantenen les proves focals històriques de 22/22 i 7/7 acotades als SHA anteriors; els tests de regressió nous, `php -l` del nou HEAD, suites funcionals, MySQL i E2E **NO EXECUTATS**. #992/#946/#1027 i #1021 continuen obertes. No GO, merge, rebase, migracions, flags, FTP ni desplegament.


## Execucions PHP reproduïbles — 21/10/2026

S'han incorporat a la **PR propietària #918** dos runners nous, independents, que executen els mòduls de producció amb els blobs exactes de GitHub:
- `php sif/tests/run-uc053-replay-frozen-isolated-no-db.php`: **16 PASS / 0 FAIL** (PHP 8.4.24). Exercita el servei real `SifLegacyReconciliationService` i el contracte real, amb un inspector mínim i store/source en memòria; rebut idempotent, hash recalculat amb scope/run/diagnòstic falsificats, correlació, canvi RESOLVED→PENDING i retorn històric. [Evidència exacta](../../05-proves-i-evidencies/UC-053/2026-10-21-replay-exact-service-php84.json).
- `php sif/tests/run-uc053-frozen-ledger-isolated-no-db.php`: **13 PASS / 0 FAIL**, `php -l` PASS (PHP 8.4.24). Exercita el repositori real `PdoLegacyDivergenceStore` contra dobles PDO, amb JSON reordenat, camps físics discordants, codi resegellat i incoherència d'estat/event terminal. [Evidència exacta](../../05-proves-i-evidencies/UC-053/2026-10-21-frozen-ledger-pdo-php84.json).

**Abast estricte:** aquests 29 PASS són dels dos runners focals, **no** dels runners més extensos `run-uc053-workflow-no-db.php` o `run-uc053-pdo-boundaries-no-db.php`, de MySQL/InnoDB real, de la UI o de la integració #992/#946/#1027. Les suites integrals, #1021, entorns DEV/PRE, permisos i l'E2E continuen **NO EXECUTATS**. El codi de runtime, el codi de tests i les evidències es distingeixen clarament; no hi ha merge, rebase, migració ni desplegament.


### Execució focalitzada del 21/10/2026 — 49 PASS

La PR propietària #918 inclou tres nous runners reproduïbles de PHP 8.4.24 (`sif/tests/run-uc053-replay-frozen-isolated-no-db.php`, `run-uc053-frozen-ledger-isolated-no-db.php`, `run-uc053-operational-flow-isolated-no-db.php`): **16 + 13 + 20 = 49 PASS / 0 FAIL**, sobre serveis i repositoris exactes, amb dobles per a l'inspector i/o PDO. La tercera suite comprova el flux de `RECOVER_SUMMARY` amb fallada de terminal SIF després de la projecció WEB simulada, preservació d'intent i represa sense doble mutació. Les proves d'entorn i la composició amb #992/#946/#1027 continuen pendents. [Dossier amb matriu d'evidències i límits](02-implementacio-items-2026-10-16.md).


### Verificació ampliada de la branca — 21/10/2026

Els **tres runners PHP focals** donen **49 PASS / 0 FAIL** (16 replay immutable, 13 repositori PDO amb dobles, 20 recorregut servei/repositori i RECOVER_SUMMARY post-WEB simulat). A més, el **contracte Python existent de la CLI**, contra el script PHP exacte, dona **13 PASS / 0 FAIL** després d'ampliar els casos negatius pre-configuració. **Total de proves de les quatre suites actuals executades: 62 PASS / 0 FAIL**; no s'hi afegeixen les proves històriques de versions anteriors.

Fitxers reproduïbles: `sif/tests/run-uc053-replay-frozen-isolated-no-db.php`, `run-uc053-frozen-ledger-isolated-no-db.php`, `run-uc053-operational-flow-isolated-no-db.php` i `sif/tests/Contract/uc053_cli_contract_test.py`. [Evidència focal per runner](02-implementacio-items-2026-10-16.md) i [evidència de CLI](../../05-proves-i-evidencies/UC-053/2026-10-21-private-cli-contract-php84.json).

**Límit:** la CLI només s'ha provat per entrades negatives abans de llegir configuració; servei/repositori usen inspector/PDO dobles. No hi ha MySQL real, proves positives d'entorn, CI global executada ni composició definitiva amb #992/#946/#1027. No confondre desenvolupament focal provat amb UC-053 global acabada o desplegada.


**Addenda 22/10/2026 (només #918):** nou guard de terminal SIF contra les seves columnes físiques i absència d'auditoria, més bloqueig de segon `RECOVER_SUMMARY` quan existeix journal UC-047 `PENDING/RETRY/REVIEW_REQUIRED`. El [classificador pur real ha passat 25/25 PHP](../../05-proves-i-evidencies/UC-053/2026-10-22-versioned-journal-pending-php84.json); els runners PDO corregits encara no s'han reexecutat. Vegeu [dossier 02](02-implementacio-items-2026-10-16.md) i [04](04-resum-web-versionat-uc047-2026-10-18.md). Estat global PARCIAL/NO-GO.


**Evidència nova UC053-TERMINAL-PHYSICAL-01 (22/10/2026):** [prova PHP real del repositori amb PDO dobles, 23 PASS / 0 FAIL](../../05-proves-i-evidencies/UC-053/2026-10-22-terminal-physical-pdo-php84.json), blobs Git exactes; juntament amb [25 PASS del classificador pur](../../05-proves-i-evidencies/UC-053/2026-10-22-versioned-journal-pending-php84.json). Aquestes execucions superen només els recomptes anteriors dels mateixos runners; els tests complets, MySQL i entorn resten NO EXECUTATS.


**Tall de proves reexecutades el 22/10/2026 (codi actual):** [25 PASS del classificador pur](../../05-proves-i-evidencies/UC-053/2026-10-22-versioned-journal-pending-php84.json), [23 PASS del repositori PDO amb dobles](../../05-proves-i-evidencies/UC-053/2026-10-22-terminal-physical-pdo-php84.json) i [20 PASS del recorregut operatiu servei + repositori real amb dobles](../../05-proves-i-evidencies/UC-053/2026-10-22-operational-flow-current-pdo-php84.json): **68 verificacions acotades**, sense MySQL o E2E. Els PASS de versions anteriors es preserven com a històric; no es donen per actuals automàticament. No s'autoritza cap merge o desplegament.
