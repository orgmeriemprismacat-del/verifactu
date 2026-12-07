# UC-088 — Worker monoreceptor: rebuig explícit de declaracions multireceptor (16/10/2026)

**Main revisat i base d'aquest lot:** `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. **Abast:** només el worker compartit PACK/GRUP sota gate DEV/TEST i la detecció explícita de declaracions plurals; cap cobrament, factura, migració, flag o operació d'entorn nova. **UC-088 global: PARCIAL / NO-GO multireceptor.**

## Decisió aplicable i propietat dels fronts

- La responsable **ha aprovat funcionalment** un cobrament de 200 € amb factures separades de 100 € per dos receptors, dues assignacions econòmiques i **un sol CHARGE**. La decisió és a [PR #961](https://github.com/orgmeriemprismacat-del/verifactu/pull/961) (encara branca, no main). No es confon aquesta aprovació amb validació fiscal ni suport runtime. Com s'ha d'obtenir i confirmar la identitat fiscal individual **segueix PENDENT DE DECISIÓ DE PRODUCTE**; el requisit d'agrupabilitat legal és **PENDENT VALIDACIÓ FISCAL**.
- Les decisions de cobertura [DEC-FRAC-2026-10-11-01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md) i [DEC-INT-PACK-GRUP-2026-10-12-01](../../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md) prevalen sobre l'antiga regla de factura única general, **SUPERADA PER** aquest contracte. No s'atura la factura compartida legítima d'un receptor.
- [PR #806](https://github.com/orgmeriemprismacat-del/verifactu/pull/806) ja ha fusionat el planificador i lector bloquejat de PACK multireceptor: **només fan preview / comprovacions**, no emeten N F1 ni un CHARGE. [PR #856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856) continua en draft per al consentiment/guard SIF i no és substituïda per aquest canvi. [PR #932](https://github.com/orgmeriemprismacat-del/verifactu/pull/932) conserva dossier i runner de regressió, sense tocar-los. [Issue #778](https://github.com/orgmeriemprismacat-del/verifactu/issues/778) descriu la confirmació fiscal completa per inscripció.
- [PR #835](https://github.com/orgmeriemprismacat-del/verifactu/pull/835) i [PR #838](https://github.com/orgmeriemprismacat-del/verifactu/pull/838) figuren **fusionades** al tall de GitHub; no presentar-les com a treball pendent de merge. No equival a prova d'entorn.
- Descompte d'amics [#948](https://github.com/orgmeriemprismacat-del/verifactu/pull/948) **APARCAT**; venda de llibres/SL **històrica, no activa**. No són recorreguts que activi o modifiqui aquest lot.

## Defecte preventiu i solució

`SharedReceiptWorkerBridge::settle()` ja llegia l'intent congelat de Redsys i n'extreia un únic `confirmed_billing` abans de delegar a `InvoiceService::settleSharedConfirmedReceipt()`, una via amb com a màxim una factura F1 nova per rebut i el destinatari únic. Una futura declaració plural afegida al snapshot, si no fos verificada per controls superiors, es podria ignorar en aquest punt.

**Canvi d'aquest lot:**
1. `sif/src/Service/SharedSingleRecipientWorkerBoundary.php`: política pura `assertSupported(snapshot, SOURCE_TYPE)`, només PACK/GRUP, detecta camps explícits de receptors plurals al snapshot, dins `confirmed_*_scope` i als `items`. En aquests casos llança conflicte 409 abans d'emetre o cobrar. Entrada malformada: 422. **No** infereix qui és receptor a partir de l'alumne o del pagador.
2. `sif/src/Service/SharedReceiptWorkerBridge.php`: invoca la política després de llegir el snapshot SIF i **abans** de copiar `confirmed_billing` o cridar l'emissor/cobrador compartit; manté els gates ja existents de DEV/TEST.
3. `sif/tests/run-uc088-worker-single-recipient-boundary-no-db.php`: 23 casos purs; PACK/GRUP actuals d'un destinatari són compatibles, camps plurals explícits es rebutgen, variacions en scope/ítems no fan bypass i camps malformats retornen 422. CI focal de tres PHP.

**Límit explícit:** aquest guard no pot certificar que una inscripció té un receptor fiscal diferent si cap font autoritativa no ho expressa, ni pot suplir `PackMultiRecipientFrozenRecipientGuard`, ni el lector bloquejat SIF, ni executar N F1/1 CHARGE. És defensa en profunditat temporal per evitar que un productor futur de mapes fiscals sigui silenciosament interpretat com a monoreceptor; **no és activació del multireceptor**. Per implementar la ruta aprovada cal un executor transaccional específic que substitueixi aquest bloqueig sota una decisió/versionament pròpia i proves de rollback/replay.

## Recorregut d'error i recuperació

`validated Redsys notification → intent SIF/DS_ORDER → snapshot congelat → guard de receptors → settleSharedConfirmedReceipt → factura/CHARGE/assignacions → outbox/projecció`. Un mapa plural detectat abans del settlement genera **409/REVIEW**: no canvia la notificació ni el rebut bancari real ja confirmat, i el sistema haurà de gestionar incidència/reconciliació sense segon CHARGE, segona notificació econòmica o factura d'un únic receptor inventat. Aquesta PR **no modifica** el tractament general d'incidències del worker ni el seu ACK; s'ha de verificar el comportament de cua quan s'executin proves MySQL/worker.

Per a la ruta futura: estats d'errors abans de commit → rollback fiscal i econòmic; errors postcommit WEB/PDF/QR/AEAT/SMTP → reintent de la projecció/artefacte, no nova emissió. Aquí és **contracte pendent**, no E2E executat.

## Evidència, proves i pendents

- **PASS LOCAL aïllat PHP 8.4.24:** lint de la classe nova i del runner, 23/23 casos PASS contra la nova classe i un doble local de `SifException` amb codis 409/422 idèntics als del repo. Aquest test aïllat no és l'execució amb tot el checkout.
- **NO EXECUTAT inicialment:** `php -l` del fitxer `SharedReceiptWorkerBridge.php` complet després de la modificació; runner sobre el checkout complet amb l'autoload i excepció real del repositori; MySQL, dues sessions, Redsys, fiscal_queue, XML, PDF/QR, SMTP, HTTP, PRE/PROD. Executar l'Action del SHA publicat i registrar si arrenca passos; `failure` sense runner és infraestructura, no FAIL PHP.
- **Futur test d'entorn obligatori:** dos receptors fiscals legítims de PACK, intent confirmat/replay, cobrament de 200 €, 2 F1 de 100 € i un CHARGE amb dues assignacions, concurrència/fallada de segona F1 (rollback) i cap duplicat, idempotència, visibilitat de factures, coherència `SIF.fact_rels`/outbox/`WEB.fact_rels`, fiscalitat i notificacions.
- **Sense merge/desplegament/FTP/migracions/flags**. Revisió de fitxers d'altres fronts: **NO** s'han modificat els 10 fitxers reservats a #856, ni els 3 de #932. No declarar UC-088 acabada.

**Estat:** DOCUMENTAT i IMPLEMENTAT només en la branca d'aquesta PR; proves pures locals aïllades PASS, suite integrada i entorns NO EXECUTAT; DESPLEGAT NO.


## Primera execució de CI publicada

Workflow **UC-088 fail-closed shared worker**, run [#38834342198](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38834342198), job `uc088-worker-guard` **116759964075**: `conclusion=failure`, **`runner_id=0`** i **`steps=[]`** (16/10/2026 01:17:51–01:17:52 UTC). És **FAIL d'infraestructura / NO EXECUTAT de les ordres PHP**. No atribuir a la classe un FAIL funcional ni un PASS integrat. Es preserva el PASS local de 23 proves pures aïllades, amb SHA de blobs idèntics al repositori, independent de CI. Quan hi hagi runner, executar `php -l` dels tres PHP i el runner sobre el checkout complet.


## Continuació del mateix lot: un rebut ja cobert per diverses factures

**Defecte independent constatat al main** (`SharedReceiptWorkerBridge`, blob `2d6581202830ef60042a9deab9b46256796f6463`): quan `settleSharedConfirmedReceipt()` retorna dues o més `invoice_allocations` (p. ex. 100 € + 100 € sobre dues F1 ja emeses, o F1 anterior + nova), el bridge escollia només `invoice_allocations[0]` —o només `new_invoice_uuid`— per a `uuid_factura`, `num_visible` i `status`. El ledger tenia N assignacions, però el resultat visible no declarava la resta de documents. Aquest és un defecte de **projecció**, no una segona emissió fiscal.

**Correcció publicada:**
- `sif/src/Service/SharedReceiptFiscalDocuments.php`: política pura que reconcilia els cèntims de totes les assignacions amb el rebut confirmat; rebutja UUID repetits, imports no exactes, factures absents/no `ISSUED`, `new_invoice_uuid` fora de les assignacions i desquadraments. Retorna `fiscal_documents` (cada UUID, número visible, import assignat i estats individuals), `fiscal_document_count` i `fiscal_document_scope = SINGLE|MULTIPLE`.
- `SharedReceiptWorkerBridge` llegeix **totes** les factures SIF de les assignacions i invoca la política després del commit del settlement. El `UUID_PAYMENT` i les assignacions continuen sent l'autoritat econòmica, no els camps de presentació.
- `uuid_factura` i `num_visible` **es conserven només com a ancoratge escalar de compatibilitat del worker/cua**. Si hi ha una F1 nova, l'ancoratge és aquesta; si no, és la primera factura ja assignada, tal com feia el bridge. **Quan `fiscal_document_scope=MULTIPLE`, l'ancoratge NO representa totes les factures, ni autoritza enviar-ne la informació a tercers**: els consumidors de UI/notificacions han d'usar `fiscal_documents` o el ledger SIF. No presentar-lo com a factura única.

**Dependència de codi real que impedeix eliminar aquest ancoratge en aquest lot:** `RedsysCallbackWorker::assertCompletedResult`, `RedsysWorkerResultClassifier::classify` i `RedsysCallbackQueueRepository::markProcessed` exigeixen encara `uuid_factura` escalar juntament amb `uuid_payment`, i el darrer el projecta a `redsys_callback_queue.UUID_FACTURA`. Retirar-lo en aquest lot causaria un **INCIDENT després d'un settlement SIF que ja hagués fet commit** i podria deixar la cua sense PROCESSED. La retirada definitiva d'aquesta convenció requereix un canvi coordinat d'esquema de resultat, cua/consumidors i proves de replay; **no s'ha fet ni s'ha disfressat de completitud**.

**Exemples funcionals coberts per la projecció:** una factura de 200 €, dues factures ja emeses de 100 € + 100 €, rebut mixt amb F1 existent i una F1 nova. **No cobreix** crear N F1 noves per receptors diferents amb un CHARGE: el bloqueig multireceptor anterior es manté.

**Proves executades en aïllament:** PHP 8.4.24 `php -l` del mateix blob de la nova classe `SharedReceiptFiscalDocuments` (SHA Git **`00735f67104080ee12e4c2b0538046aa6edbb438`**) **PASS**, i **21/21 comprovacions locals PASS** sobre aquest blob, amb fonts de `SifException` originals i helper DecimalAmount local equivalent. S'han comprovat 1 F1, 2 F1, ruta mixta, ancoratge de compatibilitat, cèntims exactes, imports falsificats, duplicats, F1 no emesa/absent, AEAT faltant i UUID erroni. La bateria local ha reproduït els escenaris del runner publicat, però **no equival a executar aquest runner amb l'autoload ni tot el checkout privat de GitHub**. `php -l` del `SharedReceiptWorkerBridge` complet, proves natives de worker/queue, MySQL/Redsys i E2E **NO EXECUTAT**; comprovar els jobs de CI per HEAD abans de reportar nous PASS.

**Evidència / limitació operativa:** com que la projecció es valida **després** de l'operació fiscal, qualsevol inconsistència indica incidència postcommit que requereix replay/conciliació; aquesta PR no prova una reparació d'entorn. El guard multireceptor previ no s'ha relaxat. Sense canviar `RedsysCallbackQueueRepository`, `RedsysCallbackWorker`, `RedsysWorkerResultClassifier`, migracions, original, codi-drive ni secrets.


### CI del segon delta i estat definitiu d'aquesta publicació

HEAD de la PR #962 `1244b585945b12e105ac42551610284575b3f4c2` a l'hora de l'execució; workflow [#38835622232](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38835622232), job **116763978265**, conclusió `failure`, `runner_id=0`, `steps=[]` (16/10/2026 01:31:56–01:31:58 UTC). **FAIL d'infraestructura / NO EXECUTAT del runner PHP**. Conservar separats el PASS local aïllat (classe i 21 casos) i el NO EXECUTAT de sintaxi del bridge complet, els runners del repositori i les proves d'entorn. El contingut de la PR i aquesta nota tenen un HEAD posterior al run: cal consultar el SHA de qualsevol nou resultat de CI; no traslladar-hi un PASS anterior com si fos del nou commit.


## Reconciliació posterior: estat terminal del worker vs estats fiscals

**Defecte funcional reproduït (16/10/2026, abans del canvi):** `RedsysWorkerResultClassifier::classify()` (main, blob `925dee3e61c29d1b0be06280ae6da338add6d783`) llegeix `$result['status']` com a cadena `PROCESSED|RETRY|INCIDENT`. El procés real `sif/scripts/process-redsys-callback-queue.php` l'invoca després del worker. Però el `SharedReceiptWorkerBridge` antic i la primera versió de `SharedReceiptFiscalDocuments::project()` omplien `status` amb una **matriu** de `invoice/payment/aeat`. El contrast PHP amb la classe original de GitHub va reproduir `Array to string conversion` i `UnexpectedValueException: Unexpected Redsys worker result status`. Això pot fer fallar la classificació **després del commit fiscal** encara que el cobrament sigui real; no és prova que s'hagi duplicat diners, però sí un defecte del contracte de resultat.

**Correcció sense tocar el front UC-003:** a `SharedReceiptFiscalDocuments::project()`, `status='PROCESSED'` passa a ser **només el terminal del worker**. Per a una sola F1, `fiscal_status` conserva el mapa d'estats; per a N factures el mapa global desapareix i cada `fiscal_documents[]` conserva `status.invoice/payment/aeat`. `uuid_factura` i `num_visible` continuen com a **ancoratge de compatibilitat de la cua**, no com a declaració de factura única. Un `INCIDENT/RETRY` continua gestionat pel worker quan es produeix una excepció posterior. No s'han modificat `RedsysWorkerResultClassifier`, `RedsysCallbackWorker`, `RedsysCallbackQueueRepository` ni scripts de Redsys.

**Evidències executades localment en PHP 8.4.24, sense MySQL:**
- `SharedSingleRecipientWorkerBoundary` blob `9bf79b82509a9b90c4a197288946e04593359bdd` i runner blob `0ce791f4089917ad3a9d1e71953d5351c0093fbe`: **33/33 PASS**; s'han afegit casos dels camps plurals explícits dins `confirmed_*_scope` i `items[].inscription`. **SUPERADA PER aquesta ampliació** l'evidència inicial de només 23 casos (històric conservat).
- `SharedReceiptFiscalDocuments` blob `e8e17768d123a72cb5da23ad9b0eb6661197b75a` amb `SifException` i `RedsysWorkerResultClassifier` originals de main (blobs `666b776e`, `925dee3e`) i helper `DecimalAmount` de comportament equivalent: **9/9 PASS** del runner `run-uc088-worker-result-classifier-no-db.php`, blob `5bac6159d28484e1fee2967fdd9ca5b685634e28`. Cobreix 1 F1, 2 F1 emeses/1 CHARGE, mixte, `PROCESSED/RETRY/INCIDENT`, UUIDs i visibilitat de `fiscal_status`.
- **21/21 PASS** del comprovador local de projecció que acompanya la revisió (fitxer de validació local no publicat com a runner canònic). La versió publicable del runner `run-uc088-shared-fiscal-documents-no-db.php` ha estat ajustada al nou contracte, però **NO s'ha executat aquest runner exacte en un checkout complet**.
- `php -l` **PASS** sobre guard, classe de projecció, classificador original i els dos runners executats localment. **NO EXECUTAT**: lint del bridge complet en checkout GitHub, worker/cua amb les dependències reals, MySQL amb dues sessions, Redsys sandbox, PDF/QR, AEAT, HTTP/SMTP i PRE/PROD.

**Regla de recuperació:** una excepció postcommit requereix reconsulta/idempotència i conciliació, mai inventar una altra F1 o un segon CHARGE. En resultat MULTIPLE, el número visible de l'ancoratge **no** és l'únic document; el frontend, correus i panell han de llegir `fiscal_documents[]` o el ledger, amb permisos propis. **No és una implementació de N F1 noves per receptors diferents.** Aquest executor continua sense acreditar, la decisió de confirmació fiscal per inscripció continua pendent i la PR #856 continua reservada.


## Continuació 16/10 — Validació de N factures dins del COMMIT SIF

**Risc constatat al tall `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`:** la projecció de N factures de `SharedReceiptWorkerBridge` (versió anterior d'aquesta PR) consultava i validava les `invoice_allocations` **després de retornar** `InvoiceService::settleSharedConfirmedReceipt`, per tant **després del COMMIT**. Si faltava una factura, el rebut es desquadrava o una fila fiscal no estava en estat `ISSUED`, el worker podia generar una incidència quan la transacció fiscal/econòmica ja havia quedat confirmada. Recuperar aquest rebut exigeix replay del resultat legítim, mai emetre/cobrar de nou.

**Correcció implementada a la mateixa PR #962:**

- Nova classe `sif/src/Service/SharedReceiptFiscalDocumentReader.php`: `projectLocked(PDO $db, array $settled, string $receiptAmount)` exigeix `inTransaction()`, rellegeix amb `SELECT ... FROM factura WHERE UUID_FACTURA = ? FOR UPDATE` **cada factura assignada** i delega les invariants d'UUID, `ISSUED`, números visibles, cèntims i cardinalitat a `SharedReceiptFiscalDocuments::project()`. No escriu ni factura ni pagaments.
- `SharedReceiptWorkerBridge::settle()` passa un callback **`$validateBeforeCommit`** a `InvoiceService::settleSharedConfirmedReceipt`. El callback valida el resultat fiscal sota els locks i la transacció originals **abans** de cridar el callback d'outbox existent. Així, un error dels documents o de l'outbox fa rollback del mateix settlement, subjecte a les comprovacions reals pendents.
- El wrapper no altera el settlement/pagament ni introdueix una segona transacció. En callback absent (GRUP en aquesta branca), retorna `[]` internament i després retira el camp placeholder `notification_outbox`; quan hi ha callback PACK, en preserva el resultat original. Llegeix una sola vegada cada UUID i reutilitza després del commit els camps de presentació ja validats, sense una segona consulta no bloquejada.
- Es mantenen la compatibilitat amb `RedsysCallbackWorker`, `status='PROCESSED'`, `uuid_factura` com a **ancoratge de la cua** i `fiscal_documents[]` com a representació real de totes les factures d'un rebut. No habilita cap executor de N F1 noves per receptors diferents.
- Nou `sif/tests/run-uc088-fiscal-document-reader-no-db.php`, amb doble de PDO sense connexió externa, cobreix dos documents d'un rebut, lectura `FOR UPDATE`, precondició de transacció, una factura, document absent/no emès, cèntims desquadrats, duplicats i UUID invàlid; workflow de la PR ampliat.

**Proves realment fetes en aquesta continuació:** `php -l` **PASS** amb PHP 8.4.24 de la classe nova exactament igual al blob GitHub `8d9536a8868a76844280c96f61b2b575a4967783`. **PASS de 9 comprovacions locals amb PDO simulat** sobre aquest blob i la classe `SharedReceiptFiscalDocuments` publicada (4 invariants en cas vàlid + 5 errors esperats). Els casos executats localment són equivalents i més reduïts que el runner publicat. **NO EXECUTAT:** runner de GitHub complet, `php -l` del bridge complet, prova real de rollback i dues sessions MySQL, callback de Redsys, PDF/QR, AEAT, HTTP/SMTP, PRE/PROD. Comprovar cada CI per SHA i exigir que s'assigni runner abans d'atribuir resultat funcional.

**Límit de causalitat:** aquest canvi fa fallar abans del COMMIT **els errors de validació de documents que detecti el callback**, però no pot evitar una fallada de xarxa/projecció WEB o de la cua que es produeixi després del commit, ni certifica l'atomicitat MySQL fins a una prova real. Les incidències postcommit han de recuperar el mateix `DS_ORDER/UUID_PAYMENT` per idempotència. Cap migració, flag, FTP, correu o desplegament autoritzats.


### Reexecució local consolidada (16/10/2026)

S'ha reexecutat en PHP 8.4.24 el conjunt aïllat muntat a partir dels blobs publicats a GitHub, sense connexions de xarxa o BD:
- `php -l` **PASS**: `SharedSingleRecipientWorkerBoundary.php` (blob `9bf79b82509a9b90c4a197288946e04593359bdd`), `SharedReceiptFiscalDocuments.php` (blob `e8e17768d123a72cb5da23ad9b0eb6661197b75a`), `SharedReceiptFiscalDocumentReader.php` (blob `8d9536a8868a76844280c96f61b2b575a4967783`), classificador Redsys original `925dee3e61c29d1b0be06280ae6da338add6d783` i els runners locals emprats.
- `run-uc088-worker-single-recipient-boundary-no-db.php` **33 PASS / 0 FAIL** sobre la font original de guard.
- `run-uc088-worker-result-classifier-no-db.php` **9 PASS / 0 FAIL**, amb classificador Redsys original.
- `uc088-fiscal-documents-local-check.php` **21 PASS / 0 FAIL** (comprovacions locals equivalents al contracte del projector).
- `uc088-fiscal-reader-local-check.php` **9 comprovacions PASS** (4 assertions del cas vàlid amb dues F1 sota `FOR UPDATE` simulat + 5 escenaris de rebuig); el runner publicat `run-uc088-fiscal-document-reader-no-db.php` té 10 casos definits i **encara no s'ha executat exactament en checkout complet**.

**Qualificació:** les comprovacions anteriors són unitàries i simulacions de PDO, no validació de locks reals, atomicitat/rollback MySQL, `RedsysCallbackWorker` complet, outbox/AEAT, o d'un checkout íntegre. No es canvien els estats `NO EXECUTAT` d'aquests nivells.
