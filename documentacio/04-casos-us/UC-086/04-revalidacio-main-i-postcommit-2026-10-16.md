> **Vigència 17/10/2026:** [compleció traça del worker Redsys i SEARCH/VIEW_ALLOCATIONS UC-042](05-worker-redsys-i-lectures-2026-10-17.md). SUPERADA PER aquest increment la dependència de worker #994 com a PR sense fusionar: ara és a main; la traça pròpia UC-086 del worker queda codificada en #927 però no integrada ni provada amb MySQL. No substitueix els altres pendents ni la revalidació del postcommit.

# UC-086 · Revalidació de main i límit postcommit — 16/10/2026

**Estat:** UC-086 **PARCIAL / NO-GO**, implementació i documentació de la correcció en la mateixa PR #927 **EN BRANCA**; no fusionada, no provada en entorn, no desplegada. No s'ha creat una implementació competidora. Aquesta nota deixa **SUPERADA** l'afirmació anterior segons la qual tota excepció del gateway comporta necessàriament una transacció econòmica revertida; conserva intactes els dossiers 00–03 com a antecedents.

## SHA, fonts i decisions

- Main revalidat: d86dbe48e24dc3156296b071f99cc0354ad4f418.
- #927 cap de partida: a63c82d5ada0e71daadc8f9fc62ed4611e9ede0f; base comuna 6f72def5b5b638e0582733a174190da7717bd9c6; comparació main...#927: **7 ahead / 361 behind**, sense rebase ni merge. Del delta de 35 fitxers, només sif/src/Service/RedsysCallbackService.php va canviar també a main des de la base (16705b43 → fbbbe443 main; d4805f84 branca): revisar compatibilitat en reconciliar.
- Governança: AGENTS.md, README.md, documentacio/README.md, sif/README.md, 00-control/01-governanca/registre-decisions.md i PROTOCOL-DECISIONS-2026-10-11.md; preservada DEC-GOV-2026-10-11-01 i contractes econòmics vigents, sense inventar aprovacions fiscals o comercials. La fitxa documentacio-pendent-validacio/07-uml-integrat/uc-086-auditar-accio-pagament.md és històrica, no una instrucció per revertir controls actuals de PaymentService.

## Recorregut verificat i límits

| Entrada → servei / persistència | Cobertura observada | Límits / recuperació |
| --- | --- | --- |
| /api/payments/register.php i rebuts bancaris / crèdits → autenticació interna, context del servidor, PaymentActionGateway, PaymentService, payment_transaction, payment_allocation | REQUESTED separat; terminal SUCCEEDED/REUSED dins la transacció; errors, permisos i validació tipificats per les rutes #927 | Validar idempotència real i fons; una auditoria no és comprovant bancari ni nova factura. |
| /api/payments/reconcile.php → TpvReconciliationService, reconciliation_run/item | RECONCILE causal, reús/refús, UUID_RUN i digest de clau; scope TPV_RECONCILIATION, sense cobrar | El consumidor del CSV/custòdia i diagnòstic IDPAG són de #916; no equivalen a un cobrament extern verificat. |
| /api/payments/audit.php → PaymentActionHistoryService/Repository | SEARCH/VIEW/EXPORT de metadades, límit 1..100, cursor, permisos explícits de lectura i per defecte DENY | Només JSON paginat; no export completa certificada, ni SELECT empresarial provat. L'auditoria de consulta falla tancada. |
| /api/redsys/callback.php → RedsysCallbackService → notificació/review/queue | QUEUED/REUSED/REJECTED/PARTIAL d'ingrés autoritzat, no d'assentament del banc | Receptor/quarantena #968, worker/ACK/efectes postcommit #994 i handlers necessiten traça pròpia per fase. |
| /api/course-changes/preview.php, /api/course-changes/manage.php → CommandService / EconomicExecutionService | Preview, confirmació, estat, fase fiscal, moviments de fons i fase acadèmica/outbox auditats en les transaccions respectives | No envoltar tota la saga amb un sol commit imaginari; PDF, Moodle, correu i AEAT no acreditats. |
| UC-023, baixa, USOC i altres consumers | Existeixen journals o adaptadors propis; no confondre'ls amb payment_action_event universal | #929, #908, #1004 són fronts propietaris; reintents, denegacions pre-auth, portals, CLI, sync, imports i VIEW_ALLOCATIONS necessiten comprovació ruta a ruta. |

