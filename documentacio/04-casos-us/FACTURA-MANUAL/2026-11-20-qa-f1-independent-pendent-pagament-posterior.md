# QA de F1 manual independent pendent i cobrament posterior — PR #1954

Data: 20/11/2026. Entorn previst: DEV amb dades sintètiques. ESTAT: NO EXECUTAT.

Abans de fer proves: backup i preflight read-only de SIF/intra_dev; verificació de migracions, ACL, MySQL8, HMAC, workers PDF/AEAT/SMTP i fiscalitat de l'operació. No activar flags ni retirar 503 sense acceptació.

| Cas | Prova | Resultat esperat |
|---|---|---|
| FM-01 | PREVIEW de servei realitzat, modalitat NONE | Sense F1/CHARGE/AEAT fins a confirmar |
| FM-02 | Data futura, servei no realitzat o motiu absent | 422/409, zero mutacions |
| FM-03 | Primera ISSUE F1 independent NONE | Una F1/A, zero CHARGE, audit/UC069/resguard atòmics |
| FM-04 | Repetició o ACK perdut | Mateix número/UUID, cap nova factura ni resguard |
| FM-05 | PDF READY, resguard i CONTACT/Gestió | PDF privat hash-verified; sense reenviament incert |
| FM-06 | Flags OFF, operació sense auditoria o sense revisió bancària | Bloqueig abans de CHARGE |
| FM-07 | Transferència parcial | Un CHARGE i allocation sobre mateixa F1, saldo pendent exacte |
| FM-08 | Segon pagament amb altra referència pel restant | Segon CHARGE assignat a la mateixa F1, saldo zero |
| FM-09 | Doble clic o replay mateixa comanda | Idempotència: cap cobrament nou |
| FM-10 | Mateixa referència amb banc/import/factura incompatibles | Conflicte; no segona operació |
| FM-11 | Import superior al pendent o F1 rectificada | Rebuig; cap nova factura |
| FM-12 | CURS/PACK/GRUP, TPV o compensació | Circuit especialitzat, sense writer manual independent |
| FM-13 | Dos operadors, una mateixa referència simultània | Una única referència atribuïda i segona operació bloquejada |
| FM-14 | Pèrdua de connexió després de COMMIT | Comanda en conciliació, cap segon CHARGE |
| FM-15 | Dos SEND_OPTIONAL simultanis, CONTACT contra GESTIO, quan PDF READY | Una única elecció opcional per factura, segona rebutjada, resguard obligatori intacte |
| FM-16 | Reintent SEND_OPTIONAL després de perdre l'ACK, mateix destinatari | Mateix missatge de l'outbox reutilitzat, cap duplicat SMTP |
| FM-17 | Reintent amb outbox PENDING/SENDING/SENT/FAILED/CANCELLED | Estat diferenciat, sense presentar SENDING o FAILED com a nou correu encolat; cap SMTP duplicat |
| FM-18 | Alta o edició d'entitat amb NIF minúscul/separadors i correu en majúscules | Després de desar, recarrega DETAIL_ENTITY i mostra exactament les dades fiscals canòniques abans de PREVIEW_SIF |
| FM-19 | COMMIT d'entitat amb ACK o recàrrega perduts | Reintent de la mateixa comanda i payload immutable, recuperació sense crear una altra entitat |
| FM-20 | Intent de canviar d'entitat amb alta/edició incerta | Bloquejat fins a conciliar la comanda pendent, sense substituir l'identificador original |
| FM-21 | Recàrrega després de COMMIT d'entitat, resposta perduda | CURRENT_ENTITY consulta l'auditoria de l'operador, recupera exactament l'ID i revisió originals |
| FM-22 | Recàrrega després de DISPATCHED sense auditoria acreditada | Bloqueig de nova alta i d'emissió; només consulta d'estat, sense repetició d'una comanda de payload perdut |
| FM-23 | Sessió d'un altre operador intenta recuperar l'operació | No retorna la comanda ni dades de la fitxa; no autoritza cap escriptura |
| FM-24 | L'entitat ha canviat després de la revisió guardada en auditoria | Rebuig i revisió humana; no sobreescriu ni genera una nova F1 |
| FM-25 | Alta d'entitat en estat DISPATCHED després de més de 2 hores | La sessió autenticada continua permetent conciliar la comanda original, sense convertir l'absència temporal d'ACK en una nova alta |
| FM-26 | Emissió de F1 en estat DISPATCHED després de més de 2 hores | CURRENT_ISSUE conserva la referència per consultar STATUS; no emet una altra F1 per caducitat |
| FM-27 | CURRENT_ENTITY inicial retorna error HTTP o revisió conflictiva | Pantalla bloquejada, sense nova alta ni PREVIEW_SIF fins a conciliar |
| FM-28 | Clic a Continuar mentre CURRENT_ENTITY inicial encara està en curs | No avança cap a l'emissió abans d'obtenir NONE o un resultat verificat de l'auditoria |
| FM-29 | Cobrament signat cap a F1 manual independent amb allocations com a objecte JSON associatiu | El guard SIF inspecciona la factura sota FOR UPDATE i rebutja el bypass encara que el validador genèric accepti l'estructura |
| FM-30 | Factura independent pagada amb referència BBVA/Caixa de 120 caràcters | Referència bancària única vàlida, sense inventar provider_ref PSP de 80 caràcters; PaymentPayloadValidator accepta CHARGE |
| FM-31 | Emissió F1 independent pagada amb banc BBVA/Caixa | payment_transaction.BANK_NAME conserva banc revisat i mateixa referència que auditoria; altres famílies mantenen hash inicial intacte |
| FM-32 | Resguard d'una F1 pagada amb banc, referència o estat del CHARGE diferents de l'auditoria | Worker rebutja el correu i exigeix revisió; mai presenta com a transferència confirmada un moviment discrepant |

