# UC-111 A111-01 · Revalidació de #1109 i bloqueig de font autoritativa (21/10/2026)

## Tall i governança

Revisió independent de la PR #1109 (branca `fix/uc111-jasom-enrollment-atomicity-20261017`) amb main verificat `8d50a5822eb363e53344d78c0cb55428779c98e4` com a referència temporal. Abast únicament de l'alta JASOM, outbox WEB i consumidor de staging, amb dependència #1018; no és una auditoria de tota la plataforma.

Respecta `AGENTS.md`, `DEC-GOV-2026-10-11-01` i `DEC-USOC-JASOM-SALDOS-2026-10-15-01`. L'aprovació de Secretaria no crea saldo; només després del cobrament íntegre i conciliat hi pot haver un únic dret promocional. Cap nova decisió personal ni fiscal s'infereix d'aquest dossier.

## Defecte executable confirmat al codi de la branca i correcció

`Uc111JasomStageBatchProcessor::run()` exigia tant `SIF_ENV` DEV/TEST com les flags de staging i dispatch, mentre que `Uc111JasomStageDispatchCoordinator::dispatch()` només exigia les dues flags i CLI. Un consumidor directe podia saltar-se la restricció d'entorn del selector de remeses i arribar a llegir WEB, reclamar l'outbox i enviar cap a PAY si les flags estaven activades en un entorn no autoritzat.

**Correcció a la mateixa PR #1109:** `web/inc/Uc111JasomStageDispatchCoordinator.php` exigeix explícitament `SIF_ENV=development` o `test` en el primer guard de `dispatch()`, abans de `Uc111JasomStageSourceInspector::inspect()`, `resolve()`, claims i qualsevol crida HTTP. No activa flags ni dona accés a producció.

**Prova de regressió afegida** a `web/tests/uc111_jasom_dispatch_integrated_fake_mysqli.php`: condicionals amb `production`, `preproduction`, `local`, valor buit, majúscules `TEST` i variable absent; cada negativa verifica error 503 i zero SQL, zero lectures d'identitat i zero comunicacions PAY. Un cas positiu confirma `development` amb flags explícites al fake. També es fixa `SIF_ENV=test` en el `resetRun()` de la bateria existent per evitar interpretar accidentalment l'entorn del procés local.

**Qualificació QA:** revisió estàtica del guard i dels casos de prova — implementats en branca. `php -n web/tests/uc111_jasom_dispatch_integrated_fake_mysqli.php` i `php -l` sobre els dos fitxers **NO EXECUTATS** en aquest nou HEAD; no convertir els PASS històrics d'altres commits en un PASS actual. Sense MySQL, cURL real, HMAC d'entorn o E2E.

## Per què la implementació funcional no es pot declarar completa

L'issue [#1173](https://github.com/orgmeriemprismacat-del/verifactu/issues/1173) continua **OPEN / PENDENT DE DECISIÓ**: no està acreditat un proveïdor autoritatiu i persistent d'identitat PERSONAL compartida ni de preu i fiscalitat JASOM congelats a l'alta. Els contractes `Uc111JasomStageTrustedContextSource` i `Uc111JasomStageTrustedContext::validate()` només validen la forma i segell d'un payload; no poden demostrar-ne la font. No inventar `party_key` a partir de DNI, Moodle ID, email, ID d'usuari WEB ni snapshots fiscals a partir de POST/tarifa viva.

Mentre no s'aprovi i implementi la font real: **sense worker executable final**, sense cron ni activació; la branca conté serveis preparatoris i proves sintètiques, no un recorregut funcional WEB→PAY autoritzat. #1018 controla el client/receptor HMAC i continua separada; #915 Secretariat, #1046 concessió, #965/#1044 documents no són coberts per aquesta branca.

## Estat separat i gates posteriors

