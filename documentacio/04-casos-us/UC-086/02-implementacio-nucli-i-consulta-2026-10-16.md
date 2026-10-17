> **Vigència:** [increment de connectors Redsys i canvi de curs](03-connectors-redsys-i-canvi-curs-2026-10-16.md). **SUPERADA PER aquest increment** la manca total d'auditoria del servei canònic de callback i de les fases del canvi de curs, la propietat antiga USOC i el recompte de proves. Es preserven aquest dossier i els seus SHA com a històric; no s'assumeix resolta la resta de canals.

# UC-086 · Implementació del nucli i consulta auditada

**Main:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. **Pare d'aquest increment:** `018519d7f046dbf76f661b037e4405b273cfef3f`, mateixa #927. Implementació EN BRANCA; **UC completa PARCIAL** per connectors dependents encara absents. No hi ha merge, rebase, desplegament, FTP, migracions, flags o accés a dades operatives.

Instrucció de continuació de Meriem: «continuem fins a accabar d'implementar el cas d'ús». Es manté la prohibició de competir amb altres fronts i la separació entre desenvolupament i verificació d'entorn. Consultats AGENTS, protocol i registre ja fixats al dossier anterior; no es modifica política fiscal/comercial. Decisions aplicables: DEC-GOV-2026-10-11-01 i contractes econòmics de les UC consumidores.

## Implementació executable

| Peça | Canvi i contracte |
| --- | --- |
| `PaymentActionGateway::run` | REQUESTED conserva la causa del canal; el terminal SUCCEEDED/REUSED/FAILED referencia l'UUID d'aquell REQUESTED a CAUSATION_ID. Dos reintents amb els mateixos IDs tenen parelles diferents. Es marca el REQUESTED amb `payment_audit_contract=REQUEST_CAUSE_V1`. No es reescriuen events anteriors. |
| `PaymentActionGateway::runService` | Adapter per un servei que obre exactament una transacció amb el runner subministrat. Terminal abans del commit, sense BEGIN imbricat; excepció → rollback i intent FAILED independent. Refusa un servei que retorna sense usar el runner. No és un wrapper per serveis amb diversos commits o efectes externs. |
| `TransactionRunner::withBeforeCommit` | Hook composable sobre la mateixa connexió. Sense hook es preserva el comportament previ; BEGIN o COMMIT amb retorn false ja no produeixen èxit. Els errors de COMMIT amb resultat físic incert continuen exigint conciliació, no reintent cec. |
| `PaymentActionEventRepository` | Conserva catàlegs/límits i ara refusa prepare/execute que retornen false; no retorna UUID d'un INSERT no acreditat. |
| `/api/payments/register.php` | REFUND genèric rebutjat deixa VALIDATION_REJECTED; context nominal fixa SIF_API al servidor. No canvia el rutatge econòmic ni permet REFUND. |
| `/api/payments/reconcile.php` | RECONCILE REQUESTED + terminal sobre la transacció pròpia de `TpvReconciliationService`, mitjançant runService. Reús → REUSED; refús/validació i errors queden correlacionats. UUID_RUN al changeset terminal, sense copiar items/CSV/dades bancàries. La clau de conciliació de fins a 140 caràcters es correlaciona per digest; no es trunca a una clau de pagament de 120. |
| `/api/payments/bank-receipt.php` i `/api/credits/apply.php` | Completen events dels refusos previs al gateway: permisos, JSON, acció, identificadors i metadades d'auditoria. Nominal ja usava gateway; es conserva el context INTRANET construït al servidor i es registra el rol efectivament autoritzat. |
| `PaymentActionHistoryRepository/Service` i `/api/payments/audit.php` | Consulta per un UUID de pagament o una correlació, amb cursor ID descendent i 1..100 events. Metadades de cronologia, sense CHANGESET_JSON, claus idempotents, imports o contingut bancari. SEARCH global i VIEW per pagament projectat; export JSON paginat deixa EXPORT global i per pagament. Sense auditoria persistent, no es retorna la pàgina normalment. |