Executar en un checkout verificat: php -l dels fitxers nous, php sif/tests/manual-workspace-boundary-pure.php, php sif/tests/manual-independent-pending-payment-scope-no-db.php, php intranet/tests/manual-invoice-draft-preview-no-db.php, php intranet/tests/manual-invoice-entity-and-journal-pure.php, php intranet/tests/manual-invoice-entity-session-journal-pure.php, node intranet/tests/manual-invoice-mail-workspace.test.cjs.

NO-GO fins a proves reals en MySQL/HTTP/SMTP/PDF, verificació del camp bank_reviewed de l'actor i eliminació controlada del hard-503 UC002 només en una acceptació específica.


## Preflight de Comvive (previ a QA real)

Executable privat (sense arguments): sif/scripts/cron/factures-manuals-preflight.php. Resultat al fitxer privat manual-invoice-preflight-last.json, amb nom llegible factures-manuals-preflight-last.json quan el cron estigui correctament registrat. No és una migració ni una prova HTTP o SMTP. READY_FOR_TEST_ONLY no significa operativa habilitada; safe_to_deploy=false sempre. Intranet té runtime/flags independents, que el preflight PAY no pot validar.

**Estat actual:** script versionat, encara NO executat. No programar-lo recurrentment sense necessitat; és una comprovació manual per preparar la QA. Cap DDL/flag/FTP enviat en aquest treball.


## Enduriment de contractes fiscals i QA PHP pura — 20/11/2026

S'han revisat els camps contra l'esquema del SIF, no només la previsualització HTML: la taula factura_linia té CONCEPTE VARCHAR(180) i DETALL TEXT. L'emissor independent ara valida el concepte màxim de 180 i persisteix el detall a la columna separada; les UI/preview segueixen el mateix límit. El formulari de dades fiscals limita l'adreça a 150, com la classe de manteniment d'entitats; el builder SIF també impedeix gravar en factura una adreça legacy de més de 180 caràcters. Aquesta validació s'executa abans del número fiscal.

Data fiscal d'una F1 independent: si el servei ja s'ha prestat, la seva data real confirmada; si encara no s'ha prestat però existeix una transferència declarada, s'utilitza el dia del moviment bancari declarat per a la previsualització d'avançament, **que només pot emetre's després de comprovació humana del rebut**. La previsualització no acredita que el banc l'hagi confirmat. No s'accepta una data de servei prestada quan la casella de servei realitzat és falsa, ni una F1 pendent sense servei realitzat. Els règims fiscals no educatius segueixen amb flags OFF i PENDENT VALIDACIÓ FISCAL.

La política del SIF per a F1 independent pendent és ManualIndependentPendingInvoiceIssuePolicy. Comprova el rol HMAC, l'origen INDEPENDENT, servei prestat, data, cap INSCRIPCIO i cap bloc payment **abans** de preparar el flag server-owned emesa_abans_cobrament. La política genèrica InternalInvoiceIssuePayloadPolicy conserva la barrera d'UC004 per a dades del client; no s'ha eliminat ni rebaixat.