- **DOCUMENTAT:** defecte d'entorn, canvi implementat i dependències identificades.
- **IMPLEMENTAT en PR:** doble guard CLI/entorn/flags en batch i dispatch; no és codi de `main`.
- **PROVAT:** aquesta continuació només revisió estàtica; runners nous pendents d'execució exacta.
- **VERIFICACIÓ ENTORN:** NO EXECUTADA; revisar MySQL 8 i dues connexions, SQL de només lectura, rol i receptor, HMAC HTTPS, timeout incert, replay, concurrència, origen fiscal i prova postpagament.
- **DESPLEGAT:** NO; cap merge, DDL, FTP, configuració, cron, SMTP ni flags.

Les fotografies anteriors de #1109 es conserven com a històric. La seva qualificació de SHA i baseline queda **SUPERADA PARCIALMENT** per aquesta continuació, sense substituir decisions aprovades.

## Reconciliació selectiva amb main — 21/10/2026

Un cop publicats guard, proves i dossier, `main` havia avançat fins a `cf72f8b37c44f1ff9564b32d985e19d077ce3b31` (arbre `23e51d079feac82637fa29e63b171e5ef35f9c55`). La comparació des del pare anterior `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` no mostra cap dels 32 paths de #1109 modificat pel main nou; el blob de `web/ajax/enviarInscripcio.php` a main és el mateix `1268f890a1018eb9e694fc6420eb4a186c57c9d9` que en aquell pare.

La candidata s'ha reconstruït **selectivament, sense merge** sobre el main citat: commit `227db8de6f23e077cdf9176fca9cdbd702c8296d` (arbre `63c4c46adb4b0f4c020b97cdba30a4a0bbe95dbc`), 32 paths exactes: 13 fonts WEB (incloent SQL read-only i alta), 12 proves i 7 dossiers. HEAD anterior `ecc2ebc11802d8da1e2a20c1aaf8a557a3b5d197` arxivat a `archive/uc111-pr1109-before-main-reconcile-ecc2ebc1-20261021`. La PR continua OPEN/DRAFT amb **1 ahead / 0 behind** en aquest tall; la publicació posterior d'aquesta addenda només actualitza documentació.

