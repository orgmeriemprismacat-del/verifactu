> **Cobertura d’implementació UC077:** [matriu completa de requisits, codi, proves i límits](09-cobertura-completa-implementacio-2026-10-26.md). Validació DEV/PRE ajornada per la responsable.

**Actualització UC031 integrada:** certificat terminal, selector FIFO i consumidors operatius incorporats a main per #1392, merge `ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc`. [Verificació i límits](../UC-031/06-integracio-main-2026-10-28.md). **SUPERADES PER aquesta integració** les mencions de candidata no integrada de la continuació següent; es conserven els altres perímetres UC077, HOLD, incidències i verificacions d'entorn ajornades.

## Continuació UC031 — recuperació terminal certificada, 28/10/2026

[Contracte complet i proves](../UC-031/04-desenvolupament-complet-2026-10-28.md), continuació del front #922 i composició #1392. El terminal conegut REJECTED/DEAD_LETTER es conserva. Només el certificat atòmic d'una correcció fiscal aprovada, verificat contra registre, cua, control, historial d'intents i auditoria, elimina el seu bloqueig de selecció. FiscalQueueSchedulingHead és compartit per SerialWorker, claimNext i mètriques; no salta altres factures, no reobre el terminal, no tanca incidents i no neteja HOLD. El detall operatiu exposa l'enllaç verificat al successor separat de l'acceptació AEAT. **Implementat i provat localment en candidata, no integrat ni desplegat.** Els altres perímetres i fotografies UC077 següents es conserven; aquesta nota no declara tancament global de la UC077.

> **Candidata UC-077 (26/10/2026):** [implementació, integració sobre main cf062bc i límits de lliurament](07-integracio-main-i-lliurament-2026-10-26.md). [Revisió de procedència candidata i validació d’entorn ajornada](08-procedencia-candidata-i-validacio-ajornada-2026-10-26.md). Històric de main conservat a continuació. Sense activació.

# UC-077 · Operació d'enviament AEAT, reintents i `DEAD_LETTER`

**Auditoria tècnica i consolidació selectiva — 15/10/2026**  
**Base immobilitzada:** `main@6f72def5b5b638e0582733a174190da7717bd9c6` (sense atribuir-hi canvis posteriors).  
**Estat del lot:** codi del worker implementat a `main`; adaptació de projecció d'incidències, regressió i aquest dossier **en branca** fins a una fusió posterior autoritzada. **NO-GO operatiu PRE/PROD**: no hi ha evidència d'E2E AEAT, migracions aplicades o cutover al hosting en aquesta auditoria. **Cap desplegament ni activació feta aquí.**

## 1. Autoritat, abast i procedència

Regles consultades: `AGENTS.md`, `README.md`, `documentacio/README.md`, `sif/README.md`, `sif/tests/README.md`, `sif/config/ENVIRONMENTS.md`, `00-control/01-governanca/registre-decisions.md`, `00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md`, `documentacio/06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md` i `documentacio/04-casos-us/UC-009/06-decisio-ledger-aeat-release-main-2026-10-12.md`.

Es conserva sense reescriure:
- `documentacio-pendent-validacio/06-fitxes-funcionals/uc-077.md` (requisits, propostes i decisions encara pendents);
- `documentacio-pendent-validacio/07-uml-integrat/uc-077-operar-enviament-aeat-retry-dead-letter.md` (UML i tall tècnic antic).

**SUPERADA PER aquesta revalidació tècnica de 15/10/2026, només quant al fet implementat:** l'afirmació històrica que no hi ha escriptura d'`aeat_submission_attempt`, control de propietat del claim ni retenció `REVIEW` davant resultat incert. El present dossier no supera decisions aprovades, no aprova cap decisió fiscal nova i no converteix dissenys pendents en codi. Les regles fiscals transversals i la diferència entre rectificativa, subsanació, anul·lació i recuperació de transport continuen vigents. No s'obre una nova decisió sense aprovació expressa.