**QA pura en hosting:** s'ha afegit sif/scripts/cron/factures-manuals-qa-pura.php al manifest PAY. Es llança manualment sense arguments en SIF_ENV=development i executa cinc grups d'assercions PHP amb classes SIF reals i PDO fals. No requereix sif/tests/ en el desplegament, no obre connexió SQL ni envia SMTP, ni emet factures. Report privat: MANUAL_INVOICE_PURE_QA / manual-invoice-pure-qa-last.json. El resultat correcte només acredita aquests contractes purs; safe_to_deploy sempre false. No s'ha executat al hosting ni s'ha programat com a cron recurrent. Proves natives d'Intranet i SQL/HTTP/PDF/AEAT/SMTP encara obligatòries.

**Evidència actual:** 20 invariants addicionals d'integritat i desplegament passats en JS V8, no són resultats natius PHP. El 503 d'UC002 i UC004 i tots els flags fiscals/SMTP continuen sense modificar.


## 20/11/2026 · Continuació de control fiscal, auditoria de correus i QA realista

**Motiu i descripció AEAT:** el motiu obligatori, limitat a 80 caràcters i contrastat al SIF, es congela també com a operation_description. Així, una factura amb 30 conceptes no genera una DescripcionOperacion AEAT concatenada que excedeixi el màxim de 500 caràcters. ManualIndependentPendingInvoiceIssuePolicy comprova que el motiu fiscal sigui exactament el que va confirmar l'operador; no s'accepta una descripció substituïda a posteriori.

**Auditoria i destinataris:** el compositor del resguard verifica tant la vinculació entre la factura i l'auditoria d'emissió com la coincidència entre l'actor emisor guardat a factura.CREATED_BY i el camp ACTOR_ID de l'auditoria de la F1 pagada o pendent. L'actor HMAC no pot superar els 80 bytes abans de la previsualització fiscal, evitant truncaments a la columna CREATED_BY.

**QA pura PHP sense dades econòmiques:** s'han afegit casos no-DB per construir el payload SIF complet amb una entitat/responsable simulats, 30 línies i detall separat, i verificar la descripció fiscal i l'avançament. El cron privat factures-manuals-qa-pura.php executa set grups de comprovacions, incloent TOKEN_PARSE de 11 fitxers PHP desplegats. Les fallades produeixen només un codi QA_* de l'etapa fallida al heartbeat privat; errors PHP fatals no es registren com a èxit en aquests crons. Els tests del directori sif/tests continuen per a checkout, mentre el cron és autocontingut per a Comvive.

**Preflight de configuració:** la comprovació read-only verifica ara les columnes emprades en F1, factura_linia, notification_outbox, payment_transaction, claims, evidències UC069 i la custòdia privada del document PDF, a més de manifest/flags/entorns. Una configuració documental incorrecta retorna REVIEW_REQUIRED, mai un fals READY_FOR_TEST_ONLY. No comprova el runtime separat de la Intranet.

**Provat només en inspecció de font**: 18 invariants de la versió actual PASS en motor V8, a més de verificació local de compatibilitat del doble PDOStatement amb PHP 8.4; no són execució dels fitxers PHP complets de GitHub. Encara cal executar cron QA i preflight al hosting o en checkout, proves MySQL8, HTTP, AEAT i SMTP. **No s'ha fet desplegament, migració, cap factura ni cobrament**. Els flags i els hard-503 segueixen OFF.


## 21/11/2026 · Selecció exclusiva del correu addicional

- La decisió posterior a la F1 és una sola elecció: responsable fiscal (CONTACT), gestio@prisma.cat (GESTIO) o cap còpia addicional. El resguard obligatori a resguard.gestio@formacio.prisma.cat no canvia.
- L'API SIF serialitza les peticions SEND_OPTIONAL amb bloqueig FOR UPDATE sobre la F1, comprova qualsevol elecció ja encolada i impedeix canviar el destinatari amb una altra clau d'idempotència. El mateix destinatari conserva la reutilització idempotent existent; una altra selecció dóna conflicte, sense duplicar correus.
- QA pura versionada: acceptació sense selecció prèvia, reús de GESTIO i rebutjos de destí diferent o files duplicades. Proves natives PHP, MySQL8 i concurrència encara NO EXECUTADES. Flags OFF, 503 i NO-GO vigents.