**Recuperació:** un REQUESTED orfe pot quedar per error d'auditoria o interrupció; el diagnòstic SQL read-only distingeix heurística de legacy i causalitat REQUEST_CAUSE_V1 per UUID_EVENT/CAUSATION_ID. No es repara ni reprocessa automàticament. Correlacionar sempre event, moviment, assignacions, fons, cua i rebut extern abans de decidir cap reintent. payment_action_event és append-only i no certifica la liquidació.

## Defecte concret corregit en el mateix front #927

**D-086-POSTCOMMIT-01 — sif/src/Service/PaymentActionGateway.php i sif/src/Database/TransactionRunner.php.** En runService i també en run amb un hook postcommit preexistent, una transacció podia haver fet COMMIT amb terminal SUCCEEDED/REUSED i després fallar en una operació postcommit; el catch afegia un terminal FAILED, suggerint falsament rollback del moviment econòmic. Ara TransactionRunner ofereix hook withAfterCommit() només després de confirmació de commit, preserva hooks anteriors i marca el límit durable abans que un postcommit preexistent pugui fallar. runService i run **no** escriuen FAILED si el commit ja s'ha confirmat, però propaguen l'error original; els errors abans del commit conserven la via FAILED independent i rollback. No crea reintents ni altera els moviments o el receptor.

**Límits conscients:** un COMMIT fallit o físicament indeterminat encara no té resultat fiable i requereix conciliació externa, no es marca èxit. Un servei de múltiples commits no pot usar runService per fer veure que tota la saga és atòmica; si un pas postcommit falla, cal un event de fase/incident del consumidor responsable sense compensar o sobreescriure un cobrament existent. El nou hook és genèric i no substitueix outbox o journal durable.

**Regressions versionades:** PaymentActionServiceAuditTest::testPostCommitFailureDoesNotWriteContradictoryFailedTerminal, testPreviousAfterCommitHookFailureStillPreservesCommittedTerminal i testDirectRunPostCommitHookFailurePreservesCommittedTerminal. Exerciten una transacció confirmada + excepció immediata i l'excepció d'un hook preexistent als dos mètodes. Conserven una parella REQUESTED/SUCCEEDED i la propagació de l'error. La suite unitària completa encara no s'ha reexecutat en aquesta sessió.

## Comparació canònica / codi-drive / original i estat de promoció

| Fitxer / frontera | Classificació per UC-086 | Justificació |
| --- | --- | --- |
| PaymentActionEventRepository, PaymentActionGateway, TransactionRunner, endpoints register/bank/credits/reconcile | **ADAPTATS a #927, PENDENTS D'INTEGRACIÓ** | Evolució selectiva del SIF canònic; cap reemplaçament per escriptures fiscals legacy. |
| PaymentActionHistoryRepository/Service, /api/payments/audit.php, tests i SQL de diagnòstic | **NOUS a #927, PENDENTS D'INTEGRACIÓ** | No tenen homòleg modern equivalent en els canals històrics. |
| RedsysCallbackService, CourseChangeCommandService, CourseChangeEconomicExecutionService | **ADAPTATS a #927, PENDENTS DE RECONCILIACIÓ** | Preserven regles/serveis actuals. RedsysCallbackService necessita contrast del canvi paral·lel ja a main. |
| PaymentService, PaymentActionEventWriter, autenticadors, repositoris econòmics/outbox i DDL existent | **JA CONSOLIDATS A MAIN** per al seu perímetre existent | Preservats sense còpia ni promoció addicional. DDL versionat ≠ migració aplicada. |
| intranet/ajax/alumnes/efectuarPagament.php vs Drive c8494ae... i original ff46d67... | **ADAPTAT, BLOQUEJAT amb 503** | La via canònica no invoca el client després del 503. Prohibit restaurar l'escriptor legacy. |
| analitzarFitxerTPV.php Drive eb105544... vs original 53eec59... | **PENDENT DE PROMOCIÓ ADAPTADA — PR #916** | No copiar en competència; conserva controls d'upload, HMAC i diagnòstic del seu front. |
| buscarInfomacioPagament.php Drive 45761c1... vs original c5672df... | **PENDENT DE DETERMINAR** | No s'ha acreditat el consumidor canònic equivalent; no crear una cerca antiga insegura. |
| Writers fiscals/payment legacy | **SUBSTITUÏTS en el disseny** | Mai reintroduir la mutació fiscal anterior ni modificar original/ i codi-drive/. |

