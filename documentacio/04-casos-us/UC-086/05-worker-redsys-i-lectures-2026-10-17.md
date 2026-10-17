> **Enduriment addicional 18/10/2026 — contracte terminal del worker a #927:** RedsysWorkerPaymentAuditTrail::completed() refusa ara PROCESSED amb ok diferent de true, i RETRY/INCIDENT amb ok=true, abans d'escriure cap terminal. Regressió afegida al runner run-uc086-worker-trace-no-db.php (tres resultats contradictoris). És una validació de contracte en branca, no confirma MySQL/worker E2E. Conserva REQUESTED sense inventar una confirmació bancària.

> **Vigència 17/10/2026:** [protecció explícita de COMMIT físicament incert](06-commit-incert-i-recuperacio-2026-10-17.md). SUPERADA PER aquest increment la inferència de FAILED econòmic després d'un COMMIT que retorna false/llança; el resultat exigeix conciliació read-only. La resta de la traça de worker i lectura del dossier 05 continua vigent. L'increment és a #927, no a main.

# UC-086 · Traça executable del worker Redsys i lectures econòmiques — 17/10/2026

**Vigència:** continuació de la candidata única PR #927. UC completa encara PARCIAL; codi EN BRANCA, no integrat, no provat a MySQL/hosting i no desplegat. **SUPERADA PER aquest increment** l'afirmació del dossier 04 que el worker integrat no tenia un connector UC-086 implementat. No són superats els altres buits de canals ni les proves d'entorn.

## Tall i decisions

- Main verificat: 907d07c1ca3dad0d71f5679bde8fe27ccdd70424; PR #927 inicial d'aquest increment: c48f743e53058ccce2048b4323adffd940c00a60. Els 4 fitxers canònics promocionats de worker i lectura conservaven els blobs de main verificats: worker 9ed38792d5c23dbac187b4b8b2e27320b38388e6, test worker 03f2d9deca07fbf6c577fd8d599e437061e2239d, StudentEconomicReadService c259d13227820a5a1c84155697a92080cca059ca, test de lectura fe894b12040b4c76639203d6abe34240f01a6d3b. No se substitueixen per versions anteriors a #994.
- PR #994 (UC-003) consta **FUSIONADA** a main en la revalidació del 17/10; la referència anterior 'worker pendent a #994' és SUPERADA, no significa traça universal. #968 receptor, #929 fraccions, #916 diagnòstic TPV, #908 baixa i #1004 USOC continuen en esborrany o fronts independents; no s'ha modificat el seu codi.
- Consultats AGENTS.md, registre i protocol de decisions, documentació i dossiers #927. Cap nova política fiscal, bancària, comercial ni d'accés queda aprovada. Append-only continua essent metadada d'acció, no liquidació ni pagament.

## Implementació de la traça de worker

Nou sif/src/Service/RedsysWorkerPaymentAuditTrail.php, connectat a sif/src/Service/RedsysCallbackWorker.php (promoció adaptada del worker ja integrat a main). El constructor per defecte injecta el writer canònic; el CLI existent que instancia RedsysCallbackWorker queda connectat **sense editar el script reservat a #976**.

| Punt | Registre i garantia |
| --- | --- |
| CLAIM confirmat / abans de processador | REQUESTED independent. Requereix UUID_JOB, DS_ORDER alfanumèric, ATTEMPTS positiu, absència de transacció activa. Sense INSERT acreditat no s'invoca el processador: es prova reprogramar només la cua +5 minuts, i es propaga l'error. Si aquesta reprogramació falla, la recuperació de claim caducat continua sota UC-003. |
| Identitat | REQUEST_ID UUID nou per intent; CORRELATION_ID = REDSYS:SHA256(DS_ORDER), compartible amb el callback autoritzat; CAUSATION_ID terminal = UUID_EVENT de REQUESTED; changeset acotat a UUID_JOB, intent, digest i contracte REQUEST_CAUSE_V1. Actor de procés establert al servidor. Cap DS_ORDER cru, firma o payload bancari. |
| Worker PROCESSED | Després de processador, ACK i alliberament del lock, registra REDSYS_WORKER_RESULT/SUCCEEDED i vincula UUID_PAYMENT només si té forma de UUID. És èxit de cua/worker, no certificació bancària, PDF o AEAT. |
| Worker RETRY / INCIDENT | Terminal REDSYS_WORKER_RESULT/PARTIAL amb queue_outcome tipificat, sense UUID_PAYMENT suposat. No afirma rollback de diners ni declara que el processador mai no hagi compromès una fase. |
| Excepció del processador/fencing/release | Millor esforç: terminal PARTIAL / queue_outcome UNKNOWN si no queda transacció oberta. Si l'auditoria també falla, es preserva l'error original i resta REQUESTED orfe per diagnòstic. |
| Falla l'auditoria terminal després d'ACK | L'escriptura és fora del catch de negoci RETRY/INCIDENT: es propaga l'error, **sense** tornar a executar CHARGE ni reclassificar una cua ja compromesa. La cronologia queda pendent de conciliació manual read-only. |