**Permisos de consulta:** POST intern autenticat i signat pel path exacte `/api/payments/audit.php`. No s'hereten permisos d'escriptura ni de lectura econòmica: `payment_audit.read_roles` o, si no hi és, `SIF_PAYMENT_AUDIT_READ_ROLES` (llista separada per comes) defineix explícitament els rols amb lectura global de cronologia. **Absent/buit → denegació abans de SELECT.** No s'ha configurat cap rol o variable al hosting. L'export és una pàgina JSON de metadades, no una exportació completa amb snapshot persistent, CSV, PDF o certificació de la traça.

**Recuperació:** el diagnòstic E és exacte per als REQUESTED marcats: un terminal ha de tenir `CAUSATION_ID = UUID_EVENT` del seu intent. La consulta A continua essent heurística per als productors antics. Una fila retornada exigeix revisar pagament/assignacions/fons i evidència externa; no prova el resultat bancari, no permet repetir un CHARGE ni autoritza fabricar un terminal. No hi ha reparador automàtic ni UPDATE/DELETE d'events.

## Integració i procedència

Els components són extensió del SIF canònic; no hi ha homòleg legacy apropiat a promocionar per hooks, consulta auditada o causalitat. **ADAPTATS:** gateway, runner, repositori, quatre endpoints existents i diagnòstic. **NOUS:** consulta/repository/service/endpoint i proves. **JA CONSOLIDATS I PRESERVATS:** autenticador, PaymentService, ledger/fons i clients dels canals. **PENDENT D'INTEGRACIÓ:** tot aquest increment de #927. `original/` i `codi-drive/` queden intactes; la classificació comparativa del primer dossier continua aplicant al llegat. No es restaura cap endpoint o writer fiscal antic.

L'inventari ampliat llegeix **48 PHP de `sif/public`** a main i els noms de fitxer de **108 PR obertes** al tall final; no és inventari exhaustiu de tots els scripts, portals o handlers. Confirma que cobrament bancari, compensació i reclamacions ja tenen gateway (reclamacions amb 503), i que la consulta econòmica ja registra VIEW. No es dedueix cobertura de serveis interns o vies no activades.

### Solapament detectat durant el treball

La #929 ha passat a editar `InstallmentPaymentAuditTrail.php` durant aquesta continuació. HEAD consultat: `59f04a2f311022ff56c41c621da6bbdb6754b347`, blob `511106a63e984bc5bc59aee978c6f96a08e40113`. **S'han retirat íntegrament del lot** les modificacions provisionals de causalitat d'aquest servei i del seu gateway, així com la prova que depenia del canvi. Cap implementació competidora UC-023 es publica. La comprovació provisional no és un PASS del lliurament final.

**C-023-01 — dependència exacta:** al servei de main i al HEAD #929 consultat, `requested()` retorna void i el terminal no porta CAUSATION_ID de l'UUID de REQUESTED. El diagnòstic E no ha de classificar aquestes files com a format nou; A conserva el mapatge CREATE_REQUEST→CREATE/IDEMPOTENCY_REUSE i els errors UC023. Prova requerida al front #929: dos intents amb REQUEST_ID/CORRELATION_ID iguals, un únic terminal; la consulta exacta ha d'identificar només l'altre intent. Preservar els nous àlies, import i matrícula de #929 en afegir-hi l'enllaç. Integrar #929 tal com està no resol automàticament C-023-01.

## Proves executades sobre la candidata final