**Frontera UC-077:** comença amb una entrada `fiscal_queue` fiscal ja creada i immutable. La creació de factura i del registre encadenat és de l'emissor (UC-001 i variants); subsanació/anul·lació i rectificació són circuits diferenciats (UC-075/076, UC-005); l'operació d'enviament comparteix motor amb UC-009. UC-081/UC-058 són consumidors de la incidència/notificació, no autorització per reemetre.

## 2. Recorregut executable traçat sobre el tall

1. **Entrada i portes:** `sif/scripts/run-aeat-worker.php` (CLI, exclusió de `--send-test`/`--send-production`), `AeatReleaseGate`, `AeatPreflight`, `MigrationRunner::inspect()`, comprovació d'àmbit F3 i mode/endpoint estricte. L'endpoint de producció existeix al codi però requereix gate/release explícits; no es considera activat.
2. **Serialització:** `SerialWorker::runOnce()` usa `GET_LOCK` MySQL de l'emissor i `aeat_worker_state`. Cap element posterior salta un primer job no `SENT` que estigui a `REVIEW`, `PROCESSING`, `DEAD_LETTER` o `RETRY` no vençut. `FlowControlledTransport` persisteix el HOLD `9999-12-31 23:59:59` *abans* del trànsit remot, i només el substitueix per un termini qualificat després de la resposta.
3. **Claim i integritat:** `FiscalQueueRepository::claimNext()` selecciona amb `FOR UPDATE`, incrementa `ATTEMPTS` i crea `CLAIM_TOKEN`; la persistència terminal exigeix el mateix token. `FiscalQueueProcessor` decodifica `PAYLOAD_JSON`, compara amb `factura_registres.PAYLOAD_JSON` congelat i recomputa `HASH_FACT` sobre `HASH_FACT_ANT`. El guard de rectificativa UC-005 bloqueja registres que depenen d'una font AEAT no acreditada abans de crear intent remot.
4. **Intent i xarxa:** `AeatSubmissionAttemptRepository::begin()` desa `UUID_ATTEMPT`, `FISCAL_QUEUE_ID`, `FACTURA_REGISTRE_ID`, `ATTEMPT_NO`, destinació/release, hash XML i `EVIDENCE_ID`. `SoapTransport` només admet el snapshot `aeat`, usa mTLS i guarda petició/resposta en `EvidenceStore` privat. `ResponseParser` verifica la resposta.
5. **Resposta coneguda:** es verifica l'ID d'evidència preassignat i l'ancoratge del SHA-256 de resposta/HTTP 200, es registra l'intent terminal i, en transacció local posterior, `FiscalQueueRepository::complete()` actualitza el mateix registre (`UUID_FACTURA` i `fiscal_order`), `factura.ESTAT_AEAT` i `fiscal_queue.STATUS=SENT`. **`SENT` no significa `ACCEPTED`:** `REJECTED` i `ACCEPTED_WITH_ERRORS` també són respostes remotes terminals que requereixen classificació, no reenviament cec.
6. **Error local inequívocament reintentable:** `failure()` posa `RETRY` amb backoff limitat a 3600 s mentre `ATTEMPTS < maxAttempts` (per defecte 3 reclamacions totals); a l'esgotament, `DEAD_LETTER` i incidència. Aquesta comptabilització no equival a tres peticions HTTP demostrades.
7. **Resultat remot incert, evidència incoherent o fallada del commit després de la resposta:** `reviewHold()` passa a `REVIEW` i crea incidència, sense reenviament automàtic. `recoverStaleLocks()` porta `PROCESSING` caducat a `REVIEW` i, si hi ha un intent `STARTED`, el marca `UNCERTAIN`. La conciliació autoritzada usa `AeatReviewReconciliationService` (resultat terminal ja persistent) o `AeatEvidenceReconciliationService` (bundle privat verificat), només per al darrer intent i sense fer una segona crida SOAP.
8. **Corrupció fiscal:** payload JSON invàlid o discrepància amb el registre/hash immutable porta a `DEAD_LETTER` i obre `FISCAL_PAYLOAD_CONFLICT`. No crea factura nova ni retoca la fotografia fiscal. **Límit detectat:** la captura ampla de `Throwable` a la fase d'`assertImmutablePayload()` també pot classificar un error tècnic de lectura BD com a conflicte fiscal; cal un test de fallada SQL i separar errors transitoris de divergències demostrades abans de considerar completa la taxonomia.
9. **Incidències i consumidors:** `IncidentRepository::openDetailedWithJournal()` persisteix `errors_verifactu` i l'acció de l'incident. `sif/public/api/aeat/operations.php` exposa `summary`, `list`, `detail`, `preflight`, `reconcile`, `reconcile_evidence` sota autenticació signada i rols de lectura/reconciliació. `AeatOperationsReadRepository` retorna dades locals sense XML ni secrets. No s'ha acreditat cap correu ni productor d'outbox de notificació UC-058 exclusiu per UC-077; no presumir lliurament.
10. **Intranet no activa:** `intranet/sif-registres-aeat.php` i `intranet/ajax/sif/sifAeat.php` retornen **503 `UC009_PANEL_PENDING_CUTOVER` abans d'executar la resta del fitxer**. El client `intranet/SifInternalAeatClient.php`, JS i CSS estan versionats però no fan el panell executable. No treure aquest bloqueig en una auditoria UC-077.