**Cap test PHP/MySQL/HTTP del nou HEAD s'ha executat en aquesta reconciliació.** El tall acredita igualtat de blobs dels codis transportats, matriu de fitxers i absència de solapaments amb main, no resultats de QA dinàmica. SUPERADA PARCIALMENT la fotografia de base i SHA anterior, amb l'històric conservat. Continuen PENDENTS DE CODI la font autoritativa acordada (#1173) i el worker CLI que la consumeixi, després de la decisió; no posar en marxa el staging amb fonts sintètiques.


## Segona bateria de proves que també consumia el coordinador

La revisió posterior ha detectat que `web/tests/uc111_jasom_stage_dispatcher_offline.php` també invoca directament `dispatch()`. Sense declarar explícitament `SIF_ENV=test`, els seus casos positius deixarien de ser vàlids després de l'enduriment. El runner s'ha adaptat per preparar l'entorn TEST al `resetFixture()` i s'hi ha afegit una negativa de producció: sense lectures, claims ni transport. Blob nou d'aquesta prova: `4c59d557349c2a835c569c31913a73b0e89ed03e`. Juntament amb `web/tests/uc111_jasom_dispatch_integrated_fake_mysqli.php` (blob `b60661f5f910bae674dbdc096bdd76896ec8e9e9`), tots dos consumidors offline directes queden ajustats al mateix guard.

**Revisió estàtica:** PASS sobre els camins dels dos fixtures i el guard. **Execució PHP dels runners actualitzats: NO EXECUTADA**; la compatibilitat final s'ha de comprovar amb `php -n` en un checkout íntegre abans de fusionar. No extrapolar els resultats de proves antics.

## Revalidació independent del 22/10/2026 — estat real abans de tancar branca

**Main revisat:** `0f26c771c20e01863a66637d59e715ebeece1566`; **HEAD de partida #1109:** `87f4501e3d54b3859f1d4e3115f549f22bce45cd`. Entre el pare antic `cf72f8b37c44f1ff9564b32d985e19d077ce3b31` i aquest main: 19 commits, 18 paths; **cap path propi de #1109 coincident**. Cal fixar la nova base amb promoció selectiva, no merge ni còpia en bloc.

**Autoritat no resolta:** issue [#1173](https://github.com/orgmeriemprismacat-del/verifactu/issues/1173) consultada el 22/10, encara OPEN i literalment PENDENT DE DECISIÓ. El registre de decisions `main` (blob `334080c60b6196afdd782317c412134e278f18b3`) no registra una nova aprovació de la font JASOM de persona i preu fiscal. Sense decisió, no implementar `resolve()` amb DNI, WEB.USUARI, Moodle ID, email o fonts de tarifa improvisades. L'única implementació acceptable actual és el guard fail-closed i l'alta/intenció acadèmica de #1109; el transport signat de #1018 continua DRAFT i separat.

**Proves exactes:** el HEAD antic `87f4501e...` té els workflows UC-111, canals i dependències en estat `failure`; aquesta dada **no demostra una regressió PHP**, però tampoc constitueix un PASS. Sobre els blobs d'aquest tall s'han verificat estàticament les condicions de denegació d'entorns, l'ordre del guard abans d'I/O i la presència dels dos runners. **No executat ara:** `php -l`, `php -n` runners complets, GitHub CI del HEAD renovat, MySQL, HTTP/HMAC, dues sessions/consumidors, FTP i E2E. Proves d'entorn expressament ajornades.

**Estat de la branca:** NO-GO funcional per bloqueig de codi i decisió #1173, encara que la reconciliació dels 32 paths, documentació i regressions offline estigui completa. Per donar l'alta JASOM per implementada de cap a cap cal aprovar i versionar la font, implementar el proveïdor i worker que la consumeixen amb tests i coordinar #1018. No confondre documentació d'aquesta constatació amb lliurament funcional.


## Continuació del 23/10 — transacció WEB confirmada abans de PAY

**Defecte independent dins de #1109:** el comentari del coordinador exigia una connexió WEB dedicada sense transacció, però `dispatch()` no comprovava l'estat real d'aquesta sessió. Un caller amb `mysqli` reutilitzat podia invocar PAY abans del COMMIT de la matrícula, fins i tot amb flags i entorn DEV/TEST correctes. La seguretat de la decisió funcional segueix bloquejada per #1173; aquest canvi només tanca una condició de seguretat de la frontera tècnica.

**Codi afegit:** `web/inc/Uc111JasomStageSessionGuard.php` consulta, en la mateixa sessió mysqli, `@@session.autocommit` i l'estat `ACTIVE` de `performance_schema.events_transactions_current` del fil actual (amb `PROCESSLIST_ID=CONNECTION_ID()`). Exigeix `instrument_ok=1`, tres consumers habilitats, fil instrumentat i `active_transactions=0`. No s'utilitza el `@@in_transaction` propi de certes variants SQL, ja que l'objectiu és MySQL 8. Si falta la vista/permís/instrumentació o falla la consulta, **fail-closed 503** i error estable sense SQL, usuari o host a la resposta. En absència de proves MySQL reals aquesta comprovació és una candidata, NO una certificació de transacció en hosting. Referències oficials: https://dev.mysql.com/doc/refman/8.0/en/performance-schema-transaction-tables.html i https://dev.mysql.com/doc/refman/8.0/en/performance-schema-events-transactions-current-table.html.

`Uc111JasomStageDispatchCoordinator::dispatch()` revalida la mateixa sessió **abans de la primera lectura**, **just abans de POST PAY** i **abans d'ACK**. Un canvi d'estat després del claim es deixa per a REVIEW; quan PAY ja ha respost, un canvi abans de l'ACK tampoc autoritza èxit. No hi ha retry automàtic ni reversió presumida del PAY.

**Proves:** nou `web/tests/uc111_jasom_stage_session_guard_fake_mysqli.php` executat en PHP 8.4.24 amb el **blob Git exacte** `3624d6a82fb84b3a476bcb5d3dd81aeee5eae9f1` i guard exacte `fc42509716ca3ea50c50acf6e0b211a9281262f4`: **41 PASS / 0 FAIL, 2 lints PASS**; comprovació de SQL de Performance Schema, valors 0/1 com a int o string, misses de consumers, fila absent/duplicada, transacció activa, errors de driver i redacció. Els dos runners de coordinador (`uc111_jasom_dispatch_integrated_fake_mysqli.php`, `uc111_jasom_stage_dispatcher_offline.php`) incorporen fixtures de fallada als tres punts d'entrada, però la seva execució integral contra el HEAD actual **NO està acreditada**.

**Pendent abans de qualsevol GO:** prova de la consulta amb un MySQL 8 real i els permisos/configuració de Performance Schema, amb transacció START/COMMIT real i contrast de falses negatives; dues connexions MySQL, PAY/HMAC real i condicions de curs JASOM. Si l'instrumentació no és fiable al hosting, cal mantenir el no-go i utilitzar una estratègia de connexió dedicada verificable; no saltar-se silenciosament el guard. No activar `UC111_STAGE_OUTBOX_DISPATCH_ENABLED` ni `SIF_NOVICE_ENROLLMENT_STAGE_ENABLED`. Sense canvi fiscal o funcional acordat, ni accions sobre DB/SMTP/FTP.


## Reconciliació del 23/10 sobre main i límits finals d'aquest lot

**Base nova:** `main@0f26c771c20e01863a66637d59e715ebeece1566`; **HEAD de reconciliació:** `62edd8b0b14a7c44f22ed5ea5d5446b61db12934`; **arbre:** `bcf85d5690612d5ed3119f5c547fa9a65d8dbb23`. S'han promocionat selectivament els **34 blobs exactes** del lot (WEB i dossier) sense incorporar els 18 paths que altres fronts havien canviat a `main` des del 21/10. Comparació: zero solapaments. Històric anterior `9cad676226485a13df9aceb901caa08e57ebfab1` conservat a `archive/uc111-pr1109-before-main-reconcile-9cad6762-20261023`. No s'ha fet merge a main.

**Blobs de seguretat publicats:** `web/inc/Uc111JasomStageSessionGuard.php` `fc42509716ca3ea50c50acf6e0b211a9281262f4`; `web/tests/uc111_jasom_stage_session_guard_fake_mysqli.php` `3624d6a82fb84b3a476bcb5d3dd81aeee5eae9f1`. S'ha repetit localment `php -n -l` amb els dos blobs i el runner de sessió: **2 lint PASS, 41/41 assertions PASS**; bytes Git exactes. Els runners amplis del coordinador, MySQL 8 real, dues sessions, Performance Schema al hosting, HTTPS HMAC, checkout i E2E **NO EXECUTATS** en aquest HEAD.

**Pendent de codi i decisió:** #1173 continua oberta sense font aprovada de persona i preu fiscal immutable. No existeix el proveïdor productiu d'`Uc111JasomStageTrustedContextSource` ni el worker final amb transport #1018; no és legítim crear-los amb dades de formulari, Moodle ID, DNI, tarifa viva o dades sintètiques. El control de transacció és només un increment de seguretat del staging *en branca*. **La implementació integral UC-111 A111-01 NO està acabada; no hi ha GO.**

**Restriccions:** cap merge, DDL, migració, flag, FTP, enviament SMTP, cron ni desplegament. L'històric dels talles anteriors queda SUPERAT PARCIALMENT només en SHAs de base i estat del control; els resultats QA antics conserven la seva procedència.