## 21/11/2026 · Resultat real del correu opcional

- SEND_OPTIONAL conserva idempotència i retorna QUEUED_OR_REUSED només quan el registre és PENDING; SENDING es comunica com DELIVERY_UNCERTAIN, SENT com ACCEPTED_BY_SMTP (acceptació del servidor, no prova de lliurament) i FAILED/CANCELLED o estats desconeguts com DELIVERY_REQUIRES_REVIEW.
- Intranet mostra aquests resultats separats sense reencolar automàticament ni afirmar que l'alumne o el responsable hagi rebut el missatge. QA pura comprova el mapping, però els tests natius/SMTP i l'escenari de pèrdua d'ACK queden pendents de DEV.

## 22/11/2026 · Relectura canònica d'entitats i recuperació d'ACK

- El formulari de la Intranet recarrega `DETAIL_ENTITY` després de `CREATE_ENTITY` o `UPDATE_ENTITY` i compara `entity_id` i `revision` amb l'ACK de desament. Només llavors actualitza tots els camps (incloent NIF i contacte normalitzats) i retira la reserva de comanda.
- El payload de desament queda congelat fins a confirmar-ne el reread; un timeout o error de lectura conserva el mateix `command_id` i les dades originals per a un reintent idempotent. Es bloqueja començar una altra entitat mentre hi hagi una operació incerta.
- QA PHP pura ampliada amb exemples de NIF i correu normalitzats; QA Node afegeix invariants de l'ordre reintent→relectura→neteja. Les proves HTTP/MySQL i de concurrència real continuen pendents; no s'ha fet cap alta, factura ni cobrament en entorns reals.

## 22/11/2026 · Recuperació de l'alta d'entitat després de recarregar

- La sessió privada de la Intranet conserva només `command_id`, `actor`, SHA-256 del payload original, estat i, un cop confirmat, ID/revisió. No desa DNI/NIF, adreces ni correus; no s'afegeix informació fiscal a `localStorage` ni `sessionStorage`.
- Abans de `CREATE_ENTITY`/`UPDATE_ENTITY`, el servidor reserva la comanda contra la sessió; al COMMIT confirmat marca el resultat. Una petició `CURRENT_ENTITY` comprova sota l'actor autoritzat l'auditoria immutable a `intra_manual_invoice_entity_audit` i l'estat actual de la fitxa. No fa cap escriptura ni repeteix una alta.
- Si l'auditoria no existeix o no es pot verificar, es comunica `ENTITY_OUTCOME_UNCERTAIN`; no s'interpreta com a «no s'ha creat» i no s'emet una comanda nova. La UI mostra «Comprovar l'última alta/edició», bloqueja el pas cap al SIF i la substitució d'entitat fins a la conciliació.
- El mateix navegador, mentre conserva el payload original en memòria, pot reintentar la **mateixa** comanda idempotent. Després de recarregar, no recrea el payload a partir dels camps; només pot recuperar l'auditoria o requerir intervenció humana.
- Tests de PHP pur versionats a `intranet/tests/manual-invoice-entity-session-journal-pure.php`; invariants Node afegits per comprovar les fronteres. **No executats encara contra el checkout ni Comvive**. QA HTTP/MySQL8 i proves de pèrdua d'ACK continuen pendents.
- **NO-GO**: cap activació de flags, cap migració, cap desplegament ni integració a `main`.

## 22/11/2026 · Conservació dels resultats incerts més enllà del TTL

- S'ha ajustat la sessió de factures i entitats perquè una comanda **DISPATCHED** no es consideri resolta ni desaparegui del procés de conciliació únicament per haver superat les dues hores. La sessió i l'ACL de la Intranet segueixen sent obligatòries, i cap nova comanda s'autoritza si l'anterior és incerta.
- Les comandes **COMPLETED** sí que actualitzen l'instant de resolució i poden deixar de mostrar-se després del TTL ordinari. No s'eliminen registres fiscals ni d'auditoria en cap cas.
- Verificació local reproduïble: s'han copiat la classe `ManualInvoiceEntitySessionJournal.php` i el seu test pur exactament des dels objectes GitHub (hash Git idèntic a `bb7ed6af...` i `ca205557...`), i s'ha executat `php -l` en tots dos i el test natiu amb **PHP 8.4.24: PASS**. Aquest PASS només cobreix la sessió pura, sense BD ni HTTP; les altres suites i el cron Comvive segueixen sense executar-se.
- El nou test de la sessió fiscal `ManualInvoiceIssueSessionJournal` per emissió incerta > TTL està versionat però pendent de prova PHP nativa.
- La matriu d'acceptació té 26 casos. Cap flag, DDL, FTP, cron o sistema d'emissió real no s'ha activat.