## 3. Classificació de fitxers i contrast selectiu d'orígens

| Fitxer o família | Estat respecte del tall | Procedència i criteri |
| --- | --- | --- |
| `sif/scripts/run-aeat-worker.php`, `sif/src/Aeat/{SerialWorker,FlowControlledTransport,SoapTransport,EvidenceStore}.php` | **Ja consolidat a main** | Nucli fiscal nou; no té equivalent funcional homologable al `codi-drive/` ni a `original/`. Conservar gates, HOLD i mTLS. |
| `sif/src/Service/FiscalQueueProcessor.php`, `sif/src/Repository/{FiscalQueueRepository,AeatSubmissionAttemptRepository}.php` | **Ja consolidat a main**, amb límit pendent de tipificació d'errors | Ja inclou tokens, ledger, REVIEW, DLQ i recuperació; no importar el PHP d'una fitxa vella. |
| `sif/src/Service/{AeatReviewReconciliationService,AeatEvidenceReconciliationService}.php`, `sif/public/api/aeat/operations.php` | **Ja consolidat a main** | Reconciliació selectiva amb actor/rol/evidència; prova real d'entorn no acreditada. |
| `sif/src/Repository/AeatOperationsReadRepository.php` | **Adaptat en aquesta branca, no a main** | Reparat el filtre que ocultava `FISCAL_PAYLOAD_CONFLICT` en resum i detall d'incidències AEAT; cap canvi fiscal ni cutover. |
| `sif/tests/Integration/AeatOperationsReadRepositoryTest.php` | **Adaptat en aquesta branca, no a main** | Nova regressió de coexistència `AEAT_DEAD_LETTER` + `FISCAL_PAYLOAD_CONFLICT`. Execució MySQL pendent. |
| `sif/tests/Integration/{AeatWorkflowTest,AeatReviewReconciliationServiceTest,AeatEvidenceReconciliationServiceTest}.php` | **Ja consolidat a main** | Casos de workers, respostes, intents, incertesa i conciliació presents; no s'han executat en aquest tall. |
| `intranet/SifInternalAeatClient.php` | **Adaptat a main** | `f2f4923` vs. `codi-drive/intranet-actual` `c35d809`: enduriment de la connexió signada; no substituir-la amb l'origen. |
| `intranet/ajax/sif/sifAeat.php`, `intranet/sif-registres-aeat.php` | **Adaptats amb tall deliberat** | `a8f1ad5` / `7d8650c` vs. `codi-drive` `402c67b` / `30608ac`: **503 de cutover** a `main`; restaurar la versió antiga els reactivaria indegudament. |
| `intranet/js/sif-registres-aeat.js` | **Adaptat a main** | `444a8b5` vs. `codi-drive` `7c3cfba`. La diferència no és un defecte per si mateixa. |
| `intranet/css/sif-registres-aeat.css` | **Ja consolidat** | Blob idèntic `49bd28c1f952c21e2d2c273d503c10a6fbd4368a` als dos arbres. |
| Fitxa/UML UC-077 a `documentacio-pendent-validacio/` | **Substituït només com a diagnòstic tècnic vigent** | Conservat íntegre com a històric; els requisits no realitzats continuen oberts. |
| Aquest dossier canònic `documentacio/04-casos-us/UC-077/README.md` | **Promocionat amb revalidació en branca** | No existeix al `main` base. No s'ha copiat l'històric sense contrast. |
| E2E AEAT real, cutover intranet, validació física de migracions i notificació UC-058 | **Pendent de determinar / validar**, no promogut | No són fitxers antics que es puguin copiar per suplir evidències d'entorn. |