Una diferència de blob amb l'origen no és una regressió per si mateixa. Cap fitxer de #968/#994/#929/#908/#1004/#916 ha estat editat en aquesta continuació.

## Proves i barreres

- **PASS executat en aquesta continuació, amb classes de producció de la correcció reconstruïdes i PDO/events sintètics PHP 8.4.24:** 7 casos (3 runner i 4 gateway) i php -l dels dos fitxers productius. S'ha comprovat amb el hash del blob que les fonts modificades corresponen als bytes publicats; aquests casos **no** són les proves del runner versionat complet, ni MySQL.
- **PROVES HISTÒRIQUES de #927@a63c82d5, NO REEXECUTADES ARA:** 115 PHP PASS / 0 FAIL i 19 comprovacions SQL SQLite PASS / 0 FAIL, sobre una branca amb dobles en diferents dominis. Les noves dues regressions queden versionades però no comptabilitzades entre els sis tests aïllats.
- **FAIL reproduït amb control negatiu:** 3 de 4 escenaris aïllats fallen amb el gateway anterior (dos de runService i un de run), mentre que la candidata corregida passa 4/4; el quart escenari ja passava i protegeix el rollback precommit. No s'ha fet una prova MySQL física.
- **NO EXECUTAT:** suite PHP global i nova execució íntegra de run-uc086-audit-no-db.php (mbstring no disponible en aquest entorn); MySQL 8/FK/permisos, concurrència/crash/COMMIT incert, HTTP/sessió/HMAC/CSRF, Redsys bancari, PDF/SMTP/Moodle/AEAT, CI nova, navegador, hosting i E2E. Respectar ajornaments existents.

## Dependències, configuració i criteris de sortida

- **#929 (UC-023):** InstallmentPaymentAuditTrail.php encara té requested(): void, terminals sense causation_id; prova de dos intents amb IDs repetits i només un terminal. Cap codi competidor.
- **#968/#994 (Redsys):** separació recepció autenticada, quarantena, worker, ACK i resultats postcommit; prova pagament ja compromès + fallada d'ACK sense FAILED econòmic fictici.
- **#908/#1004 (baixes/USOC):** fons i decisions per pagador/moviment amb errors parcials, no un terminal únic per saga.
- **#916 (TPV):** prova conjunta dels endpoints i del TpvReconciliationService final, custòdia i autorització, sense crear diners.
- **Postintegració:** reconciliar #927 amb main 361 commits més recent; verificar classe RedsysCallbackService i drets reals. Qualificar payment_action_event (esquema, límits, índexs, FK, INSERT/SELECT i absència de UPDATE/DELETE segons permisos), secrets/signatures, read_roles explícits, rutes i empaquetat real. Dades històriques i event orphan: només observació read-only i recuperació manual aprovada, sense inventar terminals. Intranet efectuarPagament manté 503.

**Cap merge, desplegament, FTP, migració, activació de flags ni contacte amb operacions bancàries. UC-086 encara NO ACABADA.**