| Comprovació | Resultat i límit |
| --- | --- |
| `php sif/tests/run-uc086-audit-no-db.php`, PHP 8.3.6 + mbstring real | **39 PASS / 0 FAIL**: classes reals del repositori/gateway/runner/consulta; PDO i writers dobles sense connexió. Inclou causalitat, BEGIN/COMMIT false, rollback simulat i errors d'auditoria. |
| `php sif/tests/run-uc086-endpoints-no-db.php` | **24 PASS / 0 FAIL**: còpia exacta dels cinc endpoints (register/reconcile/bank-receipt/credits/audit), amb config/auth/BD/domini dobles; gateway/context/repositori/runner/consulta reals. Inclou refusos, source_channel falsificat, reús, clau de 140, fallada terminal sense commit, accés i export. **No és HTTP/HMAC real ni prova del negoci simulat.** |
| `python3 sif/tests/uc086-trace-diagnostic-sqlite-test.py` | **19 PASS / 0 FAIL**: 13 heurístics + 6 causals, únicament semàntica SQLite en memòria amb adaptació d'expressió temporal/funcions JSON. No prova sintaxi/col·lació MySQL. |
| Lint del perímetre PHP canviat | **PASS**; recompte i blobs exactes al manifest. |
| Errors reproduïts durant construcció de proves | Corregits el codi esperat de validació (422) i la sintaxi del runner. La candidata final executada passa; no s'amaguen com a SKIP. |
| MySQL, esquema/FK/permisos, SQL real, concurrència, crash/COMMIT incert, suite global | **NO EXECUTAT**. |
| Signatura real/sessió/CSRF/HTTP, navegador, Redsys, SMTP, documents i AEAT, hosting/E2E | **NO EXECUTAT**, preservant ajornaments dels fronts. CI del nou HEAD no acreditada per aquests PASS locals. |

[Manifest de fonts, versions de PR, fitxers i sortides](../../05-proves-i-evidencies/UC-086/2026-10-16-implementacio-nucli.json). Els runners no connecten a BD, no carreguen credencials reals, no envien correus ni canvien entorns. La prova d'endpoints crea i elimina només el seu arbre temporal sintètic.

## Codi i dependències que encara impedeixen completar UC-086

| Frontera | Fitxer/propietari i feina pendent | Prova exigida |
| --- | --- | --- |
| Fraccions | C-023-01, #929; no tocar el seu audit trail en competència | Parell causal per intent i terminal d'error/reús, sense perdre semàntica de fracció |
| Redsys | UC-051/003 en treball; worker `RedsysCallbackWorker.php` a #994. Callback, quarantena, dispatch i tots els handlers encara necessiten contracte UC-086 coherent | Callback signat vàlid/denegat/REVIEW/repetit; worker fallit/reintentat/terminal fiscal-econòmic, mateixa identitat i sense nou CHARGE |
| Baixes | `enrollment-cancellations/manage.php`, #908 | Refús i cada resultat econòmic, inclosa recuperació parcial |
| USOC | `usoc/manage.php`, #987 | Dos pagadors i segon resultat fallit, amb traça real dels subresultats |
| Canvi de curs i lifecycle | `course-changes/manage.php` i serveis econòmics dependents; circuit amb diversos passos/commits, no encaixa directament al wrapper d'una sola transacció | Cada pas executat/refusat/reutilitzat i recuperació després d'interrupció, sense declarar tot el procés SUCCEEDED prematurament |
| Canals i processos restants | Cercadors/VIEW_ALLOCATIONS, portals, sync, CLI i migració: inventari funcional per productor encara pendent. No s'ha implementat una característica econòmica absent només perquè existeixi l'acció al catàleg | Cas nominal/refús/error per ruta activada, context servidor i auditoria obligatòria |

**#916 conserva `TpvReconciliationService.php`**: no s'ha modificat. El connector d'auditoria d'aquesta #927 s'injecta per l'API i és compatible amb el constructor actual del servei; cal provar el conjunt amb el HEAD final de #916 abans d'integrar. Els seus problemes d'import/replay no es donen per resolts per aquest lot.

### Configuració, dades i verificació posteriors

Verificar schema payment_action_event/índexs/FK, permisos INSERT/SELECT segons rol i absència de mutacions d'auditoria, límits de columnes i clock/timezone. Configurar rols de consulta explícits i secret de transport pel procediment existent, sense exposar-los. Confirmar que la release inclou les tres peces noves de consulta i els serveis compartits. Ni esquema, permisos, variables, secrets, manifest de release d'un altre front o flags s'han aplicat aquí. Mantenir els 503 existents dels canals. Les dades històriques no s'enriqueixen automàticament amb causalitat nova.

**SUPERADA PER aquest increment** la llista anterior de buits de l'API general, conciliació i absència de consulta auditada, només dins els paths modificats i en branca. No queden superats els buits dels canals anteriors ni les proves d'entorn. El nucli ha avançat amb codi executable; **UC-086 completa encara no implementada** i no s'ha autoritzat cap operació.