L'arbre `original/` no ofereix una implementació equivalent al worker/ledger AEAT canònic; la còpia `codi-drive/` és referència històrica d'INTRANET, no una release desplegable. No s'ha modificat cap d'aquests dos arbres.

## 4. Defecte corregit en aquest lot

**Problema reproduïble per revisió estàtica:** `FiscalQueueProcessor::integrityFailure()` emet `TIPUS_INCIDENCIA = 'FISCAL_PAYLOAD_CONFLICT'` mentre la projecció de `AeatOperationsReadRepository` filtrava només `LIKE 'AEAT_%'`. Aquest conflicte no apareixia ni en `summary.open_incidents` ni en `detail.incidents` de les operacions AEAT.

**Correcció acotada:** afegir expressament `FISCAL_PAYLOAD_CONFLICT` a aquests dos predicats, preservant els tipus AEAT existents. Regressió nova que crea amb dades sintètiques una incidència de conflicte i una `AEAT_DEAD_LETTER` i exigeix recompte 2 i visibilitat al detall. La prova és una prova d'integració definida, **NO EXECUTADA** en aquesta auditoria perquè no s'ha disposat d'una BD MySQL aïllada amb la branca obtinguda localment. El panell INTRANET continua tallat amb 503.

## 5. Proves i criteri d'acceptació

| Àmbit | Resultat d'aquest tall |
| --- | --- |
| Lectura de `main`, fitxers, consultes SQL, scripts, decisions i rutes; comparació d'arbres | **PASS — revisió estàtica**; SHA fixat, no equival a execució PHP. |
| Verificació dels dos predicats i nova regressió versionada en branca | **PASS — inspecció del delta**; **NO EXECUTAT** com a prova PHP/MySQL. |
| `php -l` del lot, `php sif/tests/run-tests.php` i suites AEAT sobre la branca | **NO EXECUTAT**; cal entorn amb checkout i PHP/BD de test. |
| Dos workers concurrents, HOLD i recuperació després de crash; fila d'intent/evidència/CSV; failover local | **NO EXECUTAT** en aquest tall; hi ha tests al repositori, no s'atribueix cap PASS anterior. |
| AEAT TEST amb certificat/correu/hosting i validació de la migració física | **NO EXECUTAT**; és una prova d'entorn separada. |
| AEAT PROD, merge, publicació FTP, migracions i activació de flags | **NO EXECUTAT / NO AUTORITZAT**. |

Per executar després en entorn de proves **aïllat**: revisar `sif/tests/README.md`, executar `php -l` sobre els dos PHP modificats, `php sif/tests/run-tests.php`, casos `AeatWorkflowTest`, `AeatOperationsReadRepositoryTest`, `AeatReviewReconciliationServiceTest`, `AeatEvidenceReconciliationServiceTest`, preflight de només lectura i contrastar logs, resultats i SHA reals. **No executar aquestes proves destructives contra DEV/PRE/PROD o dades a conservar.**

## 6. Pendents separats (no declarar UC acabada)

