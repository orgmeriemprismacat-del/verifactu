# UC-017 (compra) i UC-018 (bescanvi) · verificació de circuit REGAL

**Data:** 2026-10-14. **Base:** `main` f2011c08ab8af548de5116aacd4db5f96a3efb58.
**Abast:** primer lliurament WEB–PAY–SIF, sense activació de cutover ni desplegament.
**Evidència:** lectura de serveis i proves del repositori; NO s'ha executat E2E real HTTP/Redsys/SMTP ni PHP/MySQL al hosting. **NO-GO operatiu fins a proves i dades d'entorn.**

## 1. Fronteres i identitats

* `regal.NOMC/NIFC/MAILC`: **comprador** i contacte de compra. `regal.DESTI` és el destinatari de la dedicatòria, NO prova d'identitat fiscal o d'usuari.
* `confirmed_billing` congelat a la intenció PAY: **destinatari fiscal** que consta a la factura, no derivat del destinatari de la dedicatòria ni de l'alumne que es bescanviarà el codi. Els seus canvis en un retry són 409.
* `declared_payer`: **pagador declarat** a PAY. La seva identitat operativa es desa com a `commercial_operation_party.PAYER` amb una clau derivada del seu document, separada de la del comprador; això NO prova la titularitat bancària.
* `inscripcions.DNI` / `commercial_operation_party.PARTICIPANT`: **persona que bescanvia** i la seva identitat canònica. No pot existir com a participant del REGAL fins que la inscripció legacy estigui compromesa. El dret inicial manté `gift:unclaimed:<hash>`.

No equiparar aquests rols encara que coincideixin en alguna compra. L'entitlement és únic per `CODE_HASH` i `GIFT|ENTITLEMENT|REGAL:<gift_id>`; l'operació de compra, per `GIFT|PURCHASE|REGAL:<gift_id>`.

## 2. UC-017, comprar REGAL (un únic cobrament)

1. WEB crea `regal` sense marcar-lo com a pagat; comprova scope de compra autoritatiu. WEB→PAY passa token HMAC i accedeix a confirmació fiscal editable; el registre fiscal i el pagador queden congelats.
2. `RedsysGiftPaymentIntentService` obté import i codi de la BD, exigeix confirmació al cutover, estagía `GIFT_PURCHASE`, controla intenció pendent, DS_ORDER, import EUR, expiració, canvis de confirmació i bloqueja un `FACT_REL` ja existent o notificació validada. Una intenció caducada/amb estat ambigu s'ha de conciliar, no crear una segona ordre a cegues.
3. Callback Redsys **validat** + worker → `RedsysGiftInvoiceService` → constructor `LegacyGiftInvoicePayloadBuilder` + `InvoiceService::issueInvoice` → única factura + `CHARGE CONFIRMED` i `INVOICE_PAYMENT` → `GiftEntitlementIssuerService` crea/reutilitza un dret GIFT `UNCLAIMED`. `GiftPaymentNotificationService` crea/reutilitza correu via outbox.
4. `LEGACY|REGAL|ID:<gift_id>`, correlació d'operació i protecció del worker impedeixen segona factura o CHARGE per una altra ordre sobre la mateixa compra. Cap inscripció ni consum GIFT en UC-017.

**Correccions d'aquest canvi:** el worker compara imports decimals amb `DecimalAmount` sense `float`; la clau PAYER prové del pagador declarat després de congelar-lo i rebutja una segona fila `PAYER`; `factura_relacionada=0` desapareix del payload, per representar absència real de referència prèvia.

## 3. UC-018, bescanviar REGAL (sense segona factura)