El servei no engloba tota la saga en una sola transacció i no modifica InvoiceService, PaymentService, queue repository, lock, fencing, classificadors o triggers. La capa del worker conserva les garanties i millores integrades via #994. Els seus resultats postcommit i la persistència física requereixen verificació d'entorn.

## Lectura UC-042 com a productor UC-086

Adaptat sif/src/Service/StudentEconomicReadService.php de main (sense canviar el model ni les projeccions FULL/MINIMAL): l'auditoria de la consulta autoritzada ara escriu SEARCH encara sense pagaments, preserva els VIEW individuals, i afegeix VIEW_ALLOCATIONS només per UUID_PAYMENT amb assignacions realment retornades i presents al conjunt de pagaments autoritzats. Els tres events són metadades sense imports ni files d'assignació, en la mateixa transacció que l'event SIF del read model. Els false de BEGIN/COMMIT fallen tancats. Les denegacions abans del servei no es presumeixen auditades universalment.

El fitxer de tests d'integració StudentEconomicReadServiceTest.php comprova el recompte de SEARCH i VIEW_ALLOCATIONS a més de VIEW. No altera el resultat econòmic ni el control de rol. Per als casos sense cap pagament/assignació, SEARCH existeix i VIEW_ALLOCATIONS no s'inventa.

## Comparació de procedència

| Font | Classificació |
| --- | --- |
| Worker, tests de worker i read model de main | ADAPTATS selectivament, PENDENTS D'INTEGRACIÓ a #927; preserven #994 i UC-042 ja fusionats. |
| Nou worker trail i runner sense BD | NOUS en #927, PENDENTS D'INTEGRACIÓ. No tenen equivalent adequat a codi-drive/original. |
| PaymentActionGateway/Repository/History i API general | ADAPTATS anteriorment a la mateixa #927, encara no integrats a main. |
| Codi-drive / original d'Intranet: analitzarFitxerTPV, buscarInfomacioPagament, efectuarPagament | Històric de contrast; #916 és propietari del diagnòstic TPV; cerca antiga PENDENT DE DETERMINAR; pagar legacy SUBSTITUÏT/BLOQUEJAT. No promocionar writers vells. |
| Worker CLI process-redsys-callback-queue.php | JA CANÒNIC, sense edició perquè és al front #976. Constructor compatible, però validació del paquet final pendent. |

## Proves, evidència i deutes

- **PASS executat** en PHP 8.4.24 local: 10 escenaris de RedsysWorkerPaymentAuditTrail amb el fitxer exacte del blob Git publicat, UuidGenerator real i fake PDO/writer; 0 FAIL. Dos php -l reals PASS: classe nova i runner nou. Els hashes i la sortida són al manifest adjunt. No és una prova de Redsys bancari, I/O real o InnoDB.
- **NO EXECUTAT**: nova prova de RedsysCallbackWorkerTest.php amb MySQL, les assercions de StudentEconomicReadServiceTest.php, lint remot de les dues classes canòniques adaptades, suite global, HTTP/HMAC, concurrency/crash/COMMIT incert, SMTP, Moodle, PDF, AEAT, CI del HEAD, hosting DEV/PRE/PROD, E2E.
- **Dependències de codi** que continuen: #968 (ingrés extern/quarantena i refusos preautenticació), #929 (C-023-01 requested void sense causalitat individual), #908 (baixes per fase), #1004 (USOC per pagador i resultat), #916 (connexió/fons/CSV TPV final), i la resta de portals/CLI/sync/migració/SEARCH d'APIs no inventariades. S'han de completar en el seu front i provar després la composició amb #927; l'auditoria de worker no els substitueix.
- **Configuració/dades posteriors:** SIF_ENV real; migració prèvia i permisos de payment_action_event/índexs/FK; rols explícits de lectura; compatibilitat de release amb els fitxers nous; inspectar REQUESTED orfes read-only i els fets externs abans d'un reintent. Sense FTP, flags, DDL aplicat, canvi de drets ni operacions bancàries.

**Estat separat:** DOCUMENTAT i CODIFICAT en #927; PROVAT només el nucli del nou trail sense BD; VERIFICACIÓ INTEGRAL i DESPLEGAMENT NO. UC-086 encara NO ACABADA.