- **Codi / prova:** tipificar separadament `SifException` per desajust real i fallada `PDOException` de `assertImmutablePayload()`. Prova: simular lectura SQL fallida després de claim i comprovar que no es registra un fals conflicte immutable ni hi ha HTTP. Revisar igualment que `DEAD_LETTER` bloquegi successius jobs i que la resolució d'incidència representi l'estat real.
- **Decisió / operació:** política d'alliberament després d'un `DEAD_LETTER` o d'un resultat remot incert sense evidència verificable; qui pot decidir, criteris de revisió, eventual consulta externa i traça. No implementar «reenviar» amb un botó.
- **Dependències:** producció i subscripció real a les notificacions UC-058/UC-081 sense duplicar els seus fronts; `GET_LOCK` i gates dependents de la configuració real. No donar per entregat un correu perquè existeixi `errors_verifactu`.
- **Entorns/dades:** `sif_test` aïllada amb migracions comprovades, certificat de proves i custòdia privada, `SIF_AEAT_MODE`, endpoint, permisos i rols signats, semàntica de `aeat_worker_state`, cadena fiscal, coexistència amb registres històrics. No traslladar ni activar sense ordre.
- **INTRANET:** el 503 deliberat requereix un cutover i una verificació de permisos, sessions, CSRF, connexió signada i ambient a part; la reparació de lectura d'incidències no n'autoritza la retirada.
- **Fiscal:** revisar l'elegibilitat del registre concret i les classificacions post-rebuig sota les decisions vigents; no reobrir F3/R2/R5 com a omissions de codi.

**Conclusió tècnica:** el worker i el ledger estan integrats al `main` revisat, el front intranet no està activat, i la visibilitat de conflictes d'integritat queda corregida **només a la branca de consolidació**. Perquè UC-077 sigui VERIFICADA encara manquen prova PHP/MySQL, evidència de transport AEAT TEST i les decisions/validacions operatives descrites. No hi ha GO PRE/PROD ni desplegament.


## 7. Evidència CI de publicació de la PR #922

**Primer HEAD de la PR:** `3462989cdd0dc656125c0fa564910a52a79dd6b1`, base `main@6f72def5b5b638e0582733a174190da7717bd9c6`. Els workflows de GitHub Actions llançats automàticament al PR consten `completed/failure`; entre d'altres:

| Workflow | Run ID | Job ID | Resultat comprovat |
| --- | --- | --- | --- |
| `UC-009 AEAT audit` | `38810215688` | `116681266474` | **FAIL d'Actions**, `steps=[]`; cap prova AEAT acreditada |
| `SIF checks` | `38810215748` | `116681266557` | **FAIL d'Actions**, `steps=[]`; cap lint ni execució funcional acreditada |
| `SIF PHP MySQL tests` | `38810215809` | `116681266726` | **FAIL d'Actions**, `steps=[]`; cap execució PHP/MySQL acreditada |

Hi ha altres workflows transversals en `failure` per aquest SHA. Amb `steps=[]` no s'atribueix el FAIL a una asserció del codi UC-077 ni es declara PASS de cap prova: **estat funcional NO EXECUTAT / infraestructura CI FAIL no diagnosticada**. La pròxima verificació s'ha de fer en un runner real amb passos visibles i resultats lligats al nou SHA; no reutilitzar el dels commits anteriors.
## Continuació d'implementació · 26/10/2026

[Correcció executable de recuperació amb rellotge MySQL i regressions](2026-10-26-recuperacio-rellotge-mysql.md). **SUPERADA PER aquest canvi en la branca #922** la manca de codi del cutoff PHP: selecció i actualització reutilitzen un únic límit de BD. 1 invariant + 10 casos offline PASS, amb control negatiu sobre el processador anterior; MySQL/concurrència NO EXECUTATS i encara ajornats. Cal portar el canvi exacte a #1297; cap merge, desplegament, DDL o activació.

El mateix lot corregeix també el termini de RETRY amb DATE_ADD/NOW de MySQL i backoff enter saturat: 11 casos offline PASS addicionals, prova MySQL escrita i ajornada. Vegeu l'addenda del dossier del 26/10; no s'augmenten intents ni es reenvien resultats incerts.