## 22/11/2026 · Bloqueig conservador en iniciar el formulari

- L'estat de recuperació d'entitats comença bloquejat fins que `CURRENT_ENTITY` retorna `NONE` sense incidència o una entitat comprovada contra la seva revisió. Una fallada de xarxa, un 409 o un resultat de lectura conflictiu mantenen el bloqueig i mostren el botó de conciliació.
- La resposta `NONE` només allibera el bloqueig inicial si encara no s'ha observat cap operació incerta en aquella pàgina; no s'utilitza com a prova posterior per descartar una comanda prèviament pendent.
- Test PHP natiu local addicional amb el fitxer fiscal exacte de GitHub `ManualInvoiceIssueSessionJournal.php` (Git SHA `1814dcc0...`): `php -l` correcte i comprovació de `DISPATCHED` de més de dues hores, `statusAllowed` i `markCompleted`: **PASS amb PHP 8.4.24**. No implica funcionament HTTP/SIF real ni autoritza desplegament.
- Matriu ara de 28 casos. Flags i barreres 503 inalterats; tests de MySQL8, PHP de serveis complets, PDF/AEAT/SMTP, concurrència i recuperació remota encara pendents.

## 23/11/2026 · Enduriment de la barrera de cobrament per arrays associatius

- S'ha detectat una divergència de contracte: `PaymentPayloadValidator` admet `allocations` associatiu, mentre `ManualIndependentPendingPaymentScope::assertNoBypass` retornava sense comprovar cap factura si el valor no complia `array_is_list()`. Un consumidor intern HMAC podia enviar l'objecte JSON amb una factura independent i ometre la barrera específica.
- La barrera SIF ara inspecciona les factures objectiu encara que l'array sigui associatiu i, si es tracta de la família manual independent, en rebutja l'estructura fins i tot amb els altres flags del pilot autoritzats. Manté el comportament del validador genèric per a altres fluxos, sense canviar els seus hashes ni donar accés al cobrament.
- Regressió afegida a `sif/tests/manual-independent-pending-payment-bypass-no-db.php` i al llançador Comvive de QA pura. **Aquests tests estan versionats però encara no executats en un checkout SIF complet ni a Comvive; cal evidència de concurrència real i MySQL8.**
- Tots els flags continuen OFF i UC002 manté el 503; no hi ha nous cobraments, DDL o deploy.

## 23/11/2026 · Contracte del rebut inicial d'una F1 independent pagada

- L'emissor independent deixava duplicada la referència bancària de 120 caràcters com a `provider_ref`, camp de proveïdor PSP limitat a 80. S'elimina l'alias incorrecte: el `PaymentRepository` ja disposa de claim idempotent `BANK_REFERENCE` (i `BANK_REF` històric) per la referència real.
- `InvoiceService::buildInitialPaymentPayload` trasllada ara el banc BBVA/Caixa al camp `bank` **només** per la nova família inequívoca `INTRANET|INDEPENDENT|UUID` amb origen `MANUAL`; així s'enregistra `BANK_NAME` en el CHARGE inicial. Els contractes de CURS/PACK/GRUP i els seus hashes no es modifiquen.
- Nova prova PHP pura, sense BD, sobre constructor, referència de 120 caràcters, `PaymentPayloadValidator` i derivació d'InvoiceService via reflexió. Versionada i pendent d'execució en un checkout complet, MySQL8 i HTTP; no s'han creat cobraments.

## 23/11/2026 · Reconciliació del resguard contra el CHARGE bancari

- El compositor del resguard de F1 manual pagada compara ara `payment_transaction.BANK_NAME` i `REFERENCIA_BANCARIA` amb la declaració humana immutable de `manual_invoice_independent_bank_audit`, a més d'exigir CHARGE de tipus TRANSFERENCIA, origen INTRANET, estat CONFIRMED, import i assignació coincidents. Abans només comprovava import i assignació.
- El preflight read-only confirma també la columna `SOURCE_CHANNEL` del moviment. Es prepara la regressió estàtica i el cas FM-32; la verificació amb MySQL/worker SMTP real continua pendent.