1. La pantalla WEB pot presentar un preflight informatiu; **no** és comprovació definitiva de pagament, vigència o consum. El writer legacy fa get-or-create segur de `inscripcions.ID` amb el codi; NO pot considerar bescanvi complet abans que la saga SIF acabi.
2. `GiftRedemptionTrustedContextResolver` obté participant i valor des de la inscripció **compromesa** + dret SIF + context legacy; no accepta holder, import o fiscalitat declarats pel navegador.
3. `GiftEnrollmentStager` bloqueja el dret (`FOR UPDATE`) i ara comprova `EXPIRES_AT` **abans** de `CLAIM`/`RESERVE`. Estagia/reutilitza `ENROLLMENT/INSCRIPCIO`, `NON_BILLABLE/GIFT_REDEMPTION`, import brut exacte, descompte igual al valor, net zero. Una reserva ja feta i recuperable apunta al mateix idempotency key i inscripció; una altra inscripció és conflicte.
4. `GiftRedemptionService` exigeix factura de compra, CHARGE confirmat i destinació exacta; aplica **una** `COMPENSATION_ALLOCATION` amb la UUID del CHARGE original (clau `FUND|GIFT|ENTITLEMENT:<uuid>|INSC:<id>`), consumeix el dret i acaba l'operació. **No fa `issueInvoice` ni `registerPayment(CHARGE)`** al bescanvi.
5. `LegacyGiftUsageReconciler` grava idempotentment `regal.USAT=inscripcions.ID` amb compare-and-set. Si la resposta SIF es perd, `GiftRedemptionOrchestrator` pot tornar-hi, reutilitzant la mateixa operació/compensació i conciliant USAT. No es permet traslladar un dret CONSUMED a una altra inscripció. Diferència de preu: 409/revisió, sense inventar política de romanent ni facturació.

**Correcció d'aquest canvi:** rebutjar dret `ACTIVE` però caducat en el stager, evitant `RESERVED` penjat que es produeix si només el redeem final valida la caducitat. Un dret `CONSUMED` pot repetir la mateixa operació per recuperació, no iniciar un altre destí.

## 4. `fact_rels` i traça de les tres BDs

| Moment | Origen real | Relació fiscal / econòmica | Projecció WEB |
|---|---|---|---|
| Reserva de compra impagada | `WEB.regal.ID` | Encara sense factura emesa, `regal.FACT_REL` buit/0; no fabricar fact_rels, inscripció o CHARGE | Comanda pendent |
| Compra cobrada | `SOURCE_TYPE=REGAL`, `SOURCE_ID=regal.ID` | `SIF.fact_rels.UUID_FACTURA` → `SIF.factura`, `DS_ORDER`, `IDPAG=NULL`, `VISIBLE_ALUMNE=0`; `FACTURA_RELACIONADA` només si hi ha número legacy històric positiu real | `WEB.fact_rels` conserva/clona la relació d'origen `REGAL`, sense `INSCRIPCIO` fictícia |
| Bescanvi | `WEB.inscripcions.ID` ja compromès | `commercial_operation(SOURCE_TYPE=INSCRIPCIO, SOURCE_ID=id)` + `commercial_entitlement` consumit + `enrollment_fund_movement.COMPENSATION_ALLOCATION` referencien dret i CHARGE original; **no afegir factura nova** | `regal.USAT=ID_INSC`, saldo/estat acadèmic recalculat idempotentment; conservació de referència a factura de compra |

No substituir el `REGAL` de la relació fiscal original per `INSCRIPCIO` quan la persona es matricula; són **dos fets diferents**. Una referència de factura existent procedent de l'històric s'ha de conciliar abans de mutar-la, mai inventar-la.

## 5. Codis, història i concurrència

* Codi inexistent, impagat, caducat, revocat, consumit per una altra inscripció o vinculat a identitat aliena: denegar; no crear dret, factura, assignació ni segona inscripció econòmica.
* Dues peticions simultànies al mateix codi: bloqueig SIF del dret + clau idempotent de destí; mateixa inscripció → mateixa operació i moviment; destins diferents → només un guanya. No s'accepta un simple preflight visual com a garantia.
* Inventari `HistoricalGiftEntitlementBackfillService`: dret absent i factura+CHARGE+assignació inequívocs exactes per `REGAL + gift_id` → candidat a backfill; compra impagada → cap dret; factura o pagament ambigu → revisió; ja utilitzat legacy sense dret → **HISTORICAL_USED_NO_BACKFILL**, mai reviure automàticament.
* **Correcció història:** `USAT` legacy + entitlement SIF present només és coherent si `STATUS=CONSUMED` i `CONSUMED_UUID_OPERATION` és l'`ENROLLMENT/INSCRIPCIO` amb el mateix `USAT`. Si el SIF indica `ACTIVE/RESERVED/EXPIRED` o consum a un altre destí: `REVIEW`. Igualment `ACTIVE` amb `EXPIRES_AT` passat exigeix revisió, no GO.

