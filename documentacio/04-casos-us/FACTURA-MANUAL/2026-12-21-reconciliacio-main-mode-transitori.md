# Reconciliació de la PR #1954 amb main — 21/12/2026

**Encàrrec explícit de Meriem:** reconciliar la #1954 amb el main actual i continuar la implementació en mode transitori. No implica aprovació fiscal ni activació de Passar pagaments, de Factura abans de pagar, flags, AEAT, SMTP o desplegament.

- Main de referència: `5f778a38d5c65d3c91083eb7c7ab9a515e831b9d`.
- Cap de la #1954 abans de la reconciliació: `4072291908e92182f1cbaef6b674aa405d54a104`.
- Ancestre comú: `e0661eba2bfef8b84e77edb0cc04094f9c8f807c`. 126 commits propis, 1.589 commits de main no incorporats.
- 63 paths de la PR contrastats amb les tres versions. Els 11 fitxers modificats per ambdues branques s'han resolt per fusió de tres vies. No s'ha copiat una instantània antiga de main ni s'han alterat altres apartats.

## Resolució
- Intranet: preservar els portals de recompte d'alumnes, Duplicats, Curs superat/no superat i Informes Educació, permisos, rutes i mode d'entorn actuals. Paràmetres nomenats per a les dues pantalles que abans col·lidien posicionalment. Assets de factura manual amb hash de cache.
- PAY: preservar tots els elements del manifest vigent i els scopes REGAL i rebut de pagament; afegir els dos templates de factura manual només al worker específic amb els seus gates. Incloure el read model del cobrament existent al manifest. No es modifica l'autoritat de PaymentService ni es crea un escriptor alternatiu.
- Registre de decisions: conservar les entrades de main i les de #1954, inclosa DEC-INTRA-FACTURA-MANUAL-2026-12-21-02.

## Evidència
- PASS: `node --check` dels dos JS i `node intranet/tests/manual-invoice-mail-workspace.test.cjs` contra la combinació de fitxers, amb les quatre dependències no modificades recuperades del main de referència.
- PASS: JSON del manifest, tots els elements originals de `sifFiles`, `webFiles`, `webRuntimeFiles` conservats i sense duplicats; cap marcador de conflicte.
- No s'ha executat PHP/MySQL/HTTP: runtime PHP no disponible. Revisió PHP i proves E2E obligatòries abans d'activar. La reconciliació és en branca, no merge a main ni deploy.
- Continuen desactivats els flags de la plantilla privada; UC002 i UC004 mantenen els 503. La maqueta V9 és una simulació, no evidència de flux real.

## Continuació funcional
Ordenar el treball sobre el main reconciliat: editor de línies/DETALL i descomptes, selector de destinatari abans d'emetre, contracte de PDF, cerca d'operació i recepció autoritativa del cobrament (inclòs TPV), imputació a factura prèvia, circuits vinculats i rectificatius, idempotència i recuperació. Els rebuts no conciliats no són diners disponibles; no es dedueix disponibilitat per diferència ni es generen saldos en transitori. La qualificació fiscal d'operacions excepcionals continua pendent de validació fiscal.

## Increment posterior: línies de factura independent

