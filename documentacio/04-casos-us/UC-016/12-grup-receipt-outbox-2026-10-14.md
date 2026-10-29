# UC-016 · Outbox de rebut GRUP atòmic (14/10/2026)

**Tall de partida:** main `78e6878c15b86092f80fc294c69df74a97a77d6c`. **Estat:** implementat a la branca; no fusionat, ni provat sobre MySQL/SMTP ni desplegat. **Sense canvis de flags.**

## Decisions i abast

- `DEC-INT-PACK-GRUP-2026-10-12-01`: un rebut = un CHARGE i assignacions a les factures reals. No declarar pagament total per un rebut parcial; no inventar factura única.
- `DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01`: conservar pagador declarat PAY separat de responsable, receptor fiscal i titular de fons.
- `DEC-PAY-BILLING-CONFIRM-2026-10-12-01`: el snapshot confirmat i signat del SIF és la font, mai GET/POST mutable.
- `DEC-GOV-2026-10-11-01`: cap PR o test escrit suposa GO.

Aquest lot cobreix **GRUP ordinari amb destinatari fiscal únic** en el settlement atòmic existent i no altera el canal legacy V1, el multireceptor G03, l'assumpció escolar G04 ni UC-016a/b.

## Canvis d'implementació

1. `GroupPaymentNotificationService::enqueueSharedReceipt` exigeix transacció SIF activa i consulta `payment_transaction` confirmada i factures amb les assignacions econòmiques originals. Refusa duplicats, import no exacte, factura il·legítima o identitat de pagament diferent.
2. El missatge idempotent `NOTIFY|GROUP_RECEIPT_CONFIRMED|ORDER:<DS_ORDER>` es guarda a `notification_outbox` **dins del mateix COMMIT** que CHARGE, assignacions i lots. Cap SMTP ni mutació WEB dins la transacció.
3. El correu destinatari és el de `respGrups.CORREU` congelat com `responsible.CORREU`; es desa només el SHA-256, no l'adreça. `RESPONSABLE_GRUP` és diferent de `ALUMNE`, PAYER fiscal i titular bancari. El consumidor ha de reconsultar `respGrups` per `IDPAG` i comparar el hash abans d'enviar.
4. El payload `RECEIPT_ONLY` inclou `uuid_payment`, `DS_ORDER`, `IDPAG`, matrícules i factures + imports exactes. `uuid_factura=null` perquè un rebut pot imputar-se a diverses factures. L'accés individual a PDF no deriva de la pertinença al grup.
5. `RedsysGroupInvoiceService` torna a carregar el snapshot de la **intenció SIF original** abans de passar el callback al settlement. Repetir la mateixa ordre pot recuperar l'outbox sense nova F1 ni CHARGE; canviar missatge sota la mateixa clau causa conflicte.

## Dependències i límits

- **PR #861 (DRAFT)**: classificació del pagador PAY abans de crear intenció Redsys. No duplicar-ne la classe ni donar-la per fusionada.
- **PR #841 (DRAFT)**: consumer SMTP privat; falta afegir-li `GROUP_RECEIPT_CONFIRMED` i `RESPONSABLE_GRUP` amb resolució via `respGrups.IDPAG`, comparació de `recipient_hash` i adjunts PDF només READY. Aquesta PR no envia correu per si sola.
- **PR #838 (DRAFT)**: writer durable de `WEB.fact_rels` postcommit, independent de l'outbox de correus; no confondre `fact_rels` i `notification_outbox`.
- El runtime compartit continua **exclusiu DEV/TEST i opt-in OFF**; PRE/PROD no es poden activar només fusionant aquesta PR.
- Els callbacks GRUP V1 històrics continuen sota #854/#857 i issue #847, sense transformació automàtica a CHARGE.
- Cal decidir eventuals notificacions individuals per cada participant o a escoles: **PENDENT DE DECISIÓ**, no canvia la política aprovada per la simple presència d'aquest missatge únic al responsable.

## Proves i acceptació

**Test escrit, no executat en aquest lliurament:** `php sif/tests/run-group-receipt-outbox-pure.php`: rebut de 80,00 € assignat 60,00+20,00; mateix replay, email invàlid, scope canviat, pagament REFUND, canvi de pagador/IDPAG, excés d'un cèntim, subcèntims, factura duplicada o rectificada abans del primer receipt.

**Pendent B / no GO:** lint PHP, proves MySQL8 amb dos workers, `notification_outbox` i rollback atòmic quan falla la creació de l'avís, replay amb outbox existent, caiguda després COMMIT SIF i abans de sync WEB, SMTP simulat, destinatari canviat, document PDF pendent/READY, timeout/ambigüitat i regressió PACK.

**Estat de lliurament:** DOCUMENTAT i IMPLEMENTAT en branca; PROVAT no acreditat en infraestructura, VERIFICAT parcialment per inspecció, DESPLEGAT no. No crear una política de notificació comercial nova ni activar flags sense aprovació.
