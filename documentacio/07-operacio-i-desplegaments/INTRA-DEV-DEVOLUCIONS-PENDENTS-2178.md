# #2178 — Devolucions pendents, fase transitòria

**DRAFT / NO GO.** Baseline main `43f17fc0231277240bfe8c5b92a49e084a21357b`. Acord funcional [#2177](https://github.com/orgmeriemprismacat-del/verifactu/issues/2177) i requisits [#2178](https://github.com/orgmeriemprismacat-del/verifactu/issues/2178). No nova aprovació fiscal. No deploy, Actions, DDL executat, flags ni devolucions reals. Separat de #1990/#1997 i PR #1956/#2112/#2113/#2179.

## Inventari verificat al codi, no al MySQL de DEV

| Estructura | Reutilització / límit |
|---|---|
| `payment_transaction`, `payment_allocation`, `factura`, `factura_linia` | Fonts del cobrament i cobertura real; no escriure des de la cua. |
| `enrollment_fund_movement`, `enrollment_fund_movement_provenance` | Lots i consum exacte; no crear un ledger paral·lel. |
| `EnrollmentPaymentFlowLockRepository` | Bloqueig transaccional d'inscripcions en ordre numèric; no és una reserva durable i no tots els writers l'adquireixen. |
| `EnrollmentFundTransferService` i `EnrollmentFundMovementRepository` | Traspàs i consum FIFO; coordinar reserva amb #2006/#1986. |
| `LateDiscountFamilyReservedLotFence` / `uc090_family_payer_lot_reservation` | Reserva específica UC090 per lot complet i pagador; no reutilitzar com a cua general ni ignorar-la. |
| `enrollment_cancellation_case`, `course_change_event` | Casos d'origen del circuit definitiu, no cua general. |
| `RefundRegistrationWorkflow`, `RefundRegistrationJournal` | UC028 preview/confirm/status amb atestació externa, REFUND, journal `sif_audit_event`, recuperació i notificació. Journal només PREVIEWED/COMPLETED; no representa sol·licitud no executada. |
| `intranet/app/pages/alumnes-devolucio-sif.php` i `sifRefundRegistration.php` | Registre de retorn real FAC-018; no duplicar ni activar. |

No s'ha identificat una taula general `refund_pending` a les migracions revisades. Diagnòstic de metadades preparat a `sif/database/diagnostics/2026_12_11_pending_refund_2178_schema_readonly.sql`; pendent executar a DEV i contrastar inventari complet de taules i codi dels altres fronts.

## Model proposat (pendent validar contracte de persistència i ACL)

- Cas durable SIF amb UUID, origen #2006/#2007/#2008, identificador idempotent, tipus REFUND_REQUEST / ECONOMIC_REVIEW, motiu, actor, dates, estat i versió. No es crea cas quan s'acorda conservar diners sense retorn ni revisió.
- Relacions N:M amb inscripcions, lots, cobrament original, factura i rectificativa ja emesa si escau. Titular econòmic acreditat per lot; no deduir-lo de DNI/receptor. Quantitats EUR en cèntims.
- Reserva per lot exacte amb import, identitat i historial de consum/alliberament. No reduir PAGAMENT en reservar. Històrics sense atribució inequívoca: REVIEW i bloqueig efectiu del recorregut afectat abans d'autoritzar res.
- Assentaments parcials vinculats a UUID_PAYMENT REFUND acreditat per UC028 i referència privada del justificant. Únic consum d'una mateixa assignació; N:M sense multiplicar totals. Historial append-only amb versió i actor.
- Estats inicials de projecció (proposta tècnica): REQUESTED, DECISION_REQUIRED, AUTHORIZED, IN_PROGRESS, PARTIAL, REVIEW, COMPLETED, CANCELLED. No equivalen a estats del banc. La política pura no autoritza transicions ni escriptures. Pending = autoritzat - confirmat; reservat inclou fons de decisions pendents, que no són devolució autoritzada. Cancel·lació d'una obligació autoritzada necessita conciliació motivada; bloquejada en aquest increment.
- La cancel·lació i els canvis de decisió no alliberen diners ni modifiquen factures per simple canvi d'estat. Revisió fiscal independent si correspon.

## Contracte de concurrència imprescindible abans d'exposar mutadors

1. Revalidar origen/titularitat/import i bloquejar lots font exactes dins la mateixa transacció SIF. Ordre global consistent amb UC028, UC090, transferències, reversions i altres consumidors; no introduir un lock independent només per la cua.
2. Restar consum actiu i reserves vigents, inclosa UC090. Per lots parcialment reservats, cap FIFO genèric pot consumir la part reservada. Un error de lectura no equival a zero.
3. Reserva i registre de cas/historial atòmics. Repetir mateix request id només amb payload idèntic. Cap disponibilitat derivada del PAGAMENT WEB.
4. UC028 verifica evidència externa, consumeix exclusivament els lots reservats per al cas, vincula retorn i redueix reserva en el commit monetari o amb mecanisme durable de recuperació sense finestra de doble consum. Un ACK perdut exigeix consultar el retorn original. No fer segon REFUND ni segona R.
5. Projecció WEB i notificació postcommit amb recuperació. Revisió sense reintentar a cegues.

No connectar l'escriptura fins que tots els consumidors afectats comparteixin aquesta garantia. Cal contrastar #1986/#1396 i el codi concurrent dels altres tres xats.

## Pantalla i permisos (pendents)

Apartat independent Gestió → Devolucions pendents; proposat Secretaria sol·licita/consulta casos autoritzats pel seu àmbit, Gestió autoritza/tramita i registra prova externa. Matriu ACL real pendent de confirmar; no reutilitzar un rol genèric. Cerca, filtres d'estat/origen/data/antiguitat, total pendent autoritzat separat de reservat en revisió, detall/historial, incidències i justificant privat. Consulta alumne i factura amb filtres de servidor, POST/CSRF i ACL contextual; sense dades de tercers en URL. No migrar Trello automàticament.

## Estat d'aquest increment

- IMPLEMENTAT EN BRANCA: política pura de projecció `sif/src/Domain/PendingRefundCasePolicy.php` i diagnòstic SQL només lectura.
- PREPARAT: `sif/tests/pending-refund-case-policy-no-db.php`, 19 assertions, no executat; proves al final.
- PENDENT: schema de persistència, servei de reserva i transicions, adaptació de tots els consumidors, ACL real, pantalla, filtres, antiguitat, justificants, connexions i conciliació UC028, QA MySQL/HTTP/PHP 8.5. La proposta de model i estats no és una migració.
- Casos QA: dos operadors, traspassos concurrents, lots parcialment reservats, retorn parcial/total, duplicat, revisió sense retorn, fallades postcommit, pagador tercer, fraccions, PACK/GRUP, integritat de reserva i ACL. Cap saldo comercial ni automatització bancària o fiscal activada.

## DEC-INTRA-2178-V5-2026-12-12-01 · segon increment, PR #2181

UI V5 IMPLEMENTADA EN BRANCA en consulta, sense dades de mostra servides. Substitueix l'estat de pantalla pendent del primer increment. Ruta DEV GET /gestio/devolucions/ (apartats exacte, sessió renovada, 30 min, INTRA_PENDING_REFUNDS_DEV OFF). No s'han assignat rols. Sense fila/autorització no hi ha accés. Sense font, 503 en lloc de zeros.

Contracte de lectura proposat, encara NO provisionat: intra_dev.v_pending_refund_inbox_2178(actor_id, case_json), un registre per actor i cas visible. La font privada haurà de projectar SIF amb PendingRefundCasePolicy i limitar documents, titulars i camps segons permisos abans de lliurar-los. Camps i casos a intranet/tests/refund-inbox-v5.cjs. Dates i antiguitat calculades en origen. Límit defensiu 1000 per actor, rebutjar truncaments. Sense accés directe de la UI a SIF ni reutilització de PAGAMENT com a saldo.

PROVAT localment amb HTML generat pel test Node i Qt WebEngine, dades fictícies: totals 205/100, cerca DNI/curs, parcial, pestanyes, transferència, escapament i bloqueig. No s'ha executat PHP, MySQL ni HTTP DEV. No desplegat. PENDENT abans d'operar: persistència/reserva transversal #1986, alta apartats i projecció, escriptures POST/CSRF/ACL, decisions, incidències i avisos, UC007, connexions alumne/baixa/canvi, càrrega privada, prova independent, preview/confirm/status UC028 #1396, notificacions i proves integrades. No enviar ni desar des del navegador en aquesta fase.

## FAC-044 · increment de persistència i transicions de 12/12/2026

Substitueix la proposta de vista intra_dev anterior. No crear v_pending_refund_inbox_2178. El client existent RefundRegistrationClient conserva el contracte normalitzat UC028 i reutilitza transport, límits i HMAC en una segona ruta fixa DEV. SIF exigeix l'actor signat, concessió explícita per expedient i drets gestionats al servidor. INTRA_PENDING_REFUNDS_DEV, INTRA_PENDING_REFUNDS_WRITE_DEV, SIF_PENDING_REFUNDS_DEV i SIF_PENDING_REFUNDS_WRITE_DEV OFF. Pendent alta apartats i execució controlada de sif/database/migrations/2026_12_12_pending_refund_2178.sql després de contrastar inventari. No desplegat.

### Contracte únic per als altres fronts

- #2006/#2007/#2008 criden PendingRefundCases::reserve dins la transacció SIF del productor. Només decisió expressa amb reserva o retorn ja autoritzat. Clau estable d'origen per operació. El productor ha de derivar des del servidor els identificadors, actor i nom, documents, concessions vigents amb visibilitat completa del cas, titular, lots per UUID i import exacte. No acceptar dades de formulari com a prova. Revocar les concessions quan deixin de ser vàlides. Conservar sense decisió oberta no crea expedient.
- La funció snapshot(PDO, enrollmentId) sota lock aporta ledger_cents, web_cents, protected_cents, receipts_verified, owner_verified, eligible_lots per titular després d'exclusions UC090 i altres càrregues, abans de restar aquesta cua. El productor ha de revertir tota la transacció en qualsevol error. Dependència directa de la política #2182, sense copiar-la. Tots els consumidors de lots han de compartir lock i consultar reservations abans de consumir. Fins llavors no es pot garantir exclusió global.
- GET llegeix directament SIF. POST de V5 per iniciar tramitació, comunicar/resoldre incidència manual, autoritzar o conservar en decisions completes. Versió i esdeveniment dins la mateixa transacció. Les revisions tècniques no es resolen manualment. Els avisos utilitzen notification_outbox per tres adreces i canal intern, amb clau per cas, versió i objectiu. Pendent connectar plantilles i consumidor autoritzat, validar restriccions de l'outbox. No s'ha enviat res.
- #2180 conserva l'única autoritat sobre evidència independent, registre REFUND i projecció WEB. Contracte proposat decision_ref = FAC044:UUID del cas. Després de confirmar, invocar reconcile en una transacció SIF amb el registre UC028 verificat i configuració del servidor. Comprova journal, import i CONSUMES per lot, actualitza només reserva i expedient. No tornar a registrar el moviment si falla aquesta fase. Reintentar conciliació de la mateixa identitat. Si no hi ha atribució exacta, mantenir reserva i revisar. Cal connectar el productor i la recuperació abans de l'activació. No hi ha càrrega privada, visor UC007 ni escriptura de pagaments des d'aquest formulari.
- Executat node --check i prova DOM Qt WebEngine amb fixture i POST interceptat, inclosos motiu obligatori, CSRF i conflicte 409. Preparats pending-refund-transitions-no-db.php i pending-refund-cases-mysql.php per sif_test aïllat amb #2182 i migració. No executats PHP/MySQL, cursa de dos operadors, HTTP o SMTP. #2178 continua oberta.

### Visor i evidència

La pestanya de factures reutilitza Uc007InvoiceEntryPageTag i el fragment /alumnes/factura/#/enrollment/ amb cada matrícula obtinguda dels lots. Validat en fixture el destí, no la pàgina UC007 real. UC028 RefundRegistrationEvidenceVerifier imposa 4 MiB al justificant i una atestació independent que en vincula el SHA-256. Els 10 MB de la proposta visual no substitueixen aquest contracte. Sense càrrega independent ni extensió del límit.

### FAC-044 · Vinculació de retorns UC028 completats · 12/12/2026

La V5 ja invoca la conciliació a través de review_receipt i link_receipt. Requereix #2180 (verifiedTransitionalProjectionPlan i transitional_only), SIF_REFUND_REGISTRATION_UI_ENABLED, permisos d'escriptura UC028, gestió sobre el cas, permisos de ruta, gates anteriors i INTRA_PENDING_REFUNDS_RECONCILE_DEV / SIF_PENDING_REFUNDS_RECONCILE_DEV. Tot desactivat. No introdueix un nou registre bancari ni escriu PAGAMENT.

1. El registre original UC028 ha de portar decision_ref FAC044:UUID del cas i prova independent. Seleccionar el mateix PDF/JPEG/PNG (màxim 4 MiB). La intranet llegeix el fitxer temporal de PHP i només transmet el SHA-256 al SIF, sense guardar una còpia. La custòdia correspon a RefundRegistrationEvidenceSource.
2. El SIF cerca un únic registre COMPLETED per empremta i decisió. Torna a verificar el journal, l'atestació original, el beneficiari, la referència, la data Madrid, el mètode, els cèntims i la procedència per lot. La primera petició no consumeix reserva.
3. Confirmació limitada a cinc minuts, vinculada a sessió, actor, comanda i versió. Es repeteix la validació abans de consumir lots i registrar l'esdeveniment. En resultat incert cal consultar l'historial. No repetir un retorn bancari ni crear un segon REFUND.

Provat amb prova DOM Qt i respostes interceptades (dos mètodes, rebuig de tipus, canvi de dades, resposta incerta), node --check i python sif/tests/pending-refund-receipt-match.py amb SQLite per coincidència única, nul·la i ambigua. No equival a PHP 8.5, signatura real, multipart HTTP o MySQL 8. Cal validar límits PHP, rendiment del selector JSON i permisos abans d'activar. Pendents els productors, l'alta inicial UC028 amb font independent, el bloqueig transversal, la projecció WEB i la distribució dels avisos.

### FAC-044 · Consum dels avisos d’incidència en mode transitori

- Reutilitza run-refund-notifications.php amb opció explícita --incidents. Sense aquesta opció conserva el circuit UC028. El lot selecciona incidències vigents per versió, comprova la identitat de la cua i rellegeix l'esdeveniment abans i després del claim. Missatge de text i HTML amb enllaç per fragment a la V5, sense DNI ni adjunts. L'enllaç només resol expedients presents en la consulta autoritzada. Enviament desactivat. Només development, SIF_PENDING_REFUNDS_DEV, SIF_PENDING_REFUND_INCIDENT_SMTP_DEV i controls SMTP existents. Transport DEV redirigit a bústia de proves. No s'ha contactat cap destinatari.
- intranet/scripts/sync-pending-refund-incidents.php és un consumidor privat per a NotificacionsService. Per defecte només revisa destinataris. --apply projecta amb identitat estable FAC044:UUID i confirma l'alta després del commit local. Requereix actor SIF_INTERNAL_SYNC_ACTOR coincident, FAC044_SYNC signat, SIF_PENDING_REFUNDS_NOTICE_SYNC_DEV i INTRA_PENDING_REFUNDS_NOTICE_SYNC_DEV, permisos de cas, apartats de notificacions i devolucions, i configuració de sincronització DEV. Sense permisos no assigna. L'avís intern és genèric. Una resposta incerta SENDING requereix revisió. No es marca resolt automàticament un avís intern ja publicat.
- La configuració de l'apartat es carrega des dels mecanismes privats d'INTRA i PAY. No s'han modificat secrets ni configuració efectiva. Els serveis són CLI privats, sense ruta pública d'execució. Cal programar els consumidors a l'entorn validat.
- Proves locals PASS amb Qt WebEngine per accés autoritzat/denegat des d'un fragment i amb SQLite per selecció d'incidències obertes, resoltes i versions anteriors. Prova PHP de plantilla preparada. Sense execució PHP, MySQL, SMTP o sincronització real. Validar l'esquema de cua i ACL abans de l'activació.

### FAC-044 · Repartiment, detall i resguard · 13/12/2026

DECISION_REQUIRED permet autoritzar una part i conservar la resta a origen. L’ordre correspon als UUID immutables dels lots. Amb permisos de decisió, bloqueig de matrícules i versió vigent, es comprova el límit de cada lot i es redueix la reserva. No es crea saldo ni cap moviment. L’esdeveniment guarda el repartiment en allocation_json (cal aquesta columna JSON NULL a pending_refund_event si ja s'havia aplicat l'esborrany). Un reintent només és vàlid amb el mateix actor, motiu i repartiment. Les notes són internes. El detall consumeix les dades opcionals d’origen i no dedueix la cobertura fiscal de la suma de documents.

Lectura SIF de fins a 50 casos per consulta, cursor exclusiu i límit de bytes. La intranet reuneix els blocs per conservar cerca, totals i contracte de #2179. La pantalla en mostra 25 per pàgina. No hi ha instantània única entre peticions. Cal validar càrrega en DEV i permisos abans d’activar.

La conciliació confirmada PARTIAL o COMPLETED genera un avís intern i un resguard per a resguard.gestio@formacio.prisma.cat per versió, sense adjunts. La plantilla llegeix l’import d’aquell moviment encara que el cas ja hagi avançat. Amb #2180 3f52f3d8, FAC044 només emet avisos interns i resguard de Gestió. El mateix consumidor utilitza --management --dry-run, separat de --incidents. Per a enviament, control addicional SIF_PENDING_REFUND_MANAGEMENT_SMTP_DEV desactivat. Desplegar el sincronitzador d’intranet actualitzat abans del productor. Sense canvis de configuració ni enviaments.

PASS local Node i fixture DOM Qt amb dos lots, límit excedit i autorització de 35 sobre 100, selecció SQLite de justificants i avisos. Proves PHP de transicions, plantilles i MySQL ampliades, pendents d’execució. Continuen pendents les connexions dels productors, alta original UC028, disponibilitat compartida, projecció WEB i validació integral DEV.

### FAC-044 · Justificants de l’historial · 13/12/2026

Cada esdeveniment PARTIAL o COMPLETED permet descarregar el seu propi justificant amb els mateixos permisos de gestió, controls DEV i rols UC028 de la conciliació. Petició POST amb sessió i CSRF. El navegador només envia expedient i versió. Cada bloc de 384 KiB exigeix accés vigent, liquidació vinculada a l’esdeveniment, registre UC028 completat amb decision_ref coincident, evidència signada i hash verificat. No es lliuren rutes ni identificadors de custòdia. La intranet reuneix i comprova tots els blocs abans de lliurar un adjunt PDF, PNG o JPEG de fins a 4 MiB, sense còpia persistent. Sense registre econòmic ni enviament.

PASS Node, DOM Qt amb descàrrega simulada i reintent, selectors SQLite de permís, expedient i versió. Pendent executar intranet/tests/pending-refund-download-no-db.php, validar transport HTTP, temps de resposta amb 4 MiB, PHP/MySQL i custòdia DEV. Controls OFF.

### FAC-044 · Disponibilitat sota bloqueig · 13/12/2026

PendingRefundCases::reserve utilitza assertAvailableDebit per a cada matrícula en ordre numèric. lockedAvailability llegeix les reserves dels expedients sota el bloqueig comú EnrollmentPaymentFlowLockRepository i demana al productor una lectura actual autoritzada de la mateixa transacció. eligible_lots ha de contenir els saldos vius elegibles per UUID de moviment de la matrícula abans de restar FAC044, inclosos tots els lots amb reserva viva. La suma no pot superar el saldo comptable. Cap import del navegador.

Es reutilitza TransitionalEnrollmentFundAvailability de #2182 (74928d15). Si un lot reservat ha desaparegut o té menys saldo que la reserva, es bloqueja qualsevol nova disposició de la matrícula amb REVIEW. Els límits individuals no són additius. Cada proposta ha de complir també el límit conjunt després de protegir el preu i descomptar les reserves. La liquidació d'una reserva pròpia conserva la seva conciliació separada. No es modifica el circuit UC028 ni WEB.

Proves SQLite de sentències reals de reserva, repartiment, consum i alliberament amb dos expedients, avisos i justificants superades. Pendents pending-refund-availability-no-db.php amb #2182 i pending-refund-cases-mysql.php en sif_test, incloent validació addicional de concurrència entre connexions. Falta que els altres consumidors cridin el control dins de la seva transacció i que els productors aportin la lectura reconciliada. Controls DEV desactivats.

### FAC-044 · Integració transitòria UC028, #1986 i baixa · 13/12/2026

Dependències en branca, sense merge ni activació. #2180 aff45eec aporta RefundRegistrationPendingReservation i el workflow que valida la reserva en previsualitzar i confirmar. #2182 94506f84 aporta TransitionalEnrollmentFundSnapshot. Conservar les versions conjuntament. Les classes no s'han copiat a #2181.

- V5 conserva la vinculació de retorns existents. Opció nova de registre inicial per a un retorn que ja s'ha fet externament, condicionada a INTRA_PENDING_REFUNDS_REGISTER_DEV i SIF_PENDING_REFUNDS_REGISTER_DEV a més de tots els controls de conciliació, rol UC028 i permisos de gestió. Controls OFF. Actualitzat el 14/12. El justificant original permet localitzar l’evidència signada independent ja importada. L'operador no pot crear l'atestació amb l'adjunt.
- PendingRefundRegistration comprova context, permisos, import, mètode, referència, data i SHA-256. El flux UC028 crea la proposta i confirma amb el seu hash. La intranet vincula la proposta, actor, prova, expedient i versió a l'aprovació de sessió de cinc minuts. La confirmació no ordena operacions bancàries. La vinculació i els avisos FAC044 només s'apliquen després de verificar els moviments registrats. En mode transitori no s’envia cap correu al beneficiari.
- UC028 i la conciliació tenen transaccions separades. Bloqueig per expedient dins de l'adaptador. Si UC028 confirma i la conciliació falla, consultar primer el registre i l'historial. Vincular el justificant ja registrat. L'adaptador rebutja una altra alta mentre detecta un registre completat sense vincle. El bloqueig no cobreix altres punts d'entrada directes d'UC028. Validar concurrència, selecció FIFO versus lots reservats i projecció WEB abans d'activar.
- reserveDirect usa la lectura directa de #2182 sota bloqueig. reserveCancellation admet la decisió de servidor confirmada de #2113 e0d4b458. NO_PAYMENT i KEEP no generen expedient. REVIEW reserva l'import alliberat sense autoritzar retorn. REFUND_TOTAL i REFUND_PARTIAL exigeixen imports exactes per lot. Cal identificador estable d'esdeveniment, dades verificades i callback de titularitat, protecció i WEB dins de la transacció. No es consumeix el formulari de baixa directament. Pendents crides efectives des de baixa, canvi i consulta. #2179 ac140761 conserva la lectura. Cap escriptura de PAGAMENT.

PASS node --check, Qt WebEngine amb POST simulat de proposta, invalidació, confirmació i resposta incerta, selectors SQLite de registre sense vincle, justificants, reserves i avisos. Proves PHP afegides a pending-refund-handoff-no-db.php. Pendents PHP/MySQL, entorn conjunt, firma real, proves HTTP, gestió de bloquejos, resguards i QA DEV. Cap prova en servidor.

### FAC-044 · Integració contextual i recuperació · 14/12/2026

- #2180 3f52f3d8. La previsualització utilitza preview_pending_refund amb pending_case_id i source_sha256 calculat al servidor. UC028 busca l’única atestació importada, genera el motiu i verifica els lots. La V5 comprova operador, versió, caducitat, expedient i dades del justificant abans de mostrar la proposta i abans de confirmar. L'aprovació de sessió distingeix registre i vinculació. Si hi ha un retorn confirmat sense vincle, no es genera cap aprovació nova. La interfície passa a vinculació i demana comprovar el justificant. Es requereix INTERNAL_HANDOFF i es mantenen els avisos interns després de conciliar.
- Importació privada opcional. Amb INTRA_PENDING_REFUNDS_DEV, INTRA_PENDING_REFUNDS_WRITE_DEV, permisos de ruta i INTRA_REFUND_INTAKE_ACTOR_DEV coincident amb l'operador autenticat, apareix una acció independent. L’operador selecciona el JSON original amb nom <id>.json. El navegador només transmet l’identificador del nom. El client signa la petició a /api/payments/refund-evidence-import.php. El SIF torna a exigir actor, rol i controls específics d’importació i verifica els dos fitxers preparats fora del web. Cal resposta VERIFIED_PRIVATE_SOURCE del mateix identificador i creates_payment=false. Davant resposta incerta es conserven els originals i es pot repetir amb el mateix identificador. Sense configuració ni enviament real.
- #2113 bf534a3a ja prepara EnrollmentCancellationReservation::reserveApproved. Reutilitza reserveCancellation amb clau estable i lots aprovats. L’import conservat d’una baixa parcial es calcula amb els imports aprovats i es mostra a V5. El productor exclou les notes privades de baixa. No hi ha cap segon adaptador de baixa. #2112 019dd8d1 consulta els expedients via #2179 ac140761. #2182 2ce3d1d9 utilitza assertAvailableDebit abans del traspàs. Pendent validar en una branca conjunta la confirmació de baixes pagades, canvis, noves sol·licituds i la projecció WEB postcommit, propietat de #1986.
- PASS local amb PHP 8.5.13 WebAssembly, 8 scripts sense BD, inclosos el normalitzador real de #2180 i la política de #2182. Node, Qt WebEngine amb transport simulat i 3 scripts Python SQLite correctes. Pendents MySQL concurrent, HTTP, proves signades i entorn DEV conjunt. Cap activació ni desplegament.

### FAC-044 · Consulta compartida i excedents de canvi · 14/12/2026

La crida list de PendingRefundInbox utilitzada per #2179 ac140761 i #2112 dba7def6 demana al SIF només les dades que consumeix IntranetEnrollmentRefundSummary. Manté la vista a totes les pàgines. El control d’accés per expedient s’aplica abans de paginar. El resum no consulta els esdeveniments ni els lots i exclou notes, cobraments, pagador i beneficiari. V5 sol·licita explícitament detail. El resum encara comprèn els casos autoritzats de l’operador. #2179 limita els resultats al DNI i les matrícules vinculades.

PendingRefundCourseChange::reserve és el receptor intern DEV. L’executor de #2112 haurà de cridar-lo sota la mateixa transacció SIF i els bloquejos d’origen i destí. El callback readApproved ha de rellegir l’esdeveniment confirmat, operador, decisió fiscal resolta, consentiment, matrícules, imports autoritzats, lots, permisos i dades del cas. La previsualització mai és una autorització. El servei comprova l’excedent després de preu i despeses. Si hi ha devolució o decisió pendent reserva només lots aprovats de la matrícula d’origen amb #2182 2ce3d1d9. La matrícula de destí no rep el saldo com a propi. Si no hi ha devolució ni decisió pendent no crea expedient. Davant conflicte cal revertir tota la transacció. Sense confirmació automàtica ni escriptura WEB.

#2113 3c24e027 ja comprova el repartiment complet amb lockedAvailability i reserveCancellation. #2180 3f52f3d8 conserva el registre contextual i la verificació de liquidació. Continuen pendents l’execució conjunta de baixes i canvis de pagament, sol·licitud de Consulta alumne, prova comercial independent, projecció WEB i validacions DEV. Cap modificació en altres branques.

PASS local PHP 8.5.13 WASM, 10 scripts sense BD i un PDO SQLite amb 52 expedients, dos operadors i dues pàgines. Comprovats els imports reals de la funció de previsualització de #2112 en quatre tractaments i projecció conjunta FAC044 → #2179 → #2112 amb dades fictícies. Node, DOM Qt simulat i tres scripts SQLite correctes. Sense prova de l’executor monetari, MySQL concurrent ni HTTP real. Controls OFF.


## Addenda 15/12 · anul·lació massiva de cursos
Mode transitori, flags OFF. Receptor privat `PendingRefundCases::reserveCourseCancellation`: el productor ha de llegir la baixa acadèmica acreditada, edició, data, motiu, lots i cobertura fiscal sota lock; idempotència per edició i matrícula, amb verificació del hash. Cas sense diners amb factures pendents: estat FISCAL_REVIEW, zero imports i sense lot fictici, visible a Pendents de decidir. Amb diners, reserva existent i DECISION_REQUIRED. Una reserva d’un altre origen provoca conflicte controlat: cal conciliació/reutilització per l’adaptador, mai crear una reserva duplicada. Cap alta des del navegador. La decisió de canvi pendent conserva reserva i estat obert, sense execució ni tancament; cal integrar l’executor #2007 amb comprovació atòmica de consum i conciliació abans de permetre tancar o reobrir. Conservació/parcial exigeix referència d’acord i justificació; revisió humana de la prova. Estat fiscal separat, no emet R. Enllaç existent UC007 només de consulta. Pendents: productor real d’anul·lació, tractament de casos ja existents d’altres orígens, accés contextual #2006/#2179 al mateix cas i al canvi habitual, verificació fiscal autoritzada i actualització de l’estat fiscal, tancament verificat, callbacks, proves de concurrència i integració. #2182 encara no integrada a la base; reserva monetària fail-closed. No deploy, Actions, migracions ni canvi de flags.