- Línies numerades, conceptes i descomptes diferenciats, detall multilínia desplegable. La línia de descompte té import introduït positiu i total fiscal negatiu; es conserva el total brut i el descompte en camps separats.
- Validació tant a INTRANET com al constructor canònic SIF; descompte independent només contra base de formació exempta E1, sense inferir la imputació de descomptes subjectes a IVA ni alterar els emissors CURS/PACK/GRUP. Es bloqueja descompte igual o superior a la base elegible.
- PDF canònic de factura independent: concepte i detall separats al model, presents en la mateixa cel·la amb salts de línia escapats. No es reescriu cap PDF ja custodiat.
- Regressions Node de contracte i sintaxi executades correctament. Regessions PHP de càlcul, validació i multilínia afegides però no executades (PHP CLI no disponible en l'entorn).
- Encara no completats: origen acadèmic canònic, conciliació de pagaments existents/parcials i TPV, destinatari previ i previsualització de correu, rectificatives i recuperació integral. No es modifica l'activació ni el desplegament.

## Increment posterior: destinatari del correu i confirmació

- Cinquè pas d'emissió precedit del pas 4 Correu. Selecció explícita CONTACT o GESTIO; mostra de l'adreça i cos del missatge, número encara desconegut i PDF definitiu pendent. Còpia interna fixa i separada a resguard.gestio@formacio.prisma.cat.
- SIF lliga la destinació al fingerprint confirmat. El registre del correu principal reutilitza la plantilla/outbox de la còpia opcional antiga, però la decisió per noves factures és prèvia i obligatòria. Les dues notificacions es registren dins el commit; cap SMTP directe. UC049 revalida el destinatari després del commit, i el worker espera el document custodiat. La recuperació no sol·licita un nou destinatari; la consulta retorna l'estat de la cua.
- S'ha corregit la prevalidació UC049 del camí antic, que exigia autocommit. El camí antic només queda disponible per recuperar operacions amb elecció diferida, amb bloqueig de doble destinació.
- S'elimina la casella bancària separada; la confirmació final continua acreditant explícitament la comprovació humana del cobrament declarat i no es presenta com a verificació del banc. No s'activen flags existents. No es canvien les polítiques de data d'operació ni classificació fiscal sense una font autoritativa alternativa.
- Regressió estàtica Node i comprovació sintàctica JS PASS. Proves PHP de destinació, fingerprints i validació preparades però no executades (PHP CLI/MySQL no disponibles).

## Increment posterior: resultat, recuperació i entrada de rectificativa

- Resultat emès: acció Veure factura (enllaç canònic UC007), Descarregar PDF (UC080 autenticat, només identificador de document PDF READY/ARCHIVED, sense exposar camins privats), Consultar factures. UC080 conserva la pròpia ACL, la integritat i auditoria documental i els seus flags; un estat READY no concedeix descàrrega per si sol.
- La consulta inicial CURRENT_ISSUE és ara fail-closed: un error no permet continuar fins que es torni a comprovar. Una comanda enviada manté el bloqueig i es consulta per la seva referència original. No es resol encara la recuperació entre sessions/dispositius de totes les modalitats.
- S'afegeix la tria inicial positiva/rectificativa. La rectificativa canvia la cerca a número de factura, DNI/NIF o factura relacionada i obre la consulta canònica UC007/UC005 amb els permisos vigents. És una entrada al circuit existent, no la implementació de l'emissor rectificatiu dins del nou assistent. No es canvien flags ni s'activen escriptors.
- Proves estàtiques Node i sintaxi JS PASS. Pendent validació PHP, MySQL i navegació real DEV. Pendent especialment la cerca positiva d'inscripcions amb criteris de persona/escola/IDPAG/telèfon, fonts de preus i packs/grups, registre TPV, assignació a pagaments existents/parcials i rectificació integrada.

## Increment posterior: reconciliació actualitzada i cerca positiva d'inscripcions

- Main de referència actualitzat: `37ff8ad54985e042bbfa4382d40e2923cf73e9e3`. Reconciliació de 40 commits de main sobre #1954 a `ef2bf3add4a65c992b4761d3f7c029058b276556`. Conservats els 66 paths de la PR, inclosos inventari, decisions, rutes i capçalera d'Intranet (noves entrades de cursos). Sense merge a main ni deploy.
- Separació explícita positiva vinculada, independent i rectificativa. La positiva vinculada comença per Nom / Cognoms / DNI o NIE / Escola o entitat / IDPAG / Telèfon. Escola consulta el CIF a INTRANET abans de filtrar WEB; DNI utilitza també els àlies d'identitat acadèmica vigents. Cerca parametritzada, limitada i autenticada amb la mateixa ACL/CSRF del workspace.
- Un CURS o una unitat comercial PACK/GRUP per selecció, mai una llista arbitrària de participants. Candidats amb pendent positiu segons la projecció WEB original A_PAGAR/PAGAMENT; consulta de la família completa amb l'evidència SIF de parentiu, validació de col·lisions i responsable, relectura completa, comprovació de la petjada i selecció efímera lligada a l'actor. Si hi ha conflicte no es mostren els altres membres. Les substitucions per canvi de curs i les col·lisions d'IDPAG necessiten resoldre's amb el motor econòmic vigent.
- Preu net, cobrat i pendent visibles; preu original i descompte al detall, encara sense font original reconciliada (no s'inventa el preu amb la tarifa actual). Pendent amb fons #fde6e7 / vora #e5b7c2 / text #353232. Icona d'informació independent a la dreta; detall per inscripció amb dates i accés a Consulta informació de l'alumne. Referència de factura WEB és un avís, no cobertura fiscal confirmada.
- Proves PASS: PHP 8.5.13 WASM sense BD `intranet/tests/manual-invoice-enrollment-search-no-db.php` (sis criteris, grup complet, pack, responsable ambigu, IDPAG compartit, canvis d'import, actor i token incorrectes, cerca substituïda, pagat/major import); lint PHP dels quatre fitxers; Node sintaxi i `manual-invoice-enrollment-search.test.cjs` i regressió `manual-invoice-mail-workspace.test.cjs`. Aquestes proves no substitueixen SQL real, HMAC, HTTP, DEV/PRE o prova de pagament.
- **Límit:** aquest increment implementa lectura i selecció server-side, no l'emissor o registre de cobrament vinculats. No habilita cap escriptura, no prova que la diferència aritmètica sigui disponibilitat de fons ni infereix cobertura fiscal. Les línies econòmiques originals, cobrament existent/parcial i TPV (inclòs rebut ja cobrat no facturat), assimilació a factura prèvia, canvi de receptor, rectificatives i recuperació integral continuen pendents d'integració canònica. Els flags i els 503 es conserven. No es modifica l'AEAT.

## Increment posterior: relacions fiscals visibles i abast econòmic
- Abans de retornar candidats o revalidar-ne la selecció es comprova el permís econòmic FULL amb el lector canònic de mètodes de cobrament (batx server-side d'IDs de WEB). El resultat d'aquest lector només prova el permís i evidència positiva de mètode: no reconcilia ni concedeix disponibilitat. Per als grups i packs també es conserva l'evidència específica del parentiu.
- Un cop seleccionat l'àmbit, el backend consulta UC007 per INSCRIPCIO i ENROLLMENT, en blocs d'un màxim de 200 IDs server-side. Mostra números de factura visibles, estat i estat de cobrament, distingeix rectificatives i factures emeses abans de cobrar i enllaça a UC007. Duplicitats es col·lapsen; discrepàncies entre consultes, permisos denegats o respostes invàlides bloquegen la mostra. Es revalida la selecció després de les lectures externes.
- L'absència de relacions trobades **no** confirma absència de factures: UC007 cerca sobre fact_rels i la família rectificativa, i filtra per visibilitat. Poden existir relacions només a factura_linia, històriques o no visibles. No s'autoritza cap F1, cobrament o assignació a partir d'aquest resultat. Queda pendent la resolució econòmica i fiscal autoritativa transversal.
- PASS PHP 8.5.13 WASM sense BD: `manual-invoice-enrollment-search-no-db.php` ampliat amb FULL denegat, `manual-invoice-related-invoices-no-db.php` (duplicats, àlies, absència, truncament, canvi d'estat, permís i batx limitat), lint dels fitxers PHP nous/modificats; Node sintaxi i regressions estàtiques. HTTP/BD DEV no verificat.

## Increment posterior: preus originals i composició de la compra

- Reconciliació addicional amb main `701b6d852db3ebe11b0cf8d8933207684e347827`, commit de fusió `facc9a1143449f219dd687c57dfad3cdea822f01`: preservades les 22 modificacions del main (incloses les tanques compartides de projecció/devolucions), registre de decisions i inventari reconciliats sense conflictes. No fusionat a main.
- DEC-INTRA-FACTURA-MANUAL-2026-12-21-02 / FAC-036: nou lector de preus originals SIF, acció HMAC privada `manual_invoice_original_pricing` al mateix endpoint d'economia DEV i ACL FULL. Només rep ID d'inscripció seleccionat server-side; resol físicament la família completa, rebutja IDPAG compartits/membres canviats, revalida l'evidència #2031 i contrasta el preu net per membre. No retorna dades personals de les fonts ni acredita un cobrament o cobertura fiscal.
- CURS: reutilització del lector canònic de snapshots promocionals/temporals/compostos i d'afiliació USOC. Les banderes lectores vigents es conserven, les promocions no disponibles donen REVIEW. La línia CURS_PAYMENT representa l'import del rebut, **no** el preu original. No es reconstrueixen preus amb la tarifa actual ni es pressuposa descompte zero. USOC finançat té circuit separat.
- PACK: reutilització de `LegacyPackSnapshotRepository::loadCommercialByIdpag` amb validació addicional d'imports exactes originals, marcadors repetits, ordinals complets, ID PACK, inscripcions i net. GRUP: `Uc091FrozenGroupQuoteReader::readCommercial` exigeix la transacció WEB RR i el pressupost acceptat; no es calcula amb el catàleg vigent. Quan existeix família comercial canònica, també es contrasten les línies i imports totals SIF amb WEB; qualsevol discrepància torna REVIEW.
- La Intranet valida de nou el conjunt i el total abans de mesclar el resultat amb l'àmbit de sessió, i revalida la selecció després de les lectures externes. Detall de preu original i descompte per inscripció; proposta numerada dels conceptes originals (sense nom de l'alumne), un descompte negatiu agregat per PACK/GRUP, components promocionals separats en CURS. Es mostra explícitament la composició de la compra completa, **no** l'import a emetre en una nova fracció. Les compres sense snapshot, antigues o modificades romanen en revisió, sense imports inventats.
- Afegits al manifest PAY el nou lector i el lector existent de parentiu que no hi figurava; cap escriptor o activació nova. PASS: `sif/tests/manual-invoice-original-pricing-no-db.php` en PHP 8.5 WASM (PACK, CURS compost, GRUP, exactitud, discrepàncies, resposta obsoleta i agrupació de descomptes), regressió `intranet/tests/manual-invoice-enrollment-search-no-db.php`, lint PHP modificat i Node estàtic/sintàctic. Pendent validar SQL real, flags lectors, HMAC, web RR, entorn DEV i recorregut d'emissió. No es modifiquen BD, SMTP, AEAT ni 503 d'UC002/004/023.

## Increment posterior: cerca original de rectificativa dins l'assistent

- DEC-INTRA-FACTURA-MANUAL-2026-12-21-02 / FAC-008: la tria de factura rectificativa fa una cerca real de factures UC007 dins la mateixa pantalla per num_visible, billing_nif o factura_relacionada (ID històric). Entrada estricta i límit de 50 resultats; resposta mínima lligada a l'ACL existent. Truncaments, errors i absència es mostren sense inventar dades; respostes obsoletes no es renderitzen.
- Mostra número, tipus, data, import si visible, estats, referència de rectificació anterior i factura abans de cobrament. L'accés per UUID obre la consulta canònica existent en una altra pestanya; UC005 conserva la decisió de classificació, elegibilitat, motiu, import i emissió. No es pot convertir una selecció en una nova F1, ni assumir que una factura R o RECTIFIED sigui elegible. No es crea un escriptor alternatiu ni s'altera el circuit vigent.
- PASS PHP 8.5 WASM sense BD `intranet/tests/manual-invoice-rectification-search-no-db.php` (tres criteris, identificador exacte, projecció mínima, duplicat, paginació, ACL), lint PHP, Node sintaxi i les regressions `manual-invoice-mail-workspace.test.cjs` i `manual-invoice-enrollment-search.test.cjs`. Pendent validació real a DEV i integració completa de rectificatives (UC005/1989), classificació I/S i canvi de receptor #1967. No s'activen flags ni es desplega.

- Revisió final de dependències del manifest PAY: també cal incloure `EnrollmentDirectChargeMethodReader.php`, ja existent a main però absent del manifest, perquè l'ACL econòmica FULL de la cerca manual no falli per dependència absent. Regressió estàtica del manifest i cerca PASS; no acredita l'FTP ni l'existència de les taules al hosting.


## Increment posterior: simulació del cobrament vinculat i proposta fiscal

- Reconciliat main `5db10a512eba430ceeaaecd2ebfaa75c943cd223` (23 paths, incloses tanques d'escriptors WEB/PAY i projeccions legacy) a `601d8db41690f5a7b45acdb898c2dcb538abde1a`. No merge a main.
- Només després de seleccionar una compra completa CURS/PACK/GRUP es presenta Situació del cobrament: pendent, pagament existent, transferència efectuada (banc, data, import, referència), TPV (DS_ORDER). Canviar situació, cerca o inscripció anul·la la proposta anterior; cap forma de pagament quan no es registra cobrament. El resultat ha de dir explícitament simulació.
- Acció nova `PREVIEW_LINKED_SETTLEMENT` lligada a la selecció temporal, actor, CSRF, relectura WEB i ACL FULL del SIF; `manual_linked_settlement_preview` a l'endpoint econòmic intern DEV signat. Es contrasta l'àmbit complet, IDPAG, import net i pagat entre connexions. Les consultes SIF són RR read-only, sense COMMIT d'operació fiscal o econòmica.
- Fonts positives: fact_rels (inclosos alias i IDPAG), factura_linia, claims UC004, coverage CURS, operacions comercials i enllaços a línies fiscals. Es rebutgen rectificacions, imports inconsistents, orígens aliens, referències històriques sense conciliació, fons que no són EXTERNAL_ALLOCATION, pagaments no confirmats, no CHARGE o que no quadren amb la imputació fiscal i el pagat WEB per membre. Una absència observada no és una garantia d'absència fiscal universal.
- Un rebut existent es cerca per referència, DS_ORDER, provider_ref o UUID mitjançant PaymentRepository; comprova la totalitat del rebut i atribució exclusiva a la compra (no NIF del receptor ni IDPAG per si sol). Amb assignació total no genera segona F1; amb assignació parcial o nul·la mostra conciliació necessària i sempre disponibilitat autoritzada 0,00. Un rebut ambigu/no acreditat no es transforma en un nou CHARGE. TPV sense CHARGE acreditat requereix circuit de reconciliació Redsys.
- Per a transferències declarades, quan quadra l'observació, reutilitza ConfirmedReceiptInvoiceRoutingPolicy per calcular la part d'assignació a factures existents i el descobert a facturar, incloses fraccions posteriors. No retorna claus d'emissió ni autorització de cobrament. PACK/GRUP amb múltiples factures mantenen l'ordre del propietari shared i necessiten el seu planificador canònic; no se'ls aplica ordre fiscal genèric. Per a factures abans de cobrar, sense pagament, només proposta UC004 (la fiscalitat/data i el receptor es confirmen al propietari).
- Aquest increment implementa el càlcul i la simulació, **no** el commit UC002/004/023, la materialització del TPV ni l'assignació de rebuts no conciliats. UC023 FirstManualSettlementDispatcher requereix revisió bancària durable, aprovació fiscal congelada i gates específics; UC002 requereix validació del scope bloquejat i atribució de fons. No fer bypass per l'emissor independent. Cap saldo, cap activació, cap escriptura de diners, cap canvi als 503, cap desplegament.
- PASS PHP 8.5 WASM sense BD: manual-linked-settlement-policy-no-db.php (pendent, primera fracció, successives, factura prèvia, repartiment de fracció, excés, ambigüitat, rebuts existents totals/parcials/sense assignació, TPV, shared, validació exacta i zero autoritat). Lint dels sis PHP nous/modificats; Node sintaxi i manual-linked-settlement-boundary.test.cjs, manual-invoice-enrollment-search.test.cjs, manual-invoice-mail-workspace.test.cjs PASS. SQL RR/MySQL8, HMAC, HTTP, pagaments Redsys i cobraments bancaris DEV no executats: no és GO d'emissió.

- Ampliació de la proposta shared: en comptes de bloquejar totes les compres amb diverses factures pendents, es reutilitza `ManualSharedReceiptPreviewService` per acreditar línies i ordre d'inscripció, inclosa la titularitat dels lots del seu circuit. S'hi contrasta cada línia amb la compra completa i es quadren tots els pendents per factura. La política només usa ordre fiscal per validar el límit global; la imputació proposada shared segueix les línies pendents canòniques (també quan estan intercalades entre factures). Un marcador històric WEB es pot reconciliar si hi ha una única relació SIF exacta inscripció + factura relacionada dins l'àmbit; en qualsevol altre cas continua en revisió. Regressió pura d'ordre compartit intercalat PASS. Cap escriptura ni canvi de gates.

## Increment posterior: execució efectiva candidata de transferència UC002 sobre F1 prèvia

- Nou bridge `ManualLinkedCollectionCommand`: només CURS individual, F1/A emesa abans de cobrar, claim UC004 únic, una línia INSCRIPCIO amb net igual al contracte, sense rectificacions, transferència BBVA/Caixa, import totalment assignable a la F1 existent. També admet cobrament parcial o posterior si tota la història és CHARGE ordinari + assignació completa + lot EXTERNAL_ALLOCATION, quadrada amb el pagat WEB. Les factures amb línies de descompte sense origen ordinari continuen en revisió; no es relaxa el guard UC002.
- Candidate generat al SIF a partir del snapshot revalidat, enviat exclusivament al servidor INTRA. La pantalla rep només UUID de comanda; reserva efímera lligada a l'actor, selecció i sessió. Confirmació explícita de la transferència rebuda (sense casella separada). DISPATCHED es persisteix abans de l'HTTP, es retira el payload bancari de la sessió i no es pot reenviar. Es reusa exactament l'endpoint signat UC002 `/api/payments/register.php`, no es crea un altre escriptor.
- Mateix PaymentActionGateway/UC086, PaymentService::registerPaymentInTransaction, OrderedEnrollmentPaymentPlan, PaymentEnrollmentFundAllocationService i projecció/notificació postcommit UC002. El marker manual exigeix DEV/sif_dev/web_dev, ACL FULL i rol de cobrament, tres flags SIF (manual, ordinary core i fence #1986), i INTRA flag independent. Es revalida el candidat després de REQUESTED i, sota la transacció, FLOW abans de F1, pending projection i propietari SIF.CURS, claim UC004, orígens i imports, recepció no duplicada, historial i atribució. Relectura WEB abans del commit. No es pot convertir un rebut existent en un altre CHARGE ni convertir una factura vinculada en independent. No es creen F1 ni se seqüencia fiscalment aquest cobrament.
- Evidència durable UC086 amb actor, comanda, inscripció, IDPAG, F1, import, mètode, banc, data i hash de referència; attestation HUMAN_BANK_RECEIPT_CONFIRMED és declaració humana, **no** signatura bancària. STATUS / RECENT (mateix HMAC, actor exacte i accés econòmic/operatiu) contrasten terminal SUCCEEDED amb payment_transaction, única assignació i lot originals. Mostra número, import, estat de cobrament i accés a factura original; estats postcommit només si ACK concordant, en recuperació es deriva al propietari canònic de projecció/comunicació. Sense ACK no es reintenta. Una única parella REQUESTED/REJECTED inequívoca sense CHARGE permet retirar la reserva per revisar, mai reenviar aquella comanda. FAILED, absència d'evidència, múltiples intents o incoherència romanen incerts. Es recuperen darreres 20 comandes de l'actor també entre sessions.
- PASS: lint PHP 8.5 WASM dels 8 fitxers, proves pures `manual-linked-collection-command-no-db.php` i `manual-linked-collection-session-no-db.php`, Node sintaxi, regressions de cerca, cobrament simulat, mail i frontera d'execució. Afegides dependències existents del fence al manifest. Cap MySQL/HTTP real ni prova concurrent. La relectura WEB no constitueix lock distribuït; activar exigeix verificació de l'exclusió dels escriptors legacy i del fence transversal, amb les proves DEV. **NO-GO**: flags OFF en templates, sense DDL, deploy o escriptures reals. UC002/004/023 i Passar pagaments mantenen els 503 originals. Pendents execució de nova F1 UC023 (aprovació fiscal i revisió durable), UC004 sense cobrament, shared/multiF1, TPV, recepció existent no assignada, descomptes amb origen especial, correu fiscal i recuperació postcommit automatitzada.

## Increment UC023: comanda terminal encarada a emissió atòmica + transferència

- Nou `ManualWorkspaceUc023Command`: primera fracció o pagament complet de CURS individual, saldo WEB pagat zero, sense F1/claim/CHARGE/lot anterior ni intent TPV existent, amb operació CURS_PAYMENT congelada inequívoca. Reutilitza `Uc023FiscalApprovalProposal`, `ManualFirstFractionFiscalDraftBuilder` (base + descomptes per línies i fracció proporcional), `Uc023FiscalApprovalRecorder`, `ManualBankHumanReviewActionGateway` i `Uc023FirstManualSettlementDispatcher`. No hi ha escriptor fiscal/econòmic alternatiu. La finestra de factura vinculada incorpora la proposta de destinatari original, entitat guardada o dades alternatives i una mostra de les línies i el total de la F1. El fingerprint cobreix el scope, transferència, proposta fiscal i draft canònic; només el servidor INTRA rep el payload original. La mostra no és PDF ni és un comprovant real.
- L'execució terminal és una **connexió programada, no alliberada**: la ruta signada UC023 original continua hard-503, i `TERMINAL_RELEASED=false` impedeix generar una comanda real fins i tot si algú activa les variables. Les branches de terminal sota el 503 estan preparades per al futur alliberament revisat; no s'obre cap ruta paral·lela d'emissió. Flags nous SIF/INTRA OFF; target DEV exacte i intersecció de permisos econòmics, emissió, fraccionament, aprovació fiscal i revisió de transferència.
- Diari durable de comanda `UC023_WORKSPACE_COMMAND/DISPATCH/REQUESTED` al sif_audit_event abans de l'aprovació i revisió. FLOW i fence #1986 comproven l'àmbit de la matrícula; no es pot preparar una segona comanda per UUID d'operació o inscripció si hi ha una anterior. L'actor ha de recuperar l'original. Una aprovació fiscal o revisió bancària parcial no constitueixen una factura o cobrament; no es reintenten automàticament. INTRA retira payload sensible de sessió i desa DISPATCHED abans de cridar l'HTTP.
- Guard específic dins l'atomic handoff: FLOW + pending projection + SIF.CURS foreign owner **abans** dels locks de l'aprovació/evidència; comprova de nou operació, aliàlies de rebut, claims, relacions i línies fiscals, pagaments i lots, amb relectura WEB abans del commit. No es pot convertir un rebut registrat en un CHARGE ni una factura prèvia en una F1 nova. L'atomic owner original conserva el seu BEGIN/COMMIT, outbox AEAT/PDF, postcondicions fiscals i econòmiques. No és una transacció distribuïda; queda pendent verificar l'exclusió dels escriptors legacy i la integració amb PAY asíncron.
- STATUS/RECENT (HMAC i actor exacte, també amb flags d'escriptura OFF) recuperen només comandes del nou diari. Contrasten l'auditoria de dispatch, aprovació, revisió i evidència econòmica amb el graf persistent F1, CHARGE, assignació, lot, claim extern, cobertura i ALTA. Una resposta HTTP no acredita un commit. Resultat incert: només consulta/revisió, mai segon enviament. L'ACK postcommit de WEB/UC047/UC058 es projecta únicament si coincideixen els UUID durables; sense ACK queda pendent de verificació. El diari no resol automàticament una preparació interrompuda, ni autoritza una revocació. Es requereix recuperació supervisada i contracte de resolució abans del GO.
- Correcció transversal UC023 human review v1: MySQL JSON pot canviar l'ordre de les claus. Es recalcula el digest amb l'ordre exacte original v1 (sense acceptar camps desconeguts/absents), preservant hashes antics i comprovant canvis d'import o identitat. Inserció, lector d'evidència bloquejat i STATUS comparteixen el mateix digest.
- **Pendent bloquejant**: l'estàndard `CoursePaymentCommercialStager` actual crea PRICE_SNAPSHOT_JSON sense contract_gross/discount/components i TAX_SNAPSHOT_JSON amb `regime`, sense legal_basis ni timing/classification que UC023 exigeix. No se sintetitza un snapshot fiscal ni el preu original amb A_PAGAR o amb una tarifa actual. Cal incorporar un productor autoritatiu de congelació manual (i tractament d'operacions ja intentades via PAY) per a les inscripcions transitories normals que encara no tenen aquests snapshots. No es facturen per aquest camí ara. També queden pendents selecció/contacte i mostra del correu **vinculat UC023**, còpia interna, PDF fidel, reexecució segura de projecció/notificació, fraccions posteriors, conciliació rebuts existents/TPV, UC004 i shared/rectificatives.
- Verificació local: sintaxi PHP 8.5 WASM, proves pures de comanda i sessió, compatibilitat de hash amb ordre JSON diferent i alteració de l'import, Node sintaxi, prova de fronteres UC023 i regressions UC002/cerca/correu. No s'ha executat MySQL8, connexions reals HMAC/HTTP, proves de concurrència, emissió/pagament, SMTP ni desplegament. **NO-GO**, no es canvia mode transitori ni els hard-503.

## Increment UC023: productor del snapshot comercial i fiscal

- `Uc023ManualCommercialSnapshotProducer` recupera una única matrícula CURS individual activa, sense cobraments ni factures anteriors, amb IDPAG, curs, edició, preu contractual net i dates exactes. La proposta tipada s'obté de WEB/SIF, no dels imports bruts/descomptes del navegador. La previsualització no persisteix l'operació ni autoritza el rebut. Reutilitza el snapshot promocional/temporal/compost congelat i el lector d'afiliació USOC (pagament complet); el tipus 0 estàndard només s'admet amb VALID_DESC=1, lectura negativa efectiva del snapshot promocional i qualificació no documental. No es reconstrueix cap tarifa a partir del catàleg actual. Altres classes, imports incoherents, promocions no llegibles, descomptes documentals i USOC finançat queden en revisió amb el propietari especialitzat.
- SIF congela el contracte brut, el descompte, cadascun dels components i el net, i els relaciona amb l'import de la primera fracció confirmada. La clau de l'esdeveniment és exactament la mateixa que UC014 (ID_INSC/IDPAG/PAID_BEFORE:0); no es crea una clau fiscal manual paral·lela. PRICE/TAX snapshot versionats, origen hashed, E1 segons el model fiscal existent i classificació ADVANCE abans del dia d'inici o POST_SERVICE en el circuit ordinari no anticipat. No s'inventa la data d'un servei; la data del rebut declarada s'ha de contrastar amb la revisió bancària durable. La primera fracció exigeix FRACCIONAT autoritzat i el repartiment base/descomptes usa els allocators canònics. La proposta de línies no és una factura ni el PDF definitiu.
- Es descarta qualsevol intent TPV existent, inclosos retirats; no es cancel·len, no es reutilitzen ni es generen intents. Els snapshots antics es mantenen immutables: només els ja complets passen per la ruta prèvia, els incomplets requereixen reconciliació. El stager genèric PAY no accepta l'operació INTRANET i attachIntent exigeix origen WEB.
- L'únic staging nou s'incorpora a la mateixa transacció SIF que la reserva original DISPATCH sota FLOW i el fence de projecció, amb participant i línia comercials, sense CHARGE, F1 ni numeració fiscal. Lectura fresca WEB abans de reservar i abans del commit. El fingerprint cobreix el snapshot i el diari conserva el digest semàntic de les dades immutables; STATUS valida el mateix digest sense consultar dades WEB actuals. L'emissor atòmic exigeix guard de la mateixa proposta, auditoria original, revisió humana durable i data coincident abans de generar la F1. No es pot consumir aquest snapshot des d'una ruta alternativa d'evidència. Cap distribució de saldos ni traspàs de diners.
- Dues banderes noves (READ/WRITE) en 0 a la plantilla DEV, dependències al manifest. El terminal continua hard-503 i TERMINAL_RELEASED=false. La classificació conservadora de preu ordinari, la disponibilitat de snapshots i exclusió efectiva d'escriptors legacy s'han de validar amb dades DEV abans de l'alliberament; la relectura WEB no és lock distribuït.
- PASS: `sif/tests/uc023-manual-commercial-snapshot-no-db.php` (clau única, base/descompte i fracció, promoció combinada, afiliació completa, dates i digest, rebuig de fonts sospitoses); `intranet/tests/manual-workspace-uc023-snapshot-boundary.test.cjs` (fronteres de staging/diari/issuer/PAY/flags). Lint PHP 8.5 WASM de 8 fitxers, proves pures UC023 comanda/sessió i linked settlement; 6 suites Node de fronteres, cerca i correu. No s'ha executat MySQL8 real, HMAC/HTTP, concurs de locks, projecció real, SMTP, PDF ni AEAT.
- Pendent: reconciliació dels snapshots antics incomplets i dels intents TPV, acreditació d'altres descomptes/fonts històriques, primera factura sense cobrament UC004, fraccions posteriors, rebut existent parcial/no assignat, PACK/GRUP, rectificatives, enviament amb destinatari explícit i còpia interna, PDF i recuperació supervisada de preparacions parcialment executades. **NO-GO**: cap deploy, cap canvi d'activació ni merge a main.

## Increment UC023: reconciliació append-only d'origen UC014 i intents TPV retirats

- `Uc023HistoricalCommercialReconciliation` admet exclusivament l'esquema històric exacte CURS_PAYMENT (receipt-net, clau UC014), sense cap pagament/factura/intent actiu, mateixa edició, import, fraccionament i classificació. Contrasta també participant i única línia originals amb el stager, sense reparar ni inserir peces absents. Els snapshots amb camps no previstos, operacions especialitzades, canvis de preu o imports diferents continuen en REVIEW. Les compres amb font de preu original no acreditada no es reconstrueixen.
- No es modifica PRICE_SNAPSHOT_JSON, TAX_SNAPSHOT_JSON ni la identitat històrica WEB. S'afegeix una vista efectiva de price/tax al diari original DISPATCH, amb digest de l'original, de l'evidència dels TPV retirats i del snapshot efectiu. Sota FLOW, l'aprovació fiscal confirma el diari i el guard revalida la mateixa font; el dispatcher i l'emissor consumeixen la vista només amb el productor original. La recuperació contrasta els dos digests abans de donar l'operació per compromesa. No es crea una segona operació comercial ni hi ha una ruta d'emissió alternativa.
- Qualsevol intent previ ha de correspondre a la mateixa operació, matrícula, IDPAG, import, contracte/edició i promoció congelats. La totalitat de les retirades (màxim 20) ha de coincidir amb el registre immutable UC112. Es reutilitza `RedsysPaymentIntentService::assertVerifiedIndividualRetirementStillUnpaid` per revalidar la prova bancària i la custòdia de cues, callbacks i diners, tant la negativa signada com la retirada verificada del circuit canònic. No es retira cap intent des de factura manual: caducat, pendent sense prova, callbacks tardans/contradictoris i proves canviades requereixen reconciliació al seu propietari. Les comprovacions es repeteixen sota transacció abans de l'aprovació i l'emissió, i abans del commit.
- Reserva transversal PAY DEV: sota FLOW es consulta el DISPATCH de la primera factura manual ABANS de l'staging/reutilització i abans de persistir un intent genèric CURS/USOC. La reserva no depèn de flags de la factura manual. Només s'omet quan existeix el graf fiscal/econòmic de la mateixa comanda (F1, CHARGE, assignació, lot, coverage i audit) concordant. Una preparació interrompuda manté el bloqueig i ha de resoldre's per recuperació supervisada; no s'autoritza cap segon cobrament. Altres escriptors WEB/legacy han de validar el fence existent abans de GO. No es promet absència de callbacks tardans després del commit, que continuen al circuit Redsys de revisió.
- Flag addicional SIF_UC023_HISTORICAL_SNAPSHOT_RECONCILIATION_ENABLED=0 i manifest PAY. Hard-503 i TERMINAL_RELEASED=false intactes. L'antic snapshot incomplet que no coincideix amb l'esquema/graph suportat no s'edita ni força.
- PASS: prova PHP pura de la vista històrica i digest (incloent-hi mutacions de preu, identitats, prova TPV incompleta, pendents, duplicats i descomptes incoherents), regressions UC023 de càlcul, comanda/sessió, sintaxi dels nou serveis i set suites Node (inclosa frontera històrica/PAY). Pendent executar MySQL8 real i proves de concurrència/HTTP/locks/retirades amb signatura, especialment commit/ACK i callback tardà. No s'han emès factures, enviat correus ni executat moviments. **NO-GO** de desplegament i activació.

## Increment posterior: resultat durable i PDF de factura vinculada (UC002/UC023)

- Després de verificar el graf econòmic/fiscal de la comanda original, STATUS/RECENT retornen estat de cobrament, metadades del darrer PDF i ID només si READY/ARCHIVED, i estat del **resguard del cobrament** de la mateixa parella F1/CHARGE. `ManualLinkedInvoiceResultReadModel` comprova identitat de factura i pagament, clau canònica de l'outbox UC058, plantilla, versió, tipus de destinatari i correlació. Absència, ambigüitat o error de lectura no converteixen una F1/cobrament compromesos en una operació repetible.
- El resultat de l'assistent vinculat (també les darreres comandes i recuperacions) mostra número, estat de cobrament, enllaç a la consulta fiscal original, estat i botó per descarregar PDF quan estigui disponible i estat durable del resguard. La descàrrega reutilitza UC080 /ajax/alumnes/sifDocument.php amb ACL i custòdia independents, verifica el Content-Type i descarta descàrregues de resultats que ja s'han substituït. SENT significa acceptació del servidor SMTP, no recepció acreditada.
- El resguard UC058 existent, a l'alumne, és diferent del correu específic de factura que ha de permetre escollir destinatari habitual/responsable o Gestió i incloure la còpia interna. No es declara aquest últim enviat si només hi ha resguard. Encara pendent connectar el productor i la previsualització d'aquell correu a UC023, sense duplicar notificacions.
- PASS `sif/tests/manual-linked-invoice-result-no-db.php` (PDF disponible, no disponible, aliè, ID fora de rang, outbox exacte, aliè i duplicat), lint PHP, Node sintaxi, prova estàtica nova de frontera i set regressions UC023/UC002/cerca/correu. No s'ha descarregat cap PDF real ni enviat correu. Cap canvi de gates/503 o desplegament.

## Increment posterior: recuperació supervisada postcommit UC023

- Acció explícita UC023_WORKSPACE_POSTCOMMIT_RECOVERY (HMAC/CSRF, actor original, permisos vigents, target pay-dev) separada de STATUS i de la comanda d'emissió. Només accessible quan STATUS ha acreditat UC023_COMMITTED mitjançant tot el graf durable; recupera original ID_INSC del diari de dispatch, no del navegador. La UI presenta l'acció únicament quan INTRA/SIF l'autoritzen; no torna a enviar el payload fiscal o del cobrament.
- `Uc023FirstManualSettlementDispatcher::continueCommittedReceipt` comparteix la mateixa continuació que l'ACK original, revalida el graf F1/CHARGE/assignació/lot i audit UC023 abans de fer res, i serialitza les continuacions simultànies amb lock de UUID_PAYMENT. Només truca la projecció WEB, el resum UC047 i la cua UC058, amb les seves pròpies banderes i idempotència. El pas de notificació continua exigint ACK de projecció i resum verificats. No invoca issueInvoice/registerPayment ni SMTP; una incidència conserva el resultat compromès i només autoritza nova consulta/recuperació no monetària. No implica resoldre encara un dispatch interromput ABANS del commit.
- SIF_UC023_WORKSPACE_POSTCOMMIT_RECOVERY_ENABLED=0 i INTRA_MANUAL_UC023_POSTCOMMIT_RECOVERY_DEV_ENABLED=0, a més de TERMINAL_RELEASED=false. L'endpoint terminal UC023 continua 503. Reutilització del propietari original; no s'activen flags ni es desplega.
- PASS lint dels cinc fitxers PHP, sintaxi JavaScript, nou test de frontera de recuperació postcommit i vuit regressions Node; proves PHP de comanda i sessió. No s'han executat connexions reals WEB/SIF, lock MySQL concurrent, SMTP, PDF ni AEAT.


## Continuació UC-004 i fraccions posteriors (22/12/2026)

- UC004: ruta de previsualització signada des de la selecció vigent de la
  intranet. Un únic CURS sense cap cobrament, factura, intent TPV ni operació
  comercial prèvia. Recuperació del contracte original i descomptes acreditats;
  destinatari original, entitat guardada o dades alternatives. Construcció del
  payload UC004/UC069 canònic, sense payment, moviment ni data d'operació
  inventada. Línies de preu original i descompte, sense nom de l'alumne al concepte.
  Preparat el consumidor de confirmació de domini amb consentiment/fingerprint
  i callback de comprovació abans del commit; encara sense connexió terminal.
- Fraccions posteriors: previsualització a partir de la primera F1 UC023
  acreditada, inclòs el seu addendum històric quan existeix. Es comproven el
  journal i l'aprovació originals, la primera assignació, el contracte congelat,
  tota la cobertura posterior i les línies acumulades per cèntims. Només s'emet
  proposta de l'import nou, sense tornar a facturar els imports previs.
  Dades fiscals diferents, factures parcialment cobrades, històric no acreditat,
  pack/grup o TPV no resolt no es converteixen en factures noves.
- L'assistent presenta aquests dos recorreguts sota la seva situació de cobrament
  i reutilitza el selector fiscal. Cap dels dos retorna una comanda executable.
- Mantenim el 503 incondicional d'UC069 i UC023, sense canvis de flags ni merge.
  Fraccions posteriors: pendent el staging durable i l'emissor atòmic
  amb prova de tota la cobertura sota FLOW; no es relaxa l'emissor de primera
  fracció per fer passar una segona. UC004: pendent connectar el terminal
  canònic, recuperació idempotent, acceptació MySQL/HTTP i integració de correus.
  Els casos UC004 amb operacions comercials prèvies, PACK/GRUP i altres
  titularitats requereixen reconciliació específica.
- Proves: càlcul pur del preu/descomptes UC004 i 2a/3a fracció, rebuig de
  sobrecobrament, assignació parcial, duplicats i risc de duplicació d'UC004;
  regressions de les rutes manuals existents.

### Productor de nova fracció
La proposta posterior construeix ara el nou esdeveniment comercial UC014
`ID_INSC|IDPAG|PAID_BEFORE:<cèntims>`, amb contracte original, empremta de la
primera operació i cobertura prèvia, classificació fiscal de la nova data
de cobrament i import estrictament nou. No es persisteix ni s'utilitza com
a prova bancària; cal completar la preparació durable, aprovació i handoff
atòmic específic de posteriors abans d'habilitar-ne l'execució.

### Terminal durable de fraccions posteriors i UC004 (2026-12-22)

Aquesta secció substitueix els pendents de connexió terminal descrits més
amunt, exclusivament per al CURS individual acreditat:

- UC023 posterior: reserva persistent de l'ordre signada (UUID, actor,
  empremta fiscal/comercial i referència) abans de l'execució; sota FLOW i
  READ COMMITTED, relectura de la cobertura i bloqueig de l'evidència existent.
  La preparació comercial, l'aprovació fiscal, la revisió humana bancària,
  el CHARGE, les assignacions, el moviment de fons, la F1 i l'outbox de documents
  comparteixen una única transacció SIF. Es conserva el contracte congelat i
  s'exigeix que la diferència de cobertura sigui exactament l'import nou.
  La porta de primera fracció continua rebutjant imports ja coberts.
- UC004: reserva durable pròpia i emissió canònica UC069 amb relectura abans
  del commit, sense CHARGE ni moviment de fons; l'estat verifica la factura,
  la cobertura i l'auditoria, independentment de la generació posterior del PDF.
- INTRANET: la sessió conserva una ordre opaca del tipus correcte; confirmació,
  consulta i recuperació del resultat després d'un ACK perdut. No s'autoritza
  una ordre nova mentre l'anterior sigui incerta; no es reintenta a cegues.
- Sense nova migració: es reutilitzen els journals i les taules canòniques.
  Els controls de disponibilitat, els flags d'exemple a zero, els 503
  incondicionals i les constants de release a false es mantenen. Per tant
  no s'emeten factures, no es registren cobraments ni s'envien correus.
- Revisió i proves locals de contractes, aritmètica, límits d'API/sessió i
  postcondicions estàtiques. Encara cal l'acceptació transaccional sobre MySQL
  amb les migracions reals, concorrència amb la resta d'escriptors, fallades
  injectades, ACK perdut, HTTP/HMAC i projecció WEB/PDF; no equivalen a una
  validació d'execució real.
- Queden fora d'aquest terminal les famílies PACK/GRUP, els històrics TPV
  no conciliats, les cobertures mixtes o rectificades, l'associació efectiva
  d'altres rebuts i els recorreguts de rectificació i comunicació encara no
  acreditats. Es mantenen en revisió, sense habilitar cap circuit alternatiu.

### Cobrament de la F1 UC004 amb descomptes i cobrament de PACK/GRUP ja facturat (2026-12-22)

- La F1 UC004 del workspace manté el producte original i els descomptes
  com a línies independents. L'assignació UC002 i la projecció WEB recuperen
  la capacitat neta de la línia original a partir del snapshot UC069,
  l'auditoria, la cobertura UC004 i el journal de la comanda original.
  No s'atribueix cap cobrament a una línia negativa ni es modifica la
  classificació d'altres factures UC002. Es comprova l'IDPAG i el tipus
  individual `I` només en aquest circuit acreditat.
- PACK/GRUP amb factures existents: el workspace prepara un rebut íntegre
  de la família, amb l'ordre fiscal per inscripció i el document del
  pagador declarat a partir del rebut (hash segons el contracte del
  propietari canònic; no deduït del destinatari de la factura). Només es
  demana quan cal, i no constitueix un certificat de titularitat bancària.
  La comanda signada és opaca al navegador i es reserva a la sessió
  abans d'enviar-la. UC086 conserva REQUESTED i terminal atòmic amb el
  CHARGE, les assignacions i l'evidència dels lots. Es revalida el graf
  complet sota els bloquejos FLOW ordenats, i es bloquegen els intents
  TPV no conciliats. El circuit reusa ManualSharedIntranetReceiptAdapter
  i ManualSharedExistingInvoicePaymentService, incloent banc i actor.
- Recuperació de múltiples factures amb número, import assignat, estat,
  consulta i PDF si està disponible; projecció WEB absoluta del UUID
  original del rebut, sense inventar un DS_ORDER ni tornar a registrar
  diners. ACK separat de projecció després del commit WEB, sense SMTP.
- Constants de release i flags nous OFF; es conserva el bloqueig original.
  Cap emissió nova de PACK/GRUP en aquest terminal, ni DDL, ni desplegament,
  ni escriptures reals. Queden pendents els circuits de nova cobertura
  PACK/GRUP (també mixta), assignació efectiva de cobraments històrics
  no assignats o parcialment assignats, rectificatives/canvi fiscal i
  comunicacions vinculades. Requereix QA MySQL/HTTP i concurrència real
  abans d'obrir qualsevol terminal.

### Rectificació i canvi de destinatari (2026-12-22)

- La cerca UC007 conserva la selecció a la sessió per actor; UC005 recupera
  el context aprovat per UC074 i la seva previsualització canònica. El
  workspace no decideix el tipus fiscal ni accepta un import, fingerprint
  o classificació de rectificació imposat pel navegador.
- La correcció de destinatari reutilitza la regla de proposta UC074 i la
  comprovació de la font original. En mode transitori la proposta només
  retorna una simulació, sense persistir cap aprovació; es conserven els
  permisos i les comprovacions originals, inclosa la disponibilitat de
  la classificació fiscal de la font. Per a altres motius és necessari
  disposar de la classificació aprovada del circuit canònic.
- L'ordre preparada queda vinculada a l'actor, selecció i decisió. Es
  reserva abans de la petició HMAC; en cas d'ACK perdut només es consulta
  la mateixa decisió. El resultat comprova l'auditoria UC005 i la relació
  fiscal original-rectificativa, i presenta número, import i PDF.
  Una rectificació no registra per si mateixa cobrament ni devolució.
- Es manté el tall de font de l'executor workspace i els flags OFF. No
  s'activa AEAT, escriptura fiscal, enviament de correus ni desplegament.
  Els controls de disponibilitat canònics també continuen vigents.
- Proves locals: 14 suites JS de contracte i la prova PHP sense BD de
  selecció, reserva, actor, no-reexecució i recuperació. Cal validar
  en MySQL/HTTP i completar la selecció de dades d'entitats guardades,
  altres motius no aprovats encara i comunicacions del circuit vinculat.

### Pagament existent i retorn a la factura original (2026-12-22)

- El lector SIF agrega el que s'ha assignat per factura únicament després
  d'acreditar IDPAG, correspondència de les línies i atribució total dels
  lots. La Intranet intersecta aquest resultat amb la visibilitat UC007,
  comprova imports i oculta UUID no autoritzats. Es mostren les factures
  exactes i, en un cobrament íntegrament facturat, l'accés directe a la
  cerca de rectificatives pel número original. No es duplica l'alta.
- Es corregeix una regressió d'interfície en què els controls exclusius
  PACK/GRUP es referenciaven també des del formulari UC023/UC004 individual,
  impedint continuar després de la previsualització.
- Proves PHP sense BD de visibilitat parcial, coincidència completa,
  imports incongruents, duplicats i resultat buit; proves JS de contracte.
- Un rebut parcial o sense assignació segueix en revisió, no es presenta
  el romanent com a disponible ni es registra de nou; cal el propietari
  d'assignació fiscal d'un CHARGE històric sense crear-ne un de nou.

### TPV: recuperació de la notificació signada i la cua original (2026-12-22)

- El workspace consulta l'ordre exacta, l'intent congelat, els membres IDPAG,
  la notificació validada i el journal de custòdia de la signatura. No
  considera un DS_ORDER escrit a mà una prova de cobrament. Els intents
  revocats, contradictoris, parcials de receptor o sense evidència es
  mantenen en revisió. No es fabrica una notificació ni un CHARGE.
- Es projecten QUEUED, PROCESSING, RETRY, PROCESSED, INCIDENT i l'absència
  de la tasca original. Només aquesta última és elegible per a la restitució
  de la tasca canònica, sota lock DS_ORDER, FLOW, verificació de titularitat
  del circuit i relectura de l'evidència. El repositori de cua, la seva
  unicitat i l'auditoria comparteixen la transacció. La cua no es reinicia
  si ja existeix; el worker canònic continua sent l'únic executor.
- La restitució té una porta de font OFF i flags SIF/INTRA a zero. Cap
  enviament a la cua, emissió de factura, cobrament o desplegament real.
  Cal QA MySQL amb les notificacions signades, ACK i concurrència.

### Lliurament de factures vinculades i rectificatives (2026-12-22)

- El resultat verificat de la comanda original UC004, UC023, UC002,
  PACK/GRUP ja facturat o rectificativa permet recuperar la mostra del
  correu de factura. Es distingeix aquest lliurament del resguard de
  cobrament de l'alumne. El propietari SIF revalida actor i factura.
- Destinataris: Gestió o la bústia fiscal congelada del destinatari, mai
  una adreça arbitrària del navegador. La còpia a
  resguard.gestio@formacio.prisma.cat és obligatòria. Tots dos avisos
  s'insereixen atòmicament amb idempotència per factura i amb auditoria;
  no es pot canviar el destinatari després de reservar-lo.
- La mateixa plantilla genera previsualització i cos SMTP; la mostra
  definitiva es fa sobre la factura emesa, amb número i imports reals.
  El cron dedicat de factura comprova ALTA, destinataris, reserva i PDF
  privat immutable, manté les garanties d'ACK i no reemet ni recobra.
- Les portes de font i flags continuen desactivades. La connexió actual
  del selector és posterior a l'emissió; queda pendent dur també la tria
  al pas previ amb persistència atòmica a l'ordre d'emissió original,
  i incorporar les dates del curs quan estiguin congelades i verificades.

### Relacions fiscals PACK/GRUP i evidència històrica (2026-12-22)

- El lector de cobertura reconeix les relacions arrel PACK i GRUP dels
  emissors canònics, verificades amb l'IDPAG, el marcador original de pack,
  les relacions dels membres i la suma fiscal. Abans es descartava qualsevol
  relació arrel encara que fos legítima; això bloquejava la conciliació.
- El lector de rebuts separa assignació fiscal provada d'atribució econòmica.
  Si el pagament històric ja està facturat però li manquen lots, es mostren
  les factures originals subjectes a UC007 i s'impedeix duplicar el cobrament.
  Els lots amb factura o línia alienes es rebutgen. Si les assignacions i
  els lots no coincideixen es mostra revisió, mai un import reutilitzable.
  No es reconstrueixen lots, ni s'afegeixen assignacions sense una font
  d'autoritat durable; falta el terminal d'aquesta reconciliació.
- La recuperació TPV rebutja explícitament els intents de receptor UC088
  encara que el snapshot contingui tots els membres de la compra.
- Proves sense BD de relacions arrel, IDPAG aliè, membres incomplets,
  descomptes negatius, imports i atribució històrica. Cap canvi de flags.

### Preparador fiscal de la compra completa PACK/GRUP (2026-12-22)

- El workspace connecta la previsualització fiscal de compra completa sense
  pagaments i sense cobertura fiscal prèvia, tant pendent de cobrament com
  amb una transferència per tot el net. Es reobserven els membres, els
  imports i el snapshot original; els preus de GRUP provenen de la quote
  UC091 acceptada, no de la tarifa actual.
- Una línia per curs al preu original i una línia negativa de descompte
  del pack/grup. Els imports nets per inscripció es mantenen per separat
  i formen part del fingerprint intern. La línia de descompte no és una
  matrícula ni genera una assignació de fons. No s'inclou el nom de
  l'alumne al concepte; el receptor original d'un GRUP és el responsable.
- Dades originals, entitat guardada o dades fiscals alternatives es
  resolen al servidor i passen el validador fiscal canònic; la selecció
  HMAC està vinculada al conjunt complet de membres.
- És una proposta fiscal estrictament de lectura. Encara no connecta el
  terminal de nova cobertura PACK/GRUP a l'emissor únic, ni cobreix la
  nova cobertura parcial/mixta. Cal adaptar conjuntament l'enllaç comercial
  i l'atribució econòmica neta perquè les línies brutes no canviïn els lots.
  No hi ha cap comanda executable ni nous flags activats.

### Contacte verificat i mostra prèvia del correu (2026-12-22)

- Les noves propostes UC004/UC023 del workspace conserven el correu de
  la matrícula original o de la persona responsable activa de l'entitat,
  validat al servidor. Les dades fiscals alternatives no autoritzen cap
  adreça inventada. Es manté compatible la lectura d'aprovacions antigues
  sense correu; les noves fraccions amb correu congelat comproven el mateix
  destinatari, també abans del commit.
- El selector Gestió/responsable/destinatari habitual i la còpia obligatòria
  es mostren ja abans d'emetre, per UC004, UC023 (primera i posterior) i
  la proposta de compra completa PACK/GRUP. El backend usa exactament la
  plantilla de lliurament original amb un número pendent d'emissió.
- Aquesta primera tria és una simulació, no una reserva executable:
  la reserva durable encara es fa a partir de la factura emesa. Resta
  vincular la tria a la comanda original de manera atòmica, també per a
  rectificatives, i incloure dates de curs congelades quan siguin disponibles.
  Els flags i totes les portes d'escriptura/SMTP continuen OFF.

### Elecció durable del destinatari UC004/UC023 (2026-12-22)

- La comanda autenticada només accepta GESTIO o CONTACT i l'empremta
  de la mostra generada al servidor; la sessió conserva les empremtes,
  no adreces aportades pel client. El diari DISPATCH conserva l'elecció,
  l'empremta i el hash del destinatari. UC004 i fraccions posteriors
  contrasten també el diari dins de la transacció terminal.
- La plantilla incorpora períodes del curs només quan es disposa de
  dues dates vàlides del snapshot comercial, congelades al detall fiscal.
  No es dedueixen dates de factures històriques ni es confonen amb la
  data fiscal d'operació.
- Després del commit es pot reservar el lliurament original i la còpia
  fixa a resguard.gestio@formacio.prisma.cat pel circuit outbox canònic;
  la fallada de la reserva no autoritza una segona factura. Reintents
  recuperen el destinatari original. Els enviaments continuen tancats.
- La selecció durable encara no s'estén a l'emissor compartit de nova
  cobertura ni a les rectificatives. Proves de BD/SMTP no executades.

### Terminal de primera cobertura completa PACK/GRUP (2026-12-22)

- Nou terminal intern signat `CONFIRM_SHARED_WORKSPACE_FISCAL` i recuperació
  `SHARED_WORKSPACE_FISCAL_STATUS`: només compra completa, sense cobertura
  anterior, receptor fiscal original i comanda confirmada amb fingerprint.
  `TERMINAL_RELEASED=false` i els flags continuen tancats; la maqueta
  manté la simulació, sense activar cap botó d'emissió.
- Reserva durable única per IDPAG i tipus; segona observació sota FLOW de
  totes les matrícules. Una única transacció SIF per staging comercial,
  numeració, hash, ALTA, enllaços nets, PDF i (si s'ha seleccionat
  transferència) CHARGE, assignacions, moviments i auditories UC086.
  Sense cobrament es crea la cobertura UC004 i l'acceptació UC069,
  no un moviment de pagament. La data de transferència d'un dia passa
  al format DATETIME sense presentar l'hora com a hora real de cobrament.
- La línia agregada negativa del pack/grup no adquireix cap assignació.
  L'origen canònic del PACK manual es pot verificar amb el diari complet
  i l'empremta dels membres originals, sense un DS_ORDER inventat.
  La ruta Redsys ja existent també reserva el PDF dins la seva transacció.
- Els imports i la identitat comercial es tornen a contrastar abans del
  commit. STATUS no reemet, i contrasta el CHARGE i la seva auditoria.
  El lliurament original reutilitza l'elecció durable i la còpia obligatòria.
- Encara no cobreix una nova part de cobertura parcial/mixta, receptors
  fiscals alternatius en PACK/GRUP, ni l'associació de CHARGE històric
  sense assignació comprovada. La sessió/UI executable del nou terminal
  queda pendent. No s'han executat proves MySQL ni enviaments SMTP.

### Reutilització històrica amb atribució fiscal original acreditada

- La nova comanda signada de conciliació permet preparar i, quan
  s'autoritzi el terminal, afegir NOMÉS assignacions fiscals mancants
  d'un CHARGE original que ja té tots els lots econòmics acreditats i
  vinculats inequívocament a línies d'F1 existents. No es modifica el
  `PAYLOAD_HASH`, no es crea un altre CHARGE, no es crea una factura,
  no es modifica cap lot i no s'exposa un saldo disponible.
- El terminal comprova els membres, WEB pagat, recepció original,
  absència de consums/reversals/altres moviments/crèdits,
  imports nets i límits de factura sota FLOW i bloqueig SIF.
  La reserva i la conclusió estan vinculades a la mateixa comanda,
  actor i empremta; el reintent original amb el hash preexistent
  requereix que el diari expliqui EXACTAMENT les assignacions afegides.
  Un replay per àlies no pot invocar aquesta excepció.
- La proposta mostra només les factures que Consulta factura
  autoritza a veure i els imports exactes encara no assignats.
  `TERMINAL_RELEASED=false`; UI en simulació.
- Es mantenen en revisió els cobraments sense lots vinculats, els
  imports parcialment acreditats dins d'una mateixa factura, els
  lots consumits i qualsevol necessitat de crear nova cobertura
  fiscal a partir d'un cobrament històric.
- Correcció de comparació d'elecció de correu: l'ordre de claus de
  JSON retornat per MySQL no canvia l'empremta del destinatari.
  No s'han executat proves MySQL ni enviaments SMTP.

### Recorregut de confirmació PACK/GRUP a Intranet

- L'adaptador de sessió comparteix la reserva opaca de UC023/UC004:
  només rep la comanda original signada autoritzada pel SIF; custodia
  l'elecció del correu i, en la transferència, el document del pagador.
  Elimina el payload de la sessió un cop DISPATCHED i no substitueix
  una comanda amb resultat incert.
- Historial, STATUS, PDF i correu de la factura original disponibles
  mitjançant rutes preparades de la mateixa pantalla. El client HMAC
  restringeix les rutes compartides i històriques a PAY-DEV HTTPS.
- El candidat només es genera si el terminal és autoritzat pel SIF i
  la factura correspon al receptor comercial original; per tant
  `TERMINAL_RELEASED=false` continua impedint qualsevol execució.
- L'emissió independent tampoc pot ignorar una comanda vinculada
  DISPATCHED. No es canvien flags, migracions ni desplegaments.

### Recorregut Intranet per a la conciliació històrica acreditada

- Comanda opaca preparada únicament a partir d'una proposta SIF
  autoritzada i de totes les assignacions visibles a Consulta factura;
  comparteix el bloqueig de sessió amb UC004/UC023 i PACK/GRUP.
- Confirmació, historial i recuperació del resultat original. No es
  demana cap destinatari ni es genera cap correu fiscal nou perquè no
  s'emet factura. STATUS no exposa UUID de factures que no hagin passat
  el filtre de visibilitat UC007.
- Totes les escriptures continuen tancades al terminal SIF; no s'han
  executat cobraments ni assignacions reals.

La confirmació de factura vinculada (CURS/PACK/GRUP) requereix
seleccionar expressament Gestió o el contacte verificat, amb la
mostra del correu corresponent; no es pressuposa Gestió per defecte.

### Comunicació de rectificatives: selecció anterior a l'emissió

- Previsualització amb plantilla de rectificativa i import fiscal (també
  negatiu si correspon). Si canvien les dades del destinatari i no hi ha
  correu explícit verificable del nou destinatari, només s'ofereix Gestió.
- Confirmació del destinatari abans de generar la R. La sessió conserva
  l'opció i l'empremta de la mostra; el servei verifica la mateixa elecció
  dins la transacció canònica de rectificació i la desa a l'auditoria
  terminal. El reintent recupera la rectificativa original, no redefineix
  el correu.
- Reserva postcommit dels dos avisos (destinatari i còpia obligatòria)
  per la factura immutable; la recuperació resta subjecta al terminal
  de correu i PDF verificat. No s'ha modificat cap flag.

### Validació pura prèvia a la integració (22/12/2026)

- 18 suites Node de frontera de la factura manual PASS.
- 30 suites PHP manuals (inclosa sessió, rectificatives, entitat,
  F1 independent, fiscal i recuperació) PASS amb PHP WASM. S'ha
  corregit l'assertion de la consulta d'una altra identitat: ha de
  rebutjar-se amb 403, no amb 409/422. No s'ha debilitat el control.
- No s'han executat MySQL/HTTP/SMTP/AEAT, migracions ni desplegaments.
  El mode transitori conserva els terminals sense alliberar i els
  valors de configuració d'exemple OFF. El merge de codi no implica
  autorització operativa.
- Encara requereixen implementació explícita la nova cobertura
  parcial/mixta PACK/GRUP a partir de transferències manuals, el
  receptor fiscal compartit alternatiu i els històrics sense prova
  original suficient o sense cobertura fiscal. No es permet cap
  aproximació que inventi lots, canvis de titularitat ni factures.