## 6. Correu i recuperació

* Compra: `GiftPaymentNotificationService` crea `NOTIFY|GIFT_PAYMENT_CONFIRMED|ORDER:<DS_ORDER>`; un correu fallit no desfa factura/pagament/dret ja confirmats. Reintentar el worker només recupera efectes idempotents.
* Bescanvi: només després de `CONSUMED` + `RECONCILED`, `GiftRedemptionNotificationBundleService` desa **sis** missatges independents amb clau `GIFT_MAIL|ENT:<uuid>|INSC:<id>|MSG:<codi>|V1`. Fallada d'un no obliga a reemetre els que ja consten enviats.
* `NotificationOutboxDeliveryService` distingeix `PENDING`, `SENDING`, `SENT`, `FAILED`. `FAILED` i `SENDING` ambigu no s'envien automàticament dues vegades; cal reconciliació operativa de lliurament i acció explícita, sense reobrir la saga econòmica.
* Caiguda després de commit SIF però abans de `regal.USAT` o de l'outbox: recuperar des de la mateixa inscripció i dret. La safata REVIEW i un sandbox, per si sols, **no** acrediten compra o bescanvi real complet.

## 7. Matriu d'acceptació / proves a executar després d'integrar

| Escenari | Invariant exigible | Evidència |
|---|---|---|
| Compra normal confirmada | 1 factura, 1 CHARGE, 1 `INVOICE_PAYMENT`, 1 GIFT, 1 outbox | MySQL + Redsys test i webhook |
| Repetició callback o nova DS_ORDER mateixa compra | no duplicar factura/pagament/dret | BD i logs correlació |
| Tres identitats diferents | comprador, `confirmed_billing`, PAYER i participant no s'intercanvien | snapshots congelats i BD |
| Import subcèntim/alterat | 422 abans de factura | unit/contracte + callback real |
| Codi caducat, utilitzat, revocat | sense CLAIM/RESERVE nou ni assignació | SIF events i USAT |
| Dues peticions mateix/diferent destí | una sola CONSUME i assignació; destinació inequívoca | 2 sessions/processos MySQL |
| Després de commit SIF, resposta perduda | replay mateix dret/inscripció sense duplicats | restart/recovery CLI |
| Històric pagat o utilitzat inconsistent | categoria REVIEW, sense resurrecció automàtica | inventory read-only + comprovació manual |
| Error SMTP explícit / estat ambigu | dret consumit es conserva; no reenviament duplicat | outbox, attempts i comprovació de lliurament |
| `WEB.fact_rels` versus `SIF.fact_rels` | origen `REGAL` únic, UUID factura concordant; cap inscripció prematura | queries d'entorn i projecció WEB |

### Scripts/tests ja presents que es reaprofiten

`sif/tests/Integration/RedsysGiftInvoiceServiceTest.php`,
`RedsysGiftPaymentIntentServiceTest.php`,
`LegacyGiftInvoicePayloadBuilderTest.php`,
`GiftRedemptionEndToEndTest.php`,
`GiftRedemptionConcurrencyTest.php`,
`GiftEnrollmentStagerTest.php`,
`HistoricalGiftEntitlementBackfillServiceTest.php`,
`GiftRedemptionLegacyMailBoundaryTest.php`,
`NotificationOutboxDeliveryServiceTest.php`.
Hi ha proves de regressió noves en aquesta branca; **encara no s'han executat**. Manca executiva PHP amb `pdo_mysql` i BD MySQL de proves, després DEV/PRE amb HTTP/HMAC, Redsys i SMTP, abans d'autoritzar GO.

## 8. Estat final

* **Codi implementat:** circuits canònics UC-017 i UC-018 reutilitzats; correccions a import exacte, PAYER, caducitat precoç, traça REGAL i inventari històric.
* **Prova real:** pendent. **WEB/SIF/FTP:** no desplegats ni verificats per aquesta revisió.
* **Decisions no assumides:** diferències de preu, romanents/compensacions parcials, comportament comercial de caducitats històriques anòmales. Cal decisió expressa abans d'activar-les.
* **GO:** NO encara, condicionat a integració, validació SQL dades migrades, execució PHP/MySQL i E2E en entorns.
