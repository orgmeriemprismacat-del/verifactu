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
